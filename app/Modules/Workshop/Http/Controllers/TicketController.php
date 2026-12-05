<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contracts\Support\CustomerContracts;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Support\TicketParts;
use App\Modules\Messaging\Support\TicketMessages;
use App\Modules\Sales\Support\SalesDocuments;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Device;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketAttachment;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Services\TicketService;
use App\Modules\Workshop\Support\ChecklistRegistry;
use App\Modules\Workshop\Support\WorkshopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function index(Request $request): Response
    {
        TicketStatus::ensureDefaults();
        $user = $request->user();
        $filters = $request->only('search', 'status', 'assigned', 'view', 'store');
        $view = $filters['view'] ?? 'open';

        $query = Ticket::query()
            ->with(['customer:id,type,first_name,last_name,company_name,phone,mobile', 'device:id,type,brand,model', 'status:id,name,color,is_ready', 'assignee:id,name', 'store:id,code'])
            ->search($filters['search'] ?? null)
            ->when(($filters['store'] ?? '') === 'all',
                fn ($q) => $q->whereIn('store_id', $user->accessibleStores()->pluck('id')),
                fn ($q) => $q->forCurrentStore())
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status_id', $s))
            ->when(($filters['assigned'] ?? null) === 'me', fn ($q) => $q->where('assigned_to', $user->id))
            ->when(($filters['assigned'] ?? null) === 'none', fn ($q) => $q->whereNull('assigned_to'))
            ->when($view === 'open', fn ($q) => $q->open())
            ->when($view === 'ready', fn ($q) => $q->open()->whereHas('status', fn ($s) => $s->where('is_ready', true)))
            ->when($view === 'overdue', fn ($q) => $q->open()->whereDate('due_at', '<', now()->toDateString()))
            ->when($view === 'closed', fn ($q) => $q->whereNotNull('closed_at'));

        $tickets = $query->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 else 2 end")
            ->latest()->paginate(30)->withQueryString();

        $tickets->getCollection()->transform(fn (Ticket $t) => $t->toArray() + ['is_overdue' => $t->isOverdue()]);

        return Inertia::render('Workshop/Tickets/Index', [
            'tickets' => $tickets,
            'filters' => $filters + ['view' => $view],
            'statuses' => TicketStatus::query()->orderBy('position')->get(['id', 'name', 'color', 'is_closed']),
            'priorities' => Ticket::PRIORITIES,
        ]);
    }

    public function create(Request $request): Response
    {
        $customer = $request->integer('customer') ? Customer::with('devices')->find($request->integer('customer')) : null;

        return Inertia::render('Workshop/Tickets/Create', [
            'preselected' => $customer ? [
                'id' => $customer->id, 'display_name' => $customer->display_name, 'email' => $customer->email,
                'phone' => $customer->phone ?: $customer->mobile,
                'devices' => $customer->devices->map(fn (Device $d) => CustomerController::deviceSummary($d)),
                'device_id' => $request->integer('device') ?: null,
            ] : null,
            'problem' => mb_substr((string) $request->query('problem', ''), 0, 2000),
            'deviceTypes' => Device::TYPES,
            'checklists' => collect(array_keys(Device::TYPES))->mapWithKeys(fn ($t) => [$t => ChecklistRegistry::blank($t)]),
            'checklistStates' => ChecklistRegistry::STATES,
            'unlockTypes' => Ticket::UNLOCK_TYPES,
            'priorities' => Ticket::PRIORITIES,
            'technicians' => $this->technicians(),
            'defaultDueDate' => now()->addWeekdays((int) WorkshopSettings::get('default_due_days'))->toDateString(),
            'intakeTerms' => WorkshopSettings::get('intake_terms'),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', Rule::exists('customers', 'id')->where('organization_id', $context->organizationId())->whereNull('deleted_at')],
            'device_id' => ['required', Rule::exists('devices', 'id')->where('organization_id', $context->organizationId())->where('customer_id', $request->integer('customer_id'))],
            'problem' => ['required', 'string', 'max:5000'],
            'accessories' => ['nullable', 'string', 'max:1000'],
            'checklist' => ['nullable', 'array', 'max:40'],
            'checklist.*.label' => ['required', 'string', 'max:150'],
            'checklist.*.state' => ['required', Rule::in(array_keys(ChecklistRegistry::STATES))],
            'checklist.*.note' => ['nullable', 'string', 'max:300'],
            'unlock_type' => ['required', Rule::in(array_keys(Ticket::UNLOCK_TYPES))],
            'unlock_code' => ['nullable', 'required_unless:unlock_type,none', 'string', 'max:100'],
            'estimated_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'due_at' => ['nullable', 'date'],
            'priority' => ['required', Rule::in(array_keys(Ticket::PRIORITIES))],
            'assigned_to' => ['nullable', Rule::exists('users', 'id')->where('organization_id', $context->organizationId())],
            'photos' => ['nullable', 'array', 'max:12'],
            'photos.*' => ['image', 'max:12288'],
            'signature' => ['nullable', 'string', 'max:1500000'],
        ], ['unlock_code.required_unless' => 'Indiquez le code ou choisissez « Aucun ».']);

        $store = $context->store();
        abort_unless($store, 422, 'Aucun magasin actif.');

        if (! $request->user()->can('tickets.assign')) {
            unset($data['assigned_to']);
        }

        $ticket = DB::transaction(function () use ($data, $store, $request) {
            $ticket = $this->tickets->create(collect($data)->except(['photos', 'signature'])->all(), $store, $request->user());

            foreach ($request->file('photos', []) as $photo) {
                $this->storeAttachment($ticket, $photo, 'intake', $request->user());
            }

            if (! empty($data['signature'])) {
                $ticket->intake_signature_path = $this->tickets->storeSignature($ticket, $data['signature'], 'intake');
                $ticket->intake_signed_at = now();
                $ticket->saveQuietly();
            }

            return $ticket;
        });

        return redirect()->route('tickets.show', $ticket)->with('success', "Ticket {$ticket->number} créé.");
    }

    public function show(Request $request, Ticket $ticket, FeatureManager $features): Response
    {
        $user = $request->user();
        $this->authorizeStore($user, $ticket);
        $ticket->load(['customer', 'device', 'status', 'assignee:id,name', 'creator:id,name', 'store:id,code,name', 'warrantyParent:id,number']);

        $notes = $ticket->notes()->with('user:id,name')->latest()
            ->when(! $user->can('tickets.internal_notes'), fn ($q) => $q->where('type', '!=', 'internal'))
            ->get();

        $entries = $ticket->timeEntries()->with('user:id,name')->latest('started_at')->get();

        return Inertia::render('Workshop/Tickets/Show', [
            'documents' => SalesDocuments::for($request->user(), 'ticket_id', $ticket->id),
            'parts' => TicketParts::for($request->user(), $ticket),
            'messages' => TicketMessages::for($user, $ticket),
            'contracts' => $features->enabled('contracts') && $user->can('contracts.view') ? ['options' => CustomerContracts::activeFor($ticket->customer_id), 'current' => $ticket->contract_id ? CustomerContracts::presentId($ticket->contract_id) : null] : null,
            'ticket' => $ticket->toArray() + [
                'has_unlock_code' => $ticket->hasUnlockCode(),
                'has_intake_signature' => (bool) $ticket->intake_signature_path,
                'has_pickup_signature' => (bool) $ticket->pickup_signature_path,
                'is_overdue' => $ticket->isOverdue(),
                'portal_url' => $features->enabled('portal') ? route('portal.show', $ticket->public_token) : null,
                'customer_notes' => $user->can('customers.update') ? $ticket->customer->notes : null,
            ],
            'device' => CustomerController::deviceSummary($ticket->device),
            'notes' => $notes,
            'history' => $ticket->statusChanges()->with(['toStatus:id,name,color', 'fromStatus:id,name', 'user:id,name'])->latest('id')->get(),
            'attachments' => $ticket->attachments()->latest()->get()->map(fn (TicketAttachment $a) => [
                'id' => $a->id, 'kind' => $a->kind, 'kind_label' => TicketAttachment::KINDS[$a->kind] ?? $a->kind,
                'name' => $a->original_name, 'is_image' => $a->isImage(), 'url' => route('attachments.show', $a),
                'created_at' => $a->created_at, 'visible_to_customer' => $a->visible_to_customer,
            ]),
            'time' => [
                'entries' => $entries,
                'total_minutes' => (int) $entries->sum('minutes'),
                'running' => $entries->first(fn ($e) => $e->user_id === $user->id && ! $e->ended_at),
            ],
            'statuses' => TicketStatus::query()->orderBy('position')->get(['id', 'name', 'color', 'is_closed', 'is_ready', 'notify_customer']),
            'technicians' => $this->technicians(),
            'priorities' => Ticket::PRIORITIES,
            'unlockTypes' => Ticket::UNLOCK_TYPES,
            'checklistStates' => ChecklistRegistry::STATES,
        ]);
    }

    public function update(Request $request, Ticket $ticket, TenantContext $context): RedirectResponse
    {
        $this->authorizeStore($request->user(), $ticket);
        $data = $request->validate([
            'problem' => ['sometimes', 'required', 'string', 'max:5000'],
            'diagnosis' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'accessories' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'estimated_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'priority' => ['sometimes', 'required', Rule::in(array_keys(Ticket::PRIORITIES))],
            'assigned_to' => ['sometimes', 'nullable', Rule::exists('users', 'id')->where('organization_id', $context->organizationId())],
            'checklist' => ['sometimes', 'nullable', 'array', 'max:40'],
            'checklist.*.label' => ['required', 'string', 'max:150'],
            'checklist.*.state' => ['required', Rule::in(array_keys(ChecklistRegistry::STATES))],
            'checklist.*.note' => ['nullable', 'string', 'max:300'],
        ]);

        if (array_key_exists('assigned_to', $data) && ! $request->user()->can('tickets.assign')) {
            abort(403);
        }

        $ticket->update($data);

        return back()->with('success', 'Ticket mis à jour.');
    }

    public function destroy(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorizeStore($request->user(), $ticket);
        $ticket->delete();

        return redirect()->route('tickets.index')->with('success', "Ticket {$ticket->number} supprimé.");
    }

    /** Bon de dépôt imprimable (avec QR code vers le portail). */
    public function print(Request $request, Ticket $ticket, FeatureManager $features): Response
    {
        $this->authorizeStore($request->user(), $ticket);
        $ticket->load(['customer', 'device', 'status', 'store', 'creator:id,name']);
        $signature = $ticket->intake_signature_path && Storage::disk('local')->exists($ticket->intake_signature_path)
            ? 'data:image/png;base64,'.base64_encode(Storage::disk('local')->get($ticket->intake_signature_path))
            : null;

        return Inertia::render('Workshop/Tickets/Print', [
            'ticket' => $ticket->toArray() + ['has_unlock_code' => $ticket->hasUnlockCode()],
            'store' => $ticket->store->only(['name', 'legal_name', 'street', 'postal_code', 'city', 'phone', 'email', 'website', 'vat_number', 'company_number']),
            'organization' => $ticket->store->organization?->name,
            'portalUrl' => $features->enabled('portal') ? route('portal.show', $ticket->public_token) : null,
            'signature' => $signature,
            'terms' => WorkshopSettings::get('intake_terms'),
            'warrantyDays' => (int) WorkshopSettings::get('warranty_days'),
            'checklistStates' => ChecklistRegistry::STATES,
            'unlockTypes' => Ticket::UNLOCK_TYPES,
        ]);
    }

    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $audit->log('tickets.exported');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Numéro', 'Date', 'Client', 'Appareil', 'N° série', 'IMEI', 'Statut', 'Technicien', 'Prix estimé', 'Clôturé le', 'Garantie jusqu\'au'], ';', '"', '');
            Ticket::query()->forCurrentStore()->with(['customer', 'device', 'status', 'assignee'])->orderBy('id')->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $t) {
                    fputcsv($out, [$t->number, $t->created_at->format('Y-m-d'), $t->customer?->display_name, $t->device?->label,
                        $t->device?->serial_number, $t->device?->imei, $t->status?->name, $t->assignee?->name, $t->estimated_price,
                        $t->closed_at?->format('Y-m-d'), $t->warranty_until?->format('Y-m-d')], ';', '"', '');
                }
            });
            fclose($out);
        }, 'tickets-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function authorizeStore(User $user, Ticket $ticket): void
    {
        abort_unless($user->canAccessStore($ticket->store_id), 403);
    }

    public function storeAttachment(Ticket $ticket, $file, string $kind, User $user): TicketAttachment
    {
        $path = $file->store("tickets/{$ticket->organization_id}/{$ticket->id}", 'local');

        return $ticket->attachments()->create([
            'user_id' => $user->id, 'kind' => $kind, 'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => $file->getMimeType(), 'size' => $file->getSize(),
        ]);
    }

    private function technicians()
    {
        return User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ->filter(fn (User $u) => $u->can('tickets.update'))->values();
    }
}

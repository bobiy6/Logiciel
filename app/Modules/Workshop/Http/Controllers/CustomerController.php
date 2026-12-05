<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contracts\Support\CustomerContracts;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Loyalty\Support\CustomerPoints;
use App\Modules\Sales\Support\SalesDocuments;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $customers = Customer::query()
            ->search($request->string('search')->toString())
            ->withCount(['devices', 'tickets', 'tickets as open_tickets_count' => fn ($q) => $q->whereNull('closed_at')])
            ->orderBy('last_name')->orderBy('company_name')
            ->paginate(25)->withQueryString();

        return Inertia::render('Workshop/Customers/Index', [
            'customers' => $customers,
            'filters' => $request->only('search'),
        ]);
    }

    /** Recherche rapide (création de ticket). */
    public function lookup(Request $request): JsonResponse
    {
        $customers = Customer::query()->search($request->string('q')->toString())
            ->with(['devices' => fn ($q) => $q->latest()])
            ->orderBy('last_name')->limit(10)->get();

        return response()->json($customers->map(fn (Customer $c) => [
            'id' => $c->id,
            'display_name' => $c->display_name,
            'type' => $c->type,
            'email' => $c->email,
            'phone' => $c->phone ?: $c->mobile,
            'vat_number' => $c->vat_number,
            'city' => $c->city,
            'devices' => $c->devices->map(fn (Device $d) => $this->deviceSummary($d)),
        ]));
    }

    public function create(): Response
    {
        return Inertia::render('Workshop/Customers/Form', ['customer' => null]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $customer = Customer::create($this->validated($request) + ['source' => 'manual']);

        if ($request->wantsJson()) {
            return response()->json(['id' => $customer->id, 'display_name' => $customer->display_name, 'email' => $customer->email,
                'phone' => $customer->phone ?: $customer->mobile, 'devices' => []]);
        }

        return redirect()->route('customers.show', $customer)->with('success', 'Client créé.');
    }

    public function show(Request $request, Customer $customer): Response
    {
        $canNotes = $request->user()->can('customers.update');

        return Inertia::render('Workshop/Customers/Show', [
            'documents' => SalesDocuments::for($request->user(), 'customer_id', $customer->id),
            'points' => CustomerPoints::for($request->user(), $customer),
            'contracts' => CustomerContracts::for($request->user(), $customer),
            'customer' => array_merge($customer->toArray(), ['notes' => $canNotes ? $customer->notes : null]),
            'devices' => $customer->devices()->withCount('tickets')->latest()->get()->map(fn (Device $d) => $this->deviceSummary($d) + ['tickets_count' => $d->tickets_count]),
            'tickets' => $customer->tickets()->with(['status:id,name,color', 'device:id,type,brand,model'])->latest()->limit(50)
                ->get(['id', 'number', 'device_id', 'status_id', 'problem', 'created_at', 'closed_at', 'is_warranty']),
            'deviceTypes' => Device::TYPES,
        ]);
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('Workshop/Customers/Form', ['customer' => $customer->toArray()]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validated($request));

        return redirect()->route('customers.show', $customer)->with('success', 'Client mis à jour.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ($customer->tickets()->whereNull('closed_at')->exists()) {
            throw ValidationException::withMessages(['customer' => 'Ce client a encore des réparations en cours.']);
        }
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Client supprimé (son historique reste conservé).');
    }

    public function export(AuditLogger $audit): StreamedResponse
    {
        $audit->log('customers.exported');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nom', 'Prénom', 'Société', 'TVA', 'E-mail', 'Téléphone', 'GSM', 'Adresse', 'Code postal', 'Ville', 'Pays', 'Créé le'], ';', '"', '');
            Customer::query()->orderBy('last_name')->chunk(500, function ($chunk) use ($out) {
                foreach ($chunk as $c) {
                    fputcsv($out, [$c->last_name, $c->first_name, $c->company_name, $c->vat_number, $c->email, $c->phone, $c->mobile,
                        $c->street, $c->postal_code, $c->city, $c->country_code, $c->created_at?->format('Y-m-d')], ';', '"', '');
                }
            });
            fclose($out);
        }, 'clients-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function deviceSummary(Device $d): array
    {
        $warranty = $d->activeWarrantyTicket();

        return [
            'id' => $d->id, 'type' => $d->type, 'type_label' => Device::TYPES[$d->type] ?? $d->type, 'label' => $d->label,
            'brand' => $d->brand, 'model' => $d->model, 'serial_number' => $d->serial_number, 'imei' => $d->imei, 'color' => $d->color,
            'notes' => $d->notes,
            'warranty' => $warranty ? ['ticket' => $warranty->number, 'until' => $warranty->warranty_until->toDateString()] : null,
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Customer::TYPES))],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'required_without:company_name', 'string', 'max:100'],
            'company_name' => ['nullable', 'required_if:type,company', 'string', 'max:150'],
            'vat_number' => ['nullable', 'string', 'max:30'],
            'legal_form' => ['nullable', 'string', 'max:60'],
            'company_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'billing_email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40', 'required_without_all:email,mobile'],
            'mobile' => ['nullable', 'string', 'max:40'],
            'street' => ['nullable', 'string', 'max:200'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:100'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'accepts_email' => ['boolean'],
            'accepts_sms' => ['boolean'],
            'accepts_marketing' => ['boolean'],
        ], [
            'last_name.required_without' => 'Indiquez un nom ou une société.',
            'phone.required_without_all' => 'Indiquez au moins un e-mail ou un numéro de téléphone.',
        ]);

        return $data;
    }
}

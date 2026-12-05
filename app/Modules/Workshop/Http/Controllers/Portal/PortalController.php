<?php

namespace App\Modules\Workshop\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Support\AppointmentSettings;
use App\Modules\Contracts\Models\Contract;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Loyalty\Support\PointsSettings;
use App\Modules\Sales\Support\SalesDocuments;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketNote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portail client : suivi d'une réparation par lien secret (QR code du bon de dépôt, e-mails).
 * N'expose JAMAIS les notes internes, les prix d'achat, le code de déverrouillage ni les
 * coordonnées des autres clients.
 */
class PortalController extends Controller
{
    public function show(string $token, TenantContext $context): Response
    {
        $ticket = $this->resolve($token, $context);

        $ticket->load(['status', 'device', 'store', 'customer']);

        return Inertia::render('Portal/Ticket', [
            'ticket' => [
                'token' => $token,
                'number' => $ticket->number,
                'created_at' => $ticket->created_at,
                'due_at' => $ticket->due_at?->toDateString(),
                'problem' => $ticket->problem,
                'diagnosis' => $ticket->diagnosis,
                'estimated_price' => $ticket->estimated_price,
                'deposit_amount' => $ticket->deposit_amount,
                'status' => ['name' => $ticket->status->name, 'color' => $ticket->status->color, 'is_ready' => $ticket->status->is_ready, 'is_closed' => $ticket->status->is_closed],
                'device' => $ticket->device->label,
                'customer_first_name' => $ticket->customer->first_name ?: $ticket->customer->display_name,
                'picked_up_at' => $ticket->picked_up_at,
                'warranty_until' => $ticket->warranty_until?->toDateString(),
            ],
            'history' => $ticket->statusChanges()->with('toStatus:id,name,color')->oldest('id')->get()
                ->map(fn ($c) => ['name' => $c->toStatus?->name, 'color' => $c->toStatus?->color, 'at' => $c->created_at]),
            'messages' => $ticket->notes()->whereIn('type', TicketNote::PUBLIC_TYPES)->oldest()->get()
                ->map(fn (TicketNote $n) => ['from' => $n->type === 'from_customer' ? 'customer' : 'store', 'body' => $n->body, 'at' => $n->created_at]),
            'documents' => SalesDocuments::forPortal($ticket),
            'account' => [
                'points' => app(FeatureManager::class)->enabled('points') && (float) $ticket->customer->points_balance != 0.0
                    ? ['balance' => (float) $ticket->customer->points_balance, 'value' => PointsSettings::value()] : null,
                'contracts' => app(FeatureManager::class)->enabled('contracts')
                    ? Contract::where('customer_id', $ticket->customer_id)->where('status', 'active')->orderBy('ends_on')->get()
                        ->map(fn (Contract $c) => ['number' => $c->number, 'title' => $c->title, 'ends_on' => $c->ends_on->toDateString(), 'remaining' => $c->remainingMinutes(), 'url' => route('portal.contract', $c->public_token)])->all()
                    : [],
            ],
            'store' => $ticket->store->only(['name', 'street', 'postal_code', 'city', 'phone', 'email', 'website']),
            'bookingUrl' => $this->bookingUrl($ticket),
        ]);
    }

    public function message(Request $request, string $token, TenantContext $context): RedirectResponse
    {
        $ticket = $this->resolve($token, $context);
        abort_if($ticket->closed_at && $ticket->closed_at->lt(now()->subDays(30)), 403);

        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:2000']]);
        $ticket->notes()->create(['type' => 'from_customer', 'body' => strip_tags($data['body']), 'author_name' => $ticket->customer?->display_name]);

        return back()->with('success', 'Message envoyé au magasin.');
    }

    private function resolve(string $token, TenantContext $context): Ticket
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token), 404);

        $ticket = $context->withoutTenant(fn () => Ticket::query()->where('public_token', $token)->first());
        abort_unless($ticket, 404);

        $context->set($ticket->organization_id);
        abort_unless(app(FeatureManager::class)->enabled('portal'), 404);

        return $ticket;
    }

    private function bookingUrl(Ticket $ticket): ?string
    {
        if (! app(FeatureManager::class)->enabled('appointments')) {
            return null;
        }
        $settings = AppointmentSettings::for($ticket->store);

        return $settings['enabled'] ? route('booking.show', $settings['public_key']) : null;
    }
}

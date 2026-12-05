<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketActionController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function status(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $data = $request->validate([
            'status_id' => ['required', 'integer'],
            'notify' => ['nullable', 'boolean'],
        ]);
        $status = TicketStatus::query()->findOrFail($data['status_id']);

        $this->tickets->changeStatus($ticket, $status, $request->user(), $data['notify'] ?? null);

        return back()->with('success', "Statut : {$status->name}.");
    }

    public function note(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $data = $request->validate([
            'type' => ['required', Rule::in(['internal', 'to_customer'])],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        if ($data['type'] === 'internal') {
            abort_unless($request->user()->can('tickets.internal_notes'), 403);
            $ticket->notes()->create(['user_id' => $request->user()->id, 'type' => 'internal', 'body' => $data['body'], 'author_name' => $request->user()->name]);

            return back()->with('success', 'Note interne ajoutée.');
        }

        abort_unless($request->user()->can('tickets.update'), 403);
        $note = $this->tickets->messageCustomer($ticket, $data['body'], $request->user());

        return back()->with('success', $note->emailed_at ? 'Message envoyé au client par e-mail.' : 'Message enregistré (le client n\'a pas d\'e-mail : visible sur le portail).');
    }

    public function signature(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $data = $request->validate(['signature' => ['required', 'string', 'max:1500000']]);

        $ticket->intake_signature_path = $this->tickets->storeSignature($ticket, $data['signature'], 'intake');
        $ticket->intake_signed_at = now();
        $ticket->save();

        return back()->with('success', 'Signature de dépôt enregistrée.');
    }

    public function pickup(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $data = $request->validate(['signature' => ['nullable', 'string', 'max:1500000']]);

        $this->tickets->pickup($ticket, $data['signature'] ?? null, $request->user());

        return back()->with('success', 'Appareil restitué. La garantie démarre aujourd\'hui.');
    }

    /** Affiche le code de déverrouillage : droit dédié, chaque consultation est journalisée. */
    public function revealUnlock(Request $request, Ticket $ticket, AuditLogger $audit): JsonResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        abort_unless($ticket->hasUnlockCode(), 404);

        $audit->log('tickets.unlock_code_viewed', $ticket);

        return response()->json(['type' => $ticket->unlock_type, 'code' => $ticket->unlock_code]);
    }

    public function signatureImage(Request $request, Ticket $ticket, string $kind): StreamedResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $path = $kind === 'pickup' ? $ticket->pickup_signature_path : $ticket->intake_signature_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=600']);
    }
}

<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TimeEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TimeEntryController extends Controller
{
    public function start(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $user = $request->user();

        // Un seul chronomètre à la fois par technicien : on arrête les autres.
        TimeEntry::query()->where('user_id', $user->id)->whereNull('ended_at')->get()
            ->each(fn (TimeEntry $e) => $e->update(['ended_at' => now()]));

        $ticket->timeEntries()->create(['user_id' => $user->id, 'started_at' => now()]);

        return back()->with('success', 'Chronomètre démarré.');
    }

    public function stop(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $ticket->timeEntries()->where('user_id', $request->user()->id)->whereNull('ended_at')->get()
            ->each(fn (TimeEntry $e) => $e->update(['ended_at' => now()]));

        return back()->with('success', 'Temps enregistré.');
    }

    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $ticket->timeEntries()->create([
            'user_id' => $request->user()->id,
            'started_at' => now()->subMinutes($data['minutes']),
            'ended_at' => now(),
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', 'Temps ajouté.');
    }

    public function destroy(Request $request, TimeEntry $timeEntry): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $timeEntry->ticket);
        abort_unless($timeEntry->user_id === $request->user()->id || $request->user()->isManager(), 403);
        $timeEntry->delete();

        return back()->with('success', 'Temps supprimé.');
    }
}

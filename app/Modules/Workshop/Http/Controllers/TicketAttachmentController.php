<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketAttachment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketAttachmentController extends Controller
{
    public function store(Request $request, Ticket $ticket, TicketController $tickets): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $data = $request->validate([
            'files' => ['required', 'array', 'max:12'],
            'files.*' => ['file', 'max:20480', 'mimes:jpg,jpeg,png,webp,heic,heif,pdf'],
            'kind' => ['required', Rule::in(array_keys(TicketAttachment::KINDS))],
        ]);

        foreach ($data['files'] as $file) {
            $tickets->storeAttachment($ticket, $file, str_starts_with((string) $file->getMimeType(), 'image/') ? $data['kind'] : 'document', $request->user());
        }

        return back()->with('success', count($data['files']).' fichier(s) ajouté(s).');
    }

    public function show(Request $request, TicketAttachment $attachment): StreamedResponse
    {
        TicketController::authorizeStore($request->user(), $attachment->ticket);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => ($attachment->isImage() || $attachment->mime === 'application/pdf' ? 'inline' : 'attachment')
                .'; filename="'.addslashes((string) $attachment->original_name).'"',
        ]);
    }

    public function destroy(Request $request, TicketAttachment $attachment): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $attachment->ticket);
        $attachment->delete();

        return back()->with('success', 'Fichier supprimé.');
    }
}

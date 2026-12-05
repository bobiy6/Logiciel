<?php

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Messaging\Models\ReviewRequest;
use App\Modules\Messaging\Models\SmsMessage;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Messaging\Support\MessagingSettings;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** SMS / WhatsApp : journal, réglages du fournisseur, envoi manuel, demandes d'avis. */
class MessagingController extends Controller
{
    public function index(Request $request): Response
    {
        $kind = $request->query('kind');

        return Inertia::render('Messaging/Index', [
            'messages' => SmsMessage::with(['customer', 'ticket:id,number', 'user:id,name'])->when($kind, fn ($q) => $q->where('kind', $kind))->latest('id')->paginate(40)->withQueryString()
                ->through(fn (SmsMessage $m) => ['id' => $m->id, 'kind' => $m->kind, 'kind_label' => SmsMessage::KINDS[$m->kind] ?? $m->kind, 'channel' => $m->channel, 'to' => $m->to, 'body' => $m->body,
                    'status' => $m->status, 'error' => $m->error, 'created_at' => $m->created_at->toDateTimeString(), 'provider' => $m->provider,
                    'customer' => $m->customer ? ['id' => $m->customer->id, 'name' => $m->customer->display_name] : null, 'ticket' => $m->ticket?->only('id', 'number'), 'user' => $m->user?->name]),
            'stats' => [
                'sent_month' => SmsMessage::where('status', 'sent')->where('created_at', '>=', now()->startOfMonth())->count(),
                'failed_month' => SmsMessage::where('status', 'failed')->where('created_at', '>=', now()->startOfMonth())->count(),
                'reviews_sent' => ReviewRequest::where('status', 'sent')->where('sent_at', '>=', now()->startOfMonth())->count(),
                'reviews_pending' => ReviewRequest::where('status', 'pending')->count(),
            ],
            'reviews' => ReviewRequest::with(['customer', 'ticket:id,number'])->latest('id')->limit(15)->get()
                ->map(fn (ReviewRequest $r) => ['id' => $r->id, 'customer' => $r->customer?->display_name, 'customer_id' => $r->customer_id, 'ticket' => $r->ticket?->number, 'channel' => $r->channel, 'status' => $r->status, 'send_at' => $r->send_at->toDateTimeString()]),
            'settings' => MessagingSettings::public(),
            'providers' => MessagingSettings::PROVIDERS,
            'stores' => Store::query()->orderBy('name')->get(['id', 'name']),
            'kinds' => SmsMessage::KINDS,
            'filters' => ['kind' => $kind],
            'canSettings' => $request->user()->can('settings.update'),
        ]);
    }

    public function updateSettings(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(MessagingSettings::PROVIDERS))],
            'account_sid' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/'],
            'auth_token' => ['nullable', 'string', 'max:128'],
            'sms_from' => ['nullable', 'string', 'max:20'],
            'whatsapp_from' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9]\d{7,14}$/'],
            'channel' => ['required', 'in:sms,whatsapp'],
            'review_delay_hours' => ['required', 'integer', 'min:0', 'max:336'],
            'review_interval_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'review_message' => ['required', 'string', 'max:320'],
            'review_urls' => ['array'],
            'review_urls.*' => ['nullable', 'url:https', 'max:500'],
        ], ['whatsapp_from.regex' => 'Numéro au format international (+32…).', 'review_urls.*.url' => 'Adresse web invalide (https://…).']);
        if ($data['provider'] === 'twilio' && (! $data['account_sid'] || (! filled($data['auth_token']) && ! MessagingSettings::get('auth_token')))) {
            return back()->withErrors(['account_sid' => 'Indiquez l\'identifiant du compte et le jeton Twilio.']);
        }
        $data['review_urls'] = array_filter($data['review_urls'] ?? []);
        MessagingSettings::save($data);
        $public = MessagingSettings::public();
        $audit->log('settings.messaging_updated', null, null, ['provider' => $public['provider'], 'channel' => $public['channel'], 'token_changed' => filled($data['auth_token'])]);

        return back()->with('success', 'Réglages des messages enregistrés.');
    }

    public function test(Request $request, MessagingService $messaging, TenantContext $context): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'string', 'max:30']]);
        $store = $context->store() ?? abort(409, 'Choisissez un magasin actif.');
        $message = $messaging->send(null, $store, "Message de test de {$store->name} : la configuration SMS fonctionne.", 'test', ['to' => $data['to'], 'user' => $request->user()]);

        return back()->with('success', $message->fresh()->status === 'failed' ? 'Échec de l\'envoi : '.$message->fresh()->error : 'Message de test envoyé.');
    }

    public function sendToTicket(Request $request, Ticket $ticket, MessagingService $messaging, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:640'], 'channel' => ['nullable', 'in:sms,whatsapp']]);
        $ticket->loadMissing(['customer', 'store']);
        $message = $messaging->send($ticket->customer, $ticket->store, $data['body'], 'manual', ['ticket' => $ticket, 'user' => $request->user(), 'channel' => $data['channel'] ?? null]);
        $audit->log('messages.sent', $ticket, null, ['to' => $message->to, 'channel' => $message->channel]);

        return back()->with('success', $message->fresh()->status === 'failed' ? 'Échec de l\'envoi : '.$message->fresh()->error : 'Message envoyé au client.');
    }
}

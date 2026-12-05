<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Notifications\CustomerTicketMessage;
use App\Modules\Workshop\Services\TicketService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->org = provisionOrganization('Atelier A');
    Storage::fake('local');
});

it('crée les statuts par défaut pour chaque nouvelle organisation', function () {
    inTenant($this->org['organization'], function () {
        expect(TicketStatus::count())->toBe(count(TicketStatus::defaults()))
            ->and(TicketStatus::where('is_default', true)->value('name'))->toBe('Nouveau');
    });
});

it('crée un ticket complet depuis l\'écran de dépôt', function () {
    $customer = inTenant($this->org['organization'], fn () => Customer::create(['last_name' => 'Dupont', 'phone' => '0470123456']));
    $device = inTenant($this->org['organization'], fn () => $customer->devices()->create(['type' => 'smartphone', 'brand' => 'Samsung']));
    $png = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

    $this->actingAs($this->org['manager'])->post('/tickets', [
        'customer_id' => $customer->id, 'device_id' => $device->id, 'problem' => 'Ne charge plus', 'unlock_type' => 'pin', 'unlock_code' => '1234',
        'priority' => 'normal', 'checklist' => [['label' => 'Écran', 'state' => 'ko', 'note' => 'rayé']],
        'photos' => [UploadedFile::fake()->image('avant.jpg')], 'signature' => $png, 'estimated_price' => '49.90',
    ])->assertRedirect();

    inTenant($this->org['organization'], function () {
        $ticket = Ticket::with('attachments')->firstOrFail();
        expect($ticket->number)->toBe('BXL-'.now()->year.'-00001')
            ->and($ticket->status->name)->toBe('Nouveau')
            ->and($ticket->checklist[0]['state'])->toBe('ko')
            ->and($ticket->attachments)->toHaveCount(1)
            ->and($ticket->intake_signature_path)->not->toBeNull()
            ->and($ticket->unlock_code)->toBe('1234');
        Storage::disk('local')->assertExists($ticket->intake_signature_path);
    });
});

it('numérote les tickets sans trou, par magasin et par année', function () {
    $a = makeTicket($this->org);
    $b = makeTicket($this->org);

    // Un rollback n'avance pas le compteur.
    try {
        DB::transaction(function () {
            makeTicket($this->org);
            throw new RuntimeException('annulé');
        });
    } catch (RuntimeException) {
    }
    $c = makeTicket($this->org);

    $year = now()->year;
    expect([$a->number, $b->number, $c->number])->toBe(["BXL-$year-00001", "BXL-$year-00002", "BXL-$year-00003"]);

    $other = inTenant($this->org['organization'], fn () => Store::factory()->create(['code' => 'LIE', 'organization_id' => $this->org['organization']->id]));
    $d = makeTicket(['store' => $other] + $this->org);
    expect($d->number)->toBe("LIE-$year-00001");
});

it('chiffre le code de déverrouillage et le réserve aux personnes autorisées', function () {
    $ticket = makeTicket($this->org, ['unlock_type' => 'pin', 'unlock_code' => '9876']);

    expect(DB::table('tickets')->where('id', $ticket->id)->value('unlock_code'))->not->toContain('9876')
        ->and($ticket->toArray())->not->toHaveKey('unlock_code');

    $sales = userWithRole($this->org['organization'], 'sales');
    $this->actingAs($sales)->postJson("/tickets/{$ticket->id}/unlock-code")->assertForbidden();

    $tech = userWithRole($this->org['organization'], 'technician');
    $this->actingAs($tech)->postJson("/tickets/{$ticket->id}/unlock-code")->assertOk()->assertJson(['code' => '9876']);

    inTenant($this->org['organization'], fn () => expect(AuditLog::where('action', 'tickets.unlock_code_viewed')->count())->toBe(1));
});

it('efface le code à la clôture et démarre la garantie à la restitution', function () {
    $ticket = makeTicket($this->org, ['unlock_type' => 'pin', 'unlock_code' => '1111']);

    $this->actingAs($this->org['manager'])->post("/tickets/{$ticket->id}/pickup", [])->assertRedirect();

    inTenant($this->org['organization'], function () use ($ticket) {
        $ticket->refresh();
        expect($ticket->closed_at)->not->toBeNull()
            ->and($ticket->picked_up_at)->not->toBeNull()
            ->and($ticket->hasUnlockCode())->toBeFalse()
            ->and($ticket->warranty_until->toDateString())->toBe(now()->addDays(90)->toDateString())
            ->and($ticket->status->is_closed)->toBeTrue();
    });
});

it('repère automatiquement un retour sous garantie', function () {
    $first = makeTicket($this->org);
    $this->actingAs($this->org['manager'])->post("/tickets/{$first->id}/pickup");

    $second = inTenant($this->org['organization'], fn () => app(TicketService::class)->create([
        'customer_id' => $first->customer_id, 'device_id' => $first->device_id, 'problem' => 'Même panne', 'unlock_type' => 'none',
    ], $this->org['store'], $this->org['manager']));

    expect($second->is_warranty)->toBeTrue()->and($second->warranty_parent_id)->toBe($first->id);
});

it('prévient le client par e-mail lors d\'un changement de statut prévu pour', function () {
    Notification::fake();
    $ticket = makeTicket($this->org);
    $ready = inTenant($this->org['organization'], fn () => TicketStatus::where('is_ready', true)->first());

    $this->actingAs($this->org['manager'])->post("/tickets/{$ticket->id}/status", ['status_id' => $ready->id])->assertRedirect();

    Notification::assertSentOnDemand(CustomerTicketMessage::class, fn ($n, $channels, $notifiable) => array_key_first($notifiable->routes['mail']) === $ticket->customer->email
        && str_contains($n->data['subject'], $ticket->number));

    inTenant($this->org['organization'], function () use ($ticket) {
        $ticket->refresh();
        expect($ticket->ready_at)->not->toBeNull()
            ->and($ticket->statusChanges()->latest('id')->first()->customer_notified)->toBeTrue();
    });
});

it('n\'envoie pas d\'e-mail à un client qui l\'a refusé', function () {
    Notification::fake();
    $ticket = makeTicket($this->org);
    inTenant($this->org['organization'], fn () => $ticket->customer->update(['accepts_email' => false]));
    $ready = inTenant($this->org['organization'], fn () => TicketStatus::where('is_ready', true)->first());

    $this->actingAs($this->org['manager'])->post("/tickets/{$ticket->id}/status", ['status_id' => $ready->id]);

    Notification::assertNothingSent();
});

it('cache les notes internes aux grades qui n\'y ont pas droit', function () {
    $ticket = makeTicket($this->org);
    inTenant($this->org['organization'], fn () => $ticket->notes()->create(['type' => 'internal', 'body' => 'Secret atelier']));

    $role = inTenant($this->org['organization'], function () {
        $r = Role::forCurrentOrganization()->where('name', 'sales')->first();
        $r->revokePermissionTo('tickets.internal_notes');

        return $r;
    });
    $sales = userWithRole($this->org['organization'], 'sales');

    $this->actingAs($sales)->get("/tickets/{$ticket->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Workshop/Tickets/Show')->has('notes', 0));

    $this->actingAs($sales)->post("/tickets/{$ticket->id}/notes", ['type' => 'internal', 'body' => 'x'])->assertForbidden();
});

it('enregistre le temps passé avec le chronomètre', function () {
    $ticket = makeTicket($this->org);
    $this->actingAs($this->org['manager'])->post("/tickets/{$ticket->id}/timer/start");
    $this->travel(25)->minutes();
    $this->actingAs($this->org['manager'])->post("/tickets/{$ticket->id}/timer/stop");

    inTenant($this->org['organization'], fn () => expect($ticket->timeEntries()->sum('minutes'))->toBe(25));
});

it('refuse un IMEI dont la clé de contrôle est fausse', function () {
    $customer = inTenant($this->org['organization'], fn () => Customer::create(['last_name' => 'Test', 'phone' => '0470000000']));

    $this->actingAs($this->org['manager'])->postJson("/customers/{$customer->id}/devices", ['type' => 'smartphone', 'imei' => '356938035643808'])
        ->assertStatus(422)->assertJsonValidationErrors('imei');
    $this->actingAs($this->org['manager'])->postJson("/customers/{$customer->id}/devices", ['type' => 'smartphone', 'imei' => '356938035643809'])
        ->assertOk();
});

it('retrouve l\'historique d\'un appareil par IMEI ou numéro de série', function () {
    $ticket = makeTicket($this->org);
    $serial = inTenant($this->org['organization'], fn () => $ticket->device->serial_number);

    $this->actingAs($this->org['manager'])->get('/devices?search='.strtolower($serial))
        ->assertInertia(fn ($page) => $page->has('devices', 1)->where('devices.0.id', $ticket->device_id));
});

it('limite les tickets aux magasins accessibles par l\'utilisateur', function () {
    $other = inTenant($this->org['organization'], fn () => Store::factory()->create(['code' => 'NAM', 'organization_id' => $this->org['organization']->id]));
    $ticket = makeTicket(['store' => $other] + $this->org);

    $tech = inTenant($this->org['organization'], function () {
        $u = User::factory()->create(['organization_id' => $this->org['organization']->id]);
        $u->assignRole('technician');
        $u->stores()->attach($this->org['store']->id);

        return $u;
    });

    $this->actingAs($tech)->get("/tickets/{$ticket->id}")->assertForbidden();
});

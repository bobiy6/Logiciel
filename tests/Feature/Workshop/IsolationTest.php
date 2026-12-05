<?php

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Device;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketAttachment;
use App\Modules\Workshop\Models\TicketNote;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Models\TimeEntry;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->a = provisionOrganization('Alpha');
    $this->b = provisionOrganization('Beta', 'FR');
    $this->ticketB = makeTicket($this->b);
    inTenant($this->b['organization'], function () {
        $this->ticketB->notes()->create(['type' => 'internal', 'body' => 'B']);
        $this->ticketB->timeEntries()->create(['user_id' => $this->b['manager']->id, 'started_at' => now(), 'ended_at' => now()->addMinute()]);
        $this->attachmentB = $this->ticketB->attachments()->create(['kind' => 'photo', 'path' => 'x.jpg', 'mime' => 'image/jpeg']);
    });
});

it('ne montre aucune donnée de l\'atelier sans organisation courante', function () {
    app(TenantContext::class)->clear();
    foreach ([Customer::class, Device::class, Ticket::class, TicketStatus::class, TicketNote::class, TimeEntry::class, TicketAttachment::class] as $model) {
        expect($model::count())->toBe(0, $model);
    }
});

it('isole chaque modèle de l\'atelier par organisation', function () {
    inTenant($this->a['organization'], function () {
        foreach ([Customer::class, Device::class, Ticket::class, TicketNote::class, TimeEntry::class, TicketAttachment::class] as $model) {
            expect($model::count())->toBe(0, $model);
        }
        expect(TicketStatus::pluck('organization_id')->unique()->all())->toBe([$this->a['organization']->id]);
    });
});

it('renvoie 404 pour les objets d\'une autre organisation', function () {
    $manager = $this->a['manager'];
    $this->actingAs($manager)->get("/tickets/{$this->ticketB->id}")->assertNotFound();
    $this->actingAs($manager)->get("/customers/{$this->ticketB->customer_id}")->assertNotFound();
    $this->actingAs($manager)->get("/devices/{$this->ticketB->device_id}")->assertNotFound();
    $this->actingAs($manager)->get("/attachments/{$this->attachmentB->id}")->assertNotFound();
    $this->actingAs($manager)->postJson("/tickets/{$this->ticketB->id}/unlock-code")->assertNotFound();
});

it('refuse de créer un ticket avec le client d\'une autre organisation', function () {
    $customerA = inTenant($this->a['organization'], fn () => Customer::create(['last_name' => 'A', 'phone' => '0470']));
    $deviceA = inTenant($this->a['organization'], fn () => $customerA->devices()->create(['type' => 'smartphone']));

    $this->actingAs($this->a['manager'])->post('/tickets', [
        'customer_id' => $this->ticketB->customer_id, 'device_id' => $deviceA->id, 'problem' => 'x', 'unlock_type' => 'none', 'priority' => 'normal',
    ])->assertSessionHasErrors(['customer_id', 'device_id']);
});

it('la recherche de clients ne renvoie que ceux de l\'organisation', function () {
    $this->actingAs($this->a['manager'])->getJson('/customers/lookup?q=Client')->assertOk()->assertJsonCount(0);
    $this->actingAs($this->b['manager'])->getJson('/customers/lookup?q=Client')->assertOk()->assertJsonCount(1);
});

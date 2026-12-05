<?php

use App\Modules\Core\Services\FeatureManager;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Portail');
    $this->ticket = makeTicket($this->org, ['unlock_type' => 'pin', 'unlock_code' => '4321', 'estimated_price' => 80]);
    inTenant($this->org['organization'], function () {
        $this->ticket->notes()->create(['type' => 'internal', 'body' => 'NOTE-INTERNE-SECRETE']);
        $this->ticket->notes()->create(['type' => 'to_customer', 'body' => 'Votre pièce est commandée']);
        $this->ticket->customer->update(['notes' => 'CLIENT-DIFFICILE']);
    });
    $this->token = inTenant($this->org['organization'], fn () => $this->ticket->public_token);
});

it('affiche le suivi au client sans données internes', function () {
    $response = $this->get("/suivi/{$this->token}")->assertOk();

    $response->assertInertia(fn ($page) => $page->component('Portal/Ticket')
        ->where('ticket.number', $this->ticket->number)
        ->has('messages', 1)
        ->where('messages.0.body', 'Votre pièce est commandée'));

    $props = json_encode($response->viewData('page')['props']);
    expect($props)->not->toContain('NOTE-INTERNE-SECRETE')
        ->not->toContain('CLIENT-DIFFICILE')
        ->not->toContain('4321')
        ->not->toContain('unlock')
        ->not->toContain('purchase');
});

it('renvoie 404 pour un lien inconnu ou mal formé', function () {
    $this->get('/suivi/'.str_repeat('a', 48))->assertNotFound();
    $this->get('/suivi/../../etc')->assertNotFound();
});

it('permet au client d\'envoyer un message au magasin', function () {
    $this->post("/suivi/{$this->token}/message", ['body' => 'Quand sera-t-il prêt ?'])->assertRedirect();

    inTenant($this->org['organization'], fn () => expect($this->ticket->notes()->where('type', 'from_customer')->value('body'))->toBe('Quand sera-t-il prêt ?'));
});

it('est inaccessible quand le portail est désactivé', function () {
    inTenant($this->org['organization'], fn () => app(FeatureManager::class)->set('portal', false));
    app()->forgetScopedInstances();

    $this->get("/suivi/{$this->token}")->assertNotFound();
});

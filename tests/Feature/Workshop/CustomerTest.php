<?php

use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Notifications\CustomerTicketMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Clients');
});

it('crée, recherche et modifie un client', function () {
    $this->actingAs($this->org['manager'])->post('/customers', [
        'type' => 'individual', 'first_name' => 'Léa', 'last_name' => 'Fontaine', 'phone' => '+32 470 12 34 56', 'accepts_email' => true,
    ])->assertRedirect();

    $this->actingAs($this->org['manager'])->getJson('/customers/lookup?q=0470123456')->assertJsonCount(1)->assertJsonPath('0.display_name', 'Léa Fontaine');
    $this->actingAs($this->org['manager'])->getJson('/customers/lookup?q=fontaine léa')->assertJsonCount(1);
});

it('exige un moyen de contact', function () {
    $this->actingAs($this->org['manager'])->post('/customers', ['type' => 'individual', 'last_name' => 'Sans contact'])
        ->assertSessionHasErrors('phone');
});

it('un technicien ne peut pas supprimer un client', function () {
    $customer = inTenant($this->org['organization'], fn () => Customer::create(['last_name' => 'X', 'phone' => '1']));
    $tech = userWithRole($this->org['organization'], 'technician');

    $this->actingAs($tech)->delete("/customers/{$customer->id}")->assertForbidden();
});

it('importe un fichier CSV en ignorant doublons et erreurs', function () {
    inTenant($this->org['organization'], fn () => Customer::create(['last_name' => 'Existant', 'email' => 'deja@example.test']));
    $csv = "Nom;Prénom;E-mail;Téléphone;Ville;Pays\nMartin;Paul;paul@example.test;0470 11 22 33;Namur;Belgique\nExistant;X;DEJA@example.test;;;\n;;mauvais;;;\nDurand;Anne;;0033 6 12 34 56 78;Lille;France\nDoublon;Fichier;paul@example.test;;;\n";
    $file = UploadedFile::fake()->createWithContent('clients.csv', mb_convert_encoding($csv, 'Windows-1252', 'UTF-8'));

    $preview = $this->actingAs($this->org['manager'])->post('/customers/import/preview', ['file' => $file])->assertOk();
    $preview->assertInertia(fn ($page) => $page->where('preview.counts', ['new' => 2, 'duplicate' => 2, 'error' => 1]));
    $token = $preview->viewData('page')['props']['preview']['token'];

    inTenant($this->org['organization'], fn () => expect(Customer::count())->toBe(1));

    $this->actingAs($this->org['manager'])->post('/customers/import', ['token' => $token])->assertRedirect('/customers');

    inTenant($this->org['organization'], function () {
        expect(Customer::count())->toBe(3)
            ->and(Customer::where('last_name', 'Durand')->first()->country_code)->toBe('FR')
            ->and(Customer::where('last_name', 'Martin')->first()->first_name)->toBe('Paul');
    });
});

it('relance les clients qui n\'ont pas récupéré leur appareil', function () {
    Notification::fake();
    $ticket = makeTicket($this->org);
    inTenant($this->org['organization'], function () use ($ticket) {
        $ticket->forceFill(['status_id' => TicketStatus::where('is_ready', true)->value('id'), 'ready_at' => now()->subDays(31)])->save();
    });

    $this->artisan('tickets:send-reminders')->assertSuccessful();
    $this->artisan('tickets:send-reminders')->assertSuccessful(); // pas de double envoi

    Notification::assertSentOnDemandTimes(CustomerTicketMessage::class, 1);
    inTenant($this->org['organization'], fn () => expect(Ticket::find($ticket->id)->reminder_stage)->toBe(1));
});

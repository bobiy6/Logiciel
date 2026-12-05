<?php

use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Models\ContractUsage;
use App\Modules\Contracts\Services\ContractService;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Workshop\Services\TicketService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Sales/helpers.php';
require_once __DIR__.'/../Workshop/helpers.php';

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
    inTenant($this->org['organization'], fn () => app(FeatureManager::class)->set('contracts', true));
    $this->customer = salesCustomer($this->org);
});

function makeContract(array $org, array $data = []): Contract
{
    return inTenant($org['organization'], function () use ($org, $data) {
        app(TenantContext::class)->setStore($org['store']);

        return app(ContractService::class)->create($data + [
            'customer_id' => $data['customer_id'], 'type' => 'maintenance', 'title' => 'Maintenance annuelle',
            'starts_on' => now()->toDateString(), 'duration_months' => 12, 'price' => '249', 'vat_code' => 'standard', 'included_minutes' => 360,
        ], $org['store'], $org['manager']);
    });
}

it('crée un contrat numéroté par magasin et par année, avec une fin calculée', function () {
    $this->actingAs($this->org['manager'])->post(route('contracts.store'), [
        'customer_id' => $this->customer->id, 'type' => 'support', 'title' => 'Assistance', 'starts_on' => '2026-01-15', 'duration_months' => 12,
        'price' => '390', 'vat_code' => 'standard', 'auto_renew' => true, 'notice_days' => 30, 'included_hours' => '10',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $second = makeContract($this->org, ['customer_id' => $this->customer->id, 'starts_on' => '2026-03-01']);

    inTenant($this->org['organization'], function () use ($second) {
        $first = Contract::orderBy('id')->first();
        expect($first->number)->toBe('BXL-CT2026-00001')->and($first->ends_on->toDateString())->toBe('2027-01-14')
            ->and($first->included_minutes)->toBe(600)
            ->and($second->number)->toBe('BXL-CT2026-00002');
    });
});

it('décompte le temps des tickets rattachés à la clôture et les imputations manuelles', function () {
    $contract = makeContract($this->org, ['customer_id' => $this->customer->id]);
    $ticket = makeTicket($this->org);
    inTenant($this->org['organization'], fn () => $ticket->forceFill(['customer_id' => $this->customer->id])->save());

    $this->actingAs($this->org['manager'])->put(route('tickets.contract', $ticket), ['contract_id' => $contract->id])->assertSessionHasNoErrors();
    inTenant($this->org['organization'], function () use ($ticket) {
        app(TenantContext::class)->setStore($this->org['store']);
        $ticket->timeEntries()->create(['user_id' => $this->org['manager']->id, 'started_at' => now()->subMinutes(75), 'ended_at' => now(), 'minutes' => 75]);
        app(TicketService::class)->pickup($ticket->fresh(), null, $this->org['manager']);
    });
    expect($contract->fresh()->used_minutes)->toBe(75);

    $this->actingAs($this->org['manager'])->post(route('contracts.usages.store', $contract), ['hours' => 1, 'minutes' => 30, 'description' => 'Assistance à distance'])->assertSessionHasNoErrors();
    expect($contract->fresh()->used_minutes)->toBe(165)->and($contract->fresh()->remainingMinutes())->toBe(195);

    $usage = inTenant($this->org['organization'], fn () => ContractUsage::where('description', 'Assistance à distance')->first());
    $this->actingAs($this->org['manager'])->delete(route('contracts.usages.destroy', [$contract, $usage]))->assertSessionHasNoErrors();
    expect($contract->fresh()->used_minutes)->toBe(75);
});

it('refuse de rattacher un ticket au contrat d\'un autre client', function () {
    $contract = makeContract($this->org, ['customer_id' => $this->customer->id]);
    $ticket = makeTicket($this->org);
    $this->actingAs($this->org['manager'])->put(route('tickets.contract', $ticket), ['contract_id' => $contract->id])->assertNotFound();
});

it('prépare la facture de la période une seule fois', function () {
    $contract = makeContract($this->org, ['customer_id' => $this->customer->id]);
    $this->actingAs($this->org['manager'])->post(route('contracts.invoice', $contract))->assertRedirect();
    inTenant($this->org['organization'], function () use ($contract) {
        $invoice = Invoice::firstOrFail();
        expect((float) $invoice->total_gross)->toBe(249.0)->and($contract->fresh()->invoice_id)->toBe($invoice->id);
        expect(fn () => app(ContractService::class)->invoice($contract->fresh(), $this->org['manager']))->toThrow(ValidationException::class);
    });
});

it('alerte le client avant l\'échéance, reconduit les contrats automatiques et fait expirer les autres', function () {
    Notification::fake();
    $soon = makeContract($this->org, ['customer_id' => $this->customer->id, 'starts_on' => now()->subMonths(12)->addDays(10)->toDateString()]);
    $renew = makeContract($this->org, ['customer_id' => $this->customer->id, 'starts_on' => now()->subMonths(12)->subDays(2)->toDateString(), 'auto_renew' => true]);
    $expire = makeContract($this->org, ['customer_id' => $this->customer->id, 'starts_on' => now()->subMonths(12)->subDays(2)->toDateString(), 'auto_renew' => false]);

    Artisan::call('contracts:process');

    expect($soon->fresh()->expiry_alert_sent_at)->not->toBeNull()
        ->and($renew->fresh()->status)->toBe('renewed')
        ->and($expire->fresh()->status)->toBe('expired');
    inTenant($this->org['organization'], function () use ($renew) {
        $next = Contract::where('renewed_from_id', $renew->id)->firstOrFail();
        expect($next->status)->toBe('active')->and($next->starts_on->toDateString())->toBe($renew->fresh()->ends_on->addDay()->toDateString())
            ->and($next->invoice_id)->not->toBeNull()->and($next->used_minutes)->toBe(0);
    });
    Notification::assertCount(1);

    Artisan::call('contracts:process'); // une seule alerte par période
    Notification::assertCount(1);
});

it('résilie avec un motif et affiche les pages', function () {
    $contract = makeContract($this->org, ['customer_id' => $this->customer->id, 'internal_notes' => 'Client exigeant']);
    $m = $this->actingAs($this->org['manager']);
    $m->get(route('contracts.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Contracts/Index')->has('contracts.data', 1));
    $m->get(route('contracts.show', $contract))->assertOk();
    $m->get(route('contracts.edit', $contract))->assertOk();
    $m->get(route('contracts.create'))->assertOk();
    expect($m->get(route('contracts.pdf', $contract))->assertOk()->headers->get('content-type'))->toBe('application/pdf');
    $m->get(route('customers.show', $this->customer))->assertInertia(fn ($p) => $p->has('contracts.items', 1));

    $m->post(route('contracts.cancel', $contract), [])->assertSessionHasErrors('reason');
    $m->post(route('contracts.cancel', $contract), ['reason' => 'Fin de collaboration'])->assertSessionHasNoErrors();
    expect($contract->fresh()->status)->toBe('cancelled');
});

it('montre le contrat sur le portail sans les notes internes', function () {
    $contract = makeContract($this->org, ['customer_id' => $this->customer->id, 'internal_notes' => 'SECRET-INTERNE']);
    $token = inTenant($this->org['organization'], fn () => Contract::whereKey($contract->id)->value('public_token'));
    $res = $this->get(route('portal.contract', $token))->assertOk()->assertInertia(fn ($p) => $p->component('Portal/Contract')->where('contract.number', $contract->number));
    expect($res->getContent())->not->toContain('SECRET-INTERNE');
    $this->get(route('portal.contract', str_repeat('a', 48)))->assertNotFound();
});

it('réserve les contrats aux droits et isole les organisations', function () {
    $contract = makeContract($this->org, ['customer_id' => $this->customer->id]);
    $tech = userWithRole($this->org['organization'], 'technician');
    $this->actingAs($tech)->get(route('contracts.show', $contract))->assertOk();
    $this->actingAs($tech)->post(route('contracts.cancel', $contract), ['reason' => 'x'])->assertForbidden();

    $other = provisionOrganization('Beta', 'FR');
    inTenant($other['organization'], function () {
        app(FeatureManager::class)->set('contracts', true);
        expect(Contract::count())->toBe(0)->and(ContractUsage::count())->toBe(0);
    });
    $this->actingAs($other['manager'])->get(route('contracts.show', $contract))->assertNotFound();
});

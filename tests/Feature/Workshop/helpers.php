<?php

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Services\TicketService;

/** Crée client + appareil + ticket dans l'organisation donnée. */
function makeTicket(array $org, array $attributes = [], ?User $by = null): Ticket
{
    return inTenant($org['organization'], function () use ($org, $attributes, $by) {
        app(TenantContext::class)->setStore($org['store']);
        $customer = Customer::create(['first_name' => 'Jean', 'last_name' => 'Client', 'email' => 'jean-'.uniqid().'@example.test', 'phone' => '0470'.random_int(100000, 999999)]);
        $device = $customer->devices()->create(['type' => 'smartphone', 'brand' => 'Apple', 'model' => 'iPhone 12', 'serial_number' => 'SN'.uniqid()]);

        return app(TicketService::class)->create($attributes + [
            'customer_id' => $customer->id, 'device_id' => $device->id, 'problem' => 'Écran cassé', 'unlock_type' => 'none',
        ], $org['store'], $by ?? $org['manager']);
    });
}

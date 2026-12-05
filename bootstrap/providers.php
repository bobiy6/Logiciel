<?php

use App\Modules\Appointments\AppointmentsServiceProvider;
use App\Modules\Contracts\ContractsServiceProvider;
use App\Modules\Core\CoreServiceProvider;
use App\Modules\Inventory\InventoryServiceProvider;
use App\Modules\Loyalty\LoyaltyServiceProvider;
use App\Modules\Messaging\MessagingServiceProvider;
use App\Modules\Pos\PosServiceProvider;
use App\Modules\Sales\SalesServiceProvider;
use App\Modules\Workshop\WorkshopServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    WorkshopServiceProvider::class,
    SalesServiceProvider::class,
    InventoryServiceProvider::class,
    LoyaltyServiceProvider::class,
    ContractsServiceProvider::class,
    PosServiceProvider::class,
    MessagingServiceProvider::class,
    AppointmentsServiceProvider::class,
    HorizonServiceProvider::class,
];

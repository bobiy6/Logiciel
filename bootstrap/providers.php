<?php

use App\Modules\Core\CoreServiceProvider;
use App\Modules\Inventory\InventoryServiceProvider;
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
    HorizonServiceProvider::class,
];

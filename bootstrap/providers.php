<?php

use App\Modules\Core\CoreServiceProvider;
use App\Modules\Workshop\WorkshopServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    WorkshopServiceProvider::class,
    HorizonServiceProvider::class,
];

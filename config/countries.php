<?php

use App\Modules\Core\Countries\Belgium;
use App\Modules\Core\Countries\France;

/*
| Packs pays disponibles. Ajouter un pays = créer une classe qui implémente
| App\Modules\Core\Countries\CountryPack et l'ajouter ici.
*/

return [
    'packs' => [
        'BE' => Belgium::class,
        'FR' => France::class,
    ],
];

<?php

namespace Database\Factories;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    protected $model = Store::class;

    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'code' => strtoupper(fake()->unique()->bothify('M###')),
            'name' => 'Magasin '.fake()->city(),
            'country_code' => 'BE',
            'legal_name' => fake()->company(),
            'legal_form' => 'SRL',
            'company_number' => '0403.170.701',
            'vat_number' => 'BE0403170701',
            'street' => fake()->streetAddress(),
            'postal_code' => '1000',
            'city' => 'Bruxelles',
            'legal' => [],
            'locale' => 'fr_BE',
            'timezone' => 'Europe/Brussels',
            'currency' => 'EUR',
            'is_active' => true,
        ];
    }

    public function france(): static
    {
        return $this->state(fn () => [
            'country_code' => 'FR',
            'company_number' => '732829320',
            'vat_number' => 'FR44732829320',
            'postal_code' => '75001',
            'city' => 'Paris',
            'legal' => ['siret' => '73282932000074'],
            'locale' => 'fr_FR',
            'timezone' => 'Europe/Paris',
        ]);
    }
}

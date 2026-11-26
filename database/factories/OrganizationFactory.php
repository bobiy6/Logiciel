<?php

namespace Database\Factories;

use App\Modules\Core\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'email' => fake()->companyEmail(),
            'default_country' => 'BE',
            'locale' => 'fr_BE',
            'timezone' => 'Europe/Brussels',
            'is_active' => true,
        ];
    }
}

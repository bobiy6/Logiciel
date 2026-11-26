<?php

namespace App\Modules\Core\Countries;

use InvalidArgumentException;

class CountryRegistry
{
    /** @var array<string, CountryPack> */
    private array $packs = [];

    /**
     * @param  array<string, class-string<CountryPack>>  $packs
     */
    public function __construct(array $packs)
    {
        foreach ($packs as $code => $class) {
            $this->packs[strtoupper($code)] = app($class);
        }
    }

    public function get(string $code): CountryPack
    {
        return $this->packs[strtoupper($code)]
            ?? throw new InvalidArgumentException("Pays non pris en charge : {$code}");
    }

    public function has(string $code): bool
    {
        return isset($this->packs[strtoupper($code)]);
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_keys($this->packs);
    }

    /** @return list<array{code: string, name: string}> */
    public function options(): array
    {
        return array_values(array_map(
            fn (CountryPack $p) => ['code' => $p->code(), 'name' => $p->name(), 'company_number_label' => $p->companyNumberLabel(), 'legal_fields' => $p->storeLegalFields()],
            $this->packs
        ));
    }
}

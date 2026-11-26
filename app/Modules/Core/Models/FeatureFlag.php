<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class FeatureFlag extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['key', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}

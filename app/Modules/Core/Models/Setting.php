<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['store_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}

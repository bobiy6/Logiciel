<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class InvoiceLine extends Model
{
    use BelongsToOrganization, SalesLine;

    protected $fillable = [
        'invoice_id', 'position', 'product_id', 'product_type', 'description', 'quantity', 'unit_price', 'discount_percent',
        'vat_code', 'vat_rate', 'vat_scheme', 'total', 'net_amount', 'vat_amount', 'unit_cost',
    ];
}

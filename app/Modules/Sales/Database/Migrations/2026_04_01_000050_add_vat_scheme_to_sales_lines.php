<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Régime de TVA d'une ligne : null = normal, « margin » = régime particulier des biens d'occasion
 * (TVA calculée sur la marge, jamais affichée au client).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['quote_lines', 'invoice_lines'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('vat_scheme', 10)->nullable()->after('vat_rate');
            });
        }
        Schema::table('products', function (Blueprint $t) {
            $t->string('vat_scheme', 10)->default('normal')->after('vat_code');
            $t->boolean('track_stock')->default(false)->after('vat_scheme');
        });
        DB::table('products')->where('type', 'goods')->update(['track_stock' => true]);
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['vat_scheme', 'track_stock']));
        foreach (['quote_lines', 'invoice_lines'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('vat_scheme'));
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('legal_form', 60)->nullable()->after('company_name');
            $table->string('company_number', 30)->nullable()->after('legal_form');
            $table->timestamp('vat_checked_at')->nullable()->after('vat_number');
            $table->string('vat_check_name')->nullable()->after('vat_checked_at');
            $table->string('billing_email')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['legal_form', 'company_number', 'vat_checked_at', 'vat_check_name', 'billing_email']);
        });
    }
};

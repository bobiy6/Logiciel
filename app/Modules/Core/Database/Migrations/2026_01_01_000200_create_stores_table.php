<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            // Code court, utilisé plus tard dans la numérotation des documents (ex. « BXL »).
            $table->string('code', 10);
            $table->string('name');
            // Le pays choisi à la création active le pack pays ; il ne change plus ensuite.
            $table->char('country_code', 2);
            $table->string('legal_name');
            $table->string('legal_form', 60)->nullable();
            $table->string('company_number', 30)->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->boolean('vat_subject')->default(true);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website')->nullable();
            $table->string('street')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city')->nullable();
            // Champs légaux propres au pays (SIRET, APE, RPM, IBAN...) — définis par le pack pays.
            $table->jsonb('legal')->default('{}');
            $table->string('locale', 10);
            $table->string('timezone', 64);
            $table->char('currency', 3)->default('EUR');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['organization_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};

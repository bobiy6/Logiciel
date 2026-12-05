<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->default('individual'); // individual | company
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('company_name')->nullable();
            $table->string('vat_number', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('phone_normalized', 40)->nullable();
            $table->string('mobile', 40)->nullable();
            $table->string('street')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->text('notes')->nullable(); // interne, jamais exposé au portail
            $table->boolean('accepts_email')->default(true); // suivi de réparation
            $table->boolean('accepts_sms')->default(false);
            $table->boolean('accepts_marketing')->default(false);
            $table->string('source', 30)->nullable(); // manuel, import, portail
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'email']);
            $table->index(['organization_id', 'phone_normalized']);
            $table->index(['organization_id', 'last_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};

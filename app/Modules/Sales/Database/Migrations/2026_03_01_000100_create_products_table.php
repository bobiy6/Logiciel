<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->default('goods'); // goods | service
            $table->string('sku', 60)->nullable();
            $table->string('barcode', 60)->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category', 80)->nullable();
            $table->string('brand', 80)->nullable();
            $table->decimal('price', 12, 2)->default(0); // prix de vente TVA comprise
            $table->string('vat_code', 30)->default('standard');
            $table->decimal('cost_price', 12, 4)->nullable(); // prix d'achat HTVA (jamais exposé au client)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'name']);
            $table->index(['organization_id', 'barcode']);
            $table->unique(['organization_id', 'sku']);
        });

        Schema::create('repair_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('device_type', 30)->nullable();
            $table->string('brand', 80);
            $table->string('model', 120)->nullable(); // vide = tous les modèles de la marque
            $table->string('label'); // « Remplacement écran »
            $table->decimal('price', 12, 2); // TVA comprise
            $table->string('vat_code', 30)->default('standard');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete(); // pièce associée
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['organization_id', 'brand', 'model']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_prices');
        Schema::dropIfExists('products');
    }
};

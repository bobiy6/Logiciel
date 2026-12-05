<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website')->nullable();
            $table->string('vat_number', 30)->nullable();
            $table->string('street')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('country_code', 2)->default('BE');
            $table->string('customer_account', 60)->nullable(); // notre numéro de client chez lui
            $table->unsignedSmallInteger('payment_terms_days')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'name']);
        });

        Schema::table('products', function (Blueprint $t) {
            $t->foreignId('supplier_id')->nullable()->after('cost_price')->constrained()->nullOnDelete();
            $t->string('supplier_sku', 80)->nullable()->after('supplier_id');
        });

        // Stock par magasin (valeur mise en cache, recalculable depuis les mouvements : stock:verify).
        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 12, 3)->default(0);
            $table->decimal('reserved', 12, 3)->default(0);
            $table->decimal('min_quantity', 12, 3)->nullable();     // seuil d'alerte
            $table->decimal('reorder_quantity', 12, 3)->nullable(); // quantité habituelle de commande
            $table->string('location', 60)->nullable();             // emplacement (tiroir, étagère)
            $table->timestamps();
            $table->unique(['store_id', 'product_id']);
            $table->index(['organization_id', 'product_id']);
        });

        // Journal des mouvements : ajout seul (trigger).
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // receipt, sale, return, ticket_use, adjustment, transfer_in, transfer_out, buyback, initial
            $table->decimal('quantity', 12, 3); // signé
            $table->decimal('balance_after', 12, 3);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->nullableMorphs('source');
            $table->string('reference')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['store_id', 'product_id', 'id']);
        });

        Schema::create('ticket_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0); // prix de vente TVAC au moment de l'ajout
            $table->string('status', 20)->default('reserved'); // awaiting, ordered, reserved, consumed, released
            $table->unsignedBigInteger('purchase_order_line_id')->nullable();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('consumed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['ticket_id', 'status']);
            $table->index(['store_id', 'product_id', 'status']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_movements_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Le journal des mouvements de stock est en ajout seul (corrigez par un nouveau mouvement).'
                    USING ERRCODE = 'integrity_constraint_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER stock_movements_append_only
                BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION stock_movements_append_only();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS stock_movements_append_only ON stock_movements; DROP FUNCTION IF EXISTS stock_movements_append_only();');
        Schema::dropIfExists('ticket_parts');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
        Schema::table('products', function (Blueprint $t) {
            $t->dropConstrainedForeignId('supplier_id');
            $t->dropColumn('supplier_sku');
        });
        Schema::dropIfExists('suppliers');
    }
};

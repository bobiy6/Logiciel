<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rachats d'occasion = registre de police (livre de police) : numérotation sans trou,
 * aucune suppression, données d'identification figées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buybacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('number', 40);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            // Vendeur (copie figée)
            $table->string('seller_name');
            $table->string('seller_address', 500);
            $table->date('seller_birth_date')->nullable();
            $table->string('id_type', 30);
            $table->text('id_number'); // chiffré
            $table->date('id_expires_at')->nullable();
            $table->string('id_photo_path')->nullable();
            // Objet
            $table->string('device_type', 30)->nullable();
            $table->string('brand', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->string('imei', 30)->nullable();
            $table->text('description');
            $table->string('condition', 20)->default('good'); // as_new, good, fair, for_parts
            $table->string('accessories')->nullable();
            // Paiement
            $table->decimal('purchase_price', 12, 2);
            $table->string('payment_method', 20);
            $table->string('signature_path')->nullable();
            $table->timestamp('purchased_at');
            // Suivi (seules colonnes modifiables)
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('in_stock'); // in_stock, sold
            $table->foreignId('sold_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->timestamp('sold_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['store_id', 'number']);
            $table->index(['organization_id', 'imei']);
            $table->index(['organization_id', 'serial_number']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION buybacks_protect() RETURNS trigger AS $$
            DECLARE
                tracking text[] := ARRAY['product_id', 'status', 'sold_invoice_id', 'sold_at', 'notes', 'id_photo_path', 'signature_path', 'updated_at'];
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Registre des rachats (%) : suppression interdite.', OLD.number
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;
                IF (to_jsonb(NEW) - tracking) IS DISTINCT FROM (to_jsonb(OLD) - tracking) THEN
                    RAISE EXCEPTION 'Registre des rachats (%) : les données enregistrées sont figées.', OLD.number
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER buybacks_protect
                BEFORE UPDATE OR DELETE ON buybacks
                FOR EACH ROW EXECUTE FUNCTION buybacks_protect();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS buybacks_protect ON buybacks; DROP FUNCTION IF EXISTS buybacks_protect();');
        Schema::dropIfExists('buybacks');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Caisse : caisses, sessions (ouverture / clôture Z), tickets de caisse figés et chaînés,
 * mouvements d'espèces. Inaltérabilité garantie par la base (triggers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('register_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('register_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->default('open'); // open, closed
            $table->string('number', 40)->nullable();        // rapport Z, attribué à la clôture
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedInteger('sequence')->nullable();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at');
            $table->decimal('opening_float', 12, 2)->default(0);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('cash_difference', 12, 2)->nullable();
            $table->decimal('total_gross', 12, 2)->nullable();
            $table->decimal('grand_total', 14, 2)->nullable(); // grand total perpétuel du magasin
            $table->jsonb('report')->nullable();              // ventilations figées à la clôture
            $table->text('closing_notes')->nullable();
            $table->string('previous_hash', 64)->nullable();
            $table->string('hash', 64)->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'number']);
            $table->index(['register_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX register_sessions_one_open ON register_sessions (register_id) WHERE status = 'open'");

        Schema::create('pos_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('register_id')->constrained()->restrictOnDelete();
            $table->foreignId('register_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 10)->default('sale'); // sale, refund
            $table->foreignId('refunded_sale_id')->nullable()->constrained('pos_sales')->restrictOnDelete();
            $table->string('number', 40);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->timestamp('issued_at');
            $table->decimal('total_net', 12, 2);
            $table->decimal('total_vat', 12, 2);
            $table->decimal('total_gross', 12, 2);
            $table->jsonb('vat_breakdown');
            $table->jsonb('payments');      // [{method, label, amount}]
            $table->decimal('cash_given', 12, 2)->nullable();
            $table->decimal('change_given', 12, 2)->nullable();
            $table->jsonb('seller');        // copie des données du magasin
            $table->jsonb('buyer')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('print_count')->default(0);
            $table->string('previous_hash', 64)->nullable();
            $table->string('hash', 64);
            $table->timestamps();
            $table->unique(['store_id', 'number']);
            $table->index(['organization_id', 'issued_at']);
        });

        Schema::create('pos_sale_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_sale_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('refunded_line_id')->nullable()->constrained('pos_sale_lines')->nullOnDelete();
            $table->string('product_type', 20)->default('goods');
            $table->string('description');
            $table->decimal('quantity', 10, 3);
            $table->decimal('unit_price', 12, 4); // TVAC
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->string('vat_code', 30);
            $table->decimal('vat_rate', 5, 2);
            $table->string('vat_scheme', 10)->default('normal');
            $table->decimal('unit_cost', 12, 4)->nullable(); // interne (régime de la marge), jamais imprimé
            $table->decimal('total', 12, 2);
            $table->decimal('net_amount', 12, 2);
            $table->decimal('vat_amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('register_session_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // in, out
            $table->decimal('amount', 12, 2);
            $table->string('reason');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('register_session_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
        });

        Schema::table('buybacks', function (Blueprint $table) {
            $table->foreignId('sold_pos_sale_id')->nullable()->after('sold_invoice_id')->constrained('pos_sales')->nullOnDelete();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pos_sales_protect() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ticket de caisse % : suppression interdite.', OLD.number USING ERRCODE = 'integrity_constraint_violation';
                END IF;
                IF (to_jsonb(NEW) - ARRAY['print_count', 'updated_at']) IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['print_count', 'updated_at']) THEN
                    RAISE EXCEPTION 'Ticket de caisse % : document figé, corrigez par un remboursement.', OLD.number USING ERRCODE = 'integrity_constraint_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER pos_sales_protect BEFORE UPDATE OR DELETE ON pos_sales FOR EACH ROW EXECUTE FUNCTION pos_sales_protect();

            CREATE OR REPLACE FUNCTION pos_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Données de caisse en ajout seul (%) : modification interdite.', TG_TABLE_NAME USING ERRCODE = 'integrity_constraint_violation';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER pos_sale_lines_protect BEFORE UPDATE OR DELETE ON pos_sale_lines FOR EACH ROW EXECUTE FUNCTION pos_append_only();
            CREATE TRIGGER cash_movements_protect BEFORE UPDATE OR DELETE ON cash_movements FOR EACH ROW EXECUTE FUNCTION pos_append_only();

            CREATE OR REPLACE FUNCTION register_sessions_protect() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Session de caisse : suppression interdite.' USING ERRCODE = 'integrity_constraint_violation';
                END IF;
                IF OLD.status = 'closed' AND (to_jsonb(NEW) - ARRAY['updated_at']) IS DISTINCT FROM (to_jsonb(OLD) - ARRAY['updated_at']) THEN
                    RAISE EXCEPTION 'Rapport Z % : clôture figée.', OLD.number USING ERRCODE = 'integrity_constraint_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER register_sessions_protect BEFORE UPDATE OR DELETE ON register_sessions FOR EACH ROW EXECUTE FUNCTION register_sessions_protect();

            CREATE OR REPLACE FUNCTION buybacks_protect() RETURNS trigger AS $$
            DECLARE
                tracking text[] := ARRAY['product_id', 'status', 'sold_invoice_id', 'sold_pos_sale_id', 'sold_at', 'notes', 'id_photo_path', 'signature_path', 'updated_at'];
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
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS pos_sales_protect ON pos_sales; DROP FUNCTION IF EXISTS pos_sales_protect();
            DROP TRIGGER IF EXISTS pos_sale_lines_protect ON pos_sale_lines; DROP TRIGGER IF EXISTS cash_movements_protect ON cash_movements;
            DROP FUNCTION IF EXISTS pos_append_only();
            DROP TRIGGER IF EXISTS register_sessions_protect ON register_sessions; DROP FUNCTION IF EXISTS register_sessions_protect();
        SQL);
        Schema::table('buybacks', fn (Blueprint $t) => $t->dropConstrainedForeignId('sold_pos_sale_id'));
        Schema::table('payments', fn (Blueprint $t) => $t->dropConstrainedForeignId('register_session_id'));
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('pos_sale_lines');
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('register_sessions');
        Schema::dropIfExists('registers');
    }
};

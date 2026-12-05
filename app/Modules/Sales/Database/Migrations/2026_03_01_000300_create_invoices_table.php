<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Factures et notes de crédit (même table, colonne type).
 *
 * Règle non négociable : une fois émis (status <> 'draft'), un document comptable ne peut
 * plus être modifié ni supprimé. Garanti ici par des triggers PostgreSQL : seules les
 * colonnes de suivi du paiement restent modifiables. Les lignes d'un document émis sont
 * figées elles aussi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('type', 20)->default('invoice'); // invoice | credit_note
            $table->string('status', 20)->default('draft'); // draft | issued
            $table->string('number', 40)->nullable(); // attribué à l'émission
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedInteger('sequence')->nullable();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('credited_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->boolean('is_deposit')->default(false);
            $table->string('price_mode', 10)->default('gross');
            $table->string('vat_regime', 20)->default('normal');
            $table->date('issue_date')->nullable();
            $table->date('supply_date')->nullable(); // date de prestation / livraison
            $table->date('due_date')->nullable();
            $table->string('title')->nullable();
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->decimal('total_net', 12, 2)->default(0);
            $table->decimal('total_vat', 12, 2)->default(0);
            $table->decimal('total_gross', 12, 2)->default(0);
            $table->jsonb('vat_breakdown')->default('[]');
            $table->jsonb('seller')->nullable(); // copie à l'émission
            $table->jsonb('buyer')->nullable(); // copie à l'émission
            $table->jsonb('mentions')->nullable(); // mentions légales figées
            $table->string('payment_reference', 60)->nullable();
            $table->string('rules_version', 20)->nullable();
            $table->string('previous_hash', 64)->nullable();
            $table->string('hash', 64)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('public_token', 64)->unique();
            // Suivi (modifiable après émission)
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->decimal('amount_credited', 12, 2)->default(0);
            $table->string('payment_status', 20)->default('unpaid'); // unpaid | partial | paid
            $table->timestamp('paid_at')->nullable();
            $table->unsignedSmallInteger('reminder_count')->default(0);
            $table->timestamp('last_reminder_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'type', 'number']);
            $table->index(['organization_id', 'type', 'status']);
            $table->index(['organization_id', 'issue_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_type', 20)->default('goods');
            $table->text('description');
            $table->decimal('quantity', 10, 3)->default(1);
            $table->decimal('unit_price', 12, 4)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->string('vat_code', 30);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->decimal('vat_amount', 12, 2)->default(0);
            $table->decimal('unit_cost', 12, 4)->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->date('paid_on');
            $table->string('reference')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'paid_on']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION invoices_protect_issued() RETURNS trigger AS $$
            DECLARE
                tracking text[] := ARRAY['amount_paid', 'amount_credited', 'payment_status', 'paid_at',
                    'reminder_count', 'last_reminder_at', 'sent_at', 'pdf_path', 'updated_at'];
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF OLD.status <> 'draft' THEN
                        RAISE EXCEPTION 'Document comptable émis (%) : suppression interdite.', OLD.number
                            USING ERRCODE = 'integrity_constraint_violation';
                    END IF;
                    RETURN OLD;
                END IF;

                IF OLD.status <> 'draft' AND (to_jsonb(NEW) - tracking) IS DISTINCT FROM (to_jsonb(OLD) - tracking) THEN
                    RAISE EXCEPTION 'Document comptable émis (%) : modification interdite, utilisez une note de crédit.', OLD.number
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER invoices_protect_issued
                BEFORE UPDATE OR DELETE ON invoices
                FOR EACH ROW EXECUTE FUNCTION invoices_protect_issued();

            CREATE OR REPLACE FUNCTION invoice_lines_protect_issued() RETURNS trigger AS $$
            DECLARE
                parent_status text;
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') THEN
                    SELECT status INTO parent_status FROM invoices WHERE id = OLD.invoice_id;
                    IF parent_status IS NOT NULL AND parent_status <> 'draft' THEN
                        RAISE EXCEPTION 'Les lignes d''un document comptable émis sont figées.'
                            USING ERRCODE = 'integrity_constraint_violation';
                    END IF;
                END IF;
                IF TG_OP IN ('INSERT', 'UPDATE') THEN
                    SELECT status INTO parent_status FROM invoices WHERE id = NEW.invoice_id;
                    IF parent_status IS NOT NULL AND parent_status <> 'draft' THEN
                        RAISE EXCEPTION 'Les lignes d''un document comptable émis sont figées.'
                            USING ERRCODE = 'integrity_constraint_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                RETURN OLD;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER invoice_lines_protect_issued
                BEFORE INSERT OR UPDATE OR DELETE ON invoice_lines
                FOR EACH ROW EXECUTE FUNCTION invoice_lines_protect_issued();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS invoice_lines_protect_issued ON invoice_lines; DROP FUNCTION IF EXISTS invoice_lines_protect_issued();');
        DB::unprepared('DROP TRIGGER IF EXISTS invoices_protect_issued ON invoices; DROP FUNCTION IF EXISTS invoices_protect_issued();');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};

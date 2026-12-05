<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->decimal('points_credit', 12, 2)->nullable(); // points crédités au client quand l'article (pack) est vendu
            $t->boolean('payable_with_points')->default(false); // service que le client peut régler avec ses points
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->decimal('points_balance', 12, 2)->default(0); // copie du dernier solde du journal (vérifiée par points:verify)
        });

        Schema::create('point_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $t->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->constrained()->restrictOnDelete();
            $t->string('type', 20); // purchase, use, refund, cancel, adjustment, expiration
            $t->decimal('points', 12, 2); // signé
            $t->decimal('balance_after', 12, 2);
            $t->string('reason', 255)->nullable();
            $t->nullableMorphs('source');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestampTz('created_at')->useCurrent();
            $t->index(['organization_id', 'customer_id', 'id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION point_transactions_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Le journal des points est en ajout seul (corrigez par un ajustement).'
                    USING ERRCODE = 'integrity_constraint_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER point_transactions_append_only
                BEFORE UPDATE OR DELETE ON point_transactions
                FOR EACH ROW EXECUTE FUNCTION point_transactions_append_only();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS point_transactions_append_only ON point_transactions; DROP FUNCTION IF EXISTS point_transactions_append_only();');
        Schema::dropIfExists('point_transactions');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('points_balance'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['points_credit', 'payable_with_points']));
    }
};

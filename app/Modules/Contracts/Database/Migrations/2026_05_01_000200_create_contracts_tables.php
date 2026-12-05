<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->string('number', 40);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->string('type', 20)->default('maintenance'); // maintenance, support, other
            $table->string('title');
            $table->text('description')->nullable();        // conditions visibles par le client
            $table->text('internal_notes')->nullable();     // jamais exposé au portail
            $table->string('status', 20)->default('active'); // active, expired, renewed, cancelled
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('duration_months')->default(12);
            $table->decimal('price', 12, 2)->default(0);     // TVAC, pour la période
            $table->string('vat_code', 20)->default('standard');
            $table->boolean('auto_renew')->default(false);
            $table->unsignedSmallInteger('notice_days')->default(30);
            $table->unsignedInteger('included_minutes')->nullable(); // null = illimité / non suivi
            $table->unsignedInteger('used_minutes')->default(0);
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('renewed_from_id')->nullable()->constrained('contracts')->nullOnDelete();
            $table->string('public_token', 64)->unique();
            $table->timestamp('expiry_alert_sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['store_id', 'number']);
            $table->index(['organization_id', 'status', 'ends_on']);
        });

        Schema::create('contract_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->date('used_on');
            $table->unsignedInteger('minutes');
            $table->string('description');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['contract_id', 'used_on']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('device_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tickets', fn (Blueprint $t) => $t->dropConstrainedForeignId('contract_id'));
        Schema::dropIfExists('contract_usages');
        Schema::dropIfExists('contracts');
    }
};

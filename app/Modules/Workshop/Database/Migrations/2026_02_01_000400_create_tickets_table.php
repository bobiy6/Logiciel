<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('number', 40);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('device_id')->constrained()->restrictOnDelete();
            $table->foreignId('status_id')->constrained('ticket_statuses')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 10)->default('normal'); // low, normal, high, urgent
            $table->text('problem');
            $table->text('diagnosis')->nullable();
            $table->text('accessories')->nullable();
            $table->jsonb('checklist')->nullable();
            $table->string('unlock_type', 20)->nullable(); // none, pin, password, pattern
            $table->text('unlock_code')->nullable();       // chiffré (APP_KEY), effacé à la clôture
            $table->decimal('estimated_price', 10, 2)->nullable();
            $table->decimal('deposit_amount', 10, 2)->nullable();
            $table->date('due_at')->nullable();
            $table->string('intake_signature_path')->nullable();
            $table->timestamp('intake_signed_at')->nullable();
            $table->string('pickup_signature_path')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->date('warranty_until')->nullable();
            $table->boolean('is_warranty')->default(false);
            $table->foreignId('warranty_parent_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->string('public_token', 64)->unique();
            $table->unsignedSmallInteger('reminder_stage')->default(0);
            $table->timestamp('last_reminder_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['store_id', 'number']);
            $table->index(['organization_id', 'status_id']);
            $table->index(['organization_id', 'device_id']);
        });

        Schema::create('ticket_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_status_id')->nullable()->constrained('ticket_statuses')->nullOnDelete();
            $table->foreignId('to_status_id')->constrained('ticket_statuses')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('customer_notified')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('ticket_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // internal | to_customer | from_customer | system
            $table->text('body');
            $table->string('author_name')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('photo'); // intake | photo | document
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->boolean('visible_to_customer')->default(false);
            $table->timestamps();
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('minutes')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['ticket_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('ticket_notes');
        Schema::dropIfExists('ticket_status_changes');
        Schema::dropIfExists('tickets');
    }
};

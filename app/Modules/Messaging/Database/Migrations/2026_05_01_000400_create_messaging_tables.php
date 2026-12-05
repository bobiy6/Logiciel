<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_statuses', function (Blueprint $table) {
            $table->boolean('notify_sms')->default(false)->after('customer_message');
            $table->string('sms_message', 320)->nullable()->after('notify_sms');
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);              // status, manual, review, appointment, test
            $table->string('channel', 10);           // sms, whatsapp
            $table->string('to', 32);
            $table->text('body');
            $table->string('status', 10)->default('queued'); // queued, sent, failed
            $table->string('provider', 20);
            $table->string('provider_id', 80)->nullable();
            $table->string('error')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
            $table->index(['ticket_id']);
        });

        Schema::create('review_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 10);           // sms, whatsapp, email
            $table->string('status', 10)->default('pending'); // pending, sent, skipped
            $table->timestamp('send_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'status', 'send_at']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_requests');
        Schema::dropIfExists('sms_messages');
        Schema::table('ticket_statuses', fn (Blueprint $t) => $t->dropColumn(['notify_sms', 'sms_message']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('color', 20)->default('slate');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_default')->default(false);   // statut d'un nouveau ticket
            $table->boolean('is_ready')->default(false);     // appareil prêt à être récupéré (relances)
            $table->boolean('is_closed')->default(false);    // ticket terminé
            $table->boolean('notify_customer')->default(false);
            $table->text('customer_message')->nullable();    // texte de l'e-mail envoyé au client
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_statuses');
    }
};

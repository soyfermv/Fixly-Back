<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resident_item_states', function (Blueprint $table) {
            $table->uuid('reminder_token')->nullable();
            $table->index(['recordar_en', 'id'], 'resident_reminders_due');
        });
        Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resident_item_state_id')->constrained()->cascadeOnDelete();
            $table->uuid('reminder_token')->unique();
            $table->string('status', 16)->default('pending');
            $table->timestamp('scheduled_at');
            $table->timestamp('available_at');
            $table->uuid('lease_token')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('titulo');
            $table->text('descripcion');
            $table->json('acknowledged_subscriptions')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at', 'id'], 'reminder_deliveries_ready');
            $table->index(['status', 'scheduled_at'], 'reminder_deliveries_lag');
            $table->index(['status', 'finished_at'], 'reminder_deliveries_retention');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_deliveries');
        Schema::table('resident_item_states', function (Blueprint $table) {
            $table->dropIndex('resident_reminders_due');
            $table->dropColumn('reminder_token');
        });
    }
};

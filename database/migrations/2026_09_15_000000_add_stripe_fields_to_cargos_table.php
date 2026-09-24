<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('cargos', 'stripe_payment_intent_id')) {
            Schema::table('cargos', function (Blueprint $table) {
                $table->string('stripe_payment_intent_id')->nullable()->unique();
                $table->string('stripe_payment_status')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cargos', 'stripe_payment_intent_id')) {
            Schema::table('cargos', function (Blueprint $table) {
                $table->dropUnique(['stripe_payment_intent_id']);
                $table->dropColumn(['stripe_payment_intent_id', 'stripe_payment_status']);
            });
        }
    }
};

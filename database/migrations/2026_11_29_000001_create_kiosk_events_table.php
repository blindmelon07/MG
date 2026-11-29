<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anonymous kiosk activity for the reports: pages opened and the places,
     * offices and people visitors searched for. No personal data.
     */
    public function up(): void
    {
        Schema::create('kiosk_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('session_id', 64)->index();
            $table->string('source', 10);
            $table->string('kiosk', 100)->nullable();
            $table->string('type', 20);
            $table->string('category', 20)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('label')->nullable();
            $table->string('term', 100)->nullable();
            $table->string('path')->nullable();
            $table->timestamp('occurred_at')->index();

            $table->index(['type', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kiosk_events');
    }
};

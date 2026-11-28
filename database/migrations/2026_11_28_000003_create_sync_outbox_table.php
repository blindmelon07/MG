<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // On a kiosk PC: things that happened on the kiosk, waiting to be
        // sent to the main server (kept while offline, sent when back).
        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 50);
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->timestamp('sent_at')->nullable()->index();
        });

        // Lets feedback sent from a kiosk find its question on the server.
        Schema::table('chatbot_logs', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chatbot_logs', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });

        Schema::dropIfExists('sync_outbox');
    }
};

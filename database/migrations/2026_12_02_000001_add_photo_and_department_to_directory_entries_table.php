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
        Schema::table('directory_entries', function (Blueprint $table) {
            // A personnel entry's picture, on the public disk.
            $table->string('photo_path')->nullable()->after('position');
            // The org chart group a person is listed under, e.g.
            // "Part-Time Faculty – College of Education and Business".
            // Groups show on the kiosk in the order of their first entry.
            $table->string('department')->nullable()->after('photo_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('directory_entries', function (Blueprint $table) {
            $table->dropColumn(['photo_path', 'department']);
        });
    }
};

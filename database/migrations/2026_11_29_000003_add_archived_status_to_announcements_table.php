<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Archived announcements leave the kiosk but stay on record for reports.
     */
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft')->change();
            $table->timestamp('archived_at')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        DB::table('announcements')->where('status', 'archived')->update(['status' => 'draft']);

        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('archived_at');
            $table->enum('status', ['draft', 'published'])->default('draft')->change();
        });
    }
};

<?php

namespace App\Support\Sync;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The tables a kiosk PC copies from the main server, and how. The main
 * server is the source of truth for all of them; the kiosk replaces its
 * copy of a table whenever the server's version changes.
 *
 * Staff-only data (passkeys, advisories, audits, notices) stays on the
 * server. Staff accounts come down without passwords or two-factor secrets:
 * the kiosk only needs them because grades and announcements point at them.
 */
class SyncTables
{
    /**
     * table => options: "only" / "except" columns, and "files" columns that
     * hold paths on the public disk the kiosk should also download.
     *
     * @var array<string, array{only?: list<string>, except?: list<string>, files?: list<string>}>
     */
    public const TABLES = [
        'users' => ['only' => ['id', 'name', 'email', 'role', 'created_at', 'updated_at']],
        'students' => ['except' => ['remember_token']],
        'guardians' => [],
        'courses' => [],
        'sections' => [],
        'subjects' => [],
        'school_years' => [],
        'enrollments' => [],
        'student_subjects' => [],
        'grades' => [],
        'announcements' => [],
        'announcement_student' => [],
        'media' => ['files' => ['path']],
        'manual_categories' => [],
        'manuals' => [],
        'campus_locations' => ['files' => ['photo_path']],
        'campus_panoramas' => ['files' => ['path']],
        'floor_plans' => ['files' => ['image_path']],
        'map_reference_points' => [],
        'directory_entries' => ['files' => ['photo_path']],
        'chatbot_faqs' => [],
        'screen_saver_slides' => ['files' => ['image_path']],
        'settings' => [],
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::TABLES);
    }

    public static function has(string $table): bool
    {
        return array_key_exists($table, self::TABLES);
    }

    /**
     * The columns sent to kiosks.
     *
     * @return list<string>
     */
    public static function columns(string $table): array
    {
        $options = self::TABLES[$table];
        $columns = Schema::getColumnListing($table);

        if (isset($options['only'])) {
            $columns = array_intersect($columns, $options['only']);
        }

        return array_values(array_diff($columns, $options['except'] ?? []));
    }

    /**
     * Changes whenever rows are added, removed or edited (edits bump
     * updated_at). Tables without timestamps are small, so hash them whole.
     */
    public static function fingerprint(string $table): string
    {
        $columns = Schema::getColumnListing($table);

        if (in_array('updated_at', $columns, true)) {
            $summary = DB::table($table)
                ->selectRaw('count(*) as rows_count, max(updated_at) as last_change'.(in_array('id', $columns, true) ? ', sum(id) as id_sum' : ''))
                ->first();

            return md5((string) json_encode($summary));
        }

        return md5((string) json_encode(self::ordered($table)->get()));
    }

    /**
     * Rows in a stable order, for paging through a table.
     */
    public static function ordered(string $table): Builder
    {
        $columns = Schema::getColumnListing($table);
        $query = DB::table($table);

        foreach (in_array('id', $columns, true) ? ['id'] : $columns as $column) {
            $query->orderBy($column);
        }

        return $query;
    }

    /**
     * Every uploaded file the synced tables point at, with its size.
     *
     * @return list<array{path: string, size: int}>
     */
    public static function files(): array
    {
        $disk = Storage::disk('public');
        $files = [];

        foreach (self::TABLES as $table => $options) {
            foreach ($options['files'] ?? [] as $column) {
                foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $path) {
                    if (is_string($path) && $path !== '' && $disk->exists($path)) {
                        $files[$path] = ['path' => $path, 'size' => $disk->size($path)];
                    }
                }
            }
        }

        return array_values($files);
    }

    /**
     * Only files a synced row points at may be downloaded.
     */
    public static function isSyncedFile(string $path): bool
    {
        foreach (self::TABLES as $table => $options) {
            foreach ($options['files'] ?? [] as $column) {
                if (DB::table($table)->where($column, $path)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The newest migration, so a kiosk can tell it runs the same version.
     */
    public static function schemaVersion(): string
    {
        return (string) DB::table('migrations')->max('migration');
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'db:backup {--keep= : How many backups to keep (default from DB_BACKUP_KEEP)}';

    protected $description = 'Save a dated, compressed copy of the whole database (for recovery)';

    public function handle(): int
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Backups need a MySQL or MariaDB database.');

            return self::FAILURE;
        }

        $config = $connection->getConfig();
        $dir = (string) config('sync.backup.path');
        File::ensureDirectoryExists($dir);

        $name = 'backup-'.now()->format('Y-m-d_His');
        $sqlPath = "{$dir}/{$name}.sql";

        $process = new Process([
            (string) config('sync.backup.mysqldump'),
            '--host='.$config['host'],
            '--port='.$config['port'],
            '--user='.$config['username'],
            '--single-transaction',
            '--quick',
            '--routines',
            '--default-character-set=utf8mb4',
            '--result-file='.$sqlPath,
            $config['database'],
        ], null, ['MYSQL_PWD' => (string) $config['password']], null, 600);

        $process->run();

        if (! $process->isSuccessful() || ! is_file($sqlPath)) {
            File::delete($sqlPath);
            $this->error('mysqldump failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));
            $this->line('Check DB_BACKUP_MYSQLDUMP (XAMPP: C:\xampp\mysql\bin\mysqldump.exe).');

            return self::FAILURE;
        }

        $gzPath = $this->compress($sqlPath);
        $this->info('Backup saved: '.$gzPath);

        $this->prune($dir, (int) ($this->option('keep') ?? config('sync.backup.keep')));

        return self::SUCCESS;
    }

    private function compress(string $sqlPath): string
    {
        $gzPath = $sqlPath.'.gz';
        $in = fopen($sqlPath, 'rb');
        $out = gzopen($gzPath, 'wb6');

        if ($in === false || $out === false) {
            throw new \RuntimeException("Couldn't compress the backup. Check that {$gzPath} can be written.");
        }

        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1024 * 512));
        }

        fclose($in);
        gzclose($out);
        File::delete($sqlPath);

        return $gzPath;
    }

    /**
     * Keep only the newest backups.
     */
    private function prune(string $dir, int $keep): void
    {
        $backups = collect(File::glob("{$dir}/backup-*.sql.gz"))->sort()->values();

        foreach ($backups->slice(0, max(0, $backups->count() - max(1, $keep))) as $old) {
            File::delete($old);
            $this->line('Removed old backup: '.basename($old));
        }
    }
}

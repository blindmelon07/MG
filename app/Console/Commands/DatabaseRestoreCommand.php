<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class DatabaseRestoreCommand extends Command
{
    protected $signature = 'db:restore
        {file? : A backup file (default: the newest one)}
        {--list : Show the available backups}
        {--force : Don\'t ask for confirmation}';

    protected $description = 'Replace the database with a backup made by db:backup';

    public function handle(): int
    {
        $dir = (string) config('sync.backup.path');
        $backups = collect(File::glob("{$dir}/backup-*.sql.gz"))->sort()->values();

        if ($this->option('list')) {
            $backups->isEmpty()
                ? $this->line('No backups yet.')
                : $this->table(['Backup', 'Size'], $backups->reverse()->map(fn (string $path) => [
                    basename($path),
                    filesize($path) < 1024 * 1024
                        ? number_format(filesize($path) / 1024).' KB'
                        : number_format(filesize($path) / 1024 / 1024, 1).' MB',
                ])->all());

            return self::SUCCESS;
        }

        $file = $this->argument('file');
        $path = $file ? (is_file($file) ? $file : "{$dir}/{$file}") : $backups->last();

        if (! $path || ! is_file($path)) {
            $this->error('Backup not found. Run php artisan db:restore --list to see the backups.');

            return self::FAILURE;
        }

        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Restoring needs a MySQL or MariaDB database.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('This REPLACES all current data with '.basename($path).'. Continue?')) {
            return self::FAILURE;
        }

        $config = $connection->getConfig();
        $sql = fopen('compress.zlib://'.$path, 'rb');

        if ($sql === false) {
            $this->error("Couldn't read {$path}.");

            return self::FAILURE;
        }

        $process = new Process([
            (string) config('sync.backup.mysql'),
            '--host='.$config['host'],
            '--port='.$config['port'],
            '--user='.$config['username'],
            '--default-character-set=utf8mb4',
            $config['database'],
        ], null, ['MYSQL_PWD' => (string) $config['password']], $sql, 1800);

        $process->run();
        fclose($sql);

        if (! $process->isSuccessful()) {
            $this->error('Restore failed: '.trim($process->getErrorOutput()));
            $this->line('Check DB_BACKUP_MYSQL (XAMPP: C:\xampp\mysql\bin\mysql.exe).');

            return self::FAILURE;
        }

        $this->call('cache:clear');
        $this->info('Restored '.basename($path).'.');

        return self::SUCCESS;
    }
}

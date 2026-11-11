<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Дневен бекап на базата (mysqldump → gzip) во storage/app/backups; се чуваат последните N.
 * Лозинката оди преку привремен --defaults-extra-file, не во командната линија (не се гледа во ps).
 * За сигурност копирајте ја папката и надвор од серверот (S3, друг диск).
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=30 : Колку последни бекапи да се чуваат}';

    protected $description = 'Бекап на базата во storage/app/backups (mysqldump, gzip)';

    public function handle(): int
    {
        $c = config('database.connections.' . config('database.default'));
        if (($c['driver'] ?? '') !== 'mysql' && ($c['driver'] ?? '') !== 'mariadb') {
            $this->error('db:backup поддржува само MySQL / MariaDB.');

            return self::FAILURE;
        }

        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir, 0700);
        $file = $dir . '/' . $c['database'] . '_' . now()->format('Y-m-d_His') . '.sql.gz';

        $cnf = tempnam(sys_get_temp_dir(), 'dbb');
        file_put_contents($cnf, "[client]\nuser=\"{$c['username']}\"\npassword=\"" . addcslashes((string) $c['password'], '"\\') . "\"\nhost=\"{$c['host']}\"\nport={$c['port']}\n");
        chmod($cnf, 0600);

        try {
            $dump = trim((string) shell_exec('command -v mysqldump || command -v mariadb-dump')) ?: 'mysqldump';
            // --defaults-file: само нашите податоци за најава, без туѓи my.cnf (datadir и сл.)
            $cmd = 'set -o pipefail; ' . escapeshellarg($dump) . ' --defaults-file=' . escapeshellarg($cnf)
                . ' --single-transaction --quick --routines --triggers --no-tablespaces ' . escapeshellarg($c['database'])
                . ' | gzip -c > ' . escapeshellarg($file);
            $process = new Process(['bash', '-c', $cmd], null, null, null, 3600);
            $process->run();
            if (!$process->isSuccessful() || !is_file($file) || filesize($file) < 200) {
                @unlink($file);
                $this->error('Бекапот не успеа: ' . trim($process->getErrorOutput()));

                return self::FAILURE;
            }
        } finally {
            @unlink($cnf);
        }

        $keep = max(1, (int) $this->option('keep'));
        $old = collect(File::glob($dir . '/' . $c['database'] . '_*.sql.gz'))->sort()->values();
        $old->slice(0, max(0, $old->count() - $keep))->each(fn ($f) => File::delete($f));

        $this->info('Бекап: ' . $file . ' (' . round(filesize($file) / 1024) . ' KB)');

        return self::SUCCESS;
    }
}

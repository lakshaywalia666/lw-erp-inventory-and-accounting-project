<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupService;
use Illuminate\Console\Command;

class BackupCommand extends Command
{
    protected $signature = 'app:backup {--type=database : database, configuration, or all}';

    protected $description = 'Create a private application backup using a PHP-only shared-hosting-safe writer';

    public function handle(BackupService $backups): int
    {
        $type = (string) $this->option('type');
        if (! in_array($type, ['database', 'configuration', 'all'], true)) {
            $this->error('Type must be database, configuration, or all.');

            return self::INVALID;
        }
        if (in_array($type, ['database', 'all'], true)) {
            $backup = $backups->createDatabase();
            $this->info("Database backup: {$backup->filename}");
        }
        if (in_array($type, ['configuration', 'all'], true)) {
            $backup = $backups->createConfiguration();
            $this->info("Configuration backup: {$backup->filename}");
        }
        $removed = $backups->prune();
        if ($removed) {
            $this->line("Pruned {$removed} expired automatic backup(s).");
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\CompanyBackup;
use App\Services\CompanyBackup\CompanyRestoreService;
use Illuminate\Console\Command;

class CompanyRestoreCommand extends Command
{
    protected $signature = 'company:restore {backup : CompanyBackup ID} {--force : Skip confirmation}';

    protected $description = 'Roll a company back to one of its backups (a safety backup is taken first)';

    public function handle(CompanyRestoreService $service): int
    {
        $backup = CompanyBackup::withoutGlobalScopes()->with('company')->findOrFail($this->argument('backup'));

        $this->warn("Company: [{$backup->company_id}] {$backup->company?->name}");
        $this->warn("Backup:  #{$backup->id} ({$backup->type}) from {$backup->created_at}");
        $this->warn('All of this company\'s current records will be replaced by the backup.');

        if (! $this->option('force') && ! $this->confirm('Continue?')) {
            return self::FAILURE;
        }

        try {
            $report = $service->restore($backup);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Restored '.array_sum($report['tables']).' rows across '.count($report['tables']).' tables.');
        $this->info("Files written: {$report['files_written']}, shared files kept: {$report['files_kept']}.");
        $this->info("Users recreated (inactive): {$report['users_recreated']}.");
        $this->info("Safety backup: #{$report['safety_backup_id']}.");
        foreach ([...$report['warnings'], ...array_map(fn ($e) => "User {$e} skipped: email now used by another account.", $report['users_skipped'])] as $w) {
            $this->warn($w);
        }

        return self::SUCCESS;
    }
}

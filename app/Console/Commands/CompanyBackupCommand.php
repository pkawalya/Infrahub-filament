<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyBackup;
use App\Services\CompanyBackup\CompanyBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

class CompanyBackupCommand extends Command
{
    protected $signature = 'company:backup
                            {company? : Company ID}
                            {--all : Back up every active company}
                            {--type=manual : manual|scheduled}';

    protected $description = 'Create a self-contained backup (data + files) for one or all companies';

    public function handle(CompanyBackupService $service): int
    {
        $type = $this->option('type') === CompanyBackup::TYPE_SCHEDULED ? CompanyBackup::TYPE_SCHEDULED : CompanyBackup::TYPE_MANUAL;

        if ($this->option('all')) {
            $companies = Company::where('is_active', true)->get();
        } elseif ($this->argument('company')) {
            $companies = Company::whereKey($this->argument('company'))->get();
        } else {
            $this->error('Pass a company ID or --all.');

            return self::FAILURE;
        }

        if ($companies->isEmpty()) {
            $this->error('No matching company.');

            return self::FAILURE;
        }

        $failed = 0;

        foreach ($companies as $company) {
            try {
                $backup = $service->create($company, $type);
                $this->info("✓ [{$company->id}] {$company->name}: {$backup->rows_count} rows, {$backup->files_count} files, ".Number::fileSize($backup->size_bytes)." → {$backup->path}");
            } catch (\Throwable $e) {
                $failed++;
                $this->error("✗ [{$company->id}] {$company->name}: {$e->getMessage()}");
                report($e);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

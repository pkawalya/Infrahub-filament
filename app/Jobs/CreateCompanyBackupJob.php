<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\CompanyBackup;
use App\Models\User;
use App\Services\CompanyBackup\CompanyBackupService;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Number;

class CreateCompanyBackupJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public int $backupId) {}

    public function handle(CompanyBackupService $service): void
    {
        $backup = CompanyBackup::withoutGlobalScopes()->findOrFail($this->backupId);
        $company = Company::findOrFail($backup->company_id);
        $user = $backup->created_by ? User::find($backup->created_by) : null;

        try {
            $backup = $service->create($company, $backup->type, $backup->created_by, $backup);

            if ($user) {
                Notification::make()
                    ->success()
                    ->title('Backup ready')
                    ->body("{$backup->rows_count} records and {$backup->files_count} files (".Number::fileSize($backup->size_bytes).').')
                    ->sendToDatabase($user);
            }
        } catch (\Throwable $e) {
            if ($user) {
                Notification::make()->danger()->title('Backup failed')->body($e->getMessage())->sendToDatabase($user);
            }

            throw $e;
        }
    }
}

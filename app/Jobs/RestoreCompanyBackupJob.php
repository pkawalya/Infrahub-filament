<?php

namespace App\Jobs;

use App\Models\CompanyBackup;
use App\Models\User;
use App\Services\CompanyBackup\CompanyRestoreService;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RestoreCompanyBackupJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 7200;

    public int $tries = 1;

    public function __construct(public int $backupId, public ?int $userId = null) {}

    public function handle(CompanyRestoreService $service): void
    {
        $backup = CompanyBackup::withoutGlobalScopes()->findOrFail($this->backupId);
        $user = $this->userId ? User::find($this->userId) : null;

        try {
            $report = $service->restore($backup, $this->userId);

            if ($user) {
                $body = array_sum($report['tables']).' records and '.$report['files_written'].' files restored.';
                if ($report['users_recreated']) {
                    $body .= " {$report['users_recreated']} removed user(s) were recreated as inactive — re-activate them under Users if needed.";
                }

                Notification::make()->success()->title('Restore complete')->body($body)->persistent()->sendToDatabase($user);
            }
        } catch (\Throwable $e) {
            if ($user) {
                Notification::make()->danger()->title('Restore failed — no changes were made')->body($e->getMessage())->sendToDatabase($user);
            }

            throw $e;
        }
    }
}

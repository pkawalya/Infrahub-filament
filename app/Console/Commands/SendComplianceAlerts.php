<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReadsEveryCompany;
use App\Models\Asset;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\Contract;
use App\Models\SafetyIncident;
use App\Models\Subcontractor;
use App\Models\Tender;
use App\Models\User;
use App\Models\WorkerCertification;
use App\Services\ModuleNotificationService;
use App\Support\RecordUrl;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Things with an end date: one message per person, sent only on the days that
 * matter (30, 14, 7, 3 and 1 days before, on the day, and the day after).
 */
class SendComplianceAlerts extends Command
{
    use ReadsEveryCompany;

    protected $signature = 'alerts:compliance {--dry-run : Show what would be sent without sending}';

    protected $description = 'Warn about expiring certifications, insurance, permits and contracts, tender deadlines and equipment service';

    protected const DAYS = [30, 14, 7, 3, 1, 0, -1];

    /** @var array<int, array<int, list<string>>> company => user => lines */
    protected array $lines = [];

    /** @var array<int, Collection<int, User>> */
    protected array $admins = [];

    public function handle(ModuleNotificationService $notifications): int
    {
        $active = Company::where('is_active', true)->pluck('id');
        $ending = fn (string $class, string $date, array $days = self::DAYS) => $this->every($class)
            ->whereIn('company_id', $active)
            ->where(function ($q) use ($date, $days) {
                foreach ($days as $day) {
                    $q->orWhereDate($date, today()->addDays($day));
                }
            });

        foreach (['insurance_expiry' => 'insurance', 'license_expiry' => 'licence'] as $column => $what) {
            foreach ($ending(Subcontractor::class, $column)->where('status', 'active')->get() as $sub) {
                $this->add($notifications, $sub->company_id, "{$sub->name}: {$what} ".$this->when($sub->{$column}));
            }
        }
        foreach ($ending(WorkerCertification::class, 'expiry_date')->with('worker')->get() as $cert) {
            $this->add($notifications, $cert->company_id, "{$cert->worker?->name}: {$cert->certification_name} ".$this->when($cert->expiry_date), [$cert->user_id]);
        }
        foreach ($ending(Certificate::class, 'expiry_date')->where('status', 'active')->get() as $cert) {
            $this->add($notifications, $cert->company_id, "{$cert->name} ".$this->when($cert->expiry_date), [$cert->created_by]);
        }
        foreach ($ending(Contract::class, 'end_date', [30, 14, 7, 0])->where('status', 'active')->get() as $contract) {
            $this->add($notifications, $contract->company_id, "Contract {$contract->contract_number} ".$this->when($contract->end_date, 'ends', 'ended'), [$contract->created_by]);
        }
        foreach ($ending(Tender::class, 'submission_deadline', [7, 3, 1, 0])->whereIn('status', ['identified', 'preparing'])->get() as $tender) {
            $this->add($notifications, $tender->company_id, "Tender {$tender->reference} {$tender->title} ".$this->when($tender->submission_deadline, 'closes', 'closed'), [$tender->assigned_to, $tender->created_by]);
        }
        foreach ($ending(Asset::class, 'next_service_date', [7, 0, -1])->whereIn('status', ['available', 'assigned'])->get() as $asset) {
            $this->add($notifications, $asset->company_id, "{$asset->display_name}: service ".$this->when($asset->next_service_date, 'due', 'was due'), [$asset->current_holder_id]);
        }
        foreach ($ending(SafetyIncident::class, 'ptw_valid_until', [1, 0])->where('is_ptw', true)->where('ptw_status', 'active')->get() as $permit) {
            // A permit concerns the people working under it, not every administrator.
            $this->add($notifications, $permit->company_id, "Permit {$permit->ptw_number} {$permit->title} ".$this->when($permit->ptw_valid_until), [$permit->ptw_issuer_id, $permit->ptw_receiver_id], admins: false);
        }

        $sent = 0;
        foreach ($this->lines as $companyId => $people) {
            $users = User::withoutGlobalScopes()->hasLevelIn($companyId, array_keys(User::$userTypes))->whereIn('id', array_keys($people))->where('is_active', true)->get();
            foreach ($users as $user) {
                $lines = array_values(array_unique($people[$user->id]));
                $this->line("  {$user->name}: ".implode('; ', $lines));
                if (! $this->option('dry-run')) {
                    $notifications->notify('expiring-soon', [$user], [
                        'title' => count($lines) === 1 ? $lines[0] : count($lines).' dates need attention',
                        'lines' => $lines,
                    ], RecordUrl::dashboard(), $companyId, key: "expiring:{$companyId}", quietDays: 1);
                }
                $sent++;
            }
        }
        $this->info("Compliance scan complete: {$sent} people".($this->option('dry-run') ? ' (dry run, nothing sent).' : ' told.'));

        return self::SUCCESS;
    }

    /** @param  list<int|null>  $people */
    protected function add(ModuleNotificationService $notifications, ?int $companyId, string $line, array $people = [], bool $admins = true): void
    {
        if (! $companyId) {
            return;
        }
        if ($admins) {
            $this->admins[$companyId] ??= $notifications->companyAdmins($companyId);
            $people = [...$people, ...$this->admins[$companyId]->pluck('id')->all()];
        }
        foreach (array_filter(array_unique($people)) as $id) {
            $this->lines[$companyId][$id][] = trim(preg_replace('/\s+/', ' ', $line));
        }
    }

    protected function when(mixed $date, string $future = 'expires', string $past = 'expired'): string
    {
        $date = Carbon::parse($date);
        $days = (int) today()->diffInDays($date->copy()->startOfDay(), false);

        return match (true) {
            $days < 0 => "{$past} on {$date->format('j M')}",
            $days === 0 => "{$future} today",
            $days === 1 => "{$future} tomorrow",
            default => "{$future} in {$days} days ({$date->format('j M')})",
        };
    }
}

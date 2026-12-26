<?php

namespace Tests\Feature;

use App\Models\Boq;
use App\Models\BoqItem;
use App\Models\BoqMaterialUsage;
use App\Models\BoqVarianceAlert;
use App\Models\CdeProject;
use App\Models\Company;
use App\Models\User;
use App\Services\BoqVarianceService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BoqVarianceTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private CdeProject $project;

    private Boq $boq;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $s = uniqid();
        $this->company = Company::create(['name' => "BOQ {$s}", 'slug' => "boq-{$s}", 'is_active' => true]);
        $this->user = User::create([
            'name' => 'QS', 'email' => "qs-{$s}@test.com", 'password' => bcrypt('x'),
            'company_id' => $this->company->id, 'user_type' => 'manager', 'is_active' => true,
            'email_verified_at' => now(), 'bypass_2fa' => true,
        ])->fresh();
        $this->project = CdeProject::withoutGlobalScopes()->create([
            'company_id' => $this->company->id, 'name' => 'Bridge BOQ', 'code' => 'BB', 'status' => 'active',
        ]);
        $this->boq = Boq::create([
            'company_id' => $this->company->id, 'cde_project_id' => $this->project->id,
            'boq_number' => 'BOQ-'.uniqid(), 'name' => 'Main Works', 'status' => 'approved', 'created_by' => $this->user->id,
        ]);
        $this->actingAs($this->user);
    }

    private function item(float $qty = 100, float $rate = 10): BoqItem
    {
        return BoqItem::create([
            'boq_id' => $this->boq->id, 'description' => 'Cement bags', 'unit' => 'bags',
            'quantity' => $qty, 'unit_rate' => $rate, 'amount' => $qty * $rate, 'category' => 'material',
        ]);
    }

    public function test_unstarted_item_does_not_create_false_critical_underrun_alert(): void
    {
        $item = $this->item(100, 10);

        $stats = app(BoqVarianceService::class)->syncBoq($this->boq->fresh('items'));
        $fresh = $item->fresh();

        $this->assertSame(1, $stats['items_synced']);
        $this->assertSame(0, $stats['alerts_created']);
        $this->assertSame('not_started', $fresh->variance_status);
        $this->assertSame('gray', $fresh->variance_color);
        $this->assertSame(0, BoqVarianceAlert::where('boq_item_id', $item->id)->count());
    }

    public function test_escalating_variance_updates_single_alert_instead_of_duplicating(): void
    {
        $item = $this->item(100, 10);
        $service = app(BoqVarianceService::class);

        // +8% overrun -> 1 low alert
        BoqMaterialUsage::create(['boq_item_id' => $item->id, 'quantity_used' => 108, 'usage_date' => today(), 'recorded_by' => $this->user->id]);
        $service->syncBoq($this->boq->fresh('items'));

        $open = BoqVarianceAlert::where('boq_item_id', $item->id)->unacknowledged()->get();
        $this->assertCount(1, $open);
        $this->assertSame('low', $open->first()->severity);

        // Add another 17 bags -> +25% overrun -> SAME alert escalates to high (no duplicate)
        BoqMaterialUsage::create(['boq_item_id' => $item->id, 'quantity_used' => 17, 'usage_date' => today(), 'recorded_by' => $this->user->id]);
        $service->syncBoq($this->boq->fresh('items'));

        $open = BoqVarianceAlert::where('boq_item_id', $item->id)->unacknowledged()->get();
        $this->assertCount(1, $open);
        $this->assertSame('high', $open->first()->severity);
        $this->assertSame('quantity_exceeded', $open->first()->alert_type);
        $this->assertEquals(25.0, (float) $open->first()->variance_percent);
    }

    public function test_returning_within_threshold_auto_resolves_alert(): void
    {
        $item = $this->item(100, 10);
        $service = app(BoqVarianceService::class);

        $usage = BoqMaterialUsage::create(['boq_item_id' => $item->id, 'quantity_used' => 130, 'usage_date' => today(), 'recorded_by' => $this->user->id]);
        $service->syncBoq($this->boq->fresh('items'));
        $this->assertSame(1, BoqVarianceAlert::where('boq_item_id', $item->id)->unacknowledged()->count());

        // Corrected usage back within ±5%
        $usage->update(['quantity_used' => 102]);
        $stats = $service->syncBoq($this->boq->fresh('items'));

        $this->assertSame(1, $stats['alerts_resolved']);
        $this->assertSame(0, BoqVarianceAlert::where('boq_item_id', $item->id)->unacknowledged()->count());
        $this->assertSame('on_budget', $item->fresh()->variance_status);
    }
}

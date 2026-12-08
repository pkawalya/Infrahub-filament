<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One expected record for one period: due, met (on time / late), missed or waived. */
class ProjectObligationItem extends Model
{
    use Concerns\BelongsToCompany;
    use Concerns\InheritsCompanyFromParent;

    protected static array $companyParents = ['obligation'];

    protected $fillable = ['company_id', 'project_obligation_id', 'cde_project_id', 'period_start', 'period_end', 'due_date', 'status', 'met_by_id', 'met_at', 'met_late', 'waived_reason', 'waived_by', 'missed_notified_at'];

    protected $casts = ['period_start' => 'date', 'period_end' => 'date', 'due_date' => 'date', 'met_at' => 'datetime', 'met_late' => 'boolean', 'missed_notified_at' => 'datetime'];

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(ProjectObligation::class, 'project_obligation_id');
    }

    public function periodLabel(): string
    {
        return $this->period_start->equalTo($this->period_end)
            ? $this->period_start->format('D d M Y')
            : $this->period_start->format('d M').' – '.$this->period_end->format('d M Y');
    }
}

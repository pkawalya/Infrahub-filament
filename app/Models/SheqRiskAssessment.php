<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SheqRiskAssessment extends Model
{
    use BelongsToCompany, Concerns\VisibleToParty, LogsActivity, SoftDeletes;

    protected $table = 'sheq_risk_assessments';

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'cde_document_id',
        'risk_number',
        'title',
        'category',
        'activity',
        'hazard',
        'affected_persons',
        'likelihood',
        'severity',
        'risk_score',
        'risk_level',
        'controls',
        'ppe_required',
        'residual_likelihood',
        'residual_severity',
        'residual_score',
        'residual_level',
        'owner_id',
        'created_by',
        'review_date',
        'status',
    ];

    protected $casts = [
        'likelihood' => 'integer',
        'severity' => 'integer',
        'risk_score' => 'integer',
        'residual_likelihood' => 'integer',
        'residual_severity' => 'integer',
        'residual_score' => 'integer',
        'review_date' => 'date',
    ];

    public static array $categories = [
        'safety' => 'Safety',
        'health' => 'Health / Occupational',
        'environmental' => 'Environmental',
        'quality' => 'Quality',
        'social' => 'Social / Community',
    ];

    public static array $statuses = [
        'open' => 'Open',
        'controlled' => 'Controlled',
        'under_review' => 'Under Review',
        'closed' => 'Closed',
    ];

    public static array $scale = [
        1 => '1 — Rare / Negligible',
        2 => '2 — Unlikely / Minor',
        3 => '3 — Possible / Moderate',
        4 => '4 — Likely / Major',
        5 => '5 — Almost Certain / Catastrophic',
    ];

    public static function levelFor(int $score): string
    {
        return match (true) {
            $score >= 15 => 'critical',
            $score >= 9 => 'high',
            $score >= 4 => 'medium',
            default => 'low',
        };
    }

    protected static function booted(): void
    {
        static::saving(function (self $risk): void {
            $risk->likelihood = max(1, min(5, (int) ($risk->likelihood ?: 3)));
            $risk->severity = max(1, min(5, (int) ($risk->severity ?: 3)));
            $risk->risk_score = $risk->likelihood * $risk->severity;
            $risk->risk_level = self::levelFor($risk->risk_score);

            $risk->residual_likelihood = max(1, min(5, (int) ($risk->residual_likelihood ?: $risk->likelihood)));
            $risk->residual_severity = max(1, min(5, (int) ($risk->residual_severity ?: $risk->severity)));
            $risk->residual_score = $risk->residual_likelihood * $risk->residual_severity;
            $risk->residual_level = self::levelFor($risk->residual_score);
        });
    }

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function document()
    {
        return $this->belongsTo(CdeDocument::class, 'cde_document_id');
    }

    public static function visibilityPermission(): string
    {
        return 'see_site';
    }

    public static function whereTheirs($query, array $who): void
    {
        $query->whereIn('created_by', $who['users'])
            ->orWhereIn('owner_id', $who['users']);
    }
}

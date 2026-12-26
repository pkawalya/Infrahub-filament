<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SafetyInspection extends Model
{
    use BelongsToCompany, Concerns\SignedOffInSteps, Concerns\VisibleToParty, LogsActivity, SoftDeletes;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'cde_document_id',
        'inspection_template_id',
        'inspection_number',
        'title',
        'type',
        'status',
        'scheduled_date',
        'completed_date',
        'location',
        'score',
        'findings',
        'notes',
        'inspector_id',
    ];

    protected $casts = [
        'scheduled_date' => 'datetime',
        'completed_date' => 'datetime',
        'findings' => 'array',
    ];

    public static array $statuses = [
        'scheduled' => 'Scheduled',
        'in_progress' => 'In Progress',
        'completed' => 'Completed',
    ];

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function template()
    {
        return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id');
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
        $query->whereIn('inspector_id', $who['users'])
            // Waiting for them in a sign-off, or acted on by them in it.
            ->orWhereIn($query->qualifyColumn('id'), app(\App\Services\Sheq\SheqSignOff::class)->idsAsked(self::class, $who['user'], $who['project']));
    }
}

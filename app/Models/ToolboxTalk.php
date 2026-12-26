<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** Uses the existing toolbox_talks table (already referenced by Obligations\RecordTypes). */
class ToolboxTalk extends Model
{
    use BelongsToCompany, Concerns\VisibleToParty, LogsActivity;

    protected $table = 'toolbox_talks';

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'title',
        'topic',
        'content',
        'conducted_date',
        'location',
        'attendee_count',
        'attendees',
        'conducted_by',
    ];

    protected $casts = [
        'conducted_date' => 'datetime',
        'attendee_count' => 'integer',
        'attendees' => 'array',
    ];

    public static array $topics = [
        'working_at_height' => 'Working at Height',
        'ppe' => 'PPE & Respiratory Protection',
        'excavation' => 'Excavation & Trenching',
        'lifting' => 'Lifting & Rigging',
        'electrical' => 'Electrical Safety / LOTO',
        'fire_safety' => 'Fire Safety & Emergency',
        'hot_work' => 'Hot Work & Welding',
        'confined_space' => 'Confined Space Entry',
        'housekeeping' => 'Housekeeping & Slip/Trip',
        'traffic' => 'Traffic & Plant Movement',
        'chemical' => 'Chemical Handling / COSHH',
        'manual_handling' => 'Manual Handling',
        'environment' => 'Environmental & Waste',
        'induction' => 'Site Safety Induction',
        'other' => 'Other',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $talk): void {
            if (is_array($talk->attendees) && $talk->attendees !== []) {
                $talk->attendee_count = count($talk->attendees);
            }
        });
    }

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function presenter()
    {
        return $this->belongsTo(User::class, 'conducted_by');
    }

    public static function visibilityPermission(): string
    {
        return 'see_site';
    }

    public static function whereTheirs($query, array $who): void
    {
        $query->whereIn('conducted_by', $who['users']);
    }
}

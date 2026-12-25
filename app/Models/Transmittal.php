<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transmittal extends Model
{
    use BelongsToCompany, Concerns\VisibleToParty, SoftDeletes;

    protected $fillable = [
        'company_id',
        'cde_project_id',
        'transmittal_number',
        'subject',
        'description',
        'status',
        'from_user_id',
        'to_organization',
        'to_contact',
        'project_party_id',
        'purpose',
        'response_due_date',
        'sent_at',
        'acknowledged_at',
        'acknowledged_by',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'response_due_date' => 'date',
    ];

    public static array $statuses = [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'acknowledged' => 'Acknowledged',
    ];

    public static array $purposes = [
        'for_approval' => 'For Approval',
        'for_review' => 'For Review',
        'for_information' => 'For Information',
        'for_construction' => 'For Construction',
        'as_requested' => 'As Requested',
    ];

    public function project()
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function party()
    {
        return $this->belongsTo(ProjectParty::class, 'project_party_id');
    }

    public function acknowledger()
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    public function items()
    {
        return $this->hasMany(TransmittalItem::class);
    }

    public static function visibilityPermission(): string
    {
        return 'see_documents';
    }

    public static function whereTheirs($query, array $who): void
    {
        $query->whereIn('from_user_id', $who['users'])
            ->orWhere(fn ($q) => $q->whereIn('project_party_id', $who['parties'])->where('status', '!=', 'draft'));
    }
}

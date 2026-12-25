<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** An organisation on a project (client, consultant, contractor, auditor…). */
class ProjectParty extends Model
{
    use Concerns\BelongsToCompany;
    use Concerns\InheritsCompanyFromParent;

    protected static array $companyParents = ['project'];

    public const ROLES = [
        'client' => 'Client',
        'consultant' => 'Consultant / Engineer',
        'supervisor' => 'Supervisor',
        'main_contractor' => 'Main contractor',
        'subcontractor' => 'Subcontractor',
        'auditor' => 'Auditor',
        'other' => 'Other',
    ];

    protected $fillable = ['company_id', 'cde_project_id', 'name', 'role', 'linked_company_id', 'contact_email', 'lead_user_id', 'subcontractor_id'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_user_id');
    }

    public function leadEmail(): ?string
    {
        if ($this->lead_user_id && $this->lead?->email) {
            return $this->lead->email;
        }
        if ($this->contact_email) {
            return $this->contact_email;
        }

        return DB::table('cde_project_members')
            ->join('users', 'users.id', '=', 'cde_project_members.user_id')
            ->where('cde_project_members.cde_project_id', $this->cde_project_id)
            ->where('cde_project_members.project_party_id', $this->id)
            ->where('users.is_active', true)
            ->value('users.email');
    }

    /** The subcontractor record whose packages this party may see. */
    public function subcontractor(): BelongsTo
    {
        return $this->belongsTo(Subcontractor::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(ProjectObligation::class);
    }

    /** Project members who represent this party. */
    public function members()
    {
        return $this->belongsToMany(User::class, 'cde_project_members', 'project_party_id', 'user_id')
            ->wherePivot('cde_project_id', $this->cde_project_id);
    }

    public function label(): string
    {
        return $this->name.' ('.(self::ROLES[$this->role] ?? $this->role).')';
    }
}

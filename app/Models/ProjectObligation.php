<?php

namespace App\Models;

use App\Services\Obligations\RecordTypes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A record a party must produce on a schedule (e.g. a diary every working day). */
class ProjectObligation extends Model
{
    use Concerns\BelongsToCompany;
    use Concerns\InheritsCompanyFromParent;

    protected static array $companyParents = ['project'];

    protected static array $companyReferences = ['party'];

    public const FREQUENCIES = ['daily' => 'Every working day', 'weekly' => 'Every week', 'monthly' => 'Every month'];

    protected $fillable = ['company_id', 'cde_project_id', 'project_party_id', 'record_type', 'frequency', 'weekdays', 'grace_days', 'starts_on', 'ends_on', 'is_active'];

    protected $casts = ['weekdays' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'is_active' => 'boolean'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(CdeProject::class, 'cde_project_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(ProjectParty::class, 'project_party_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProjectObligationItem::class);
    }

    public function label(): string
    {
        return (RecordTypes::get($this->record_type)['label'] ?? $this->record_type).' — '.(self::FREQUENCIES[$this->frequency] ?? $this->frequency);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CdeFolder extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'cde_project_id', 'name', 'parent_id', 'description', 'sort_order', 'suitability_code', 'created_by'];

    public function project()
    {
        return $this->belongsTo(CdeProject::class);
    }

    public function parent()
    {
        return $this->belongsTo(CdeFolder::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(CdeFolder::class, 'parent_id');
    }

    public function documents()
    {
        return $this->hasMany(CdeDocument::class, 'cde_folder_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function comments()
    {
        return $this->hasMany(CdeDocumentComment::class, 'cde_folder_id')->orderBy('created_at', 'desc');
    }

    public function canBeModifiedBy(?User $user = null): bool
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isCompanyAdmin()) {
            return true;
        }

        return (int) $this->created_by === (int) $user->id;
    }
}

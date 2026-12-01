<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BoqRevision extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['boq'];

    protected $fillable = ['boq_id', 'revision_number', 'change_description', 'snapshot', 'created_by'];

    protected $casts = ['snapshot' => 'array'];

    public function boq()
    {
        return $this->belongsTo(Boq::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

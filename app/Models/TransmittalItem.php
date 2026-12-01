<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransmittalItem extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['transmittal'];

    /** Other company-owned links that must match (see InheritsCompanyFromParent). */
    protected static array $companyReferences = ['document'];

    protected $fillable = [
        'transmittal_id',
        'cde_document_id',
        'description',
        'copies',
    ];

    public function transmittal()
    {
        return $this->belongsTo(Transmittal::class);
    }

    public function document()
    {
        return $this->belongsTo(CdeDocument::class, 'cde_document_id');
    }
}

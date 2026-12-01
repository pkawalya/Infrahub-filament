<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CdeDocumentVersion extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['document'];

    protected $fillable = [
        'cde_document_id',
        'version_number',
        'file_path',
        'file_type',
        'file_size',
        'change_description',
        'uploaded_by',
    ];

    public function document()
    {
        return $this->belongsTo(CdeDocument::class, 'cde_document_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

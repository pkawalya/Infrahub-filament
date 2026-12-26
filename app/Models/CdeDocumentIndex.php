<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** What was read from a document's current file (see DocumentIndexer). */
class CdeDocumentIndex extends Model
{
    use BelongsToCompany;

    protected $table = 'cde_document_indexes';

    protected $fillable = ['company_id', 'cde_document_id', 'file_path', 'status', 'pages', 'insight'];

    protected $casts = ['insight' => 'array'];

    public const LABELS = [
        'ready' => 'Text can be searched',
        'no_text' => 'No readable text (probably a scan or a picture)',
        'unsupported' => 'This file type cannot be read',
        'missing' => 'The file is missing',
        'failed' => 'The file could not be read',
    ];
}

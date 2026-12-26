<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** The text of one page of a document's current file. */
class CdeDocumentPage extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $fillable = ['company_id', 'cde_project_id', 'cde_document_id', 'page', 'content'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialIssuanceItem extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['issuance'];

    /** Other company-owned links that must match (see InheritsCompanyFromParent). */
    protected static array $companyReferences = ['product'];

    protected $fillable = [
        'material_issuance_id',
        'product_id',
        'quantity_issued',
        'quantity_returned',
        'condition_on_issue',
        'condition_on_return',
        'notes',
    ];

    public function issuance()
    {
        return $this->belongsTo(MaterialIssuance::class, 'material_issuance_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}

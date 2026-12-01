<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialRequisitionItem extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['requisition'];

    /** Other company-owned links that must match (see InheritsCompanyFromParent). */
    protected static array $companyReferences = ['product'];

    protected $fillable = [
        'material_requisition_id',
        'product_id',
        'quantity_requested',
        'quantity_approved',
        'quantity_issued',
        'unit',
        'notes',
    ];

    public function requisition()
    {
        return $this->belongsTo(MaterialRequisition::class, 'material_requisition_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}

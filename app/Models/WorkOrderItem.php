<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderItem extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['workOrder'];

    /** Other company-owned links that must match (see InheritsCompanyFromParent). */
    protected static array $companyReferences = ['servicePart'];

    protected $fillable = [
        'work_order_id',
        'service_part_id',
        'type',
        'description',
        'quantity',
        'unit_price',
        'amount',
    ];

    protected $casts = ['unit_price' => 'decimal:2', 'amount' => 'decimal:2'];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function servicePart()
    {
        return $this->belongsTo(ServicePart::class);
    }
}

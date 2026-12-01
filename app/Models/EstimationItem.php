<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstimationItem extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['estimation'];

    /** Other company-owned links that must match (see InheritsCompanyFromParent). */
    protected static array $companyReferences = ['servicePart'];

    protected $fillable = [
        'estimation_id',
        'service_part_id',
        'type',
        'description',
        'quantity',
        'unit_price',
        'amount',
    ];

    protected $casts = ['unit_price' => 'decimal:2', 'amount' => 'decimal:2'];

    public function estimation()
    {
        return $this->belongsTo(Estimation::class);
    }

    public function servicePart()
    {
        return $this->belongsTo(ServicePart::class);
    }
}

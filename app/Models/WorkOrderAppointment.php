<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkOrderAppointment extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['workOrder'];

    protected $fillable = [
        'work_order_id',
        'technician_id',
        'scheduled_date',
        'start_time',
        'end_time',
        'status',
        'notes',
    ];

    protected $casts = ['scheduled_date' => 'date'];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function technician()
    {
        return $this->belongsTo(User::class, 'technician_id');
    }
}

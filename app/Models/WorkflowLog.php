<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowLog extends Model
{
    use \App\Models\Concerns\BelongsToCompany;
    use \App\Models\Concerns\InheritsCompanyFromParent;

    /** Company comes from the parent record (see InheritsCompanyFromParent). */
    protected static array $companyParents = ['instance'];

    /** Other company-owned links that must match (see InheritsCompanyFromParent). */
    protected static array $companyReferences = ['step'];

    protected $table = 'workflow_logs';

    protected $fillable = [
        'workflow_instance_id',
        'workflow_step_id',
        'performed_by',
        'action',
        'comments',
    ];

    public function instance()
    {
        return $this->belongsTo(WorkflowInstance::class, 'workflow_instance_id');
    }

    public function step()
    {
        return $this->belongsTo(WorkflowStep::class, 'workflow_step_id');
    }

    public function performer()
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}

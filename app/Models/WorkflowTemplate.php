<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class WorkflowTemplate extends Model
{
    use BelongsToCompany;

    protected $table = 'workflow_templates';

    protected $fillable = [
        'company_id',
        'module_type',
        'name',
        'is_active',
        'settings',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    protected static function booted()
    {
        static::saving(function ($template) {
            // Documents and SHEQ records may have several workflows, each for its own projects or kind of record.
            if ($template->is_active && ! in_array($template->module_type, [\App\Services\Documents\DocumentReview::MODULE, \App\Services\Sheq\SheqSignOff::MODULE], true)) {
                $query = static::where('company_id', $template->company_id)
                    ->where('module_type', $template->module_type);

                if ($template->exists && $template->id) {
                    $query->where('id', '!=', $template->id);
                }

                $query->update(['is_active' => false]);
            }
        });
    }

    public function steps()
    {
        return $this->hasMany(WorkflowStep::class, 'workflow_template_id')->orderBy('step_sequence', 'asc');
    }

    public function instances()
    {
        return $this->hasMany(WorkflowInstance::class, 'workflow_template_id');
    }
}

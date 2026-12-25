<?php

namespace App\Filament\App\Resources\TaskResource\Pages;

use App\Filament\App\Concerns\BulkImportsFromCsv;
use App\Filament\App\Resources\TaskResource;
use App\Rules\AssignableOnProject;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListTasks extends ListRecords
{
    use BulkImportsFromCsv;

    protected static string $resource = TaskResource::class;

    /** Projects this person may import tasks into, looked up once per file. */
    private ?array $projects = null;

    protected function importModel(): string
    {
        return \App\Models\Task::class;
    }

    protected function importColumns(): array
    {
        return ['title', 'description', 'status', 'priority', 'assigned_to', 'start_date', 'end_date', 'cde_project_id'];
    }

    protected function importRules(array $row = []): array
    {
        return [
            'title' => 'required|string|max:255',
            'status' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'cde_project_id' => ['nullable', 'integer', Rule::in(array_keys($this->projects ??= TaskResource::projectOptions()))],
            'assigned_to' => ['nullable', 'integer', new AssignableOnProject((int) auth()->user()->company_id, (int) ($row['cde_project_id'] ?? 0) ?: null)],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            $this->getBulkImportAction()->visible(fn () => TaskResource::canCreate()),
        ];
    }
}

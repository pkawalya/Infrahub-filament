<?php

namespace App\Filament\App\Resources\DrawingResource\Pages;

use App\Filament\App\Concerns\BulkImportsFromCsv;
use App\Filament\App\Resources\DrawingResource;
use App\Models\Drawing;
use App\Services\ProjectVisibility;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\Rule;

class ListDrawings extends ListRecords
{
    use BulkImportsFromCsv;

    protected static string $resource = DrawingResource::class;

    /** Looked up once per file. */
    private ?array $projects = null;

    private ?array $reviewed = null;

    private function projectsFor(string $capability): array
    {
        return app(ProjectVisibility::class)->projectOptions(auth()->user(), $capability);
    }

    protected function importModel(): string
    {
        return Drawing::class;
    }

    protected function importColumns(): array
    {
        return [
            'drawing_number',
            'title',
            'description',
            'discipline',
            'drawing_type',
            'current_revision',
            'status',
            'scale',
            'sheet_size',
            'suitability_code',
            'originator',
            'zone',
            'level',
            'cde_project_id',
        ];
    }

    protected function importRules(array $row = []): array
    {
        return [
            'drawing_number' => 'required|string|max:50',
            'title' => 'required|string|max:255',
            'cde_project_id' => ['required', 'integer', Rule::in(array_keys($this->projects ??= $this->projectsFor('upload_document')))],
            // Only a reviewer brings in drawings that are already approved or issued.
            'status' => ['nullable', Rule::in(isset(($this->reviewed ??= $this->projectsFor('approve_document'))[(int) ($row['cde_project_id'] ?? 0)])
                ? array_keys(Drawing::$statuses) : ['wip', 'for_review'])],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            $this->getBulkImportAction()->visible(fn () => DrawingResource::canCreate()),
        ];
    }
}

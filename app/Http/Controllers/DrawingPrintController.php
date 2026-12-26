<?php

namespace App\Http\Controllers;

use App\Models\Drawing;
use App\Services\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Printable architectural/engineering Drawing & Design Sheet (A4/A3 landscape or portrait). */
class DrawingPrintController extends Controller
{
    public function __invoke(Request $request, Drawing $drawing): View
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || (int) $user->company_id === (int) $drawing->company_id) && $user->can('view', $drawing), 403);

        $drawing->load([
            'company',
            'project',
            'drawnByUser:id,name',
            'checkedByUser:id,name',
            'approvedByUser:id,name',
            'revisions' => fn ($q) => $q->latest('id'),
            'pins' => fn ($q) => $q->with(['creator:id,name', 'pinnable'])->orderBy('page_number')->orderBy('id'),
        ]);

        $previewUrl = null;
        $previewIsImage = false;
        $currentRev = $drawing->revisions->firstWhere('status', 'current') ?? $drawing->revisions->first();
        if ($currentRev && filled($currentRev->file_path)) {
            $ext = strtolower(pathinfo((string) $currentRev->file_path, PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'], true)) {
                $previewIsImage = true;
                $disk = Storage::disk(DocumentStorage::DISK);
                if ($disk->exists($currentRev->file_path)) {
                    $mime = match ($ext) {
                        'svg' => 'image/svg+xml',
                        'jpg', 'jpeg' => 'image/jpeg',
                        'webp' => 'image/webp',
                        'gif' => 'image/gif',
                        default => 'image/png',
                    };
                    $previewUrl = 'data:'.$mime.';base64,'.base64_encode($disk->get($currentRev->file_path));
                }
            }
        }

        $paper = in_array($request->query('paper'), ['a4-landscape', 'a3-landscape', 'a4-portrait'], true)
            ? $request->query('paper')
            : 'a4-landscape';

        return view('print.drawing', [
            'drawing' => $drawing,
            'company' => $drawing->company,
            'project' => $drawing->project,
            'currentRev' => $currentRev,
            'previewUrl' => $previewUrl,
            'previewIsImage' => $previewIsImage,
            'timeline' => $drawing->getWorkflowTimeline(),
            'paper' => $paper,
            'generatedBy' => $user->name,
        ]);
    }
}

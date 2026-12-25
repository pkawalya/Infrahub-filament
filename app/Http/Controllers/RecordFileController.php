<?php

namespace App\Http\Controllers;

use App\Models\CdeProject;
use App\Models\RecordMessage;
use App\Services\DocumentStorage;
use Illuminate\Support\Facades\Gate;

/** Downloads a file attached to an RFI / submittal discussion, for people who can see the project. */
class RecordFileController extends Controller
{
    public function __invoke(int $message, int $index)
    {
        $msg = RecordMessage::withoutGlobalScopes()->find($message);
        $project = $msg ? CdeProject::withoutGlobalScopes()->find($msg->cde_project_id) : null;
        abort_unless($msg && $project && Gate::allows('view', $project), 404);
        // And the RFI or submittal it is attached to.
        abort_unless($msg->messageable()->exists(), 404);

        $file = $msg->attachments[$index] ?? null;
        abort_unless($file && RecordMessage::isAllowedPath($file['path'] ?? null, $project) && DocumentStorage::exists($file['path']), 404);

        return DocumentStorage::streamDownload($file['path'], (string) ($file['name'] ?? basename($file['path'])));
    }
}

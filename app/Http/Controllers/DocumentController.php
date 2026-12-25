<?php

namespace App\Http\Controllers;

use App\Models\DocumentVersion;
use App\Models\ProjectDocument;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /**
     * Download a document version.
     */
    public function download(DocumentVersion $version): StreamedResponse
    {
        // Verify the user has access to the project
        $document = $version->document;
        abort_if(! $document, 404, 'Document not found.');
        $this->authorizeAccess($document);

        // Log the download
        $document->logHistory('downloaded', 'Document downloaded via direct link', null, $version->id);

        // Memory-safe streaming (readStream in fixed chunks — never loads
        // the whole file into memory, safe for large documents).
        return \App\Services\DocumentStorage::streamDownload(
            $version->file_path,
            $version->original_filename,
            $version->mime_type,
        );
    }

    /**
     * Preview a document version (for PDFs and images).
     */
    public function preview(DocumentVersion $version)
    {
        // Verify the user has access to the project
        $document = $version->document;
        abort_if(! $document, 404, 'Document not found.');
        $this->authorizeAccess($document);

        if (! $version->canPreview()) {
            abort(400, 'This file type cannot be previewed.');
        }

        if (! \App\Services\DocumentStorage::exists($version->file_path)) {
            abort(404, 'Document file not found.');
        }

        // Log the view
        $document->logHistory('viewed', 'Document previewed', null, $version->id);

        $mimeType = $version->mime_type;
        $safeFilename = preg_replace('/[\r\n"\\\\]/', '_', (string) $version->original_filename) ?: 'document';
        $disposition = HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $safeFilename);

        // Memory-safe inline preview — streams the file from disk in
        // fixed-size chunks instead of loading it into memory.
        return response()->stream(
            function () use ($version) {
                $stream = \App\Services\DocumentStorage::readStream($version->file_path);

                if ($stream === null) {
                    return;
                }

                while (! feof($stream)) {
                    echo fread($stream, 8192);
                    flush();
                }

                fclose($stream);
            },
            200,
            [
                'Content-Type' => $mimeType,
                'Content-Disposition' => $disposition,
                'Cache-Control' => 'private, max-age=3600',
            ],
        );
    }

    /**
     * Authorize access to the document.
     */
    protected function authorizeAccess(ProjectDocument $document): void
    {
        $user = auth()->user();

        if (! $user) {
            abort(401, 'Unauthorized');
        }

        // Super admins can access all documents
        if ($user->isSuperAdmin()) {
            return;
        }

        // Fail closed if user or project has no company_id (prevents null === null bypass)
        $project = $document->project;
        if (! $project || empty($user->company_id) || empty($project->company_id) || (int) $project->company_id !== (int) $user->company_id) {
            abort(403, 'You do not have access to this document.');
        }

        // This older document store has no per-party rules.
        abort_if($user->isExternal(), 403, 'You do not have access to this document.');

        if (Gate::getPolicyFor($project) && ! Gate::allows('view', $project)) {
            abort(403, 'You do not have access to this document.');
        }
    }
}

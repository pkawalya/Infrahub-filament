<?php

namespace App\Http\Controllers;

use App\Filament\App\Support\ProjectNavigation;
use App\Models\CdeDocument;
use App\Services\DocumentStorage;
use App\Services\ProjectResponsibilityMatrix;
use App\Services\ProjectVisibility;
use Illuminate\Http\Request;

/** Opens a project document, or an earlier version of it, in the browser or as a download. */
class CdeFileController extends Controller
{
    /** Shown in the browser; anything else could run there, so it is only downloaded. */
    public const VIEWABLE = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'txt' => 'text/plain; charset=utf-8'];

    public function __invoke(Request $request, int $document, ?int $version = null)
    {
        $user = $request->user();
        // The model itself hides other companies' documents and those this party may not see.
        $document = CdeDocument::with('project')->findOrFail($document);
        $project = $document->project;
        abort_unless($project && $project->hasModule('cde')
            && ($user->isSuperAdmin() || $user->canManageCompany() || app(ProjectVisibility::class)->isOpen($user, $project))
            && ProjectNavigation::canOpen($project, $user, 'cde'), 403);

        $file = $document;
        $label = $document->revision;
        if ($version) {
            abort_unless(self::seesVersions($user, $document), 403);
            $file = $document->versions()->findOrFail($version);
            $label = $file->version_number;
        }
        abort_unless(DocumentStorage::exists($file->file_path), 404, 'The file is missing.');

        $type = strtolower($file->file_type ?: pathinfo($file->file_path, PATHINFO_EXTENSION));
        $name = preg_replace('/[^A-Za-z0-9_\-.]+/', '_', ($document->document_number ?: 'document').'_'.$label).'.'.preg_replace('/[^a-z0-9]/', '', $type);
        $inline = isset(self::VIEWABLE[$type]) && ! $request->boolean('download');

        $response = DocumentStorage::streamDownload($file->file_path, $name, $inline ? self::VIEWABLE[$type] : 'application/octet-stream');
        if ($inline) {
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition('inline', $name));
        }
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** Earlier versions may never have been issued: outside people need the right to see all documents, or to have uploaded it. */
    public static function seesVersions($user, CdeDocument $document): bool
    {
        return ! $user->isExternal() || (int) $document->uploaded_by === (int) $user->id
            || app(ProjectResponsibilityMatrix::class)->allows($user, $document->project, 'see_documents');
    }
}

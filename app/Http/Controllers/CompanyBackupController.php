<?php

namespace App\Http\Controllers;

use App\Models\CompanyBackup;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyBackupController extends Controller
{
    public function download(int $backup): StreamedResponse
    {
        $user = auth()->user();

        abort_unless($user && ($user->isCompanyAdmin() || $user->isSuperAdmin()), 403);

        // BelongsToCompany scope + explicit check: never another company's archive.
        $record = CompanyBackup::findOrFail($backup);
        abort_unless($user->isSuperAdmin() || (int) $record->company_id === (int) $user->company_id, 404);
        abort_unless($record->isUsable(), 404);

        return Storage::disk($record->disk)->download($record->path, $record->downloadName(), [
            'Content-Type' => 'application/zip',
        ]);
    }
}

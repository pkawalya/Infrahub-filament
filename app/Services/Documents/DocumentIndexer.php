<?php

namespace App\Services\Documents;

use App\Models\CdeDocument;
use App\Models\CdeDocumentIndex;
use App\Models\CdeDocumentPage;
use App\Services\DocumentStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Keeps the searchable text of a document in step with its current file. */
class DocumentIndexer
{
    public function __construct(private TextExtractor $extractor) {}

    public function index(CdeDocument $document): CdeDocumentIndex
    {
        // Noted as failed first: a file that crashes the reader is then not tried again every hour,
        // and the text of an earlier file cannot stay behind.
        $this->store($document, 'failed', []);
        [$status, $pages] = $this->read($document);

        return $this->store($document, $status, $pages);
    }

    private function store(CdeDocument $document, string $status, array $pages): CdeDocumentIndex
    {

        return DB::transaction(function () use ($document, $status, $pages) {
            CdeDocumentPage::withoutGlobalScopes()->where('cde_document_id', $document->id)->delete();
            foreach (array_chunk($pages, 100, true) as $chunk) {
                CdeDocumentPage::withoutGlobalScopes()->insert(array_map(fn ($page, $content) => [
                    'company_id' => $document->company_id, 'cde_project_id' => $document->cde_project_id,
                    'cde_document_id' => $document->id, 'page' => $page, 'content' => $content,
                ], array_keys($chunk), $chunk));
            }

            return CdeDocumentIndex::withoutGlobalScopes()->updateOrCreate(['cde_document_id' => $document->id], [
                'company_id' => $document->company_id, 'file_path' => $document->file_path, 'status' => $status,
                'pages' => $pages ? array_key_last($pages) : 0, 'insight' => null,
            ]);
        });
    }

    /** @return array{0: string, 1: array<int, string>} */
    private function read(CdeDocument $document): array
    {
        if (! DocumentStorage::exists($document->file_path)) {
            return ['missing', []];
        }
        $type = strtolower($document->file_type ?: pathinfo($document->file_path, PATHINFO_EXTENSION));
        if (! in_array($type, TextExtractor::TYPES, true)) {
            return ['unsupported', []];
        }

        $path = $document->file_path;
        $copy = null;
        try {
            $local = DocumentStorage::absolutePath($path);
            if ($local === null || ! is_file($local)) { // kept in the cloud
                $copy = tempnam(sys_get_temp_dir(), 'doc');
                file_put_contents($copy, DocumentStorage::readStream($path));
                $local = $copy;
            }
            $pages = $this->extractor->pages($local, $type);

            return [$pages ? 'ready' : 'no_text', $pages];
        } catch (\Throwable $e) {
            Log::warning('Document text not read', ['document' => $document->id, 'type' => $type, 'error' => $e->getMessage()]);

            return ['failed', []];
        } finally {
            $copy && @unlink($copy);
        }
    }

    /** Documents whose current file has not been read yet. */
    public static function waiting()
    {
        return CdeDocument::withoutGlobalScopes()->whereNull('cde_documents.deleted_at')->whereNotNull('cde_documents.file_path')
            ->whereNotExists(fn ($q) => $q->from('cde_document_indexes as i')->whereColumn('i.cde_document_id', 'cde_documents.id')
                ->whereColumn('i.file_path', 'cde_documents.file_path'));
    }
}

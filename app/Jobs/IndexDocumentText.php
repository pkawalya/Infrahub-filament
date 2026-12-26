<?php

namespace App\Jobs;

use App\Models\CdeDocument;
use App\Services\Documents\DocumentIndexer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IndexDocumentText implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public int $tries = 2;

    public function __construct(public int $documentId) {}

    public function handle(DocumentIndexer $indexer): void
    {
        $document = CdeDocument::withoutGlobalScopes()->find($this->documentId);
        $document && $indexer->index($document);
    }
}

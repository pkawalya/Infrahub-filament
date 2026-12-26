<?php

namespace App\Console\Commands;

use App\Services\Documents\DocumentIndexer;
use Illuminate\Console\Command;

class IndexDocuments extends Command
{
    protected $signature = 'documents:index {--limit=500 : Most documents to read in one run}';

    protected $description = 'Read the text of documents that cannot be searched yet';

    public function handle(DocumentIndexer $indexer): int
    {
        $results = [];
        // Ids first: each document read leaves the waiting list.
        foreach (DocumentIndexer::waiting()->orderBy('id')->limit((int) $this->option('limit'))->get() as $document) {
            $status = $indexer->index($document)->status;
            $results[$status] = ($results[$status] ?? 0) + 1;
        }
        $this->info($results ? 'Read: '.collect($results)->map(fn ($n, $s) => "{$n} {$s}")->join(', ') : 'Nothing to read.');

        return self::SUCCESS;
    }
}

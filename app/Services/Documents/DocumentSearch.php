<?php

namespace App\Services\Documents;

use App\Models\CdeDocumentPage;

/**
 * Search in the text of documents. Callers limit the documents to those the person may see.
 *
 * ponytail: plain LIKE within a project or company, so codes such as "C25/30" are found too;
 * add a full-text index when searches over tens of thousands of pages get slow.
 */
class DocumentSearch
{
    private const COMMON = ['the', 'and', 'for', 'are', 'was', 'what', 'which', 'when', 'where', 'who', 'how', 'does', 'this', 'that', 'with', 'from', 'our', 'is', 'in', 'of', 'to', 'on', 'or', 'an', 'by', 'at', 'it', 'be'];

    /** @return list<string> */
    public static function terms(string $text): array
    {
        $words = preg_split('/[\s,;:!?"“”()]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_filter(array_map(fn ($w) => trim($w, '.\''), $words), fn ($w) => mb_strlen($w) > 1 && ! in_array($w, self::COMMON, true));

        return array_slice(array_values(array_unique($words)), 0, 8);
    }

    private static function like(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }

    /** Ids of documents with a page that has all the words. */
    public static function documentsWithAll(string $text, int $projectId)
    {
        $query = CdeDocumentPage::where('cde_project_id', $projectId)->select('cde_document_id');
        $terms = self::terms($text);
        foreach ($terms as $term) {
            $query->where('content', 'like', self::like($term));
        }

        return $terms ? $query : $query->whereRaw('1 = 0');
    }

    /**
     * The best page of each document, most matching words first.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|array<int>  $documents  a query selecting document ids, or the ids
     * @return array<int, array{page: int, excerpt: string, score: int}> document id => match
     */
    public static function best($documents, string $text, int $limit = 8, int $width = 220): array
    {
        $terms = self::terms($text);
        if (! $terms) {
            return [];
        }
        $score = implode(' + ', array_fill(0, count($terms), '(content like ?)'));
        $found = [];
        // Several pages of one document may match, so look a little further than the limit.
        foreach (CdeDocumentPage::whereIn('cde_document_id', $documents)
            ->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->orWhere('content', 'like', self::like($term));
                }
            })
            ->selectRaw("cde_document_id, page, content, {$score} as score", array_map(self::like(...), $terms))
            ->orderByDesc('score')->orderBy('page')->limit($limit * 5)->get() as $page) {
            if (! isset($found[$page->cde_document_id]) && count($found) < $limit) {
                $found[$page->cde_document_id] = ['page' => $page->page, 'excerpt' => self::excerpt($page->content, $terms, $width), 'score' => (int) $page->score];
            }
        }

        return $found;
    }

    private static function excerpt(string $content, array $terms, int $width): string
    {
        $content = trim(preg_replace('/\s+/u', ' ', $content));
        $at = min(array_filter(array_map(fn ($t) => mb_stripos($content, $t), $terms), fn ($p) => $p !== false) ?: [0]);
        $start = max(0, $at - (int) ($width / 3));

        return ($start > 0 ? '…' : '').trim(mb_substr($content, $start, $width)).($start + $width < mb_strlen($content) ? '…' : '');
    }
}

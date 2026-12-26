<?php

namespace App\Services\Ai;

use App\Models\CdeDocument;
use App\Services\ProjectVisibility;
use App\Support\RecordUrl;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * AI text as safe HTML. Text inside documents can steer an AI, so nothing it writes may run,
 * load a picture or link anywhere; only citations of documents the reader can open become links.
 */
class AnswerFormatter
{
    public static function html(?string $markdown): HtmlString
    {
        $html = Str::markdown((string) $markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 30]);
        $html = strip_tags($html, '<p><br><strong><em><del><ul><ol><li><h1><h2><h3><h4><h5><h6><table><thead><tbody><tr><th><td><blockquote><code><pre><hr>');

        // [D12 p.3], [D12, p. 3-4], [D12 p.3; D15 p.1]
        $one = 'D(\d+)(?:,?\s*pp?\.?\s*(\d+)(?:\s*[-–,]\s*\d+)*)?';
        preg_match_all("/\[{$one}(?:\s*[;,]\s*{$one})*\]/", $html, $groups);
        preg_match_all('/D(\d+)/', implode(' ', $groups[0]), $ids);
        $documents = $ids[1] && auth()->user()
            ? app(ProjectVisibility::class)->onOpenProjects(CdeDocument::with('project')->whereKey(array_unique($ids[1])), auth()->user())->get()->keyBy('id') : collect();

        return new HtmlString(preg_replace_callback("/\[{$one}(?:\s*[;,]\s*{$one})*\]/", function ($group) use ($one, $documents) {
            preg_match_all("/{$one}/", $group[0], $refs, PREG_SET_ORDER);

            return implode(' ', array_filter(array_map(function ($ref) use ($documents) {
                $document = $documents->get((int) $ref[1]);
                $url = $document ? RecordUrl::for($document) : null;
                if (! $url) {
                    return '';
                }
                $url .= (str_contains($url, '?') ? '&' : '?').http_build_query(['doc' => $document->id] + (empty($ref[2]) ? [] : ['page' => $ref[2]]));

                return '<a class="ai-cite" href="'.e($url).'" title="'.e($document->title).'">'.e($document->document_number ?: $document->title).(empty($ref[2]) ? '' : ' p.'.$ref[2]).'</a>';
            }, $refs)));
        }, $html));
    }
}

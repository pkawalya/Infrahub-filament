<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * GUARDRAIL — Filament fills closure arguments BY NAME. In
 * ->relationship('client', 'name', fn ($q) => ...) the `$q` parameter
 * receives null: `$q->where()` crashes the form, and `$q?->where()`
 * silently drops the company filter (a dropdown then lists every
 * company's records). The query parameter must be called $query.
 */
class FilamentQueryClosureTest extends TestCase
{
    public function test_query_closures_use_the_query_parameter_name(): void
    {
        $bad = [];
        $pattern = '/(relationship|modifyQueryUsing|modifyOptionsQueryUsing|modifyRuleUsing)\([^;]*?(fn|function)\s*\(\s*(?:[\\\\\w]+\s+)?\$(?!query\b)(\w+)\s*\)/';

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (file($file->getPathname()) as $n => $line) {
                if (preg_match($pattern, $line, $m) && $m[1] !== 'modifyRuleUsing') {
                    $bad[] = str_replace(base_path().'/', '', $file->getPathname()).':'.($n + 1)." (\${$m[3]})";
                }
            }
        }

        $this->assertSame([], $bad, "Query closures must name their parameter \$query:\n- ".implode("\n- ", $bad));
    }
}

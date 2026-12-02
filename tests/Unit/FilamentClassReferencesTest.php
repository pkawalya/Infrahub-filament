<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * GUARDRAIL — no references to Filament classes that don't exist.
 *
 * The app was moved from Filament v3 to v4, which removed or moved classes
 * (e.g. Filament\Tables\Actions\Action, Filament\Notifications\Actions\Action,
 * Filament\Forms\Get). A stale reference doesn't fail until that exact code
 * runs — one silently dropped every in-app notification. This scans the
 * source for vendor Filament class names and checks each one resolves.
 */
class FilamentClassReferencesTest extends TestCase
{
    public function test_every_referenced_filament_class_exists(): void
    {
        $loader = require base_path('vendor/autoload.php');
        $prefixes = $loader->getPrefixesPsr4();
        $missing = [];

        foreach ($this->sourceFiles() as $file) {
            preg_match_all('/(?<![A-Za-z\\\\])\\\\?(Filament\\\\[A-Z][A-Za-z0-9_\\\\]*[A-Za-z0-9_])/', file_get_contents($file), $m);

            foreach (array_unique($m[1]) as $name) {
                if (! $this->resolves($name, $loader, $prefixes)) {
                    $missing[] = $name.'  ('.str_replace(base_path().'/', '', $file).')';
                }
            }

            // Used AS a class (Foo::make, new Foo, Foo::class): a folder of the
            // same name is not enough — e.g. Filament\Forms\Components\Actions
            // is a folder in v4, but the class moved to Filament\Schemas.
            preg_match_all('/(?<![A-Za-z\\\\])\\\\?(Filament\\\\[A-Z][A-Za-z0-9_\\\\]*[A-Za-z0-9_])\s*::|new\s+\\\\?(Filament\\\\[A-Z][A-Za-z0-9_\\\\]*[A-Za-z0-9_])/', file_get_contents($file), $used);
            // Short forms via a namespace import: `use Filament\Forms;` + `Forms\Components\X::make`.
            $code = file_get_contents($file);
            preg_match_all('/^use Filament\\\\([A-Za-z]+);/m', $code, $imports);
            foreach ($imports[1] as $ns) {
                preg_match_all('/(?<![\\\\\w])'.$ns.'\\\\([A-Z][\w\\\\]*\w)\s*::/', $code, $short);
                foreach ($short[1] as $rest) {
                    $used[1][] = "Filament\\{$ns}\\{$rest}";
                }
            }

            foreach (array_unique(array_filter([...$used[1], ...$used[2]])) as $name) {
                if (! (class_exists($name) || interface_exists($name) || enum_exists($name))) {
                    $missing[] = $name.' used as a class  ('.str_replace(base_path().'/', '', $file).')';
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), "Unknown Filament classes:\n- ".implode("\n- ", array_unique($missing)));
    }

    /** A function, class/interface/trait/enum, or a namespace that exists as a vendor directory. */
    protected function resolves(string $name, $loader, array $prefixes): bool
    {
        if (function_exists($name) || class_exists($name) || interface_exists($name) || trait_exists($name) || enum_exists($name) || $loader->findFile($name)) {
            return true;
        }

        foreach ($prefixes as $prefix => $dirs) {
            if (! str_starts_with($name.'\\', $prefix)) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($name, strlen($prefix)));
            foreach ($dirs as $dir) {
                if (is_dir($dir.'/'.$relative)) {
                    return true; // namespace import, e.g. `use Filament\Forms;`
                }
            }
        }

        return false;
    }

    protected function sourceFiles(): iterable
    {
        foreach (['app', 'resources/views', 'routes'] as $root) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($root), \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() === 'php') {
                    yield $file->getPathname();
                }
            }
        }
    }
}

<?php

namespace App\Services\Documents;

use Illuminate\Support\Facades\Process;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;

/**
 * Reads the text of a file on this server; nothing is sent anywhere.
 * PDFs need the `pdftotext` program (package poppler-utils).
 */
class TextExtractor
{
    public const TYPES = ['pdf', 'docx', 'pptx', 'xlsx', 'xls', 'csv', 'txt', 'md'];

    /** Longest text kept for one file, and the most unpacked text read from one Office file. */
    private const MAX_CHARS = 5_000_000;

    private const MAX_PART_BYTES = 50_000_000;

    /** Spreadsheets are loaded whole into memory, so big ones are left out. */
    private const MAX_SHEET_BYTES = 10_000_000;

    /** An Office file is a zip: a small one can unpack to far more than the server has memory for. */
    private const MAX_SHEET_UNPACKED = 40_000_000;

    private const PAGE_CHARS = 3000;

    /** @return array<int, string> page number => text; pages without text are left out */
    public function pages(string $path, string $type): array
    {
        $pages = match (strtolower($type)) {
            'pdf' => $this->pdf($path),
            'docx' => $this->split($this->office($path, '#^word/document\.xml$#')),
            'pptx' => $this->numbered($this->officeParts($path, '#^ppt/slides/slide(\d+)\.xml$#')),
            'xlsx', 'xls' => $this->sheets($path),
            'csv', 'txt', 'md' => $this->split((string) file_get_contents($path, length: self::MAX_CHARS)),
            default => [],
        };

        $total = 0;

        return array_filter(array_map(function ($text) use (&$total) {
            $text = mb_scrub((string) $text, 'UTF-8');
            $text = trim(preg_replace(['/[ \t\x{00A0}]+/u', '/\n\s*\n+/u'], [' ', "\n\n"], str_replace("\0", '', $text)) ?? '');
            $total += strlen($text);

            return $total > self::MAX_CHARS ? '' : $text;
        }, $pages), fn ($text) => $text !== '');
    }

    private function pdf(string $path): array
    {
        $result = Process::timeout(90)->run(['pdftotext', '-enc', 'UTF-8', '-layout', '-q', $path, '-']);
        if ($result->failed()) {
            throw new \RuntimeException('pdftotext failed: '.trim($result->errorOutput() ?: 'exit '.$result->exitCode()));
        }

        return $this->numbered(explode("\f", $result->output()));
    }

    private function office(string $path, string $pattern): string
    {
        return implode("\n", $this->officeParts($path, $pattern));
    }

    /** @return list<string> */
    private function officeParts(string $path, string $pattern): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('Not a readable Office file.');
        }

        $parts = [];
        $bytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            if ($entry && preg_match($pattern, $entry['name'], $match)) {
                if (($bytes += $entry['size']) > self::MAX_PART_BYTES) {
                    break;
                }
                // Tabs and paragraph ends become text; every other tag goes.
                $xml = preg_replace(['#<w:tab/>#', '#</(w|a):p>|<w:br[^>]*/>#', '#</w:tc>#'], ["\t", "\n", ' | '], (string) $zip->getFromIndex($i));
                $parts[(int) ($match[1] ?? 0)] = html_entity_decode(strip_tags((string) $xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }
        $zip->close();
        ksort($parts);

        return array_values($parts);
    }

    private function sheets(string $path): array
    {
        if (filesize($path) > self::MAX_SHEET_BYTES) {
            throw new \RuntimeException('Spreadsheet too large to read.');
        }
        // The reader follows from the content, never from guessing: other formats could unpack unchecked.
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) === true) {
            $format = IOFactory::READER_XLSX;
            $bytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $bytes += $zip->statIndex($i)['size'] ?? 0;
            }
            $zip->close();
            if ($bytes > self::MAX_SHEET_UNPACKED) {
                throw new \RuntimeException('Spreadsheet too large to read.');
            }
        } elseif (file_get_contents($path, length: 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            $format = IOFactory::READER_XLS;
        } else {
            throw new \RuntimeException('Not a readable spreadsheet.');
        }
        $reader = IOFactory::createReader($format);
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $text = '';
        foreach ($reader->load($path)->getAllSheets() as $sheet) {
            $text .= "\n[Sheet: {$sheet->getTitle()}]\n";
            foreach ($sheet->getRowIterator() as $row) {
                $cells = [];
                foreach ($row->getCellIterator() as $cell) {
                    // The result Excel saved, so formulas are never run here.
                    $value = trim((string) ($cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue()));
                    if ($value !== '') {
                        $cells[] = $value;
                    }
                }
                if ($cells) {
                    $text .= implode(' | ', $cells)."\n";
                }
                if (strlen($text) > self::MAX_CHARS) {
                    break 2;
                }
            }
        }

        return $this->split($text);
    }

    private function numbered(array $pages): array
    {
        return $pages ? array_combine(range(1, count($pages)), array_values($pages)) : [];
    }

    /** Files without pages are cut into page-sized parts at line ends. */
    private function split(string $text): array
    {
        $parts = [''];
        foreach (explode("\n", $text) as $line) {
            foreach (mb_str_split($line, self::PAGE_CHARS) ?: [''] as $piece) {
                if (mb_strlen($parts[array_key_last($parts)]) + mb_strlen($piece) > self::PAGE_CHARS) {
                    $parts[] = '';
                }
                $parts[array_key_last($parts)] .= $piece."\n";
            }
        }

        return $this->numbered($parts);
    }
}

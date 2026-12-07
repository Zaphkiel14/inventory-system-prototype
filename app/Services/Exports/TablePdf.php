<?php

namespace App\Services\Exports;

use App\Enums\ExportColumnType;
use App\Services\Property\PdfLimits;
use App\Support\DocumentLogo;
use App\Support\PdfPageNumbers;
use App\Support\PropertySettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Prints filtered tables as an A4 landscape PDF (view pdf.monitoring-table).
 *
 * Long cells are shortened: dompdf cannot split a row across pages, so a row
 * taller than a page would break the document, and its memory grows with the
 * text printed (the limits keep a full 1,000-row export well inside PdfLimits).
 * The Excel export keeps cells whole.
 *
 * @phpstan-type PdfColumn array{header: string, type: ExportColumnType, pdf?: bool}
 * @phpstan-type PdfSection array{heading: ?string, columns: non-empty-list<PdfColumn>, rows: list<list<mixed>>, footer?: list<mixed>, empty?: string}
 */
class TablePdf
{
    private const MAX_LINES = 6;

    private const MAX_LINE_LENGTH = 120;

    private const MAX_CELL_LENGTH = 300;

    /**
     * @param  list<string>  $filters
     * @param  array<string, string>  $summary
     * @param  list<PdfSection>  $sections
     */
    public function download(string $title, array $filters, array $summary, array $sections, string $generatedBy, string $filename): StreamedResponse
    {
        PdfLimits::raise();

        $pdf = Pdf::loadView('pdf.monitoring-table', [
            'title' => $title,
            'entity' => PropertySettings::entityName(),
            'logo' => DocumentLogo::dataUri(),
            'generatedBy' => $generatedBy,
            'generatedAt' => now(),
            'filters' => $filters,
            'summary' => $summary,
            'sections' => array_map(fn (array $section): array => [
                ...$section,
                'rows' => array_map(fn (array $row): array => array_map($this->shorten(...), $row), $section['rows']),
            ], $sections),
        ])->setPaper('a4', 'landscape');

        PdfPageNumbers::add($pdf);

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    private function shorten(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $lines = explode("\n", $value);
        $hidden = count($lines) - self::MAX_LINES;
        $lines = array_map(fn (string $line): string => Str::limit($line, self::MAX_LINE_LENGTH), array_slice($lines, 0, self::MAX_LINES));

        $text = Str::limit(implode("\n", $lines), self::MAX_CELL_LENGTH);

        return $hidden > 0 ? $text."\n… {$hidden} more (see the Excel export)" : $text;
    }
}

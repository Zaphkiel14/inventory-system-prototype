<?php

namespace App\Services\Property;

use Dompdf\Adapter\CPDF;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;

/**
 * The "Page x of y" footer of the ICS and PAR PDFs. Single and batch prints
 * both draw it here, so position, font, size and colour can't drift apart.
 * Call on an already rendered Dompdf.
 */
class PropertyDocumentPageFooter
{
    private const FONT = 'DejaVu Sans';

    private const SIZE = 8;

    private const COLOR = [0.42, 0.45, 0.5];

    private const OFFSET_RIGHT = 90;

    private const OFFSET_BOTTOM = 28;

    /** Number the pages across the whole PDF (a single document). */
    public static function wholePdf(Dompdf $dompdf): void
    {
        $canvas = $dompdf->getCanvas();

        $canvas->page_text(
            $canvas->get_width() - self::OFFSET_RIGHT,
            $canvas->get_height() - self::OFFSET_BOTTOM,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            self::font($dompdf->getFontMetrics()),
            self::SIZE,
            self::COLOR,
        );
    }

    /**
     * Number the pages of each document in a batch PDF on its own.
     *
     * @param  list<int>  $startPages  the 1-based page each document starts on
     */
    public static function perDocument(Dompdf $dompdf, array $startPages): void
    {
        $canvas = $dompdf->getCanvas();
        $labels = self::pageLabels($startPages, $canvas->get_page_count());

        /** @var CPDF $canvas */
        $canvas->page_script(function (int $pageNumber, int $pageCount, Canvas $page, FontMetrics $fontMetrics) use ($labels): void {
            if (isset($labels[$pageNumber])) {
                $page->text(
                    $page->get_width() - self::OFFSET_RIGHT,
                    $page->get_height() - self::OFFSET_BOTTOM,
                    $labels[$pageNumber],
                    self::font($fontMetrics),
                    self::SIZE,
                    self::COLOR,
                );
            }
        });
    }

    /**
     * Footer text for every page of a batch: each document runs from its start
     * page to the page before the next start (the last one to the end).
     * Repeated or out-of-range starts are ignored, and pages before the first
     * start get no label.
     *
     * @param  list<int>  $startPages  1-based, in any order
     * @return array<int, string> page number => "Page x of y"
     */
    public static function pageLabels(array $startPages, int $totalPages): array
    {
        $starts = array_values(array_unique(array_filter($startPages, fn (int $page) => $page >= 1 && $page <= $totalPages)));
        sort($starts);

        $labels = [];

        foreach ($starts as $index => $start) {
            $end = ($starts[$index + 1] ?? $totalPages + 1) - 1;

            for ($page = $start; $page <= $end; $page++) {
                $labels[$page] = 'Page '.($page - $start + 1).' of '.($end - $start + 1);
            }
        }

        return $labels;
    }

    private static function font(FontMetrics $fontMetrics): string
    {
        return (string) $fontMetrics->getFont(self::FONT);
    }
}

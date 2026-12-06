<?php

namespace App\Services\Reports\Charts;

use App\Enums\ReportSection;
use Illuminate\Support\Carbon;

/**
 * Picks and draws the PDF chart for a report section.
 *
 * Colours are the hex values of the Tailwind tones the Reports page uses, so
 * the PDF and the page read the same.
 */
final class ReportCharts
{
    /** @var array<string, string> */
    public const TONES = [
        'green' => '#10b981',
        'emerald' => '#10b981',
        'sky' => '#0ea5e9',
        'amber' => '#f59e0b',
        'orange' => '#f97316',
        'red' => '#ef4444',
        'violet' => '#8b5cf6',
        'zinc' => '#a1a1aa',
    ];

    /**
     * A `data:image/svg+xml;base64,...` URI, or null when the section has no
     * chart or there is nothing to draw.
     */
    public static function for(ReportSection $section, mixed $data): ?string
    {
        $svg = match ($section->value) {
            'movement' => self::movement($data),
            'stock-health' => self::stockHealth($data),
            'receiving-by-supplier' => self::bars($data, 'supplier', 'value', self::TONES['emerald'], 2),
            'stock-by-location' => self::bars($data, 'location', 'value', self::TONES['violet'], 2),
            'top-issued' => self::bars($data, 'item', 'units', self::TONES['sky']),
            'adjustments-by-type' => self::coloured($data, 'count', fn (mixed $row): string => self::tone(data_get($row, 'type'))),
            'requisitions-by-status' => self::coloured($data, 'count', fn (mixed $row): string => self::tone(data_get($row, 'status'))),
            default => null,
        };

        return $svg === null ? null : 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private static function movement(mixed $data): ?string
    {
        $rows = self::rows($data);

        $hasActivity = array_filter($rows, fn (mixed $r): bool => (bool) (data_get($r, 'received') || data_get($r, 'issued') || data_get($r, 'written_down'))) !== [];

        if (! $hasActivity) {
            return null;
        }

        $first = Carbon::parse((string) data_get(array_first($rows), 'date'));
        $last = Carbon::parse((string) data_get(array_last($rows), 'date'));
        $format = $first->diffInDays($last) > 120 ? 'M y' : 'M j';

        return SvgChart::line(
            array_map(fn (mixed $r): string => Carbon::parse((string) data_get($r, 'date'))->format($format), $rows),
            [
                ['label' => 'Received', 'color' => self::TONES['emerald'], 'values' => array_map(fn (mixed $r): int => (int) data_get($r, 'received'), $rows)],
                ['label' => 'Issued', 'color' => self::TONES['sky'], 'values' => array_map(fn (mixed $r): int => (int) data_get($r, 'issued'), $rows)],
                ['label' => 'Written down', 'color' => self::TONES['red'], 'values' => array_map(fn (mixed $r): int => (int) data_get($r, 'written_down'), $rows), 'dashed' => true],
            ],
        );
    }

    /**
     * @return list<mixed>
     */
    private static function rows(mixed $data): array
    {
        return is_iterable($data) ? iterator_to_array($data, false) : [];
    }

    private static function stockHealth(mixed $data): ?string
    {
        $segments = [
            ['label' => 'Out of stock', 'value' => (int) data_get($data, 'out'), 'color' => self::TONES['red']],
            ['label' => 'Critical', 'value' => (int) data_get($data, 'critical'), 'color' => self::TONES['orange']],
            ['label' => 'Reorder', 'value' => (int) data_get($data, 'reorder'), 'color' => self::TONES['amber']],
            ['label' => 'Healthy', 'value' => (int) data_get($data, 'healthy'), 'color' => self::TONES['green']],
        ];
        $total = array_sum(array_column($segments, 'value'));

        return $total > 0 ? SvgChart::donut($segments, number_format($total), 'active items') : null;
    }

    private static function bars(mixed $data, string $labelKey, string $valueKey, string $color, int $decimals = 0): ?string
    {
        $rows = array_map(fn (mixed $r): array => [
            'label' => (string) data_get($r, $labelKey),
            'value' => (float) data_get($r, $valueKey),
        ], self::rows($data));

        return $rows === [] ? null : SvgChart::bars($rows, $color, 640, $decimals);
    }

    /**
     * Bars with one tone per row (adjustment type, requisition status).
     *
     * @param  callable(mixed): string  $color
     */
    private static function coloured(mixed $data, string $valueKey, callable $color): ?string
    {
        $rows = array_map(fn (mixed $r): array => [
            'label' => (string) data_get($r, 'label'),
            'value' => (float) data_get($r, $valueKey),
            'color' => $color($r),
        ], self::rows($data));

        return $rows === [] ? null : SvgChart::bars($rows, self::TONES['zinc']);
    }

    /** Tone of a backed enum that has a color() helper. */
    private static function tone(mixed $enum): string
    {
        $name = is_object($enum) && method_exists($enum, 'color') ? $enum->color() : null;

        return self::TONES[$name] ?? self::TONES['zinc'];
    }
}

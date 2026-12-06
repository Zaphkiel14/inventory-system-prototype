<?php

namespace App\Services\Reports\Charts;

/**
 * Draws report charts as plain SVG strings that dompdf (php-svg-lib) can render.
 *
 * Only path, rect, line, polyline, circle and text are used, with presentation
 * attributes instead of CSS. Every label is escaped because item and supplier
 * names are user data.
 */
final class SvgChart
{
    private const FONT = 'DejaVu Sans';

    private const INK = '#374151';

    private const MUTED = '#6b7280';

    private const GRID = '#e5e7eb';

    /** Average glyph width of DejaVu Sans as a share of the font size. */
    private const GLYPH = 0.58;

    /**
     * Multi-series line chart.
     *
     * @param  list<string>  $labels  One x label per point.
     * @param  list<array{label: string, color: string, values: list<int|float>, dashed?: bool}>  $series
     */
    public static function line(array $labels, array $series, int $width = 640, int $height = 240): string
    {
        $left = 46;
        $right = 12;
        $top = 12;
        $bottom = 54;
        $plotW = $width - $left - $right;
        $plotH = $height - $top - $bottom;

        $max = 0.0;
        foreach ($series as $one) {
            $max = max($max, (float) max([0, ...$one['values']]));
        }
        [$niceMax, $step] = self::scale($max);

        $count = count($labels);
        $x = fn (int $i): float => $left + ($count <= 1 ? $plotW / 2 : $plotW * $i / ($count - 1));
        $y = fn (float $v): float => $top + $plotH - ($niceMax > 0 ? $plotH * $v / $niceMax : 0);

        $svg = '';
        for ($tick = 0.0; $tick <= $niceMax + 0.0001; $tick += $step) {
            $ty = round($y($tick), 1);
            $svg .= self::lineEl($left, $ty, $left + $plotW, $ty, $tick == 0.0 ? '#9ca3af' : self::GRID);
            $svg .= self::text($left - 6, $ty + 3, self::compact($tick), 8, self::MUTED, 'end');
        }

        $every = max(1, (int) ceil($count / max(1, (int) floor($plotW / 52))));
        foreach ($labels as $i => $label) {
            if ($i % $every === 0) {
                $svg .= self::text(round($x($i), 1), $top + $plotH + 14, $label, 8, self::MUTED, 'middle');
            }
        }

        foreach ($series as $one) {
            $points = [];
            foreach ($one['values'] as $i => $value) {
                $points[] = round($x($i), 1).','.round($y((float) $value), 1);
            }
            if ($points === []) {
                continue;
            }
            $dash = ($one['dashed'] ?? false) ? ' stroke-dasharray="4,3"' : '';
            $svg .= count($points) === 1
                ? '<circle cx="'.explode(',', $points[0])[0].'" cy="'.explode(',', $points[0])[1].'" r="2.5" fill="'.self::color($one['color']).'"/>'
                : '<polyline points="'.implode(' ', $points).'" fill="none" stroke="'.self::color($one['color']).'" stroke-width="1.8"'.$dash.'/>';
        }

        $legendX = $left;
        $legendY = $height - 12;
        foreach ($series as $one) {
            $svg .= '<rect x="'.$legendX.'" y="'.($legendY - 7).'" width="10" height="4" fill="'.self::color($one['color']).'"/>';
            $svg .= self::text($legendX + 14, $legendY - 2, $one['label'], 8.5, self::INK);
            $legendX += 14 + (int) ceil(self::textWidth($one['label'], 8.5)) + 18;
        }

        return self::wrap($width, $height, $svg);
    }

    /**
     * Horizontal bar chart with a value label at the end of every bar.
     *
     * @param  list<array{label: string, value: int|float, color?: string}>  $rows
     */
    public static function bars(array $rows, string $color, int $width = 640, int $decimals = 0): string
    {
        $rowH = 24;
        $top = 6;
        $height = $top + count($rows) * $rowH + 6;
        $fontSize = 8.5;

        $labels = array_map(fn (array $row): string => self::truncate($row['label'], 30), $rows);
        $labelW = (int) min(190, max(60, ceil(max([0, ...array_map(fn (string $l): float => self::textWidth($l, $fontSize), $labels)])) + 12));
        $valueW = 70;
        $plotW = $width - $labelW - $valueW;

        $max = max([0.0, ...array_map(fn (array $row): float => (float) $row['value'], $rows)]);

        $svg = self::lineEl($labelW, $top, $labelW, $height - 6, '#9ca3af');
        foreach ($rows as $i => $row) {
            $rowTop = $top + $i * $rowH;
            $barW = $max > 0 ? max(1.0, $plotW * max(0.0, (float) $row['value']) / $max) : 1.0;
            $svg .= self::text($labelW - 6, $rowTop + 15, $labels[$i], $fontSize, self::INK, 'end');
            $svg .= '<rect x="'.$labelW.'" y="'.($rowTop + 4).'" width="'.round($barW, 1).'" height="'.($rowH - 8).'" fill="'.self::color($row['color'] ?? $color).'"/>';
            $svg .= self::text(round($labelW + $barW + 5, 1), $rowTop + 15, number_format((float) $row['value'], $decimals), $fontSize, self::INK);
        }

        return self::wrap($width, $height, $svg);
    }

    /**
     * Donut with a total in the centre and a legend on the right.
     *
     * @param  list<array{label: string, value: int|float, color: string}>  $segments
     */
    public static function donut(array $segments, string $centreValue, string $centreCaption, int $width = 640, int $height = 200): string
    {
        $cx = 100.0;
        $cy = $height / 2;
        $outer = min(84.0, $cy - 8);
        $inner = $outer * 0.62;

        $total = array_sum(array_map(fn (array $s): float => max(0.0, (float) $s['value']), $segments));
        $svg = '';

        if ($total <= 0) {
            $svg .= self::ring($cx, $cy, $outer, $inner, 0, 359.99, '#e5e7eb');
        } else {
            $angle = 0.0;
            foreach ($segments as $segment) {
                $sweep = max(0.0, (float) $segment['value']) / $total * 360;
                if ($sweep <= 0) {
                    continue;
                }
                $svg .= self::ring($cx, $cy, $outer, $inner, $angle, $angle + min($sweep, 359.99), $segment['color']);
                $angle += $sweep;
            }
        }

        $svg .= self::text($cx, $cy + 4, $centreValue, 16, self::INK, 'middle', true);
        $svg .= self::text($cx, $cy + 18, $centreCaption, 8, self::MUTED, 'middle');

        $legendX = 230;
        $legendY = $cy - count($segments) * 11 + 6;
        foreach ($segments as $i => $segment) {
            $rowY = $legendY + $i * 22;
            $share = $total > 0 ? round((float) $segment['value'] / $total * 100) : 0;
            $svg .= '<rect x="'.$legendX.'" y="'.($rowY - 8).'" width="10" height="10" fill="'.self::color($segment['color']).'"/>';
            $svg .= self::text($legendX + 16, $rowY, self::truncate($segment['label'], 28), 9, self::INK);
            $svg .= self::text($legendX + 200, $rowY, number_format((float) $segment['value']).' ('.$share.'%)', 9, self::MUTED, 'end');
        }

        return self::wrap($width, $height, $svg);
    }

    /**
     * A donut slice as a filled path (two arcs and two radial lines).
     */
    private static function ring(float $cx, float $cy, float $outer, float $inner, float $from, float $to, string $color): string
    {
        $point = function (float $radius, float $deg) use ($cx, $cy): string {
            $rad = deg2rad($deg - 90);

            return round($cx + $radius * cos($rad), 2).' '.round($cy + $radius * sin($rad), 2);
        };
        $large = ($to - $from) > 180 ? 1 : 0;

        $d = 'M '.$point($outer, $from)
            .' A '.$outer.' '.$outer.' 0 '.$large.' 1 '.$point($outer, $to)
            .' L '.$point($inner, $to)
            .' A '.$inner.' '.$inner.' 0 '.$large.' 0 '.$point($inner, $from)
            .' Z';

        return '<path d="'.$d.'" fill="'.self::color($color).'" stroke="#ffffff" stroke-width="1"/>';
    }

    /**
     * Rounds a maximum up to a tidy axis ceiling and returns it with the tick step.
     *
     * @return array{0: float, 1: float}
     */
    private static function scale(float $max): array
    {
        if ($max <= 0) {
            return [4.0, 1.0];
        }

        $rough = $max / 4;
        $magnitude = 10 ** floor(log10($rough));
        $step = $magnitude;
        foreach ([1, 2, 2.5, 5, 10] as $multiple) {
            $step = $multiple * $magnitude;
            if ($step >= $rough) {
                break;
            }
        }

        return [ceil($max / $step) * $step, (float) $step];
    }

    private static function compact(float $value): string
    {
        return match (true) {
            $value >= 1_000_000 => rtrim(rtrim(number_format($value / 1_000_000, 1), '0'), '.').'M',
            $value >= 1_000 => rtrim(rtrim(number_format($value / 1_000, 1), '0'), '.').'K',
            default => rtrim(rtrim(number_format($value, 1), '0'), '.') ?: '0',
        };
    }

    private static function textWidth(string $text, float $size): float
    {
        return mb_strlen($text) * $size * self::GLYPH;
    }

    private static function truncate(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1))."\u{2026}" : $text;
    }

    private static function lineEl(float|int $x1, float|int $y1, float|int $x2, float|int $y2, string $stroke): string
    {
        return '<line x1="'.$x1.'" y1="'.$y1.'" x2="'.$x2.'" y2="'.$y2.'" stroke="'.$stroke.'" stroke-width="0.8"/>';
    }

    private static function text(float|int $x, float|int $y, string $text, float $size, string $fill, string $anchor = 'start', bool $bold = false): string
    {
        return '<text x="'.$x.'" y="'.$y.'" font-family="'.self::FONT.'" font-size="'.$size.'" fill="'.$fill.'" text-anchor="'.$anchor.'"'
            .($bold ? ' font-weight="bold"' : '').'>'.self::escape($text).'</text>';
    }

    /** Accepts only #rgb / #rrggbb so a colour can never carry markup. */
    private static function color(string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $color) === 1 ? $color : '#a1a1aa';
    }

    private static function escape(string $text): string
    {
        $clean = preg_replace('/[^\P{C}\n]|[\x{FFFE}\x{FFFF}]/u', '', $text) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function wrap(int $width, int $height, string $body): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="'.$width.'" height="'.$height.'" viewBox="0 0 '.$width.' '.$height.'">'
            .'<rect x="0" y="0" width="'.$width.'" height="'.$height.'" fill="#ffffff"/>'
            .$body.'</svg>';
    }
}

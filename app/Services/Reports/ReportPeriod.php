<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A resolved report window: whole days (inclusive), the equal-length window
 * before it, and the time-series bucket. Shared by the Reports page, the
 * exports and the API so every channel reads the same period.
 */
final readonly class ReportPeriod
{
    /**
     * Range options => label.
     */
    public const RANGES = [
        '30' => 'Last 30 days',
        '90' => 'Last 90 days',
        '180' => 'Last 6 months',
        '365' => 'Last 12 months',
        'ytd' => 'Year to date',
        'custom' => 'Custom range',
    ];

    public const BUCKETS = ['day', 'week', 'month'];

    public function __construct(
        public string $range,
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public CarbonImmutable $previousStart,
        public CarbonImmutable $previousEnd,
        public string $bucket,
    ) {}

    /**
     * Lenient resolution used by the page: unknown ranges become 90 days, bad
     * custom dates fall back to the last 30 days, and a reversed range swaps.
     */
    public static function fromInput(?string $range, ?string $from = null, ?string $to = null, ?string $groupBy = null): self
    {
        $range = array_key_exists((string) $range, self::RANGES) ? (string) $range : '90';

        $today = CarbonImmutable::today();
        $end = $today->endOfDay();

        $start = match ($range) {
            'ytd' => $today->startOfYear(),
            'custom' => self::parseDate($from) ?? $today->subDays(29),
            default => $today->subDays((int) $range - 1),
        };

        if ($range === 'custom') {
            $end = (self::parseDate($to) ?? $today)->endOfDay();
        }

        if ($start->gt($end)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        $start = $start->startOfDay();
        $days = self::spanInDays($start, $end);

        $bucket = $groupBy !== null && in_array($groupBy, self::BUCKETS, true)
            ? $groupBy
            : match (true) {
                $days <= 31 => 'day',
                $days <= 120 => 'week',
                default => 'month',
            };

        return new self(
            range: $range,
            start: $start,
            end: $end,
            previousStart: $start->subDays($days),
            previousEnd: $start->subSecond(),
            bucket: $bucket,
        );
    }

    /**
     * Whole days covered, both ends included.
     */
    public function days(): int
    {
        return self::spanInDays($this->start, $this->end);
    }

    /**
     * First day of the bucket a date falls in.
     */
    public function bucketKey(CarbonInterface $date): string
    {
        $date = CarbonImmutable::instance($date);

        return match ($this->bucket) {
            'day' => $date->toDateString(),
            'week' => $date->startOfWeek()->toDateString(),
            default => $date->startOfMonth()->toDateString(),
        };
    }

    /**
     * e.g. "Sep 8, 2026 – Dec 6, 2026".
     */
    public function label(): string
    {
        return $this->start->format('M j, Y').' – '.$this->end->format('M j, Y');
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function bounds(): array
    {
        return [$this->start, $this->end];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function previousBounds(): array
    {
        return [$this->previousStart, $this->previousEnd];
    }

    /**
     * @return array{range: string, from: string, to: string, previous_from: string, previous_to: string, group_by: string, timezone: string}
     */
    public function toArray(): array
    {
        return [
            'range' => $this->range,
            'from' => $this->start->toDateString(),
            'to' => $this->end->toDateString(),
            'previous_from' => $this->previousStart->toDateString(),
            'previous_to' => $this->previousEnd->toDateString(),
            'group_by' => $this->bucket,
            'timezone' => (string) config('app.timezone'),
        ];
    }

    private static function spanInDays(CarbonImmutable $start, CarbonImmutable $end): int
    {
        return (int) $start->startOfDay()->diffInDays($end->startOfDay()) + 1;
    }

    private static function parseDate(?string $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}

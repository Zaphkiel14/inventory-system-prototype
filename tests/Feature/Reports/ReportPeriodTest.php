<?php

use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0)); // a Sunday
});

test('a preset range ends today and covers the given number of whole days', function () {
    $period = ReportPeriod::fromInput('30', null, null, null);

    expect($period->range)->toBe('30')
        ->and($period->start->toDateString())->toBe('2026-11-07')
        ->and($period->start->toTimeString())->toBe('00:00:00')
        ->and($period->end->toDateString())->toBe('2026-12-06')
        ->and($period->end->toTimeString())->toBe('23:59:59')
        ->and($period->days())->toBe(30);
});

test('the previous period is the equal-length window right before the start', function () {
    $period = ReportPeriod::fromInput('30', null, null, null);

    expect($period->previousStart->toDateString())->toBe('2026-10-08')
        ->and($period->previousEnd->toDateString())->toBe('2026-11-06')
        ->and($period->previousEnd->toTimeString())->toBe('23:59:59');
});

test('year to date starts on the first of January', function () {
    $period = ReportPeriod::fromInput('ytd', null, null, null);

    expect($period->start->toDateString())->toBe('2026-01-01')
        ->and($period->end->toDateString())->toBe('2026-12-06')
        ->and($period->days())->toBe(340);
});

test('a custom range uses the given dates', function () {
    $period = ReportPeriod::fromInput('custom', '2026-03-01', '2026-03-31', null);

    expect($period->start->toDateString())->toBe('2026-03-01')
        ->and($period->end->toDateString())->toBe('2026-03-31')
        ->and($period->days())->toBe(31)
        ->and($period->previousEnd->toDateString())->toBe('2026-02-28')
        ->and($period->previousStart->toDateString())->toBe('2026-01-29');
});

test('a custom range with from after to swaps the dates', function () {
    $period = ReportPeriod::fromInput('custom', '2026-03-31', '2026-03-01', null);

    expect($period->start->toDateString())->toBe('2026-03-01')
        ->and($period->end->toDateString())->toBe('2026-03-31');
});

test('a custom range without usable dates falls back to the last 30 days', function () {
    $period = ReportPeriod::fromInput('custom', 'not-a-date', null, null);

    expect($period->start->toDateString())->toBe('2026-11-07')
        ->and($period->end->toDateString())->toBe('2026-12-06');
});

test('an unknown or missing range becomes 90 days', function (?string $range) {
    $period = ReportPeriod::fromInput($range, null, null, null);

    expect($period->range)->toBe('90')
        ->and($period->days())->toBe(90);
})->with(['bogus', null, '']);

test('the bucket follows the period length', function (string $range, string $bucket) {
    expect(ReportPeriod::fromInput($range, null, null, null)->bucket)->toBe($bucket);
})->with([
    '30 days' => ['30', 'day'],
    '90 days' => ['90', 'week'],
    '180 days' => ['180', 'month'],
    '365 days' => ['365', 'month'],
]);

test('the bucket thresholds are inclusive at 31 and 120 days', function (string $from, string $to, string $bucket) {
    expect(ReportPeriod::fromInput('custom', $from, $to, null)->bucket)->toBe($bucket);
})->with([
    '31 days' => ['2026-11-01', '2026-12-01', 'day'],
    '32 days' => ['2026-11-01', '2026-12-02', 'week'],
    '120 days' => ['2026-08-01', '2026-11-28', 'week'],
    '121 days' => ['2026-08-01', '2026-11-29', 'month'],
]);

test('an explicit group by overrides the automatic bucket', function () {
    expect(ReportPeriod::fromInput('30', null, null, 'month')->bucket)->toBe('month')
        ->and(ReportPeriod::fromInput('365', null, null, 'day')->bucket)->toBe('day');
});

test('bucket keys collapse dates to the start of their day, week or month', function () {
    $date = CarbonImmutable::parse('2026-11-18 15:30:00'); // a Wednesday

    expect(ReportPeriod::fromInput('30', null, null, 'day')->bucketKey($date))->toBe('2026-11-18')
        ->and(ReportPeriod::fromInput('30', null, null, 'week')->bucketKey($date))->toBe('2026-11-16')
        ->and(ReportPeriod::fromInput('30', null, null, 'month')->bucketKey($date))->toBe('2026-11-01');
});

test('toArray exposes the resolved period for exports and the api', function () {
    $array = ReportPeriod::fromInput('custom', '2026-03-01', '2026-03-31', 'week')->toArray();

    expect($array)->toMatchArray([
        'range' => 'custom',
        'from' => '2026-03-01',
        'to' => '2026-03-31',
        'previous_from' => '2026-01-29',
        'previous_to' => '2026-02-28',
        'group_by' => 'week',
        'timezone' => 'Asia/Manila',
    ]);
});

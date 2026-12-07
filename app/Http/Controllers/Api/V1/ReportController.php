<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReportSection;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportFilterRequest;
use App\Models\InventoryItems;
use App\Services\Reports\ReportAnalytics;
use App\Services\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Public, read-only JSON reports. Takes the same filters and returns the same
 * figures as the PDF and Excel exports.
 */
class ReportController extends Controller
{
    private const CACHE_SECONDS = 60;

    public function __construct(private readonly ReportAnalytics $analytics) {}

    /**
     * Every requested section (all of them by default), keyed by section value.
     */
    public function index(ReportFilterRequest $request): JsonResponse
    {
        $period = $request->period();
        $data = [];

        foreach ($request->sections() as $section) {
            $data[$section->value] = $this->sectionData($section, $period, $request);
        }

        return $this->respond($data, $this->meta($period, $request));
    }

    /**
     * One section. The `sections` filter doesn't apply here.
     */
    public function show(ReportSection $section, ReportFilterRequest $request): JsonResponse
    {
        $period = $request->period();

        return $this->respond($this->sectionData($section, $period, $request), [
            ...$this->meta($period, $request),
            'section' => [
                'key' => $section->value,
                'label' => $section->label(),
                'description' => $section->description(),
                'snapshot' => $section->isSnapshot(),
            ],
        ]);
    }

    private function sectionData(ReportSection $section, ReportPeriod $period, ReportFilterRequest $request): mixed
    {
        $data = $this->analytics->section(
            $section,
            $period,
            $section->supportsLimit() ? $this->limit($request) : null,
            $request->expiringDays(),
        );

        // The summary's money totals are the only ones the service leaves unrounded.
        if ($section === ReportSection::Summary) {
            $data['stock_value'] = round($data['stock_value'], 2);
            $data['expired_value'] = round($data['expired_value'], 2);
        }

        if ($section === ReportSection::ReorderItems) {
            return $data->map(fn (InventoryItems $item): array => $this->publicReorderRow($item));
        }

        return $data;
    }

    /**
     * An explicit list, so no internal id or later model attribute reaches
     * anonymous callers. The receiving time carries its UTC offset.
     *
     * @return array{name: string, item_code: string, unit: string, minimum_stock: int, reorder_level: int, available_qty: int, last_received_at: ?string, health: string, shortfall: int}
     */
    private function publicReorderRow(InventoryItems $item): array
    {
        return [
            'name' => $item->name,
            'item_code' => $item->item_code,
            'unit' => $item->unit,
            'minimum_stock' => $item->minimum_stock,
            'reorder_level' => $item->reorder_level,
            'available_qty' => (int) $item->available_qty,
            'last_received_at' => $item->last_received_at === null
                ? null
                : CarbonImmutable::parse($item->last_received_at)->toIso8601String(),
            'health' => $item->health,
            'shortfall' => $item->shortfall,
        ];
    }

    private function limit(ReportFilterRequest $request): int
    {
        return $request->limit() ?? ReportFilterRequest::MAX_LIMIT;
    }

    /**
     * @return array{period: array{range: string, from: string, to: string, previous_from: string, previous_to: string, group_by: string}, limit: int, expiring_days: int, generated_at: string, api_version: string}
     */
    private function meta(ReportPeriod $period, ReportFilterRequest $request): array
    {
        $window = $period->toArray();
        unset($window['timezone']);

        return [
            'period' => $window,
            'limit' => $this->limit($request),
            'expiring_days' => $request->expiringDays(),
            'generated_at' => now()->toIso8601String(),
            'api_version' => 'v1',
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function respond(mixed $data, array $meta): JsonResponse
    {
        return response()
            ->json(['data' => $data, 'meta' => $meta])
            ->setPublic()
            ->setMaxAge(self::CACHE_SECONDS);
    }
}

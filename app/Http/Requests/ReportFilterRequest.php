<?php

namespace App\Http\Requests;

use App\Enums\ReportSection;
use App\Services\Reports\ReportPeriod;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The shared report filter contract, validated strictly (unlike the page).
 * Used by the exports and the API. Redirects with errors for web requests and
 * answers 422 JSON for API requests.
 */
class ReportFilterRequest extends FormRequest
{
    public const MAX_LIMIT = 100;

    public const MAX_SPAN_DAYS = 1096;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * PHP's date parser throws on a NUL byte, which would be a 500. Swap such a
     * value for one that simply fails validation.
     */
    protected function prepareForValidation(): void
    {
        foreach (['from', 'to'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && str_contains($value, "\0")) {
                $this->merge([$field => 'invalid']);
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'range' => ['nullable', 'string', Rule::in(array_keys(ReportPeriod::RANGES))],
            'from' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d', 'before_or_equal:to', 'before_or_equal:today'],
            'to' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'group_by' => ['nullable', Rule::in(ReportPeriod::BUCKETS)],
            'sections' => ['nullable', 'array'],
            'sections.*' => ['string', Rule::enum(ReportSection::class)],
            'limit' => ['nullable', 'integer', 'between:1,'.self::MAX_LIMIT],
            'expiring_days' => ['nullable', 'integer', 'between:1,365'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('range', '90') !== 'custom') {
                return;
            }

            $days = $this->date('from')?->startOfDay()->diffInDays($this->date('to')?->startOfDay());

            if ($days !== null && $days + 1 > self::MAX_SPAN_DAYS) {
                $validator->errors()->add('to', 'The date range may not span more than 3 years.');
            }
        }];
    }

    public function period(): ReportPeriod
    {
        return ReportPeriod::fromInput(
            $this->input('range', '90'),
            $this->input('from'),
            $this->input('to'),
            $this->input('group_by'),
        );
    }

    /**
     * @return list<ReportSection>
     */
    public function sections(): array
    {
        $values = $this->input('sections');

        if (! is_array($values) || $values === []) {
            return ReportSection::cases();
        }

        return array_values(array_filter(
            ReportSection::cases(),
            fn (ReportSection $section): bool => in_array($section->value, $values, true),
        ));
    }

    public function limit(): ?int
    {
        return $this->filled('limit') ? (int) $this->input('limit') : null;
    }

    public function expiringDays(): int
    {
        return $this->filled('expiring_days') ? (int) $this->input('expiring_days') : 30;
    }
}

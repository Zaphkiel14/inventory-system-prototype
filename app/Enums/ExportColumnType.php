<?php

namespace App\Enums;

use App\Services\Exports\TableWorkbook;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * What a column of a table export holds, and so how it is written to Excel and
 * printed in a PDF.
 */
enum ExportColumnType: string
{
    case Text = 'text';
    case Integer = 'integer';
    /** A change or difference, where the + matters. */
    case SignedInteger = 'signed_integer';
    case Decimal = 'decimal';
    case Money = 'money';
    case Date = 'date';
    case DateTime = 'datetime';

    /**
     * The Excel number format code.
     *
     * @return non-empty-string
     */
    public function excelFormat(): string
    {
        return match ($this) {
            self::Text => TableWorkbook::TEXT,
            self::Integer => TableWorkbook::INTEGER,
            self::SignedInteger => TableWorkbook::SIGNED_INTEGER,
            self::Decimal => TableWorkbook::DECIMAL,
            self::Money => TableWorkbook::CURRENCY,
            self::Date => TableWorkbook::DATE,
            self::DateTime => TableWorkbook::DATETIME,
        };
    }

    /** The raw value as printed text; "—" when there is none. */
    public function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($this) {
            self::Text => (string) $value,
            self::Integer => number_format((float) $value),
            self::SignedInteger => ((float) $value > 0 ? '+' : '').number_format((float) $value),
            self::Decimal => number_format((float) $value, 2),
            self::Money => ((float) $value < 0 ? '-' : '').'₱'.number_format(abs((float) $value), 2),
            self::Date => $this->toDate($value)->format('M d, Y'),
            self::DateTime => $this->toDate($value)->format('M d, Y h:i A'),
        };
    }

    /** Numeric columns are right-aligned. */
    public function isNumeric(): bool
    {
        return in_array($this, [self::Integer, self::SignedInteger, self::Decimal, self::Money], true);
    }

    private function toDate(mixed $value): CarbonImmutable
    {
        return $value instanceof DateTimeInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse((string) $value);
    }
}

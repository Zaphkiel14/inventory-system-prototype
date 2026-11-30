<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/**
 * Literal "contains" searches with LIKE. A user's % or _ is escaped so it
 * matches itself instead of acting as a wildcard.
 *
 * SQLite has no default LIKE escape character, and a backslash would have to
 * be written differently in MySQL and SQLite string literals. So the escape
 * character is "!", given explicitly in an ESCAPE clause that works on every
 * driver:
 *
 *     $query->whereRaw(Like::clause('lines.item_name'), [Like::contains($search)]);
 *     $query->whereRaw(Like::clause('lines.serial_number'), [$term], 'or');
 *
 * (whereRaw with 'or' rather than orWhereRaw, which takes no Expression.)
 */
class Like
{
    public const ESCAPE = '!';

    /**
     * The term trimmed, with the escape character, % and _ escaped, and wrapped in %…%.
     */
    public static function contains(string $term): string
    {
        $escaped = str_replace(
            [self::ESCAPE, '%', '_'],
            [self::ESCAPE.self::ESCAPE, self::ESCAPE.'%', self::ESCAPE.'_'],
            trim($term),
        );

        return '%'.$escaped.'%';
    }

    /**
     * A "column LIKE ? ESCAPE '!'" clause for whereRaw() with a
     * Like::contains() binding. The column is quoted by the grammar of the
     * query it ends up in (e.g. `lines`.`item_name` on MySQL, where LINES
     * is reserved). $column must be a hard-coded column name, never input.
     */
    public static function clause(string $column): Expression
    {
        return new class($column) implements Expression
        {
            public function __construct(private string $column) {}

            public function getValue(Grammar $grammar): string
            {
                return $grammar->wrap($this->column)." like ? escape '".Like::ESCAPE."'";
            }
        };
    }
}

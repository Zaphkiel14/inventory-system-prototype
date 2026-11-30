<?php

use App\Support\Like;
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\SQLiteConnection;

it('quotes the column for the query\'s grammar and names the escape character', function (Closure $grammar, string $expected) {
    expect(Like::clause('lines.item_name')->getValue($grammar()))->toBe($expected);
})->with([
    'MySQL' => [fn () => new MySqlGrammar(new MySqlConnection(fn () => null)), "`lines`.`item_name` like ? escape '!'"],
    'SQLite' => [fn () => new SQLiteGrammar(new SQLiteConnection(fn () => null)), "\"lines\".\"item_name\" like ? escape '!'"],
]);

it('trims the term, escapes the escape character, % and _, and wraps it in %', function () {
    expect(Like::contains(' 100%_off! '))->toBe('%100!%!_off!!%');
});

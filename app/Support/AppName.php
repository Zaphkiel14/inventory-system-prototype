<?php

namespace App\Support;

/**
 * The application's two names: the acronym (app.name) and what it stands for
 * (app.full_name). Config is read on every call, so runtime changes apply.
 */
class AppName
{
    public static function short(): string
    {
        return (string) config('app.name');
    }

    public static function full(): string
    {
        $full = (string) config('app.full_name');

        return blank($full) ? self::short() : $full;
    }

    public static function hasFullName(): bool
    {
        return self::full() !== self::short();
    }

    /**
     * The full name cut into pieces, with the word initials that spell the
     * acronym marked. Words that don't contribute a letter are skipped. Unless
     * every letter is found, the whole name is one unhighlighted piece.
     *
     * The text is raw, so it must be escaped on output.
     *
     * @return list<array{text: string, highlight: bool}>
     */
    public static function segments(): array
    {
        $full = self::full();
        $plain = [['text' => $full, 'highlight' => false]];

        if (! self::hasFullName()) {
            return $plain;
        }

        preg_match_all('/[\p{L}\p{N}]\p{M}*/u', self::short(), $acronym);
        $letters = $acronym[0];

        // Each match is a word; the group is its initial.
        preg_match_all('/([\p{L}\p{N}]\p{M}*)[\p{L}\p{M}\p{N}\'’]*/u', $full, $words, PREG_OFFSET_CAPTURE);

        $segments = [];
        $matched = 0;
        $end = 0;

        foreach ($words[1] as [$initial, $offset]) {
            if ($matched === count($letters)) {
                break;
            }

            if (mb_strtolower($initial) !== mb_strtolower($letters[$matched])) {
                continue;
            }

            // Offsets are in bytes, so these use the byte-based string functions.
            if ($offset > $end) {
                $segments[] = ['text' => substr($full, $end, $offset - $end), 'highlight' => false];
            }

            $segments[] = ['text' => $initial, 'highlight' => true];
            $end = $offset + strlen($initial);
            $matched++;
        }

        if ($letters === [] || $matched < count($letters)) {
            return $plain;
        }

        if ($end < strlen($full)) {
            $segments[] = ['text' => substr($full, $end), 'highlight' => false];
        }

        return $segments;
    }
}

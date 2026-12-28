<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Puts text typed by people into Markdown mail templates as plain text, so a
 * link, image or heading typed on the public form is shown, never rendered.
 *
 * Markdown characters become HTML entities rather than backslash escapes:
 * the HTML part shows them literally, and the plain-text part decodes them
 * instead of showing stray backslashes.
 */
class MailMarkdown
{
    public static function text(?string $value): HtmlString
    {
        $escaped = preg_replace_callback(
            '/[\\\\`*_\[\]|~]/',
            fn (array $match): string => '&#'.ord($match[0]).';',
            e(Str::squish((string) $value)),
        );

        return new HtmlString((string) $escaped);
    }
}

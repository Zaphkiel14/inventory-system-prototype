<?php

namespace App\Support\Manual;

use App\Enums\ManualRole;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The User Manual's guides: a manifest (manual.json) plus one Markdown file
 * per guide. Every public method takes the reader and only ever returns what
 * that user may open (a guide's "gate"). Parsed guides are cached by file
 * modification time; nothing that depends on the reader is cached.
 *
 * @phpstan-type Entry array{slug: string, title: string, summary: string, roles: list<string>, keywords: list<string>, route: ?string, related: list<string>, gate: ?string, sectionKey: string, sectionTitle: string, file: string}
 * @phpstan-type Parsed array{html: string, headings: string, body: string, images: list<string>}
 * @phpstan-type Guide array{slug: string, title: string, summary: string, roles: list<ManualRole>, sectionKey: string, sectionTitle: string, url: string, openUrl: ?string, openLabel: ?string}
 * @phpstan-type Result array{slug: string, title: string, summary: string, roles: list<ManualRole>, sectionKey: string, sectionTitle: string, url: string, openUrl: ?string, openLabel: ?string, titleHtml: HtmlString, snippetHtml: HtmlString}
 */
class ManualLibrary
{
    public const MAX_QUERY_LENGTH = 100;

    private const SNIPPET_LENGTH = 160;

    /** Dropped from a search unless nothing else is left. */
    private const FILLER_WORDS = [
        'a', 'an', 'and', 'are', 'can', 'do', 'does', 'for', 'how', 'i', 'in', 'is', 'it', 'my',
        'of', 'on', 'the', 'to', 'what', 'when', 'where', 'why', 'with',
    ];

    /** @var array<string, Entry>|null */
    private ?array $manifest = null;

    /** @var array<string, Parsed>|null keyed by slug */
    private ?array $parsed = null;

    /** @var array<string, string> folded form of each non-ASCII character seen */
    private array $folds = [];

    /**
     * Sections in manifest order, without the empty ones.
     *
     * @return list<array{key: string, title: string, guides: list<Guide>}>
     */
    public function sections(User $user, ?ManualRole $role = null): array
    {
        $sections = [];

        foreach ($this->allowed($user, $role) as $entry) {
            $key = $entry['sectionKey'];
            $sections[$key] ??= ['key' => $key, 'title' => $entry['sectionTitle'], 'guides' => []];
            $sections[$key]['guides'][] = $this->guide($user, $entry, $role);
        }

        return array_values($sections);
    }

    /**
     * The guide the manual opens on, whatever the job filter says.
     */
    public function firstSlug(User $user): ?string
    {
        return array_key_first($this->allowed($user));
    }

    /**
     * @return Guide|null null when there is no such guide or the user may not open it
     */
    public function find(User $user, string $slug, ?ManualRole $role = null): ?array
    {
        $entry = $this->allowed($user)[$slug] ?? null;

        return $entry === null ? null : $this->guide($user, $entry, $role);
    }

    /**
     * @return list<Guide>
     */
    public function related(User $user, string $slug, ?ManualRole $role = null): array
    {
        $allowed = $this->allowed($user);
        $related = [];

        foreach ($allowed[$slug]['related'] ?? [] as $other) {
            if (isset($allowed[$other]) && $other !== $slug) {
                $related[] = $this->guide($user, $allowed[$other], $role);
            }
        }

        return $related;
    }

    /**
     * The guides before and after this one. They stay within the job filter
     * when the guide is part of it.
     *
     * @return array{0: Guide|null, 1: Guide|null}
     */
    public function neighbours(User $user, string $slug, ?ManualRole $role = null): array
    {
        $entries = $this->allowed($user, $role);

        if (! isset($entries[$slug])) {
            $entries = $this->allowed($user);
        }

        $slugs = array_keys($entries);
        $index = array_search($slug, $slugs, true);

        if ($index === false) {
            return [null, null];
        }

        $at = fn (int $position): ?array => isset($slugs[$position])
            ? $this->guide($user, $entries[$slugs[$position]], $role)
            : null;

        return [$at($index - 1), $at($index + 1)];
    }

    /**
     * The guide's body. Links to guides the user can't open become plain text.
     */
    public function html(User $user, string $slug, ?ManualRole $role = null): ?HtmlString
    {
        $allowed = $this->allowed($user);

        if (! isset($allowed[$slug])) {
            return null;
        }

        $html = preg_replace_callback(
            '~<a data-guide="([^"#]*)(#[^"]*)?">(.*?)</a>~s',
            fn (array $match): string => isset($allowed[$match[1]])
                ? '<a href="'.e($this->url($match[1], $role).$match[2]).'" wire:navigate>'.$match[3].'</a>'
                : $match[3],
            $this->parse($allowed[$slug])['html'],
        );

        return new HtmlString((string) $html);
    }

    /**
     * Guides matching every word of the query at the start of a word, best
     * matches first: the title outranks keywords, then headings, then the text,
     * and at each level a whole word outranks the start of a longer one.
     *
     * @return list<Result>
     */
    public function search(User $user, string $query, ?ManualRole $role = null): array
    {
        $terms = $this->terms($query);

        if ($terms === []) {
            return [];
        }

        $scored = [];

        foreach ($this->allowed($user, $role) as $entry) {
            $parsed = $this->parse($entry);
            $fields = [
                1000 => $this->fold($entry['title']),
                100 => $this->fold(implode(' ', $entry['keywords'])),
                10 => $this->fold($parsed['headings']),
                1 => $this->fold($entry['summary'].' '.$parsed['body']),
            ];
            $score = 0;

            foreach ($terms as $term) {
                $best = 0;

                foreach ($fields as $weight => $text) {
                    if (preg_match($this->wordStart($term, whole: true), $text) === 1) {
                        $best = $weight * 2;
                        break;
                    }

                    if (preg_match($this->wordStart($term), $text) === 1) {
                        $best = $weight;
                        break;
                    }
                }

                if ($best === 0) {
                    continue 2;
                }

                $score += $best;
            }

            $scored[] = [$score, [
                ...$this->guide($user, $entry, $role),
                'titleHtml' => $this->highlight($entry['title'], $terms),
                'snippetHtml' => $this->snippet($entry['summary'], $parsed['body'], $terms),
            ]];
        }

        // usort is stable, so equal scores keep manifest order.
        usort($scored, fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_column($scored, 1);
    }

    /**
     * Whether a guide the user may open shows this screenshot.
     */
    public function allowsImage(User $user, string $image): bool
    {
        foreach ($this->allowed($user) as $entry) {
            if (in_array($image, $this->parse($entry)['images'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, Entry> keyed by slug, in manifest order
     */
    private function allowed(User $user, ?ManualRole $role = null): array
    {
        $gate = Gate::forUser($user);

        return array_filter($this->manifest(), fn (array $entry): bool => ($entry['gate'] === null || $gate->allows($entry['gate']))
            && ($role === null || in_array($role->value, $entry['roles'], true)));
    }

    /**
     * @return array<string, Entry>
     */
    private function manifest(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        $root = (string) config('manual.path');
        $path = $root.'/manual.json';
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
        $entries = [];

        foreach ($data['sections'] ?? [] as $section) {
            foreach ($section['guides'] ?? [] as $guide) {
                $slug = (string) ($guide['slug'] ?? '');
                $file = $root.'/guides/'.$slug.'.md';

                if (preg_match('/^[a-z0-9-]+$/', $slug) !== 1 || ! is_file($file)) {
                    continue;
                }

                $entries[$slug] = [
                    'slug' => $slug,
                    'title' => (string) ($guide['title'] ?? $slug),
                    'summary' => (string) ($guide['summary'] ?? ''),
                    'roles' => array_values($guide['roles'] ?? []),
                    'keywords' => array_values($guide['keywords'] ?? []),
                    'route' => $guide['route'] ?? null,
                    'related' => array_values($guide['related'] ?? []),
                    'gate' => $guide['gate'] ?? null,
                    'sectionKey' => (string) ($section['key'] ?? ''),
                    'sectionTitle' => (string) ($section['title'] ?? ''),
                    'file' => $file,
                ];
            }
        }

        return $this->manifest = $entries;
    }

    /**
     * @param  Entry  $entry
     * @return Guide
     */
    private function guide(User $user, array $entry, ?ManualRole $role): array
    {
        $openUrl = $entry['route'] === null ? null : $this->openUrl($user, $entry['route']);

        return [
            'slug' => $entry['slug'],
            'title' => $entry['title'],
            'summary' => $entry['summary'],
            'roles' => array_values(array_filter(array_map(ManualRole::tryFrom(...), $entry['roles']))),
            'sectionKey' => $entry['sectionKey'],
            'sectionTitle' => $entry['sectionTitle'],
            'url' => $this->url($entry['slug'], $role),
            'openUrl' => $openUrl,
            'openLabel' => $openUrl === null ? null : $this->pageName((string) $entry['route']),
        ];
    }

    private function url(string $slug, ?ManualRole $role): string
    {
        return route('manual.show', ['guide' => $slug, ...($role === null ? [] : ['for' => $role->value])]);
    }

    /**
     * The page a guide is about, or null when it doesn't exist, needs a
     * parameter or is behind a `can:` the user fails.
     */
    private function openUrl(User $user, string $routeName): ?string
    {
        $route = Route::getRoutes()->getByName($routeName);

        if ($route === null || $route->parameterNames() !== []) {
            return null;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')
                && Gate::forUser($user)->denies(explode(',', substr($middleware, 4))[0])) {
                return null;
            }
        }

        return route($routeName);
    }

    private function pageName(string $routeName): string
    {
        $home = config('navigation.home');

        if ($routeName === $home['route']) {
            return $home['label'];
        }

        foreach (config('navigation.sections', []) as $section) {
            if (isset($section['pages'][$routeName])) {
                return $section['pages'][$routeName];
            }
        }

        return Str::of($routeName)->afterLast('.')->replace(['-', '_'], ' ')->title()->toString();
    }

    /**
     * @param  Entry  $entry
     * @return Parsed
     */
    private function parse(array $entry): array
    {
        return ($this->parsed ??= $this->parseAll())[$entry['slug']];
    }

    /**
     * Every guide, parsed and cached as one entry: searching and serving images
     * read them all, so this is one cache read instead of one per guide.
     *
     * @return array<string, Parsed>
     */
    private function parseAll(): array
    {
        $manifest = $this->manifest();
        $stamps = array_map(fn (array $entry): string => $entry['file'].':'.filemtime($entry['file']), $manifest);

        // The code's own times are in the key, so a deploy that changes the rendering drops old entries.
        $key = 'manual:'.md5(implode('|', [
            ...array_values($stamps),
            (string) config('manual.images'),
            $this->imagesStamp(),
            filemtime(__FILE__),
            filemtime(__DIR__.'/ManualMarkdown.php'),
        ]));

        return Cache::remember($key, now()->addDay(), fn (): array => array_map(
            fn (array $entry): array => app(ManualMarkdown::class)->parse((string) file_get_contents($entry['file'])),
            $manifest,
        ));
    }

    /**
     * Changes when a screenshot is added, removed or retaken (overwriting a
     * file leaves the folder's own time alone).
     */
    private function imagesStamp(): string
    {
        $folder = (string) config('manual.images');

        if (! is_dir($folder)) {
            return '';
        }

        $files = glob($folder.'/*') ?: [];

        return count($files).':'.max([filemtime($folder), ...array_map(filemtime(...), $files)]);
    }

    /**
     * Lower-case and without accents. A character with no ASCII form becomes a
     * space, so it still separates words.
     */
    private function fold(string $text): string
    {
        if (preg_match_all('/[^\x00-\x7F]/u', $text, $found) > 0) {
            $map = [];

            foreach (array_unique($found[0]) as $character) {
                $map[$character] = $this->foldCharacter($character);
            }

            $text = strtr($text, $map);
        }

        return strtolower($text);
    }

    private function foldCharacter(string $character): string
    {
        return $this->folds[$character] ??= Str::ascii($character) ?: ' ';
    }

    /**
     * Matches the term where a word begins, or only as a whole word.
     */
    private function wordStart(string $term, bool $whole = false): string
    {
        return '/(?<![a-z0-9])'.preg_quote($term, '/').($whole ? '(?![a-z0-9])' : '').'/';
    }

    /**
     * @return list<string>
     */
    private function terms(string $query): array
    {
        $query = $this->fold(mb_substr($query, 0, self::MAX_QUERY_LENGTH));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $query, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_unique($words));
        $meaningful = array_values(array_diff($words, self::FILLER_WORDS));

        return $meaningful === [] ? $words : $meaningful;
    }

    /**
     * Which original character each byte of the folded text came from (folding
     * can change the length, e.g. "æ" becomes "ae").
     *
     * @return list<int>
     */
    private function offsets(string $text): array
    {
        $offsets = [];

        foreach (mb_str_split($text) as $index => $character) {
            $length = strlen($character) === 1 ? 1 : strlen($this->foldCharacter($character));

            for ($i = 0; $i < $length; $i++) {
                $offsets[] = $index;
            }
        }

        return $offsets;
    }

    /**
     * Where the terms occur, as [first character, last character] of the original.
     *
     * @param  list<string>  $terms
     * @return list<array{0: int, 1: int}> sorted and not overlapping
     */
    private function matches(string $text, array $terms): array
    {
        $folded = $this->fold($text);
        $offsets = null;
        $found = [];

        foreach ($terms as $term) {
            preg_match_all($this->wordStart($term), $folded, $hits, PREG_OFFSET_CAPTURE);

            foreach ($hits[0] as [, $at]) {
                $offsets ??= $this->offsets($text);
                $found[] = [$offsets[$at], $offsets[$at + strlen($term) - 1]];
            }
        }

        sort($found);
        $merged = [];

        foreach ($found as [$start, $end]) {
            $last = count($merged) - 1;

            if ($last >= 0 && $start <= $merged[$last][1] + 1) {
                $merged[$last] = [$merged[$last][0], max($merged[$last][1], $end)];
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /**
     * Escaped text with <mark> around the matches.
     *
     * @param  list<string>  $terms
     */
    private function highlight(string $text, array $terms): HtmlString
    {
        $html = '';
        $position = 0;

        foreach ($this->matches($text, $terms) as [$start, $end]) {
            $html .= e(mb_substr($text, $position, $start - $position))
                .'<mark>'.e(mb_substr($text, $start, $end - $start + 1)).'</mark>';
            $position = $end + 1;
        }

        return new HtmlString($html.e(mb_substr($text, $position)));
    }

    /**
     * A short extract around the first match: from the summary if it has one,
     * otherwise from the text, otherwise the summary itself.
     *
     * @param  list<string>  $terms
     */
    private function snippet(string $summary, string $body, array $terms): HtmlString
    {
        $source = $summary;
        $matches = $this->matches($summary, $terms);

        if ($matches === []) {
            $bodyMatches = $this->matches($body, $terms);

            if ($bodyMatches !== []) {
                $source = $body;
                $matches = $bodyMatches;
            }
        }

        [$matchStart, $matchEnd] = $matches[0] ?? [0, 0];
        $length = mb_strlen($source);
        $start = max(0, $matchStart - 40);
        $end = min($length, $start + self::SNIPPET_LENGTH);

        // Move both ends to a space, never past the match. The text has single spaces only.
        if ($start > 0 && mb_substr($source, $start - 1, 1) !== ' ') {
            $space = mb_strpos($source, ' ', $start);
            $start = $space !== false && $space < $matchStart ? $space + 1 : $matchStart;
        }

        if ($end < $length && mb_substr($source, $end, 1) !== ' ') {
            $space = mb_strrpos(mb_substr($source, 0, $end), ' ');
            $end = $space !== false && $space > $matchEnd ? $space : $end;
        }

        $extract = rtrim(mb_substr($source, $start, $end - $start));
        $prefix = $start > 0 ? '…' : '';
        $suffix = $end < $length ? '…' : '';

        return new HtmlString($prefix.$this->highlight($extract, $terms)->toHtml().$suffix);
    }
}

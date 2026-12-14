<?php

namespace App\Services\AdministrativeAreas;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

class AdministrativeAreaService
{
    /** The current list, kept for six hours. */
    protected const CACHE_KEY = 'administrative-areas';

    /** The last list the API returned, kept until the next successful call. */
    protected const LAST_GOOD_CACHE_KEY = 'administrative-areas.last-good';

    /** Set after a failed call, so the API is left alone for a while. */
    protected const UNAVAILABLE_CACHE_KEY = 'administrative-areas.unavailable';

    protected const UNAVAILABLE_SECONDS = 60;

    /**
     * The areas pinned while options()/groupedOptions() build their lists, so the
     * label lookups inside (find() per shared name) don't re-read the cache.
     *
     * @var Collection<int, array<mixed>>|null
     */
    protected ?Collection $areas = null;

    /** Why there is no list, so a later call in this request doesn't retry. */
    protected ?Throwable $failure = null;

    /**
     * The area list: from the cache, else from the API. While the API is
     * failing, the last list it returned is served instead.
     *
     * The result (or failure) is kept in memory. The service is bound scoped
     * (AppServiceProvider), so that lasts one request or queue job.
     *
     * @return Collection<int, array<mixed>>
     *
     * @throws Throwable when the API is unavailable and there is no earlier list
     */
    public function all(): Collection
    {
        if ($this->areas !== null) {
            return $this->areas;
        }

        if ($this->failure !== null) {
            throw $this->failure;
        }

        try {
            return $this->areas = $this->load();
        } catch (Throwable $e) {
            $this->failure = $e;

            throw $e;
        }
    }

    /**
     * Cached as plain arrays: config/cache.php disallows unserializing objects
     * (serializable_classes = false), so a cached Collection would come back as
     * __PHP_Incomplete_Class.
     *
     * @return Collection<int, array<mixed>>
     */
    protected function load(): Collection
    {
        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return collect($cached);
        }

        if (Cache::has(self::UNAVAILABLE_CACHE_KEY)) {
            return $this->lastGood()
                ?? throw new RuntimeException('The administrative areas API is unavailable.');
        }

        try {
            $areas = $this->request();
        } catch (ConnectionException|RequestException|UnexpectedValueException $e) {
            Cache::put(self::UNAVAILABLE_CACHE_KEY, true, self::UNAVAILABLE_SECONDS);
            report($e);

            return $this->lastGood() ?? throw $e;
        }

        Cache::put(self::CACHE_KEY, $areas->all(), now()->addHours(6));
        Cache::forever(self::LAST_GOOD_CACHE_KEY, $areas->all());
        Cache::forget(self::UNAVAILABLE_CACHE_KEY);

        return $areas;
    }

    /**
     * @return Collection<int, array<mixed>>|null
     */
    protected function lastGood(): ?Collection
    {
        $areas = Cache::get(self::LAST_GOOD_CACHE_KEY);

        return is_array($areas) ? collect($areas) : null;
    }

    /**
     * Run a callback with the area list (read from the cache at most once).
     *
     * @template TResult
     *
     * @param  callable(Collection<int, array<mixed>>): TResult  $callback
     * @return TResult
     */
    protected function withAreas(callable $callback): mixed
    {
        return $callback($this->all());
    }

    /**
     * The area list from the API. Entries that aren't objects are dropped, so
     * every area is an array keyed by field name.
     *
     * @return Collection<int, array<mixed>>
     *
     * @throws ConnectionException|RequestException|UnexpectedValueException
     */
    protected function request(): Collection
    {
        // ADMINISTRATIVE_AREAS_API_URL is the full list endpoint
        // (GET /api/administrative-areas), not just the host.
        $response = Http::acceptJson()
            ->connectTimeout((int) config('services.administrative_areas.connect_timeout', 3))
            ->timeout((int) config('services.administrative_areas.timeout', 5))
            ->withOptions(['verify' => $this->verifyOption()])
            ->get(config('services.administrative_areas.url'));

        $response->throw();

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new UnexpectedValueException('The administrative areas API returned no "data" list.');
        }

        return collect($data)
            ->filter(fn (mixed $area): bool => is_array($area))
            ->values();
    }

    /**
     * TLS verification for the intranet API, from
     * services.administrative_areas.verify (ADMINISTRATIVE_AREAS_SSL_VERIFY):
     * - a path to a CA bundle (PEM) that trusts the internal CA (recommended)
     * - true to use the system/php.ini CA bundle (default)
     * - false to skip verification (temporary workaround only)
     */
    protected function verifyOption(): bool|string
    {
        $verify = config('services.administrative_areas.verify', true);

        if (is_string($verify)) {
            // "true"/"false"/"0"/"1" from .env become booleans; anything else is a CA path.
            return filter_var($verify, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $verify;
        }

        return (bool) $verify;
    }

    /**
     * @return array<mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->all()->firstWhere('id', $id);
    }

    /**
     * The area's parent, or null for a top-level area (or a parent the API no
     * longer lists).
     *
     * @param  array<mixed>  $area
     * @return array<mixed>|null
     */
    public function parentOf(array $area): ?array
    {
        return filled($area['parent_id'] ?? null) ? $this->find((int) $area['parent_id']) : null;
    }

    /**
     * The RIS "Division" for a picked area: its parent, or the area itself
     * when it has none. Any level is allowed.
     *
     * @param  array<mixed>  $area
     * @return array<mixed>
     */
    public function divisionOf(array $area): array
    {
        return $this->parentOf($area) ?? $area;
    }

    /**
     * Names (lowercased, trimmed) used by more than one area, memoized.
     *
     * @var array<string, bool>|null
     */
    protected ?array $sharedNames = null;

    /**
     * Human-readable label, e.g. "Accounting Section (AS) · Section".
     * The parent is left out, except when another area has the same name:
     * "Emergency Unit (EU) · Unit · Nursing Service Division".
     *
     * @param  array<mixed>  $area
     */
    public function label(array $area): string
    {
        return collect([
            $this->shortLabel($area),
            filled($area['type'] ?? null) ? ucfirst($area['type']) : null,
            $this->parentSuffix($area),
        ])->filter()->implode(' · ');
    }

    /**
     * Every area as an [id => label] map, sorted by name, for pickers.
     *
     * @return Collection<int, string>
     */
    public function options(): Collection
    {
        return $this->withAreas(fn (Collection $areas) => $areas
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (array $area) => [$area['id'] => $this->label($area)]));
    }

    /**
     * Areas grouped for a select's option groups: one group per top-level area
     * (named after it), holding that area first and then all of its descendants,
     * indented by depth. Areas whose parent is missing from the API go in "Other".
     *
     * @return Collection<int, array{label: string, options: Collection<array-key, string>}>
     */
    public function groupedOptions(): Collection
    {
        return $this->withAreas(fn (Collection $areas) => $this->groupAreas($areas));
    }

    /**
     * @param  Collection<int, array<mixed>>  $areas
     * @return Collection<int, array{label: string, options: Collection<array-key, string>}>
     */
    protected function groupAreas(Collection $areas): Collection
    {
        $byParent = $areas->groupBy(fn (array $area): int|string => $area['parent_id'] ?? 'root');
        $seen = [];

        $groups = $this->sortByName($byParent->get('root', collect()))
            ->map(function (array $root) use ($byParent, &$seen) {
                return [
                    'label' => $this->shortLabel($root),
                    'options' => collect($this->flattenArea($root, 0, $byParent, $seen)),
                ];
            });

        $orphans = $this->sortByName($areas->reject(fn (array $area) => isset($seen[$area['id']])));

        if ($orphans->isNotEmpty()) {
            $groups->push([
                'label' => 'Other',
                'options' => $orphans->mapWithKeys(fn (array $area) => [$area['id'] => $this->optionLabel($area)]),
            ]);
        }

        return $groups->values();
    }

    /**
     * An area and then its descendants (depth-first, by name) as
     * [id => label indented by depth]. Areas already in $seen are skipped, so
     * a cycle in the API data can't loop forever.
     *
     * @param  array<mixed>  $area
     * @param  Collection<array-key, Collection<int, array<mixed>>>  $byParent
     * @param  array<array-key, bool>  $seen
     * @return array<array-key, string>
     */
    protected function flattenArea(array $area, int $depth, Collection $byParent, array &$seen): array
    {
        if (isset($seen[$area['id']])) {
            return [];
        }

        $seen[$area['id']] = true;

        $rows = [$area['id'] => str_repeat('— ', $depth).$this->optionLabel($area)];

        foreach ($this->sortByName($byParent->get($area['id'], collect())) as $child) {
            $rows += $this->flattenArea($child, $depth + 1, $byParent, $seen);
        }

        return $rows;
    }

    /**
     * Name with abbreviation, e.g. "Accounting Section (AS)"; the group supplies the
     * parent context. Also the label snapshotted for RIS Division/Office.
     *
     * @param  array<mixed>  $area
     */
    public function shortLabel(array $area): string
    {
        return $area['name'].(filled($area['abbreviation'] ?? null) ? " ({$area['abbreviation']})" : '');
    }

    /**
     * A picker option: the short label, plus the parent when the name is shared,
     * so the selected value stays unambiguous once the dropdown closes.
     *
     * @param  array<mixed>  $area
     */
    protected function optionLabel(array $area): string
    {
        $parent = $this->parentSuffix($area);

        return $this->shortLabel($area).($parent !== null ? " · {$parent}" : '');
    }

    /**
     * The parent's name, but only when another area has the same name.
     *
     * @param  array<mixed>  $area
     */
    protected function parentSuffix(array $area): ?string
    {
        if (! isset($this->sharedNames()[$this->normalizeName($area['name'] ?? '')], $area['parent_id'])) {
            return null;
        }

        return $this->find((int) $area['parent_id'])['name'] ?? null;
    }

    /** @return array<string, bool> */
    protected function sharedNames(): array
    {
        return $this->sharedNames ??= $this->all()
            ->countBy(fn (array $area) => $this->normalizeName($area['name'] ?? ''))
            ->filter(fn (int $count) => $count > 1)
            ->map(fn () => true)
            ->all();
    }

    protected function normalizeName(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * @param  Collection<int, array<mixed>>  $areas
     * @return Collection<int, array<mixed>>
     */
    protected function sortByName(Collection $areas): Collection
    {
        return $areas->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * @return Collection<int, array<mixed>>
     */
    public function children(?int $parentId): Collection
    {
        return $this->all()
            ->where('parent_id', $parentId)
            ->values();
    }

    /**
     * @return Collection<int, array<mixed>>
     */
    public function byType(string $type): Collection
    {
        return $this->all()
            ->where('type', $type)
            ->values();
    }

    /**
     * Areas nested under their parents (each with a `children` collection).
     *
     * @return Collection<int, array<mixed>>
     */
    public function tree(): Collection
    {
        $areas = $this->all();

        return $this->buildTree($areas, null);
    }

    /**
     * @param  Collection<int, array<mixed>>  $areas
     * @return Collection<int, array<mixed>>
     */
    protected function buildTree(
        Collection $areas,
        ?int $parentId
    ): Collection {
        return $areas
            ->where('parent_id', $parentId)
            ->map(fn (array $area) => $this->withChildren($area, $areas))
            ->values();
    }

    /**
     * @param  array<mixed>  $area
     * @param  Collection<int, array<mixed>>  $areas
     * @return array<mixed>
     */
    protected function withChildren(array $area, Collection $areas): array
    {
        $area['children'] = $this->buildTree($areas, $area['id']);

        return $area;
    }

    /**
     * Reload from the API now, even if it failed a moment ago. The last good
     * list is still served if this call fails too.
     *
     * @return Collection<int, array<mixed>>
     */
    public function refresh(): Collection
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::UNAVAILABLE_CACHE_KEY);
        $this->areas = null;
        $this->sharedNames = null;
        $this->failure = null;

        return $this->all();
    }
}

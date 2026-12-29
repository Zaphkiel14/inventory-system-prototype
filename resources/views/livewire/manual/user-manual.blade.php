<flux:card variant="default">
    @php
        $shown = $results === null ? collect($sections)->sum(fn (array $section) => count($section['guides'])) : count($results);
    @endphp

    <div class="grid gap-6 lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-10">
        <div x-data="{ open: false }">
            {{-- Stays put while the right side swaps to results and back, so typing keeps its focus. --}}
            <div class="mb-3 space-y-2" wire:key="manual-filters">
                <flux:input type="search" aria-label="Search the manual" icon="magnifying-glass" size="sm"
                    placeholder="Search the manual" wire:model.live.debounce.300ms="search" />
                <flux:select aria-label="Filter by job" size="sm" wire:model.live="role">
                    <flux:select.option value="">All jobs</flux:select.option>
                    @foreach ($roleOptions as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <x-result-count :total="$shown" />
            </div>

            <flux:button class="w-full lg:!hidden" icon="list-bullet" x-on:click="open = ! open"
                aria-controls="manual-nav" x-bind:aria-expanded="open.toString()">All guides</flux:button>

            <div id="manual-nav" class="manual-nav mt-3 max-lg:hidden lg:mt-0" x-bind:class="{ 'max-lg:hidden': ! open }">
                <flux:navlist aria-label="User manual guides">
                    @foreach ($sections as $section)
                        @continue(count($section['guides']) === 0)
                        <flux:navlist.group :heading="$section['title']" class="mt-3">
                            @foreach ($section['guides'] as $item)
                                <flux:navlist.item :href="$item['url']" :current="$item['slug'] === $guide['slug']" wire:navigate>{{ $item['title'] }}</flux:navlist.item>
                            @endforeach
                        </flux:navlist.group>
                    @endforeach
                </flux:navlist>
            </div>
        </div>

        @if ($results !== null)
            <div class="min-w-0" wire:key="guide-results">
                <flux:heading size="xl" level="1" class="mb-4">Search results</flux:heading>
                @include('livewire.manual.results')
            </div>
        @else
        <article class="min-w-0 max-w-[70ch]" wire:key="guide-{{ $guide['slug'] }}">
            <flux:text size="sm">{{ $guide['sectionTitle'] }}</flux:text>
            <flux:heading size="xl" level="1" class="mt-1">{{ $guide['title'] }}</flux:heading>
            <flux:text class="mt-2">{{ $guide['summary'] }}</flux:text>

            @if (count($guide['roles']) > 0 || $guide['openUrl'])
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <ul class="flex flex-wrap gap-2" aria-label="Jobs this guide is for">
                        @foreach ($guide['roles'] as $guideRole)
                            <li><flux:badge size="sm" :color="$guideRole->color()">{{ $guideRole->label() }}</flux:badge></li>
                        @endforeach
                    </ul>

                    @if ($guide['openUrl'])
                        <flux:button size="sm" variant="primary" icon:trailing="arrow-right" :href="$guide['openUrl']"
                            wire:navigate>{{ $guide['openLabel'] ? 'Open '.$guide['openLabel'] : 'Open this page' }}</flux:button>
                    @endif
                </div>
            @endif

            <flux:separator class="my-6" />

            {{-- Screenshot buttons in the guide open the one viewer below; focus goes back to the button on close. --}}
            <div x-data="{ src: '', caption: '', opener: null }"
                x-on:click="
                    const shot = $event.target.closest('[data-manual-shot]');
                    if (! shot) return;
                    $event.preventDefault();
                    opener = shot;
                    src = shot.dataset.src;
                    caption = shot.dataset.caption;
                    $flux.modal('manual-shot').show();
                ">
                <div class="manual-content">{!! $html !!}</div>

                <flux:modal name="manual-shot" class="w-[calc(100vw-2rem)] !max-w-6xl" x-on:close="$nextTick(() => opener?.focus())">
                    <div class="space-y-4">
                        <flux:heading size="lg" level="2" class="pe-8" x-text="caption || 'Screenshot'"></flux:heading>
                        <img class="manual-shot-large" x-bind:src="src || null" x-bind:alt="caption">
                    </div>
                </flux:modal>
            </div>

            @if (count($related) > 0)
                <section class="mt-10" aria-labelledby="manual-related">
                    <flux:heading level="2" id="manual-related">Related guides</flux:heading>
                    <ul class="mt-2 space-y-1">
                        @foreach ($related as $item)
                            <li><flux:link :href="$item['url']" wire:navigate>{{ $item['title'] }}</flux:link></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($previous || $next)
                <flux:separator class="my-6" />
                <nav class="flex flex-wrap justify-between gap-3" aria-label="Previous and next guide">
                    @if ($previous)
                        <flux:button class="manual-pager" icon="arrow-left" :href="$previous['url']" wire:navigate>
                            <span class="sr-only">Previous guide: </span>{{ $previous['title'] }}
                        </flux:button>
                    @endif
                    @if ($next)
                        <flux:button class="manual-pager ms-auto" icon:trailing="arrow-right" :href="$next['url']" wire:navigate>
                            <span class="sr-only">Next guide: </span>{{ $next['title'] }}
                        </flux:button>
                    @endif
                </nav>
            @endif
        </article>
        @endif
    </div>
</flux:card>

{{-- Search matches, or the "nothing found" state. --}}
@if ($results !== null && count($results) > 0)
    <ul class="max-w-3xl divide-y divide-zinc-200 dark:divide-white/10">
        @foreach ($results as $result)
            <li wire:key="result-{{ $result['slug'] }}" class="py-4 first:pt-0">
                <flux:text size="sm">{{ $result['sectionTitle'] }}</flux:text>
                <flux:heading level="2" class="manual-hit mt-0.5">
                    <flux:link :href="$result['url']" wire:navigate>{{ $result['titleHtml'] }}</flux:link>
                </flux:heading>
                <flux:text class="manual-hit mt-1">{{ $result['snippetHtml'] }}</flux:text>
            </li>
        @endforeach
    </ul>
@else
    <div class="py-10 text-center">
        <flux:heading level="2">No guides found</flux:heading>
        <flux:text class="mt-1">Try other words, or look across all jobs.</flux:text>
        <div class="mt-4 flex flex-wrap justify-center gap-2">
            @if (filled($search))
                <flux:button size="sm" icon="x-mark" wire:click="clearSearch">Clear search</flux:button>
            @endif
            @if (filled($role))
                <flux:button size="sm" icon="users" wire:click="clearRole">Show all jobs</flux:button>
            @endif
        </div>
    </div>
@endif

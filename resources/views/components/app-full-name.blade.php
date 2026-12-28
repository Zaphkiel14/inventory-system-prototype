{{-- The full app name with the letters that spell the acronym in bold accent green.
     tone: "auto" follows the light/dark theme; "dark" is for dark surfaces such as tooltips.
     The segments are written without whitespace so no gaps appear inside words. --}}
@props(['tone' => 'auto'])

<span {{ $attributes }} data-test="app-full-name">@foreach (\App\Support\AppName::segments() as $segment)<span @class([
    'font-bold' => $segment['highlight'],
    'text-emerald-300' => $segment['highlight'] && $tone === 'dark',
    'text-accent-content' => $segment['highlight'] && $tone !== 'dark',
])>{{ $segment['text'] }}</span>@endforeach</span>

{{-- Requesters have no account, so the request page leads unless someone is known to be signed in. --}}
@if (rescue(fn () => auth()->check(), false, false))
    <a class="button" href="{{ url('/dashboard') }}">Go to the dashboard</a>
    <a class="link" href="{{ url('/') }}">Go to the request page</a>
@else
    <a class="button" href="{{ url('/') }}">Go to the request page</a>
    <a class="link" href="{{ url('/dashboard') }}">Staff dashboard</a>
@endif

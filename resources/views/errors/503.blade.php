@extends('errors.layout')

@section('title', 'Back soon')
@section('code', 'Error 503')
@section('heading', 'We’re doing maintenance')
@section('message', 'The system is briefly unavailable while it is updated. Please try again in a few minutes.')


@section('actions')
    <a class="button" href="{{ url()->current() }}">Try again</a>
    <a class="link" href="{{ url('/') }}">Go to the home page</a>
@endsection

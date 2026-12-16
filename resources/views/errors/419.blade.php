@extends('errors.layout')

@section('title', 'Page expired')
@section('code', 'Error 419')
@section('heading', 'This page has expired')
@section('message', 'You were away for a while, so the page timed out. Reload it and try again. Anything you typed there was not saved.')


@section('actions')
    <a class="button" href="{{ url('/dashboard') }}">Go to the dashboard</a>
    <a class="link" href="{{ url('/') }}">Go to the home page</a>
@endsection

@extends('errors.layout')

@section('title', 'Page expired')
@section('code', 'Error 419')
@section('heading', 'This page has expired')
@section('message', 'You were away for a while, so the page timed out. Reload it and try again. Anything you typed there was not saved.')


@section('actions')
    @include('errors.partials.home-links')
@endsection

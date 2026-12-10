@extends('errors.layout', ['status' => 429, 'tone' => 'warning'])

@section('title', __('errors.page.too_many.title'))
@section('text', __('errors.page.too_many.text'))

@section('icon')
    <circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>
@endsection

@section('actions')
    <button type="button" class="button" onclick="window.location.reload()">{{ __('errors.page.try_again') }}</button>
@endsection

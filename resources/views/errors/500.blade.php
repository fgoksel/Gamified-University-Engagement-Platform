@extends('errors.layout', ['status' => 500, 'tone' => 'danger'])

@section('title', __('errors.page.server_error.title'))
@section('text', __('errors.page.server_error.text'))

@section('icon')
    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>
@endsection

@section('actions')
    <button type="button" class="button" onclick="window.location.reload()">{{ __('errors.page.try_again') }}</button>
@endsection

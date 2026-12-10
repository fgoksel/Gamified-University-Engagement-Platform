@extends('errors.layout', ['status' => 503, 'tone' => 'warning'])

@section('title', __('errors.page.unavailable.title'))
@section('text', __('errors.page.unavailable.text'))

@section('icon')
    <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.106-3.105c.32-.322.863-.22.983.218a6 6 0 0 1-8.259 7.057l-7.91 7.91a1 1 0 0 1-2.999-3l7.91-7.91a6 6 0 0 1 7.057-8.259c.438.12.54.662.219.984z"/>
@endsection

@section('actions')
    <button type="button" class="button" onclick="window.location.reload()">{{ __('errors.page.try_again') }}</button>
@endsection

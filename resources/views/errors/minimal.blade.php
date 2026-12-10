{{-- Any other error (401, 405, 429, ...): the same frame, in general words. --}}
@extends('errors.layout', ['status' => $exception->getStatusCode(), 'tone' => 'warning'])

@section('title', __('errors.page.other.title'))
@section('text', __('errors.page.other.text'))

@section('icon')
    <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>
@endsection

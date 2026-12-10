@extends('errors.layout', ['status' => 403, 'tone' => 'warning'])

@section('title', __('errors.page.forbidden.title'))
@section('text', __('errors.page.forbidden.text'))

@section('icon')
    <circle cx="12" cy="16" r="1"/><rect x="3" y="10" width="18" height="12" rx="2"/><path d="M7 10V7a5 5 0 0 1 10 0v3"/>
@endsection

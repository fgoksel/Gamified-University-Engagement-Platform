@extends('errors.layout', ['status' => 404, 'tone' => 'info'])

@section('title', __('errors.page.not_found.title'))
@section('text', __('errors.page.not_found.text'))

@section('icon')
    <circle cx="12" cy="12" r="10"/><path d="m16.24 7.76-1.804 5.411a2 2 0 0 1-1.265 1.265L7.76 16.24l1.804-5.411a2 2 0 0 1 1.265-1.265z"/>
@endsection

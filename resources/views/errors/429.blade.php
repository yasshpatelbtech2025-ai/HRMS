@extends('errors.layout')

@section('code', '429')
@section('title', __("Too many requests"))
@section('message', __("You've done that a lot in a short time. Wait a minute and try again."))
@php $reason = isset($exception) ? trim($exception->getMessage()) : ''; @endphp
@if ($reason !== '' && ! str_starts_with($reason, 'No query results') && ! str_contains($reason, '\\') && ! preg_match('/^(Not Found|Forbidden|This action is unauthorized\.|Too Many Attempts\.)$/', $reason))
    @section('why', $reason)
@endif

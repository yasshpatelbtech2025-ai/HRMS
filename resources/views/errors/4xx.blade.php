@extends('errors.layout')

@section('code', $exception->getStatusCode())
@section('title', __("This request couldn't be completed"))
@section('message', __("Go back and try again. If it keeps happening, tell an admin."))
@php $reason = isset($exception) ? trim($exception->getMessage()) : ''; @endphp
@if ($reason !== '' && ! str_starts_with($reason, 'No query results') && ! str_contains($reason, '\\') && ! preg_match('/^(Not Found|Forbidden|This action is unauthorized\.|Too Many Attempts\.)$/', $reason))
    @section('why', $reason)
@endif

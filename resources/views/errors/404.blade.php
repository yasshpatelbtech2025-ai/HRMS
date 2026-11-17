@extends('errors.layout')

@section('code', '404')
@section('title', __("Page not found"))
@section('message', __("The page or record you're looking for doesn't exist, was deleted, or belongs to a company you don't have access to."))
@php $reason = isset($exception) ? trim($exception->getMessage()) : ''; @endphp
@if ($reason !== '' && ! str_starts_with($reason, 'No query results') && ! str_contains($reason, '\\') && ! preg_match('/^(Not Found|Forbidden|This action is unauthorized\.|Too Many Attempts\.)$/', $reason))
    @section('why', $reason)
@endif

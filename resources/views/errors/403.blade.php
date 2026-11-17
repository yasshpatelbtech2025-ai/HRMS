@extends('errors.layout')

@section('code', '403')
@section('title', __("You don't have access to this page"))
@section('message', __("This page or record isn't available to your account. If you need it, ask an admin."))
@php $reason = isset($exception) ? trim($exception->getMessage()) : ''; @endphp
@if ($reason !== '' && ! str_starts_with($reason, 'No query results') && ! str_contains($reason, '\\') && ! preg_match('/^(Not Found|Forbidden|This action is unauthorized\.|Too Many Attempts\.)$/', $reason))
    @section('why', $reason)
@endif

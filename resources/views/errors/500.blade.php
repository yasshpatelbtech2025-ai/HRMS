@extends('errors.layout')

{{-- $explain: what went wrong and why (App\Support\ErrorExplanation), when the error came from the app. --}}
@php $explain ??= null; @endphp

@section('code', '500')
@section('title', $explain['title'] ?? __('Something went wrong'))
@section('message', __('This could not be finished. The reason is below.'))
@if ($explain)
    @section('why', $explain['reason'])
    @if ($explain['where'])
        @section('where', __('While: :where', ['where' => $explain['where']]))
    @endif
    @if ($showTechnical ?? false)
        @section('technical', $explain['technical'])
    @endif
@endif
@section('reference', __('Reference :ref · :time. If it keeps happening, tell an admin the reference.', ['ref' => $explain['reference'] ?? \App\Support\ErrorExplanation::reference(), 'time' => now()->format('d M Y H:i:s')]))
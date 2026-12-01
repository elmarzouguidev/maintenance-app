@extends('errors.minimal')

@section('title', 'Accès refusé')
@section('code', '403')
@section('message', 'Vous n’avez pas l’autorisation d’ouvrir cette page. Demandez l’accès à un administrateur.')

{{-- The reason a policy gave (its messages are in French), unless it is the framework default. --}}
@php($reason = isset($exception) ? trim((string) $exception->getMessage()) : '')
@if ($reason !== '' && $reason !== 'This action is unauthorized.' && $reason !== 'Forbidden')
    @section('details')
        <x-admin.alert type="warning" :dismissible="false" :message="$reason" />
    @endsection
@endif

@section('actions')
    <x-admin.button href="{{ url('/') }}" icon="home">Retour à l’accueil</x-admin.button>
@endsection

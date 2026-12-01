@extends('errors.minimal')

@section('title', 'Session expirée')
@section('code', '419')
@section('message', "La page est restée ouverte trop longtemps. Revenez à la page précédente, rechargez-la et recommencez.")
@section('actions')
    <x-admin.button href="{{ url()->previous() }}" variant="secondary" icon="arrow-left">Page précédente</x-admin.button>
    <x-admin.button href="{{ url('/') }}" icon="home">Accueil</x-admin.button>
@endsection

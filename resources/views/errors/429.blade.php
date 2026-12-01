@extends('errors.minimal')

@section('title', 'Trop de requêtes')
@section('code', '429')
@section('message', "Trop de demandes en peu de temps : patientez quelques minutes avant de réessayer.")
@section('actions')
    <x-admin.button href="{{ url('/') }}" icon="home">Retour à l’accueil</x-admin.button>
@endsection

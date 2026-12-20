@extends('errors.minimal')

@section('title', 'Erreur du serveur')
@section('code', '500')
@section('message', "Une erreur inattendue s’est produite. Réessayez dans un instant ; si elle persiste, prévenez l’administrateur.")
@section('actions')
    <x-admin.button href="{{ url('/') }}" icon="home">Retour à l’accueil</x-admin.button>
@endsection

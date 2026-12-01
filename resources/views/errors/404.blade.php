@extends('errors.minimal')

@section('title', 'Page introuvable')
@section('code', '404')
@section('message', "La page demandée n’existe pas ou a été déplacée.")
@section('actions')
    <x-admin.button href="{{ url('/') }}" icon="home">Retour à l’accueil</x-admin.button>
@endsection

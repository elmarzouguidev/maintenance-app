@extends('errors.minimal')

@section('title', 'Connexion requise')
@section('code', '401')
@section('message', "Connectez-vous pour accéder à cette page.")
@section('actions')
    <x-admin.button href="{{ route('admin:auth:login') }}">Se connecter</x-admin.button>
@endsection

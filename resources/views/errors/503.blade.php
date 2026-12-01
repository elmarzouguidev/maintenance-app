{{-- Maintenance page (php artisan down): the kit error layout, no JavaScript and no session. --}}
@extends('errors.minimal')

@section('title', 'Maintenance en cours')
@section('code', '503')
@section('message', 'Veuillez nous excuser pour la gêne occasionnée. '.config('brand.name').' sera de nouveau disponible dans quelques minutes.')

@section('details')
    <x-admin.alert type="info" :dismissible="false" message="Revenez un peu plus tard : vos données ne sont pas affectées." />
@endsection

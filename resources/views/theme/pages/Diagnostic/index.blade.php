{{--
    Technician board: diagnostic.index for a technician (their tickets) or a SuperTechnicien
    (every assigned ticket, with the technician column). Steps from
    App\Support\DiagnosticBoard::technicianSteps(), grouped into diagnostic and repair, the
    selected step paginated (DiagnostiqueController::board).
--}}
@extends('layouts.admin')

@section('title', 'Diagnostics')

@section('content')
    <div class="space-y-6">
        <x-admin.page-header title="Diagnostics" description="Vos tickets étape par étape, du diagnostic à la réparation." />

        <x-diagnostic.board :steps="$steps" :step="$step" :tickets="$tickets" :technician="auth()->user()->checkPermissionTo('diagnostic.manage_assigned') ? 'me' : null" />
    </div>
@endsection

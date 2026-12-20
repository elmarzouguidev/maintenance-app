{{--
    Technician board: diagnostic.index for a technician (their tickets) or a SuperTechnicien
    (every assigned ticket, with the technician column). Steps from
    App\Support\DiagnosticBoard::technicianSteps(), grouped into diagnostic and repair, the
    selected step paginated (DiagnostiqueController::board). The search (?q=) narrows every step
    and opens the first step with results.
--}}
@extends('layouts.admin')

@section('title', 'Diagnostics')

@section('content')
    <div class="space-y-6">
        <x-admin.page-header title="Diagnostics" description="Vos tickets étape par étape, du diagnostic à la réparation." />

        <form method="GET" action="{{ route('admin:diagnostic.index') }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <x-admin.form-input name="q" type="search" label="Rechercher un ticket" :value="$search" placeholder="Numéro, appareil, référence ou client" class="sm:w-96" />
            <div class="flex gap-3">
                <x-admin.button type="submit" variant="secondary" icon="search">Rechercher</x-admin.button>
                @if ($search !== '')
                    <x-admin.button href="{{ route('admin:diagnostic.index', ['etape' => $step['key']]) }}" variant="ghost">Effacer</x-admin.button>
                @endif
            </div>
        </form>

        <x-diagnostic.board :steps="$steps" :step="$step" :tickets="$tickets" :technician="auth()->user()->checkPermissionTo('diagnostic.manage_assigned') ? 'me' : null" :filtered="$search !== ''" />
    </div>
@endsection

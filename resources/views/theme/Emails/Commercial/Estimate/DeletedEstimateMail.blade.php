{{-- Internal alert when an estimate is deleted (DeleteItemMail; its sending is commented out in EstimateController::delete). --}}
@extends('theme.Emails.layout')

@section('preheader', 'Le devis N° '.$data->code.' a été supprimé.')

@section('content')
    <p style="margin: 0; color: #b91c1c; font-weight: bold;">Suppression d’un devis</p>
    <p style="margin: 12px 0 0 0;">Le devis N° <strong>{{ $data->code }}</strong> a été supprimé par {{ auth()->user()?->full_name }} le {{ now()->format('d/m/Y à H:i') }}. Une copie est jointe.</p>
    @include('theme.Emails.partials.summary', ['rows' => [
        ['Devis', $data->code],
        ['Société', $data->company?->name],
        ['Date', $data->estimate_date?->format('d/m/Y')],
        ['Montant TTC', $data->formated_price_total.' DH'],
    ]])
@endsection

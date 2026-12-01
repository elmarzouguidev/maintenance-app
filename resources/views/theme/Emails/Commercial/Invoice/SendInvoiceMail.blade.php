@extends('theme.Emails.layout')

@section('preheader', 'Facture N° '.$data->code.' en pièce jointe.')

@section('content')
    <p style="margin: 0;">Bonjour,</p>
    <p style="margin: 12px 0 0 0;">Veuillez trouver ci-joint notre facture N° <strong>{{ $data->code }}</strong>.</p>
    @include('theme.Emails.partials.summary', ['rows' => [
        ['Facture', $data->code],
        ['Date', $data->invoice_date?->format('d/m/Y')],
        ['Échéance', $data->due_date?->format('d/m/Y') ?? '—'],
        ['Montant TTC', $data->formated_price_total.' DH'],
    ]])
@endsection

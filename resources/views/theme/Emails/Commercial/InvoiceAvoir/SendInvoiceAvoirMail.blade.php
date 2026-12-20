@extends('theme.Emails.layout')

@section('preheader', 'Avoir N° '.$data->code.' en pièce jointe.')

@section('content')
    <p style="margin: 0;">Bonjour,</p>
    <p style="margin: 12px 0 0 0;">Veuillez trouver ci-joint notre avoir N° <strong>{{ $data->code }}</strong>{{ $data->invoice_number ? ', relatif à la facture '.$data->invoice_number : '' }}.</p>
    @include('theme.Emails.partials.summary', ['rows' => [
        ['Avoir', $data->code],
        ['Date', $data->invoice_date?->format('d/m/Y')],
        ['Montant TTC', $data->formated_price_total.' DH'],
    ]])
@endsection

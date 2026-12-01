@extends('theme.Emails.layout')

@section('preheader', 'Devis N° '.$data->code.' en pièce jointe.')

@section('content')
    <p style="margin: 0;">Bonjour,</p>
    <p style="margin: 12px 0 0 0;">Suite à votre demande, veuillez trouver ci-joint notre devis N° <strong>{{ $data->code }}</strong>.</p>
    @include('theme.Emails.partials.summary', ['rows' => [
        ['Devis', $data->code],
        ['Date', $data->estimate_date?->format('d/m/Y')],
        ['Valable jusqu’au', $data->due_date?->format('d/m/Y') ?? '—'],
        ['Montant TTC', $data->formated_price_total.' DH'],
    ]])
@endsection

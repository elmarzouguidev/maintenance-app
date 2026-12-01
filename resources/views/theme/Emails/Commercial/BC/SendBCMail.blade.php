@extends('theme.Emails.layout')

@section('preheader', 'Bon de commande N° '.$data->code.' en pièce jointe.')

@section('content')
    <p style="margin: 0;">Bonjour{{ optional($data->provider)->entreprise ? ' '.$data->provider->entreprise : '' }},</p>
    <p style="margin: 12px 0 0 0;">Veuillez trouver ci-joint notre bon de commande N° <strong>{{ $data->code }}</strong>. Merci de nous confirmer sa bonne réception et le délai de livraison.</p>
    @include('theme.Emails.partials.summary', ['rows' => [
        ['Bon de commande', $data->code],
        ['Date', $data->date_command?->format('d/m/Y')],
        ['Montant TTC', $data->formated_price_total.' DH'],
    ]])
@endsection

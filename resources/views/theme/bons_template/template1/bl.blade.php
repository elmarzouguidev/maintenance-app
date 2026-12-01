{{--
    Delivery note PDF: public.show.bl (?has_header=1|0). Layout in theme/pdf/document (logo block
    unchanged), with the two signatures a delivery note is handed over with.
--}}
@php
    $hasHeader ??= true;
    $client = $command->client;
@endphp
@include('theme.pdf.document', ['document' => [
    'type' => 'BON DE LIVRAISON',
    'number' => $command->code,
    'title' => 'Bon de livraison '.$command->code,
    'continuation' => 'Bon de livraison N° '.$command->code,
    'dates' => [['Date de livraison', $command->date_bl?->format('d/m/Y')]],
    'details' => [['Bon de commande client', $command->bc_number], ['Lieu de livraison', $command->city ?? 'Casablanca']],
    'party' => ['title' => 'Livré à', 'name' => optional($client)->entreprise, 'lines' => [optional($client)->addresse], 'ice' => optional($client)->ice],
    'articles' => $command->articles,
    'totals' => [['Total HT', $command->formated_price_ht.' DH'], ['TVA 20 %', $command->formated_total_tva.' DH']],
    'grandTotal' => ['Total TTC', $command->formated_price_total.' DH'],
    'words' => null,
    'conditions' => $command->condition_general,
    'signatures' => ['Livré par', 'Reçu par (nom, date et signature)'],
    'company' => $command->company,
    'companyLogo' => $companyLogo ?? null,
    'hasHeader' => $hasHeader,
]])

{{--
    Purchase order PDF (to a supplier): public.show.bcommand (?has_header=1|0) and the e-mailed
    order. Layout in theme/pdf/document (logo block unchanged).
--}}
@php
    $hasHeader ??= true;
    $provider = $command->provider;
@endphp
@include('theme.pdf.document', ['document' => [
    'type' => 'BON DE COMMANDE',
    'number' => $command->code,
    'title' => 'Bon de commande '.$command->code,
    'continuation' => 'Bon de commande N° '.$command->code,
    'dates' => [['Date de commande', $command->date_command?->format('d/m/Y')]],
    'details' => [],
    'party' => ['title' => 'Fournisseur', 'name' => optional($provider)->entreprise, 'lines' => [optional($provider)->addresse], 'ice' => optional($provider)->ice],
    'articles' => $command->articles,
    'totals' => [['Total HT', $command->formated_price_ht.' DH'], ['TVA 20 %', $command->formated_total_tva.' DH']],
    'grandTotal' => ['Total TTC', $command->formated_price_total.' DH'],
    'words' => ['Arrêté le présent bon de commande à la somme de', $command->price_total],
    'conditions' => $command->condition_general,
    'signatures' => ['Visa et cachet de la société'],
    'company' => $command->company,
    'companyLogo' => $companyLogo ?? null,
    'hasHeader' => $hasHeader,
]])

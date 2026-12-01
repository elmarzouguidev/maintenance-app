{{--
    Estimate PDF: public.show.estimate (?has_header=1|0) and the e-mailed estimate.
    Layout in theme/pdf/document (logo block unchanged).
--}}
@php
    $hasHeader ??= true;
    $client = $estimate->client;
    $totals = [['Total HT', $estimate->formated_price_ht.' DH']];
    if ((float) str_replace(',', '', (string) $estimate->formated_total_remise) > 0) {
        $totals[] = ['Remise', $estimate->formated_total_remise.' DH'];
    }
    $totals[] = ['TVA 20 %', $estimate->formated_total_tva.' DH'];
@endphp
@include('theme.pdf.document', ['document' => [
    'type' => 'DEVIS',
    'number' => $estimate->code,
    'title' => 'Devis '.$estimate->code,
    'continuation' => 'Devis N° '.$estimate->code,
    'dates' => array_values(array_filter([
        ['Date du devis', $estimate->estimate_date?->format('d/m/Y')],
        $estimate->due_date ? ['Valable jusqu’au', $estimate->due_date->format('d/m/Y')] : null,
    ])),
    'details' => [['Mode de règlement', $estimate->payment_mode]],
    'party' => ['title' => 'Client', 'name' => optional($client)->entreprise, 'lines' => [optional($client)->addresse], 'ice' => optional($client)->ice],
    'articles' => $estimate->articles,
    'totals' => $totals,
    'grandTotal' => ['Total TTC', $estimate->formated_price_total.' DH'],
    'words' => ['Arrêté le présent devis à la somme de', $estimate->price_total],
    'conditions' => $estimate->condition_general,
    'company' => $estimate->company,
    'companyLogo' => $companyLogo ?? null,
    'hasHeader' => $hasHeader,
]])

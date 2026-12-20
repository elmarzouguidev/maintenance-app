{{--
    Credit note PDF: public.show.invoice.avoir (?has_header=1|0), invoices.pdf.build.avoir and the
    e-mailed credit note. Layout in theme/pdf/document (logo block unchanged).
--}}
@php
    $hasHeader ??= true;
    $client = $invoice->client;
@endphp
@include('theme.pdf.document', ['document' => [
    'type' => 'AVOIR',
    'number' => $invoice->code,
    'title' => 'Avoir '.$invoice->code,
    'continuation' => 'Avoir N° '.$invoice->code,
    'dates' => [['Date de l’avoir', $invoice->invoice_date?->format('d/m/Y')]],
    'details' => [
        ['Facture concernée', $invoice->invoice?->full_number ?? $invoice->invoice_number],
        ['Mode de règlement', $invoice->payment_mode],
        ['Bon de commande', $invoice->bc_code],
        ['Bon de livraison', $invoice->bl_code],
    ],
    'party' => ['title' => 'Client', 'name' => optional($client)->entreprise, 'lines' => [optional($client)->addresse], 'ice' => optional($client)->ice],
    'articles' => $invoice->articles,
    'totals' => [['Total HT', $invoice->formated_price_ht.' DH'], ['TVA 20 %', $invoice->formated_total_tva.' DH']],
    'grandTotal' => ['Total TTC', $invoice->formated_price_total.' DH'],
    'words' => ['Arrêté le présent avoir à la somme de', $invoice->price_total],
    'conditions' => $invoice->condition_general,
    'company' => $invoice->company,
    'companyLogo' => $companyLogo ?? null,
    'hasHeader' => $hasHeader,
]])

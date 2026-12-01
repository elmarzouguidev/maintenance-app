{{--
    Invoice PDF: public.show.invoice (?has_header=1|0), invoices.pdf.build and the e-mailed invoice.
    Layout in theme/pdf/document (logo block unchanged).
--}}
@php
    $hasHeader ??= true;
    $client = $invoice->client;
    $totals = [['Total HT', $invoice->formated_price_ht.' DH']];
    if ((float) str_replace(',', '', (string) $invoice->formated_total_remise) > 0) {
        $totals[] = ['Remise', $invoice->formated_total_remise.' DH'];
    }
    $totals[] = ['TVA 20 %', $invoice->formated_total_tva.' DH'];
@endphp
@include('theme.pdf.document', ['document' => [
    'type' => 'FACTURE',
    'number' => $invoice->code,
    'title' => 'Facture '.$invoice->code,
    'continuation' => 'Facture N° '.$invoice->code,
    'dates' => array_values(array_filter([
        ['Date de facture', $invoice->invoice_date?->format('d/m/Y')],
        $invoice->due_date ? ['Échéance', $invoice->due_date->format('d/m/Y')] : null,
    ])),
    'details' => [
        ['Mode de règlement', $invoice->payment_mode],
        ['Bon de commande', $invoice->bc_code],
        ['Bon de livraison', $invoice->bl_code],
    ],
    'party' => ['title' => 'Facturé à', 'name' => optional($client)->entreprise, 'lines' => [optional($client)->addresse], 'ice' => optional($client)->ice],
    'articles' => $invoice->articles,
    'totals' => $totals,
    'grandTotal' => ['Total TTC', $invoice->formated_price_total.' DH'],
    'words' => ['Arrêtée la présente facture à la somme de', $invoice->price_total],
    'conditions' => $invoice->condition_general,
    'company' => $invoice->company,
    'companyLogo' => $companyLogo ?? null,
    'hasHeader' => $hasHeader,
]])

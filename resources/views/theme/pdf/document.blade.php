{{--
    Shared layout of the commercial PDFs (mPDF): invoice, credit note, estimate, purchase order,
    delivery note. Each template only builds $document:

    type, number, title (the <title>), continuation (header from page 2),
    dates: list<[label, value]>, details: list<[label, value]> (may be empty),
    party: [title, name, lines: list<string>, ice], articles,
    totals: list<[label, value]>, grandTotal: [label, value],
    words: [label, amount]|null, conditions: ?string (HTML), signatures: list<string>,
    company, companyLogo, hasHeader.

    The company logo block is unchanged (full page width, page 1, only with has_header);
    everything below it sits in an indented sheet. Several pages: the continuation header from
    page 2, item headings repeated on every page, rows and totals never split. Without has_header
    (pre-printed paper) the logo and the company footer stay off. Tables only: mPDF has no flex or
    grid, and draws no border or background on a div inside a table cell.
--}}
@php
    $brand = '#1572A1';
    $hasHeader = $document['hasHeader'] ?? true;
    $articles = $document['articles'];
    $hasDiscount = $articles->contains(fn ($article) => (float) $article->remise > 0);
    $details = $document['details'] ?? [];
    $party = $document['party'];
    $signatures = $document['signatures'] ?? [];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8" />
    <title>{{ $document['title'] }}</title>
    <style>
        body { font-family: sans-serif; font-size: 10pt; color: #1f2937; line-height: 1.5; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }
        p { margin: 0; }

        /* Everything below the logo: indented from the page edges (the logo keeps its width). */
        .sheet { margin: 0 9mm; }

        /* One label style, one value style */
        .label { font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.8pt; color: #6b7280; }
        .value { font-size: 10pt; color: #111827; }

        /* Continuation header, from page 2 */
        .continuation td { font-size: 8.5pt; color: #6b7280; padding-bottom: 4pt; }
        .continuation-rule { border-bottom: 0.8pt solid #d1d5db; }

        /* Title */
        .doc-type { font-size: 22pt; font-weight: bold; color: {{ $brand }}; letter-spacing: 2pt; }
        .doc-number { font-size: 12pt; color: #111827; margin-top: 3pt; }
        .dates td { padding: 2pt 0 2pt 18pt; text-align: right; }

        /* The boxes: details and party (borders on the cells) */
        .box-title { background-color: #f3f4f6; padding: 5pt 12pt; border: 0.8pt solid #d1d5db; }
        .box-body { padding: 8pt 12pt; border: 0.8pt solid #d1d5db; border-top: none; }
        .box-row td { padding: 2.5pt 0; }
        .party-name { font-size: 12pt; font-weight: bold; color: #111827; }
        .party-line { color: #374151; margin-top: 3pt; }

        /* Items */
        .items th { background-color: {{ $brand }}; color: #ffffff; font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.8pt; padding: 6pt 8pt; text-align: left; }
        .items td { padding: 6.5pt 8pt; border-bottom: 0.6pt solid #e5e7eb; font-size: 9.5pt; color: #1f2937; }
        .items .num { text-align: right; white-space: nowrap; }
        .items .center { text-align: center; }
        .items .index { color: #9ca3af; }
        .items .description { color: #6b7280; font-size: 8.5pt; margin-top: 3pt; }

        /* Totals */
        .totals td { padding: 5pt 12pt; font-size: 10pt; border-bottom: 0.6pt solid #e5e7eb; }
        .totals .amount { text-align: right; white-space: nowrap; color: #111827; }
        .totals tr.grand td { background-color: {{ $brand }}; color: #ffffff; font-weight: bold; font-size: 11.5pt; border-bottom: none; padding-top: 7pt; padding-bottom: 7pt; }
        .totals tr.grand .grand-label { font-size: 8.5pt; text-transform: uppercase; letter-spacing: 0.8pt; }
        .words td { border-top: 0.8pt solid #d1d5db; border-bottom: 0.8pt solid #d1d5db; padding: 8pt 0; }
        .words-text { font-size: 10pt; color: #111827; margin-top: 3pt; }

        .conditions-text { font-size: 9pt; color: #374151; margin-top: 5pt; }

        .signatures td.box { width: 48%; height: 26mm; border: 0.8pt solid #d1d5db; padding: 6pt 10pt; }
        .signatures td.gap { width: 4%; }
    </style>
</head>

<body>
<htmlpageheader name="document-continuation">
    <div class="sheet">
        <table class="continuation">
            <tr>
                <td style="width: 60%;"><span style="color: #111827;">{{ $document['continuation'] }}</span> — suite · {{ $party['name'] }}</td>
                <td style="width: 40%; text-align: right;">{{ $document['dates'][0][1] ?? '' }}</td>
            </tr>
        </table>
        <div class="continuation-rule"></div>
    </div>
</htmlpageheader>
{{-- No header on page 1 (the logo is there); the continuation header from page 2 on. --}}
<sethtmlpageheader name="document-continuation" value="on" show-this-page="0" />
@include('theme.pdf.partials.footer', ['company' => $document['company'], 'hasHeader' => $hasHeader])

@if ($hasHeader && filled($document['companyLogo']))
    <div class="invoice-logo" style="margin-top: -50px; margin-bottom:50px">
        <table>
            <tr>
                <td style="text-align: center;">
                    <img src="{{ $document['companyLogo'] }}" style="width: 100%;" />
                </td>
            </tr>
        </table>
    </div>
@endif

<div class="sheet">
    {{-- Title and dates --}}
    <table>
        <tr>
            <td style="width: 55%;">
                <div class="doc-type">{{ $document['type'] }}</div>
                <div class="doc-number">N° {{ $document['number'] }}</div>
            </td>
            <td style="width: 45%;">
                <table class="dates">
                    <tr>
                        @foreach ($document['dates'] as [$label, $value])
                            <td><div class="label">{{ $label }}</div><div class="value">{{ $value }}</div></td>
                        @endforeach
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Details | party --}}
    <table style="margin-top: 14pt;">
        <tr>
            @if ($details !== [])
                <td style="width: 48%;">
                    <table>
                        <tr><td class="box-title"><span class="label">Détails</span></td></tr>
                        <tr>
                            <td class="box-body">
                                <table>
                                    @foreach ($details as [$label, $value])
                                        <tr class="box-row"><td class="label" style="width: 46%;">{{ $label }}</td><td class="value">{{ filled($value) ? $value : '—' }}</td></tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 4%;"></td>
            @endif
            <td style="width: 48%;">
                <table>
                    <tr><td class="box-title"><span class="label">{{ $party['title'] }}</span></td></tr>
                    <tr>
                        <td class="box-body">
                            <div class="party-name">{{ $party['name'] }}</div>
                            @foreach (array_filter($party['lines'] ?? []) as $line)
                                <div class="party-line">{{ $line }}</div>
                            @endforeach
                            @if (filled($party['ice'] ?? null))
                                <div class="party-line"><span class="label">ICE</span>&nbsp; {{ $party['ice'] }}</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
            @if ($details === [])
                <td style="width: 52%;"></td>
            @endif
        </tr>
    </table>

    {{-- Items: the heading repeats on every page, a row never splits --}}
    <table class="items" style="margin-top: 16pt;">
        <thead>
            <tr>
                <th style="width: 6%;" class="center">N°</th>
                <th>Désignation</th>
                <th style="width: 8%;" class="center">Qté</th>
                <th style="width: 16%; text-align: right;">P.U HT</th>
                @if ($hasDiscount)
                    <th style="width: 9%; text-align: right;">Remise</th>
                @endif
                <th style="width: 17%; text-align: right;">Montant HT</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($articles as $article)
                <tr style="page-break-inside: avoid;">
                    <td class="center index">{{ $loop->iteration }}</td>
                    <td>
                        {!! sanitize_html($article->designation) !!}
                        @if (filled(strip_tags((string) $article->description)))
                            <div class="description">{!! sanitize_html($article->description) !!}</div>
                        @endif
                    </td>
                    <td class="center">{{ $article->quantity }}</td>
                    <td class="num">{{ $article->formated_prix_unitaire }} DH</td>
                    @if ($hasDiscount)
                        <td class="num">{{ (float) $article->remise > 0 ? rtrim(rtrim(number_format((float) $article->remise, 2, '.', ''), '0'), '.').' %' : '—' }}</td>
                    @endif
                    <td class="num">{{ $article->formated_montant_ht }} DH</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Totals on the right, then the amount in words on its own line; kept together --}}
    <div style="page-break-inside: avoid;">
        <table style="margin-top: 12pt;">
            <tr>
                <td style="width: 52%;"></td>
                <td style="width: 48%;">
                    <table class="totals">
                        @foreach ($document['totals'] as [$label, $value])
                            <tr><td class="label">{{ $label }}</td><td class="amount">{{ $value }}</td></tr>
                        @endforeach
                        <tr class="grand"><td class="grand-label">{{ $document['grandTotal'][0] }}</td><td class="amount" style="color: #ffffff;">{{ $document['grandTotal'][1] }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        @if ($document['words'] ?? null)
            <table class="words" style="margin-top: 14pt;">
                <tr>
                    <td>
                        <div class="label">{{ $document['words'][0] }}</div>
                        <div class="words-text">{{ \Illuminate\Support\Str::ucfirst(\App\Support\AmountInWords::dirhams($document['words'][1])) }} toutes taxes comprises.</div>
                    </td>
                </tr>
            </table>
        @endif
    </div>

    @if (filled(strip_tags((string) ($document['conditions'] ?? ''))))
        <div style="margin-top: 14pt;">
            <div class="label">Conditions générales</div>
            <div class="conditions-text">{!! sanitize_html($document['conditions']) !!}</div>
        </div>
    @endif

    @if ($signatures !== [])
        <table class="signatures" style="margin-top: 16pt; page-break-inside: avoid;">
            <tr>
                @if (count($signatures) === 1)
                    {{-- A single box (visa, stamp) sits on the right half. --}}
                    <td style="width: 52%;"></td>
                @endif
                @foreach ($signatures as $signature)
                    @if (! $loop->first)
                        <td class="gap"></td>
                    @endif
                    <td class="box"><div class="label">{{ $signature }}</div></td>
                @endforeach
            </tr>
        </table>
    @endif
</div>

</body>
</html>

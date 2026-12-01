{{--
    Shared layout of the e-mails sent with a commercial document (invoice, credit note, estimate,
    purchase order). E-mail-safe: tables and inline styles only, no external CSS or images.
    Expects $data (the document, with its company). Sections: preheader, content.
--}}
@php($company = $data->company)
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $company?->name }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f4f6; font-family: Arial, Helvetica, sans-serif; color: #1f2937;">
    <div style="display: none; max-height: 0; overflow: hidden;">@yield('preheader')</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f3f4f6;">
        <tr>
            <td align="center" style="padding: 28px 12px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width: 100%; max-width: 600px; background-color: #ffffff; border: 1px solid #e5e7eb;">
                    <tr>
                        <td style="padding: 20px 32px; border-bottom: 3px solid #1572A1;">
                            <span style="font-size: 18px; font-weight: bold; color: #111827;">{{ $company?->name }}</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 28px 32px; font-size: 15px; line-height: 1.6; color: #1f2937;">
                            @yield('content')

                            <p style="margin: 24px 0 0 0;">Nous restons à votre disposition pour toute question{{ $company?->email ? ' : '.$company->email : '' }}.</p>
                            <p style="margin: 16px 0 0 0;">Cordialement,<br><strong>{{ $company?->name }}</strong></p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 16px 32px; background-color: #f9fafb; border-top: 1px solid #e5e7eb; font-size: 12px; line-height: 1.5; color: #6b7280;">
                            {{ $company?->name }} · {{ $company?->addresse }}<br>
                            @if ($company?->telephone) Tél. {{ $company->telephone }} · @endif {{ $company?->email }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

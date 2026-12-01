{{-- Summary table of an e-mailed document: $rows = list<[label, value]>, the last one stands out. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 20px 0 0 0; border: 1px solid #e5e7eb;">
    @foreach ($rows as [$label, $value])
        <tr>
            <td style="padding: 10px 14px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.6px; color: #6b7280; {{ $loop->last ? '' : 'border-bottom: 1px solid #e5e7eb;' }}">{{ $label }}</td>
            <td align="right" style="padding: 10px 14px; font-size: 15px; color: #111827; {{ $loop->last ? 'font-weight: bold;' : 'border-bottom: 1px solid #e5e7eb;' }}">{{ $value }}</td>
        </tr>
    @endforeach
</table>

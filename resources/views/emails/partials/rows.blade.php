{{-- $rows: label => value; empty values are left out --}}
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%">
    @foreach(array_filter($rows, fn ($value) => filled($value)) as $label => $value)
        <tr>
            <td style="padding:8px 12px 8px 0; font-size:13px; vertical-align:top; color:#64748b; {{ $loop->last ? '' : 'border-bottom:1px solid #eef1f5;' }}">{{ $label }}</td>
            <td align="right" style="padding:8px 0; font-size:13px; font-weight:600; vertical-align:top; color:#172033; {{ $loop->last ? '' : 'border-bottom:1px solid #eef1f5;' }}">{!! nl2br(e($value)) !!}</td>
        </tr>
    @endforeach
</table>

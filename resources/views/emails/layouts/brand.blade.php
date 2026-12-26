{{--
    The one layout of every email: logo, heading, one button, short text, white cards.

    Sections: title, eyebrow (small line on top), heading, button_url + button_label, content, footer.
    Variables: $logoUrl and $logoAlt show a company's own logo instead of InfraHub's.
    Cards: @include('emails.partials.card-open', ['title' => …]) … @include('emails.partials.card-close')
--}}
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('title', config('app.name', 'InfraHub'))</title>
</head>

<body style="margin:0; padding:0; background-color:#f4f6f8;">
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background-color:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
        <tr>
            <td align="center" style="padding:0 12px 32px;">
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="480" style="width:100%; max-width:480px;">
                    @hasSection('eyebrow')
                        <tr>
                            <td align="center" style="padding:12px 16px; background-color:#ffffff; border-bottom:1px solid #e5e9ee; font-size:12px; line-height:1.5; color:#64748b;">@yield('eyebrow')</td>
                        </tr>
                    @endif
                    <tr>
                        <td align="center" style="padding:28px 0 20px;">
                            <img src="{{ ($logoUrl ?? null) ?: rtrim(config('app.url'), '/').'/logo/infrahub-logo-new.png' }}" alt="{{ ($logoUrl ?? null) ? ($logoAlt ?? config('app.name')) : config('app.name', 'InfraHub') }}" height="52"
                                style="display:inline-block; height:52px; width:auto; max-width:220px; border:0; font-size:20px; font-weight:700; color:#152d4a;">
                        </td>
                    </tr>
                    @hasSection('heading')
                        <tr>
                            <td align="center" style="padding:0 16px 20px;">
                                <h1 style="margin:0; font-size:21px; line-height:1.3; font-weight:700; color:#172033;">@yield('heading')</h1>
                            </td>
                        </tr>
                    @endif
                    @hasSection('button_url')
                        <tr>
                            <td align="center" style="padding:0 16px 20px;">
                                <a href="@yield('button_url')" style="display:inline-block; padding:12px 26px; font-size:14px; line-height:1.3; font-weight:700; color:#ffffff; background-color:#152d4a; border-radius:999px; text-decoration:none;">@yield('button_label', 'Open in InfraHub')</a>
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <td style="padding:0; font-size:14px; line-height:1.6; color:#475569;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:16px 16px 0; font-size:12px; line-height:1.6; color:#64748b;">
                            @hasSection('footer')
                                @yield('footer')<br>
                            @endif
                            Automated message from {{ config('app.name', 'InfraHub') }} · <a href="mailto:info@infrahub.click" style="color:#64748b;">Support</a><br>
                            &copy; {{ date('Y') }} {{ config('app.name', 'InfraHub') }}. All rights reserved.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>

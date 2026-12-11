{{--
    "Your Sanad demo academy is ready" (Mail\SandboxReadyMail). Sanad's own look: the landing page's deep
    green (#0B2C25, #0D735E), gold (#D69E3A) and sand. Mail-client safe: tables, inline styles, 600 px,
    a bulletproof button (VML for Outlook), dark-mode tolerant (explicit backgrounds everywhere).
--}}
@php
    $font = "'IBM Plex Sans Arabic', 'Segoe UI', Tahoma, 'Helvetica Neue', Arial, sans-serif";
    $mono = "'SFMono-Regular', Menlo, Consolas, 'Liberation Mono', monospace";
@endphp
<!doctype html>
<html lang="{{ $lang }}" dir="{{ $dir }}" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $t('subject') }}</title>
    <!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        a { text-decoration: none; }
        .ltr { direction: ltr; unicode-bidi: embed; }
        @media only screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .px { padding-left: 20px !important; padding-right: 20px !important; }
            .hero-title { font-size: 26px !important; line-height: 36px !important; }
            .stack { display: block !important; width: 100% !important; box-sizing: border-box !important; }
            .stack-gap { padding-top: 12px !important; }
            .btn-full a { display: block !important; }
        }
        @media (prefers-color-scheme: dark) {
            .bg-outer { background: #06201A !important; }
            .card { background: #0F332B !important; border-color: #1F4A40 !important; }
            .card-text { color: #E8EFEC !important; }
            .card-dim { color: #A9BDB6 !important; }
            .chip { background: #143D34 !important; color: #F3E3C3 !important; }
            .note { background: #2A2412 !important; color: #F3E3C3 !important; border-color: #5A4A1F !important; }
        }
    </style>
</head>
<body class="bg-outer" style="margin:0; padding:0; background:#EFE8DA; font-family:{!! $font !!};" dir="{{ $dir }}">
<div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#EFE8DA; opacity:0;">{{ $t('preheader') }}&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>

<table role="presentation" class="bg-outer" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#EFE8DA" style="background:#EFE8DA;">
<tr><td align="center" style="padding:28px 12px;">

<table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px;" dir="{{ $dir }}">

    {{-- Brand bar --}}
    <tr>
        <td bgcolor="#0B2C25" style="background:#0B2C25; border-radius:20px 20px 0 0; padding:22px 32px;" class="px">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="{{ $dir }}">
                <tr>
                    <td width="44" valign="middle" style="width:44px;">
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                            <td width="44" height="44" align="center" valign="middle" bgcolor="#0D735E" style="width:44px; height:44px; background:#0D735E; border-radius:12px; font-family:{!! $font !!}; font-size:24px; line-height:44px; font-weight:700; color:#F3E3C3;">س<span style="color:#D69E3A;">.</span></td>
                        </tr></table>
                    </td>
                    <td valign="middle" style="padding-{{ $start }}:12px; text-align:{{ $start }}; font-family:{!! $font !!};">
                        <div style="font-size:20px; line-height:24px; font-weight:700; color:#FFFDF8;">{{ $t('brand') }}</div>
                        <div style="font-size:12px; line-height:18px; color:#A9C4BB;">{{ $t('brand_tag') }}</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- Hero --}}
    <tr>
        <td bgcolor="#0D3A31" style="background:#0D3A31; background-image:linear-gradient(160deg, #0D3A31 0%, #0B2C25 70%); padding:36px 32px 40px; text-align:{{ $start }};" class="px">
            <div style="display:inline-block; font-family:{!! $font !!}; font-size:13px; line-height:18px; font-weight:600; color:#F0C46B; background:#2B3A22; border:1px solid #5E5224; padding:5px 14px; border-radius:999px;">{{ $t('eyebrow') }}</div>
            <h1 class="hero-title" style="margin:18px 0 10px; font-family:{!! $font !!}; font-size:30px; line-height:42px; font-weight:700; color:#FFFDF8;">
                {{ $name !== '' ? $t('hello', ['name' => $name]) : $t('hello_anon') }}
            </h1>
            <p style="margin:0 0 22px; font-family:{!! $font !!}; font-size:16px; line-height:28px; color:#D5E3DE;">{{ $t('intro') }}</p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="{{ $dir }}">
                <tr>
                    <td bgcolor="#123F35" style="background:#123F35; border:1px solid #23584B; border-radius:14px; padding:16px 18px; text-align:{{ $start }}; font-family:{!! $font !!};">
                        <div style="font-size:12px; line-height:18px; color:#A9C4BB;">{{ $t('academy_label') }}</div>
                        <div style="font-size:20px; line-height:30px; font-weight:700; color:#F3E3C3;">{{ $academy }}</div>
                        <div class="ltr" dir="ltr" style="font-size:13px; line-height:20px; color:#8FB5A9; text-align:{{ $start }};">{{ preg_replace('#^https?://#', '', $academyUrl) }}</div>
                    </td>
                </tr>
            </table>

            {{-- The button --}}
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn-full" style="margin-top:26px;" width="100%">
                <tr><td align="center">
                    <!--[if mso]>
                    <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" href="{{ $openUrl }}" style="height:56px; v-text-anchor:middle; width:420px;" arcsize="22%" stroke="f" fillcolor="#D69E3A">
                        <w:anchorlock/><center style="color:#1D1405; font-family:Tahoma, Arial, sans-serif; font-size:18px; font-weight:bold;">{{ $t('open') }}</center>
                    </v:roundrect>
                    <![endif]-->
                    <!--[if !mso]><!-->
                    <a href="{{ $openUrl }}" target="_blank" style="display:inline-block; background:#D69E3A; background-image:linear-gradient(180deg, #E2B054 0%, #D69E3A 100%); color:#1D1405; font-family:{!! $font !!}; font-size:18px; line-height:24px; font-weight:700; padding:16px 40px; border-radius:14px; border:1px solid #B7791F; mso-hide:all;">{{ $t('open') }}</a>
                    <!--<![endif]-->
                </td></tr>
                <tr><td align="center" style="padding-top:12px; font-family:{!! $font !!}; font-size:13px; line-height:20px; color:#A9C4BB;">{{ $t('open_hint') }}</td></tr>
            </table>
        </td>
    </tr>

    {{-- Expiry --}}
    <tr>
        <td bgcolor="#FFFDF8" class="card px" style="background:#FFFDF8; padding:26px 32px 8px; border-left:1px solid #E6DDCB; border-right:1px solid #E6DDCB;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="{{ $dir }}">
                <tr>
                    <td bgcolor="#F7F2E8" class="chip" style="background:#F7F2E8; border-radius:14px; padding:16px 18px; border-{{ $start }}:4px solid #D69E3A; text-align:{{ $start }}; font-family:{!! $font !!};">
                        <div style="font-size:12px; line-height:18px; font-weight:600; color:#B7791F;">{{ $t('until_label') }}</div>
                        <div class="card-text" style="font-size:18px; line-height:28px; font-weight:700; color:#0B2C25;">{{ $expiresLocal }} <span style="font-size:13px; font-weight:400; color:#5B6763;">({{ $t('until_zone') }})</span></div>
                        <div class="card-dim" style="font-size:13px; line-height:20px; color:#5B6763;">{{ $t('until_utc', ['time' => $expiresUtc]) }}</div>
                        <div class="card-dim" style="font-size:13px; line-height:20px; color:#5B6763; padding-top:6px;">{{ $t('until_note') }}</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- Roles --}}
    <tr>
        <td bgcolor="#FFFDF8" class="card px" style="background:#FFFDF8; padding:22px 32px 6px; border-left:1px solid #E6DDCB; border-right:1px solid #E6DDCB; text-align:{{ $start }}; font-family:{!! $font !!};">
            <h2 class="card-text" style="margin:0 0 6px; font-size:20px; line-height:30px; font-weight:700; color:#0B2C25;">{{ $t('roles_title') }}</h2>
            <p class="card-dim" style="margin:0 0 6px; font-size:14px; line-height:24px; color:#5B6763;">{{ $t('roles_lead') }}</p>
        </td>
    </tr>
    @foreach ($roles as $r)
    <tr>
        <td bgcolor="#FFFDF8" class="card px" style="background:#FFFDF8; padding:8px 32px; border-left:1px solid #E6DDCB; border-right:1px solid #E6DDCB;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="{{ $dir }}" class="card" bgcolor="#FFFFFF" style="background:#FFFFFF; border:1px solid #E6DDCB; border-radius:14px;">
                <tr>
                    <td class="stack" valign="top" style="padding:14px 16px; text-align:{{ $start }}; font-family:{!! $font !!};">
                        <div style="font-size:16px; line-height:24px; font-weight:700; color:#0D735E;">{{ $t('roles.'.$r['role']) }}</div>
                        @if ($r['person'] !== '')
                            <div class="card-text" style="font-size:14px; line-height:22px; color:#1C2623;">{{ $r['person'] }}</div>
                        @endif
                        <div class="card-dim" style="font-size:13px; line-height:20px; color:#5B6763; padding-bottom:8px;">{{ $t('what.'.$r['role']) }}</div>
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" dir="{{ $dir }}">
                            <tr>
                                <td class="card-dim" style="font-size:12px; line-height:22px; color:#5B6763; padding-{{ $end }}:8px; white-space:nowrap;">{{ $t('login') }}</td>
                                <td class="ltr card-text" dir="ltr" style="font-family:{!! $mono !!}; font-size:12px; line-height:20px; color:#1C2623; word-break:break-all;">{{ $r['email'] }}</td>
                            </tr>
                            @if ($r['password'] !== '')
                            <tr>
                                <td class="card-dim" style="font-size:12px; line-height:26px; color:#5B6763; padding-{{ $end }}:8px; white-space:nowrap;">{{ $t('password') }}</td>
                                <td><span class="ltr chip" dir="ltr" style="display:inline-block; font-family:{!! $mono !!}; font-size:14px; line-height:20px; font-weight:700; color:#0B2C25; background:#F3E3C3; padding:2px 10px; border-radius:6px; letter-spacing:.04em;">{{ $r['password'] }}</span></td>
                            </tr>
                            @endif
                        </table>
                    </td>
                    <td class="stack stack-gap" width="140" valign="middle" align="center" style="width:140px; padding:14px 16px;">
                        <a href="{{ $r['enter_url'] }}" target="_blank" style="display:block; background:#0D735E; color:#FFFDF8; font-family:{!! $font !!}; font-size:15px; line-height:20px; font-weight:700; padding:11px 14px; border-radius:10px; text-align:center;">{{ $t('enter') }}</a>
                        <a href="{{ $r['sign_in_url'] }}" target="_blank" style="display:block; padding-top:8px; font-family:{!! $font !!}; font-size:12px; line-height:18px; color:#0D735E; text-align:center; text-decoration:underline;">{{ $t('sign_in_page') }}</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    @endforeach
    <tr>
        <td bgcolor="#FFFDF8" class="card px" style="background:#FFFDF8; padding:8px 32px 4px; border-left:1px solid #E6DDCB; border-right:1px solid #E6DDCB; text-align:{{ $start }}; font-family:{!! $font !!};">
            <p class="card-dim" style="margin:0; font-size:13px; line-height:22px; color:#5B6763;">{{ $t('app_code') }} <span class="ltr" dir="ltr" style="font-family:{!! $mono !!}; color:#0B2C25; font-weight:700;">{{ $appCode }}</span></p>
        </td>
    </tr>

    {{-- Notes --}}
    <tr>
        <td bgcolor="#FFFDF8" class="card px" style="background:#FFFDF8; padding:20px 32px 26px; border-left:1px solid #E6DDCB; border-right:1px solid #E6DDCB;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="{{ $dir }}">
                <tr>
                    <td class="note" bgcolor="#FBF4E4" style="background:#FBF4E4; border:1px solid #EAD7A8; border-radius:14px; padding:16px 18px; text-align:{{ $start }}; font-family:{!! $font !!}; color:#4A3B17;">
                        <div style="font-size:14px; line-height:22px; font-weight:700; padding-bottom:6px;">{{ $t('notes_title') }}</div>
                        @foreach (['note_fictional', 'note_once', 'note_private'] as $note)
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" dir="{{ $dir }}" width="100%"><tr>
                                <td width="16" valign="top" style="width:16px; font-size:14px; line-height:22px; color:#B7791F;">•</td>
                                <td style="font-size:13px; line-height:22px; text-align:{{ $start }};">{{ $t($note) }}</td>
                            </tr></table>
                        @endforeach
                    </td>
                </tr>
            </table>
        </td>
    </tr>

    {{-- Live demo --}}
    <tr>
        <td bgcolor="#0B2C25" style="background:#0B2C25; border-radius:0 0 20px 20px; padding:28px 32px; text-align:center; font-family:{!! $font !!};" class="px">
            <div style="font-size:18px; line-height:28px; font-weight:700; color:#FFFDF8;">{{ $t('cta_title') }}</div>
            <div style="font-size:14px; line-height:24px; color:#A9C4BB; padding:4px 0 16px;">{{ $t('cta_body') }}</div>
            <a href="{{ $demoUrl }}" target="_blank" style="display:inline-block; color:#F0C46B; border:1px solid #D69E3A; font-size:15px; line-height:20px; font-weight:700; padding:11px 26px; border-radius:12px;">{{ $t('cta') }}</a>
            <div style="font-size:13px; line-height:22px; color:#8FB5A9; padding-top:12px;">{!! str_replace('__MAIL__', '<a href="mailto:sanad@progma.tech" style="color:#F3E3C3; text-decoration:underline;">sanad@progma.tech</a>', e($t('contact', ['email' => '__MAIL__']))) !!}</div>
        </td>
    </tr>

    {{-- Footer --}}
    <tr>
        <td style="padding:20px 24px 8px; text-align:center; font-family:{!! $font !!};">
            <div style="font-size:12px; line-height:20px; color:#6B746F;">{{ $t('footer') }} · <a href="https://progma.tech" target="_blank" style="color:#0D735E;">progma.tech</a></div>
            <div style="font-size:11px; line-height:18px; color:#8A918D; padding-top:6px;">{{ $t('footer_why') }}</div>
        </td>
    </tr>
</table>

</td></tr>
</table>
</body>
</html>

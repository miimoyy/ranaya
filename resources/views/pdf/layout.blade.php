<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'Dokumen RANAYA')</title>
    <style>
        @page { margin: 32px 34px 44px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #303A39; margin: 0; }
        h1, h2, h3 { margin: 0; color: #183B36; }
        h1 { font-size: 20px; }
        h2 { font-size: 14px; margin-bottom: 8px; }
        p { margin: 0; }
        .muted { color: #74807d; }
        .small { font-size: 9.5px; }
        .header { border-bottom: 2px solid #183B36; padding-bottom: 14px; margin-bottom: 18px; }
        .brand { color: #183B36; font-size: 24px; font-weight: bold; letter-spacing: 1px; }
        .brand-sub { color: #74807d; font-size: 9px; text-transform: uppercase; letter-spacing: 1.6px; margin-top: 2px; }
        .meta { margin-top: 14px; width: 100%; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0 12px 0 0; }
        .meta .label { font-size: 8.5px; text-transform: uppercase; letter-spacing: 1.2px; color: #74807d; }
        .meta .value { font-size: 11px; font-weight: bold; color: #303A39; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.data th { background: #DDE8E1; color: #183B36; font-size: 9px; text-transform: uppercase; letter-spacing: 0.8px; text-align: left; padding: 7px 8px; }
        table.data td { border-bottom: 1px solid #e6e0d6; padding: 7px 8px; vertical-align: top; }
        table.data td.right, table.data th.right { text-align: right; }
        .totals { width: 46%; margin-left: auto; margin-top: 10px; border-collapse: collapse; }
        .totals td { padding: 5px 8px; }
        .totals .grand td { border-top: 2px solid #183B36; font-size: 13px; font-weight: bold; color: #183B36; }
        .box { border: 1px solid #e6e0d6; background: #F7F5F0; padding: 10px 12px; margin-top: 10px; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 8px; font-size: 8.5px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6px; }
        .badge-forest { background: #DDE8E1; color: #183B36; }
        .badge-amber { background: #f5e7d7; color: #8a5a2b; }
        .badge-red { background: #fbe3e1; color: #a63a30; }
        .summary { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 4px -6px 12px; }
        .summary td { background: #F7F5F0; border: 1px solid #e6e0d6; padding: 9px 10px; width: 25%; vertical-align: top; }
        .summary .label { font-size: 8px; text-transform: uppercase; letter-spacing: 1px; color: #74807d; }
        .summary .value { font-size: 13px; font-weight: bold; color: #183B36; margin-top: 3px; }
        .footer { position: fixed; bottom: -24px; left: 0; right: 0; border-top: 1px solid #e6e0d6; padding-top: 6px; color: #74807d; font-size: 8.5px; }
        .section { margin-top: 18px; }
        .avoid { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="header">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="vertical-align: top;">
                    <p class="brand">RANAYA</p>
                    <p class="brand-sub">Ruang Usaha Bogor</p>
                </td>
                <td style="vertical-align: top; text-align: right;">
                    <p style="font-size: 13px; font-weight: bold; color: #183B36;">@yield('document-title', 'Dokumen')</p>
                    <p class="muted small" style="margin-top: 3px;">Dicetak {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
                </td>
            </tr>
        </table>
    </div>

    @yield('content')

    <div class="footer">
        Dokumen ini dibuat otomatis oleh RANAYA · Platform UMKM Bogor · Tanpa payment gateway, pembayaran manual atau COD.
    </div>
</body>
</html>

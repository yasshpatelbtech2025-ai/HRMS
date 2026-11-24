<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — {{ $company->establishment_name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Funnel+Display:wght@300..800&display=swap" rel="stylesheet">
    @include('compliance.forms._styles')
    <style>
        body { margin: 0; background: #fff; }
        @page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: {{ $landscape ? '6mm' : '8mm' }}; }
    </style>
</head>
<body>
    @php
        // Print size per form: landscape registers with many columns step down so every column fits the page.
        $size = match (true) {
            isset($layout['size']) => match ($layout['size']) { 'xxwide' => 'wide xwide xxwide', 'xwide' => 'wide xwide', default => $layout['size'] },
            $view === 'form-32' => 'wide xwide',
            in_array($view, ['form-29', 'bonus-form-c'], true) => 'wide',
            default => '',
        };
    @endphp
    <div class="sheet compact {{ $size }}">
        @include('compliance.forms.sheets.'.$view)
    </div>
    <script>
            // Every form prints on A4: a register wider than the page (less its margins) is scaled down to fit it.
            (function () {
                const page = {{ $landscape ? 297 - 12 : 210 - 16 }} * 96 / 25.4;
                const fit = () => {
                    const sheet = document.querySelector('.sheet');
                    sheet.style.zoom = '';
                    const width = Math.max(sheet.scrollWidth, ...[...sheet.querySelectorAll('table')].map((t) => t.scrollWidth));
                    // A little under the page, so the last column never touches the edge.
                    if (width > page * 0.97) sheet.style.zoom = (page * 0.97 / width).toFixed(3);
                };
                document.addEventListener('DOMContentLoaded', fit);
                window.addEventListener('beforeprint', fit);
            })();
        </script>
    @if ($autoPrint)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</body>
</html>

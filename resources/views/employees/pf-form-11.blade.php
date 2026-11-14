{{-- EPF Form 11 for one employee (or a joiner), to print: the Compliance Form 11 sheet with the employee's own answers. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Form 11') }} — {{ $employee->full_name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Funnel+Display:wght@300..800&display=swap" rel="stylesheet">
    @include('compliance.forms._styles')
    <style>
        body { margin: 0; background: #fff; }
        .bar { display: flex; gap: 8px; justify-content: flex-end; max-width: 900px; margin: 16px auto; padding: 0 16px; }
        .bar button { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #c7c7c7; background: #fff; cursor: pointer; }
        .bar button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        @page { size: A4 portrait; margin: 8mm; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
    </div>
    <div class="sheet compact">
        @include('compliance.forms.sheets.pf-form-11')
    </div>
</body>
</html>

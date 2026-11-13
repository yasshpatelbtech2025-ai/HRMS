{{-- A payslip as a PDF (PayslipPdf), for download and email, in the Wage Slip format. --}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ __('Wage slip') }} {{ $payslip->month->format('F Y') }}</title>
    <style>@page { margin: 32px 40px; } body { margin: 0; }</style>
</head>
<body>
    @include('payroll._wage-slip')
</body>
</html>

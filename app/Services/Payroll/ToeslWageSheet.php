<?php

namespace App\Services\Payroll;

use App\Models\Payslip;
use App\Models\Position;
use App\Models\SalarySheet;
use App\Services\Compliance\StaffRegister;
use App\Support\Activity;
use App\Support\PayCycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * The wages sheet as the TOESL sites are sent it (Amneal's "Wage sheet", resources/templates/wage-sheet-toesl.xlsx):
 * the title, the minimum wage of each skill category for the half-year, the establishment, contractor and wage
 * period, the two heading rows in blue, then a row per employee paid that month: category, minimum wage, days,
 * OT and PH hours, the fixed rates, earnings, deductions, net payment and the employer's share. Printed as the
 * sheet is: A4 landscape on one page wide, the headings repeated on every page, "Page n of N" at the foot.
 * Used for the companies whose salary follows the wage register (Configs › Payroll › Salary calculation method).
 */
class ToeslWageSheet
{
    /** A row's cells, A to AR, with their styles from the sheet: [column, style, field]. */
    private const COLUMNS = [
        ['A', 3, 'sr'], ['B', 3, 'sr'], ['C', 31, 'name'], ['D', 41, 'code'], ['E', 38, 'designation'], ['F', 16, 'category'],
        ['G', 17, 'minimum_wage'], ['H', 18, 'paid_days'], ['I', 19, 'ot_hours'], ['J', 19, 'ph_hours'], ['K', 19, null],
        ['L', 19, 'rate_basic_da'], ['M', 19, 'rate_hra'], ['N', 19, 'rate_conveyance'],
        ['O', 19, 'basic_da'], ['P', 20, 'hra'], ['Q', 20, 'conveyance'], ['R', 17, 'overtime'], ['S', 17, 'ph_wages'], ['T', 22, 'bonus'], ['U', 19, 'arrears'],
        ['V', 20, '=SUM(O{n}:U{n})'],
        ['W', 21, 'pf'], ['X', 19, 'esi'], ['Y', 19, null], ['Z', 19, 'pt'], ['AA', 19, 'lwf'], ['AB', 19, 'other_deductions'], ['AC', 19, 'advance'], ['AD', 19, 'pf_adjustment'],
        ['AE', 20, '=SUM(W{n}:AD{n})'], ['AF', 20, '=V{n}-AE{n}'],
        ['AG', 22, 'employer_pf'], ['AH', 22, 'employer_esi'], ['AI', 22, 'employer_pf_adjustment'], ['AJ', 22, null], ['AK', 23, 'employer_lwf'],
        ['AL', 24, null], ['AM', 40, 'paid_on'], ['AN', 25, null], ['AO', 4, null], ['AP', 4, null], ['AQ', 26, null], ['AR', 4, null],
    ];

    /** Shown empty when nothing is in them, as on the sheet (the rest show 0). */
    private const BLANK_WHEN_ZERO = ['arrears', 'lwf', 'other_deductions', 'advance', 'pf_adjustment', 'employer_pf_adjustment', 'employer_lwf'];

    /** Days a month's minimum wage is reckoned on (the positions keep it per day). */
    private const WORKING_DAYS = 26;

    public static function download(SalarySheet $sheet): StreamedResponse
    {
        $xlsx = self::make($sheet);
        $file = 'wage-sheet-'.$sheet->month->format('Y-m').'-'.Str::slug($sheet->company->establishment_name).'.xlsx';
        Activity::record('exported', $sheet, $file);

        return response()->streamDownload(fn () => print ($xlsx), $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** The workbook's bytes. */
    public static function make(SalarySheet $sheet): string
    {
        $company = $sheet->company;
        $month = CarbonImmutable::parse($sheet->month)->startOfMonth();
        [$first, $last] = PayCycle::range($company->id, $month);
        $rows = self::rows($sheet, $month);

        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir);
        $path = $dir.DIRECTORY_SEPARATOR.Str::random(20).'.xlsx';
        File::copy(resource_path('templates/wage-sheet-toesl.xlsx'), $path);
        try {
            $zip = new ZipArchive;
            $zip->open($path);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');

            // The minimum wage of each category for the half-year (April–September, October–March), from the positions.
            $from = $month->month >= 10 ? $month->setMonth(10)->startOfMonth() : ($month->month >= 4 ? $month->setMonth(4)->startOfMonth() : $month->subYear()->setMonth(10)->startOfMonth());
            $xml = self::cell($xml, 'A2', 'Rate of minimum Wage and since the Date- From '.$from->format('d-m-Y').'  To '.$from->addMonths(6)->subDay()->format('d-m-Y'));
            $xml = self::cell($xml, 'A3', 'Site Name :'.self::siteName($company->establishment_name));
            $wages = Position::where('company_id', $company->id)->whereNotNull('skill_category')->where('minimum_wage', '>', 0)->get()
                ->groupBy('skill_category')->map(fn ($p) => round((float) $p->max('minimum_wage') * self::WORKING_DAYS, 2));
            foreach (['O4' => 'HSK', 'S4' => 'SK', 'Z4' => 'SSK', 'AG4' => 'USK'] as $ref => $skill) {
                $xml = self::cell($xml, $ref, $wages[$skill] ?? null);
            }
            $xml = self::cell($xml, 'AC7', 'Wage Period From :- '.$first->format('d M Y').' To '.$last->format('d M Y'));
            $xml = self::cell($xml, 'AM7', (int) $first->diffInDays($last) + 1);

            $n = 10;
            $body = '';
            foreach ($rows as $row) {
                $body .= self::row($row, ++$n);
            }
            $lastRow = max(11, $n);
            $xml = str_replace(['{{ROWS}}', '{{DIMENSION}}', '{{FILTER}}'], [$body, 'A1:AS'.$lastRow, 'A10:AS'.$lastRow], $xml);
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml);

            $name = Str::limit('TOESL '.$month->format('M Y'), 31, '');
            $zip->addFromString('xl/workbook.xml', str_replace(['{{SHEET}}', '{{LAST}}', '{{PRINT_LAST}}'], [$name, $lastRow, $lastRow + 4], str_replace('<calcPr calcId="191029"/>', '<calcPr calcId="191029" fullCalcOnLoad="1"/>', $zip->getFromName('xl/workbook.xml'))));
            $zip->close();

            return File::get($path);
        } finally {
            File::delete($path);
        }
    }

    /**
     * The employees paid that month, in employee code order, with what the sheet shows.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function rows(SalarySheet $sheet, CarbonImmutable $month): Collection
    {
        $register = app(StaffRegister::class)->for($sheet->company, $month);
        $employer = fn (Payslip $p, string ...$keys) => round((float) collect($p->employer)->whereIn('key', $keys)->sum('amount'), 2);

        return $register['rows']->filter(fn ($r) => $r['payslip'])->values()->map(function (array $r, int $i) use ($employer, $sheet) {
            /** @var Payslip $p */
            $p = $r['payslip'];
            $position = $r['employee']->position;
            $pf = $employer($p, 'employer_eps', 'employer_epf', 'employer_pf_admin');
            $esi = $employer($p, 'employer_esi');
            $lwf = $employer($p, 'employer_lwf');

            return array_merge($r, [
                'sr' => $i + 1,
                'category' => $r['employee']->skill_category ?: $position?->skill_category, // the employee's, else their designation's
                'minimum_wage' => (float) $position?->minimum_wage > 0 ? round((float) $position->minimum_wage * self::WORKING_DAYS, 2) : null,
                'ph_hours' => (float) ($p->attendance['ph_hours'] ?? 0),
                // PF adjustment: the employee's (VPF / a PF adjustment line) and what else the employer pays beyond PF, ESIC and LWF.
                'pf_adjustment' => round((float) collect($p->deductions)->filter(fn ($l) => $l['key'] === 'vpf' || (str_starts_with($l['key'], 'adjustment') && preg_match('/\bP\.?F\b/i', $l['label'])))->sum('amount'), 2),
                'employer_pf' => $pf,
                'employer_pf_adjustment' => round((float) collect($p->employer)->sum('amount') - $pf - $esi - $lwf, 2),
                'employer_lwf' => $lwf,
                'paid_on' => $sheet->paid_date,
            ]);
        });
    }

    private static function row(array $row, int $n): string
    {
        $cells = '';
        // The formulas' values as Excel works them out (gross, total deduction, net), for a viewer that does not recalculate.
        $sum = fn (string ...$fields) => array_sum(array_map(fn ($f) => (float) ($row[$f] ?? 0), $fields));
        $gross = $sum('basic_da', 'hra', 'conveyance', 'overtime', 'ph_wages', 'bonus', 'arrears');
        $deductions = $sum('pf', 'esi', 'pt', 'lwf', 'other_deductions', 'advance', 'pf_adjustment');
        $totals = ['V' => round($gross, 4), 'AE' => round($deductions, 4), 'AF' => round($gross - $deductions, 4)];
        foreach (self::COLUMNS as [$col, $style, $field]) {
            $ref = $col.$n;
            if ($field === null) {
                $cells .= "<c r=\"{$ref}\" s=\"{$style}\"/>";

                continue;
            }
            if (str_starts_with($field, '=')) {
                $cells .= "<c r=\"{$ref}\" s=\"{$style}\"><f>".str_replace('{n}', (string) $n, substr($field, 1)).'</f><v>'.$totals[$col].'</v></c>';

                continue;
            }
            $value = $row[$field] ?? null;
            if ($field === 'paid_on') {
                $value = $value ? (int) CarbonImmutable::parse('1899-12-30')->diffInDays(CarbonImmutable::parse($value)) : null;
            }
            if ($value === null || $value === '' || (in_array($field, self::BLANK_WHEN_ZERO, true) && (float) $value == 0)) {
                $cells .= "<c r=\"{$ref}\" s=\"{$style}\"/>";
            } elseif (is_numeric($value)) {
                $cells .= "<c r=\"{$ref}\" s=\"{$style}\"><v>".(float) $value.'</v></c>';
            } else {
                $cells .= "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t>".self::xml((string) $value).'</t></is></c>';
            }
        }

        return "<row r=\"{$n}\" spans=\"1:45\" s=\"5\" customFormat=\"1\" ht=\"24.95\" customHeight=\"1\">{$cells}</row>";
    }

    /** The site's name without the " - TOESL" the HRMS adds to tell the TOESL sites apart. */
    private static function siteName(string $name): string
    {
        return trim(preg_replace('/\s*[-–(]\s*TOESL\)?\s*$/i', '', $name) ?? $name);
    }

    /** Puts a value (text, a number, or nothing) in a template cell, keeping its style. */
    private static function cell(string $xml, string $ref, string|int|float|null $value): string
    {
        $content = match (true) {
            $value === null => '/>',
            is_string($value) => ' t="inlineStr"><is><t xml:space="preserve">'.self::xml($value).'</t></is></c>',
            default => '><v>'.$value.'</v></c>',
        };

        return preg_replace_callback('~<c r="'.$ref.'"( s="\d+")?(?: t="[a-zA-Z]+")?(?:/>|>.*?</c>)~s', fn ($m) => '<c r="'.$ref.'"'.$m[1].$content, $xml, 1);
    }

    private static function xml(string $text): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text) ?? '', ENT_XML1);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Firm;
use App\Rules\AccessibleEmployee;
use App\Support\Letters;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Employee › Letters: pick an employee, a letter and (for letters that have them)
 * a language; the letter's details come filled in from the employee's record and
 * can be changed, then the letter opens ready to print.
 */
class LetterController extends Controller
{
    public function index(Request $request): View
    {
        $letter = array_key_exists((string) $request->query('letter'), Letters::LETTERS) ? $request->query('letter') : 'appointment';
        $language = Letters::exists($letter, (string) $request->query('language')) ? $request->query('language') : Letters::LETTERS[$letter]['languages'][0];

        $companies = Company::whereHas('employees')->orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']);
        // "Others": someone not in the HRMS; every detail is typed in.
        $others = $request->query('company') === 'others';
        $company = $companies->firstWhere('uuid', $request->query('company'));
        $employee = ! $others && $request->query('employee') ? Employee::where('uuid', $request->query('employee'))->first() : null;
        if ($employee && ! $company) {
            $company = $companies->firstWhere('id', $employee->company_id);
        }
        $employees = $company
            ? Employee::where('company_id', $company->id)->orderByRaw('separation_date is not null')->orderBy('employee_code')->get(['id', 'uuid', 'employee_code', 'first_name', 'middle_name', 'last_name', 'separation_date'])
            : collect();

        return view('employees.letters.index', [
            'letters' => Letters::LETTERS,
            'letter' => $letter,
            'language' => $language,
            'companies' => $companies,
            'company' => $company,
            'employees' => $employees,
            'employee' => $employee,
            'others' => $others,
            'values' => $employee ? Letters::defaults($employee, $letter) : ($others ? Letters::blank($letter) : []),
        ]);
    }

    public function print(Request $request): View
    {
        $letter = (string) $request->input('letter');
        // Others: typed in for someone not in the HRMS; what is left empty prints as a line to write on.
        $blank = $request->boolean('others');
        $request->validate([
            'letter' => ['required', Rule::in(array_keys(Letters::LETTERS))],
            'language' => ['required', Rule::in(Letters::LETTERS[$letter]['languages'] ?? ['en'])],
            'employee' => [$blank ? 'nullable' : 'required', 'uuid', new AccessibleEmployee('uuid')],
        ]);
        $fields = Letters::LETTERS[$letter]['fields'];
        $rules = [];
        foreach ($fields as $key) {
            $rules["v.{$key}"] = match (Letters::field($key)[1]) {
                'date' => ['nullable', 'date'],
                'number' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
                'check' => ['nullable', 'boolean'],
                'textarea' => ['nullable', 'string', 'max:2000'],
                default => ['nullable', 'string', 'max:255'],
            };
        }
        if ($letter === 'appointment') {
            foreach (array_keys(Letters::ANNEXURE) as $key) {
                $rules["v.{$key}"] = in_array($key, ['category', 'uan'], true) ? ['nullable', 'string', 'max:50'] : ['nullable', 'numeric', 'min:0', 'max:9999999'];
            }
        }
        $values = $request->validate($rules, [], collect($fields)->mapWithKeys(fn ($k) => ["v.{$k}" => Letters::field($k)[0]])->all())['v'] ?? [];

        $language = $request->input('language');
        if (in_array('salary_words', $fields, true) && blank($values['salary_words'] ?? null)) {
            $values['salary_words'] = Letters::words($values['salary'] ?? 0, $language);
        }
        if ($blank) {
            $values += Letters::blank($letter);
        }

        return $this->render($request, $letter, $values, $blank ? null : Employee::where('uuid', $request->input('employee'))->firstOrFail(), $blank);
    }

    private function render(Request $request, string $letter, array $values, ?Employee $employee, bool $blank = false): View
    {
        $firm = Firm::first();

        return view('employees.letters.print', [
            'letter' => $letter,
            'language' => $request->input('language'),
            'title' => Letters::LETTERS[$letter]['title'],
            'employee' => $employee,
            'blank' => $blank,
            'v' => $values,
            'firm' => $firm,
            'firmName' => $firm?->establishment_name ?: 'Srympex Staffing Pvt Ltd',
            'images' => Letters::images($firm),
            // On the Srympex letterhead (resources: public/images/srympex-letterhead.png), or as before: logo and address at the top.
            'letterhead' => $request->input('paper', 'letterhead') !== 'plain',
            'stamp' => $request->boolean('stamp'),
        ]);
    }
}

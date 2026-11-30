<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Firm;
use App\Jobs\SendLetter;
use App\Rules\AccessibleEmployee;
use App\Support\Letters;
use Illuminate\Http\JsonResponse;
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
        $data = $this->letterData($request);
        $this->intimateLetterhead($data, $request);

        return view('employees.letters.print', [
            // What the Email button sends back, to make the same letter as a PDF.
            'emailRequest' => ['letter' => $data['letter'], 'language' => $data['language'], 'employee' => $data['employee']?->uuid,
                'others' => $data['blank'] ? 1 : 0, 'v' => $request->input('v', []), 'stamp' => $data['stamp'] ? 1 : 0],
        ] + self::viewData($data));
    }

    /**
     * Email the letter as a PDF (made on the queue, sent from the firm's Letters mail account),
     * with what was changed on the page: the edited text of each highlighted value, in order.
     */
    public function email(Request $request): JsonResponse
    {
        $data = $this->letterData($request);
        if (is_string($request->input('to'))) {
            $request->merge(['to' => array_values(array_filter(preg_split('/[\s,;]+/', $request->input('to'))))]);
        }
        $mail = $request->validate([
            // One or more addresses (a single one is still accepted as text).
            'to' => ['required', 'array', 'min:1', 'max:10'],
            'to.*' => ['required', 'email:rfc', 'max:255', 'distinct:ignore_case'],
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:2000'],
            'edits' => ['nullable', 'array', 'max:300'],
            'edits.*' => ['nullable', 'string', 'max:2000'],
        ], ['to.*.email' => __(':input is not an email address.')], ['to' => 'email', 'to.*' => 'email']);

        SendLetter::dispatch([
            'letter' => $data['letter'], 'language' => $data['language'], 'values' => $data['values'],
            'employee_id' => $data['employee']?->id, 'blank' => $data['blank'], 'letterhead' => $data['letterhead'], 'stamp' => $data['stamp'],
            'edits' => array_map(fn ($text) => (string) $text, $mail['edits'] ?? []),
        ], $mail['to'], $mail['subject'] ?? null, $mail['message'] ?? null, $request->user()->id);
        $this->intimateLetterhead($data, $request, $mail['to']);

        return response()->json(['message' => __('The letter is being emailed to :email as a PDF. It goes out within a minute.', ['email' => implode(', ', $mail['to'])])]);
    }

    /**
     * A letter made on the Srympex letterhead (printed or emailed): the director and the admins are told who made
     * which letter, for whom. Letters without the letterhead are not.
     *
     * @param  array{letter: string, employee: ?Employee, blank: bool, letterhead: bool, stamp: bool}  $data
     * @param  list<string>|null  $to  the addresses it was emailed to (null: printed)
     */
    private function intimateLetterhead(array $data, Request $request, ?array $to = null): void
    {
        if (! $data['letterhead']) {
            return;
        }
        $title = \App\Support\Letters::LETTERS[$data['letter']]['title'] ?? 'Letter';
        $employee = $data['employee'];
        $for = $employee ? $employee->full_name.' ('.$employee->employee_code.', '.$employee->company?->establishment_name.')' : __('a blank letter (not for an employee in the HRMS)');

        \App\Support\Intimate::approvers(
            __(':letter on letterhead: :name', ['letter' => $title, 'name' => $employee?->full_name ?? __('blank letter')]),
            [
                $to
                    ? __(':user emailed the :letter for :for on the Srympex letterhead to :to.', ['user' => $request->user()->name, 'letter' => $title, 'for' => $for, 'to' => implode(', ', $to)])
                    : __(':user generated the :letter for :for on the Srympex letterhead.', ['user' => $request->user()->name, 'letter' => $title, 'for' => $for]),
                $data['stamp'] ? __('With the firm\'s stamp and signature.') : null,
            ],
            route('employees.letters', array_filter(['letter' => $data['letter'], 'employee' => $employee?->uuid])), __('Open Letters'),
        );
    }

    /**
     * The letter asked for, checked: which letter and language, its values, the employee (or a blank letter), letterhead and stamp.
     *
     * @return array{letter: string, language: string, values: array, employee: ?Employee, blank: bool, letterhead: bool, stamp: bool}
     */
    private function letterData(Request $request): array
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

        return [
            'letter' => $letter, 'language' => $language, 'values' => $values, 'blank' => $blank,
            'employee' => $blank ? null : Employee::where('uuid', $request->input('employee'))->firstOrFail(),
            // On the Srympex letterhead (public/images/srympex-letterhead.png), or as before: logo and address at the top.
            'letterhead' => $request->input('paper', 'letterhead') !== 'plain',
            'stamp' => $request->boolean('stamp'),
        ];
    }

    /**
     * What the letter's page needs (also used to make the emailed PDF).
     *
     * @param  array{letter: string, language: string, values: array, employee: ?Employee, blank: bool, letterhead: bool, stamp: bool}  $data
     */
    public static function viewData(array $data): array
    {
        $firm = Firm::first();

        return [
            'letter' => $data['letter'],
            'language' => $data['language'],
            'title' => Letters::LETTERS[$data['letter']]['title'],
            'employee' => $data['employee'],
            'blank' => $data['blank'],
            'v' => $data['values'],
            'firm' => $firm,
            'firmName' => $firm?->establishment_name ?: 'Srympex Staffing Pvt Ltd',
            'images' => Letters::images($firm),
            'letterhead' => $data['letterhead'],
            'stamp' => $data['stamp'],
            'pdf' => false,
            'emailRequest' => null,
        ];
    }
}

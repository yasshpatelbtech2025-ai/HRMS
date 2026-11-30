<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Interview › Interview: the interview call letter to a candidate (the firm's "Interview Call Letter"), every detail
 * typed in, printed on A4 (on the letterhead or not). It is outreach, not tied to employees or payroll: nothing is saved.
 */
class InterviewLetterController extends Controller
{
    /** The letter's details: field => [label, input type, default]. */
    public const FIELDS = [
        'title' => ['Mr. / Ms.', 'select', 'Mr.'],
        'name' => ['Candidate name', 'text', ''],
        'applied_with' => ['Application with (company and site)', 'text', ''],
        'date' => ['Date of interview', 'date', ''],
        'time' => ['Time of interview', 'time', '10:30'],
        'venue' => ['Venue', 'textarea', ''],
        'contact' => ['Contact person', 'text', ''],
        'consultancy' => ['Consultancy name', 'text', 'Srympex Staffing Pvt. Ltd.'],
        'signed' => ['Signed by', 'text', 'Team Recruitment'],
    ];

    public const TITLES = ['Mr.', 'Ms.', 'Mrs.'];

    public function index(): View
    {
        return view('interview.index', ['fields' => self::FIELDS, 'titles' => self::TITLES]);
    }

    public function letter(Request $request): View
    {
        $v = $request->validate([
            'title' => ['required', 'in:'.implode(',', self::TITLES)],
            'name' => ['required', 'string', 'max:150'],
            'applied_with' => ['required', 'string', 'max:200'],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'venue' => ['required', 'string', 'max:500'],
            'contact' => ['nullable', 'string', 'max:150'],
            'consultancy' => ['required', 'string', 'max:150'],
            'signed' => ['required', 'string', 'max:100'],
            'paper' => ['nullable', 'in:letterhead,plain'],
        ], [], collect(self::FIELDS)->map(fn ($f) => mb_strtolower($f[0]))->all());

        $date = CarbonImmutable::parse($v['date']);

        return view('interview.letter', $v + [
            // As on the firm's letter: 30.11.2026 (Monday), 10.30 AM.
            'dateText' => $date->format('d.m.Y').' ('.$date->format('l').')',
            'timeText' => CarbonImmutable::createFromFormat('H:i', $v['time'])->format('h.i A'),
            'letterhead' => ($v['paper'] ?? 'letterhead') === 'letterhead',
        ]);
    }
}

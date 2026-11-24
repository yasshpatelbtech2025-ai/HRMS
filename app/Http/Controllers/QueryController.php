<?php

namespace App\Http\Controllers;

use App\Jobs\ReadQuery;
use App\Models\Query;
use App\Support\Activity;
use App\Support\QueryTopics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Query: everyone's questions and change requests about the HRMS, in one place instead of WhatsApp. A user picks
 * the section › sub-section › option and describes it in their own words; Claude reads it and asks multiple-choice
 * questions until it understands; the director approves it (or not), and approved queries are worked on.
 * Users see their own queries; the director and admins see everyone's; only the director approves.
 */
class QueryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->query('status');
        $queries = Query::with('user')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when(array_key_exists((string) $status, Query::STATUSES), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(25)->withQueryString();
        $counts = Query::query()->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('queries.index', ['queries' => $queries, 'counts' => $counts, 'status' => $status, 'topics' => QueryTopics::tree()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'section' => ['required', 'string', 'max:100'], 'sub_section' => ['required', 'string', 'max:150'], 'option' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
        ], ['description.min' => __('Please explain the query in a few more words.')]);
        if (! QueryTopics::valid($data['section'], $data['sub_section'], $data['option'])) {
            return back()->withInput()->withErrors(['option' => __('Choose the section, sub-section and option from the lists.')]);
        }

        $query = Query::create($data + ['user_id' => $request->user()->id, 'status' => 'thinking']);
        $query->messages()->create(['role' => 'user', 'user_id' => $request->user()->id, 'body' => ['text' => $data['description']]]);
        ReadQuery::dispatch($query);
        Activity::record('created', description: __('Query: :where', ['where' => $query->location()]));

        return redirect()->route('queries.show', $query);
    }

    public function show(Request $request, Query $query): View
    {
        $this->authorizeView($request, $query);
        $query->load(['messages.user', 'user', 'decider']);

        return view('queries.show', ['query' => $query, 'questions' => $query->openQuestions(), 'isDirector' => $request->user()->isDirector()]);
    }

    /** What the page polls while Claude reads, to refresh itself when it's done. */
    public function state(Request $request, Query $query): JsonResponse
    {
        $this->authorizeView($request, $query);

        return response()->json(['status' => $query->status, 'messages' => $query->messages()->count()]);
    }

    /** The user's answers to Claude's questions: a choice, or their own words, for each. */
    public function answer(Request $request, Query $query): RedirectResponse
    {
        $this->authorizeOwner($request, $query);
        $query->load('messages');
        $questions = $query->openQuestions();
        abort_if($questions === [], 409, __('There are no questions waiting for answers.'));

        $answers = [];
        $errors = [];
        foreach ($questions as $i => $q) {
            $choice = (string) $request->input("answers.{$i}.choice", '');
            $own = trim((string) $request->input("answers.{$i}.other", ''));
            $answer = $choice === '__other' || ($choice === '' && $own !== '') ? $own : $choice;
            if ($answer === '' || ($choice !== '__other' && $choice !== '' && ! in_array($choice, $q['options'], true))) {
                $errors["answers.{$i}"] = __('Answer question :n (choose an option or type your answer).', ['n' => $i + 1]);
            }
            $answers[] = ['question' => $q['question'], 'answer' => mb_substr($answer, 0, 2000)];
        }
        if ($errors) {
            return back()->withInput()->withErrors($errors);
        }

        $query->messages()->create(['role' => 'user', 'user_id' => $request->user()->id, 'body' => ['answers' => $answers]]);
        $query->update(['status' => 'thinking']);
        ReadQuery::dispatch($query);

        return redirect()->route('queries.show', $query);
    }

    /** More detail from the user while the query is still open (also after an error); Claude reads it again. */
    public function detail(Request $request, Query $query): RedirectResponse
    {
        $this->authorizeOwner($request, $query);
        abort_unless(in_array($query->status, ['needs_answer', 'awaiting_approval', 'error'], true), 409, __('This query is closed.'));
        $text = $request->validate(['text' => ['required', 'string', 'min:3', 'max:5000']])['text'];

        $query->messages()->create(['role' => 'user', 'user_id' => $request->user()->id, 'body' => ['text' => $text]]);
        $query->update(['status' => 'thinking']);
        ReadQuery::dispatch($query);

        return redirect()->route('queries.show', $query);
    }

    /** Read it again after an error. */
    public function retry(Request $request, Query $query): RedirectResponse
    {
        $this->authorizeOwner($request, $query);
        abort_unless($query->status === 'error', 409);
        $query->update(['status' => 'thinking']);
        ReadQuery::dispatch($query);

        return redirect()->route('queries.show', $query);
    }

    /** The director: approve (to be worked on), not take up, or mark done — with a note for the user. */
    public function decide(Request $request, Query $query): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403, __('Only the director approves queries.'));
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected,done'], 'note' => ['nullable', 'string', 'max:2000']]);
        abort_if($data['decision'] === 'done' && $query->status !== 'approved', 409, __('Approve the query before marking it done.'));
        abort_if(in_array($data['decision'], ['approved', 'rejected'], true) && ! in_array($query->status, ['awaiting_approval', 'needs_answer', 'error'], true), 409);

        $query->update(['status' => $data['decision'], 'note' => $data['note'] ?? $query->note, 'decided_by' => $request->user()->id, 'decided_at' => now()]
            + ($data['decision'] === 'done' ? ['done_at' => now()] : []));
        $label = ['approved' => 'Approved', 'rejected' => 'Not taken up', 'done' => 'Done'][$data['decision']];
        $query->messages()->create(['role' => 'note', 'user_id' => $request->user()->id, 'body' => ['text' => trim($label.'. '.($data['note'] ?? ''))]]);
        Activity::record('updated', description: __('Query :where: :decision', ['where' => $query->location(), 'decision' => $label]));

        return redirect()->route('queries.show', $query)->with('status', __('Query :decision.', ['decision' => mb_strtolower($label)]));
    }

    private function authorizeView(Request $request, Query $query): void
    {
        abort_unless($request->user()->isAdmin() || $query->user_id === $request->user()->id, 404);
    }

    /** Answering, adding detail and retrying are for the one who asked (and the director). */
    private function authorizeOwner(Request $request, Query $query): void
    {
        abort_unless($query->user_id === $request->user()->id || $request->user()->isDirector(), 403);
    }
}

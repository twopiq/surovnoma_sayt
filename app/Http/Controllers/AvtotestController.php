<?php

namespace App\Http\Controllers;

use App\Support\AvtotestBank;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** "Avtotest" bo'limi. Urinish holati faqat sessiyada saqlanadi. */
class AvtotestController extends Controller
{
    private const SESSION = 'avtotest';

    public function __construct(private AvtotestBank $bank) {}

    public function index(Request $request): View
    {
        $questions = $this->bank->all();

        return view('avtotest.index', [
            'count' => $questions->count(),
            'tickets' => $questions->pluck('ticket')->unique()->sort()->values(),
            'topics' => $questions->groupBy('topic.uz')->map(fn ($group): array => [
                'name' => AvtotestBank::text($group->first()['topic']),
                'first' => $group->first()['id'],
                'count' => $group->count(),
            ])->values(),
            'running' => $request->session()->has(self::SESSION),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:exam,ticket,topic'],
            'value' => ['nullable', 'string', 'max:100'],
        ]);
        $questions = $this->bank->all();
        $value = $data['value'] ?? '';

        $ids = match ($data['mode']) {
            'exam' => $questions->keys()->shuffle()->take(AvtotestBank::EXAM_QUESTIONS),
            'ticket' => $questions->filter(fn (array $q): bool => (string) $q['ticket'] === $value)->keys(),
            // Mavzu uning birinchi savoli id'si bilan tanlanadi (nomida apostrof va tarjima bor).
            'topic' => $questions->where('topic.uz', $questions->get($value)['topic']['uz'] ?? null)->keys(),
        };

        abort_if($ids->isEmpty(), 404);

        $request->session()->put(self::SESSION, [
            'mode' => $data['mode'],
            'ids' => $ids->values()->all(),
            'answers' => [],
            'started' => now()->timestamp,
        ]);

        return redirect()->route('avtotest.attempt');
    }

    public function attempt(Request $request): View|RedirectResponse
    {
        $state = $this->state($request);
        if (! $state) {
            return redirect()->route('avtotest.index');
        }

        $total = count($state['ids']);
        $number = max(1, min($total, $request->integer('q') ?: $this->firstUnanswered($state)));

        if ($this->finished($state)) {
            // Mashqda oxirgi javobning izohini ko'rib bo'lgach natijaga o'tiladi.
            if ($state['mode'] === 'exam' || ! $request->has('q')) {
                return redirect()->route('avtotest.result');
            }
        }

        $id = $state['ids'][$number - 1];
        $question = $this->bank->all()->get($id);
        abort_unless($question, 404);
        $chosen = $state['answers'][$id] ?? null;

        return view('avtotest.attempt', [
            'state' => $state,
            'question' => $question,
            'number' => $number,
            'total' => $total,
            'chosen' => $chosen,
            // Imtihonda izoh va to'g'ri javob ko'rsatilmaydi.
            'reveal' => $state['mode'] !== 'exam' && $chosen !== null,
            'finished' => $this->finished($state),
            'secondsLeft' => $state['mode'] === 'exam' ? max(0, $this->deadline($state) - now()->timestamp) : null,
        ]);
    }

    public function answer(Request $request): RedirectResponse
    {
        $data = $request->validate(['q' => ['required', 'integer', 'min:1'], 'choice' => ['required', 'integer', 'min:0']]);
        $state = $this->state($request);
        $id = $state['ids'][$data['q'] - 1] ?? null;
        abort_unless($id, 404);

        if (! $this->finished($state) && ! isset($state['answers'][$id])
            && isset($this->bank->all()->get($id)['choices'][$data['choice']])) {
            $state['answers'][$id] = (int) $data['choice'];
            $request->session()->put(self::SESSION, $state);
        }

        return redirect()->route('avtotest.attempt', $state['mode'] === 'exam' ? [] : ['q' => $data['q']]);
    }

    public function result(Request $request): View|RedirectResponse
    {
        $state = $this->state($request);
        if (! $state) {
            return redirect()->route('avtotest.index');
        }
        if (! $this->finished($state)) {
            return redirect()->route('avtotest.attempt');
        }

        $items = collect($state['ids'])->map(function (string $id) use ($state): ?array {
            $question = $this->bank->all()->get($id);
            $chosen = $state['answers'][$id] ?? null;

            return $question ? [
                'question' => $question,
                'chosen' => $chosen,
                'right' => $chosen !== null && ! empty($question['choices'][$chosen]['correct']),
            ] : null;
        })->filter();

        $right = $items->where('right', true)->count();

        return view('avtotest.result', [
            'items' => $items,
            'right' => $right,
            'total' => $items->count(),
            'passed' => $state['mode'] === 'exam' ? AvtotestBank::passed($right, $items->count()) : null,
        ]);
    }

    /** Rasmlar ochiq papkada emas: faqat ruxsati bor akkaunt oladi. */
    public function image(string $name): BinaryFileResponse
    {
        $path = AvtotestBank::DIR.'/rasmlar/'.$name;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=86400']);
    }

    private function state(Request $request): ?array
    {
        return $request->session()->get(self::SESSION);
    }

    private function deadline(array $state): int
    {
        return $state['started'] + AvtotestBank::EXAM_MINUTES * 60;
    }

    private function finished(array $state): bool
    {
        return count($state['answers']) >= count($state['ids'])
            || ($state['mode'] === 'exam' && now()->timestamp >= $this->deadline($state));
    }

    private function firstUnanswered(array $state): int
    {
        foreach ($state['ids'] as $index => $id) {
            if (! isset($state['answers'][$id])) {
                return $index + 1;
            }
        }

        return 1;
    }
}

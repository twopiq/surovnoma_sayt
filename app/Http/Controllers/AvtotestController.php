<?php

namespace App\Http\Controllers;

use App\Support\AvtotestBank;
use App\Support\AvtotestStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** "Avtotest" bo'limi. Urinish holati sessiyada, natijalar AvtotestStats da. */
class AvtotestController extends Controller
{
    private const SESSION = 'avtotest';

    public function __construct(private AvtotestBank $bank, private AvtotestStats $stats) {}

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
            // Raqamlar rangi: mashqda to'g'ri/xato, imtihonda faqat "javob berilgan".
            'marks' => collect($state['answers'])->map(fn (int $choice, string $key): string => $state['mode'] === 'exam'
                ? 'done' : ($this->isRight($key, $choice) ? 'right' : 'wrong')),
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
            $this->stats->answer($request->user()->id, $id, $this->isRight($id, (int) $data['choice']));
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

        // Imtihon natijasi bir marta yoziladi (sahifa yangilansa takrorlanmaydi).
        if ($state['mode'] === 'exam' && empty($state['saved'])) {
            $this->stats->exam($request->user()->id, $right, $items->count());
            $request->session()->put(self::SESSION.'.saved', true);
        }

        return view('avtotest.result', [
            'items' => $items,
            'right' => $right,
            'total' => $items->count(),
            'passed' => $state['mode'] === 'exam' ? AvtotestBank::passed($right, $items->count()) : null,
        ]);
    }

    public function statistics(Request $request): View
    {
        $stats = $this->stats->get($request->user()->id);
        $questions = $this->bank->all();
        // Bazadan olib tashlangan savollar hisobga kirmaydi.
        $topics = collect($stats['questions'])
            ->filter(fn (array $counts, string $id): bool => $questions->has($id))
            ->map(fn (array $counts, string $id): array => ['topic' => $questions->get($id)['topic'], 'right' => $counts[0], 'wrong' => $counts[1]])
            ->groupBy('topic.uz')
            ->map(fn ($group): array => [
                'name' => AvtotestBank::text($group->first()['topic']),
                'right' => $group->sum('right'),
                'wrong' => $group->sum('wrong'),
            ])
            ->sortByDesc('wrong')->values();

        return view('avtotest.stats', [
            'topics' => $topics,
            'right' => $topics->sum('right'),
            'wrong' => $topics->sum('wrong'),
            'exams' => $stats['exams'],
        ]);
    }

    public function resetStatistics(Request $request): RedirectResponse
    {
        $this->stats->reset($request->user()->id);

        return redirect()->route('avtotest.stats');
    }

    /** Rasmlar ochiq papkada emas: faqat ruxsati bor akkaunt oladi. */
    public function image(string $name): BinaryFileResponse
    {
        $path = AvtotestBank::DIR.'/rasmlar/'.$name;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=86400']);
    }

    private function isRight(string $id, int $choice): bool
    {
        return ! empty($this->bank->all()->get($id)['choices'][$choice]['correct']);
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

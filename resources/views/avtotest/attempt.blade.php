@extends('avtotest.layout')

@section('content')
    @php($text = fn (?array $value): string => \App\Support\AvtotestBank::text($value))

    <div class="head">
        <b>{{ $number }} / {{ $total }}</b>
        @if ($secondsLeft !== null)
            <b id="timer" data-left="{{ $secondsLeft }}" data-result="{{ route('avtotest.result') }}">{{ sprintf('%02d:%02d', intdiv($secondsLeft, 60), $secondsLeft % 60) }}</b>
        @endif
    </div>

    <nav class="numbers">
        @foreach ($state['ids'] as $index => $id)
            <a href="{{ route('avtotest.attempt', ['q' => $index + 1]) }}" @class(['done' => isset($state['answers'][$id]), 'current' => $index + 1 === $number])>{{ $index + 1 }}</a>
        @endforeach
    </nav>

    <article class="card">
        <h2>{{ $text($question['text']) }}</h2>
        @if (! empty($question['image']))
            <img src="{{ route('avtotest.image', basename($question['image'])) }}" alt="">
        @endif

        <form method="post" action="{{ route('avtotest.answer') }}" class="list">
            @csrf
            <input type="hidden" name="q" value="{{ $number }}">
            @foreach ($question['choices'] as $index => $choice)
                <button name="choice" value="{{ $index }}" @disabled($chosen !== null) @class(['ok' => $reveal && ! empty($choice['correct']), 'bad' => $reveal && $chosen === $index && empty($choice['correct']), 'picked' => ! $reveal && $chosen === $index])>
                    <span>{{ $text($choice['text']) }}</span>
                </button>
            @endforeach
        </form>

        @if ($reveal)
            @if (empty($question['choices'][$chosen]['correct']) && $text($question['choices'][$chosen]['why_wrong'] ?? null) !== '')
                <p>{{ $text($question['choices'][$chosen]['why_wrong']) }}</p>
            @endif
            <p>{{ $text($question['explanation'] ?? null) }}</p>
            <p>
                @if ($finished)
                    <a class="btn-primary" href="{{ route('avtotest.result') }}">{{ __('Natijani ko\'rish') }}</a>
                @else
                    <a class="btn-primary" href="{{ route('avtotest.attempt') }}">{{ __('Keyingi savol') }}</a>
                @endif
            </p>
        @endif
    </article>

    @if ($secondsLeft !== null)
        <script>
            (() => {
                const el = document.getElementById('timer');
                const end = Date.now() + el.dataset.left * 1000;
                setInterval(() => {
                    const left = Math.max(0, Math.round((end - Date.now()) / 1000));
                    el.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
                    if (left === 0) location.href = el.dataset.result;
                }, 1000);
            })();
        </script>
    @endif
@endsection

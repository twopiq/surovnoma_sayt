@extends('avtotest.layout')

@section('content')
    <div class="card">
        <h1>{{ __('Statistika') }}</h1>
        @if ($right + $wrong === 0 && $exams === [])
            <p class="muted">{{ __('Hali natija yo\'q.') }}</p>
        @else
            <p>{{ __('Javoblar: :total ta. To\'g\'ri: :right, xato: :wrong (:percent%).', ['total' => $right + $wrong, 'right' => $right, 'wrong' => $wrong, 'percent' => $right + $wrong ? round(100 * $right / ($right + $wrong)) : 0]) }}</p>
        @endif
    </div>

    @if ($topics->isNotEmpty())
        <h2>{{ __('Mavzular') }}</h2>
        <div class="list">
            @foreach ($topics as $topic)
                <p class="answer"><span>{{ $topic['name'] }}</span><span><span class="good">{{ $topic['right'] }}</span> / <span class="poor">{{ $topic['wrong'] }}</span></span></p>
            @endforeach
        </div>
    @endif

    @if ($exams !== [])
        <h2>{{ __('Imtihonlar') }}</h2>
        <div class="list">
            @foreach ($exams as $exam)
                <p @class(['answer', 'ok' => $exam['passed'], 'bad' => ! $exam['passed']])>
                    <span>{{ \Illuminate\Support\Carbon::createFromTimestamp($exam['at'], config('app.timezone'))->format('d.m.Y H:i') }}</span>
                    <span>{{ $exam['right'] }} / {{ $exam['total'] }}</span>
                </p>
            @endforeach
        </div>
    @endif

    @if ($right + $wrong > 0 || $exams !== [])
        <form method="post" action="{{ route('avtotest.stats.reset') }}" onsubmit="return confirm(@js(__('Statistika butunlay o\'chiriladi. Davom etasizmi?')))">
            @csrf
            @method('DELETE')
            <p><button class="btn-danger">{{ __('Statistikani nollash') }}</button></p>
        </form>
    @endif
@endsection

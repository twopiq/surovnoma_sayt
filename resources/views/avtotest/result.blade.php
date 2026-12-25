@extends('avtotest.layout')

@section('content')
    @php($text = fn (?array $value): string => \App\Support\AvtotestBank::text($value))

    <div class="card">
        <h1>{{ $right }} / {{ $total }}</h1>
        @if ($passed !== null)
            <p>{{ $passed ? __('Imtihondan o\'tdingiz.') : __('Imtihondan o\'tmadingiz.') }}</p>
        @endif
        <p><a class="btn-primary" href="{{ route('avtotest.index') }}">{{ __('Bosh sahifa') }}</a></p>
    </div>

    @foreach ($items->where('right', false) as $item)
        <article class="card">
            <h2>{{ $text($item['question']['text']) }}</h2>
            @if (! empty($item['question']['image']))
                <img src="{{ route('avtotest.image', basename($item['question']['image'])) }}" alt="">
            @endif
            @if ($item['chosen'] !== null)
                <p class="answer bad">{{ $text($item['question']['choices'][$item['chosen']]['text']) }}</p>
                <p>{{ $text($item['question']['choices'][$item['chosen']]['why_wrong'] ?? null) }}</p>
            @else
                <p class="muted">{{ __('Javob berilmagan.') }}</p>
            @endif
            @foreach ($item['question']['choices'] as $choice)
                @if (! empty($choice['correct']))
                    <p class="answer ok">{{ $text($choice['text']) }}</p>
                @endif
            @endforeach
            <p>{{ $text($item['question']['explanation'] ?? null) }}</p>
        </article>
    @endforeach
@endsection

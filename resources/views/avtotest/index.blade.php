@extends('avtotest.layout')

@section('content')
    @if ($count === 0)
        <p class="card">{{ __('Savollar bazasi hali yuklanmagan.') }}</p>
    @else
        <form method="post" action="{{ route('avtotest.start') }}" class="card">
            @csrf
            <input type="hidden" name="mode" value="exam">
            <h1>{{ __('Imtihon') }}</h1>
            <p class="muted">{{ __(':count ta savol, :minutes daqiqa, kamida :pass tasi to\'g\'ri bo\'lishi kerak.', ['count' => \App\Support\AvtotestBank::EXAM_QUESTIONS, 'minutes' => \App\Support\AvtotestBank::EXAM_MINUTES, 'pass' => \App\Support\AvtotestBank::EXAM_QUESTIONS - \App\Support\AvtotestBank::EXAM_MAX_MISTAKES]) }}</p>
            <button class="btn-primary">{{ __('Imtihonni boshlash') }}</button>
            @if ($running)
                <a href="{{ route('avtotest.attempt') }}">{{ __('Davom ettirish') }}</a>
            @endif
        </form>

        <h2>{{ __('Biletlar') }}</h2>
        <form method="post" action="{{ route('avtotest.start') }}" class="tickets">
            @csrf
            <input type="hidden" name="mode" value="ticket">
            @foreach ($tickets as $ticket)
                <button name="value" value="{{ $ticket }}">{{ $ticket }}</button>
            @endforeach
        </form>

        <h2>{{ __('Mavzular') }}</h2>
        <form method="post" action="{{ route('avtotest.start') }}" class="list">
            @csrf
            <input type="hidden" name="mode" value="topic">
            @foreach ($topics as $topic)
                <button name="value" value="{{ $topic['first'] }}"><span>{{ $topic['name'] }}</span><span class="muted">{{ $topic['count'] }}</span></button>
            @endforeach
        </form>
    @endif
@endsection

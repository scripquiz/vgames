<section class="card p-5">
    <h2 class="text-lg font-bold text-slate-900">Answer sheet</h2>
    <ol class="mt-4 space-y-4 text-sm">
        @foreach ($quiz->questions as $question)
            <li>
                <p class="font-medium text-slate-900">{{ $loop->iteration }}. {{ $question->question }}</p>
                <p class="mt-0.5 font-semibold text-emerald-700">{{ $question->type === \App\Models\QuizQuestion::TRUE_FALSE ? ($question->answer === true ? 'சரி' : 'தவறு') : $question->answerText() }}</p>
                @if ($question->reference)
                    <p class="text-xs text-slate-500">{{ $question->reference }}</p>
                @endif
                @if ($question->explanation)
                    <p class="mt-0.5 text-slate-600">{{ $question->explanation }}</p>
                @endif
            </li>
        @endforeach
    </ol>
</section>

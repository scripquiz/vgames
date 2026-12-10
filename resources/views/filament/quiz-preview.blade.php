@php
    use App\Models\QuizQuestion;
@endphp

<div class="space-y-4 text-sm">
    @if ($errors === [])
        <p class="font-semibold text-success-600">Ready to activate: 10 valid questions.</p>
    @else
        <div class="rounded-lg bg-danger-50 p-3 text-danger-700 dark:bg-danger-950 dark:text-danger-400">
            <p class="font-semibold">Not ready to activate:</p>
            <ul class="list-disc pl-5">
                @foreach ($errors as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <ol class="space-y-3">
        @foreach ($questions as $question)
            <li class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                <p class="font-medium">{{ $loop->iteration }}. {{ $question->question }}</p>
                <p class="text-xs text-gray-500">
                    {{ QuizQuestion::TYPES[$question->type] ?? $question->type }} · weight {{ $question->points_weight + 0 }}
                </p>
                @if ($question->options)
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($question->options as $option)
                            <li>{{ $option }}</li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-1"><span class="font-semibold">Answer:</span> {{ $question->answerText() }}</p>
            </li>
        @endforeach
    </ol>
</div>

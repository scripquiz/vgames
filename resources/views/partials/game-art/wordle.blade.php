@php
    // Three guesses at FAITH and an empty fourth row: c correct, p present, a absent, e empty.
    $wordleArtRows = [
        ['PEACE', 'aapaa'],
        ['SAINT', 'accap'],
        ['FAITH', 'ccccc'],
        ['     ', 'eeeee'],
    ];
@endphp
@foreach ($wordleArtRows as $rowIndex => [$letters, $marks])
    @foreach (str_split($marks) as $col => $mark)
        @php($x = 90 + $col * 29)
        @php($y = 10 + $rowIndex * 29)
        @if ($mark === 'c')
            <rect x="{{ $x }}" y="{{ $y }}" width="24" height="24" rx="4" fill="var(--i)"></rect>
        @elseif ($mark === 'p')
            <rect x="{{ $x + 1 }}" y="{{ $y + 1 }}" width="22" height="22" rx="4" fill="var(--t)" stroke="var(--i)" stroke-width="2"></rect>
        @else
            <rect x="{{ $x + 1 }}" y="{{ $y + 1 }}" width="22" height="22" rx="4" fill="var(--sf)" stroke="var(--i)" stroke-width="2" stroke-opacity="{{ $mark === 'e' ? '.25' : '.4' }}"></rect>
        @endif
        @if (trim($letters[$col]) !== '')
            <text x="{{ $x + 12 }}" y="{{ $y + 17 }}" text-anchor="middle" font-size="13" font-weight="700" fill="{{ $mark === 'c' ? 'var(--t)' : 'var(--i)' }}" @if ($mark === 'a') fill-opacity=".55" @endif>{{ $letters[$col] }}</text>
        @endif
    @endforeach
@endforeach

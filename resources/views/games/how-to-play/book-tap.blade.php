<p>
    Books of the Bible appear on the screen. A banner at the top tells you which testament to tap, and it
    <strong>changes every 30 seconds</strong>, so keep an eye on it.
</p>
<p>
    <strong>Tap</strong> each book that belongs to the testament in the banner before it fades away.
    Leave the other books alone.
</p>

<h3 class="font-bold text-slate-900">Scoring</h3>
<ul class="list-disc space-y-1 pl-5">
    <li>A correct tap scores <strong>10 points</strong>.</li>
    <li>
        Correct taps in a row build a <strong>streak</strong>. Each one earns <strong>+2 bonus points</strong>
        for every correct tap already in the streak, up to <strong>+20</strong>.
    </li>
    <li>Tap a book within <strong>1 second</strong> of it appearing for <strong>+3</strong>.</li>
    <li>The first correct tap after the banner changes earns <strong>+5</strong>.</li>
    <li>Tapping the wrong testament costs <strong>10 points</strong> and ends your streak.</li>
    <li>A book you should have tapped that fades away costs <strong>5 points</strong> and ends your streak.</li>
    <li>Books you should leave alone cost nothing when they fade. Your score never goes below zero.</li>
</ul>
<p class="text-slate-500">
    You have {{ intdiv((int) ($game->config['time_limit'] ?? 180), 60) }} minutes. The books come faster as you go.
</p>

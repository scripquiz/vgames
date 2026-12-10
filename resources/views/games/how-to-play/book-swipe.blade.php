<p>
    Books of the Bible appear one at a time. Swipe each book to the side it belongs to before it fades away.
</p>
<p>
    <strong>To swipe,</strong> press a book and drag it
    <strong>left for the Old Testament</strong> or <strong>right for the New Testament</strong>, then let go.
</p>

<h3 class="font-bold text-slate-900">Scoring</h3>
<ul class="list-disc space-y-1 pl-5">
    <li>A correct swipe scores <strong>10 points</strong>.</li>
    <li>
        Correct swipes in a row build a <strong>streak</strong>. Each one earns <strong>+2 bonus points</strong>
        for every correct swipe already in the streak, up to <strong>+20</strong>.
    </li>
    <li>A wrong swipe costs <strong>10 points</strong> and ends your streak.</li>
    <li>A book that fades away before you swipe it costs <strong>2 points</strong> and ends your streak.</li>
    <li>Your score never goes below zero.</li>
</ul>
<p class="text-slate-500">
    You have {{ intdiv((int) ($game->config['time_limit'] ?? 180), 60) }} minutes. The books come faster as you go.
</p>

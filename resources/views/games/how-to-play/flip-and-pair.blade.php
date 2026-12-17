<p>
    Flip the cards and find all 12 matching pairs of disciples before the clock runs out.
    Each time you match a pair, the disciple's name pops up.
</p>
<p>
    <strong>To play,</strong> tap a card to flip it, then tap a second card. If they match, they stay face up.
    If not, they flip back, so try to remember where each one is.
</p>

<h3 class="font-bold text-slate-900">Scoring</h3>
<ul class="list-disc space-y-1 pl-5">
    <li>Every pair you find scores <strong>100 points</strong>.</li>
    <li>Match pairs back to back for a <strong>combo bonus</strong>: +25, then +50, then +75 and so on. A miss resets it.</li>
    <li>Find all 12 pairs and every second left on the clock is <strong>+2 bonus points</strong>.</li>
    <li>Find all 12 pairs and you also get <strong>10 points for each of 20 attempts you did not use</strong>, so fewer misses score more.</li>
    <li>One hidden pair is <strong>golden</strong>. Match it for a bonus of <strong>125 to 412 points</strong>: it pays more the longer your streak and the fewer attempts you have made. It is a different pair every round.</li>
</ul>
<p class="text-slate-500">
    You have {{ intdiv((int) ($game->config['time_limit'] ?? 300), 60) }} minutes. The time and accuracy bonuses only count if you find every pair.
</p>

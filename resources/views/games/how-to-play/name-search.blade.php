<p>
    Find the 10 hidden Bible names in the grid before the clock runs out.
    Names can run in any direction: across, down, diagonally or backwards.
</p>
<p>
    <strong>To find a name,</strong> press the first letter and drag to the last letter, then let go.
</p>

<h3 class="font-bold text-slate-900">Scoring</h3>
<ul class="list-disc space-y-1 pl-5">
    <li>Every name scores <strong>10 points per letter</strong>, so longer names are worth more.</li>
    <li><strong>JESUS</strong> and <strong>CHRIST</strong> are worth <strong>100 points</strong> each.</li>
    <li>Find all the names and every second left on the clock is <strong>+1 bonus point</strong>.</li>
    <li>
        Tap the <strong>light bulb</strong> icon above the grid for a hint.
        The first hint is <strong>free</strong>. Each hint after that costs <strong>50 points</strong>.
    </li>
</ul>
<p class="text-slate-500">
    You have {{ intdiv((int) ($game->config['time_limit'] ?? 300), 60) }} minutes. The time bonus only counts if you find every name.
</p>

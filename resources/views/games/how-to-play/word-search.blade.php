<p>
    Find every hidden word in the grid before the clock runs out.
    Words can run in any direction: across, down, diagonally or backwards.
</p>
<p>
    <strong>To find a word,</strong> press the first letter and drag to the last letter, then let go.
</p>

<h3 class="font-bold text-slate-900">Scoring</h3>
<ul class="list-disc space-y-1 pl-5">
    <li>Every word you find scores <strong>50 points</strong>.</li>
    <li>
        Find it quickly for a <strong>speed bonus of up to 50 points</strong>.
        The bonus drops by 2 points for every second since your previous find.
    </li>
    <li>Find all the words and you also earn <strong>1 point for every 2 seconds left</strong> on the clock.</li>
</ul>
<p class="text-slate-500">
    You have {{ intdiv((int) ($game->config['time_limit'] ?? 300), 60) }} minutes. The time bonus only counts if you find every word.
</p>

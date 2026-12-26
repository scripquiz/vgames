<p>
    Slide the tiles to rebuild the picture on a 4×4 board before the clock runs out.
    Everyone in a round gets the same picture, shuffled the same way.
</p>
<p>
    <strong>To play,</strong> tap or swipe a tile in line with the empty space to slide it there. You can push a whole
    row or column at once, or use the arrow keys. A tile glows when it is in its right place.
    Hold <strong>Peek</strong> to see the finished picture.
</p>

<h3 class="font-bold text-slate-900">Scoring</h3>
<ul class="list-disc space-y-1 pl-5">
    <li>Finish the picture to score <strong>800 points</strong>.</li>
    <li>Use few moves for a bonus of up to <strong>400 points</strong>. Every tile you shift counts as one move.</li>
    <li>Every second left on the clock when you finish is <strong>+1 bonus point</strong>.</li>
    <li>Your first three peeks are free. Each one after that costs <strong>25 points</strong>.</li>
    <li>Showing the tile numbers costs <strong>200 points</strong>, once, and turns Peek off for the rest of the game.</li>
    <li>If time runs out, you still earn <strong>10 points for each tile you brought home</strong>.</li>
</ul>
<p class="text-slate-500">
    You have {{ intdiv((int) ($game->config['time_limit'] ?? 600), 60) }} minutes.
    Practice lets you try 3×3, 4×4 or 5×5 boards any time it is open.
</p>

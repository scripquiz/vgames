<p>
    Each question shows <strong>four books of the Bible</strong> in a jumbled list. Put them in the order
    they appear in the Bible, with the first book at the top.
</p>
<p>
    Hold and <strong>drag</strong> a book into place (on a keyboard, focus a book and use the arrow keys), then press
    <strong>Submit</strong>. If you are not sure, press <strong>Skip</strong>. After a wrong answer you see
    the correct order before the next question.
</p>

<h3 class="font-bold text-slate-900">Scoring</h3>
<ul class="list-disc space-y-1 pl-5">
    <li>A correct order scores <strong>50 points</strong>, plus <strong>1 point</strong> for every whole second left.</li>
    <li>A wrong order, a skip or running out of time scores <strong>0</strong>. Nothing is taken away.</li>
    <li>There are <strong>10 questions</strong>, so the most you can score is {{ 10 * (50 + (int) ($game->config['time_limit'] ?? 30)) }}.</li>
</ul>
<p class="text-slate-500">
    You have {{ (int) ($game->config['time_limit'] ?? 30) }} seconds for each question.
</p>

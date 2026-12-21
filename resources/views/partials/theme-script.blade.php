{{-- Runs before the page is painted, so a dark page never flashes light. The header button in app.js saves the choice. --}}
<script>
    (function () {
        var choice = null;
        try { choice = localStorage.getItem('vgames-theme'); } catch (error) {}
        var isDark = choice ? choice === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
        document.querySelector('meta[name="theme-color"]').content = isDark ? '#101614' : '#f8f7f4';
    })();
</script>

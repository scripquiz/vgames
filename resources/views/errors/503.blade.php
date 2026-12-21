<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Back soon · Viviliam Games</title>
    <meta name="theme-color" content="#f8f7f4">
    <link rel="icon" href="/favicon.ico?v=6" sizes="48x48">
    <link rel="icon" href="/favicon.png?v=6" type="image/png" sizes="96x96">
    @include('partials.theme-script')
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 1.5rem;
            background: #f8f7f4;
            color: #0f172a;
            font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
            font-size: 1.125rem;
            text-align: center;
        }
        main { max-width: 28rem; }
        img { width: 4rem; height: 4rem; border-radius: 1rem; box-shadow: 0 1px 3px rgb(0 0 0 / .15); }
        h1 { margin: 1.25rem 0 .5rem; font-family: 'Bricolage Grotesque', ui-sans-serif, system-ui, sans-serif; font-size: 2rem; }
        p { margin: 0; color: #475569; line-height: 1.6; }
        [data-theme='dark'] { color-scheme: dark; }
        [data-theme='dark'] body { background: #101614; color: #eef3f0; }
        [data-theme='dark'] p { color: #aab7b1; }
    </style>
</head>
<body>
    <main>
        <img src="/images/vlogo-favicon.png" alt="">
        <h1>We'll be right back</h1>
        @if (! empty($message))
            <p>{!! nl2br(e($message)) !!}</p>
        @else
            <p>Viviliam Games is down for a little maintenance. Please check back in a few minutes.</p>
        @endif
    </main>
</body>
</html>

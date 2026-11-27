<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Save recovery codes — BAMStay</title>
    <link rel="stylesheet" href="/assets/css/login.css?v={{ filemtime(base_path('assets/css/login.css')) }}">
</head>
<body>
    <main class="portal-login">
        <section class="portal-login__panel" aria-labelledby="recovery-title">
            <div class="portal-login__content">
                <h1 id="recovery-title" class="portal-login__title">{{ $heading }}</h1>
                <p class="portal-login__lead">{{ $description }}</p>
                <ul aria-label="One-time recovery codes">
                    @foreach ($codes as $code)
                        <li><code>{{ $code }}</code></li>
                    @endforeach
                </ul>
                <form class="portal-login__form" method="post" action="{{ $postAction }}">
                    <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">
                    <button class="portal-login__submit" type="submit">I saved these codes</button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>

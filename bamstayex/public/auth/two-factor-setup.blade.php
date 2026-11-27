<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Set up two-factor authentication — BAMStay</title>
    <link rel="stylesheet" href="/assets/css/login.css?v={{ filemtime(base_path('assets/css/login.css')) }}">
</head>
<body>
    <main class="portal-login">
        <section class="portal-login__panel" aria-labelledby="two-factor-title">
            <div class="portal-login__content">
                <h1 id="two-factor-title" class="portal-login__title">{{ $heading }}</h1>
                <p class="portal-login__lead">{{ $description }}</p>
                <ol>
                    <li>Open an authenticator app and add a new account.</li>
                    <li>Enter the setup key below, or open it on a device with an authenticator app.</li>
                    <li>Enter the current six-digit code to confirm setup.</li>
                </ol>
                <p><a href="{{ $provisioningUri }}">Open in authenticator app</a></p>
                <p><strong>Setup key</strong><br><code>{{ $secret }}</code></p>
                <form class="portal-login__form" method="post" action="{{ $postAction }}">
                    <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">
                    <div class="portal-login__field">
                        <label for="two-factor-code">Authenticator code</label>
                        <input id="two-factor-code" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                    </div>
                    @if ($error !== '')
                        <p class="portal-login__error" role="alert">{{ $error }}</p>
                    @endif
                    <button class="portal-login__submit" type="submit">Verify and continue</button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>

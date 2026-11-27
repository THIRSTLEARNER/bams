<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Two-factor authentication — BAMStay</title>
    <link rel="stylesheet" href="/assets/css/login.css?v={{ filemtime(base_path('assets/css/login.css')) }}">
</head>
<body>
    <main class="portal-login">
        <section class="portal-login__panel" aria-labelledby="two-factor-title">
            <div class="portal-login__content">
                <h1 id="two-factor-title" class="portal-login__title">Two-factor authentication</h1>
                <p class="portal-login__lead">
                    @if ($enabled)
                        Two-factor authentication is enabled for your tenant account.
                    @else
                        Add an authenticator code as an extra sign-in step. This is optional for tenants.
                    @endif
                </p>
                @if ($error !== '')
                    <p class="portal-login__error" role="alert">{{ $error }}</p>
                @endif
                @if ($enabled)
                    <form class="portal-login__form" method="post" action="/tenant/two-factor/disable">
                        <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">
                        <div class="portal-login__field">
                            <label for="disable-password">Current password</label>
                            <input id="disable-password" type="password" name="password" autocomplete="current-password" required>
                        </div>
                        <div class="portal-login__field">
                            <label for="disable-code">Authenticator or recovery code</label>
                            <input id="disable-code" type="text" name="code" autocomplete="one-time-code" maxlength="32" required>
                        </div>
                        <button class="portal-login__submit" type="submit">Turn off two-factor authentication</button>
                    </form>
                @elseif ($enrollment)
                    <ol>
                        <li>Add this account to your authenticator app.</li>
                        <li>Use the setup key below if you cannot scan a QR code.</li>
                        <li>Confirm setup with your password and a six-digit code.</li>
                    </ol>
                    <p><a href="{{ $provisioningUri }}">Open in authenticator app</a></p>
                    <p><strong>Setup key</strong><br><code>{{ $enrollment['secret'] }}</code></p>
                    <form class="portal-login__form" method="post" action="/tenant/two-factor/enable">
                        <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">
                        <div class="portal-login__field">
                            <label for="enable-password">Current password</label>
                            <input id="enable-password" type="password" name="password" autocomplete="current-password" required>
                        </div>
                        <div class="portal-login__field">
                            <label for="enable-code">Authenticator code</label>
                            <input id="enable-code" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                        </div>
                        <button class="portal-login__submit" type="submit">Enable two-factor authentication</button>
                    </form>
                @else
                    <form class="portal-login__form" method="post" action="/tenant/two-factor/start">
                        <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">
                        <div class="portal-login__field">
                            <label for="enroll-password">Current password</label>
                            <input id="enroll-password" type="password" name="password" autocomplete="current-password" required>
                        </div>
                        <button class="portal-login__submit" type="submit">Set up authenticator</button>
                    </form>
                @endif
                <p class="portal-login__foot"><a href="/dashboard.php">Return to dashboard</a></p>
            </div>
        </section>
    </main>
    <script src="/assets/js/password-toggle.js?v={{ filemtime(base_path('assets/js/password-toggle.js')) }}" defer></script>
</body>
</html>

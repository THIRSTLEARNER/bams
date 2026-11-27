<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/security.php';
bamstay_start_session();

// The link-based reset was retired in favour of an 8-digit code emailed to the tenant,
// typed in on the forgot password page. Old emailed links land here.
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Reset your password — BAMStay</title>
    <style>
        body {
            margin: 0; min-height: 100vh; display: grid; place-items: center;
            background: #fbf7f8; color: #2b121b;
            font: 15px/1.6 "Poppins", Arial, sans-serif; padding: 24px;
        }
        .card {
            max-width: 420px; padding: 28px; border-radius: 16px;
            background: #fff; border: 1px solid #e8dade;
            box-shadow: 0 18px 50px -24px rgb(118 24 57 / 25%);
            text-align: center;
        }
        h1 { margin: 0 0 12px; font: 600 22px "Playfair Display", Georgia, serif; color: #761839; }
        p { margin: 0 0 18px; color: #6f6368; font-size: 13px; }
        a {
            display: inline-flex; align-items: center; justify-content: center;
            min-height: 44px; padding: 0 22px; border-radius: 999px; text-decoration: none;
            background: #761839; color: #fff; font-size: 13px; font-weight: 600;
        }
    </style>
</head>
<body>
    <main class="card">
        <h1>Reset your password</h1>
        <p>Password resets now use a one-time 8-digit code sent to your registered email. Enter it on the forgot password page — no emailed link is needed.</p>
        <a href="forgot_password.php">Request a reset code</a>
    </main>
</body>
</html>

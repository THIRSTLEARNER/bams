<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/notifications.php';
bamstay_start_session();

// Session keys: fp_hint (prefill email), fp_show_code (show the code entry),
// fp_attempts (wrong-code counter), fp_reset (password-stage holder after a valid code).
$fpEmail = is_string($_SESSION['fp_hint'] ?? null) ? $_SESSION['fp_hint'] : '';
$fpAttempts = is_int($_SESSION['fp_attempts'] ?? null) ? $_SESSION['fp_attempts'] : 0;
$message = '';
$error = '';
$complete = false;
if (is_array($_SESSION['fp_reset'] ?? null) && ($_SESSION['fp_reset']['rule'] ?? '') === 'password') {
    $stage = 'password';
} elseif ($fpEmail !== '' || !empty($_SESSION['fp_show_code'])) {
    $stage = 'code';
} else {
    $stage = 'email';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'email';
    if (!is_string($token) || !hash_equals(bamstay_csrf_token(), $token)) {
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($action === 'restart') {
        unset($_SESSION['fp_reset'], $_SESSION['fp_hint'], $_SESSION['fp_attempts'], $_SESSION['fp_show_code']);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $stage = 'email';
        $fpEmail = '';
        $fpAttempts = 0;
    } elseif ($action === 'email') {
        $emailInput = $_POST['email'] ?? '';
        $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $error = 'Enter a valid email address.';
        } else {
            try {
                $pdo = bamstay_database();
                $tenantQuery = $pdo->prepare(
                    "SELECT id, full_name, email FROM tenants WHERE email = :email AND status = 'active' LIMIT 1"
                );
                $tenantQuery->execute([':email' => $email]);
                $tenant = $tenantQuery->fetch();
                $sent = false;
                if ($tenant !== false) {
                    $recentTokens = $pdo->prepare(
                        'SELECT COUNT(*) FROM tenant_password_reset_tokens
                         WHERE tenant_id = :tenant_id AND created_at >= :recent_after'
                    );
                    $recentTokens->execute([
                        ':tenant_id' => $tenant['id'],
                        ':recent_after' => gmdate('Y-m-d H:i:s', time() - 3600),
                    ]);
                    if ((int) $recentTokens->fetchColumn() < 3) {
                        $resetCode = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
                        $insert = $pdo->prepare(
                            'INSERT INTO tenant_password_reset_tokens (tenant_id, token_hash, expires_at, created_at)
                             VALUES (:tenant_id, :token_hash, :expires_at, :created_at)'
                        );
                        $insert->execute([
                            ':tenant_id' => $tenant['id'],
                            ':token_hash' => hash('sha256', $resetCode),
                            ':expires_at' => gmdate('Y-m-d H:i:s', time() + 900),
                            ':created_at' => gmdate('Y-m-d H:i:s'),
                        ]);
                        if (bamstay_send_password_reset_code((string) $tenant['email'], (string) $tenant['full_name'], $resetCode)) {
                            $_SESSION['fp_hint'] = $email;
                            $_SESSION['fp_attempts'] = 0;
                            $_SESSION['fp_show_code'] = true;
                            unset($_SESSION['fp_reset']);
                            $sent = true;
                            $stage = 'code';
                            $fpEmail = $email;
                            $fpAttempts = 0;
                        } else {
                            $invalidate = $pdo->prepare(
                                'UPDATE tenant_password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE token_hash = :token_hash'
                            );
                            $invalidate->execute([':token_hash' => hash('sha256', $resetCode)]);
                            $error = 'The reset code could not be sent right now. Please try again later.';
                        }
                    }
                }
                if ($stage === 'email' && $error === '') {
                    $message = 'If an active BAMStay tenant account matches that email address, a reset code will be sent. Check your inbox and spam folder.';
                }
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            } catch (Throwable $exception) {
                error_log('BAMStay password reset request failed: ' . $exception->getMessage());
                $error = 'The password reset request could not be processed. Please try again later.';
            }
        }
    } elseif ($action === 'code') {
        $codeInput = $_POST['code'] ?? '';
        $codeFallback = $_POST['code_fallback'] ?? '';
        if (!is_string($codeInput) || $codeInput === '') {
            $codeInput = is_string($codeFallback) ? $codeFallback : '';
        }
        $code = is_string($codeInput) ? preg_replace('/\s+/', '', $codeInput) : '';
        $emailInput = $_POST['email'] ?? '';
        $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
        $fpEmail = $email !== '' ? $email : $fpEmail;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $error = 'Enter the email address the reset code was sent to.';
        } elseif (preg_match('/^[0-9]{4}$/D', $code) !== 1) {
            $error = 'Enter the 4-digit code from the email.';
        } elseif ((int) ($_SESSION['fp_attempts'] ?? 0) >= 5) {
            $stage = 'email';
            $fpEmail = '';
            $fpAttempts = 0;
            unset($_SESSION['fp_attempts'], $_SESSION['fp_show_code']);
            $error = 'Too many incorrect attempts. Request a new code.';
        } else {
            try {
                $pdo = bamstay_database();
                $tenantQuery = $pdo->prepare(
                    "SELECT id FROM tenants WHERE email = :email AND status = 'active' LIMIT 1"
                );
                $tenantQuery->execute([':email' => $email]);
                $tenantId = $tenantQuery->fetchColumn();
                $tenantId = $tenantId === false ? 0 : (int) $tenantId;
                $matchedHash = null;
                if ($tenantId > 0) {
                    $statement = $pdo->prepare(
                        "SELECT token_hash FROM tenant_password_reset_tokens
                         WHERE tenant_id = :tenant_id AND used_at IS NULL AND expires_at > :now_utc"
                    );
                    $statement->execute([':tenant_id' => $tenantId, ':now_utc' => gmdate('Y-m-d H:i:s')]);
                    foreach ($statement->fetchAll() as $row) {
                        if (hash_equals((string) $row['token_hash'], hash('sha256', $code))) {
                            $matchedHash = (string) $row['token_hash'];
                            break;
                        }
                    }
                }
                if ($matchedHash !== null) {
                    $_SESSION['fp_reset'] = [
                        'rule' => 'password',
                        'tenant_id' => $tenantId,
                        'token_hash' => $matchedHash,
                        'email' => $email,
                    ];
                    unset($_SESSION['fp_hint'], $_SESSION['fp_attempts'], $_SESSION['fp_show_code']);
                    $stage = 'password';
                    $fpAttempts = 0;
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                } else {
                    $fpAttempts = (int) ($_SESSION['fp_attempts'] ?? 0) + 1;
                    $_SESSION['fp_attempts'] = $fpAttempts;
                    if ($fpAttempts >= 5 && $tenantId > 0) {
                        try {
                            $burn = $pdo->prepare(
                                'UPDATE tenant_password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE tenant_id = :tenant_id AND used_at IS NULL'
                            );
                            $burn->execute([':tenant_id' => $tenantId]);
                        } catch (Throwable $burnException) {
                            error_log('BAMStay password reset code burn failed: ' . $burnException->getMessage());
                        }
                    }
                    if ($fpAttempts >= 5) {
                        unset($_SESSION['fp_hint'], $_SESSION['fp_attempts'], $_SESSION['fp_show_code'], $_SESSION['fp_reset']);
                        $stage = 'email';
                        $fpEmail = '';
                        $fpAttempts = 0;
                        $error = 'Too many incorrect attempts. Request a new code.';
                    } else {
                        $remaining = max(0, 5 - $fpAttempts);
                        $error = 'That email-and-code combination is incorrect or has expired. ' . $remaining . ' attempt' . ($remaining === 1 ? '' : 's') . ' remaining.';
                    }
                }
            } catch (Throwable $exception) {
                error_log('BAMStay password reset code verification failed: ' . $exception->getMessage());
                $error = 'The reset code could not be checked. Please try again.';
            }
        }
    } elseif ($action === 'password') {
        $password = $_POST['password'] ?? '';
        $confirmation = $_POST['password_confirmation'] ?? '';
        $pending = $_SESSION['fp_reset'] ?? null;
        $tenantId = is_array($pending) ? (int) ($pending['tenant_id'] ?? 0) : 0;
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 200) {
            $error = 'Choose a password with at least 12 characters.';
        } elseif (!is_string($confirmation) || !hash_equals($password, $confirmation)) {
            $error = 'The password confirmation does not match.';
        } elseif ($tenantId < 1 || !is_string($pending['token_hash'] ?? null) || $pending['token_hash'] === '') {
            unset($_SESSION['fp_reset']);
            $stage = 'email';
            $error = 'Your reset session expired. Request a new code.';
        } else {
            try {
                $pdo = bamstay_database();
                $pdo->beginTransaction();
                $lockedToken = $pdo->prepare(
                    'SELECT tenant_id FROM tenant_password_reset_tokens
                     WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > :now_utc
                     LIMIT 1 FOR UPDATE'
                );
                $lockedToken->execute([
                    ':token_hash' => $pending['token_hash'],
                    ':now_utc' => gmdate('Y-m-d H:i:s'),
                ]);
                $tokenRecord = $lockedToken->fetch();
                if ($tokenRecord === false) {
                    $pdo->rollBack();
                    unset($_SESSION['fp_reset']);
                    $stage = 'email';
                    $error = 'This reset session has expired. Request a new code.';
                } else {
                    $updateTenant = $pdo->prepare(
                        "UPDATE tenants SET password_hash = :password_hash, must_change_password = 0,
                         password_changed_at = UTC_TIMESTAMP(), temporary_password_expires_at = NULL,
                         auth_version = auth_version + 1
                         WHERE id = :tenant_id AND status = 'active'"
                    );
                    $updateTenant->execute([
                        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        ':tenant_id' => $tenantId,
                    ]);
                    if ($updateTenant->rowCount() !== 1) {
                        $pdo->rollBack();
                        $error = 'This tenant account is no longer active. Contact the property administrator.';
                    } else {
                        $invalidateTokens = $pdo->prepare(
                            'UPDATE tenant_password_reset_tokens SET used_at = UTC_TIMESTAMP()
                             WHERE tenant_id = :tenant_id AND used_at IS NULL'
                        );
                        $invalidateTokens->execute([':tenant_id' => $tenantId]);
                        $deleteRememberTokens = $pdo->prepare(
                            "DELETE FROM remember_tokens WHERE account_role = 'tenant' AND account_id = :tenant_id"
                        );
                        $deleteRememberTokens->execute([':tenant_id' => $tenantId]);
                        $deleteQrCredentials = $pdo->prepare(
                            'DELETE FROM tenant_qr_login_credentials WHERE tenant_id = :tenant_id'
                        );
                        $deleteQrCredentials->execute([':tenant_id' => $tenantId]);
                        $pdo->commit();
                        bamstay_delete_tenant_digital_id_card((int) $tenantId);
                        unset($_SESSION['fp_reset'], $_SESSION['fp_hint'], $_SESSION['fp_show_code'], $_SESSION['fp_attempts']);
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $complete = true;
                        $stage = 'done';
                    }
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('BAMStay password reset failed: ' . $exception->getMessage());
                $error = 'Your password could not be reset. Please try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Reset password — BAMStay</title>
    <script>
        try {
            const t = localStorage.getItem("bamstay-theme");
            document.documentElement.dataset.theme = t === "dark" || t === "light"
                ? t : "light";
        } catch { document.documentElement.dataset.theme = "light"; }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ═══════════════════════════════════════════
           BAMStay Forgot Password — Theme Engine
           ═══════════════════════════════════════════ */

        :root,
        :root[data-theme="light"] {
            color-scheme: light;
            --bam-burgundy: #761839;
            --bam-burgundy-deep: #4a0f23;
            --bam-burgundy-light: #9c284e;
            --bam-burgundy-glow: #c44b78;

            --bam-scene-bg:
                radial-gradient(ellipse 120% 80% at 20% 10%, rgba(250,233,239,.95) 0%, transparent 60%),
                radial-gradient(ellipse 100% 70% at 85% 90%, rgba(251,241,236,.95) 0%, transparent 55%),
                radial-gradient(ellipse 70% 50% at 50% 50%, rgba(247,219,228,.45) 0%, transparent 60%),
                linear-gradient(135deg, #fffcfd 0%, #faf3f5 40%, #f5e6eb 100%);
            --bam-orb-1: radial-gradient(circle, rgba(226,138,167,.35) 0%, transparent 70%);
            --bam-orb-2: radial-gradient(circle, rgba(247,191,208,.4) 0%, transparent 70%);

            --bam-brand-icon-bg: linear-gradient(135deg, #761839, #521127);
            --bam-brand-icon-stroke: #fff;
            --bam-brand-icon-border: rgba(118,24,57,.15);
            --bam-brand-title: #761839;
            --bam-brand-sub: #7a6e74;

            --bam-heading-color: #2b121b;
            --bam-heading-accent: #8c1e42;
            --bam-text-muted: #6f6368;
            --bam-body-text: #2b121b;

            --bam-card-bg: rgba(255,255,255,.88);
            --bam-card-border: rgba(232,218,224,.9);
            --bam-card-shadow: 0 24px 60px -20px rgba(118,24,57,.14), 0 8px 24px -8px rgba(0,0,0,.05), inset 0 1px 0 rgba(255,255,255,.95);

            --bam-field-label: #524249;
            --bam-input-bg: #fff;
            --bam-input-border: #dfd1d7;
            --bam-input-text: #282127;
            --bam-input-placeholder: #a4979e;
            --bam-input-focus-border: #761839;
            --bam-input-focus-ring: rgba(118,24,57,.14);
            --bam-input-focus-shadow: rgba(118,24,57,.08);

            --bam-link: #761839;
            --bam-link-hover: #4a0f23;

            --bam-btn-gradient: linear-gradient(135deg, #8c1e42 0%, #761839 50%, #521127 100%);
            --bam-btn-text: #fff;
            --bam-btn-shadow: 0 16px 32px -12px rgba(118,24,57,.45);
            --bam-btn-shadow-hover: 0 20px 40px -12px rgba(118,24,57,.55);
            --bam-btn-shimmer: rgba(255,255,255,.3);

            --bam-error-text: #b3261e;
            --bam-error-bg: #fde8e8;
            --bam-error-border: rgba(179,38,30,.25);

            --bam-success-text: #1b6e3d;
            --bam-success-bg: rgba(209,250,224,.75);
            --bam-success-border: rgba(27,110,61,.2);
            --bam-success-icon: #1b6e3d;

            --bam-theme-btn-bg: rgba(255,255,255,.9);
            --bam-theme-btn-border: rgba(118,24,57,.18);
            --bam-theme-btn-color: #761839;
            --bam-theme-btn-hover-bg: #fae9ef;
            --bam-theme-btn-shadow: 0 4px 16px rgba(118,24,57,.12);
        }

        :root[data-theme="dark"] {
            color-scheme: dark;
            --bam-burgundy: #e28aa7;
            --bam-burgundy-deep: #f7bfd0;
            --bam-burgundy-light: #ea9db8;
            --bam-burgundy-glow: #c44b78;

            --bam-scene-bg:
                radial-gradient(ellipse 120% 80% at 20% 10%, #681532 0%, transparent 50%),
                radial-gradient(ellipse 100% 70% at 80% 90%, #420d1e 0%, transparent 50%),
                radial-gradient(ellipse 60% 50% at 50% 50%, #260713 0%, transparent 60%),
                linear-gradient(135deg, #18050c 0%, #290915 35%, #15040a 100%);
            --bam-orb-1: radial-gradient(circle, rgba(196,75,120,.35) 0%, transparent 70%);
            --bam-orb-2: radial-gradient(circle, rgba(169,50,96,.3) 0%, transparent 70%);

            --bam-brand-icon-bg: rgba(255,255,255,.12);
            --bam-brand-icon-stroke: #fff;
            --bam-brand-icon-border: rgba(255,255,255,.2);
            --bam-brand-title: #f7bfd0;
            --bam-brand-sub: rgba(255,255,255,.65);

            --bam-heading-color: #fff;
            --bam-heading-accent: #e28aa7;
            --bam-text-muted: rgba(255,255,255,.7);
            --bam-body-text: #f6f0f3;

            --bam-card-bg: rgba(38,14,24,.7);
            --bam-card-border: rgba(226,138,167,.22);
            --bam-card-shadow: 0 32px 64px -24px rgba(0,0,0,.75), inset 0 1px 0 rgba(255,255,255,.08);

            --bam-field-label: rgba(255,255,255,.75);
            --bam-input-bg: rgba(18,7,12,.75);
            --bam-input-border: rgba(226,138,167,.22);
            --bam-input-text: #fff;
            --bam-input-placeholder: rgba(255,255,255,.38);
            --bam-input-focus-border: #e28aa7;
            --bam-input-focus-ring: rgba(226,138,167,.18);
            --bam-input-focus-shadow: rgba(196,75,120,.2);

            --bam-link: #e28aa7;
            --bam-link-hover: #f7bfd0;

            --bam-btn-gradient: linear-gradient(135deg, #d87496 0%, #ab5474 50%, #761839 100%);
            --bam-btn-text: #fff;
            --bam-btn-shadow: 0 18px 36px -12px rgba(0,0,0,.75);
            --bam-btn-shadow-hover: 0 22px 42px -12px rgba(0,0,0,.85);
            --bam-btn-shimmer: rgba(255,255,255,.2);

            --bam-error-text: #ffd6d1;
            --bam-error-bg: rgba(179,38,30,.28);
            --bam-error-border: rgba(255,180,171,.25);

            --bam-success-text: #7ee2b8;
            --bam-success-bg: rgba(27,110,61,.22);
            --bam-success-border: rgba(126,226,184,.2);
            --bam-success-icon: #7ee2b8;

            --bam-theme-btn-bg: rgba(255,255,255,.1);
            --bam-theme-btn-border: rgba(255,255,255,.2);
            --bam-theme-btn-color: #fff;
            --bam-theme-btn-hover-bg: rgba(255,255,255,.18);
            --bam-theme-btn-shadow: 0 4px 16px rgba(0,0,0,.4);
        }

        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

        body {
            min-height: 100vh; min-height: 100svh;
            font-family: "Poppins", system-ui, -apple-system, sans-serif;
            font-size: 1rem; line-height: 1.6;
            color: var(--bam-body-text);
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
            display: flex; align-items: center; justify-content: center;
        }

        /* ── Animated Background ── */
        .fp-scene {
            position: fixed; inset: 0; z-index: 0;
            background: var(--bam-scene-bg);
            transition: background .4s ease;
        }
        .fp-scene::before, .fp-scene::after {
            content: ""; position: absolute; border-radius: 50%;
            filter: blur(80px); opacity: .6;
            animation: orbFloat 14s ease-in-out infinite alternate;
            transition: background .4s ease;
        }
        .fp-scene::before {
            width: 500px; height: 500px; top: -12%; left: -8%;
            background: var(--bam-orb-1);
        }
        .fp-scene::after {
            width: 420px; height: 420px; bottom: -12%; right: -6%;
            background: var(--bam-orb-2);
            animation-delay: -7s; animation-direction: alternate-reverse;
        }
        @keyframes orbFloat {
            0%{transform:translate(0,0) scale(1)}
            33%{transform:translate(30px,-20px) scale(1.05)}
            66%{transform:translate(-20px,15px) scale(.95)}
            100%{transform:translate(15px,-10px) scale(1.02)}
        }

        .fp-noise {
            position: fixed; inset: 0; z-index: 1; opacity: .025; pointer-events: none;
            background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
            background-repeat: repeat; background-size: 128px;
        }

        /* ── Main Container ── */
        .fp-wrapper {
            position: relative; z-index: 2;
            width: 100%; max-width: 460px;
            padding: clamp(1.5rem, 4vw, 2.5rem);
        }

        /* ── Brand ── */
        .fp-brand {
            display: inline-flex; align-items: center; gap: .85rem;
            text-decoration: none; color: inherit; margin-bottom: 2rem;
            transition: opacity .2s;
        }
        .fp-brand:hover { opacity: .9; }
        .fp-brand-icon {
            width: 3rem; height: 3rem; display: grid; place-items: center;
            border-radius: 14px; background: var(--bam-brand-icon-bg);
            backdrop-filter: blur(12px); border: 1px solid var(--bam-brand-icon-border);
            box-shadow: 0 4px 14px rgba(118,24,57,.15);
            transition: transform .3s ease, background .3s ease;
        }
        .fp-brand:hover .fp-brand-icon { transform: rotate(-5deg) scale(1.05); }
        .fp-brand-icon svg {
            width: 1.3rem; height: 1.3rem; fill: none;
            stroke: var(--bam-brand-icon-stroke); stroke-width: 1.8;
            stroke-linecap: round; stroke-linejoin: round;
        }
        .fp-brand-text { display: flex; flex-direction: column; line-height: 1.1; }
        .fp-brand-text strong {
            font-family: "Playfair Display", Georgia, serif;
            font-size: 1.6rem; font-weight: 700; letter-spacing: -.02em;
            color: var(--bam-brand-title); transition: color .3s;
        }
        .fp-brand-text small {
            font-size: .6rem; font-weight: 600; letter-spacing: .22em;
            text-transform: uppercase; color: var(--bam-brand-sub); transition: color .3s;
        }

        /* ── Heading ── */
        .fp-heading {
            font-family: "Playfair Display", Georgia, serif;
            font-size: clamp(1.75rem, 4vw, 2.4rem); font-weight: 500;
            line-height: 1.12; letter-spacing: -.02em; margin-bottom: .5rem;
            color: var(--bam-heading-color); transition: color .3s;
        }
        .fp-heading em { font-style: italic; color: var(--bam-heading-accent); transition: color .3s; }
        .fp-subtext { color: var(--bam-text-muted); font-size: .92rem; margin-bottom: 1.75rem; line-height: 1.55; transition: color .3s; }

        /* ── Glassmorphic Card ── */
        .fp-card {
            padding: 2rem; border-radius: 1.5rem;
            background: var(--bam-card-bg);
            backdrop-filter: blur(24px); -webkit-backdrop-filter: blur(24px);
            border: 1px solid var(--bam-card-border);
            box-shadow: var(--bam-card-shadow);
            transition: background .35s, border-color .35s, box-shadow .35s;
        }
        .fp-form { display: flex; flex-direction: column; gap: 1.25rem; }

        /* ── Input Field ── */
        .fp-field { display: flex; flex-direction: column; gap: .4rem; }
        .fp-field label {
            font-size: .8rem; font-weight: 600; letter-spacing: .04em;
            text-transform: uppercase; color: var(--bam-field-label); transition: color .3s;
        }
        .fp-field input[type="email"],
        .fp-field input[type="text"],
        .fp-field input[type="password"] {
            width: 100%; min-height: 3.2rem; padding: .9rem 1.1rem;
            border: 1px solid var(--bam-input-border); border-radius: .85rem;
            background: var(--bam-input-bg); color: var(--bam-input-text);
            font: inherit; font-size: .95rem;
            transition: border-color .25s, box-shadow .25s, background-color .25s, color .25s;
        }
        .fp-field input::placeholder { color: var(--bam-input-placeholder); transition: color .25s; }
        .fp-field input:hover { border-color: var(--bam-input-focus-border); }
        .fp-field input:focus {
            outline: none; border-color: var(--bam-input-focus-border);
            box-shadow: 0 0 0 4px var(--bam-input-focus-ring), 0 0 20px var(--bam-input-focus-shadow);
        }

        /* ── Submit Button ── */
        .fp-submit {
            position: relative; width: 100%; min-height: 3.2rem; margin-top: .35rem;
            border: 0; border-radius: .85rem; padding: .95rem 1.5rem;
            background: var(--bam-btn-gradient); background-size: 200% 200%;
            color: var(--bam-btn-text); font: inherit; font-size: .9rem; font-weight: 600;
            letter-spacing: .08em; text-transform: uppercase; cursor: pointer; overflow: hidden;
            box-shadow: var(--bam-btn-shadow), inset 0 1px 0 rgba(255,255,255,.15);
            transition: transform .25s, box-shadow .25s, background-position .4s;
            animation: btnGradient 4s ease infinite;
        }
        .fp-submit:hover { transform: translateY(-2px); box-shadow: var(--bam-btn-shadow-hover), inset 0 1px 0 rgba(255,255,255,.25); }
        .fp-submit:active { transform: translateY(0); }
        @keyframes btnGradient { 0%,100%{background-position:0% 50%} 50%{background-position:100% 50%} }
        .fp-submit::after {
            content: ""; position: absolute; top: 0; left: -100%; width: 60%; height: 100%;
            background: linear-gradient(90deg, transparent 0%, var(--bam-btn-shimmer) 50%, transparent 100%);
            animation: shimmerSweep 3s ease-in-out infinite; pointer-events: none;
        }
        @keyframes shimmerSweep { 0%{left:-100%} 100%{left:200%} }

        /* ── Messages ── */
        .fp-error {
            display: flex; align-items: flex-start; gap: .65rem;
            padding: .85rem 1rem; border-radius: .85rem;
            background: var(--bam-error-bg); border: 1px solid var(--bam-error-border);
            color: var(--bam-error-text); font-size: .85rem; line-height: 1.5;
            backdrop-filter: blur(8px);
            animation: errorShake .5s cubic-bezier(.36,.07,.19,.97) both;
            transition: background .3s, color .3s, border-color .3s;
        }
        .fp-error svg { flex-shrink: 0; width: 1.1rem; height: 1.1rem; margin-top: .1rem; stroke: currentColor; fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
        @keyframes errorShake {
            0%,100%{transform:translateX(0)}15%{transform:translateX(-6px)}30%{transform:translateX(5px)}
            45%{transform:translateX(-4px)}60%{transform:translateX(3px)}75%{transform:translateX(-2px)}
        }

        .fp-success {
            display: flex; align-items: flex-start; gap: .65rem;
            padding: .85rem 1rem; border-radius: .85rem;
            background: var(--bam-success-bg); border: 1px solid var(--bam-success-border);
            color: var(--bam-success-text); font-size: .85rem; line-height: 1.5;
            backdrop-filter: blur(8px);
            animation: scaleIn .4s cubic-bezier(.22,1,.36,1) both;
            transition: background .3s, color .3s, border-color .3s;
        }
        .fp-success svg { flex-shrink: 0; width: 1.1rem; height: 1.1rem; margin-top: .1rem; stroke: var(--bam-success-icon); fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }

        /* ── Back Link ── */
        .fp-back {
            display: inline-flex; align-items: center; gap: .4rem;
            margin-top: 1.25rem; font-size: .88rem; font-weight: 500;
            color: var(--bam-link); text-decoration: none;
            border-bottom: 1px solid transparent;
            transition: color .2s, border-color .2s, gap .25s;
        }
        .fp-back:hover { color: var(--bam-link-hover); border-bottom-color: currentColor; gap: .55rem; }
        .fp-back svg {
            width: 1rem; height: 1rem; fill: none; stroke: currentColor;
            stroke-width: 2; stroke-linecap: round; stroke-linejoin: round;
            transition: transform .25s;
        }
        .fp-back:hover svg { transform: translateX(-3px); }

        /* ── Digital reset-code entry (segmented OTP boxes) ── */
        .fp-otp { display: flex; flex-direction: column; gap: .45rem; }
        .fp-otp-label {
            display: flex; align-items: baseline; justify-content: space-between; gap: 1rem;
            font-size: .8rem; font-weight: 600; letter-spacing: .04em;
            text-transform: uppercase; color: var(--bam-field-label); transition: color .3s;
        }
        .fp-otp-hint { font-size: .68rem; font-weight: 500; letter-spacing: 0; text-transform: none; color: var(--bam-text-muted); }
        .fp-otp-group {
            display: grid; grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: .45rem; width: 100%;
            padding: .1rem 0;
        }
        .fp-otp-cell {
            width: 100%; aspect-ratio: 10 / 11;
            display: grid; place-items: center;
            border: 1px solid var(--bam-input-border); border-radius: .6rem;
            background: var(--bam-input-bg); color: var(--bam-burgundy);
            font: 600 1.15rem/1 "Poppins", system-ui, sans-serif; font-variant-numeric: tabular-nums;
            caret-color: var(--bam-burgundy);
            outline: none;
            transition: border-color .18s ease, box-shadow .18s ease, background .18s ease, color .18s ease, transform .18s ease;
        }
        .fp-otp-cell:hover { border-color: var(--bam-input-focus-border); }
        .fp-otp-cell:focus {
            border-color: var(--bam-input-focus-border);
            box-shadow: 0 0 0 4px var(--bam-input-focus-ring), 0 0 18px var(--bam-input-focus-shadow);
            transform: translateY(-2px);
        }
        .fp-otp-cell.is-filled { background: var(--bam-card-bg); border-color: var(--bam-burgundy-light); color: var(--bam-heading-accent); }
        .fp-otp-cell:focus-visible { outline: none; }
        .fp-otp-group.is-invalid .fp-otp-cell {
            border-color: var(--bam-error-border); color: var(--bam-error-text);
            animation: otpShake .5s cubic-bezier(.36,.07,.19,.97) both;
        }
        .fp-otp-group.is-invalid .fp-otp-cell:focus { box-shadow: 0 0 0 4px rgba(179,38,30,.18); }
        @keyframes otpShake {
            0%,100%{transform:translateX(0)}15%{transform:translateX(-7px)}30%{transform:translateX(6px)}45%{transform:translateX(-5px)}60%{transform:translateX(4px)}75%{transform:translateX(-2px)}
        }
        @media (max-width: 460px) {
            .fp-otp-group { gap: .3rem; }
            .fp-otp-cell { font-size: .95rem; border-radius: .5rem; }
        }
        /* Legacy single-field fallback (no JavaScript) */
        .fp-code-input {
            text-align: center; letter-spacing: .45em; text-indent: .45em;
            font-family: ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace;
            font-size: 1.6rem; font-weight: 700; min-height: 3.4rem;
        }
        .fp-info {
            display: flex; align-items: flex-start; gap: .6rem;
            margin: 0 0 1rem; color: var(--bam-text-muted); font-size: .82rem; line-height: 1.55;
        }
        .fp-info strong { color: var(--bam-body-text); }
        .fp-divider { display: flex; align-items: center; gap: .65rem; margin: .1rem 0; color: var(--bam-text-muted); font-size: .68rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; text-align: center; }
        .fp-divider::before, .fp-divider::after { content: ""; flex: 1; border-top: 1px solid var(--bam-input-border); }
        .fp-submit-ghost { background: transparent; background-size: auto; color: var(--bam-heading-accent); border: 1px solid var(--bam-input-border); box-shadow: none; animation: none; }
        .fp-submit-ghost:hover { border-color: var(--bam-link-hover); color: var(--bam-link-hover); background: rgba(118,24,57,.05); transform: none; box-shadow: none; }
        .fp-submit-ghost::after { display: none; }
        .fp-restart {
            display: block; width: 100%; margin-top: .9rem; padding: .55rem .75rem;
            border: 0; background: transparent; color: var(--bam-link);
            font: inherit; font-size: .85rem; font-weight: 500; cursor: pointer;
            text-align: center; border-bottom: 1px solid transparent;
            transition: color .2s, border-color .2s;
        }
        .fp-restart:hover { color: var(--bam-link-hover); border-bottom-color: currentColor; }
        .fp-password-note {
            margin: .75rem 0 0; color: var(--bam-text-muted);
            font-size: .8rem; line-height: 1.55;
        }

        /* ── Theme Toggle ── */
        .fp-theme-toggle {
            position: fixed; top: 1.25rem; right: 1.25rem; z-index: 10;
            display: inline-flex; align-items: center; justify-content: center;
            width: 2.75rem; height: 2.75rem;
            border: 1px solid var(--bam-theme-btn-border); border-radius: 50%;
            background: var(--bam-theme-btn-bg); backdrop-filter: blur(14px);
            color: var(--bam-theme-btn-color); box-shadow: var(--bam-theme-btn-shadow);
            cursor: pointer;
            transition: background .25s, transform .25s, border-color .25s, color .25s, box-shadow .25s;
        }
        .fp-theme-toggle:hover { background: var(--bam-theme-btn-hover-bg); transform: rotate(15deg) scale(1.05); }
        .fp-theme-toggle svg { width: 1.15rem; height: 1.15rem; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; fill: none; }
        .fp-theme-toggle .theme-icon-moon { display: none; }
        .fp-theme-toggle[aria-pressed="true"] .theme-icon-sun { display: none; }
        .fp-theme-toggle[aria-pressed="true"] .theme-icon-moon { display: block; }

        /* ── Lock Illustration ── */
        .fp-lock-wrap {
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 1.5rem;
        }
        .fp-lock-circle {
            width: 4.5rem; height: 4.5rem; display: grid; place-items: center;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(118,24,57,.12), rgba(196,75,120,.08));
            border: 1px solid rgba(118,24,57,.12);
            animation: lockPulse 3s ease-in-out infinite;
        }
        :root[data-theme="dark"] .fp-lock-circle {
            background: linear-gradient(135deg, rgba(226,138,167,.15), rgba(196,75,120,.1));
            border-color: rgba(226,138,167,.18);
        }
        .fp-lock-circle svg {
            width: 2rem; height: 2rem; fill: none;
            stroke: var(--bam-burgundy); stroke-width: 1.6;
            stroke-linecap: round; stroke-linejoin: round;
        }
        @keyframes lockPulse {
            0%,100%{transform:scale(1); box-shadow: 0 0 0 0 rgba(118,24,57,.12)}
            50%{transform:scale(1.04); box-shadow: 0 0 0 12px rgba(118,24,57,0)}
        }

        :focus-visible { outline: 2px solid var(--bam-burgundy); outline-offset: 3px; }

        /* ── Entrance Animations ── */
        @keyframes fadeUp { from{opacity:0;transform:translateY(24px)} to{opacity:1;transform:translateY(0)} }
        @keyframes scaleIn { from{opacity:0;transform:scale(.94)} to{opacity:1;transform:scale(1)} }

        .fp-brand { animation: fadeUp .6s cubic-bezier(.22,1,.36,1) .1s both; }
        .fp-lock-wrap { animation: scaleIn .6s cubic-bezier(.22,1,.36,1) .15s both; }
        .fp-heading { animation: fadeUp .7s cubic-bezier(.22,1,.36,1) .2s both; }
        .fp-subtext { animation: fadeUp .6s cubic-bezier(.22,1,.36,1) .3s both; }
        .fp-card { animation: scaleIn .7s cubic-bezier(.22,1,.36,1) .35s both; }
        .fp-back { animation: fadeUp .5s cubic-bezier(.22,1,.36,1) .5s both; }

        @media(max-width:480px) {
            .fp-wrapper { padding: 1.5rem 1.15rem; }
            .fp-card { padding: 1.5rem; border-radius: 1.25rem; }
        }

        @media(prefers-reduced-motion:reduce) {
            *,*::before,*::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
            .fp-brand,.fp-lock-wrap,.fp-heading,.fp-subtext,.fp-card,.fp-back,.fp-error,.fp-success {
                opacity: 1 !important; transform: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="fp-scene" aria-hidden="true"></div>
    <div class="fp-noise" aria-hidden="true"></div>

    <button type="button" class="fp-theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Switch to dark mode">
        <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.25"/><path d="M12 2.75v2.5M12 18.75v2.5M4.75 12h-2.5M21.75 12h-2.5M6.17 6.17 4.4 4.4M19.6 19.6l-1.77-1.77M17.83 6.17l1.77-1.77M4.4 19.6l1.77-1.77"/></svg>
        <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.2A8.25 8.25 0 1 1 9.8 4a6.6 6.6 0 0 0 10.2 10.2Z"/></svg>
    </button>

    <main class="fp-wrapper">
        <a class="fp-brand" href="index.php" aria-label="BAMStay Ladies' Dormitory, home">
            <span class="fp-brand-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
            </span>
            <span class="fp-brand-text"><strong>BAMStay</strong><small>Ladies' Dormitory</small></span>
        </a>

        <div class="fp-lock-wrap" aria-hidden="true">
            <div class="fp-lock-circle">
                <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><circle cx="12" cy="16.5" r="1.5"/><line x1="12" y1="18" x2="12" y2="19.5"/></svg>
            </div>
        </div>

        <?php
        if ($complete) {
            $headingTitle = 'All <em>done</em>';
            $headingSubtext = 'Your password has been reset. You can sign in with your new password now.';
        } elseif ($stage === 'code') {
            $headingTitle = 'Check your <em>email</em>';
            $headingSubtext = 'We sent an 4-digit code to your inbox. Enter it below to continue.';
        } elseif ($stage === 'password') {
            $headingTitle = 'Choose a new <em>password</em>';
            $headingSubtext = 'One more step — set the new password for the account.';
        } else {
            $headingTitle = 'Reset your <em>password</em>';
            $headingSubtext = 'Get a one-time 4-digit code by email — then enter it here to set a new password.';
        }
        ?>
        <h1 class="fp-heading"><?= $headingTitle /* trusted static HTML */ ?></h1>
        <p class="fp-subtext"><?= e($headingSubtext) ?></p>

        <?php if ($complete): ?>
        <div class="fp-card">
            <div class="fp-success" role="status" style="margin-bottom: 1.1rem;">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <span>Your password has been changed. Sign in with your new password.</span>
            </div>
            <a class="fp-submit" href="login.php" style="display:flex;align-items:center;justify-content:center;text-decoration:none;">Back to sign in</a>
        </div>
        <?php else: ?>
        <div class="fp-card">
            <?php if ($error !== ''): ?>
                <div class="fp-error" role="alert">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($message !== ''): ?>
                <div class="fp-success" role="status">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <span><?= e($message) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($stage === 'password'): ?>
                <form class="fp-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                    <div class="fp-field">
                        <label for="fp-password">New password</label>
                        <input id="fp-password" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="200" placeholder="At least 12 characters" required autofocus>
                    </div>
                    <div class="fp-field" style="margin-top: .9rem;">
                        <label for="fp-password-confirmation">Confirm new password</label>
                        <input id="fp-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="200" placeholder="Type it again" required>
                    </div>
                    <p class="fp-password-note">Your QR sign-in and remembered devices will be revoked, and you will need to sign in again.</p>
                    <button type="submit" class="fp-submit" name="action" value="password">Reset password</button>
                </form>

            <?php elseif ($stage === 'email'): ?>
                <form class="fp-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                    <input type="hidden" name="action" value="email">
                    <div class="fp-field">
                        <label for="fp-email">Email</label>
                        <input id="fp-email" type="email" name="email" autocomplete="email" maxlength="254" placeholder="you@example.com" required value="<?= e(is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '') ?>" autofocus>
                    </div>
                    <button type="submit" class="fp-submit">Send reset code</button>
                </form>

            <?php else: ?>
                <p class="fp-info"><span>We sent an 4-digit code to <strong><?= e($fpEmail) ?></strong>. It expires in 15 minutes and works only once.</span></p>
                <form class="fp-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                    <input type="hidden" name="action" value="code">
                    <div class="fp-field">
                        <label for="fp-verify-email">Email</label>
                        <input id="fp-verify-email" type="email" name="email" autocomplete="email" maxlength="254" placeholder="you@example.com" required value="<?= e($fpEmail !== '' ? $fpEmail : (is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '')) ?>">
                    </div>
                    <?php $otpInvalid = $error !== '' && ($_POST['action'] ?? '') === 'code'; ?>
                    <div class="fp-otp">
                        <div class="fp-otp-label">
                            <span id="fp-otp-label">Reset code</span>
                            <span class="fp-otp-hint">4 digits from the email</span>
                        </div>
                        <div class="fp-otp-group<?= $otpInvalid ? ' is-invalid' : '' ?>" id="fp-otp-group" role="group" aria-labelledby="fp-otp-label"<?= $otpInvalid ? ' aria-invalid="true"' : '' ?>>
                            <?php for ($i = 1; $i <= 4; $i++): ?>
                                <input class="fp-otp-cell" id="fp-otp-<?= $i ?>" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1"
                                       autocomplete="<?= $i === 1 ? 'one-time-code' : 'off' ?>" aria-label="Digit <?= $i ?> of 4"
                                       data-otp-cell <?= $stage === 'code' && $i === 1 ? 'autofocus' : '' ?>>
                            <?php endfor; ?>
                        </div>
                        <input type="hidden" name="code" id="fp-otp-value" value="">
                        <noscript>
                            <div class="fp-field">
                                <label for="fp-code-fallback">Reset code</label>
                                <input id="fp-code-fallback" class="fp-code-input" type="text" name="code_fallback" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="one-time-code" placeholder="0000">
                            </div>
                        </noscript>
                    </div>
                    <button type="submit" class="fp-submit fp-submit-ghost">Verify code</button>
                </form>

                <form class="fp-restart-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                    <input type="hidden" name="action" value="restart">
                    <button type="submit" class="fp-restart">Use a different email or send a new code</button>
                </form>
            <?php endif; ?>
        </div>

        <a href="login.php" class="fp-back">
            <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
            <span>Back to sign in</span>
        </a>
        <?php endif; /* if complete */ ?>
    </main>

    <script src="assets/js/theme-toggle.js" defer></script>
    <script src="assets/js/reset-code.js" defer></script>
</body>
</html>

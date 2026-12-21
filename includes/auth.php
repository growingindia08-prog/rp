<?php
/**
 * Authentication — password + email OTP (2-step login), sessions, network lock.
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

/* ---------------- Session ---------------- */

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('RPSESSID');
    $params = [
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
    session_set_cookie_params($params);
    @session_start();

    // Back button se page na dikhe (browser cache)
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
}

/* ---------------- Network lock ---------------- */

function normalize_ip(string $ip): string
{
    if (stripos($ip, '::ffff:') === 0) {
        $ip = substr($ip, 7);
    }
    if ($ip === '::1') $ip = '127.0.0.1';
    return $ip;
}

function network_lock_enabled(): bool
{
    return setting('network_lock_enabled', '0') === '1';
}

function network_allowed(): bool
{
    if (!network_lock_enabled()) return true;
    $ip = normalize_ip(client_ip());
    $allowed = setting('network_allowed_prefixes', '192.168.,10.,127.');
    foreach (explode(',', $allowed) as $prefix) {
        $prefix = trim($prefix);
        if ($prefix !== '' && str_starts_with($ip, $prefix)) {
            return true;
        }
    }
    return false;
}

function render_network_error_page(): void
{
    http_response_code(403);
    if (function_exists('audit_log')) {
        audit_log('network_blocked', 'Blocked IP: ' . client_ip());
    }
    $ip = e(normalize_ip(client_ip()));
    $app = e(setting('app_name', 'RP Master CRM'));
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Unknown Error · ' . $app . '</title>
    <style>
    *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(circle at 20% 20%,#e0e7ff,#f8fafc 60%);font-family:Segoe UI,system-ui,-apple-system,sans-serif;padding:20px;color:#0f172a}
    .card{max-width:560px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:22px;box-shadow:0 30px 60px -30px rgba(15,23,42,.35);padding:40px;text-align:center}
    .icon{width:78px;height:78px;border-radius:22px;background:#fef2f2;color:#dc2626;display:grid;place-items:center;margin:0 auto 22px}
    h1{font-size:22px;margin:0 0 10px}p{color:#64748b;font-size:14px;line-height:1.7;margin:0 0 8px}
    .code{display:inline-block;margin-top:18px;background:#0f172a;color:#e2e8f0;font-family:Consolas,monospace;font-size:12px;padding:10px 16px;border-radius:10px;letter-spacing:1px}
    </style></head><body><div class="card">
      <div class="icon"><svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg></div>
      <h1>Unknown Error</h1>
      <p>Yeh CRM sirf approved company network par kaam karta hai.</p>
      <p>Aapka current network allow nahi hai. Kripya office <b>Wi‑Fi / LAN</b> se connect karke dobara try karein.</p>
      <div class="code">ERR_NETWORK_NOT_ALLOWED · ' . $ip . '</div>
    </div></body></html>';
    exit;
}

/* ---------------- Login attempts / lockout ---------------- */

function login_attempts_count(string $identifier, string $ip, int $minutes = 15): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND created_at >= ? AND (identifier = ? OR ip = ?)");
    $stmt->execute([date('Y-m-d H:i:s', time() - $minutes * 60), $identifier, $ip]);
    return (int)$stmt->fetchColumn();
}

function record_login_attempt(string $identifier, bool $success): void
{
    $stmt = db()->prepare("INSERT INTO login_attempts (identifier, ip, success, created_at) VALUES (?,?,?,?)");
    $stmt->execute([$identifier, client_ip(), $success ? 1 : 0, now()]);
    if (random_int(1, 20) === 1) {
        db()->prepare("DELETE FROM login_attempts WHERE created_at < ?")->execute([date('Y-m-d H:i:s', time() - 86400 * 7)]);
    }
}

/* ---------------- OTP ---------------- */

function last_otp_wait(int $userId): int
{
    // Sirf active (unconsumed) OTP par cooldown lagta hai — login ke baad naya OTP turant allowed
    $stmt = db()->prepare("SELECT created_at FROM otps WHERE user_id = ? AND consumed = 0 ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $created = $stmt->fetchColumn();
    if (!$created) return 0;
    $elapsed = time() - strtotime($created);
    $wait = (int)cfg('otp_resend_seconds', 45) - $elapsed;
    return max(0, $wait);
}

/**
 * OTP generate + email bhejo.
 * @return array{ok:bool,code?:string,error?:string,wait?:int,mailed?:bool}
 */
function issue_otp(array $user): array
{
    $wait = last_otp_wait((int)$user['id']);
    if ($wait > 0) {
        return ['ok' => false, 'error' => "Please wait {$wait}s before requesting a new OTP.", 'wait' => $wait];
    }

    $code = (string)random_int(100000, 999999);
    $minutes = (int)cfg('otp_expiry_minutes', 10);

    // Purane unconsumed OTP invalid
    $stmt = db()->prepare("UPDATE otps SET consumed = 1 WHERE user_id = ? AND consumed = 0");
    $stmt->execute([$user['id']]);

    $stmt = db()->prepare("INSERT INTO otps (user_id, otp_hash, email, expires_at, attempts, consumed, created_at) VALUES (?,?,?,?,0,0,?)");
    $stmt->execute([
        $user['id'],
        password_hash($code, PASSWORD_DEFAULT),
        $user['email'],
        date('Y-m-d H:i:s', time() + $minutes * 60),
        now(),
    ]);

    $mailed = false;
    try {
        $body = otp_email_template($user['username'], $code, $minutes);
        $mailed = send_mail($user['email'], 'Your login OTP — ' . setting('app_name', 'RP Master CRM'), $body);
    } catch (Throwable $e) {
        $mailed = false;
    }

    $_SESSION['otp_sent_at'] = time();
    $_SESSION['otp_email_masked'] = mask_email($user['email']);

    return ['ok' => true, 'code' => $code, 'mailed' => $mailed];
}

function mask_email(string $email): string
{
    [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
    if ($name === '') return $email;
    $keep = max(2, (int)ceil(mb_strlen($name) / 4));
    return mb_substr($name, 0, $keep) . str_repeat('•', max(2, mb_strlen($name) - $keep)) . '@' . $domain;
}

/**
 * @return array{ok:bool,error?:string,expired?:bool}
 */
function verify_otp(int $userId, string $code): array
{
    $stmt = db()->prepare("SELECT * FROM otps WHERE user_id = ? AND consumed = 0 ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $otp = $stmt->fetch();
    if (!$otp) {
        return ['ok' => false, 'error' => 'OTP not found. Please request a new code.'];
    }
    if (strtotime($otp['expires_at']) < time()) {
        db()->prepare("UPDATE otps SET consumed = 1 WHERE id = ?")->execute([$otp['id']]);
        return ['ok' => false, 'error' => 'OTP expired. Please resend a new code.', 'expired' => true];
    }
    if ((int)$otp['attempts'] >= 5) {
        db()->prepare("UPDATE otps SET consumed = 1 WHERE id = ?")->execute([$otp['id']]);
        return ['ok' => false, 'error' => 'Too many wrong attempts. Please resend a new code.'];
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $otp['otp_hash'])) {
        db()->prepare("UPDATE otps SET attempts = attempts + 1 WHERE id = ?")->execute([$otp['id']]);
        $left = 4 - (int)$otp['attempts'];
        return ['ok' => false, 'error' => 'Incorrect OTP. ' . max(0, $left) . ' attempts left.'];
    }
    db()->prepare("UPDATE otps SET consumed = 1 WHERE id = ?")->execute([$otp['id']]);
    return ['ok' => true];
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['login_at'] = time();
    $_SESSION['last_seen_ping'] = 0;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    db()->prepare("UPDATE users SET status = 'Active', last_seen = ? WHERE id = ?")->execute([now(), $user['id']]);
    record_login_attempt($user['userid'], true);
}

function logout_user(): void
{
    if (!empty($_SESSION['uid'])) {
        try {
            db()->prepare("UPDATE users SET status = 'Offline', last_seen = ? WHERE id = ?")->execute([now(), $_SESSION['uid']]);
        } catch (Throwable $e) {}
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    @session_destroy();
}

function auth_required(): void
{
    if (!is_logged_in() || !current_user()) {
        redirect_to(login_url());
    }
}

function find_user_by_userid(string $userid): ?array
{
    $stmt = db()->prepare("SELECT * FROM users WHERE userid = ? LIMIT 1");
    $stmt->execute([$userid]);
    return $stmt->fetch() ?: null;
}

/* ---------------- Activity log (simple) ---------------- */

function audit_log(string $action, string $detail = ''): void
{
    try {
        $dir = __DIR__ . '/../storage';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $line = sprintf("[%s] ip=%s user=%s action=%s %s\n", now(), client_ip(), $_SESSION['uid'] ?? '-', $action, $detail);
        @file_put_contents($dir . '/activity.log', $line, FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {}
}

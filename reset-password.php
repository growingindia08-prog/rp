<?php
/**
 * RP Master CRM — Password Reset Tool (standalone, key protected)
 * ---------------------------------------------------------------
 * USE:  https://yoursite.com/reset-password.php?key=rpcheck123
 *
 * Ye tool APP KE ACTIVE DATABASE me (jo config.php me set hai)
 * kisi bhi user ka password reset karta hai.
 *
 * !! Kaam hone ke baad is file ko server se DELETE kar dein !!
 * !! Key badalna ho to neeche $KEY line edit karein.            !!
 */

$KEY = getenv('RP_SETUP_KEY') ?: 'rpcheck123';
// !! Default key 'rpcheck123' purane zip/docs me public ho chuki hai — live server par
//    RP_SETUP_KEY env var set karke key badlein, ya tools ka kaam khatm hote hi files delete kar dein.

/* ---------------------------------------------------------------
   Key ko URL me nahi rakhna — ek baar ?key= se khulne par cookie
   (masked value) set ho jati hai aur URL saaf ho jata hai.
   --------------------------------------------------------------- */
if (!function_exists('rp_tool_access')) {
function rp_tool_access(string $key): bool
{
    $cookieName = 'rp_tool_' . substr(sha1($key), 0, 6);
    $expected   = hash_hmac('sha256', 'rp-tool-access', $key);
    $cookieVal  = (string)($_COOKIE[$cookieName] ?? '');

    $setCookie = function () use ($cookieName, $expected) {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie($cookieName, $expected, [
            'expires'  => time() + 3600,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    };

    // 1) URL me key aayi → cookie set karke URL se hata do
    if (isset($_GET['key']) && hash_equals($key, (string)$_GET['key'])) {
        $setCookie();
        $clean = strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?');
        header('Location: ' . ($clean !== false ? $clean : '/'), true, 302);
        exit;
    }
    // 2) Cookie valid → andar aane do
    if ($cookieVal !== '' && hash_equals($expected, $cookieVal)) return true;
    // 3) Form se key aayi → cookie set karke redirect
    if (isset($_POST['key']) && hash_equals($key, (string)$_POST['key'])) {
        $setCookie();
        $clean = strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?');
        header('Location: ' . ($clean !== false ? $clean : '/'), true, 302);
        exit;
    }
    return false;
}
}

if (!rp_tool_access($KEY)) {
    http_response_code(403);
    ?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow"><title>Access key required</title>
    <style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f1f5f9;font-family:"Segoe UI",system-ui,sans-serif;color:#0f172a;padding:20px}
    .box{max-width:420px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:30px;box-shadow:0 24px 50px -30px rgba(15,23,42,.35)}
    h1{font-size:17px;margin:0 0 8px}p{font-size:13px;color:#64748b;line-height:1.6;margin:0 0 18px}
    input{width:100%;height:42px;border:1px solid #e2e8f0;border-radius:10px;padding:0 12px;font-size:14px;box-sizing:border-box}
    button{margin-top:12px;width:100%;height:42px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font-size:14px;font-weight:600;cursor:pointer}</style></head>
    <body><form class="box" method="post">
      <h1>Access key required</h1>
      <p>Ye tool protected hai. README / chat me diya gaya access key daalein.
      Key URL me nahi chalti — form se daalne par 1 ghante ke liye remember ho jati hai.</p>
      <input type="password" name="key" placeholder="Access key" autofocus autocomplete="off" required>
      <button type="submit">Open tool</button>
    </form></body></html><?php
    exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

function rh($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$cfg = @include __DIR__ . '/config.php';
if (!is_array($cfg) || !isset($cfg['db'])) {
    exit('config.php load nahi hui.');
}
$db = $cfg['db'];

$pdo = null;
$driver = 'mysql';
$connError = null;
try {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
    ];
    $pdo = new PDO(
        "mysql:host={$db['host']};port=" . (int)($db['port'] ?? 3306) . ";dbname={$db['database']};charset=utf8mb4",
        $db['username'],
        $db['password'],
        $options
    );
    $driver = 'mysql';
} catch (Throwable $e) {
    $pdo = null;
    $connError = $e->getMessage();
    if (!empty($db['auto_fallback_sqlite'])) {
        try {
            $path = $db['sqlite_path'] ?? (__DIR__ . '/storage/crm.sqlite');
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $driver = 'sqlite';
        } catch (Throwable $e2) {
            $pdo = null;
        }
    }
}

$users = [];
if ($pdo instanceof PDO) {
    try {
        $users = $pdo->query('SELECT id, userid, username, email, role, status FROM users ORDER BY id ASC')->fetchAll();
    } catch (Throwable $e) {
        $users = [];
    }
}

$msg = null;
$err = null;
/* CSRF: form token (key-protected tool ke upar extra layer) */
if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
if (empty($_SESSION['rp_reset_csrf'])) {
    try { $_SESSION['rp_reset_csrf'] = bin2hex(random_bytes(16)); }
    catch (Throwable $e) { $_SESSION['rp_reset_csrf'] = sha1(uniqid('', true)); }
}
$resetCsrf = (string)$_SESSION['rp_reset_csrf'];
$csrfOk = isset($_POST['_t']) && hash_equals($resetCsrf, (string)$_POST['_t']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO && !$csrfOk) {
    $err = 'Form expire ho gaya — page refresh karke dobara try karein.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO && $csrfOk) {
    $userId = trim((string)($_POST['userid'] ?? ''));
    $new1 = (string)($_POST['password'] ?? '');
    $new2 = (string)($_POST['password2'] ?? '');

    if ($userId === '' || $new1 === '') {
        $err = 'User ID aur naya password dono chahiye.';
    } elseif (strlen($new1) < 6) {
        $err = 'Password kam se kam 6 characters ka hona chahiye.';
    } elseif ($new1 !== $new2) {
        $err = 'Dono password fields match nahi kar rahe.';
    } else {
        try {
            $find = $pdo->prepare('SELECT id, username FROM users WHERE userid = ?');
            $find->execute([$userId]);
            $row = $find->fetch();
            if (!$row) {
                $err = 'Is User ID ka koi user nahi mila: ' . $userId;
            } else {
                // App jis format me password hash karta hai wahi format use kar rahe hain
                $hash = password_hash($new1, PASSWORD_DEFAULT);
                $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $upd->execute([$hash, (int)$row['id']]);
                $msg = 'Password reset ho gaya — User ID: ' . $userId . ' (' . $row['username'] . '). Ab isi password se login karein.';
            }
        } catch (Throwable $e) {
            $err = 'Reset fail: ' . $e->getMessage();
        }
    }
}
?><!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Password Reset — RP Master CRM</title>
<style>
    * { box-sizing: border-box; }
    body { margin:0; padding:28px 16px; font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background:#f3f5fb; color:#1c2340; }
    .wrap { max-width: 720px; margin:0 auto; }
    h1 { font-size: 19px; margin:0 0 4px; }
    .sub { color:#6b7391; font-size:13px; margin-bottom:18px; }
    .card { background:#fff; border:1px solid #e4e8f4; border-radius:14px; padding:18px 20px; margin-bottom:16px; box-shadow:0 2px 10px rgba(20,30,80,.04); }
    .card h2 { font-size:13px; text-transform:uppercase; letter-spacing:.04em; color:#6b7391; margin:0 0 12px; }
    label { display:block; font-size:13px; font-weight:600; margin:12px 0 5px; }
    input, select { width:100%; padding:10px 12px; border:1px solid #d6dbec; border-radius:10px; font-size:14px; background:#fff; }
    button { margin-top:16px; width:100%; padding:11px 16px; border:0; border-radius:10px; background:#4f46e5; color:#fff; font-size:14px; font-weight:700; cursor:pointer; }
    button:hover { background:#4338ca; }
    .ok { background:#e9f9f0; border:1px solid #9fe0bd; color:#0d6b3f; padding:12px 14px; border-radius:10px; font-size:13.5px; margin-bottom:14px; }
    .bad { background:#fdecec; border:1px solid #f3b3b3; color:#8a1c1c; padding:12px 14px; border-radius:10px; font-size:13.5px; margin-bottom:14px; }
    .warn { background:#fff8e6; border:1px solid #f0d48a; color:#7a5a06; padding:12px 14px; border-radius:10px; font-size:13px; line-height:1.55; margin-bottom:16px; }
    code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size:12.5px; }
    table { width:100%; border-collapse:collapse; font-size:13px; margin-top:6px; }
    th, td { text-align:left; padding:6px 8px; border-bottom:1px solid #eef0f8; }
    th { color:#6b7391; font-size:11.5px; text-transform:uppercase; letter-spacing:.03em; }
    .pill { display:inline-block; padding:2px 9px; border-radius:999px; font-size:11.5px; font-weight:700; background:#e8ecfb; color:#3b3fa8; }
    .pill.warn { background:#fbdede; color:#8a1c1c; }
    .muted { color:#6b7391; font-size:12.5px; }
</style>
</head>
<body>
<div class="wrap">
    <h1>Password Reset — RP Master CRM</h1>
    <div class="sub">Active database: <code><?= rh(strtoupper($driver)) ?></code><?= $driver === 'sqlite' ? ' (fallback — MySQL connect nahi hua)' : '' ?></div>

    <?php if ($connError && $driver === 'sqlite'): ?>
        <div class="warn"><b>Dhyan dein:</b> MySQL se connection nahi hua, is liye ye reset <b>SQLite file</b> me hoga. Aapke asli (Hostinger) users MySQL me hain — pehle <code>config.php</code> ki DB details sahi karein, phir ye tool chalayein.
        <div style="margin-top:6px"><code><?= rh($connError) ?></code></div></div>
    <?php endif; ?>

    <?php if (!$pdo instanceof PDO): ?>
        <div class="bad"><b>Database se connection nahi hua.</b> config.php me DB details check karein.</div>
    <?php else: ?>
        <?php if ($msg): ?><div class="ok"><?= rh($msg) ?></div><?php endif; ?>
        <?php if ($err): ?><div class="bad"><?= rh($err) ?></div><?php endif; ?>

        <div class="card">
            <h2>Is database ke users (<?= count($users) ?>)</h2>
            <?php if ($users): ?>
                <table>
                    <tr><th>ID</th><th>Login User ID</th><th>Naam</th><th>Role</th><th>Status</th></tr>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= (int)$u['id'] ?></td>
                            <td><code><?= rh($u['userid']) ?></code></td>
                            <td><?= rh($u['username']) ?></td>
                            <td><span class="pill"><?= rh($u['role']) ?></span></td>
                            <td><?= rh($u['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php else: ?>
                <div class="muted">Users table khaali hai / mila nahi. Matlab ye wahi database nahi hai jisme aapke purane users hain.</div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Password set karein</h2>
            <form method="post">
                <input type="hidden" name="_t" value="<?= htmlspecialchars($resetCsrf, ENT_QUOTES, 'UTF-8') ?>">
                <label for="userid">Login User ID</label>
                <input id="userid" name="userid" list="uidlist" required placeholder="jaise: admin">
                <datalist id="uidlist">
                    <?php foreach ($users as $u): ?><option value="<?= rh($u['userid']) ?>"><?= rh($u['username']) ?></option><?php endforeach; ?>
                </datalist>

                <label for="password">Naya password</label>
                <input id="password" name="password" type="password" minlength="6" required autocomplete="new-password">

                <label for="password2">Naya password dobara</label>
                <input id="password2" name="password2" type="password" minlength="6" required autocomplete="new-password">

                <button type="submit">Password reset karein</button>
            </form>
        </div>
    <?php endif; ?>

    <div class="warn"><b>Security:</b> kaam ke baad <code>reset-password.php</code> aur <code>check-db.php</code> dono files server se <b>delete</b> kar dein.</div>
</div>
</body>
</html>

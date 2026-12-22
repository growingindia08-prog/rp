<?php
/**
 * Bootstrap — sabhi pages yahan se start hote hain.
 */
define('CRM_APP', true);

/* ---------- PHP version guard ---------- */
if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    http_response_code(500);
    $ver = htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8');
    $need = '8.0';
    echo <<<HTML
<!DOCTYPE html><html lang="hi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>PHP version purana hai</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f8fafc;
     font-family:"Segoe UI",system-ui,sans-serif;padding:20px;color:#0f172a}
.b{max-width:560px;background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:34px;
   box-shadow:0 30px 60px -35px rgba(2,6,23,.35)}
.ic{width:64px;height:64px;border-radius:18px;background:#fff7ed;color:#ea580c;
    display:grid;place-items:center;font-size:28px;font-weight:800;margin-bottom:16px}
h1{font-size:20px;margin:0 0 10px}p{color:#64748b;font-size:14px;line-height:1.7;margin:0 0 10px}
.k{background:#f1f5f9;border-radius:10px;padding:12px 14px;font-size:13px;color:#334155;margin-top:12px;line-height:1.8}
.k b{color:#0f172a}
</style></head><body><div class="b"><div class="ic">!</div>
<h1>Server ka PHP version purana hai</h1>
<p>Is CRM ko <b>PHP {$need} ya naya</b> chahiye. Server par abhi <b>PHP {$ver}</b> chal raha hai.</p>
<div class="k"><b>Hostinger:</b> hPanel &rarr; Advanced &rarr; <b>PHP Configuration</b> &rarr; version <b>8.1 / 8.2 / 8.3</b> chunein &rarr; Save.<br>
<b>XAMPP:</b> naya XAMPP install karein (PHP 8 built-in hota hai).</div>
</div></body></html>
HTML;
    exit;
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/links.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/perms.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/features.php';
require_once __DIR__ . '/roles.php';

date_default_timezone_set(cfg('timezone', 'Asia/Kolkata'));
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
@ini_set('error_log', __DIR__ . '/../storage/php-error.log');

start_secure_session();

/* ---------- Friendly fatal error ----------
   NOTE: Ye handler DB boot se PEHLE register hota hai taaki boot/migration
   ke time aane wala exception bhi pakda jaye. Handler ke andar DB-backed
   helpers (setting/login_url) sirf try/catch ke saath call hote hain —
   DB down ho to handler khud crash nahi hona chahiye. */
set_exception_handler(function (Throwable $e) {
    error_log('[RP-CRM] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    $login = 'login.php';
    try { if (function_exists('login_url')) $login = login_url(); } catch (Throwable $t) { /* DB down — fallback URL */ }
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Unknown Error</title>
    <style>body{font-family:Segoe UI,system-ui,sans-serif;background:#f8fafc;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px;color:#0f172a}
    .box{max-width:520px;background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:36px;text-align:center;box-shadow:0 25px 50px -30px rgba(2,6,23,.3)}
    .ic{width:70px;height:70px;border-radius:20px;background:#fef2f2;color:#dc2626;display:grid;place-items:center;margin:0 auto 18px;font-size:30px}
    h1{font-size:20px;margin:0 0 8px}p{color:#64748b;font-size:14px;line-height:1.7;margin:0}
    a{display:inline-block;margin-top:18px;background:#4f46e5;color:#fff;text-decoration:none;padding:10px 20px;border-radius:10px;font-size:14px;font-weight:600}</style></head>
    <body><div class="box"><div class="ic">!</div><h1>Unknown Error</h1><p>Kuch technical problem aa gayi hai. Kripya page reload karein ya admin se sampark karein.</p><a href="' . htmlspecialchars((string) $login, ENT_QUOTES, 'UTF-8') . '">Back to Login</a></div></body></html>';
    exit;
});


/* ---------- Database boot ---------- */
$GLOBALS['__db_error'] = null;
try {
    db();
} catch (Throwable $e) {
    $GLOBALS['__db_error'] = $e;
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($script !== 'setup.php') {
        render_db_error_page($e);
    }
}

/* ---------- Attendance v2 migration (purane DB me bhi safe) ---------- */
if (empty($GLOBALS['__db_error'])) {
    ensure_attendance_v2();
    ensure_attendance_v3();
    ensure_perms_v1();
    ensure_perms_v2();
    ensure_v20();
    ensure_v21();
    ensure_v22();
    ensure_v23();
    ensure_v24();
    rb_purge_old();
}

/* ---------- Network lock (ek hi Wi-Fi/LAN) ----------
   Public client form (intake.php) isse bahar rakha gaya hai — client kisi bhi
   network se form bhar sake. */
if (empty($GLOBALS['__db_error']) && !network_allowed() && !defined('SKIP_NETWORK_LOCK')) {
    render_network_error_page();
}

/* ---------- Link privacy (opaque URLs) + security headers ----------
   ?r=<token> ko asli params me khol dete hain; plain ?page=... request ko
   token wale URL par bhej dete hain — URL dekh kar page/id ka pata na chale. */
if (empty($GLOBALS['__db_error'])) {
    rp_send_security_headers();
    rp_resolve_links();
    if (!empty($GLOBALS['__bad_link_token'])) {
        rp_handle_dead_link();
    }
    if (rp_needs_canonical()) {
        $rpParams = $_GET;
        unset($rpParams['r']);
        $rpPage = isset($rpParams['page']) ? (string)$rpParams['page'] : 'dashboard';
        unset($rpParams['page']);
        $rpTarget = url($rpPage, $rpParams);
        if (str_contains($rpTarget, '?r=')) {
            redirect_to($rpTarget);
        }
    }
}

/* ---------- CSRF guard (sabhi POST requests) ---------- */
if (is_post() && empty($GLOBALS['__db_error']) && !csrf_check()) {
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'api.php')) {
        http_response_code(419);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Session expired. Please refresh the page.']);
        exit;
    }
    http_response_code(419);
    flash('error', 'Session expire ho gaya hai. Kripya page refresh karke dobara try karein.');
    // Referer sirf tab use karo jab wo isi site ka ho (open-redirect se bacho).
    $back = login_url();
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($ref !== '' && str_starts_with($ref, '/')) {
        $back = $ref;
    } elseif ($ref !== '' && !empty($_SERVER['HTTP_HOST'])
        && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $_SERVER['HTTP_HOST'], PHP_URL_HOST)) {
        $back = $ref;
    }
    redirect_to($back);
}

/* ---------- Profile Switch (sirf asli Admin — PDF v2.4) ----------
   Admin kisi bhi user ke roop me bina credential kaam kar sakta hai.
   Session me __imp_admin rahega; header banner se wapas aata hai. */
if (is_post() && empty($GLOBALS['__db_error'])) {
    $impAction = post_str('action');
    if ($impAction === 'switch_user') {
        if (!function_exists('rp_is_super_admin') || !rp_is_super_admin()) {
            http_response_code(403);
            exit('Profile switch sirf Admin kar sakta hai.');
        }
        if (!empty($_SESSION['__imp_admin'])) {
            flash('error', 'Aap pehle se kisi user ke roop me hain — pehle "Back to Admin" karein.');
            redirect_to(url('dashboard'));
        }
        $targetId = post_int('user_id');
        $target = $targetId > 0 ? find_user($targetId) : null;
        $adminId = (int)(current_user()['id'] ?? 0);
        if (!$target || (int)$target['id'] === $adminId) {
            flash('error', 'User nahi mila ya khud par switch nahi ho sakta.');
            redirect_to(url('dashboard'));
        }
        // users.status sirf presence hai (Active/Offline) — offline user par bhi switch hoga.
        // Sirf asal disabled/banned accounts block hain (agar kabhi set hon to).
        if (in_array((string)($target['status'] ?? ''), ['Inactive', 'Disabled', 'Banned'], true)) {
            flash('error', 'Ye user disabled hai — switch nahi ho sakta.');
            redirect_to(url('dashboard'));
        }
        audit_log('profile_switch_start', 'admin=' . $adminId . ' target=' . (int)$target['id'] . ' (' . $target['username'] . ')');
        $_SESSION['__imp_admin'] = $adminId;
        $_SESSION['__imp_target'] = (int)$target['id'];
        $_SESSION['__imp_at'] = time();
        $_SESSION['uid'] = (int)$target['id'];
        session_regenerate_id(true);
        flash('success', 'Ab aap ' . $target['username'] . ' ke roop me dekh rahe hain (Admin view). Wapas jaane ke liye upar banner se "Back to Admin" dabayein.');
        redirect_to(url('dashboard'));
    }
    if ($impAction === 'unswitch_user') {
        $adminId = (int)($_SESSION['__imp_admin'] ?? 0);
        $targetId = (int)($_SESSION['__imp_target'] ?? 0);
        $adminUser = $adminId > 0 ? find_user($adminId) : null;
        unset($_SESSION['__imp_admin'], $_SESSION['__imp_target'], $_SESSION['__imp_at']);
        if (!$adminUser || (($adminUser['role'] ?? '') !== 'Admin')) {
            flash('error', 'Admin session valid nahi hai — dobara login karein.');
            redirect_to(login_url());
        }
        audit_log('profile_switch_end', 'admin=' . $adminId . ' target=' . $targetId);
        $_SESSION['uid'] = $adminId;
        session_regenerate_id(true);
        flash('success', 'Wapas Admin account par aa gaye.');
        redirect_to(url('dashboard'));
    }
}

/* ---------- Online heartbeat ---------- */
if (empty($GLOBALS['__db_error'])) {
    touch_last_seen();
}

/* ---------- Request helpers ---------- */
function post_str(string $key, string $default = ''): string
{
    return trim((string)($_POST[$key] ?? $default));
}

function post_int(string $key, int $default = 0): int
{
    return (int)($_POST[$key] ?? $default);
}

function post_float(string $key, float $default = 0): float
{
    return (float)($_POST[$key] ?? $default);
}

function safe_date(?string $value): ?string
{
    if (!$value) return null;
    $ts = strtotime($value);
    return $ts ? date('Y-m-d', $ts) : null;
}

function safe_time(?string $value): ?string
{
    if (!$value) return null;
    if (preg_match('/^\d{1,2}:\d{2}/', $value)) {
        return date('H:i', strtotime($value));
    }
    $ts = strtotime($value);
    return $ts ? date('H:i', $ts) : null;
}

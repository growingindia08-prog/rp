<?php
/**
 * RP Master CRM — Database Setup Wizard (standalone, key protected)
 * -----------------------------------------------------------------
 * USE:  https://yoursite.com/db-setup.php?key=rpcheck123
 *
 * Kaam:
 *  1. Hostinger/XAMPP ke DB details daalein
 *  2. Ye tool server se connect karke aapki SAARI databases list karta hai
 *  3. Har database me kitne users/clients hain wo dikhata hai (purana data pehchanne ke liye)
 *  4. Ek click me config.php update kar deta hai (backup storage/ me)
 *
 * !! Kaam hone ke baad is file ko server se DELETE kar dein !!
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
    // 3) App me logged-in Admin → seedha andar (error page / settings ke buttons isi par chalte hain).
    //    Editor/User ke liye key hi zaroori rahegi.
    if (session_status() === PHP_SESSION_NONE) {
        @session_name('RPSESSID');
        @session_start();
    }
    if (!empty($_SESSION['uid']) && (($_SESSION['role'] ?? '') === 'Admin')) return true;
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
if (session_status() === PHP_SESSION_NONE) { session_start(); }

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function post($k, $d = '') { return trim((string)($_POST[$k] ?? $d)); }
function step_url($step) { return 'db-setup.php?key=' . urlencode($GLOBALS['KEY']) . '&step=' . urlencode($step); }

$configPath = __DIR__ . '/config.php';
$storageDir = __DIR__ . '/storage';
$cfg = is_file($configPath) ? @include $configPath : [];
$currentDb = is_array($cfg) && isset($cfg['db']) ? $cfg['db'] : [];

$step  = (string)($_GET['step'] ?? '1');
$msg   = null;   // ['type' => ok|bad, 'text' => ...]
$error = null;

/* Abhi app kis database par chal rahi hai (wizard khulte hi status) */
$currentStatus = ['ok' => false, 'code' => 0, 'msg' => 'test nahi hua'];
if (!empty($currentDb)) {
    $hostP = (string)($currentDb['host'] ?? 'localhost');
    $portP = (int)($currentDb['port'] ?? 3306);
    $tryHosts = [$hostP];
    if (strcasecmp($hostP, 'localhost') === 0) $tryHosts[] = '127.0.0.1';
    if ($hostP === '127.0.0.1') $tryHosts[] = 'localhost';
    foreach ($tryHosts as $hP) {
        $rP = try_connect($hP, $portP, (string)($currentDb['database'] ?? ''), (string)($currentDb['username'] ?? ''), (string)($currentDb['password'] ?? ''));
        if ($rP['ok']) { $currentStatus = ['ok' => true, 'code' => 0, 'msg' => $hP . ':' . $portP . ' · ' . (string)($currentDb['database'] ?? '')]; break; }
        $codeP = 0;
        foreach ([1045, 1049, 1044, 2002] as $cP) { if (strpos((string)$rP['error'], (string)$cP) !== false) { $codeP = $cP; break; } }
        $currentStatus = ['ok' => false, 'code' => $codeP, 'msg' => (string)$rP['error']];
    }
}

/* ---------------- Step 2 : database list ---------------- */
$serverConn = null;
$serverCreds = [
    'host' => post('host', $currentDb['host'] ?? 'localhost'),
    'port' => (int)post('port', (string)($currentDb['port'] ?? 3306)),
    'username' => post('username', $currentDb['username'] ?? ''),
    'password' => (string)($_POST['password'] ?? ($currentDb['password'] ?? '')),
];
if ($serverCreds['port'] <= 0) $serverCreds['port'] = 3306;

/* Hostinger/shared-hosting ka account prefix (jaise uXXXXXXX) — file path se khud detect hota hai.
   Isse user ko poora naam type nahi karna padta: hum {prefix}_rpcrm suggest kar dete hain. */
$accountPrefix = '';
if (preg_match('#/home/([a-z]{1,3}\d{5,})/#i', __DIR__ . '/', $pm)) {
    $accountPrefix = $pm[1];
} else {
    $cu = @get_current_user();
    if (is_string($cu) && preg_match('/^[a-z]{1,3}\d{5,}$/i', $cu)) $accountPrefix = $cu;
}
$suggestUser = (string)$serverCreds['username'];
if ($accountPrefix !== '') {
    if ($suggestUser === '' || strtolower($suggestUser) === 'root') {
        $suggestUser = $accountPrefix . '_rpcrm';
    } elseif (!str_contains($suggestUser, '_')) {
        // adhura naam (jaise sirf "rpcrm") — prefix khud lagao
        $suggestUser = $accountPrefix . '_' . ltrim($suggestUser, '_');
    }
}

$databases = [];
$canList = false;

function try_connect(string $host, int $port, string $dbname, string $user, string $pass): array
{
    $dsn = "mysql:host={$host};port={$port}" . ($dbname !== '' ? ";dbname={$dbname}" : '') . ";charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 6,
        ]);
        return ['ok' => true, 'pdo' => $pdo, 'error' => null];
    } catch (Throwable $e) {
        return ['ok' => false, 'pdo' => null, 'error' => $e->getMessage()];
    }
}

/* Naya database banane ka request */
if ($step === '2' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['do'] ?? '') === 'createdb') {
    if (!csrf_ok()) {
        $error = 'Security token purana ho gaya — form dobara submit karein.';
    } else {
        $newDb = preg_replace('/[^A-Za-z0-9_\-]/', '', post('new_db'));
        if ($newDb === '' || strlen($newDb) < 2) {
            $error = 'Database ka naam valid likhein (letters, numbers, _ ya -).';
        } else {
            $r0 = try_connect($serverCreds['host'], $serverCreds['port'], '', $serverCreds['username'], $serverCreds['password']);
            if (!$r0['ok']) {
                $error = 'Server se connect nahi hua: ' . $r0['error'];
            } else {
                try {
                    $r0['pdo']->exec('CREATE DATABASE IF NOT EXISTS `' . $newDb . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    $msg = 'Database "' . $newDb . '" ban gaya (ya pehle se tha). Ab neeche list me se chunein.';
                } catch (Throwable $e) {
                    $error = 'Database nahi bana: ' . $e->getMessage() . ' — Hostinger par database sirf hPanel se banta hai (user ko CREATE permission nahi hoti).';
                }
            }
        }
    }
}

/* Login POST (step 1 → 2) */
if ($step === '2' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['do'] ?? '') !== 'createdb') {
    $res = try_connect($serverCreds['host'], $serverCreds['port'], '', $serverCreds['username'], $serverCreds['password']);
    if (!$res['ok']) {
        $error = 'Server se connect nahi hua: ' . $res['error'];
        $step = '1';
    } else {
        $serverConn = $res['pdo'];
        try {
            foreach ($serverConn->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN) as $dbname) {
                if (in_array($dbname, ['information_schema', 'performance_schema', 'mysql', 'sys'], true)) continue;
                $row = ['name' => $dbname, 'users' => null, 'clients' => null, 'has_crm' => false];
                try {
                    $t = $res['pdo']->query("SHOW TABLES FROM `{$dbname}`")->fetchAll(PDO::FETCH_COLUMN);
                    $row['has_crm'] = in_array('users', $t, true);
                    if ($row['has_crm']) {
                        $row['users'] = (int)$res['pdo']->query("SELECT COUNT(*) FROM `{$dbname}`.users")->fetchColumn();
                        if (in_array('clients', $t, true)) {
                            $row['clients'] = (int)$res['pdo']->query("SELECT COUNT(*) FROM `{$dbname}`.clients")->fetchColumn();
                        }
                    }
                } catch (Throwable $e) {
                    // kisi DB ka access na ho to ignore
                }
                $databases[] = $row;
            }
            $canList = true;
            usort($databases, function ($a, $b) { return ($b['users'] ?? -1) <=> ($a['users'] ?? -1); });
        } catch (Throwable $e) {
            $error = 'DB list nahi mil payi (' . $e->getMessage() . ') — niche database ka naam manually likh dein.';
            $canList = false;
            $step = '2';
        }
        $_SESSION['dbsetup_creds'] = $serverCreds;
        // Agar sirf ek hi CRM database mila to usko pre-select kar dein
        if (count($databases) === 1) {
            // user confirm karega
        }
    }
}

if ($step === '2' && !$serverConn && !empty($_SESSION['dbsetup_creds'])) {
    $serverCreds = $_SESSION['dbsetup_creds'];
    $res = try_connect($serverCreds['host'], $serverCreds['port'], '', $serverCreds['username'], $serverCreds['password']);
    if ($res['ok']) {
        $serverConn = $res['pdo'];
        try {
            foreach ($serverConn->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN) as $dbname) {
                if (in_array($dbname, ['information_schema', 'performance_schema', 'mysql', 'sys'], true)) continue;
                $row = ['name' => $dbname, 'users' => null, 'clients' => null, 'has_crm' => false];
                try {
                    $t = $res['pdo']->query("SHOW TABLES FROM `{$dbname}`")->fetchAll(PDO::FETCH_COLUMN);
                    $row['has_crm'] = in_array('users', $t, true);
                    if ($row['has_crm']) {
                        $row['users'] = (int)$res['pdo']->query("SELECT COUNT(*) FROM `{$dbname}`.users")->fetchColumn();
                        if (in_array('clients', $t, true)) {
                            $row['clients'] = (int)$res['pdo']->query("SELECT COUNT(*) FROM `{$dbname}`.clients")->fetchColumn();
                        }
                    }
                } catch (Throwable $e) {}
                $databases[] = $row;
            }
            $canList = true;
            usort($databases, function ($a, $b) { return ($b['users'] ?? -1) <=> ($a['users'] ?? -1); });
        } catch (Throwable $e) {
            $canList = false;
        }
    }
}

/* ---------------- Step 3 : confirm + save ---------------- */
$chosenDb = post('database');
$chosenConn = null;
$chosenInfo = null;

if ($step === '3') {
    $creds = $_SESSION['dbsetup_creds'] ?? $serverCreds;
    $serverCreds = [
        'host' => $creds['host'] ?? 'localhost',
        'port' => (int)($creds['port'] ?? 3306),
        'username' => $creds['username'] ?? '',
        'password' => $creds['password'] ?? '',
    ];
    $res = try_connect($serverCreds['host'], $serverCreds['port'], $chosenDb, $serverCreds['username'], $serverCreds['password']);
    if (!$res['ok']) {
        $error = 'Is database se connect nahi hua: ' . $res['error'];
        $step = '1';
    } else {
        $chosenConn = $res['pdo'];
        $chosenInfo = ['users' => [], 'clients' => null, 'tables' => []];
        try {
            $chosenInfo['tables'] = $chosenConn->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('users', $chosenInfo['tables'], true)) {
                $chosenInfo['users'] = $chosenConn->query('SELECT id, userid, username, role, status FROM users ORDER BY id LIMIT 30')->fetchAll();
            }
            if (in_array('clients', $chosenInfo['tables'], true)) {
                $chosenInfo['clients'] = (int)$chosenConn->query('SELECT COUNT(*) FROM clients')->fetchColumn();
            }
        } catch (Throwable $e) {}

        /* ---- Save config.php ---- */
        if (($_POST['do'] ?? '') === 'save' && csrf_ok()) {
            $pairs = [
                'driver'   => 'mysql',
                'host'     => $serverCreds['host'],
                'port'     => (int)$serverCreds['port'],
                'database' => $chosenDb,
                'username' => $serverCreds['username'],
                'password' => $serverCreds['password'],
            ];
            $result = dbsetup_save_config($configPath, $pairs, post('no_fallback') === '1');
            if ($result !== true) {
                $error = (string)$result;
            } else {
                $msg = 'config.php update ho gaya — database: ' . $chosenDb . '.';
                if (post('del_sqlite') === '1') {
                    foreach ([$storageDir . '/crm.sqlite', $storageDir . '/crm.sqlite-wal', $storageDir . '/crm.sqlite-shm'] as $f) {
                        if (is_file($f)) @unlink($f);
                    }
                }
                // Naya config turant test karo
                $savedCfg = @include $configPath;
                $testHost = (string)($savedCfg['db']['host'] ?? '');
                $testPort = (int)($savedCfg['db']['port'] ?? 3306);
                $testDb   = (string)($savedCfg['db']['database'] ?? '');
                $testUser = (string)($savedCfg['db']['username'] ?? '');
                $testPass = (string)($savedCfg['db']['password'] ?? '');
                $tRes = try_connect($testHost, $testPort, $testDb, $testUser, $testPass);
                if (!$tRes['ok'] && strcasecmp($testHost, 'localhost') === 0) {
                    $tRes = try_connect('127.0.0.1', $testPort, $testDb, $testUser, $testPass);
                }
                if (!empty($tRes['ok'])) {
                    $msg .= ' ✅ Test pass — database connected. Ab site kholein aur login karein.';
                    $currentStatus = ['ok' => true, 'code' => 0, 'msg' => $testHost . ' · ' . $testDb];
                } else {
                    $error = 'config.php save ho gaya, par connection test FAIL hua: ' . (string)$tRes['error']
                        . ' — check-db.php me poori wajah dekhein.';
                }
                $currentDb = $pairs + [
                    'auto_fallback_sqlite' => post('no_fallback') !== '1',
                    'create_database'      => false,
                ];
            }
        }
    }
}

/** config.php ke 'db' => [...] block me safely values likhein (poore file me blind replace nahi) */
function dbsetup_save_config(string $path, array $pairs, bool $disableFallback)
{
    if (!is_file($path)) return 'config.php mili nahi.';
    if (!is_writable($path)) return 'config.php writable nahi hai — file permission 644 karein, ya neeche diya code manually paste karein.';
    $src = (string)@file_get_contents($path);
    if ($src === '') return 'config.php padhi nahi ja saki.';

    if (!preg_match("/'db'\s*=>\s*\[/", $src, $m, PREG_OFFSET_CAPTURE)) {
        return "config.php me 'db' => [ ... ] block nahi mila — manual paste karein.";
    }
    $start = $m[0][1] + strlen($m[0][0]);
    $depth = 1; $i = $start; $len = strlen($src); $inStr = false; $quote = '';
    while ($i < $len && $depth > 0) {
        $ch = $src[$i];
        if ($inStr) {
            if ($ch === '\\') { $i += 2; continue; }
            if ($ch === $quote) $inStr = false;
        } else {
            if ($ch === "'" || $ch === '"') { $inStr = true; $quote = $ch; }
            elseif ($ch === '[') $depth++;
            elseif ($ch === ']') $depth--;
        }
        $i++;
    }
    if ($depth !== 0) return "config.php ka 'db' block theek se nahi mila — manual paste karein.";

    $body = substr($src, $start, $i - $start - 1);
    $tail = substr($src, $i - 1);

    $settings = $pairs;
    $socketVal = trim((string)($_POST['socket'] ?? ''));
    if ($socketVal !== '') $settings['socket'] = $socketVal;
    $settings['auto_fallback_sqlite'] = $disableFallback ? false : true;
    $settings['create_database'] = false;

    foreach ($settings as $key => $value) {
        $found = false;
        $body = preg_replace_callback("/('[a-z_]+'|\"[a-z_]+\")\s*=>\s*([^,\n]+),?/i", function ($mm) use ($key, $value, &$found) {
            $k = trim($mm[1], "'\"");
            if ($k !== $key) return $mm[0];
            $found = true;
            if (is_bool($value)) $val = $value ? 'true' : 'false';
            elseif (is_int($value)) $val = (string)$value;
            else $val = var_export((string)$value, true);
            return $mm[1] . ' => ' . $val . ',';
        }, $body);
        if (!$found) {
            if (is_bool($value)) $val = $value ? 'true' : 'false';
            elseif (is_int($value)) $val = (string)$value;
            else $val = var_export((string)$value, true);
            $body = rtrim($body, " \t\n") . "\n        '" . $key . "' => " . $val . ",\n    ";
        }
    }

    $updated = substr($src, 0, $start) . $body . $tail;

    try { token_get_all($updated, TOKEN_PARSE); }
    catch (Throwable $e) { return 'Naya config syntax check me fail hua — manual paste karein.'; }

    @file_put_contents(dirname($path) . '/storage/config-backup-' . date('Ymd-His') . '.txt', $src);
    if (@file_put_contents($path, $updated) === false) {
        return 'config.php me likha nahi ja saka (permission) — neeche diya code manually paste karein.';
    }
    return true;
}

function csrf_ok(): bool
{
    if (empty($_SESSION['dbsetup_csrf'])) $_SESSION['dbsetup_csrf'] = bin2hex(random_bytes(16));
    return hash_equals($_SESSION['dbsetup_csrf'], (string)($_POST['_t'] ?? ''));
}
if (empty($_SESSION['dbsetup_csrf'])) $_SESSION['dbsetup_csrf'] = bin2hex(random_bytes(16));
$csrf = $_SESSION['dbsetup_csrf'];
?><!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Database Setup — RP Master CRM</title>
<style>
    *{box-sizing:border-box}
    body{margin:0;padding:26px 16px 60px;font-family:-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:#f3f5fb;color:#1c2340}
    .wrap{max-width:820px;margin:0 auto}
    h1{font-size:20px;margin:0 0 4px}
    .sub{color:#6b7391;font-size:13px;margin-bottom:20px}
    .steps{display:flex;gap:8px;margin-bottom:18px;flex-wrap:wrap}
    .steps div{flex:1;min-width:180px;background:#fff;border:1px solid #e4e8f4;border-radius:12px;padding:10px 12px;font-size:12.5px;color:#6b7391}
    .steps div.on{border-color:#4f46e5;color:#312e81;font-weight:700;background:#eef0ff}
    .card{background:#fff;border:1px solid #e4e8f4;border-radius:14px;padding:18px 20px;margin-bottom:16px;box-shadow:0 2px 10px rgba(20,30,80,.04)}
    .card h2{font-size:13px;text-transform:uppercase;letter-spacing:.04em;color:#6b7391;margin:0 0 14px}
    label{display:block;font-size:13px;font-weight:600;margin:12px 0 5px}
    .hint{font-size:12px;color:#6b7391;margin-top:4px}
    input[type=text],input[type=password],input[type=number],select{width:100%;padding:10px 12px;border:1px solid #d6dbec;border-radius:10px;font-size:14px;background:#fff}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    button,.btn{display:inline-block;margin-top:16px;padding:11px 18px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font-size:14px;font-weight:700;cursor:pointer;text-decoration:none}
    button:hover{background:#4338ca}
    .btn-ghost{background:#fff;color:#312e81;border:1px solid #c9cfee}
    .ok{background:#e9f9f0;border:1px solid #9fe0bd;color:#0d6b3f;padding:12px 14px;border-radius:10px;font-size:13.5px;margin-bottom:14px;line-height:1.55}
    .bad{background:#fdecec;border:1px solid #f3b3b3;color:#8a1c1c;padding:12px 14px;border-radius:10px;font-size:13.5px;margin-bottom:14px;line-height:1.55}
    .warn{background:#fff8e6;border:1px solid #f0d48a;color:#7a5a06;padding:12px 14px;border-radius:10px;font-size:13px;line-height:1.55;margin-bottom:16px}
    code{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;background:#f4f6fd;padding:1px 5px;border-radius:5px}
    table{width:100%;border-collapse:collapse;font-size:13px}
    th,td{text-align:left;padding:8px 10px;border-bottom:1px solid #eef0f8}
    th{color:#6b7391;font-size:11.5px;text-transform:uppercase;letter-spacing:.03em}
    .pill{display:inline-block;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:700;background:#e8ecfb;color:#3b3fa8}
    .pill.green{background:#d9f6e6;color:#0d6b3f}
    .pill.grey{background:#eef0f8;color:#6b7391}
    .muted{color:#6b7391;font-size:12.5px}
    .radio-row{display:flex;gap:12px;align-items:flex-start;padding:10px;border:1px solid #e4e8f4;border-radius:10px;margin-bottom:8px;cursor:pointer}
    .radio-row:hover{border-color:#4f46e5;background:#fafbff}
    .radio-row input{margin-top:3px}
    .radio-main{font-size:13.5px;font-weight:600}
    .radio-sub{font-size:12px;color:#6b7391}
    pre{background:#1e2233;color:#dbe3ff;padding:14px;border-radius:10px;overflow:auto;font-size:12.5px;line-height:1.5}
    .danger{background:#fff1f1;border:1px solid #f0b9b9;color:#8a1c1c;border-radius:10px;padding:10px 14px;font-size:12.5px}
</style>
</head>
<body>
<div class="wrap">
    <h1>Database Setup Wizard</h1>
    <div class="sub">RP Master CRM — MySQL details test karein aur ek click me <code>config.php</code> me save karein.</div>

    <?php if (!empty($currentDb) && isset($currentDb['database'])): ?>
      <div class="<?= $currentStatus['ok'] ? 'ok' : 'bad' ?>" style="margin-bottom:14px">
        <?php if ($currentStatus['ok']): ?>
          <b>✔ App abhi connect hai:</b> <code><?= h($currentStatus['msg']) ?></code>
        <?php else: ?>
          <b>✖ Abhi connection nahi hai</b> (config: <code><?= h((string)($currentDb['host'] ?? '')) ?></code> ·
          DB <code><?= h((string)($currentDb['database'] ?? '')) ?></code> ·
          user <code><?= h((string)($currentDb['username'] ?? '')) ?></code>).<br>
          <span style="font-size:12.5px"><?= h(mb_substr((string)$currentStatus['msg'], 0, 260)) ?></span>
        <?php endif; ?>
        — <a href="check-db.php">DB Doctor</a>
      </div>
    <?php endif; ?>

    <div class="steps">
        <div class="<?= $step === '1' ? 'on' : '' ?>">1 · Server login</div>
        <div class="<?= $step === '2' ? 'on' : '' ?>">2 · Database chunein</div>
        <div class="<?= $step === '3' ? 'on' : '' ?>">3 · Save</div>
    </div>

    <?php if ($msg): ?><div class="ok"><?= h($msg) ?> <a href="<?= h(base_url_guess()) ?>">Site kholein →</a></div><?php endif; ?>
    <?php if ($error): ?><div class="bad"><?= h($error) ?></div><?php endif; ?>

    <?php if ($step === '1'): ?>
        <div class="card">
            <h2>Step 1 — MySQL server details</h2>
            <?php if (empty($currentStatus['ok'])): ?>
            <div class="warn" style="border-left:3px solid #4f46e5">
                <b>Sabse pehle hPanel me database banayein (1 minute):</b><br>
                <b>hPanel → Websites → apni site → Manage → left sidebar me “Management” → Databases</b>
                → section <b>“Create a New MySQL Database And Database User”</b>:
                database ka naam, username aur password daalein → <b>Create</b>.<br>
                <span style="font-size:12.5px">(Purane hPanel me: <b>Databases → MySQL Databases</b>. Dono jagah same kaam hota hai.)</span>
            </div>
            <?php endif; ?>
            <?php if ($accountPrefix !== ''): ?>
            <div class="ok" style="margin-bottom:10px">
                Aapka hosting prefix: <code><?= h($accountPrefix) ?></code> — isliye DB aur user ka poora naam
                <code><?= h($accountPrefix) ?>_rpcrm</code> jaisa hoga. Neeche username pehle se bhar diya hai.
            </div>
            <?php endif; ?>
            <div class="warn">Sirf <b>2 cheezein</b> chahiye: <b>DB username</b> aur <b>password</b>.
                (Database step 2 me list se chuna jayega.) Hostinger par <code>root</code> kabhi kaam nahi karta.</div>
            <form method="post" action="<?= h(step_url('2')) ?>">
                <input type="hidden" name="_t" value="<?= h($csrf) ?>">
                <div class="grid">
                    <div>
                        <label>Host</label>
                        <input type="text" name="host" value="<?= h($serverCreds['host']) ?>" placeholder="localhost" required>
                        <div class="hint">Hostinger par <code>localhost</code></div>
                    </div>
                    <div>
                        <label>Port</label>
                        <input type="number" name="port" value="<?= (int)$serverCreds['port'] ?>" placeholder="3306">
                        <div class="hint">Aksar 3306</div>
                    </div>
                </div>
                <label>DB Username (hPanel → Databases me jo user banaya)</label>
                <input type="text" name="username" id="dbsUser" value="<?= h($suggestUser) ?>" placeholder="u12345678_rpcrm" required autocomplete="off"
                       data-prefix="<?= h($accountPrefix) ?>"
                       onblur="var v=this.value.trim(), p=this.dataset.prefix; if(v && p && v.indexOf('_')<0 && !/^root$/i.test(v)) this.value=p+'_'+v; else this.value=v;">
                <div class="hint">Sirf <code>rpcrm</code> likh dein to prefix apne aap lag jayega — naam ek baar check kar lein.</div>
                <label>DB Password</label>
                <input type="password" name="password" value="<?= h($serverCreds['password']) ?>" placeholder="Hostinger DB password (account password nahi)">
                <div class="hint">Password bhool gaye? hPanel → Databases → apne DB user ke saamne <b>Change password</b>.</div>
                <label>Socket (optional — sirf tab bharein jab host kahe)</label>
                <input type="text" name="socket" value="<?= h((string)($currentDb['socket'] ?? '')) ?>" placeholder="/var/run/mysqld/mysqld.sock">
                <div class="hint">95% cases me khaali chhod dein. Shared hosting par kabhi zaroori hota hai.</div>
                <button type="submit">Connect karein →</button>
            </form>
        </div>

    <?php elseif ($step === '2'): ?>
        <div class="card">
            <h2>Step 2 — Database chunein</h2>
            <p class="muted" style="margin-top:0">Server se connect ho gaya ✅ Ab wo database chunein jisme <b>aapka purana data</b> hai.
                Neeche har database me users/clients ki ginti dikh rahi hai — jisme aapke clients dikhein, wahi sahi hai.</p>

            <?php if ($databases): ?>
                <form method="post" action="<?= h(step_url('3')) ?>">
                    <input type="hidden" name="_t" value="<?= h($csrf) ?>">
                    <?php foreach ($databases as $d): ?>
                        <label class="radio-row">
                            <input type="radio" name="database" value="<?= h($d['name']) ?>" <?= ($d['name'] === ($currentDb['database'] ?? '') || count($databases) === 1) ? 'checked' : '' ?> required>
                            <span>
                                <span class="radio-main"><?= h($d['name']) ?></span>
                                <?php if ($d['has_crm']): ?>
                                    <span class="pill green">CRM data</span>
                                <?php else: ?>
                                    <span class="pill grey">CRM tables nahi</span>
                                <?php endif; ?>
                                <br>
                                <span class="radio-sub">
                                    <?php if ($d['has_crm']): ?>
                                        Users: <b><?= (int)$d['users'] ?></b><?php if ($d['clients'] !== null): ?> · Clients: <b><?= (int)$d['clients'] ?></b><?php endif; ?>
                                    <?php else: ?>
                                        Is database me RD Master CRM ki tables nahi hain (import karna padega)
                                    <?php endif; ?>
                                </span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <button type="submit">Aage badhein →</button>
                </form>
            <?php else: ?>
                <div class="bad">Database list nahi mil payi (account ke paas SHOW DATABASES permission nahi hai). Neeche naam manually likh dein:</div>
                <form method="post" action="<?= h(step_url('3')) ?>">
                    <input type="hidden" name="_t" value="<?= h($csrf) ?>">
                    <label>Database name</label>
                    <input type="text" name="database" value="<?= h($currentDb['database'] ?? '') ?>" placeholder="u12345678_rpcrm" required>
                    <button type="submit">Aage badhein →</button>
                </form>
            <?php endif; ?>

            <div class="divider" style="margin:18px 0;border-top:1px solid #eef0f8"></div>
            <p class="muted" style="margin:0 0 8px"><b>Database hi nahi bana?</b> Yahan naam likh kar ek click me bana lein
                (user ke paas create permission hona chahiye):</p>
            <form method="post" action="<?= h(step_url('2')) ?>">
                <input type="hidden" name="_t" value="<?= h($csrf) ?>">
                <input type="hidden" name="host" value="<?= h($serverCreds['host']) ?>">
                <input type="hidden" name="port" value="<?= (int)$serverCreds['port'] ?>">
                <input type="hidden" name="username" value="<?= h($serverCreds['username']) ?>">
                <input type="hidden" name="password" value="<?= h($serverCreds['password']) ?>">
                <input type="hidden" name="do" value="createdb">
                <div class="grid">
                    <div>
                        <label>Naya database ka naam</label>
                        <input type="text" name="new_db" placeholder="u12345678_rpcrm" pattern="[A-Za-z0-9_\-]{2,64}" required>
                    </div>
                    <div style="display:flex;align-items:flex-end">
                        <button type="submit" style="margin-top:0">Database banayein</button>
                    </div>
                </div>
                <div class="hint">Hostinger par database hPanel se banane par naam apne aap <code>u12345678_</code> se shuru hota hai — wahi prefix yahan bhi lagayein.</div>
            </form>
        </div>

    <?php elseif ($step === '3' && $chosenConn): ?>
        <div class="card">
            <h2>Step 3 — Confirm &amp; save</h2>
            <div class="ok" style="margin-bottom:14px">
                <b>Connect ho gaya:</b> <code><?= h($serverCreds['host']) ?></code> · database <code><?= h($chosenDb) ?></code>
                · users <b><?= count($chosenInfo['users']) ?></b>
                <?php if ($chosenInfo['clients'] !== null): ?> · clients <b><?= (int)$chosenInfo['clients'] ?></b><?php endif; ?>
            </div>

            <?php if ($chosenInfo['users']): ?>
                <table>
                    <tr><th>ID</th><th>Login User ID</th><th>Naam</th><th>Role</th><th>Status</th></tr>
                    <?php foreach ($chosenInfo['users'] as $u): ?>
                        <tr>
                            <td><?= (int)$u['id'] ?></td>
                            <td><code><?= h($u['userid']) ?></code></td>
                            <td><?= h($u['username']) ?></td>
                            <td><span class="pill"><?= h($u['role']) ?></span></td>
                            <td><?= h($u['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <p class="hint">Yahi users login kar sakte hain — inke purane password hi chalenge.</p>
            <?php else: ?>
                <div class="warn">Is database me <code>users</code> table khaali hai / nahi hai.
                    Agar aap purana data dhundh rahe hain to wapas jaakar koi doosra database chunein.</div>
            <?php endif; ?>

            <form method="post" action="<?= h(step_url('3')) ?>" style="margin-top:14px">
                <input type="hidden" name="_t" value="<?= h($csrf) ?>">
                <input type="hidden" name="do" value="save">
                <input type="hidden" name="database" value="<?= h($chosenDb) ?>">
                <label class="radio-row" style="border:0;padding:0">
                    <input type="checkbox" checked onclick="return false">
                    <span><span class="radio-main">config.php isi database par set karein</span>
                    <span class="radio-sub">Host <?= h($serverCreds['host']) ?> · DB <?= h($chosenDb) ?> · User <?= h($serverCreds['username']) ?></span></span>
                </label>
                <label class="radio-row">
                    <input type="checkbox" name="no_fallback" value="1" checked>
                    <span><span class="radio-main">SQLite fallback band karein (recommended)</span>
                    <span class="radio-sub">MySQL fail hone par app chup-chaap doosri file par nahi chalega — saaf error dikhega</span></span>
                </label>
                <label class="radio-row">
                    <input type="checkbox" name="del_sqlite" value="1">
                    <span><span class="radio-main">Purani temporary <code>storage/crm.sqlite</code> file delete karein</span>
                    <span class="radio-sub">Usme sirf demo data hai (aapka asli data MySQL me hai) — delete karna safe hai</span></span>
                </label>
                <button type="submit">config.php save karein</button>
                <a class="btn btn-ghost" href="<?= h(step_url('1')) ?>">← Wapas</a>
            </form>

            <div class="divider" style="margin:20px 0"></div>
            <p class="muted" style="margin:0 0 6px">Manual paste karna ho to <code>config.php</code> ke <code>'db' =&gt; [...]</code> me ye values daalein:</p>
            <pre>'driver'   => 'mysql',
'host'     => '<?= h($serverCreds['host']) ?>',
'port'     => <?= (int)$serverCreds['port'] ?>,
'database' => '<?= h($chosenDb) ?>',
'username' => '<?= h($serverCreds['username']) ?>',
'password' => '<?= h($serverCreds['password']) ?>',</pre>

    <?php else: ?>
        <div class="card">
            <h2>Shuru karein</h2>
            <p class="muted" style="margin-top:0">Ye wizard aapki Hostinger (ya XAMPP) MySQL details leta hai, connection test karta hai,
                aapki saari databases list karta hai aur ek click me <code>config.php</code> update kar deta hai.</p>
            <a class="btn" href="<?= h(step_url('1')) ?>">Start →</a>
        </div>
    <?php endif; ?>

    <div class="danger"><b>Security:</b> is tool se DB password dikhta hai — kaam ke baad <code>db-setup.php</code>,
        <code>check-db.php</code>, <code>reset-password.php</code> teeno files server se <b>delete</b> kar dein.</div>
</div>
</body>
</html>
<?php
function base_url_guess(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir . '/';
}

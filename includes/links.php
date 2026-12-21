<?php
/**
 * RP Master CRM — Link Privacy (URL obfuscation)
 * ------------------------------------------------------------------
 * Problem:  index.php?page=client&id=3  dekh kar hi pata chal jata hai ki
 *           kaunsa page khula hai aur kaun sa record (id) hai.
 * Solution: har internal link ek chhote, random, opaque token me badal jata hai:
 *               index.php?r=K7mQ2xP9aB
 *           Token ka matlab sirf server ke `route_tokens` table me hai.
 *           Token khud koi data nahi batata — na page ka naam, na id, na search
 *           term, na filter. Guess karna practically possible nahi (56^10).
 *
 * Safety:
 *   - Token sirf "kaunsa page + kaun se params" batata hai. Login / role / data
 *     permission sab pehle jaisa hi server par check hota hai — token se koi
 *     access bypass nahi hota.
 *   - Table na ho / DB down ho to code chup-chaap purane (plain) links par
 *     chala jata hai — app kabhi nahi tootta.
 *   - Settings → Link Privacy se ON/OFF ho sakta hai.
 */

if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

/** Token me sirf ye characters (0/O, 1/l jaisi confusing shapes nahi) */
function rp_token_alphabet(): string
{
    return 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
}

function rp_random_token(int $len = 10): string
{
    $alpha = rp_token_alphabet();
    $max = strlen($alpha) - 1;
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        try {
            $out .= $alpha[random_int(0, $max)];
        } catch (Throwable $e) {
            $out .= $alpha[mt_rand(0, $max)];
        }
    }
    return $out;
}

/** Link privacy chalu hai? (default ON) */
function rp_link_privacy_enabled(): bool
{
    try {
        return setting('link_privacy', '1') !== '0';
    } catch (Throwable $e) {
        return true;
    }
}

/** Canonical (stable) query string — key order fix, khaali values hatao */
function rp_canonical_query(array $q): string
{
    $clean = [];
    foreach ($q as $k => $v) {
        if (!is_scalar($v)) continue;
        $v = (string)$v;
        if ($v === '') continue;
        $clean[(string)$k] = $v;
    }
    ksort($clean);
    return http_build_query($clean);
}

/** route_tokens table — purane install me bhi ban jaye */
function ensure_route_tokens(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;
    try {
        $mysql = db_driver() === 'mysql';
        $pk  = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        db()->exec("CREATE TABLE IF NOT EXISTS route_tokens (
            id {$pk},
            token VARCHAR(24) NOT NULL,
            query_sig CHAR(40) NOT NULL,
            query_str TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE (token),
            UNIQUE (query_sig)
        ){$engine}");
    } catch (Throwable $e) {
        error_log('[RP-CRM] route_tokens: ' . $e->getMessage());
    }
}

/**
 * Query array => opaque token (get-or-create, deterministic per query).
 * Kuch bhi galat ho to '' return hota hai — caller plain URL use kar le.
 */
function route_token(array $query): string
{
    if (!rp_link_privacy_enabled()) return '';
    if (!function_exists('db_ready') || !db_ready()) return '';

    $canonical = rp_canonical_query($query);
    if ($canonical === '') return '';
    ensure_route_tokens();

    $sig = sha1($canonical);
    try {
        $stmt = db()->prepare("SELECT token FROM route_tokens WHERE query_sig = ? LIMIT 1");
        $stmt->execute([$sig]);
        $found = $stmt->fetchColumn();
        if ($found) return (string)$found;
    } catch (Throwable $e) {
        return '';
    }

    for ($try = 0; $try < 6; $try++) {
        $token = rp_random_token(10);
        try {
            db()->prepare("INSERT INTO route_tokens (token, query_sig, query_str, created_at) VALUES (?,?,?,?)")
                ->execute([$token, $sig, $canonical, now()]);
            rp_prune_tokens();
            return $token;
        } catch (Throwable $e) {
            // race / duplicate — pehle dekho koi saath me insert kar gaya kya
            try {
                $stmt = db()->prepare("SELECT token FROM route_tokens WHERE query_sig = ? LIMIT 1");
                $stmt->execute([$sig]);
                $found = $stmt->fetchColumn();
                if ($found) return (string)$found;
            } catch (Throwable $e2) {
                return '';
            }
        }
    }
    return '';
}

/** Table ko chhota rakho — bahut purane tokens kabhi kabhi delete */
function rp_prune_tokens(): void
{
    try {
        if (random_int(1, 40) !== 1) return;              // ~2.5% requests
        $cap  = 5000;
        $days = 90;

        // 1) Bahut purane tokens (90 din se zyada) — bookmark bhi purana ho chuka hoga
        $cut = date('Y-m-d H:i:s', time() - $days * 86400);
        db()->prepare("DELETE FROM route_tokens WHERE created_at < ?")->execute([$cut]);

        // 2) Phir bhi cap se zyada hain to sabse purane hatao
        $count = (int)db()->query("SELECT COUNT(*) FROM route_tokens")->fetchColumn();
        if ($count <= $cap) return;
        $keepIds = db()->query("SELECT id FROM route_tokens ORDER BY id DESC LIMIT {$cap}")->fetchAll(PDO::FETCH_COLUMN);
        if (!$keepIds) return;
        $place = implode(',', array_fill(0, count($keepIds), '?'));
        db()->prepare("DELETE FROM route_tokens WHERE id NOT IN ({$place})")->execute($keepIds);
    } catch (Throwable $e) {
        // pruning optional hai — ignore
    }
}

/** Token => query array (invalid => null) */
function route_lookup(string $token): ?array
{
    if ($token === '' || !preg_match('/^[A-Za-z0-9]{6,24}$/', $token)) return null;
    if (!function_exists('db_ready') || !db_ready()) return null;
    ensure_route_tokens();
    try {
        $stmt = db()->prepare("SELECT query_str FROM route_tokens WHERE token = ? LIMIT 1");
        $stmt->execute([$token]);
        $raw = $stmt->fetchColumn();
        if ($raw === false || $raw === null || $raw === '') return null;
        $out = [];
        parse_str((string)$raw, $out);
        return is_array($out) ? $out : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Request ke shuru me: agar URL me ?r=<token> hai to usko asli params me khol do.
 * Iske baad poora app bilkul normally chalta hai (q('page'), q('id')…).
 */
function rp_resolve_links(): void
{
    if (!isset($_GET['r'])) return;

    $rawToken = (string)$_GET['r'];
    $hadPlain = count(array_diff(array_keys($_GET), ['r'])) > 0;

    unset($_GET['r'], $_REQUEST['r']);

    $decoded = route_lookup($rawToken);
    if ($decoded === null) {
        $GLOBALS['__bad_link_token'] = true;
        return;
    }

    foreach ($decoded as $k => $v) {
        if (!is_scalar($v)) continue;
        $key = (string)$k;
        if (!preg_match('/^[A-Za-z0-9_]{1,24}$/', $key)) continue;
        $_GET[$key] = (string)$v;
        $_REQUEST[$key] = (string)$v;
    }

    $GLOBALS['__link_token']   = $rawToken;
    $GLOBALS['__link_had_plain'] = $hadPlain;
}

/**
 * Kya is request ko saaf (canonical) token URL par bhejna chahiye?
 * Haan:
 *   - plain  index.php?page=clients...            (purana bookmark / hardcoded link)
 *   - token + extra plain params  ?r=xx&q=Kunal    (GET form submit — search/filter)
 * Nahi:
 *   - pehle se saaf  ?r=xx
 *   - POST requests (form submit ka data chalta rahe)
 */
function rp_needs_canonical(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return false;
    if (!rp_link_privacy_enabled()) return false;
    if (empty($GLOBALS['__db_ready'])) return false;

    if (!empty($GLOBALS['__bad_link_token'])) return false;
    if (isset($GLOBALS['__link_token'])) {
        return !empty($GLOBALS['__link_had_plain']);
    }
    return isset($_GET['page']);
}

/**
 * Dead link (purana / expire) — logged-in user ko seedha dashboard bhej do,
 * warna "link valid nahi hai" page dikhao (koi data leak nahi).
 */
function rp_handle_dead_link(): void
{
    if (function_exists('is_logged_in') && is_logged_in()) {
        flash('warning', 'Ye link purana ho gaya tha (security ke liye links badalte rehte hain) — dashboard khol diya hai.');
        redirect('dashboard');
    }
    render_bad_link();
}

/** Khaali/invalid token ke liye page */
function render_bad_link(): void
{
    http_response_code(404);
    $app = e(setting('app_name', 'RP Master CRM'));
    $home = e(url('dashboard'));
    echo '<!DOCTYPE html><html lang="hi"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Link not valid · ' . $app . '</title>
    <style>
    *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(circle at 22% 18%,#e0e7ff,#f8fafc 62%);font-family:"Segoe UI",system-ui,sans-serif;padding:20px;color:#0f172a}
    .card{max-width:520px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:22px;box-shadow:0 30px 60px -30px rgba(15,23,42,.35);padding:40px;text-align:center}
    .icon{width:76px;height:76px;border-radius:22px;background:#eef2ff;color:#4f46e5;display:grid;place-items:center;margin:0 auto 22px}
    h1{font-size:21px;margin:0 0 10px}p{color:#64748b;font-size:14px;line-height:1.7;margin:0 0 6px}
    a{display:inline-block;margin-top:22px;text-decoration:none;font-size:13.5px;font-weight:600;padding:12px 22px;border-radius:11px;background:#4f46e5;color:#fff}
    </style></head><body><div class="card">
      <div class="icon"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg></div>
      <h1>Ye link valid nahi hai</h1>
      <p>Link purana ho gaya hai ya galat hai. Security ke liye har page ka apna private link hota hai.</p>
      <p>Neeche se dashboard kholein aur wahan se page dobara kholein.</p>
      <a href="' . $home . '">Dashboard kholein</a>
    </div></body></html>';
    exit;
}

/* ---------------- HTML me bhi page/user id mask ---------------- */

/** Per-install random salt (pehli baar automatically ban jata hai) */
function rp_mask_salt(): string
{
    static $salt = null;
    if ($salt !== null) return $salt;
    try {
        $v = (string)setting('mask_salt', '');
        if ($v === '') {
            $v = bin2hex(random_bytes(12));
            set_setting('mask_salt', $v);
        }
    } catch (Throwable $e) {
        $v = 'rp-fallback-salt';
    }
    return $salt = $v;
}

/** Chhota deterministic mask — page ka naam / user id source me na dikhe */
function rp_mask(string $value): string
{
    if ($value === '') return '';
    return substr(hash_hmac('sha256', $value, rp_mask_salt()), 0, 12);
}

/* ---------------- Security headers (har page par) ---------------- */

function rp_send_security_headers(): void
{
    if (headers_sent()) return;

    // PHP version / server signature hide
    header_remove('X-Powered-By');

    // Referrer: bahar wali site ko hamara URL na mile
    header('Referrer-Policy: same-origin');

    // Search engine / archive me kuch na jaye
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');

    header('X-Content-Type-Options: nosniff');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=()');
    header('Cross-Origin-Resource-Policy: same-origin');

    // Logged-in data browser cache me na bache (back button se purana data na dikhe)
    if (function_exists('is_logged_in') && is_logged_in()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    // HTTPS par HSTS
    if (function_exists('is_https') && is_https()) {
        header('Strict-Transport-Security: max-age=15552000; includeSubDomains');
    }
}

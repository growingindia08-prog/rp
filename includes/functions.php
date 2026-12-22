<?php
/**
 * Core helper functions
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

/** Default config + DB settings loader */
function cfg(?string $key = null, $default = null)
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config.php';
    }
    if ($key === null) return $config;
    $val = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($val) || !array_key_exists($part, $val)) return $default;
        $val = $val[$part];
    }
    return $val;
}

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;
    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    $dir = str_replace('\\', '/', dirname($script));
    if ($dir === '/' || $dir === '.' || $dir === '\\') $dir = '';
    return $base = rtrim($dir, '/');
}

/**
 * Internal page link.
 * Link Privacy ON ho to URL opaque token banta hai: index.php?r=K7mQ2xP9aB
 * (page ka naam, id, search term — kuch bhi URL me nahi dikhta)
 */
function url(string $page = 'dashboard', array $params = []): string
{
    $params = array_filter($params, fn($v) => $v !== null && $v !== '');
    $query = array_merge(['page' => $page], $params);

    if (function_exists('route_token')) {
        $token = route_token($query);
        if ($token !== '') {
            return base_url() . '/index.php?r=' . $token;
        }
    }
    return base_url() . '/index.php?' . http_build_query($query);
}

/** Poora URL (scheme + host) — public link share karne ke liye */
function absolute_url(string $path = '/intake.php'): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . base_url() . '/' . ltrim($path, '/');
}

function login_url(array $params = []): string
{
    if (!$params) return base_url() . '/login.php';
    if (function_exists('route_token')) {
        $token = route_token($params);
        if ($token !== '') return base_url() . '/login.php?r=' . $token;
    }
    return base_url() . '/login.php?' . http_build_query($params);
}

/**
 * Asset ka cache-buster.
 * Pehle ye config.php ke version par depend karta tha — update ke waqt log
 * purani config.php rakhte hain, to ?v= wahi reh jata hai aur browser/CDN
 * purani CSS dikhata reh jata hai (live par layout toota hua dikhta hai).
 * Ab tag seedha FILE ke content se banta hai — file badli, tag badla.
 */
function asset_tag(string $path): string
{
    static $tags = [];
    $path = ltrim($path, '/');
    if (isset($tags[$path])) return $tags[$path];

    $file = __DIR__ . '/../assets/' . $path;
    if (is_file($file)) {
        $hash = @sha1_file($file);
        $tags[$path] = substr(sha1(($hash ?: '') . '|' . @filesize($file) . '|' . @filemtime($file)), 0, 10);
    } else {
        $tags[$path] = substr(sha1((string)cfg('version', '1.0.0')), 0, 7);
    }
    return $tags[$path];
}

function asset(string $path): string
{
    return base_url() . '/assets/' . ltrim($path, '/') . '?v=' . asset_tag($path);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function redirect(string $page = 'dashboard', array $params = []): void
{
    header('Location: ' . url($page, $params));
    exit;
}

function redirect_to(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function flash_html(): string
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    if (!$items) return '';
    $html = '<div class="flash-stack">';
    foreach ($items as $f) {
        $type = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info';
        $icons = [
            'success' => '<path d="M20 6 9 17l-5-5"/>',
            'error'   => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>',
            'warning' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
            'info'    => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        ];
        $html .= '<div class="flash flash-' . $type . '" data-flash>'
            . '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $icons[$type] . '</svg>'
            . '<span>' . e($f['msg']) . '</span>'
            . '<button type="button" class="flash-close" aria-label="Close">&times;</button>'
            . '</div>';
    }
    $html .= '</div>';
    return $html;
}

/* ---------------- CSRF ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): bool
{
    $token = $_POST['_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($token) && $token !== '' && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function verify_csrf(): void
{
    if (!csrf_check()) {
        http_response_code(419);
        flash('error', 'Session expired. Please try again.');
        redirect('dashboard');
    }
}

/* ---------------- Dates / numbers ---------------- */

function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }

function fmt_date(?string $date, string $fallback = '—'): string
{
    if (!$date) return $fallback;
    $ts = strtotime($date);
    return $ts ? date('d M Y', $ts) : $fallback;
}

function fmt_datetime(?string $dt, string $fallback = '—'): string
{
    if (!$dt) return $fallback;
    $ts = strtotime($dt);
    return $ts ? date('d M Y, h:i A', $ts) : $fallback;
}

function fmt_time(?string $time, string $fallback = '—'): string
{
    if (!$time) return $fallback;
    $ts = strtotime($time);
    return $ts ? date('h:i A', $ts) : $fallback;
}

function time_ago(?string $dt): string
{
    if (!$dt) return '—';
    $ts = strtotime($dt);
    if (!$ts) return '—';
    $diff = time() - $ts;
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('d M', $ts);
}

function inr($amount, bool $decimals = false): string
{
    $amount = (float)$amount;
    $neg = $amount < 0;
    $amount = abs($amount);
    $int = (int)floor($amount);
    $dec = $decimals ? '.' . str_pad((string)round(($amount - $int) * 100), 2, '0', STR_PAD_LEFT) : '';

    $str = (string)$int;
    if (strlen($str) > 3) {
        $last3 = substr($str, -3);
        $rest = substr($str, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $str = $rest . ',' . $last3;
    }
    return ($neg ? '-' : '') . '₹' . $str . $dec;
}

function short_money($amount): string
{
    $a = (float)$amount;
    if ($a >= 10000000) return '₹' . rtrim(rtrim(number_format($a / 10000000, 2, '.', ''), '0'), '.') . ' Cr';
    if ($a >= 100000) return '₹' . rtrim(rtrim(number_format($a / 100000, 2, '.', ''), '0'), '.') . ' L';
    if ($a >= 1000) return '₹' . rtrim(rtrim(number_format($a / 1000, 1, '.', ''), '0'), '.') . 'K';
    return inr($a);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out ?: '?';
}

function avatar_color(string $seed): string
{
    $colors = ['#6366f1', '#8b5cf6', '#ec4899', '#f59e0b', '#10b981', '#0ea5e9', '#ef4444', '#14b8a6', '#f97316', '#64748b'];
    $i = crc32($seed) % count($colors);
    return $colors[$i];
}

/** User ki photo ka URL ('' matlab photo nahi hai) */
function user_photo_url(?array $user): string
{
    if (!$user || empty($user['photo'])) return '';
    $rel = ltrim((string)$user['photo'], '/');
    if ($rel === '') return '';
    $abs = __DIR__ . '/../' . $rel;
    if (!is_file($abs)) return '';
    return base_url() . '/' . $rel;
}

/**
 * Avatar HTML — photo ho to <img>, warna naam ke initials (purana look).
 * $sizeClass = 'avatar-sm' | 'avatar' | 'avatar-lg' | 'avatar-xl' | 'avatar-xs'
 */
function avatar_html(?array $user, string $sizeClass = 'avatar-sm'): string
{
    $name = (string)($user['username'] ?? ($user['name'] ?? 'User'));
    $url = user_photo_url($user);
    if ($url !== '') {
        return '<img class="avatar ' . e($sizeClass) . ' rp-photo" src="' . e($url) . '" alt="' . e($name) . '" loading="lazy">';
    }
    return '<span class="avatar ' . e($sizeClass) . '" style="background:' . e(avatar_color($name)) . '">' . e(initials($name)) . '</span>';
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

function month_name(int $m): string
{
    return date('M', mktime(0, 0, 0, $m, 1));
}

function day_name(string $date): string
{
    return date('D', strtotime($date));
}

function q(string $key, string $default = ''): string
{
    return trim((string)($_GET[$key] ?? $default));
}

/* ---------------- Validation ---------------- */

function valid_alpha_name(string $v): bool
{
    return (bool)preg_match('/^[A-Za-z][A-Za-z\s.\']{1,79}$/', trim($v));
}

function valid_mobile(string $v): bool
{
    return (bool)preg_match('/^[6-9][0-9]{9}$/', preg_replace('/\D/', '', $v));
}

function valid_email(string $v): bool
{
    return (bool)filter_var($v, FILTER_VALIDATE_EMAIL);
}

function valid_userid(string $v): bool
{
    return (bool)preg_match('/^[A-Za-z0-9._-]{3,40}$/', $v);
}

/* ---------------- Settings ---------------- */

function settings_all(): array
{
    if (is_array($GLOBALS['__settings_cache'] ?? null)) return $GLOBALS['__settings_cache'];
    $settings = [];
    if (function_exists('db_ready') && db_ready()) {
        try {
            foreach (db()->query("SELECT key_name, value FROM settings")->fetchAll() as $row) {
                $settings[$row['key_name']] = $row['value'];
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
    $GLOBALS['__settings_cache'] = $settings;
    return $settings;
}

function setting(string $key, ?string $default = null): ?string
{
    $all = settings_all();
    if (array_key_exists($key, $all)) return $all[$key];

    $map = [
        'app_name'              => cfg('app_name'),
        'demo_mode'             => cfg('demo_mode') ? '1' : '0',
        'editor_all_clients'    => '1',
        'final_status'          => 'Completed',
        'att_in_cutoff'         => '10:00',
        'att_out_cutoff'        => '18:30',
        'att_auto_leave'        => '1',
        'att_self_mark'         => '1',
        'intake_enabled'        => '1',
        'intake_assign_user_id' => '',
        'intake_brand_name'     => 'RP INFOTECH',
        'intake_heading'        => 'Apni details',
        'intake_intro'          => 'Kripya yaha apni details add kare, hum jald hi aapko contact karege!',
        'network_lock_enabled'  => cfg('network_lock.enabled') ? '1' : '0',
        'network_allowed_prefixes' => cfg('network_lock.allowed_prefixes'),
        'smtp_enabled'          => cfg('smtp.enabled') ? '1' : '0',
        'smtp_host'             => cfg('smtp.host'),
        'smtp_port'             => (string)cfg('smtp.port'),
        'smtp_secure'           => cfg('smtp.secure'),
        'smtp_username'         => cfg('smtp.username'),
        'smtp_password'         => cfg('smtp.password'),
        'smtp_from'             => cfg('smtp.from'),
        'smtp_from_name'        => cfg('smtp.from_name'),
    ];
    return $map[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    $driver = db_driver();
    if ($driver === 'mysql') {
        $stmt = db()->prepare("INSERT INTO settings (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
    } else {
        $stmt = db()->prepare("INSERT INTO settings (key_name, value) VALUES (?, ?) ON CONFLICT(key_name) DO UPDATE SET value = excluded.value");
    }
    $stmt->execute([$key, $value]);
    // reset static cache — warna isi request me purani value hi milegi
    $GLOBALS['__settings_cache'] = null;
}

/**
 * Fresh install hone par set hone wala timestamp (14 din tak notice dikhta hai).
 * Isse pata chalta hai ki database naya bana hai — purana data kisi doosre DB me ho sakta hai.
 */
function fresh_install_notice(): ?string
{
    try {
        $at = (string)(setting('fresh_install_at') ?? '');
    } catch (Throwable $e) {
        return null;
    }
    if ($at === '') return null;
    $ts = strtotime($at);
    if ($ts && (time() - $ts) > 14 * 86400) return null;
    return $at;
}

/* ---------------- Statuses ---------------- */

function status_list(bool $fresh = false): array
{
    static $list = null;
    if ($list !== null && !$fresh) return $list;
    $list = [];
    try {
        foreach (db()->query("SELECT * FROM statuses ORDER BY sort_order ASC, id ASC")->fetchAll() as $row) {
            $list[] = $row;
        }
    } catch (Throwable $e) {}
    return $list;
}

function status_names(): array
{
    return array_column(status_list(), 'name');
}

function status_color(string $name): string
{
    foreach (status_list() as $s) {
        if (strcasecmp($s['name'], $name) === 0) return $s['color'];
    }
    return '#64748b';
}

/* ============================================================
   ATTENDANCE — timing rules, permissions, tones
   ------------------------------------------------------------
   Rule (default):
     IN  : 12:00 AM - 10:00 AM  => green (on time)
           10:00 AM ke baad    => red   (late)
     OUT : 6:30 PM - 11:59 PM   => green
           usse pehle           => red   (early out)
     OUT sirf IN ke baad, ek date me ek hi entry.
   Admin per-user ya date-wise timing badal sakta hai (permission).
   ============================================================ */

/** 'HH:MM' / 'H:M:S' => minutes (0-1439). Invalid => null */
function att_minutes(?string $time): ?int
{
    if ($time === null) return null;
    $time = trim($time);
    if ($time === '') return null;
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $time, $m)) return null;
    $h = (int)$m[1];
    $i = (int)$m[2];
    if ($h > 23 || $i > 59) return null;
    return $h * 60 + $i;
}

/** Kisi bhi time string ko 'HH:MM' me normalize karo (invalid => null) */
function att_norm_hhmm(?string $time): ?string
{
    $min = att_minutes($time);
    if ($min === null) return null;
    return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
}

/** Global default: IN kab tak allowed (green) */
function att_default_in_cutoff(): string
{
    return att_norm_hhmm(setting('att_in_cutoff', '10:00')) ?? '10:00';
}

/** Global default: OUT kabse green */
function att_default_out_cutoff(): string
{
    return att_norm_hhmm(setting('att_out_cutoff', '18:30')) ?? '18:30';
}

/** Auto leave (8 PM ke baad khaali din Leave) chalu hai? */
function att_auto_leave_enabled(): bool
{
    return setting('att_auto_leave', '1') === '1';
}

/** Users khud apni attendance mark kar sakte hain? (Admin ke paas hamesha) */
function att_self_mark_enabled(): bool
{
    return setting('att_self_mark', '1') === '1';
}

/**
 * Us user ke liye us date par kaun si timing lagu hai?
 * Priority: date-wise permission  >  user ka default permission  >  global default
 * @return array{in:string,out:string,source:string,label:string,note:string,perm_id:int}
 */
function att_effective(int $userId, ?string $date = null): array
{
    $date = $date ?: today();
    $defIn = att_default_in_cutoff();
    $defOut = att_default_out_cutoff();
    $res = ['in' => $defIn, 'out' => $defOut, 'source' => 'default', 'label' => 'Office timing', 'note' => '', 'perm_id' => 0];

    try {
        $stmt = db()->prepare("SELECT * FROM attendance_permissions
            WHERE user_id = ? AND from_date <= ? AND to_date >= ?
            ORDER BY created_at DESC, id DESC LIMIT 1");
        $stmt->execute([$userId, $date, $date]);
        $perm = $stmt->fetch();
        if ($perm) {
            $res['in'] = att_norm_hhmm((string)$perm['in_cutoff']) ?? $defIn;
            $res['out'] = att_norm_hhmm((string)$perm['out_cutoff']) ?? $defOut;
            $res['source'] = 'date';
            $res['perm_id'] = (int)$perm['id'];
            $res['label'] = 'Special permission';
            $res['note'] = (string)$perm['reason'];
            return $res;
        }
    } catch (Throwable $e) {
        // table abhi nahi bani — default hi chalega
    }

    try {
        $u = find_user($userId);
        if ($u) {
            $until = (string)($u['att_perm_until'] ?? '');
            $valid = ($until === '' || substr($until, 0, 10) >= $date);
            $uIn = att_norm_hhmm($u['att_in_cutoff'] ?? null);
            $uOut = att_norm_hhmm($u['att_out_cutoff'] ?? null);
            if ($valid && ($uIn !== null || $uOut !== null)) {
                $res['in'] = $uIn ?? $defIn;
                $res['out'] = $uOut ?? $defOut;
                $res['source'] = 'user';
                $res['label'] = 'Custom timing';
                $res['note'] = (string)($u['att_perm_note'] ?? '');
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    return $res;
}

/** IN ka tone: cutoff tak green, baad me red */
function att_tone_in(?string $time, ?string $cutoff = null): string
{
    $t = att_minutes($time);
    if ($t === null) return 'muted';
    $c = att_minutes($cutoff) ?? att_minutes(att_default_in_cutoff());
    return ($c !== null && $t <= $c) ? 'green' : 'red';
}

/** OUT ka tone: cutoff (6:30 PM) se raat tak green, pehle red */
function att_tone_out(?string $time, ?string $cutoff = null): string
{
    $t = att_minutes($time);
    if ($t === null) return 'muted';
    $c = att_minutes($cutoff) ?? att_minutes(att_default_out_cutoff());
    return ($c !== null && $t >= $c) ? 'green' : 'red';
}

/** Purana naam (IN ka tone) — backward compatibility */
function attendance_tone(?string $time, ?string $cutoff = null): string
{
    return att_tone_in($time, $cutoff);
}

function att_row_tone_in(array $row): string
{
    return att_tone_in($row['in_time'] ?? null, $row['in_cutoff'] ?? null);
}

function att_row_tone_out(array $row): string
{
    return att_tone_out($row['out_time'] ?? null, $row['out_cutoff'] ?? null);
}

function att_is_late(array $row): bool
{
    return !empty($row['in_time']) && att_row_tone_in($row) === 'red';
}

function att_is_early_out(array $row): bool
{
    return !empty($row['out_time']) && att_row_tone_out($row) === 'red';
}

/** IN se OUT tak ke minutes (raat 12 ke baad OUT bhi handle) */
function att_minutes_between(?string $in, ?string $out): ?int
{
    $a = att_minutes($in);
    $b = att_minutes($out);
    if ($a === null || $b === null) return null;
    if ($b < $a) $b += 24 * 60;
    return $b - $a;
}

function att_duration_label(?string $in, ?string $out): string
{
    $m = att_minutes_between($in, $out);
    if ($m === null) return '—';
    return intdiv($m, 60) . 'h ' . sprintf('%02d', $m % 60) . 'm';
}

/** Us user ki date-wise permissions (latest pehle) */
function att_permissions_for(int $userId): array
{
    try {
        $stmt = db()->prepare("SELECT * FROM attendance_permissions WHERE user_id = ? ORDER BY from_date DESC, id DESC LIMIT 50");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Kya is user ka koi custom / special permission hai? */
function att_has_permission(int $userId): bool
{
    $u = find_user($userId);
    if ($u && (att_norm_hhmm($u['att_in_cutoff'] ?? null) !== null || att_norm_hhmm($u['att_out_cutoff'] ?? null) !== null)) {
        return true;
    }
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM attendance_permissions WHERE user_id = ? AND to_date >= ?");
        $stmt->execute([$userId, today()]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function is_logged_in(): bool
{
    return !empty($_SESSION['uid']);
}

function current_user(): ?array
{
    static $user = null;
    if ($user !== null) return $user;
    if (!is_logged_in()) return null;
    // DB down ho to yahan exception bilkul throw na ho — DB error page khud
    // is_admin() check karta hai, aur exception par wo page hi crash ho jata
    // tha (dekho storage/php-error.log, 17-Dec-2026). DB unavailable par
    // "koi logged-in user nahi" maan lo.
    if (!empty($GLOBALS['__db_error'])) return null;
    try {
        $stmt = db()->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$_SESSION['uid']]);
        $u = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }
    if (!$u) { $_SESSION = []; return null; }
    $user = $u;
    return $user;
}

function full_name(array $u): string
{
    return $u['username'] ?? 'User';
}

/**
 * v2.3 role ladder — Settings → Roles & Teams se kaun "Admin jaisa" hai wo tay hota hai.
 * Admin hamesha full. Manager/Technical/HR ka admin power `rp_admin_roles` setting se.
 */
function is_admin(): bool
{
    $role = (string)(current_user()['role'] ?? '');
    if ($role === 'Admin') return true;
    if (function_exists('rp_role_has_admin_power')) return rp_role_has_admin_power($role);
    return false;
}

/** Purana naam — Editor ab Manager kehlata hai (v2.3) */
function is_editor(): bool
{
    $role = (string)(current_user()['role'] ?? '');
    if ($role === 'Editor' || $role === 'Manager') return true;
    if (function_exists('rp_role_has_admin_power')) return rp_role_has_admin_power($role);
    return false;
}

function can_manage_users(): bool
{
    return can('users.manage');
}

function can_edit_records(): bool
{
    return can('clients.edit');
}

function is_user_role(): bool
{
    // v2.3: purana 'User' = Team Member (sirf apna data)
    return in_array((current_user()['role'] ?? ''), ['User', 'Team Member'], true);
}

function can_add_remark_for(array $client): bool
{
    $me = current_user();
    if (!$me) return false;
    if (!can('clients.remarks')) return false;
    $ownerId = (int)($client['assigned_user_id'] ?? 0);
    if ($ownerId === (int)$me['id']) return true;
    if (function_exists('rp_view_scope_ids')) {
        $ids = rp_view_scope_ids('clients.view_all');
        return !$ids || in_array($ownerId, $ids, true);
    }
    return can('clients.view_all');
}

function can_add_attendance_for(int $userId): bool
{
    $me = current_user();
    if (!$me) return false;
    // Doosre ke liye sirf attendance.edit_others permission (Admin role ko
    // user_can hamesha true deta hai — Manager/Tech ko matrix se milega)
    if ((int)$me['id'] !== $userId) return can('attendance.edit_others');
    if (!can('attendance.mark_self')) return false;
    // Per-user override > global setting
    $u = find_user($userId);
    $own = trim((string)($u['att_self_mark'] ?? ''));
    if ($own === '1') return true;
    if ($own === '0') return false;
    return att_self_mark_enabled();
}

/** Is user ka effective self-mark permission — 'default' | 'yes' | 'no' */
function att_self_mode(int $userId): string
{
    $u = find_user($userId);
    $own = trim((string)($u['att_self_mark'] ?? ''));
    if ($own === '1') return 'yes';
    if ($own === '0') return 'no';
    return 'default';
}

/** Attendance edit — permission wale user (default: sirf Admin) */
function can_edit_attendance(): bool
{
    return can('attendance.edit_others');
}

/* ============================================================
   DATA ISOLATION / ACCESS CONTROL
   ------------------------------------------------------------
   Admin  : sab kuch
   Editor : saare clients manage kar sakta hai, lekin kisi
            dusre user ka financial / attendance data nahi
   User   : sirf apna data (clients, collection, attendance)
   ============================================================ */

/** Team-wide collections, attendance, users ke stats sirf Admin ko */
function can_view_team_stats(): bool
{
    return can('reports.team_stats');
}

/**
 * Saare clients ki list:
 *  - Admin  : hamesha
 *  - Editor : Settings se decide hota hai (default haan)
 *  - User   : sirf apne
 */
function can_view_all_clients(): bool
{
    // v2.3: Team Leader apni team ke clients bhi dekh sakta hai
    if (function_exists('rp_role_has_admin_power') && rp_role_has_admin_power()) return true;
    if ((current_user()['role'] ?? '') === 'Team Leader') return true;   // scope list se filter hota hai
    return can('clients.view_all');
}

/** Doosre users ka collection add karna sirf Admin */
function can_manage_other_collections(): bool
{
    if (function_exists('rp_role_has_admin_power') && rp_role_has_admin_power()) return true;
    return can('collections.for_others');
}

/** v2.3: team-wide collection/attendance view (TL + admin power) */
function rp_can_view_team_scope(): bool
{
    if (function_exists('rp_role_has_admin_power') && rp_role_has_admin_power()) return true;
    return (current_user()['role'] ?? '') === 'Team Leader';
}

/** User page par doosre user ka profile sirf Admin dekh sakta hai */
function can_view_other_users(): bool
{
    return can('users.view');
}

/** Current role ke hisaab se scope — 0 matlab "sab", warna sirf apna id */
function scoped_user_id(): int
{
    $me = current_user();
    if (!$me) return 0;
    if (function_exists('rp_role_has_admin_power') && rp_role_has_admin_power()) return 0;  // Admin/Manager/Tech/HR
    if ((function_exists('rp_can_view_team_scope') && rp_can_view_team_scope())) return 0;    // Team Leader (page apna scope khud lagata hai)
    if (can('collections.view_all') || can('attendance.view_all')) return 0;
    return (int)$me['id'];
}

/** Kya ye client current user ko dikh sakta hai? */
function can_view_client(array $client): bool
{
    $me = current_user();
    if (!$me) return false;
    // v2.4 scope (PDF table): owner scope me ho to dekh sakta hai —
    // Admin/Manager/Technical/HR = sab, Team Leader = apni team, Member = apna khud.
    $ownerId = (int)($client['assigned_user_id'] ?? 0);
    if ($ownerId === (int)$me['id']) return true;
    if (function_exists('rp_view_scope_ids')) {
        $ids = rp_view_scope_ids('clients.view_all');
        return !$ids || in_array($ownerId, $ids, true);
    }
    if (function_exists('rp_can_see_user')) {
        return rp_can_see_user($ownerId);
    }
    return can_view_all_clients();
}

/** 403 — Access restricted page */
function render_403(string $reason = ''): void
{
    http_response_code(403);
    $app = e(setting('app_name', 'RP Master CRM'));
    $me = current_user();
    $role = e($me['role'] ?? '');
    $dash = e(url('dashboard'));
    $msg = e($reason ?: 'Is page ka access aapke role ke liye allowed nahi hai.');
    // v2.3 role ladder ke hisaab se note
    $roleKey = (string)($me['role'] ?? '');
    if (in_array($roleKey, ['Admin', 'Manager', 'Technical', 'HR'], true)) {
        $roleNote = 'Aapka role poore CRM ka access rakhta hai — phir bhi ye page kisi aur permission se band hai. Settings → Roles & Teams me check karein.';
    } elseif ($roleKey === 'Team Leader') {
        $roleNote = 'Team Leader ko apni team ke members ka data dikhta hai — team ke bahar ka data nahi.';
    } else {
        $roleNote = 'Team Member ko sirf apna data (clients, collections, attendance) dikhta hai.';
    }
    audit_log('access_denied', $_SERVER['REQUEST_URI'] ?? '');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Access Restricted · ' . $app . '</title>
    <link rel="icon" href="' . e(base_url()) . '/assets/img/favicon.svg" type="image/svg+xml">
    <style>
    *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(circle at 20% 20%,#e0e7ff,#f8fafc 60%);font-family:"Segoe UI",system-ui,sans-serif;padding:20px;color:#0f172a}
    .card{max-width:560px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:22px;box-shadow:0 30px 60px -30px rgba(15,23,42,.35);padding:40px;text-align:center}
    .icon{width:78px;height:78px;border-radius:22px;background:#fff7ed;color:#ea580c;display:grid;place-items:center;margin:0 auto 22px}
    h1{font-size:22px;margin:0 0 10px}p{color:#64748b;font-size:14px;line-height:1.7;margin:0 0 8px}
    .badge{display:inline-flex;align-items:center;gap:6px;margin-top:14px;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:99px;padding:6px 14px;font-size:11.5px;font-weight:700;color:#475569;letter-spacing:.4px}
    .actions{margin-top:24px;display:flex;gap:10px;justify-content:center;flex-wrap:wrap}
    a{text-decoration:none;font-size:13.5px;font-weight:600;padding:11px 20px;border-radius:11px}
    .primary{background:#4f46e5;color:#fff}.ghost{background:#f1f5f9;color:#334155}
    </style></head><body><div class="card">
      <div class="icon"><svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/><path d="M12 16v2"/></svg></div>
      <h1>Access Restricted</h1>
      <p>' . $msg . '</p>
      <p>' . e($roleNote) . '</p>
      <div class="badge">' . icon('shield', 13) . ' 403 · ' . $role . '</div>
      <div class="actions"><a class="primary" href="' . $dash . '">Back to Dashboard</a><a class="ghost" href="javascript:history.back()">Go back</a></div>
    </div></body></html>';
    exit;
}

function deny_access(string $reason = ''): void
{
    render_403($reason);
}

/* ---------------- Misc ---------------- */

/* =========================================================
   EDIT HISTORY (Admin-only audit trail)
   ========================================================= */

/** Final/locked status name (default: Completed) */
function final_status_name(): string
{
    $v = setting('final_status', 'Completed');
    return ($v === null || $v === '') ? 'Completed' : $v;
}

/** Kya client ka status final (Completed) ho chuka hai? */
function client_status_final(array $client): bool
{
    return strcasecmp((string)($client['status'] ?? ''), final_status_name()) === 0;
}

/** Kya ye remark row final (Completed) hai — yani locked? */
function remark_is_final(array $remark): bool
{
    return strcasecmp((string)($remark['status'] ?? ''), final_status_name()) === 0;
}

/** Kisi table ke columns (driver dono ke liye) — cached */
function db_table_columns(string $table): array
{
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    $cols = [];
    try {
        if (db_driver() === 'mysql') {
            foreach (db()->query("SHOW COLUMNS FROM `{$table}`")->fetchAll() as $r) {
                $cols[] = (string)($r['Field'] ?? '');
            }
        } else {
            foreach (db()->query("PRAGMA table_info({$table})")->fetchAll() as $r) {
                $cols[] = (string)($r['name'] ?? '');
            }
        }
    } catch (Throwable $e) {
        // table hi nahi hai
    }
    return $cache[$table] = $cols;
}

/**
 * Attendance v2 migration — purane database (Hostinger / XAMPP) par bhi
 * naye columns + permission table automatically add ho jate hain.
 * Idempotent: ek baar chalne ke baad setting flag se skip.
 */
function ensure_attendance_v2(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;
    try {
        if (setting('att_v2_ready', '0') === '1') return;
    } catch (Throwable $e) {
        return; // settings table abhi nahi bani
    }

    try {
        $mysql  = db_driver() === 'mysql';
        $pk     = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $int    = $mysql ? 'INT' : 'INTEGER';
        $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

        $attNew = [
            'in_cutoff'  => 'VARCHAR(8) NULL',
            'out_cutoff' => 'VARCHAR(8) NULL',
            'perm_note'  => "VARCHAR(190) NOT NULL DEFAULT ''",
            'in_by'      => "{$int} NOT NULL DEFAULT 0",
            'out_by'     => "{$int} NOT NULL DEFAULT 0",
            'in_ip'      => "VARCHAR(45) NOT NULL DEFAULT ''",
            'out_ip'     => "VARCHAR(45) NOT NULL DEFAULT ''",
            'updated_at' => 'DATETIME NULL',
        ];
        $have = db_table_columns('attendance');
        foreach ($attNew as $col => $def) {
            if (!in_array($col, $have, true)) {
                db()->exec("ALTER TABLE attendance ADD COLUMN {$col} {$def}");
            }
        }

        $userNew = [
            'att_in_cutoff'  => 'VARCHAR(8) NULL',
            'att_out_cutoff' => 'VARCHAR(8) NULL',
            'att_perm_note'  => "VARCHAR(190) NOT NULL DEFAULT ''",
            'att_perm_until' => 'DATE NULL',
        ];
        $haveU = db_table_columns('users');
        foreach ($userNew as $col => $def) {
            if (!in_array($col, $haveU, true)) {
                db()->exec("ALTER TABLE users ADD COLUMN {$col} {$def}");
            }
        }

        db()->exec("CREATE TABLE IF NOT EXISTS attendance_permissions (
            id {$pk},
            user_id {$int} NOT NULL,
            from_date DATE NOT NULL,
            to_date DATE NOT NULL,
            in_cutoff VARCHAR(8) NOT NULL DEFAULT '',
            out_cutoff VARCHAR(8) NOT NULL DEFAULT '',
            reason VARCHAR(190) NOT NULL DEFAULT '',
            created_by {$int} NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL
        ){$engine}");

        if ($mysql) {
            try {
                db()->exec("CREATE INDEX idx_att_perm_user ON attendance_permissions (user_id, from_date, to_date)");
            } catch (Throwable $e) {
                // index pehle se hai
            }
        } else {
            try {
                db()->exec("CREATE INDEX IF NOT EXISTS idx_att_perm_user ON attendance_permissions (user_id, from_date, to_date)");
            } catch (Throwable $e) {}
        }

        set_setting('att_v2_ready', '1');
    } catch (Throwable $e) {
        error_log('[RP-CRM] attendance migrate: ' . $e->getMessage());
    }
}

/** Attendance v3 — per-user self-mark override (Admin control) */
function ensure_attendance_v3(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;
    try {
        if (setting('att_v3_ready', '0') === '1') return;
    } catch (Throwable $e) {
        return;
    }
    try {
        if (!in_array('att_self_mark', db_table_columns('users'), true)) {
            db()->exec("ALTER TABLE users ADD COLUMN att_self_mark VARCHAR(10) NOT NULL DEFAULT ''");
        }
        set_setting('att_v3_ready', '1');
    } catch (Throwable $e) {
        error_log('[RP-CRM] attendance v3 migrate: ' . $e->getMessage());
    }
}

/**
 * edit_logs table — purane installs me bhi automatically ban jaye
 * (naye install me schema.php se pehle hi ban chuki hoti hai)
 */
function ensure_edit_logs(): void
{
    static $done = false;
    if ($done) return;
    if (!function_exists('db_ready') || !db_ready()) return;
    $done = true;
    try {
        $mysql = db_driver() === 'mysql';
        $pk  = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $int = $mysql ? 'INT' : 'INTEGER';
        db()->exec("CREATE TABLE IF NOT EXISTS edit_logs (
            id {$pk},
            batch_id VARCHAR(40) NOT NULL,
            entity_type VARCHAR(30) NOT NULL,
            entity_id {$int} NOT NULL DEFAULT 0,
            entity_label VARCHAR(190) NOT NULL DEFAULT '',
            client_id {$int} NULL,
            field_name VARCHAR(60) NOT NULL,
            old_value TEXT NULL,
            new_value TEXT NULL,
            changed_by {$int} NOT NULL DEFAULT 0,
            changed_at DATETIME NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT ''
        )");
    } catch (Throwable $e) {
        // history kabhi app ko na roke
    }
}

/**
 * Ek edit event log karo.
 * $changes = [['field' => 'Status', 'old' => 'New', 'new' => 'Hot'], ...]
 */
function log_edits(string $entityType, int $entityId, string $label, array $changes, ?int $clientId = null): void
{
    if (!$changes) return;
    try {
        ensure_edit_logs();
        $batch = date('YmdHis') . '-' . bin2hex(random_bytes(4));
        $by = (int)(current_user()['id'] ?? 0);
        $stmt = db()->prepare("INSERT INTO edit_logs
            (batch_id, entity_type, entity_id, entity_label, client_id, field_name, old_value, new_value, changed_by, changed_at, ip)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($changes as $c) {
            $stmt->execute([
                $batch, $entityType, $entityId, mb_substr($label, 0, 190), $clientId,
                mb_substr((string)($c['field'] ?? ''), 0, 60),
                (string)($c['old'] ?? ''), (string)($c['new'] ?? ''),
                $by, now(), client_ip(),
            ]);
        }
    } catch (Throwable $e) {
        // silent
    }
}

/** Do values compare karke change array banao (case/space tolerant) */
function diff_field(array &$changes, string $label, $old, $new): void
{
    $old = (string)$old;
    $new = (string)$new;
    if ($old === $new) return;
    $changes[] = ['field' => $label, 'old' => $old === '' ? '—' : $old, 'new' => $new === '' ? '—' : $new];
}

/** Password jaise secrets history me kabhi raw na jayein */
function secret_marker(string $value): string
{
    return $value === '' ? '—' : '••••••';
}

/** Client ka current status uske latest remark se sync karo */
function sync_client_status(int $clientId): void
{
    try {
        $stmt = db()->prepare("SELECT status FROM client_remarks WHERE client_id = ?
            ORDER BY remark_date DESC, remark_time DESC, id DESC LIMIT 1");
        $stmt->execute([$clientId]);
        $latest = $stmt->fetchColumn();
        if ($latest !== false && $latest !== null) {
            db()->prepare("UPDATE clients SET status = ?, updated_at = ? WHERE id = ?")
                ->execute([$latest, now(), $clientId]);
        }
    } catch (Throwable $e) {
        // silent
    }
}

/** Ek client ki edit history (admin card ke liye) */
function client_edit_history(int $clientId, int $limit = 8): array
{
    ensure_edit_logs();
    try {
        $stmt = db()->prepare("SELECT batch_id, MAX(changed_at) AS at, MAX(changed_by) AS by_id, MAX(entity_label) AS label
            FROM edit_logs WHERE client_id = ?
            GROUP BY batch_id ORDER BY at DESC LIMIT " . max(1, $limit));
        $stmt->execute([$clientId]);
        $batches = $stmt->fetchAll();
        return decorate_edit_batches($batches);
    } catch (Throwable $e) {
        return [];
    }
}

/** Batches ke saath unke field changes + editor ka naam jodo */
function decorate_edit_batches(array $batches): array
{
    if (!$batches) return [];
    $ids = array_column($batches, 'batch_id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    try {
        $stmt = db()->prepare("SELECT * FROM edit_logs WHERE batch_id IN ({$in}) ORDER BY id ASC");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $byBatch = [];
    foreach ($rows as $r) $byBatch[$r['batch_id']][] = $r;

    $userIds = array_unique(array_map(fn($r) => (int)$r['changed_by'], $rows));
    $names = [];
    foreach ($userIds as $uid) {
        $u = $uid ? find_user($uid) : null;
        $names[$uid] = $u ? (string)$u['username'] : 'Deleted user';
    }

    foreach ($batches as &$b) {
        $b['changes'] = $byBatch[$b['batch_id']] ?? [];
        $b['by_name'] = $names[(int)$b['by_id']] ?? 'System';
        $b['entity_type'] = $b['changes'][0]['entity_type'] ?? '';
        $b['entity_id'] = (int)($b['changes'][0]['entity_id'] ?? 0);
        $b['client_id'] = (int)($b['changes'][0]['client_id'] ?? 0);
    }
    return $batches;
}

function location_data(): array
{
    static $data = null;
    if ($data === null) {
        $data = require __DIR__ . '/locations.php';
    }
    return $data;
}

/** State ka sahi casing dhundo (case/space/dot tolerant) */
function match_state_name(string $v): ?string
{
    $v = mb_strtolower(trim($v));
    if ($v === '') return null;
    $squash = function ($x) { return str_replace([' ', '.', '-', '&'], '', $x); };
    foreach (array_keys(location_data()) as $state) {
        if (mb_strtolower($state) === $v) return $state;
    }
    foreach (array_keys(location_data()) as $state) {
        if ($squash(mb_strtolower($state)) === $squash($v)) return $state;
    }
    return null;
}

/** City ka sahi casing dhundo (state ke andar) */
function match_city_name(string $state, string $v): ?string
{
    $v = mb_strtolower(trim($v));
    if ($v === '') return null;
    $squash = function ($x) { return str_replace([' ', '.', '-'], '', $x); };
    $cities = location_data()[$state] ?? [];
    foreach ($cities as $city) {
        if (mb_strtolower($city) === $v) return $city;
    }
    foreach ($cities as $city) {
        if ($squash(mb_strtolower($city)) === $squash($v)) return $city;
    }
    return null;
}

/** City se state guess karo — sirf jab ek hi state me wo city ho */
function guess_state_from_city(string $city): ?string
{
    $city = mb_strtolower(trim($city));
    if ($city === '') return null;
    $matches = [];
    foreach (location_data() as $state => $cities) {
        foreach ($cities as $c) {
            if (mb_strtolower($c) === $city) { $matches[] = $state; break; }
        }
    }
    return count($matches) === 1 ? $matches[0] : null;
}

/**
 * State + City ko normalize karo — dono OPTIONAL hain.
 * @return array{0: string, 1: string, 2: ?string}  [state, city, error]
 */
function normalize_client_location(string $state, string $city): array
{
    $state = trim($state);
    $city  = trim($city);

    if ($state === '' && $city === '') return ['', '', null];

    $s = $state !== '' ? match_state_name($state) : null;
    if ($state !== '' && $s === null) {
        return ['', '', 'State "' . $state . '" list me nahi hai — dropdown se chunein (ya khaali chhod dein).'];
    }

    if ($s === null && $city !== '') {
        $s = guess_state_from_city($city);
        if ($s === null) {
            return ['', '', 'City "' . $city . '" se state detect nahi hui — State bhi chunein, ya city khaali chhod dein.'];
        }
    }

    if ($city === '') return [$s, '', null];

    $c = match_city_name($s, $city);
    if ($c === null) {
        $allowed = location_data()[$s] ?? [];
        return [$s, '', 'City "' . $city . '" ' . $s . ' me nahi aati. Allowed: '
            . implode(', ', array_slice($allowed, 0, 6)) . (count($allowed) > 6 ? '…' : '')];
    }
    return [$s, $c, null];
}

function unread_count(?int $userId = null): int
{
    if ($userId === null) {
        $u = current_user();
        if (!$u) return 0;
        $userId = (int)$u['id'];
    }
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM chats WHERE receiver_id = ? AND is_read = 0 AND COALESCE(group_id, 0) = 0");
        $stmt->execute([$userId]);
        $n = (int)$stmt->fetchColumn();
        if (function_exists('chat_groups_enabled') && chat_groups_enabled()) {
            $gs = db()->prepare("SELECT g.id FROM chat_groups g JOIN chat_group_members m ON m.group_id = g.id WHERE m.user_id = ?");
            $gs->execute([$userId]);
            foreach ($gs->fetchAll(PDO::FETCH_COLUMN) as $gid) {
                $n += chat_group_unread((int)$gid, $userId);
            }
        }
        return $n;
    } catch (Throwable $e) {
        return 0;
    }
}

function active_user_ids(int $minutes = 5): array
{
    $threshold = date('Y-m-d H:i:s', time() - $minutes * 60);
    $stmt = db()->prepare("SELECT id FROM users WHERE last_seen IS NOT NULL AND last_seen >= ?");
    $stmt->execute([$threshold]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function table_count(string $table): int
{
    try { return (int)db()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn(); }
    catch (Throwable $e) { return 0; }
}

function old(?string $key = null, $default = '')
{
    if ($key === null) return $_SESSION['_old'] ?? [];
    return $_SESSION['_old'][$key] ?? $default;
}

function keep_old(array $data): void
{
    $_SESSION['_old'] = $data;
}

function clear_old(): void
{
    unset($_SESSION['_old']);
}

function back_with_error(string $page, string $message, array $params = [], array $old = []): void
{
    flash('error', $message);
    if ($old) keep_old($old);
    redirect($page, $params);
}

/** Get user row by id (cached per request) */
function find_user(int $id): ?array
{
    static $cache = [];
    if (array_key_exists($id, $cache)) return $cache[$id];
    $stmt = db()->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    return $cache[$id] = ($stmt->fetch() ?: null);
}

/**
 * Duplicate client guard — "same name + same mobile" = duplicate.
 * Setting dup_client_rule = 'mobile' ho to sirf mobile bhi duplicate maana jayega.
 * Return: ['exact' => row|null, 'mobile' => row|null, 'rule' => string]
 */
function client_duplicate_match(string $name, string $mobile, int $excludeId = 0): array
{
    $out = ['exact' => null, 'mobile' => null, 'rule' => function_exists('dup_client_rule') ? dup_client_rule() : 'name_mobile'];
    $mobile = preg_replace('/\D/', '', $mobile);
    if ($mobile === '') return $out;

    $sql = "SELECT * FROM clients WHERE mobile = ?";
    $args = [$mobile];
    if ($excludeId > 0) { $sql .= " AND id <> ?"; $args[] = $excludeId; }
    $sql .= " ORDER BY id ASC";
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($args);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        return $out;
    }
    if (!$rows) return $out;

    $out['mobile'] = $rows[0];
    $needle = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    foreach ($rows as $r) {
        if (mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$r['client_name']))) === $needle) {
            $out['exact'] = $r;
            break;
        }
    }
    return $out;
}

/** Duplicate hai to error message warna '' */
function client_duplicate_error(string $name, string $mobile, int $excludeId = 0): string
{
    $dupe = client_duplicate_match($name, $mobile, $excludeId);
    if ($dupe['exact']) {
        return 'Ye client pehle se hai — same naam + same mobile (' . $dupe['exact']['client_name'] . ', #' . (int)$dupe['exact']['id'] . '). Duplicate entry allow nahi hai.';
    }
    if ($dupe['mobile'] && $dupe['rule'] === 'mobile') {
        return 'Ye mobile number pehle se client "' . $dupe['mobile']['client_name'] . '" (#' . (int)$dupe['mobile']['id'] . ') ke naam par hai. Settings me duplicate rule "same name + mobile" hai to naam alag hone par allow hoga.';
    }
    return '';
}

function find_client(int $id): ?array
{
    $stmt = db()->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function latest_remark(int $clientId): ?array
{
    $stmt = db()->prepare("SELECT * FROM client_remarks WHERE client_id = ? ORDER BY remark_date DESC, remark_time DESC, id DESC LIMIT 1");
    $stmt->execute([$clientId]);
    return $stmt->fetch() ?: null;
}

function client_status(array $client): string
{
    return $client['status'] ?: 'New';
}

/** Heartbeat — user ko online rakhne ke liye */
function touch_last_seen(): void
{
    if (!is_logged_in()) return;
    $last = $_SESSION['last_seen_ping'] ?? 0;
    if (time() - $last < 45) return;
    try {
        $stmt = db()->prepare("UPDATE users SET last_seen = ?, status = 'Active' WHERE id = ?");
        $stmt->execute([now(), $_SESSION['uid']]);
        $_SESSION['last_seen_ping'] = time();
    } catch (Throwable $e) {}
}

function page_title(string $suffix = ''): string
{
    return e(setting('app_name', 'RP Master CRM')) . ($suffix ? ' · ' . e($suffix) : '');
}

/**
 * Auto leave: har din agar user ne IN/OUT dono me se kuch bhi add nahi kiya
 * to 8 PM ke baad us din Leave mark ho jata hai.
 */
function sync_auto_leave(): void
{
    try {
        if (!att_absent_autosync()) return;             // admin ne auto-mark off kiya hua hai
        $now = time();
        $cutTime = att_absent_after();                  // jaise 19:00
        $endDate = date('Y-m-d', $now);                 // aaj
        if (date('H:i', $now) < $cutTime) {             // cut-off se pehle to kal tak
            $endDate = date('Y-m-d', strtotime('-1 day', $now));
        }
        $lastSynced = setting('attendance_synced_until', '');
        if ($lastSynced && $lastSynced >= $endDate) return;

        $startLimit = date('Y-m-d', strtotime('-30 days', $now));
        $users = db()->query("SELECT id, created_at FROM users")->fetchAll();

        // IN/OUT dono na ho = ABSENT (Leave nahi — Leave sirf Admin deta hai)
        $defStatus = att_absent_status();               // Absent / Leave
        $insert = db()->prepare("INSERT INTO attendance (user_id, att_date, day_name, in_time, out_time, status, note, leave_reason, marked_by, created_at)
            VALUES (?,?,?,NULL,NULL,?,?,?,0,?)");
        $check = db()->prepare("SELECT id FROM attendance WHERE user_id = ? AND att_date = ? LIMIT 1");

        foreach ($users as $u) {
            $created = substr((string)$u['created_at'], 0, 10);
            $start = max($created ?: $startLimit, $startLimit);
            for ($ts = strtotime($start); $ts <= strtotime($endDate); $ts = strtotime('+1 day', $ts)) {
                $d = date('Y-m-d', $ts);
                $check->execute([$u['id'], $d]);
                if ($check->fetchColumn()) continue;
                $insert->execute([$u['id'], $d, date('D', $ts), $defStatus,
                    'Auto marked — IN/OUT dono nahi laga tha (' . $cutTime . ' ke baad)', '', now()]);
            }
        }
        set_setting('attendance_synced_until', $endDate);
    } catch (Throwable $e) {
        // silent — attendance page should never break because of this
    }
}

/** Auto Absent chalu hai? */
function att_absent_autosync(): bool
{
    return setting('rp_absent_autosync', '1') === '1';
}

/** Kis time ke baad "no IN/OUT" = Absent (HH:MM) */
function att_absent_after(): string
{
    $v = att_norm_hhmm((string)setting('rp_absent_after', '19:00'));
    return $v ?? '19:00';
}

/** Auto mark ka status — default Absent */
function att_absent_status(): string
{
    $v = (string)setting('rp_absent_status', 'Absent');
    return in_array($v, ['Absent', 'Leave'], true) ? $v : 'Absent';
}

/** Sirf Admin Leave mark kar sakta hai? */
function att_only_admin_leave(): bool
{
    return setting('rp_only_admin_leave', '1') === '1';
}

function attendance_summary(int $userId): array
{
    $stmt = db()->prepare("SELECT status, COUNT(*) AS c FROM attendance WHERE user_id = ? GROUP BY status");
    $stmt->execute([$userId]);
    $out = ['Present' => 0, 'Absent' => 0, 'Leave' => 0];
    foreach ($stmt->fetchAll() as $row) {
        $out[$row['status']] = (int)$row['c'];
    }
    return $out;
}

function collection_total(?int $userId = null, ?string $from = null, ?string $to = null): float
{
    $sql = "SELECT COALESCE(SUM(amount),0) FROM collections WHERE 1=1";
    $args = [];
    if ($userId !== null) { $sql .= " AND user_id = ?"; $args[] = $userId; }
    if ($from) { $sql .= " AND collection_date >= ?"; $args[] = $from; }
    if ($to)   { $sql .= " AND collection_date <= ?"; $args[] = $to; }
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return (float)$stmt->fetchColumn();
}

/** Kai users ki collections ka total (team scope ke liye) — ids [] = sab */
function collection_total_ids(array $ids, ?string $from = null, ?string $to = null): float
{
    if (!$ids) return collection_total(null, $from, $to);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT COALESCE(SUM(amount),0) FROM collections WHERE user_id IN ({$ph})";
    $args = array_values($ids);
    if ($from) { $sql .= " AND collection_date >= ?"; $args[] = $from; }
    if ($to)   { $sql .= " AND collection_date <= ?"; $args[] = $to; }
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return (float)$stmt->fetchColumn();
}

function user_clients_count(int $userId): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM clients WHERE assigned_user_id = ?");
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

/* ---------------- Inline SVG icon set ---------------- */

function icon(string $name, int $size = 18, string $class = ''): string
{
    $paths = [
        'dashboard'  => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'users'      => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user'       => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'clients'    => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><path d="M2 13h20"/>',
        'attendance' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 16 2 2 4-4"/>',
        'collection' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M16 12h2"/><path d="M6 12h4"/><circle cx="12" cy="12" r="0.5" fill="currentColor"/>',
        'calendar'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'chat'       => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5Z"/>',
        'settings'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
        'search'     => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'bell'       => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'plus'       => '<path d="M12 5v14M5 12h14"/>',
        'edit'       => '<path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/>',
        'trash'      => '<path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M10 11v6M14 11v6"/>',
        'arrow-left' => '<path d="m12 19-7-7 7-7M19 12H5"/>',
        'arrow-right'=> '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'logout'     => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'mail'       => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>',
        'phone'      => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92Z"/>',
        'building'   => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M8 10h.01M16 10h.01M8 14h.01M16 14h.01M12 6h.01M12 10h.01M12 14h.01"/>',
        'pin'        => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'clock'      => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'check'      => '<path d="M20 6 9 17l-5-5"/>',
        'x'          => '<path d="M18 6 6 18M6 6l12 12"/>',
        'chevron-down'=> '<path d="m6 9 6 6 6-6"/>',
        'chevron-left'=> '<path d="m15 18-6-6 6-6"/>',
        'chevron-right'=> '<path d="m9 18 6-6-6-6"/>',
        'menu'       => '<path d="M3 12h18M3 6h18M3 18h18"/>',
        'filter'     => '<path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3Z"/>',
        'download'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
        'upload'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5M12 3v12"/>',
        'file'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M9 13h6M9 17h4"/>',
        'eye'        => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'image'      => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
        'send'       => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'target'     => '<circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>',
        'trending'   => '<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
        'rupee'      => '<path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a6 6 0 0 0 0-12"/>',
        'sparkle'    => '<path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/><circle cx="12" cy="12" r="3"/>',
        'sun'        => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon'       => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/>',
        'shield'     => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'wifi'       => '<path d="M5 12.55a11 11 0 0 1 14 0M8.5 16.1a6 6 0 0 1 7 0M2 8.82a15 15 0 0 1 20 0"/><circle cx="12" cy="20" r="1" fill="currentColor"/>',
        'database'   => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/>',
        'refresh'    => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
        'lock'       => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'history'    => '<path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
        'briefcase'  => '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'grid'       => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
        'list'       => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'mouse-pointer' => '<path d="M3 3l7.1 16.9 2.3-6.6 6.6-2.3L3 3Z"/><path d="m13.3 13.3 4.7 4.7"/>',
        'user-plus'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
    ];
    $path = $paths[$name] ?? $paths['sparkle'];
    $class = $class ? ' class="' . e($class) . '"' : '';
    return '<svg' . $class . ' width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

/* ---------------- DB error page ---------------- */

function render_db_error_page(Throwable $e): void
{
    http_response_code(503);
    header('Retry-After: 30');

    $fail = function_exists('db_fail_info') ? db_fail_info() : [];
    $diag = function_exists('db_diagnostics') ? db_diagnostics() : [];

    $title  = (string) ($fail['title'] ?? 'Database se connection nahi ho paya');
    $hint   = (string) ($fail['hint'] ?? 'config.php me database ki details check karein.');
    $raw    = (string) ($fail['message'] ?? $e->getMessage());
    $code   = (int) ($fail['code'] ?? 0);

    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $base = function_exists('base_url') ? base_url() : '';
    $setupUrl = $h($base . '/db-setup.php');
    $docUrl   = $h($base . '/check-db.php');
    $loginUrl = $h($base . '/login.php');

    // Technical detail (host/db/user/error) sirf localhost par ya logged-in Admin ko.
    // Public visitor ko sirf wajah + fix dikhta hai — koi DB detail nahi.
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $isLocal = ($ip === '127.0.0.1' || $ip === '::1' || strpos($ip, '192.168.') === 0 || strpos($ip, '10.') === 0);
    // DB down hai to is_admin()/current_user() kabhi exception na phenkein —
    // ye page khud hi DB-error ke liye hai, ise hamesha render hona chahiye.
    $isAdminViewer = false;
    try {
        $isAdminViewer = function_exists('is_logged_in') && is_logged_in() && function_exists('is_admin') && is_admin();
    } catch (Throwable $t) {
        $isAdminViewer = false;
    }
    $showDetail = ($isLocal || $isAdminViewer) && (bool) cfg('debug_db', true);

    $rows = [
        'Host'     => ($diag['host'] ?? '') . ':' . ($diag['port'] ?? ''),
        'Database' => $diag['database'] ?? '',
        'Username' => $diag['username'] ?? '',
        'PHP'      => ($diag['php'] ?? PHP_VERSION) . ' · PDO MySQL: ' . (!empty($diag['pdo_mysql']) ? 'ON' : 'OFF'),
    ];
    if (!empty($fail['tried'])) {
        $rows['Tried'] = implode(' | ', (array) $fail['tried']);
    }

    echo '<!DOCTYPE html><html lang="hi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Database Error · RP Master CRM</title>
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;display:grid;place-items:center;padding:22px 16px 40px;
       background:radial-gradient(circle at 20% 15%,#e0e7ff,#f8fafc 62%);
       font-family:"Segoe UI",system-ui,-apple-system,sans-serif;color:#0f172a}
  .card{max-width:680px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:22px;
        box-shadow:0 34px 70px -40px rgba(15,23,42,.45);padding:34px 32px;margin:auto}
  .icon{width:68px;height:68px;border-radius:19px;background:#fff7ed;color:#ea580c;display:grid;place-items:center;margin-bottom:18px}
  h1{font-size:21px;margin:0 0 6px;letter-spacing:-.02em}
  .why{display:inline-block;margin:6px 0 14px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;
       font-size:13px;font-weight:700;padding:7px 13px;border-radius:9px}
  p{color:#475569;font-size:14px;line-height:1.7;margin:0 0 12px}
  .fix{background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-size:13.5px;line-height:1.65;
       padding:13px 15px;border-radius:11px;margin:0 0 18px}
  .fix b{color:#14532d}
  .actions{display:flex;gap:10px;flex-wrap:wrap;margin:18px 0 8px}
  a.btn{text-decoration:none;font-size:13.5px;font-weight:700;padding:11px 18px;border-radius:11px;display:inline-flex;align-items:center;gap:7px}
  .primary{background:#4f46e5;color:#fff}
  .ghost{background:#f1f5f9;color:#334155}
  .ghost2{background:#fff;color:#4f46e5;border:1px solid #c7d2fe}
  details{margin-top:16px;border-top:1px solid #eef2f7;padding-top:14px}
  summary{cursor:pointer;font-size:12.5px;font-weight:700;color:#64748b;list-style:none}
  summary::-webkit-details-marker{display:none}
  table{width:100%;border-collapse:collapse;font-size:12.5px;margin-top:10px}
  td{padding:7px 8px;border-bottom:1px solid #f1f5f9;vertical-align:top;word-break:break-word}
  td:first-child{color:#64748b;width:110px;white-space:nowrap}
  code{background:#f1f5f9;padding:2px 6px;border-radius:6px;font-size:12px;color:#334155}
  .raw{margin-top:10px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;font-size:12px;
       padding:11px 13px;border-radius:9px;font-family:Consolas,ui-monospace,monospace;word-break:break-word}
  ol{margin:8px 0 0 18px;padding:0;color:#475569;font-size:13px;line-height:1.85}
  ol code{font-size:11.5px}
  .foot{margin-top:18px;font-size:11.5px;color:#94a3b8;text-align:center}
</style></head><body>
<div class="card">
  <div class="icon"><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
     stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>
     <path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/><path d="m10 9 4 4M14 9l-4 4"/></svg></div>

  <h1>Database se connection nahi ho paya</h1>
  <div class="why">' . $h($title) . ' <span style="font-weight:600;opacity:.7">' . ($code ? '(' . (int) $code . ')' : '') . '</span></div>

  <p>CRM ka data MySQL database me rehta hai. Jab tak connection nahi banega, login aur data nahi khulega.
     <b>Ab app chup-chaap kisi doosri jagah par nahi chal rahi</b> — isliye purana/demo data dikhne ka confusion nahi hoga.</p>

  <div class="fix"><b>Kya karein:</b> ' . $h($hint) . '</div>

  <div class="actions">
    <a class="btn primary" href="' . $setupUrl . '">DB Setup Wizard</a>
    <a class="btn ghost2" href="' . $docUrl . '">DB Doctor (check)</a>
    <a class="btn ghost" href="' . $loginUrl . '">Retry</a>
  </div>
  <p style="font-size:12px;color:#64748b;margin-top:4px">Wizard aur Doctor dono access key se protected hain — key Admin ke paas hai (README me bhi likhi hai).</p>';

    if ($showDetail) {
        echo '<details open><summary>Technical details (config + exact error)</summary><table>';
        foreach ($rows as $k => $v) {
            echo '<tr><td>' . $h($k) . '</td><td>' . $h($v) . '</td></tr>';
        }
        echo '</table><div class="raw">' . $h($raw) . '</div></details>';
    } else {
        echo '<p style="font-size:12px;color:#94a3b8;margin-top:10px">Technical detail sirf server/Admin ko dikhta hai.</p>';
    }

    echo '<details><summary>Hostinger par database kaise banayein / jodein</summary>
<ol>
  <li>hPanel &rarr; <b>Databases &rarr; MySQL Databases</b></li>
  <li>Naya database banayein — naam ban jayega <code>u12345678_rpcrm</code> jaisa (poora naam note karein)</li>
  <li>Wahin <b>MySQL user</b> banayein + <b>password</b> rakhein, aur user ko is database se <b>assign</b> karein</li>
  <li>Isi folder ki <code>config.php</code> me wahi 4 values daalein, ya <code>db-setup.php</code> kholein &rarr; details bhar ke <b>Save</b></li>
  <li>Site refresh karein — pehli baar tables ban jayengi</li>
  <li>Purana data kisi doosre database me hai? <code>db-setup.php</code> aapki saari databases list karke har ek me <b>users/clients ki ginti</b> dikhata hai — jisme aapke users hon, wahi chunein</li>
</ol></details>

<div class="foot">RP Master CRM · v' . $h(cfg('version', '')) . ' · Database Error</div>
</div></body></html>';
    exit;
}

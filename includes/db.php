<?php
/**
 * Database connection layer.
 * MySQL (XAMPP / Hostinger) + automatic SQLite fallback for quick preview/testing.
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

function db_driver(): string
{
    return $GLOBALS['__db_driver'] ?? 'mysql';
}

function db_ready(): bool
{
    return !empty($GLOBALS['__db_ready']);
}

/**
 * True jab config me MySQL set tha par connection fail hone ki wajah se
 * app SQLite file par chal raha hai (silent fallback).
 */
function db_fallback_active(): bool
{
    return !empty($GLOBALS['__db_fallback']);
}

function db_fallback_reason(): string
{
    return (string)($GLOBALS['__db_fallback_reason'] ?? '');
}

/* =====================================================================
   MySQL ERROR → insaan ki bhasha me wajah + fix
   ===================================================================== */

/** PDO exception se MySQL driver error code (1045, 1049, 2002 ...) */
function db_pdo_code(Throwable $e): int
{
    if ($e instanceof PDOException && isset($e->errorInfo[1]) && $e->errorInfo[1] !== null) {
        return (int) $e->errorInfo[1];
    }
    $msg = $e->getMessage();
    if (stripos($msg, 'could not find driver') !== false) return -1;
    if (preg_match('/SQLSTATE\[\w+\][^:]*:\s*(\d{3,5})/', $msg, $m)) return (int) $m[1];
    if (preg_match('/\b(1\d{3}|20\d{2})\b/', $msg, $m)) return (int) $m[1];
    return 0;
}

/** Code → [short title, what to do] */
function db_error_hint(int $code): array
{
    switch ($code) {
        case -1:
            return ['PHP me MySQL driver (pdo_mysql) nahi hai',
                'Hostinger: hPanel → Advanced → PHP Configuration → Extensions me pdo_mysql / mysqli ON karein (ya support se kehein).'];
        case 1045:
            return ['Database ka username ya password galat hai',
                'hPanel → Databases → MySQL Databases me jo user banaya tha, uska poora naam (jaise u12345678_rpcrm) aur wahi password config.php me daalein. Password me special character ho to quotes ke andar rakhein.'];
        case 1044:
            return ['Database ka naam galat hai (ya user ko us database ki permission nahi)',
                'Sabse aam wajah: database ka naam adhura likha hai. Hostinger par poora naam chahiye — jaise u12345678_rpcrm (sirf rpcrm nahi). hPanel → Databases me naam copy karein. Naam sahi hone par bhi ye error aaye to usi page se apne MySQL user ko database se "Assign" (All Privileges) karein.'];
        case 1049:
            return ['Ye database exist nahi karta',
                'Hostinger: hPanel → Databases me database banayein aur poora naam (u12345678_rpcrm) config.php me daalein. XAMPP: phpMyAdmin me database banayein — ya agar user root hai to apne aap ban jayega (ek baar page refresh karein).'];
        case 2002:
        case 2003:
            return ['Database server se connection hi nahi bana',
                'Host zyada tar "localhost" hi hota hai. Agar aapne IP daala hai to use "localhost" karein. XAMPP me MySQL start hai ya nahi check karein.'];
        case 2005:
            return ['Database host ka naam galat hai',
                'config.php me host = localhost rakhein (Hostinger par DB host hamesha localhost hota hai).'];
        case 2006:
            return ['Database server ne connection kaat diya',
                'Server thoda busy hai — 10-20 second baad retry karein. Baar-baar ho to host support se kehein.'];
        case 1040:
            return ['Server par connections ki limit full hai',
                'Thodi der baad retry karein. Baar-baar aaye to host support ko bataayein.'];
        case 1698:
        case 1524:
            return ['Root user socket-login par hai (password nahi)',
                'XAMPP/Linux: phpMyAdmin me root ke liye password set karein, ya ek naya MySQL user banakar config.php me wahi use karein.'];
        case 2059:
            return ['Auth plugin mismatch (MySQL 8)',
                'Naya MySQL user banayein "mysql_native_password" ke saath, ya host support se plugin check karwayein.'];
        case 1046:
            return ['Koi database select nahi hua',
                'config.php me database ka naam khaali nahi hona chahiye.'];
        default:
            return ['Database connect nahi hua',
                'config.php me host / database / username / password check karein, phir /db-setup.php se test karein.'];
    }
}

function db_error_message(Throwable $e): string
{
    $msg = $e->getMessage();
    // Credentials / SQLSTATE hide karo (safe short message)
    $msg = preg_replace('/SQLSTATE\[[^\]]*\](\s*\[[^\]]*\])?/', '', $msg);
    $msg = preg_replace('/\s+/', ' ', (string) $msg);
    return trim($msg) ?: 'Database connection failed.';
}

/** Aakhri fail ki poori detail (error page / tools ke liye) */
function db_fail_info(): array
{
    return (array) ($GLOBALS['__db_fail'] ?? []);
}

/** Diagnostics — tools aur settings card ke liye */
function db_diagnostics(): array
{
    $cfg  = (array) cfg('db');
    $fail = db_fail_info();
    return [
        'connected'   => db_ready() && db_driver() === 'mysql',
        'driver'      => db_driver(),
        'fallback'    => db_fallback_active(),
        'host'        => (string) ($cfg['host'] ?? ''),
        'port'        => (int) ($cfg['port'] ?? 3306),
        'database'    => (string) ($cfg['database'] ?? ''),
        'username'    => (string) ($cfg['username'] ?? ''),
        'pdo_mysql'   => in_array('mysql', PDO::getAvailableDrivers(), true),
        'pdo_sqlite'  => in_array('sqlite', PDO::getAvailableDrivers(), true),
        'mysqli'      => extension_loaded('mysqli'),
        'php'         => PHP_VERSION,
        'fail_code'   => (int) ($fail['code'] ?? 0),
        'fail_title'  => (string) ($fail['title'] ?? ''),
        'fail_hint'   => (string) ($fail['hint'] ?? ''),
        'fail_raw'    => (string) ($fail['message'] ?? ''),
        'tried'       => (array) ($fail['tried'] ?? []),
        'sqlite_file' => (string) ($cfg['sqlite_path'] ?? (__DIR__ . '/../storage/crm.sqlite')),
    ];
}

/* =====================================================================
   CONNECTION TARGETS — localhost / 127.0.0.1 / socket
   Hostinger aur XAMPP dono me se jo chal jaye, wahi use hoga.
   ===================================================================== */
function db_targets(array $cfg): array
{
    $host   = trim((string) ($cfg['host'] ?? 'localhost'));
    $port   = (int) ($cfg['port'] ?? 3306);
    $socket = trim((string) ($cfg['socket'] ?? ''));
    if ($port <= 0) $port = 3306;

    // "localhost:3307" jaisa likh diya ho to tod dein
    if (strpos($host, ':') !== false && substr_count($host, ':') === 1) {
        [$h, $p] = explode(':', $host, 2);
        if (ctype_digit($p)) { $host = $h; $port = (int) $p; }
    }

    $out = [];
    if ($socket !== '') {
        $out[] = ['socket' => $socket, 'host' => '', 'port' => 0, 'label' => 'socket: ' . $socket];
    }
    $out[] = ['socket' => '', 'host' => $host, 'port' => $port, 'label' => $host . ':' . $port];
    if (strcasecmp($host, 'localhost') === 0) {
        $out[] = ['socket' => '', 'host' => '127.0.0.1', 'port' => $port, 'label' => '127.0.0.1:' . $port];
    } elseif ($host === '127.0.0.1') {
        $out[] = ['socket' => '', 'host' => 'localhost', 'port' => $port, 'label' => 'localhost:' . $port];
    }
    return $out;
}

function db_dsn(array $target, string $dbname = ''): string
{
    if (!empty($target['socket'])) {
        $dsn = 'mysql:unix_socket=' . $target['socket'];
    } else {
        $dsn = 'mysql:host=' . $target['host'] . ';port=' . (int) $target['port'];
    }
    if ($dbname !== '') $dsn .= ';dbname=' . $dbname;
    return $dsn . ';charset=utf8mb4';
}

function db(): PDO
{
    static $pdo = null;
    static $driver = null;
    static $busy = false;

    if ($pdo instanceof PDO) return $pdo;
    if ($busy) {
        throw new RuntimeException('Database initialisation is already in progress.');
    }
    $busy = true;

    try {
        $cfg = (array) cfg('db');
        $wantMysql = (($cfg['driver'] ?? 'mysql') === 'mysql');
        $lastError = null;
        $tried = [];

        /* ---------- 1) MySQL ---------- */
        if ($wantMysql) {
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 5,
            ];
            $dbname = (string) ($cfg['database'] ?? '');
            $user   = (string) ($cfg['username'] ?? '');
            $pass   = (string) ($cfg['password'] ?? '');
            $driverLoaded = in_array('mysql', PDO::getAvailableDrivers(), true);

            if (!$driverLoaded) {
                $lastError = new RuntimeException('could not find driver (pdo_mysql)');
            } else {
                foreach (db_targets($cfg) as $target) {
                    try {
                        $pdo = new PDO(db_dsn($target, $dbname), $user, $pass, $options);
                        $driver = 'mysql';
                        $GLOBALS['__db_target_used'] = $target['label'];
                        break;
                    } catch (Throwable $e) {
                        $lastError = $e;
                        $tried[] = $target['label'] . ' → ' . db_error_message($e);

                        // Database hi nahi bana? CREATE sirf tab:
                        //   • config me create_database = true, ya
                        //   • local XAMPP jaisa setup (localhost + user root)
                        // Hostinger par kabhi automatic create nahi hota (wahan user ko
                        // apne prefix ke bahar CREATE permission nahi hoti — aur galat
                        // naam se naya khaali DB ban jana hi sabse badi confusion thi).
                        $localRoot = (strcasecmp((string)$target['host'], 'localhost') === 0
                                      || $target['host'] === '127.0.0.1')
                                     && strtolower((string)$user) === 'root';
                        if (db_pdo_code($e) === 1049 && (!empty($cfg['create_database']) || $localRoot)) {
                            try {
                                $tmp = new PDO(db_dsn($target, ''), $user, $pass, $options);
                                $safe = str_replace('`', '', $dbname);
                                $tmp->exec("CREATE DATABASE IF NOT EXISTS `{$safe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                                $tmp = null;
                                $pdo = new PDO(db_dsn($target, $dbname), $user, $pass, $options);
                                $driver = 'mysql';
                                $GLOBALS['__db_target_used'] = $target['label'];
                                break;
                            } catch (Throwable $createErr) {
                                $lastError = $createErr;
                                $tried[] = 'CREATE DATABASE → ' . db_error_message($createErr);
                            }
                        }
                    }
                }
            }

            if (!$pdo instanceof PDO) {
                $code = db_pdo_code($lastError ?? new RuntimeException('Unknown error'));
                [$title, $hint] = db_error_hint($code);

                // Live hosting par XAMPP ke default (root + khaali password) kabhi kaam nahi karte —
                // is case ko alag se pehchan kar seedha batao (warna user "username galat" samajh kar
                // password badalta rehta hai).
                if ($code === 1045 && strtolower(trim($user)) === 'root' && trim($pass) === '') {
                    $title = 'config.php abhi XAMPP ke default par hai (root / khaali password)';
                    $hint  = 'Live hosting par "root" user kabhi kaam nahi karta. hPanel → Databases → MySQL Databases me apna database + user banayein '
                           . '(poora naam, jaise u12345678_rpcrm) aur wahi 3 values config.php me daalein — '
                           . 'ya db-setup.php kholein aur ek click me save karein.';
                }
                $GLOBALS['__db_fail'] = [
                    'code'     => $code,
                    'title'    => $title,
                    'hint'     => $hint,
                    'message'  => db_error_message($lastError ?? new RuntimeException('Unknown error')),
                    'host'     => (string) ($cfg['host'] ?? ''),
                    'port'     => (int) ($cfg['port'] ?? 3306),
                    'database' => $dbname,
                    'username' => $user,
                    'tried'    => $tried,
                    'driver_ok' => $driverLoaded,
                ];
            }
        }

        /* ---------- 2) SQLite — SIRF jab config me explicitly on ho ---------- */
        if (!$pdo instanceof PDO) {
            if (empty($cfg['auto_fallback_sqlite'])) {
                $fail = db_fail_info();
                throw new RuntimeException(
                    ($fail['title'] ?? 'Database connect nahi hua') . '. ' . ($fail['hint'] ?? '')
                );
            }
            $path = $cfg['sqlite_path'] ?? (__DIR__ . '/../storage/crm.sqlite');
            $dir = dirname($path);
            if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $pdo = new PDO('sqlite:' . $path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            $driver = 'sqlite';

            if ($wantMysql) {
                $GLOBALS['__db_fallback'] = true;
                $GLOBALS['__db_fallback_reason'] = (string) ((db_fail_info()['title'] ?? '') . ' — ' . db_error_message($lastError ?? new RuntimeException('Unknown error')));
                $GLOBALS['__db_missing_db'] = (string) ($cfg['database'] ?? '');
            }
        }

        $GLOBALS['__db_driver'] = $driver;
        $GLOBALS['__db_ready'] = true;

        /* ---------- 3) Auto install ---------- */
        if (cfg('auto_install', true) && !db_installed($pdo)) {
            require_once __DIR__ . '/schema.php';
            require_once __DIR__ . '/seed.php';
            db_install($pdo, (bool) cfg('seed_demo_data', true), $driver);
        }

        return $pdo;
    } finally {
        $busy = false;
    }
}

function db_installed(PDO $pdo): bool
{
    try {
        $pdo->query("SELECT 1 FROM users LIMIT 1");
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function db_install(PDO $pdo, bool $seed = true, ?string $driver = null): void
{
    $driver = $driver ?? ($GLOBALS['__db_driver'] ?? 'mysql');
    require_once __DIR__ . '/schema.php';
    require_once __DIR__ . '/seed.php';

    foreach (crm_schema_statements($driver) as $sql) {
        $pdo->exec($sql);
    }

    seed_base_data($pdo);
    if ($seed) {
        seed_demo_data($pdo);
    }

    // Fresh install hua — login page / admin panel par notice dikhane ke liye
    $GLOBALS['__db_just_installed'] = true;
    try {
        if (function_exists('set_setting') && !setting('fresh_install_at')) {
            set_setting('fresh_install_at', date('Y-m-d H:i:s'));
        }
    } catch (Throwable $e) {
        // ignore — sirf notice hai
    }
}

/** True jab is request me database fresh install hua (tables khaali thi). */
function db_just_installed(): bool
{
    return !empty($GLOBALS['__db_just_installed']);
}

function db_reset(PDO $pdo, bool $seed = true, ?string $driver = null): void
{
    $driver = $driver ?? ($GLOBALS['__db_driver'] ?? 'mysql');
    require_once __DIR__ . '/schema.php';

    $tables = ['activity_feed', 'announcements', 'tasks', 'mobile_registry', 'teams', 'recycle_bin', 'daily_reports', 'chat_group_reads', 'chat_group_members', 'chat_groups', 'call_logs', 'eod_reports', 'status_reports',
        'route_tokens', 'edit_logs', 'chats', 'events', 'attendance_permissions', 'attendance',
        'collections', 'client_remarks', 'clients', 'statuses', 'otps', 'login_attempts', 'settings', 'user_perms', 'users'];
    foreach ($tables as $t) {
        try { $pdo->exec("DROP TABLE IF EXISTS {$t}"); } catch (Throwable $e) {}
    }
    db_install($pdo, $seed, $driver);
}

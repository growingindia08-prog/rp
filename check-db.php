<?php
/**
 * RP Master CRM — Database Doctor
 * ------------------------------------------------------------------
 * USE:  https://yoursite.com/check-db.php   (key: rpcheck123)
 *
 * Ye file DOOLHA hai: app se alag chalti hai, isliye database tuta ho
 * tab bhi khulti hai. Yahan se pata chalta hai:
 *   • App kis database par chalne ki koshish kar rahi hai
 *   • Connection kyun fail ho raha hai (exact MySQL error code)
 *   • Kaunsi databases me pehle se CRM data (users/clients) hai
 *   • Server par PHP extensions / permissions theek hain ya nahi
 *
 * !! Kaam hone ke baad is file ko server se DELETE kar dein !!
 */

$KEY = getenv('RP_SETUP_KEY') ?: 'rpcheck123';
// !! Default key 'rpcheck123' purane zip/docs me public ho chuki hai — live server par
//    RP_SETUP_KEY env var set karke key badlein, ya tools ka kaam khatm hote hi files delete kar dein.

/* ---------------- key protection (URL me key nahi rehti) ---------------- */
if (!function_exists('rp_tool_access')) {
    function rp_tool_access(string $key): bool
    {
        $cookieName = 'rp_tool_' . substr(sha1($key), 0, 6);
        $expected   = hash_hmac('sha256', 'rp-tool-access', $key);
        $cookieVal  = (string) ($_COOKIE[$cookieName] ?? '');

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

        if (isset($_GET['key']) && hash_equals($key, (string) $_GET['key'])) {
            $setCookie();
            $clean = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
            header('Location: ' . ($clean !== false && $clean !== '' ? $clean : '/'), true, 302);
            exit;
        }
        if ($cookieVal !== '' && hash_equals($expected, $cookieVal)) return true;
        if (isset($_POST['key']) && hash_equals($key, (string) $_POST['key'])) {
            $setCookie();
            $clean = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?');
            header('Location: ' . ($clean !== false && $clean !== '' ? $clean : '/'), true, 302);
            exit;
        }
        // App me logged-in Admin → seedha andar (error page / settings ke buttons isi par chalte hain).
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
    ?><!DOCTYPE html><html lang="hi"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>Access key required</title>
    <style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f1f5f9;font-family:"Segoe UI",system-ui,sans-serif;color:#0f172a;padding:20px}
    .box{max-width:420px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:30px;box-shadow:0 24px 50px -30px rgba(15,23,42,.35)}
    h1{font-size:17px;margin:0 0 8px}p{font-size:13px;color:#64748b;line-height:1.6;margin:0 0 18px}
    input{width:100%;height:42px;border:1px solid #e2e8f0;border-radius:10px;padding:0 12px;font-size:14px;box-sizing:border-box}
    button{margin-top:12px;width:100%;height:42px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font-size:14px;font-weight:600;cursor:pointer}</style></head>
    <body><form class="box" method="post">
      <h1>Access key required</h1>
      <p>Ye tool protected hai. Access key README / installation guide me hai. Key ek baar daalne par 1 ghante ke liye yaad rehti hai.</p>
      <input type="password" name="key" placeholder="Access key" autofocus autocomplete="off" required>
      <button type="submit">Open DB Doctor</button>
    </form></body></html><?php
    exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '0');

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

$root   = __DIR__;
$cfgFile = $root . '/config.php';
$storage = $root . '/storage';
$cfg    = is_file($cfgFile) ? @include $cfgFile : [];
$dbCfg  = (array) ($cfg['db'] ?? []);
$cfgReadable = is_array($cfg) && $cfg !== [];

/* ---------------- helpers ---------------- */
function doc_try(string $dsn, string $user, string $pass): array
{
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 6,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return ['ok' => true, 'pdo' => $pdo, 'code' => 0, 'msg' => ''];
    } catch (Throwable $e) {
        $code = 0;
        if ($e instanceof PDOException && isset($e->errorInfo[1])) $code = (int) $e->errorInfo[1];
        $msg = preg_replace('/SQLSTATE\[\w+\](\s*\[[^\]]*\])?/', '', $e->getMessage());
        if (stripos($e->getMessage(), 'could not find driver') !== false) $code = -1;
        return ['ok' => false, 'pdo' => null, 'code' => $code, 'msg' => trim((string) $msg)];
    }
}

function doc_hint(int $code): string
{
    $map = [
        -1  => 'PHP me pdo_mysql extension nahi hai — host panel se ON karein.',
        1045 => 'Username/password galat hai (Hostinger user aksar u12345678_nam hota hai).',
        1044 => 'Database ka naam galat hai (poora u12345678_xxx likhein) ya user ko DB se assign nahi kiya.',
        1049 => 'Database exist nahi karta — naam galat hai ya DB bana hi nahi.',
        2002 => 'Server se connection nahi bana — host galat / MySQL band.',
        2003 => 'Server se connection nahi bana — host galat / MySQL band.',
        2005 => 'Host resolve nahi hua — host = localhost rakhein.',
        2006 => 'Server ne connection kaat diya — thodi der baad retry.',
        1040 => 'Connections ki limit full — thodi der baad retry.',
        1698 => 'Root user socket-login par hai — password wala user banayein.',
        2059 => 'MySQL 8 auth plugin issue — naya user (native password) banayein.',
    ];
    return $map[$code] ?? 'config.php ki DB details check karein.';
}

$host   = (string) ($dbCfg['host'] ?? 'localhost');
$port   = (int) ($dbCfg['port'] ?? 3306);
$socket = (string) ($dbCfg['socket'] ?? '');
$dbname = (string) ($dbCfg['database'] ?? '');
$user   = (string) ($dbCfg['username'] ?? '');
$pass   = (string) ($dbCfg['password'] ?? '');
$fallbackOn = !empty($dbCfg['auto_fallback_sqlite']);

/* ---------------- environment ---------------- */
$drivers   = PDO::getAvailableDrivers();
$ext = [
    'pdo_mysql'   => in_array('mysql', $drivers, true),
    'pdo_sqlite'  => in_array('sqlite', $drivers, true),
    'mysqli'      => extension_loaded('mysqli'),
    'mbstring'    => extension_loaded('mbstring'),
    'openssl'     => extension_loaded('openssl'),
    'zip'         => class_exists('ZipArchive'),
    'fileinfo'    => extension_loaded('fileinfo'),
    'json'        => extension_loaded('json'),
];
$storageWritable = is_dir($storage) && is_writable($storage);
$configWritable  = is_file($cfgFile) && is_writable($cfgFile);

/* ---------------- connection attempts ---------------- */
$targets = [];
if ($socket !== '') $targets[] = ['label' => 'socket: ' . $socket, 'dsn' => 'mysql:unix_socket=' . $socket . ';charset=utf8mb4', 'noDb' => 'mysql:unix_socket=' . $socket . ';charset=utf8mb4'];
$targets[] = ['label' => $host . ':' . $port, 'dsn' => 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname . ';charset=utf8mb4', 'noDb' => 'mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4'];
if (strcasecmp($host, 'localhost') === 0) {
    $targets[] = ['label' => '127.0.0.1:' . $port, 'dsn' => 'mysql:host=127.0.0.1;port=' . $port . ';dbname=' . $dbname . ';charset=utf8mb4', 'noDb' => 'mysql:host=127.0.0.1;port=' . $port . ';charset=utf8mb4'];
} elseif ($host === '127.0.0.1') {
    $targets[] = ['label' => 'localhost:' . $port, 'dsn' => 'mysql:host=localhost;port=' . $port . ';dbname=' . $dbname . ';charset=utf8mb4', 'noDb' => 'mysql:host=localhost;port=' . $port . ';charset=utf8mb4'];
}

$results = [];
$pdoOk = null;
$usedTarget = '';
$serverPdo = null;
foreach ($targets as $t) {
    $r = doc_try($t['dsn'], $user, $pass);
    $results[] = ['label' => $t['label'], 'ok' => $r['ok'], 'code' => $r['code'], 'msg' => $r['msg']];
    if ($r['ok'] && !$pdoOk) { $pdoOk = $r['pdo']; $usedTarget = $t['label']; }
    // bina dbname wala connection (DB list / create ke liye)
    if (!$serverPdo) {
        $r2 = doc_try($t['noDb'], $user, $pass);
        if ($r2['ok']) $serverPdo = $r2['pdo'];
    }
}

/* ---------------- database inventory ---------------- */
$inventory = [];
$canList = false;
if ($serverPdo) {
    try {
        foreach ($serverPdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN) as $db) {
            if (in_array($db, ['information_schema', 'performance_schema', 'mysql', 'sys'], true)) continue;
            $row = ['name' => $db, 'users' => null, 'clients' => null, 'tables' => null];
            try {
                $tables = $serverPdo->query('SHOW TABLES FROM `' . str_replace('`', '', $db) . '`')->fetchAll(PDO::FETCH_COLUMN);
                $row['tables'] = count($tables);
                if (in_array('users', $tables, true)) {
                    $row['users'] = (int) $serverPdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $db) . '`.users')->fetchColumn();
                }
                if (in_array('clients', $tables, true)) {
                    $row['clients'] = (int) $serverPdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $db) . '`.clients')->fetchColumn();
                }
            } catch (Throwable $e) { /* access nahi hai to chhod dein */ }
            $inventory[] = $row;
        }
        $canList = true;
        usort($inventory, fn($a, $b) => ($b['users'] ?? -1) <=> ($a['users'] ?? -1));
    } catch (Throwable $e) {
        $canList = false;
    }
}

/* ---------------- connected DB details ---------------- */
$dbInfo = null;
if ($pdoOk) {
    try {
        $vers = (string) $pdoOk->query('SELECT VERSION()')->fetchColumn();
        $tables = $pdoOk->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $users = [];
        if (in_array('users', $tables, true)) {
            $users = $pdoOk->query('SELECT id, userid, username, role, status FROM users ORDER BY id LIMIT 25')->fetchAll();
        }
        $counts = [];
        foreach (['clients', 'collections', 'attendance', 'client_remarks', 'route_tokens'] as $t) {
            if (in_array($t, $tables, true)) {
                try { $counts[$t] = (int) $pdoOk->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn(); } catch (Throwable $e) {}
            }
        }
        $dbInfo = ['version' => $vers, 'tables' => $tables, 'users' => $users, 'counts' => $counts];
    } catch (Throwable $e) {}
}

/* ---------------- sqlite fallback file ---------------- */
$sqliteFile = (string) ($dbCfg['sqlite_path'] ?? ($storage . '/crm.sqlite'));
$sqliteExists = is_file($sqliteFile);
$sqliteSize = $sqliteExists ? (int) filesize($sqliteFile) : 0;

$status = $pdoOk ? 'ok' : 'fail';
?>
<!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>DB Doctor · RP Master CRM</title>
<style>
  *{box-sizing:border-box}
  body{margin:0;padding:24px 14px 60px;background:#f4f6fb;color:#15203c;font-family:"Segoe UI",system-ui,-apple-system,sans-serif}
  .wrap{max-width:900px;margin:0 auto}
  h1{font-size:20px;margin:0 0 4px}
  .sub{color:#66708c;font-size:13px;margin-bottom:18px}
  .hero{border-radius:16px;padding:18px 20px;margin-bottom:16px;border:1px solid}
  .hero.ok{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
  .hero.bad{background:#fef2f2;border-color:#fecaca;color:#991b1b}
  .hero h2{margin:0 0 6px;font-size:16px}
  .hero p{margin:0;font-size:13.5px;line-height:1.6}
  .hero code{background:rgba(0,0,0,.06);padding:2px 6px;border-radius:6px}
  .card{background:#fff;border:1px solid #e4e8f4;border-radius:14px;padding:16px 18px;margin-bottom:14px;box-shadow:0 2px 10px rgba(20,30,80,.04)}
  .card h3{margin:0 0 12px;font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:#66708c}
  table{width:100%;border-collapse:collapse;font-size:13px}
  th,td{text-align:left;padding:7px 9px;border-bottom:1px solid #eef1f9;vertical-align:top}
  th{font-size:11px;text-transform:uppercase;letter-spacing:.03em;color:#8490ad;font-weight:600}
  td.k{color:#66708c;width:190px;white-space:nowrap}
  code{font-family:ui-monospace,Consolas,monospace;font-size:12.3px;background:#f2f5fd;padding:1px 5px;border-radius:5px}
  .pill{display:inline-block;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:700}
  .pill.g{background:#dcfce7;color:#166534}.pill.r{background:#fee2e2;color:#991b1b}.pill.y{background:#fef3c7;color:#92400e}.pill.b{background:#e0e7ff;color:#3730a3}
  .actions{display:flex;gap:10px;flex-wrap:wrap;margin:6px 0 18px}
  a.btn{text-decoration:none;font-size:13.5px;font-weight:700;padding:10px 16px;border-radius:10px;display:inline-block}
  .p{background:#4f46e5;color:#fff}.gh{background:#fff;color:#334155;border:1px solid #dbe1f0}
  .msg{font-family:ui-monospace,Consolas,monospace;font-size:12px;color:#7c2d12;background:#fff7ed;border:1px solid #fed7aa;padding:8px 10px;border-radius:8px;margin-top:8px;word-break:break-word}
  ul{margin:8px 0 0 18px;padding:0;font-size:13px;line-height:1.7;color:#3d4767}
  .warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:11px;padding:12px 14px;font-size:13px;line-height:1.6;margin-top:10px}
  .foot{text-align:center;font-size:11.5px;color:#94a3b8;margin-top:18px}
</style>
</head>
<body>
<div class="wrap">
  <h1>DB Doctor — RP Master CRM</h1>
  <div class="sub">Ye page app se alag chalta hai, isliye database tuta ho tab bhi khulta hai. Sab kuch yahin se pata chal jayega.</div>

  <?php if ($status === 'ok'): ?>
    <div class="hero ok">
      <h2>✔ MySQL database connected hai</h2>
      <p><b><?= h($dbname) ?></b> (<?= h($usedTarget) ?>) — <?= count($dbInfo['tables'] ?? []) ?> tables mile.
      App isi database par chal rahi hai. Login bhi isi ke users se hoga.</p>
    </div>
  <?php else: ?>
    <div class="hero bad">
      <h2>✖ MySQL se connection nahi bana</h2>
      <p>App ab <b>is database par nahi</b> chal rahi. Neeche exact wajah di gayi hai —
      theek karne ke baad is page ko refresh karein.</p>
      <?php if ($fallbackOn): ?>
        <p style="margin-top:8px">⚠ config.php me <code>auto_fallback_sqlite => true</code> hai — app abhi temporary SQLite file par chal sakti hai.
        <b>Asli data wahan nahi hota.</b> Connection theek hone ke baad ise <code>false</code> kar dein.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="actions">
    <a class="btn p" href="db-setup.php">DB Setup Wizard (details badlein)</a>
    <a class="btn gh" href="check-db.php">Dobara test karein</a>
  </div>

  <!-- 1. Connection attempts -->
  <div class="card">
    <h3>1 · Connection test (jo bhi try kiya gaya)</h3>
    <table>
      <tr><th>Target</th><th>Result</th><th>MySQL error</th></tr>
      <?php foreach ($results as $r): ?>
        <tr>
          <td><code><?= h($r['label']) ?></code></td>
          <td><?= $r['ok'] ? '<span class="pill g">OK</span>' : '<span class="pill r">FAIL</span>' ?></td>
          <td>
            <?php if ($r['ok']): ?>
              <span class="pill b">connected</span>
            <?php else: ?>
              <span class="pill y"><?= $r['code'] ? h($r['code']) : '—' ?></span>
              <?= h(doc_hint($r['code'])) ?>
              <div class="msg"><?= h($r['msg']) ?></div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <!-- 2. Config -->
  <div class="card">
    <h3>2 · config.php (jo app use kar rahi hai)</h3>
    <table>
      <tr><td class="k">Config file</td><td><?= $cfgReadable ? '<span class="pill g">padhi gayi</span>' : '<span class="pill r">nahi padhi</span>' ?> <code><?= h($cfgFile) ?></code></td></tr>
      <tr><td class="k">Host / Port</td><td><code><?= h($host) ?></code> / <code><?= h($port) ?></code> <?= $socket !== '' ? '(socket: ' . h($socket) . ')' : '' ?></td></tr>
      <tr><td class="k">Database</td><td><code><?= h($dbname !== '' ? $dbname : '— khaali —') ?></code></td></tr>
      <tr><td class="k">Username</td><td><code><?= h($user !== '' ? $user : '— khaali —') ?></code></td></tr>
      <tr><td class="k">Password</td><td><?= $pass !== '' ? '<span class="pill b">set hai</span> (' . strlen($pass) . ' characters)' : '<span class="pill y">khaali hai</span>' ?></td></tr>
      <tr><td class="k">SQLite fallback</td><td><?= $fallbackOn ? '<span class="pill y">ON (demo mode)</span>' : '<span class="pill g">OFF (recommended)</span>' ?></td></tr>
      <tr><td class="k">DB auto-create</td><td><?= !empty($dbCfg['create_database']) ? '<span class="pill y">ON</span>' : '<span class="pill g">OFF</span>' ?></td></tr>
    </table>
  </div>

  <!-- 3. Purana data kahan hai -->
  <div class="card">
    <h3>3 · Aapki saari databases (purana data pehchanein)</h3>
    <?php if (!$canList): ?>
      <p style="font-size:13px;color:#66708c;margin:0">Is user ko database list dekhne ki permission nahi (shared hosting par normal hai).
      Neeche config wale database ka result dekhein.</p>
      <?php if ($pdoOk && $dbInfo): ?>
        <p style="font-size:13px;margin:10px 0 0">Is database me: <b><?= count($dbInfo['users']) ?></b> users,
        <?= (int) ($dbInfo['counts']['clients'] ?? 0) ?> clients</p>
      <?php endif; ?>
    <?php else: ?>
      <table>
        <tr><th>Database</th><th>Tables</th><th>Users</th><th>Clients</th><th></th></tr>
        <?php foreach ($inventory as $row): ?>
          <tr>
            <td><code><?= h($row['name']) ?></code></td>
            <td><?= $row['tables'] === null ? '—' : (int) $row['tables'] ?></td>
            <td><?= $row['users'] === null ? '—' : '<b>' . (int) $row['users'] . '</b>' ?></td>
            <td><?= $row['clients'] === null ? '—' : (int) $row['clients'] ?></td>
            <td>
              <?php if ($row['name'] === $dbname): ?>
                <span class="pill b">config me yahi hai</span>
              <?php elseif (($row['users'] ?? 0) > 0): ?>
                <span class="pill g">purana CRM data</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
      <div class="warn">Jis database me aapke <b>purane users</b> dikh rahe hain, wahi config me daalein
      (ya Setup Wizard se choose karein). Galat database chunne par naya khaali CRM khulega.</div>
    <?php endif; ?>
  </div>

  <!-- 4. Connected DB ka andar -->
  <?php if ($pdoOk && $dbInfo): ?>
  <div class="card">
    <h3>4 · Is database ke andar kya hai</h3>
    <table>
      <tr><td class="k">MySQL version</td><td><?= h($dbInfo['version']) ?></td></tr>
      <tr><td class="k">Tables</td><td><?= (int) count($dbInfo['tables']) ?> — <?= h(implode(', ', array_slice($dbInfo['tables'], 0, 12))) ?><?= count($dbInfo['tables']) > 12 ? ' …' : '' ?></td></tr>
      <tr><td class="k">Counts</td><td>
        <?php foreach ($dbInfo['counts'] as $t => $c): ?>
          <span class="pill b"><?= h($t) ?>: <?= (int) $c ?></span>
        <?php endforeach; ?>
      </td></tr>
    </table>
    <?php if ($dbInfo['users']): ?>
      <table style="margin-top:12px">
        <tr><th>ID</th><th>User ID</th><th>Name</th><th>Role</th><th>Status</th></tr>
        <?php foreach ($dbInfo['users'] as $u): ?>
          <tr><td><?= (int) $u['id'] ?></td><td><code><?= h($u['userid']) ?></code></td><td><?= h($u['username']) ?></td><td><?= h($u['role']) ?></td><td><?= h($u['status']) ?></td></tr>
        <?php endforeach; ?>
      </table>
    <?php else: ?>
      <div class="warn">Is database me <code>users</code> table hi nahi hai — matlab CRM yahan install nahi hua.
      Sahi database chunein ya pehli baar setup karein.</div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- 5. Server environment -->
  <div class="card">
    <h3>5 · Server / PHP</h3>
    <table>
      <tr><td class="k">PHP</td><td><code><?= h(PHP_VERSION) ?></code> · <?= h(PHP_SAPI) ?></td></tr>
      <tr><td class="k">PDO drivers</td><td><?= $drivers ? h(implode(', ', $drivers)) : '<span class="pill r">koi nahi</span>' ?></td></tr>
      <tr><td class="k">Extensions</td><td>
        <?php foreach ($ext as $name => $ok): ?>
          <span class="pill <?= $ok ? 'g' : 'r' ?>"><?= h($name) ?></span>
        <?php endforeach; ?>
      </td></tr>
      <tr><td class="k">storage/ writable</td><td><?= $storageWritable ? '<span class="pill g">haan</span>' : '<span class="pill r">nahi — chmod 755/775</span>' ?></td></tr>
      <tr><td class="k">config.php writable</td><td><?= $configWritable ? '<span class="pill g">haan</span>' : '<span class="pill y">nahi (wizard save nahi kar payega — manually edit karein)</span>' ?></td></tr>
      <tr><td class="k">HTTPS</td><td><?= (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? '<span class="pill g">on</span>' : '<span class="pill y">off</span>' ?></td></tr>
      <tr><td class="k">Server time</td><td><code><?= h(date('Y-m-d H:i:s')) ?></code> (<?= h(date_default_timezone_get()) ?>)</td></tr>
    </table>
  </div>

  <!-- 6. SQLite fallback -->
  <div class="card">
    <h3>6 · SQLite fallback file</h3>
    <?php if ($sqliteExists): ?>
      <p style="font-size:13px;margin:0">
        <span class="pill y">mili</span> <code><?= h($sqliteFile) ?></code> (<?= number_format($sqliteSize / 1024) ?> KB)<br>
        <span style="color:#92400e">Ye file app ne tab banayi jab MySQL connect nahi hua tha. Isme sirf demo/temporary data hota hai —
        aapka asli data nahi. MySQL theek hone ke baad ise delete kar dein (wizard me option hai).</span>
      </p>
    <?php else: ?>
      <p style="font-size:13px;margin:0"><span class="pill g">nahi hai</span> — app sirf MySQL par chal rahi hai. ✔</p>
    <?php endif; ?>
  </div>

  <!-- 7. Next steps -->
  <div class="card">
    <h3>7 · Aage kya karein</h3>
    <ul>
      <?php if ($status === 'ok'): ?>
        <li>Sab theek hai. Ab site kholein aur apne <b>purane user</b> se login karein.</li>
        <li>Live jaane se pehle: <code>config.php</code> me <code>debug_db =&gt; false</code>, <code>demo_mode =&gt; false</code>, aur ye tool files (<code>check-db.php</code>, <code>db-setup.php</code>, <code>setup.php</code>) server se <b>delete</b> kar dein.</li>
      <?php else: ?>
        <li><code>db-setup.php</code> kholein → apne Hostinger ke DB user/password daalein → list me se <b>wo database chunein jisme aapke users</b> dikh rahe hain → <b>Save</b>.</li>
        <li>Database hi nahi bana? hPanel → Databases → MySQL Databases → naya database + user banayein, phir wahi details daalein.</li>
        <li>Password bhool gaye? hPanel me user ka password badal kar naya password config me daalein.</li>
        <li>Fix hone ke baad is page ko refresh karein — upar <b>green</b> dikhna chahiye.</li>
      <?php endif; ?>
    </ul>
  </div>

  <div class="foot">RP Master CRM · DB Doctor · v<?= h((string) ($cfg['version'] ?? '')) ?></div>
</div>
</body>
</html>

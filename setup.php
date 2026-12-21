<?php
/**
 * Setup / Installer — XAMPP ya Hostinger par pehli baar chalane ke liye.
 * Database auto-create, demo data seed, aur reset.
 */
require_once __DIR__ . '/includes/init.php';

$dbError = $GLOBALS['__db_error'] ?? null;
$message = null;
$messageType = 'success';
$pdo = null;
$driver = '—';
$installed = false;

if (!$dbError) {
    try {
        $pdo = db();
        $driver = db_driver();
        $installed = db_installed($pdo);
    } catch (Throwable $e) {
        $dbError = $e;
    }
}

if (!$dbError && is_post() && csrf_check()) {
    $action = post_str('action');
    // Security: reset/install sirf tab jab tables khaali hon ya admin logged-in ho
    $isAdminUser = is_logged_in() && is_admin();
    $hasUsers = false;
    try { $hasUsers = (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0; } catch (Throwable $e) {}
    if ($action === 'reset' && !$isAdminUser) {
        flash('error', 'Database reset sirf Admin login ke baad possible hai.');
        redirect_to(base_url() . '/setup.php');
    }
    if ($action === 'install' && $hasUsers && !$isAdminUser) {
        flash('error', 'Tables already installed hain. Re-install ke liye Admin login karein.');
        redirect_to(base_url() . '/setup.php');
    }
    try {
        if ($action === 'install') {
            db_install($pdo, post_str('demo') === '1', $driver);
            $message = 'Tables create ho gayi hain' . (post_str('demo') === '1' ? ' aur demo data seed ho gaya hai' : '') . '. Ab login karein.';
            $installed = true;
        } elseif ($action === 'reset') {
            db_reset($pdo, post_str('demo') === '1', $driver);
            $message = 'Database reset ho gaya. Demo data ' . (post_str('demo') === '1' ? 'load' : 'skip') . ' kiya gaya.';
            $installed = true;
        }
        audit_log('setup_' . $action);
    } catch (Throwable $e) {
        $message = 'Error: ' . $e->getMessage();
        $messageType = 'error';
    }
}

$statuses = ['PDO' => extension_loaded('pdo'), 'PDO MySQL' => extension_loaded('pdo_mysql'), 'PDO SQLite' => extension_loaded('pdo_sqlite'), 'OpenSSL' => extension_loaded('openssl'), 'mbstring' => extension_loaded('mbstring')];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Setup · RP Master CRM</title>
<link rel="icon" href="<?= e(base_url()) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body style="background:var(--bg)">
<div style="max-width:820px;margin:0 auto;padding:36px 18px 70px">

  <div class="row" style="gap:12px;margin-bottom:26px">
    <span class="brand-mark" style="width:46px;height:46px"><img src="<?= e(base_url()) ?>/assets/img/brand.svg" alt=""></span>
    <div>
      <h1 style="font-size:22px">RP Master CRM — Setup</h1>
      <p class="text-muted text-sm">Database install, demo data aur environment check</p>
    </div>
    <a class="btn btn-ghost btn-sm" style="margin-left:auto" href="<?= e(login_url()) ?>">Go to Login →</a>
  </div>

  <?php if ($message): ?>
    <div class="flash flash-<?= e($messageType) ?>" style="position:static;margin-bottom:18px;animation:none">
      <span><?= e($message) ?></span>
    </div>
  <?php endif; ?>

  <?php if ($dbError): ?>
    <?php $dfail = db_fail_info(); ?>
    <div class="card" style="border-color:#fed7aa;background:#fff7ed;margin-bottom:18px">
      <div class="card-body">
        <h3 style="color:#9a3412;font-size:15px;margin-bottom:6px">
          Database connection nahi ho paya
          <?php if (!empty($dfail['code'])): ?><span class="badge red" style="margin-left:6px"><?= (int)$dfail['code'] ?></span><?php endif; ?>
        </h3>
        <p class="text-sm" style="color:#9a3412;font-weight:600"><?= e($dfail['title'] ?? db_error_message($dbError)) ?></p>
        <p class="text-sm" style="color:#9a3412"><?= e($dfail['hint'] ?? '') ?></p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
          <a class="btn btn-primary btn-sm" href="<?= e(base_url()) ?>/db-setup.php"><?= icon('database', 14) ?> DB Setup Wizard</a>
          <a class="btn btn-ghost btn-sm" href="<?= e(base_url()) ?>/check-db.php"><?= icon('search', 14) ?> DB Doctor</a>
        </div>
        <?php if (!empty($dfail['message'])): ?>
          <p class="text-xs" style="color:#9a3412;margin-top:10px;word-break:break-word"><code><?= e($dfail['message']) ?></code></p>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <div class="grid grid-2" style="margin-bottom:18px">
    <div class="card">
      <div class="card-head"><div class="card-title"><?= icon('database', 17) ?> Environment</div></div>
      <div class="card-body" style="padding:8px 20px">
        <?php foreach ($statuses as $name => $ok): ?>
          <div class="detail-row" style="padding:9px 0">
            <span class="dr-label"><?= e($name) ?></span>
            <span class="dr-value"><span class="badge <?= $ok ? 'green' : 'red' ?>"><?= $ok ? 'Available' : 'Missing' ?></span></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><div class="card-title"><?= icon('wifi', 17) ?> Connection</div></div>
      <div class="card-body" style="padding:8px 20px">
        <div class="detail-row" style="padding:9px 0"><span class="dr-label">Driver</span><span class="dr-value"><?= e($driver) ?></span></div>
        <div class="detail-row" style="padding:9px 0"><span class="dr-label">Database</span><span class="dr-value"><?= e(cfg('db.database')) ?></span></div>
        <div class="detail-row" style="padding:9px 0"><span class="dr-label">Host</span><span class="dr-value"><?= e(cfg('db.host')) ?>:<?= (int)cfg('db.port', 3306) ?></span></div>
        <div class="detail-row" style="padding:9px 0"><span class="dr-label">DB User</span><span class="dr-value"><?= e(cfg('db.username')) ?></span></div>
        <div class="detail-row" style="padding:9px 0"><span class="dr-label">Tables</span><span class="dr-value"><?= $installed ? '<span class="badge green">Installed</span>' : '<span class="badge amber">Not installed</span>' ?></span></div>
        <div class="detail-row" style="padding:9px 0"><span class="dr-label">PHP</span><span class="dr-value"><?= e(PHP_VERSION) ?></span></div>
      </div>
      <div class="card-foot" style="display:flex;gap:8px">
        <a class="btn btn-ghost btn-sm" style="flex:1" href="<?= e(base_url()) ?>/check-db.php"><?= icon('search', 14) ?> DB Doctor</a>
        <a class="btn btn-ghost btn-sm" style="flex:1" href="<?= e(base_url()) ?>/db-setup.php"><?= icon('database', 14) ?> Database badlein</a>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('sparkle', 17) ?> Install / Reset</div>
        <div class="card-sub">Pehli baar auto-install hota hai. Yahan se manually bhi kar sakte hain.</div>
      </div>
    </div>
    <div class="card-body">
      <?php $canInstall = !empty($GLOBALS['__db_error']) ? false : ((is_logged_in() && is_admin()) || !$installed); ?>
      <?php if (!$dbError && $canInstall): ?>
        <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center" data-confirm="Kya aap sach me database reset karna chahte hain? Purana data delete ho jayega.">
          <?= csrf_field() ?>
          <label class="check-row" style="margin-right:auto">
            <input type="checkbox" name="demo" value="1">
            <span class="check-copy"><strong>Demo data bhi bharein</strong><span>8 nakli users + 30 nakli clients (sirf practice ke liye). Live CRM ke liye khaali chhod dein — sirf aapka admin account banega.</span></span>
          </label>
          <button class="btn btn-ghost" type="submit" name="action" value="install"><?= icon('refresh', 15) ?> Install / Repair Tables</button>
          <button class="btn btn-danger" type="submit" name="action" value="reset" formnovalidate><?= icon('trash', 15) ?> Reset Database</button>
        </form>
      <?php else: ?>
        <p class="text-sm text-muted">Database connect karne ke baad ye options enable honge.</p>
      <?php endif; ?>

      <div class="divider"></div>
      <div class="auth-note" style="margin-top:0">
        <strong>XAMPP steps:</strong> 1) Apache + MySQL start karein → 2) <code>phpMyAdmin</code> kholein → 3) database <code><?= e(cfg('db.database')) ?></code> auto-create ho jayega (ya manually banayein) → 4) is page ko open karke Install dabayein.<br>
        <strong>Hostinger steps:</strong> hPanel → MySQL Databases → database + user banayein → details <code>config.php</code> me daalein → files upload karein → is page ko khol kar Install karein.
      </div>
    </div>
  </div>

  <p class="text-xs text-muted mt-4" style="text-align:center">RP Master CRM v<?= e(cfg('version')) ?> · PHP <?= e(PHP_VERSION) ?> · <?= e(strtoupper($driver)) ?></p>
</div>
</body>
</html>

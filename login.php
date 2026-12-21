<?php
/**
 * Login — Step 1: User ID + Password, Step 2: Email OTP.
 */
require_once __DIR__ . '/includes/init.php';

if (is_logged_in() && current_user()) {
    redirect_to(url('dashboard'));
}
if (!empty($GLOBALS['__db_error'])) {
    redirect_to(base_url() . '/setup.php');
}

$step = q('step', '');
$pendingId = (int)($_SESSION['pending_uid'] ?? 0);
$pendingUser = $pendingId ? find_user($pendingId) : null;

if ($step === 'otp' && !$pendingUser) {
    $step = '';
}
if ($step !== 'otp') {
    // Credentials step — purana OTP session clear
    unset($_SESSION['pending_uid'], $_SESSION['demo_otp']);
    $step = '';
}

/* Link privacy: purane plain login links (?step=otp / ?bye=1) ko opaque
   token wale URL par bhej do — address bar me kuch padha na jaye. */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    && empty($GLOBALS['__link_token'])
    && function_exists('rp_link_privacy_enabled') && rp_link_privacy_enabled()) {
    $plainLink = array_filter([
        'step' => q('step', ''),
        'bye'  => q('bye', ''),
    ], fn($v) => $v !== '');
    if ($plainLink) {
        $opaque = login_url($plainLink);
        if (str_contains($opaque, '?r=')) {
            redirect_to($opaque);
        }
    }
}

if (is_post()) {
    $action = post_str('action');

    /* ---------- Step 1 : password ---------- */
    if ($action === 'login') {
        $userid = post_str('userid');
        $password = (string)($_POST['password'] ?? '');

        if (post_str('remember') !== '1') {
            setcookie('rp_last_user', '', time() - 3600, base_url() . '/');
        }
        if ($userid === '' || $password === '') {
            flash('error', 'User ID aur Password dono zaroori hain.');
            redirect_to(login_url());
        }

        $maxAttempts = (int)cfg('login_max_attempts', 6);
        if (login_attempts_count($userid, client_ip()) >= $maxAttempts) {
            flash('error', 'Bahut zyada galat attempts. Kripya 15 minutes baad try karein.');
            redirect_to(login_url());
        }

        $user = find_user_by_userid($userid);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            record_login_attempt($userid, false);
            audit_log('login_failed', 'userid=' . $userid);
            flash('error', 'Galat User ID ya Password. Dobara try karein.');
            redirect_to(login_url());
        }

        $otp = issue_otp($user);
        if (!$otp['ok']) {
            flash('error', $otp['error'] ?? 'OTP generate nahi ho paya.');
            redirect_to(login_url());
        }

        $_SESSION['pending_uid'] = (int)$user['id'];
        $_SESSION['otp_issued_at'] = time();
        if (setting('demo_mode', '0') === '1') {
            $_SESSION['demo_otp'] = $otp['code'];
        }
        audit_log('otp_sent', 'userid=' . $user['userid'] . ' mailed=' . ($otp['mailed'] ? '1' : '0'));

        if (!$otp['mailed'] && setting('demo_mode', '0') !== '1') {
            flash('error', 'OTP email send nahi ho payi. Admin se SMTP settings check karwayein ya Resend karein.');
        } else {
            flash('success', 'OTP bhej diya gaya hai — ' . mask_email($user['email']) . ' par check karein.');
        }
        redirect_to(login_url(['step' => 'otp']));
    }

    /* ---------- Step 2 : verify OTP ---------- */
    if ($action === 'verify') {
        if (!$pendingUser) {
            flash('error', 'Session expire ho gaya. Dobara login karein.');
            redirect_to(login_url());
        }
        $code = preg_replace('/\D/', '', post_str('otp'));
        if (strlen($code) !== 6) {
            flash('error', '6-digit OTP daalein.');
            redirect_to(login_url(['step' => 'otp']));
        }
        $result = verify_otp((int)$pendingUser['id'], $code);
        if (!$result['ok']) {
            flash('error', $result['error']);
            redirect_to(login_url(['step' => 'otp']));
        }

        login_user($pendingUser);
        if (!empty($_POST['remember'])) {
            setcookie('rp_last_user', $pendingUser['userid'], [
                'expires' => time() + 86400 * 60, 'path' => base_url() . '/', 'httponly' => true,
                'samesite' => 'Lax', 'secure' => is_https(),
            ]);
        }
        unset($_SESSION['pending_uid'], $_SESSION['demo_otp'], $_SESSION['otp_issued_at']);
        audit_log('login_success', 'userid=' . $pendingUser['userid']);
        flash('success', 'Welcome back, ' . $pendingUser['username'] . '!');
        redirect_to(url('dashboard'));
    }

    /* ---------- Resend OTP ---------- */
    if ($action === 'resend') {
        if (!$pendingUser) {
            flash('error', 'Session expire ho gaya. Dobara login karein.');
            redirect_to(login_url());
        }
        $otp = issue_otp($pendingUser);
        if (!$otp['ok']) {
            flash('warning', $otp['error'] ?? 'Thoda intezaar karein.');
        } else {
            if (setting('demo_mode', '0') === '1') $_SESSION['demo_otp'] = $otp['code'];
            flash('success', $otp['mailed'] ? 'Naya OTP aapke email par bhej diya gaya.' : 'Naya OTP generate ho gaya. Email delivery fail hui — demo code use karein.');
        }
        redirect_to(login_url(['step' => 'otp']));
    }

    /* ---------- Cancel ---------- */
    if ($action === 'cancel') {
        unset($_SESSION['pending_uid'], $_SESSION['demo_otp'], $_SESSION['otp_issued_at']);
        redirect_to(login_url());
    }
}

$demoMode = setting('demo_mode', '0') === '1';
$demoOtp = $_SESSION['demo_otp'] ?? '';
$appName = setting('app_name', 'RP Master CRM');
$flash = flash_html();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login · <?= e($appName) ?></title>
<link rel="icon" href="<?= e(base_url()) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php require __DIR__ . '/partials/pwa-head.php'; ?>
</head>
<body>
<?= $flash ?>
<?php if (fresh_install_notice()): ?>
  <?php $__demoSeeded = ((string)(function_exists('setting') ? setting('demo_seeded') : '') === '1'); ?>
  <div class="db-warn" style="max-width:760px;margin:16px auto 0" role="alert">
    <?= icon('database', 18) ?>
    <div class="db-warn-body">
      <strong>Naya database setup hua hai</strong> — is database me pehle koi data nahi tha, isliye app ne fresh tables bana diye<?php if ($__demoSeeded): ?> + demo data (nakli users/clients) bhar diya<?php endif; ?>.
      <?php if (!$__demoSeeded): ?>Sirf <b>aapka admin account</b> bana hai — koi demo client nahi.<?php endif; ?>
      Agar aap purane users se login karne ki koshish kar rahe hain to wo records <b>kisi doosre database</b> me ho sakte hain —
      Admin ko bolein: <code>check-db.php</code> se database name/users verify karein.
    </div>
  </div>
<?php endif; ?>
<?php if (db_fallback_active()): ?>
  <div class="db-warn" style="max-width:760px;margin:16px auto 0" role="alert">
    <?= icon('database', 18) ?>
    <div class="db-warn-body">
      <strong>⚠ MySQL connect nahi hua — app temporary (SQLite) storage par chal rahi hai.</strong>
      Yahan jo data dikhega wo <b>aapka asli data nahi</b> hai, isliye purane users/login kaam nahi karenge.
      Admin: <code>db-setup.php</code> kholein (key: <code>rpcheck123</code>) → sahi database chunein → Save.
      Poori detail: <code>check-db.php</code>.
    </div>
  </div>
<?php endif; ?>
<div class="auth-wrap">

  <!-- ========== Left art panel ========== -->
  <section class="auth-art">
    <div class="auth-brand">
      <span class="brand-mark" aria-hidden="true"><img src="<?= e(base_url()) ?>/assets/img/brand.svg" alt="" draggable="false"></span>
      <div>
        <div class="auth-brand-name"><?= e($appName) ?></div>
        <div class="auth-brand-sub">Client Relationship Suite</div>
      </div>
    </div>

    <div class="auth-hero">
      <h1>Apne clients ko <span>smart</span> tarike se manage karein.</h1>
      <p>Ek hi dashboard par clients, status pipeline, collections, attendance aur team chat — sab kuch. Secure OTP login ke saath.</p>

      <div class="auth-points">
        <div class="auth-point">
          <div class="ap-ic">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
          </div>
          <div><strong>Client Pipeline</strong><span>New se Completed tak har status ka complete overview.</span></div>
        </div>
        <div class="auth-point">
          <div class="ap-ic">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M6 12h4M16 12h2"/></svg>
          </div>
          <div><strong>Collections &amp; Reports</strong><span>Roz, hafta, mahina aur saal ki collection ek jagah.</span></div>
        </div>
        <div class="auth-point">
          <div class="ap-ic">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
          </div>
          <div><strong>2-Step Secure Login</strong><span>Password ke baad email OTP — account hamesha surakshit.</span></div>
        </div>
      </div>
    </div>

    <div class="auth-art-foot">
      <span>© <?= date('Y') ?> <?= e($appName) ?></span>
      <span class="dot-sep"></span>
      <span>v<?= e(cfg('version', '1.0.0')) ?></span>
      <span class="dot-sep"></span>
      <span>Single-network protected</span>
    </div>
  </section>

  <!-- ========== Right form panel ========== -->
  <section class="auth-panel">
    <button class="pub-theme-toggle" type="button" data-theme-toggle aria-label="Theme badlein" title="Light / Dark mode">
      <span data-theme-icon><?= icon('moon', 17) ?></span>
    </button>
    <div class="auth-card">
      <div class="auth-mobile-brand">
        <span class="brand-mark" aria-hidden="true"><img src="<?= e(base_url()) ?>/assets/img/brand.svg" alt="" draggable="false"></span>
        <div>
          <div style="font-size:14px;font-weight:700"><?= e($appName) ?></div>
          <div style="font-size:10px;letter-spacing:1.6px;text-transform:uppercase;color:var(--muted)">CRM Suite</div>
        </div>
      </div>

      <?php if ($step === 'otp' && $pendingUser): ?>
        <!-- ============ OTP STEP ============ -->
        <div class="steps-indicator">
          <div class="step-dot done"><span class="num">✓</span> Password</div>
          <div class="step-line"></div>
          <div class="step-dot active"><span class="num">2</span> Verify OTP</div>
        </div>

        <div class="otp-badge">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
        </div>
        <h2>Check your email</h2>
        <p class="auth-sub">OTP bheja gaya hai:</p>
        <div class="otp-email-chip">
          <span class="avatar avatar-xs" style="background: <?= e(avatar_color($pendingUser['username'])) ?>"><?= e(initials($pendingUser['username'])) ?></span>
          <?= e(mask_email($pendingUser['email'])) ?>
        </div>

        <form method="post" class="auth-form" autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="verify">
          <div class="field">
            <label class="label" for="otp">Enter 6-digit OTP <span class="req">*</span></label>
            <input class="input otp-input" id="otp" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                   placeholder="000000" required autofocus autocomplete="one-time-code">
            <span class="hint">Code <?= (int)cfg('otp_expiry_minutes', 10) ?> minutes tak valid hai.</span>
          </div>
          <button class="btn btn-primary btn-lg btn-block" type="submit">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            Verify &amp; Login
          </button>
        </form>

        <?php if ($demoMode && $demoOtp): ?>
          <div class="otp-demo">
            <strong>Demo Mode:</strong> Email server set nahi hai, isliye OTP yahan dikh raha hai
            <code><?= e($demoOtp) ?></code>
          </div>
        <?php endif; ?>

        <div class="auth-meta mt-3">
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="resend">
            <button class="btn btn-soft btn-sm" type="submit" id="resendBtn"><?= icon('refresh', 14) ?> Resend OTP</button>
          </form>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('arrow-left', 14) ?> Change account</button>
          </form>
        </div>

        <div class="auth-note">
          <strong>OTP nahi mila?</strong> Spam / Junk folder check karein. Email server admin Settings page se configure hota hai.
          <?php if ($demoMode): ?> Demo mode chal raha hai, isliye upar code screen par bhi dikh raha hai.<?php endif; ?>
        </div>

      <?php else: ?>
        <!-- ============ PASSWORD STEP ============ -->
        <div class="steps-indicator">
          <div class="step-dot active"><span class="num">1</span> Password</div>
          <div class="step-line"></div>
          <div class="step-dot"><span class="num">2</span> Verify OTP</div>
        </div>

        <?php if (q('bye') === '1'): ?>
          <div class="flash flash-success" style="position:static;margin-bottom:16px;animation:none">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            <span>Aap successfully logout ho gaye hain. Dobara login karne ke liye ID &amp; Password daalein.</span>
          </div>
        <?php endif; ?>
        <h2>Welcome back 👋</h2>
        <p class="auth-sub">Apne CRM account me login karein. Password verify hone ke baad email OTP aayega.</p>

        <form method="post" class="auth-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="login">

          <div class="field">
            <label class="label" for="userid">User ID <span class="req">*</span></label>
            <div class="input-icon">
              <?= icon('user', 17) ?>
              <input class="input" id="userid" name="userid" placeholder="e.g. admin" required autofocus
                     autocomplete="username" value="<?= e($_COOKIE['rp_last_user'] ?? '') ?>">
            </div>
          </div>

          <div class="field">
            <label class="label" for="password">Password <span class="req">*</span></label>
            <div class="input-icon" style="position:relative">
              <?= icon('lock', 17) ?>
              <input class="input" id="password" name="password" type="password" placeholder="Enter your password"
                     required autocomplete="current-password" style="padding-right:42px">
              <button class="auth-password-toggle" type="button" data-password-toggle="password" aria-label="Show password">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>

          <div class="auth-meta">
            <label class="check-row" style="align-items:center">
              <input type="checkbox" name="remember" value="1" checked>
              <span class="check-copy"><strong style="font-weight:500;font-size:12px">Remember my User ID</strong></span>
            </label>
            <span class="text-xs text-muted">Admin se password reset karwayein</span>
          </div>

          <button class="btn btn-primary btn-lg btn-block" type="submit">
            Continue
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
          </button>
        </form>

        <?php if ($demoMode): ?>
          <div class="auth-note">
            <strong>Demo credentials</strong><br>
            Admin: <code>admin</code> / <code>Admin@123</code> &nbsp;·&nbsp;
            Editor: <code>priya.editor</code> / <code>Editor@123</code> &nbsp;·&nbsp;
            User: <code>amit.mehta</code> / <code>User@123</code><br>
            <span style="color:var(--muted-2)">Login ke baad OTP screen par demo code bhi dikhega (SMTP configured nahi hai to).</span>
          </div>
        <?php endif; ?>

        <div class="auth-foot">
          <?= e($appName) ?> · v<?= e(cfg('version', '1.0.0')) ?> · Secured with 2-step verification
        </div>
        <button class="auth-install" type="button" data-install-app hidden>
          <?= icon('download', 14) ?> Install as app (Windows / phone)
        </button>
      <?php endif; ?>
    </div>
  </section>
</div>

<script src="<?= asset('js/app.js') ?>"></script>
<?php if ($step === 'otp'): ?>
<script>
(function () {
  var otp = document.getElementById('otp');
  if (otp) {
    otp.addEventListener('input', function () {
      otp.value = otp.value.replace(/[^0-9]/g, '').slice(0, 6);
    });
  }
  var btn = document.getElementById('resendBtn');
  if (btn) {
    var wait = <?= max(0, last_otp_wait((int)$pendingUser['id'])) ?>;
    var original = btn.innerHTML;
    var tick = function () {
      if (wait <= 0) { btn.disabled = false; btn.innerHTML = original; return; }
      btn.disabled = true;
      btn.innerHTML = 'Resend in ' + wait + 's';
      wait--;
      setTimeout(tick, 1000);
    };
    tick();
  }
})();
</script>
<?php endif; ?>
</body>
</html>

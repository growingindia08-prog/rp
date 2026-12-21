<?php
/**
 * Public Client Intake Form — /intake.php
 * --------------------------------------
 * Client khud apni details bharta hai → CRM me "New" client ban jata hai.
 * Settings → Public Form se on/off, assignee, heading text sab control hote hain.
 *
 * Login zaroori nahi. Network lock is page par lagu nahi hota.
 */
define('SKIP_NETWORK_LOCK', true);
require_once __DIR__ . '/includes/init.php';

$appName = setting('app_name', 'RP Master CRM');
$brandName = setting('intake_brand_name', 'RP INFOTECH');
$enabled = setting('intake_enabled', '1') === '1';
$heading = setting('intake_heading', 'Apni details');
$intro   = setting('intake_intro', 'Kripya yaha apni details add kare, hum jald hi aapko contact karege!');

$errors = [];
$done = false;
$refId = 0;

$old = [
    'client_name' => '', 'mobile' => '', 'email' => '', 'company_name' => '',
    'state' => '', 'city' => '', 'plan' => '', 'message' => '',
];

/* ---------------- Throttle helpers (login_attempts table reuse) ---------------- */
function intake_recent_count(string $ip): int
{
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE identifier = '__intake__' AND ip = ? AND created_at > ?");
        $stmt->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function intake_record(string $ip): void
{
    try {
        db()->prepare("INSERT INTO login_attempts (identifier, ip, success, created_at) VALUES ('__intake__', ?, 1, ?)")
            ->execute([$ip, now()]);
    } catch (Throwable $e) {
    }
}

if (!$enabled) {
    http_response_code(404);
    $pageState = 'disabled';
} elseif (is_post()) {
    $pageState = 'form';
    verify_csrf();

    foreach (array_keys($old) as $k) {
        $old[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $mobileDigits = preg_replace('/\D/', '', $old['mobile']);
    if (strlen($mobileDigits) === 12 && str_starts_with($mobileDigits, '91')) $mobileDigits = substr($mobileDigits, 2);
    if (strlen($mobileDigits) === 11 && str_starts_with($mobileDigits, '0')) $mobileDigits = substr($mobileDigits, 1);

    /* Bot protection: honeypot + minimum fill time */
    $honeypot = trim((string)($_POST['website'] ?? ''));
    $stamp = (string)($_POST['ts'] ?? '');
    $tooFast = false;
    if ($stamp !== '' && ctype_digit($stamp)) {
        $tooFast = (time() - (int)$stamp) < 2;
    }

    if ($honeypot !== '') {
        // Bot ne hidden field bhara — silent success dikhao, kuch save na karo
        $done = true;
    } else {
        if ($tooFast) {
            // Insaan ho sakta hai (autofill) — data loss na ho, dobara submit karne ko bolo
            $errors[] = 'Form bahut jaldi submit ho gaya. Neeche wala button dobara dabayein — details aapki waise hi bhari hui hain.';
        }
        if (intake_recent_count(client_ip()) >= 10) {
            $errors[] = 'Is device se bahut zyada forms bhar diye gaye hain. Thodi der baad try karein ya seedha call karein.';
        }
        if ($old['client_name'] === '') {
            $errors[] = 'Aapka naam zaroori hai.';
        } elseif (!valid_alpha_name($old['client_name'])) {
            $errors[] = 'Naam me sirf alphabets, space, dot allowed hain (numbers nahi).';
        }
        if ($mobileDigits === '') {
            $errors[] = 'Mobile number zaroori hai.';
        } elseif (!valid_mobile($mobileDigits)) {
            $errors[] = 'Mobile number 10 digit ka hona chahiye (6-9 se shuru).';
        }
        if ($old['email'] !== '' && !valid_email($old['email'])) {
            $errors[] = 'Email valid nahi hai.';
        }
        [$state, $city, $locErr] = normalize_client_location($old['state'], $old['city']);
        if ($locErr) $errors[] = $locErr;

        if (!$errors) {
            // Duplicate? wahi mobile pehle se ho to naya client na banao — purane me note add karo
            $existing = null;
            try {
                $stmt = db()->prepare("SELECT id, client_name FROM clients WHERE mobile = ? ORDER BY id ASC LIMIT 1");
                $stmt->execute([$mobileDigits]);
                $existing = $stmt->fetch();
            } catch (Throwable $e) {
                $existing = null;
            }

            $assignee = (int)(setting('intake_assign_user_id', '0') ?: 0);
            if (!find_user($assignee)) {
                // fallback: pehla active Admin, warna pehla user
                $assignee = 0;
                try {
                    $a = db()->query("SELECT id FROM users WHERE role = 'Admin' ORDER BY status = 'Active' DESC, id ASC LIMIT 1")->fetchColumn();
                    if (!$a) $a = db()->query("SELECT id FROM users ORDER BY id ASC LIMIT 1")->fetchColumn();
                    $assignee = (int)$a;
                } catch (Throwable $e) {
                }
            }

            $noteParts = [];
            if ($old['message'] !== '') $noteParts[] = $old['message'];
            if ($old['plan'] !== '') $noteParts[] = 'Interested plan: ' . $old['plan'];
            $remark = $noteParts ? implode("\n", $noteParts) : 'Client ne website form se apni details bheji hain.';
            $remark = mb_substr($remark, 0, 1000);

            $actorId = $assignee ?: (int)(current_user()['id'] ?? 0);

            try {
                if ($existing) {
                    // Purana client — duplicate na banao, sirf note + detail update
                    db()->prepare("INSERT INTO client_remarks (client_id, status, remark, remark_date, remark_time, created_by, created_at) VALUES (?,?,?,?,?,?,?)")
                        ->execute([(int)$existing['id'], (string)db()->query("SELECT status FROM clients WHERE id = " . (int)$existing['id'])->fetchColumn(), $remark, today(), date('H:i'), $actorId, now()]);
                    $refId = (int)$existing['id'];
                    log_edits('remark', $refId, $existing['client_name'], [
                        ['field' => 'Public Form Note', 'old' => '—', 'new' => mb_substr($remark, 0, 120)],
                    ], $refId);
                    audit_log('intake_duplicate_note', 'client_id=' . $refId);
                    $done = true;
                } else {
                    $ins = db()->prepare("INSERT INTO clients (client_name, company_name, mobile, email, state, city, plan, assigned_user_id, portal_userid, portal_password, status, created_at, updated_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
                    $ins->execute([
                        $old['client_name'], $old['company_name'], $mobileDigits, mb_strtolower($old['email']),
                        $state, $city, $old['plan'], $assignee, '', '', 'New', now(), now(),
                    ]);
                    $refId = (int)db()->lastInsertId();
                    if (function_exists('rp_register_mobile')) rp_register_mobile($mobileDigits, $refId, $assignee);

                    db()->prepare("INSERT INTO client_remarks (client_id, status, remark, remark_date, remark_time, created_by, created_at) VALUES (?,?,?,?,?,?,?)")
                        ->execute([$refId, 'New', $remark, today(), date('H:i'), $actorId, now()]);

                    log_edits('client', $refId, $old['client_name'] . ($old['company_name'] !== '' ? ' · ' . $old['company_name'] : ''), [
                        ['field' => 'New Client', 'old' => '—', 'new' => $old['client_name'] . ' — website form se'],
                        ['field' => 'Source', 'old' => '—', 'new' => 'Public form (intake.php)'],
                    ], $refId);
                    audit_log('intake_client_created', 'client_id=' . $refId);
                    $done = true;
                }
                intake_record(client_ip());
            } catch (Throwable $e) {
                $errors[] = 'Submit nahi ho paya — thodi der baad try karein.';
            }
        }
    }
} else {
    $pageState = 'form';
}

$locations = location_data();
$logoText = mb_substr(preg_split('/\s+/', trim($appName))[0] ?? 'RP', 0, 2);
$brandInitials = strtoupper($logoText);
$brandColor = setting('brand_color', '#4f46e5');
?><!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($heading) ?> · <?= e($brandName) ?></title>
<link rel="icon" href="<?= e(base_url()) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php require __DIR__ . '/partials/pwa-head.php'; ?>
<style>
  body.intake-body { background: linear-gradient(160deg, #eef1ff 0%, #f7f8fd 45%, #eef7f4 100%); }
  html.dark body.intake-body { background: linear-gradient(160deg, #0a1024 0%, #0d142e 48%, #091a24 100%); }
  .intake-wrap { max-width: 780px; margin: 0 auto; padding: 28px 16px 56px; }
  .intake-brand { display:flex; align-items:center; gap:11px; margin-bottom:20px; }
  .intake-brand .brand-mark { width:42px; height:42px; border-radius:12px; }
  .intake-brand-name { font-weight:800; font-size:17px; letter-spacing:.4px; color:var(--text); line-height:1.2; }
  .intake-card { background:var(--surface); border:1px solid var(--border); border-radius:18px;
      box-shadow:0 12px 40px -18px rgba(30,41,120,.28); overflow:hidden; }
  html.dark .intake-card { box-shadow:0 20px 50px -24px rgba(0,0,0,.75); }
  .intake-head { padding:22px 26px; border-bottom:1px solid var(--border); background:linear-gradient(120deg, #f5f6ff, #ffffff); }
  html.dark .intake-head { background:linear-gradient(120deg, rgba(99,102,241,.16), rgba(15,23,42,.25)); }
  .intake-head h1 { margin:0; font-size:15.5px; font-weight:600; line-height:1.55; letter-spacing:-.1px; color:var(--text-2); }
  .intake-body { padding:22px 26px 6px; }
  .intake-foot { padding:16px 26px 24px; display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
  .intake-foot .hint { margin-left:auto; }
  .intake-done { padding:44px 26px; text-align:center; }
  .intake-done .ok-ic { width:64px; height:64px; border-radius:50%; background:var(--green-soft); color:#047857;
      display:grid; place-items:center; margin:0 auto 16px; }
  .intake-done h2 { margin:0 0 8px; font-size:22px; }
  .intake-done p { margin:0 auto; max-width:440px; color:var(--muted); font-size:13.5px; line-height:1.6; }
  .intake-ref { display:inline-block; margin-top:16px; padding:8px 14px; border-radius:10px; background:var(--primary-soft);
      color:var(--primary-600); font-weight:700; font-size:13px; }
  .intake-hp { position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden; }
  .intake-err { margin-bottom:16px; }
  .intake-err ul { margin:6px 0 0 18px; padding:0; }
  .intake-err li { margin-bottom:3px; }
  @media (max-width: 620px) {
    .intake-body, .intake-head, .intake-foot { padding-left:18px; padding-right:18px; }
    .intake-head h1 { font-size:14.5px; }
  }
</style>
</head>
<body class="intake-body">
<button class="pub-theme-toggle" type="button" data-theme-toggle aria-label="Theme badlein" title="Light / Dark mode">
  <span data-theme-icon><?= icon('moon', 17) ?></span>
</button>
<div class="intake-wrap">

  <div class="intake-brand">
    <span class="brand-mark" aria-hidden="true"><img src="<?= e(base_url()) ?>/assets/img/brand.svg" alt="" draggable="false"></span>
    <div class="intake-brand-name"><?= e($brandName) ?></div>
  </div>

  <div class="intake-card">
    <?php if ($pageState === 'disabled'): ?>
      <div class="intake-done">
        <h2>Form abhi band hai</h2>
        <p>Ye form is waqt available nahi hai. Kripya hamari team se seedha sampark karein.</p>
      </div>

    <?php elseif ($done): ?>
      <div class="intake-done">
        <div class="ok-ic">
          <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
        </div>
        <h2>Dhanyavaad<?= $old['client_name'] !== '' ? ', ' . e($old['client_name']) : '' ?>!</h2>
        <p>Aapki details mil gayi hain. Hamari team jaldi hi aapse sampark karegi.</p>
        <?php if ($refId): ?><div class="intake-ref">Reference #<?= (int)$refId ?></div><?php endif; ?>
      </div>

    <?php else: ?>
      <div class="intake-head">
        <h1 class="intake-h1"><?= e($intro) ?></h1>
      </div>

      <form method="post" action="<?= e(base_url()) ?>/intake.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="ts" value="<?= time() ?>">
        <div class="intake-hp" aria-hidden="true">
          <label for="website">Website</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <div class="intake-body">
          <?php if ($errors): ?>
            <div class="intake-err notice notice-warn">
              <div><b>Thoda dhyan dein:</b><ul>
                <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
              </ul></div>
            </div>
          <?php endif; ?>

          <div class="form-grid">
            <div class="field">
              <label class="label" for="client_name">Aapka Naam <span class="req">*</span></label>
              <input class="input" id="client_name" name="client_name" required maxlength="120"
                     placeholder="jaise: Kunal Shah" value="<?= e($old['client_name']) ?>" autocomplete="name">
            </div>
            <div class="field">
              <label class="label" for="mobile">Mobile Number <span class="req">*</span></label>
              <input class="input" id="mobile" name="mobile" required inputmode="numeric" maxlength="10"
                     pattern="[6-9][0-9]{9}" placeholder="10 digit mobile" value="<?= e($old['mobile']) ?>" autocomplete="tel">
              <span class="hint">Isi number par hum call karenge</span>
            </div>

            <div class="field">
              <label class="label" for="company_name">Company / Firm <span class="text-xs text-muted">(optional)</span></label>
              <input class="input" id="company_name" name="company_name" maxlength="160" placeholder="Company ka naam"
                     value="<?= e($old['company_name']) ?>" autocomplete="organization">
            </div>
            <div class="field">
              <label class="label" for="email">Email <span class="text-xs text-muted">(optional)</span></label>
              <input class="input" type="email" id="email" name="email" maxlength="150" placeholder="aapka@email.com"
                     value="<?= e($old['email']) ?>" autocomplete="email">
            </div>

            <div class="field">
              <label class="label" for="state">State <span class="text-xs text-muted">(optional)</span></label>
              <select class="select" id="state" name="state" data-state-select="city" data-cities="<?= e(json_encode($locations)) ?>">
                <option value="">Select state</option>
                <?php foreach ($locations as $st => $cities): ?>
                  <option value="<?= e($st) ?>" <?= $old['state'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label class="label" for="city">City <span class="text-xs text-muted">(optional)</span></label>
              <?php $cityList = ($old['state'] !== '' && isset($locations[$old['state']])) ? $locations[$old['state']] : []; ?>
              <select class="select" id="city" name="city" data-current="<?= e($old['city']) ?>">
                <option value=""><?= $old['state'] !== '' ? 'Select city' : 'Select state first' ?></option>
                <?php foreach ($cityList as $ci): ?>
                  <option value="<?= e($ci) ?>" <?= $old['city'] === $ci ? 'selected' : '' ?>><?= e($ci) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field full">
              <label class="label" for="plan">Kis service me interest hai? <span class="text-xs text-muted">(optional)</span></label>
              <input class="input" id="plan" name="plan" maxlength="190" placeholder="jaise: Website / CRM / Marketing"
                     value="<?= e($old['plan']) ?>">
            </div>

            <div class="field full">
              <label class="label" for="message">Aapko kya chahiye? <span class="text-xs text-muted">(optional)</span></label>
              <textarea class="textarea" id="message" name="message" rows="4" maxlength="1000"
                        placeholder="Chhota message likhein — hum call par detail me baat karenge."><?= e($old['message']) ?></textarea>
            </div>
          </div>
        </div>

        <div class="intake-foot">
          <button class="btn btn-primary" type="submit">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
            Details bhejein
          </button>
          <span class="hint">Sirf naam aur mobile zaroori hai. Aapki details safe rahengi.</span>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <p style="text-align:center;font-size:11.5px;color:var(--muted-2);margin-top:18px">
    &copy; <?= date('Y') ?> <?= e($brandName) ?> · Ye page aapki details hamare CRM me bhejta hai.
  </p>
</div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>

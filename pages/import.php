<?php
if (!defined('CRM_APP')) { exit; }

/**
 * Bulk Client Import — Excel (.xlsx) / CSV
 * ---------------------------------------
 * 1) Template download  2) Upload + preview (row-by-row validation)  3) Import
 * Permission: Admin + Editor (User role sirf manual add kar sakta hai).
 */

$me = current_user();
if (!can('clients.import')) {
    flash('error', 'Bulk import sirf Admin aur Editor ke liye hai.');
    redirect('dashboard');
}
$canAssignOthers = can('clients.assign') || (can('clients.edit') && can_view_all_clients());
require_once __DIR__ . '/../includes/excel.php';
$MAX_ROWS = 2000;
$MAX_BYTES = 8 * 1024 * 1024; // 8 MB

/* =========================================================
   Helpers
   ========================================================= */

if (!function_exists('import_find_user')) {
    /** Assign To column: userid / username / numeric id — sab chalta hai */
    function import_find_user(string $v): ?array
    {
        $v = trim($v);
        if ($v === '') return null;
        static $users = null;
        if ($users === null) {
            $users = db()->query("SELECT id, userid, username, role, status FROM users")->fetchAll();
        }
        $low = mb_strtolower($v);
        foreach ($users as $u) {
            if (mb_strtolower((string)$u['userid']) === $low) return $u;
        }
        foreach ($users as $u) {
            if (mb_strtolower((string)$u['username']) === $low) return $u;
        }
        if (ctype_digit($v)) {
            foreach ($users as $u) {
                if ((int)$u['id'] === (int)$v) return $u;
            }
        }
        // "Amit" jaise partial naam par bhi ek hi match ho to le lo
        $partial = array_values(array_filter($users, function ($u) use ($low) {
            return str_contains(mb_strtolower((string)$u['username']), $low);
        }));
        return count($partial) === 1 ? $partial[0] : null;
    }

}

/* =========================================================
   Template / report downloads
   ========================================================= */

$download = (string)($_GET['download'] ?? '');
if ($download !== '') {
    $dir = __DIR__ . '/../assets/templates/';
    $map = [
        'xlsx' => ['file' => 'RP-CRM-Clients-Import-Template.xlsx', 'type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'csv'  => ['file' => 'RP-CRM-Clients-Import-Template.csv', 'type' => 'text/csv; charset=utf-8'],
    ];
    if (!isset($map[$download]) || !is_file($dir . $map[$download]['file'])) {
        http_response_code(404);
        exit('Template file server par nahi mili. README → assets/templates folder check karein.');
    }
    $path = $dir . $map[$download]['file'];
    header('Content-Type: ' . $map[$download]['type']);
    header('Content-Disposition: attachment; filename="' . $map[$download]['file'] . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

$report = (string)($_GET['report'] ?? '');
if ($report === 'csv') {
    $result = $_SESSION['import_result'] ?? null;
    if (!$result) { flash('error', 'Report ke liye pehle import chalayein.'); redirect('import'); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="client-import-report-' . date('Ymd-Hi') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Row', 'Client Name', 'Company', 'Mobile', 'Email', 'City', 'State', 'Plan', 'Assign To', 'Status', 'Result', 'Details']);
    foreach (($result['rows'] ?? []) as $r) {
        $d = $r['data'];
        fputcsv($out, [
            $r['line'], $d['client_name'], $d['company_name'], $d['mobile'], $d['email'],
            $d['city'], $d['state'], $d['plan'], $d['assigned_name'], $d['status'],
            ['ok' => 'Imported', 'dupe' => 'Skipped (duplicate)', 'error' => 'Error'][$r['status']] ?? $r['status'],
            implode(' | ', array_merge($r['messages'], $r['notes'])),
        ]);
    }
    fclose($out);
    exit;
}

/* =========================================================
   Actions
   ========================================================= */

$step = (string)($_GET['step'] ?? 'upload');
$preview = $_SESSION['import_preview'] ?? null;
$result  = $_SESSION['import_result'] ?? null;

// Session purana ho gaya to reset
if ($preview && (time() - (int)($preview['at'] ?? 0)) > 3600) {
    unset($_SESSION['import_preview']);
    $preview = null;
    if ($step === 'preview') $step = 'upload';
}

if (isset($_GET['cancel'])) {
    unset($_SESSION['import_preview']);
    flash('info', 'Import cancel kar diya gaya — koi client add nahi hua.');
    redirect('import');
}

/* ---------- Upload & validate ---------- */
if (is_post() && post_str('action') === 'upload') {
    verify_csrf();

    if (!isset($_FILES['sheet']) || ($_FILES['sheet']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        flash('error', 'Pehle Excel (.xlsx) ya CSV file chunein.');
        redirect('import');
    }
    $f = $_FILES['sheet'];
    if (($f['error'] ?? 0) !== UPLOAD_ERR_OK) {
        flash('error', 'File upload fail hui (error code ' . (int)$f['error'] . '). Dobara try karein.');
        redirect('import');
    }
    if (($f['size'] ?? 0) > $MAX_BYTES) {
        flash('error', 'File bahut badi hai (' . round($f['size'] / 1048576, 1) . ' MB). Max 8 MB allowed hai.');
        redirect('import');
    }
    $origName = (string)($f['name'] ?? 'import');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['xlsx', 'xlsm', 'csv', 'txt', 'xls'], true)) {
        flash('error', 'Sirf Excel (.xlsx) ya CSV (.csv) file allowed hai. Purani .xls ko .xlsx me save karein.');
        redirect('import');
    }

    [$rows, $readError] = import_read_file($f['tmp_name'], $ext, $MAX_ROWS);

    if ($readError) {
        flash('error', $readError);
        redirect('import');
    }
    if (count($rows) < 2) {
        flash('error', 'File me header ke alawa koi data row nahi mili. Template se shuru karein.');
        redirect('import');
    }

    $headerIdx = import_find_header_row($rows);
    if ($headerIdx === null) {
        flash('error', 'Header row nahi mili. Pehli row me column names hone chahiye (Client Name, Company, Mobile, City, Plan…).');
        redirect('import');
    }

    $headerMap = import_map_headers($rows[$headerIdx]);
    if ($headerMap['missing']) {
        flash('error', 'Ye zaroori columns missing hain: ' . implode(', ', $headerMap['missing']) .
            '. Template download karke wahi column names rakhein.');
        redirect('import');
    }

    $dataRows = array_slice($rows, $headerIdx + 1);
    if (count($dataRows) > $MAX_ROWS) {
        flash('error', 'File me ' . count($dataRows) . ' rows hain — ek baar me max ' . $MAX_ROWS . ' rows import ho sakti hain.');
        redirect('import');
    }

    /* Context: pehle se maujood mobiles + portal ids + users + statuses */
    $ctx = [
        'self_id' => (int)$me['id'],
        'self_name' => $me['username'],
        'can_assign_others' => $canAssignOthers,
        'mobiles' => [],
        'portal_ids' => [],
        'seen_mobile' => [],
        'seen_portal' => [],
        'final' => final_status_name(),
    ];
    try {
        foreach (db()->query("SELECT mobile, client_name, portal_userid FROM clients")->fetchAll() as $c) {
            $m = preg_replace('/\D/', '', (string)$c['mobile']);
            if ($m !== '' && !isset($ctx['mobiles'][$m])) $ctx['mobiles'][$m] = (string)$c['client_name'];
            $p = mb_strtolower(trim((string)$c['portal_userid']));
            if ($p !== '') $ctx['portal_ids'][$p] = true;
        }
    } catch (Throwable $e) {}

    $statuses = [];
    foreach (status_names() as $s) $statuses[mb_strtolower($s)] = $s;

    $parsed = [];
    $line = $headerIdx + 1; // Excel row number
    foreach ($dataRows as $raw) {
        $line++;
        if (!is_array($raw)) continue;
        $parsed[] = import_validate_row($line, $raw, $headerMap['map'], $ctx, $statuses);
    }

    $_SESSION['import_preview'] = [
        'at' => time(),
        'file' => $origName,
        'ext' => $ext,
        'rows' => $parsed,
        'unknown' => $headerMap['unknown'],
        'used' => array_keys($headerMap['map']),
    ];
    redirect('import', ['step' => 'preview']);
}

/* ---------- Confirm import ---------- */
if (is_post() && post_str('action') === 'confirm') {
    verify_csrf();
    $prev = $_SESSION['import_preview'] ?? null;
    if (!$prev) {
        flash('error', 'Preview expire ho gaya. File dobara upload karein.');
        redirect('import');
    }

    $okRows = array_values(array_filter($prev['rows'], function ($r) { return $r['status'] === 'ok'; }));
    if (!$okRows) {
        flash('error', 'Koi valid row nahi mili — pehle errors theek karein.');
        redirect('import', ['step' => 'preview']);
    }

    $imported = 0;
    $errors = [];
    $batchLabel = 'Bulk import · ' . $prev['file'];

    $insClient = db()->prepare("INSERT INTO clients (client_name, company_name, mobile, email, state, city, plan, assigned_user_id, portal_userid, portal_password, status, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $insRemark = db()->prepare("INSERT INTO client_remarks (client_id, status, remark, remark_date, remark_time, created_by, created_at)
        VALUES (?,?,?,?,?,?,?)");

    try {
        ensure_edit_logs();          // DDL pehle — warna MySQL transaction implicit commit kar deta hai
        db()->beginTransaction();
        foreach ($okRows as $r) {
            $d = $r['data'];
            try {
                $insClient->execute([
                    $d['client_name'], $d['company_name'], $d['mobile'], $d['email'],
                    $d['state'], $d['city'], $d['plan'], $d['assigned'],
                    $d['portal_userid'], $d['portal_pass'], $d['status'], now(), now(),
                ]);
                $cid = (int)db()->lastInsertId();
                if (function_exists('rp_register_mobile')) rp_register_mobile($d['mobile'], $cid, (int)$d['assigned']);

                $insRemark->execute([
                    $cid, $d['status'], $d['remark'], $d['remark_date'], $d['remark_time'], (int)$me['id'], now(),
                ]);

                log_edits('client', $cid, $d['client_name'] . ' · ' . $d['company_name'], [
                    ['field' => 'New Client', 'old' => '—', 'new' => $d['client_name'] . ' (' . $d['city'] . ', ' . $d['state'] . ')'],
                    ['field' => 'Source', 'old' => '—', 'new' => $batchLabel],
                ], $cid);
                $imported++;
            } catch (Throwable $e) {
                $errors[] = 'Row ' . $r['line'] . ' (' . $d['client_name'] . '): ' . db_error_message($e);
            }
        }
        if (db()->inTransaction()) db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        flash('error', 'Import fail hua: ' . db_error_message($e));
        redirect('import', ['step' => 'preview']);
    }

    audit_log('clients_bulk_imported', 'file=' . $prev['file'] . ' imported=' . $imported);

    $_SESSION['import_result'] = [
        'at' => time(),
        'file' => $prev['file'],
        'rows' => $prev['rows'],
        'imported' => $imported,
        'db_errors' => $errors,
    ];
    unset($_SESSION['import_preview']);

    flash('success', $imported . ' client' . ($imported === 1 ? '' : 's') . ' import ho gaya' . ($imported === 1 ? '' : 'ye') . ($errors ? ' (' . count($errors) . ' rows DB error ki wajah se chhoot gayi)' : '') . '.');
    redirect('import', ['step' => 'done']);
}

/* =========================================================
   Row validation
   ========================================================= */

function import_validate_row(int $line, array $row, array $map, array &$ctx, array $statuses): array
{
    $get = function (string $f) use ($row, $map): string {
        if (!isset($map[$f])) return '';
        return import_clean($row[$map[$f]] ?? '');
    };

    $messages = []; // errors
    $notes = [];    // warnings / auto-fixes

    $data = [
        'client_name'  => $get('client_name'),
        'company_name' => $get('company_name'),
        'mobile'       => import_norm_mobile($get('mobile')),
        'mobile_raw'   => $get('mobile'),
        'email'        => mb_strtolower($get('email')),
        'state'        => '',
        'city'         => '',
        'plan'         => $get('plan'),
        'assigned'     => 0,
        'assigned_name' => '',
        'status'       => 'New',
        'remark'       => $get('remark'),
        'remark_date'  => date('Y-m-d'),
        'remark_time'  => date('H:i'),
        'portal_userid' => $get('portal_userid'),
        'portal_pass'  => $get('portal_pass'),
    ];

    /* ---- Client name ---- */
    if ($data['client_name'] === '') {
        $messages[] = 'Client Name khaali hai.';
    } elseif (!valid_alpha_name($data['client_name'])) {
        $messages[] = 'Client Name me sirf alphabets, space, dot allowed hain (2-80 chars).';
    }

    /* ---- Mobile ---- */
    if ($data['mobile'] === '') {
        $messages[] = 'Mobile number khaali hai.';
    } elseif (!valid_mobile($data['mobile'])) {
        $messages[] = 'Mobile "' . ($data['mobile_raw'] ?: $data['mobile']) . '" valid nahi — 10 digit, 6-9 se shuru hona chahiye.';
    }

    /* ---- Email (optional) ---- */
    if ($data['email'] !== '' && !valid_email($data['email'])) {
        $messages[] = 'Email "' . $data['email'] . '" valid nahi hai.';
    }

    /* ---- State + City (dono OPTIONAL) ---- */
    $rawState = $get('state');
    $rawCity = $get('city');
    [$state, $city, $locErr] = normalize_client_location($rawState, $rawCity);
    if ($locErr) {
        $messages[] = $locErr;
    } else {
        $data['state'] = $state;
        $data['city'] = $city;
        if ($rawState === '' && $state !== '') {
            $notes[] = 'State auto: ' . $state . ' (city se detect hua).';
        }
    }

    /* ---- Assign To ---- */
    $rawAssign = $get('assigned');
    if ($rawAssign !== '') {
        $u = import_find_user($rawAssign);
        if (!$u) {
            $messages[] = 'Assign To "' . $rawAssign . '" ka koi user nahi mila (User ID ya naam likhein).';
        } elseif (!$ctx['can_assign_others'] && (int)$u['id'] !== (int)$ctx['self_id']) {
            $notes[] = 'Aapko dusre user ko assign karne ki permission nahi — client aapko assign kiya gaya.';
            $data['assigned'] = (int)$ctx['self_id'];
            $data['assigned_name'] = $ctx['self_name'];
        } else {
            $data['assigned'] = (int)$u['id'];
            $data['assigned_name'] = $u['username'];
        }
    }
    if (!$data['assigned']) {
        $data['assigned'] = (int)$ctx['self_id'];
        $data['assigned_name'] = $ctx['self_name'];
    }

    /* ---- Status ---- */
    $rawStatus = $get('status');
    if ($rawStatus !== '') {
        $key = mb_strtolower($rawStatus);
        if (isset($statuses[$key])) {
            $data['status'] = $statuses[$key];
            if (mb_strcasecmp_final($data['status'], $ctx['final'])) {
                $notes[] = 'Status "' . $data['status'] . '" final/locked status hai — import ke baad ise edit nahi kiya ja sakega.';
            }
        } else {
            $notes[] = 'Status "' . $rawStatus . '" valid nahi tha — "New" set kiya gaya.';
        }
    }

    /* ---- Remark date / time ---- */
    $rawDate = $get('remark_date');
    if ($rawDate !== '') {
        $d = import_parse_date($rawDate);
        if ($d === null) {
            $messages[] = 'Remark Date "' . $rawDate . '" samajh nahi aayi (YYYY-MM-DD ya DD-MM-YYYY likhein).';
        } else {
            $data['remark_date'] = $d;
            if ($d > date('Y-m-d')) $notes[] = 'Remark date future ki hai (' . $d . ').';
        }
    }
    $rawTime = $get('remark_time');
    if ($rawTime !== '') {
        $t = import_parse_time($rawTime);
        if ($t === null) {
            $messages[] = 'Remark Time "' . $rawTime . '" samajh nahi aayi (jaise 10:30 AM).';
        } else {
            $data['remark_time'] = $t;
        }
    }
    if ($data['remark'] === '') {
        $data['remark'] = 'Bulk import ke through add kiya gaya client.';
    }

    /* ---- Portal credentials (optional) ---- */
    if (($data['portal_userid'] === '') !== ($data['portal_pass'] === '')) {
        $messages[] = 'Portal User ID aur Password dono bharein — ya dono khaali chhod dein.';
    } else {
        if ($data['portal_userid'] !== '' && mb_strlen($data['portal_userid']) < 3) {
            $messages[] = 'Portal User ID kam se kam 3 characters ka ho.';
        }
        if ($data['portal_pass'] !== '' && mb_strlen($data['portal_pass']) < 4) {
            $messages[] = 'Portal Password kam se kam 4 characters ka ho.';
        }
    }

    /* ---- Duplicate check ---- */
    $status = $messages ? 'error' : 'ok';

    if ($status === 'ok' && $data['mobile'] !== '') {
        if (isset($ctx['mobiles'][$data['mobile']])) {
            $existingName = (string)$ctx['mobiles'][$data['mobile']];
            $sameName = mb_strtolower(trim($existingName)) === mb_strtolower(trim($data['client_name']));
            // GLOBAL LOCK: ek mobile poore CRM me ek hi baar
            $globalLock = function_exists('rp_global_mobile_lock') ? rp_global_mobile_lock() : true;
            $rule = function_exists('dup_client_rule') ? dup_client_rule() : 'name_mobile';
            if ($sameName) {
                $status = 'dupe';
                $notes[] = 'Same naam + same mobile ka client pehle se hai — duplicate skip.';
            } elseif ($globalLock || $rule === 'mobile') {
                $status = 'dupe';
                $ownerTxt = '';
                if (function_exists('rp_mobile_owner')) {
                    $hit = rp_mobile_owner($data['mobile']);
                    if ($hit['found']) $ownerTxt = ' (owner: ' . rp_owner_label($hit['owner']) . ')';
                }
                $notes[] = 'Ye mobile poore CRM me pehle se "' . $existingName . '" ke naam par hai' . $ownerTxt . ' — skip. Ek number sirf ek baar.';
            } else {
                $notes[] = 'Mobile pehle se "' . $existingName . '" ke naam par hai, par naam alag hai — alag client bana.';
            }
        } elseif (isset($ctx['seen_mobile'][$data['mobile']])) {
            $status = 'dupe';
            $notes[] = 'Isi file me pehle bhi yahi mobile aaya hai — skip.';
        }
    }
    if ($status === 'ok' && $data['portal_userid'] !== '') {
        $p = mb_strtolower($data['portal_userid']);
        if (isset($ctx['portal_ids'][$p])) {
            $status = 'dupe';
            $notes[] = 'Ye Portal User ID pehle se use ho raha hai — skip.';
        } elseif (isset($ctx['seen_portal'][$p])) {
            $status = 'dupe';
            $notes[] = 'Isi file me Portal User ID duplicate hai — skip.';
        }
    }

    if ($status === 'ok') {
        $ctx['seen_mobile'][$data['mobile']] = true;
        if ($data['portal_userid'] !== '') $ctx['seen_portal'][mb_strtolower($data['portal_userid'])] = true;
    }

    return ['line' => $line, 'data' => $data, 'status' => $status, 'messages' => $messages, 'notes' => $notes];
}

/** Final status compare (case-insensitive) */
function mb_strcasecmp_final(string $a, string $b): bool
{
    return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
}

/* =========================================================
   View data
   ========================================================= */

$statusOptions = status_names();
$usersList = [];
try {
    $usersList = db()->query("SELECT id, userid, username, role FROM users ORDER BY username")->fetchAll();
} catch (Throwable $e) {}

$stats = ['total' => 0, 'ok' => 0, 'dupe' => 0, 'error' => 0];
if ($preview) {
    $stats['total'] = count($preview['rows']);
    foreach ($preview['rows'] as $r) $stats[$r['status']]++;
}

$pageTitle = 'Bulk Import';
$activePage = 'import';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Clients</p>
    <h1>Bulk Import — Excel / CSV</h1>
    <p class="sub">Ek saath bahut clients add karein — pehle preview me har row check hoti hai, phir import.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-ghost" href="<?= e(url('clients')) ?>"><?= icon('arrow-left', 15) ?> Clients</a>
    <?php if ($step === 'upload'): ?>
      <a class="btn btn-primary" href="<?= e(url('import', ['download' => 'xlsx'])) ?>"><?= icon('download', 15) ?> Excel Template</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($step === 'done' && $result):
  $rStats = ['ok' => 0, 'dupe' => 0, 'error' => 0];
  foreach ($result['rows'] as $r) $rStats[$r['status']]++;
  $errRows = array_values(array_filter($result['rows'], function ($r) { return $r['status'] === 'error'; }));
  $dupeRows = array_values(array_filter($result['rows'], function ($r) { return $r['status'] === 'dupe'; }));
  ?>

  <div class="card">
    <div class="card-body" style="text-align:center;padding:34px 20px">
      <div class="stat-icon" style="margin:0 auto 12px;width:52px;height:52px;border-radius:50%;background:var(--green-soft);color:#047857;display:grid;place-items:center">
        <?= icon('check', 26) ?>
      </div>
      <h2 style="margin:0 0 6px;font-size:22px"><?= number_format($result['imported']) ?> client<?= $result['imported'] === 1 ? '' : 's' ?> import ho gaya<?= $result['imported'] === 1 ? '' : 'ye' ?></h2>
      <p class="sub" style="margin:0"><?= e($result['file']) ?> · <?= number_format($rStats['dupe']) ?> duplicate skip · <?= number_format($rStats['error']) ?> error rows skip</p>
      <div class="row" style="justify-content:center;gap:10px;margin-top:18px;flex-wrap:wrap">
        <a class="btn btn-primary" href="<?= e(url('clients')) ?>"><?= icon('clients', 15) ?> Clients dekhein</a>
        <a class="btn btn-ghost" href="<?= e(url('import', ['report' => 'csv'])) ?>"><?= icon('download', 15) ?> Report (.csv)</a>
        <a class="btn btn-ghost" href="<?= e(url('import')) ?>"><?= icon('upload', 15) ?> Ek aur file import karein</a>
      </div>
    </div>
  </div>

  <?php if ($result['db_errors'] ?? false): ?>
    <div class="notice notice-warn mt-3">
      <?= icon('warning', 15) ?>
      <span><b>DB errors:</b> <?= e(implode(' · ', $result['db_errors'])) ?></span>
    </div>
  <?php endif; ?>

  <?php if ($errRows): ?>
    <div class="card mt-3">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('x', 17) ?> Import nahi hui rows (<?= count($errRows) ?>)</div>
          <div class="card-sub">Excel me theek karke dobara upload karein — baaki clients add ho chuke hain</div>
        </div>
      </div>
      <div class="table-wrap" style="max-height:420px;overflow:auto">
        <table class="data table-compact">
          <thead><tr><th>Row</th><th>Client</th><th>Mobile</th><th>Problem</th></tr></thead>
          <tbody>
            <?php foreach ($errRows as $r): ?>
              <tr>
                <td class="num"><?= (int)$r['line'] ?></td>
                <td><?= e($r['data']['client_name'] ?: '—') ?></td>
                <td><?= e($r['data']['mobile'] ?: '—') ?></td>
                <td class="text-xs" style="color:var(--red)"><?= e(implode(' ', $r['messages'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($dupeRows): ?>
    <div class="card mt-3">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('refresh', 17) ?> Skip hui duplicate rows (<?= count($dupeRows) ?>)</div>
          <div class="card-sub">Ye clients pehle se database me hain (mobile ya portal ID match)</div>
        </div>
      </div>
      <div class="table-wrap" style="max-height:320px;overflow:auto">
        <table class="data table-compact">
          <thead><tr><th>Row</th><th>Client</th><th>Mobile</th><th>Reason</th></tr></thead>
          <tbody>
            <?php foreach ($dupeRows as $r): ?>
              <tr>
                <td class="num"><?= (int)$r['line'] ?></td>
                <td><?= e($r['data']['client_name'] ?: '—') ?></td>
                <td><?= e($r['data']['mobile'] ?: '—') ?></td>
                <td class="text-xs text-muted"><?= e(implode(' ', $r['notes'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

<?php elseif ($step === 'preview' && $preview): ?>

  <!-- Preview -->
  <div class="grid grid-4 mb-3">
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon"><?= icon('list', 18) ?></div><div class="stat-label">Total rows</div></div>
      <div class="stat-value"><?= number_format($stats['total']) ?></div>
      <div class="stat-foot text-xs text-muted"><?= e($preview['file']) ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon"><?= icon('check', 18) ?></div><div class="stat-label">Ready</div></div>
      <div class="stat-value" style="color:var(--green)"><?= number_format($stats['ok']) ?></div>
      <div class="stat-foot text-xs text-muted">Ye add honge</div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon"><?= icon('refresh', 18) ?></div><div class="stat-label">Duplicate</div></div>
      <div class="stat-value" style="color:var(--amber)"><?= number_format($stats['dupe']) ?></div>
      <div class="stat-foot text-xs text-muted">Skip ho jayenge</div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon"><?= icon('x', 18) ?></div><div class="stat-label">Errors</div></div>
      <div class="stat-value" style="color:var(--red)"><?= number_format($stats['error']) ?></div>
      <div class="stat-foot text-xs text-muted">Theek karke dobara upload karein</div>
    </div>
  </div>

  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('eye', 17) ?> Preview — <?= number_format($stats['ok']) ?> clients add honge</div>
        <div class="card-sub">Import se pehle ek baar check kar lein</div>
      </div>
      <div class="card-actions row" style="gap:8px">
        <button class="btn btn-ghost btn-sm" type="button" data-imp-filter="all">All</button>
        <button class="btn btn-ghost btn-sm" type="button" data-imp-filter="ok">Ready</button>
        <button class="btn btn-ghost btn-sm" type="button" data-imp-filter="dupe">Duplicate</button>
        <button class="btn btn-ghost btn-sm" type="button" data-imp-filter="error">Errors</button>
      </div>
    </div>

    <?php if (!$stats['ok']): ?>
      <div class="card-body" style="padding-bottom:0">
        <div class="notice notice-warn">
          <?= icon('warning', 15) ?>
          <span><b>Is file me koi row import nahi ho sakti.</b>
            <?= $stats['error'] ? 'Error wali rows me jo likha hai wo theek karke file dobara upload karein.' : '' ?>
            <?= $stats['dupe'] ? ' Sabhi clients pehle se database me hain (duplicate).' : '' ?>
          </span>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($preview['unknown']): ?>
      <div class="card-body" style="padding-bottom:0">
        <div class="notice notice-warn">
          <?= icon('warning', 15) ?>
          <span>Ye columns pehchane nahi gaye (ignore ho jayenge): <?= e(implode(', ', array_slice($preview['unknown'], 0, 8))) ?><?= count($preview['unknown']) > 8 ? '…' : '' ?></span>
        </div>
      </div>
    <?php endif; ?>

    <div class="card-body" style="padding-bottom:0">
      <div class="notice">
        <?= icon('info', 15) ?>
        <span>Sirf <b>Client Name</b> aur <b>Mobile</b> zaroori hai — Company, Email, State, City, Plan khaali ho to bhi row import ho jayegi.</span>
      </div>
    </div>

    <div class="table-wrap" style="max-height:560px;overflow:auto">
      <table class="data table-compact" id="impTable" style="min-width:960px">
        <thead>
          <tr>
            <th>Row</th><th>Client / Company</th><th>Mobile</th><th>City / State</th>
            <th>Plan</th><th>Assign</th><th>Status</th><th class="imp-result-head">Result</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($preview['rows'] as $r): $d = $r['data']; ?>
            <tr data-status="<?= e($r['status']) ?>" data-search="<?= e(mb_strtolower($d['client_name'] . ' ' . $d['company_name'] . ' ' . $d['mobile'] . ' ' . $d['city'])) ?>">
              <td class="num"><?= (int)$r['line'] ?></td>
              <td>
                <b><?= e($d['client_name'] ?: '—') ?></b>
                <div class="text-xs text-muted"><?= e($d['company_name'] ?: '—') ?></div>
                <?php if ($d['email']): ?><div class="text-xs text-muted"><?= e($d['email']) ?></div><?php endif; ?>
              </td>
              <td class="text-sm"><?= e($d['mobile'] ?: '—') ?></td>
              <td class="text-sm"><?= e($d['city'] ?: '—') ?><div class="text-xs text-muted"><?= e($d['state']) ?></div></td>
              <td class="text-xs imp-plan"><?= e($d['plan'] ?: '—') ?></td>
              <td class="text-xs"><?= e($d['assigned_name']) ?></td>
              <td class="imp-status"><span class="badge"><?= e($d['status']) ?></span></td>
              <td class="imp-result">
                <?php if ($r['status'] === 'ok'): ?>
                  <span class="badge green">Ready</span>
                <?php elseif ($r['status'] === 'dupe'): ?>
                  <span class="badge amber">Duplicate</span>
                <?php else: ?>
                  <span class="badge red">Error</span>
                <?php endif; ?>
                <?php foreach (array_merge($r['messages'], $r['notes']) as $m): ?>
                  <div class="imp-msg <?= $r['status'] === 'error' ? 'is-error' : '' ?>"><?= e($m) ?></div>
                <?php endforeach; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="card-foot" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
      <div class="text-xs text-muted">
        <?= number_format($stats['ok']) ?> ready · <?= number_format($stats['dupe']) ?> duplicate (skip) · <?= number_format($stats['error']) ?> errors (skip)
      </div>
      <div class="row" style="gap:8px">
        <a class="btn btn-ghost" href="<?= e(url('import', ['cancel' => 1])) ?>">Cancel</a>
        <form method="post" action="<?= e(url('import')) ?>" style="margin:0">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="confirm">
          <button class="btn btn-primary" type="submit" <?= $stats['ok'] ? '' : 'disabled' ?>>
            <?= icon('check', 15) ?> <?= number_format($stats['ok']) ?> clients import karein
          </button>
        </form>
      </div>
    </div>
  </div>

  <script>
  (function () {
    var rows = [].slice.call(document.querySelectorAll('#impTable tbody tr'));
    document.querySelectorAll('[data-imp-filter]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var f = btn.getAttribute('data-imp-filter');
        document.querySelectorAll('[data-imp-filter]').forEach(function (b) { b.classList.remove('btn-primary'); b.classList.add('btn-ghost'); });
        btn.classList.add('btn-primary'); btn.classList.remove('btn-ghost');
        rows.forEach(function (tr) {
          tr.style.display = (f === 'all' || tr.getAttribute('data-status') === f) ? '' : 'none';
        });
      });
    });
  })();
  </script>

<?php else: ?>

  <div class="grid grid-2" style="align-items:start">
    <!-- Upload -->
    <div class="card">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('user-plus', 17) ?> Excel file upload karein</div>
          <div class="card-sub">.xlsx ya .csv · max 8 MB · ek baar me <?= $MAX_ROWS ?> rows · sirf Name + Mobile zaroori</div>
        </div>
      </div>
      <div class="card-body">
        <form method="post" action="<?= e(url('import')) ?>" enctype="multipart/form-data" class="stack" style="gap:14px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="upload">
          <div class="field">
            <label class="label" for="sheet">Excel / CSV file <span class="req">*</span></label>
            <input class="input" type="file" id="sheet" name="sheet" accept=".xlsx,.xlsm,.csv,.txt" required>
            <span class="hint">Excel me file khuli ho to bhi upload ho jayegi. Purani .xls ho to “Save As → .xlsx” karein.</span>
          </div>
          <div class="row" style="gap:10px;flex-wrap:wrap">
            <button class="btn btn-primary" type="submit"><?= icon('upload', 15) ?> Upload &amp; Preview</button>
            <a class="btn btn-ghost" href="<?= e(url('import', ['download' => 'csv'])) ?>"><?= icon('download', 14) ?> CSV Template</a>
          </div>
        </form>
      </div>
      <div class="card-foot" style="display:block">
        <div class="text-xs text-muted">
          <b>Kaise chalta hai:</b> upload → har row ka preview (kya add hoga, kya skip) → confirm → clients add.
          Duplicate mobile wale clients automatically skip hote hain.
        </div>
      </div>
    </div>

    <!-- Template -->
    <div class="card">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('download', 17) ?> Ready-made template</div>
          <div class="card-sub">Columns + 3 sample rows + Hindi instructions</div>
        </div>
      </div>
      <div class="card-body stack" style="gap:10px">
        <a class="btn btn-primary btn-block" href="<?= e(url('import', ['download' => 'xlsx'])) ?>">
          <?= icon('download', 15) ?> Excel Template (.xlsx) download karein
        </a>
        <a class="btn btn-ghost btn-block" href="<?= e(url('import', ['download' => 'csv'])) ?>">
          <?= icon('download', 15) ?> CSV Template (.csv) download karein
        </a>
        <div class="notice" style="margin-top:6px">
          <?= icon('info', 15) ?>
          <span>Template me sample rows hain — unhe <b>delete</b> karke apna data bhar dein.
          Sirf <b>Client Name</b> aur <b>Mobile</b> zaroori hai — baaki columns khaali chhod sakte hain.
          Column ka order badal sakte hain, par <b>naam wahi rakhein</b>.</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Format table -->
  <div class="card mt-3">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('list', 17) ?> Excel ka format (columns)</div>
        <div class="card-sub">Pehli row me column names — sirf Client Name + Mobile zaroori, baaki optional</div>
      </div>
      <div class="card-actions"><span class="badge indigo"><?= count(import_columns()) ?> columns</span></div>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead>
          <tr><th>Column</th><th>Zaroori?</th><th>Example</th><th>Kya daalein / rules</th></tr>
        </thead>
        <tbody>
          <?php foreach (import_columns() as $field => $spec): ?>
            <tr>
              <td><b><?= e($spec['label']) ?></b><div class="text-xs text-muted"><?= e($field) ?></div></td>
              <td>
                <?php if ($spec['required']): ?>
                  <span class="badge red">Required</span>
                <?php else: ?>
                  <span class="badge">Optional</span>
                <?php endif; ?>
              </td>
              <td class="text-sm"><?= $spec['example'] !== '' ? '<code>' . e($spec['example']) . '</code>' : '<span class="text-muted">—</span>' ?></td>
              <td class="text-xs">
                <?php
                $rules = [
                    'client_name'  => 'Sirf alphabets, space, dot, apostrophe (2-80 chars). Numbers allowed nahi.',
                    'company_name' => 'Optional. Firm/company ka naam.',
                    'mobile'       => '10 digit, 6-9 se shuru. +91 / 0 / spaces apne aap hat jate hain.',
                    'email'        => 'Khaali chhod sakte hain; diya ho to valid email hona chahiye.',
                    'state'        => 'App ke 34 states me se. Khaali ho to City se auto-detect ho jata hai.',
                    'city'         => 'Optional. Us state ki allowed city (list app me fixed hai). City di to State auto-detect ho jata hai.',
                    'plan'         => 'Optional. Free text — jaise “Starter ₹25,000 / year”.',
                    'assigned'     => 'User ID (amit.mehta) ya naam. Khaali ho to aapko assign hoga.' . ($canAssignOthers ? '' : ' Aap sirf khud ko assign kar sakte hain.'),
                    'status'       => 'New / Cold / Warm / Hot / Prospect / Expected Closing / Closed / Active / Completed. Khaali = New.' . "\n" . 'Completed = final lock.',
                    'remark_date'  => 'YYYY-MM-DD ya DD-MM-YYYY. Khaali = aaj.',
                    'remark_time'  => '10:30 AM ya 18:45. Khaali = abhi ka time.',
                    'remark'       => 'Pehla note. Khaali = default note.',
                    'portal_userid'=> 'Optional. Diya to password bhi dena hoga + unique hona chahiye.',
                    'portal_pass'  => 'Optional. Min 4 characters.',
                ];
                echo e($rules[$field] ?? '');
                ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card-foot" style="display:block">
      <div class="text-xs text-muted">
        <b>Note:</b> Column ka order kuch bhi ho — app header ke naam padh kar pehchanta hai (jaise “Phone” = Mobile, “Note” = Remark).
        Bahut zyada columns ko ignore kar diya jata hai.
      </div>
    </div>
  </div>

<?php endif; ?>

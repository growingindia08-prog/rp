<?php
if (!defined('CRM_APP')) { exit; }
/**
 * Reports — Daily Report form (v2.2)
 * Total Calls / Incoming / Outgoing / Talk time (HH:MM:SS) / Prospect / Completed / Note
 * + EOD reports tab (v2.0 se).
 * Purana "status count" sequence view ab isi page ke neeche summary me hai.
 */
$me = current_user();
if (!can('calls.manage') && !can('calls.view_all')) {
    flash('error', 'Reports ki permission aapke paas nahi hai.');
    redirect('dashboard');
}

$seeAll   = can('calls.view_all') || (function_exists('rp_can_view_team_scope') && rp_can_view_team_scope());
$canEntry = can('calls.manage');
$canDelete= can('calls.delete');   // Admin role ko hamesha true; Manager/Tech ko matrix se
$entryOthers = $seeAll && report_entry_others();

$tab = strtolower(trim((string)($_GET['tab'] ?? 'status')));
if (!in_array($tab, ['status', 'eod'], true)) $tab = 'status';

/* ---------------- Range ---------------- */
$range = (string)($_GET['range'] ?? 'month');
$from = safe_date(q('from'));
$to   = safe_date(q('to'));
if (!$from || !$to) {
    switch ($range) {
        case 'today': $from = $to = today(); break;
        case 'week':  $from = date('Y-m-d', strtotime('-6 days')); $to = today(); break;
        case 'last30':$from = date('Y-m-d', strtotime('-29 days')); $to = today(); break;
        default:      $from = date('Y-m-01'); $to = today(); $range = 'month';
    }
}
if ($from > $to) { [$from, $to] = [$to, $from]; }
if ($to > today()) $to = today();

$entryDate = safe_date(q('d')) ?: today();
if ($entryDate > today()) $entryDate = today();
$minDate = date('Y-m-d', strtotime('-' . report_backdate_days() . ' days'));
if ($entryDate < $minDate) $entryDate = today();

$targetUser = (int)q('user', '0');
// v2.4 PDF scope: HR poori office reports (view), TL sirf team, Member sirf apni
$reportScopeIds = function_exists('rp_view_scope_ids') ? rp_view_scope_ids('calls.view_all') : [];
if ($targetUser && $targetUser !== (int)$me['id'] && $reportScopeIds && !in_array($targetUser, $reportScopeIds, true)) {
    deny_access('Doosre user ki report dekhna allowed nahi hai.');
}
if ($targetUser && $targetUser !== (int)$me['id'] && !$seeAll && !$reportScopeIds) {
    deny_access('Doosre user ki report dekhna allowed nahi hai.');
}
if (!$targetUser) $targetUser = (int)$me['id'];
if (!find_user($targetUser)) $targetUser = (int)$me['id'];

/* ---------------- POST ---------------- */
if (is_post()) {
    $action = post_str('action');

    /* -- Daily report save (naya report form) -- */
    if ($action === 'save_daily_report') {
        if (!$canEntry) deny_access('Report entry ki permission aapke paas nahi hai.');
        $uid = post_int('user_id') ?: (int)$me['id'];
        if ($uid !== (int)$me['id'] && (!$entryOthers || ($reportScopeIds && !in_array($uid, $reportScopeIds, true)))) {
            deny_access('Doosre user ki report bharne ki permission nahi hai.');
        }
        $date = safe_date(post_str('report_date')) ?: today();
        [$ok, $msg] = daily_report_save($uid, $date, [
            'calls_total'    => post_int('calls_total'),
            'calls_incoming' => post_int('calls_incoming'),
            'calls_outgoing' => post_int('calls_outgoing'),
            'talk'           => post_str('talk_time'),
            'prospect'       => post_int('prospect'),
            'completed'      => post_int('completed'),
            'note'           => post_str('note'),
        ], (int)$me['id']);
        flash($ok ? 'success' : 'error', $msg);
        redirect('reports', ['tab' => 'status', 'd' => $date, 'user' => $uid !== (int)$me['id'] ? $uid : null, 'from' => $from, 'to' => $to]);
    }

    /* -- Daily report delete (Recycle Bin me) -- */
    if ($action === 'delete_daily_report') {
        $id = post_int('id');
        $stmt = db()->prepare("SELECT * FROM daily_reports WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('error', 'Report nahi mili.');
            redirect('reports', ['tab' => 'status']);
        }
        if (!$canDelete && (int)$row['user_id'] !== (int)$me['id']) {
            deny_access('Ye report delete karne ki permission nahi hai.');
        }
        rb_push('daily_report', (int)$row['id'], 'Daily report · ' . (string)$row['report_date'],
            ['report' => $row], 'user_id=' . (int)$row['user_id']);
        db()->prepare("DELETE FROM daily_reports WHERE id = ?")->execute([$id]);
        audit_log('daily_report_deleted', 'id=' . $id);
        flash('success', 'Report delete ho gayi — Recycle Bin me hai (Admin wapas la sakta hai).');
        redirect('reports', ['tab' => 'status']);
    }

    /* -- Legacy: status count (sequence) entry — v2.1 ka simple form -- */
    if ($action === 'save_status_report') {
        if (!$canEntry) deny_access('Report entry ki permission aapke paas nahi hai.');
        $uid  = post_int('user_id') ?: (int)$me['id'];
        if ($uid !== (int)$me['id'] && (!$entryOthers || ($reportScopeIds && !in_array($uid, $reportScopeIds, true)))) {
            deny_access('Doosre user ki report bharne ki permission nahi hai.');
        }
        $date = safe_date(post_str('report_date')) ?: today();
        if ($date > today()) {
            flash('error', 'Future date ki report entry allowed nahi hai.');
            redirect('reports', ['tab' => 'status', 'd' => $entryDate, 'from' => $from, 'to' => $to]);
        }
        if ($date < date('Y-m-d', strtotime('-' . report_backdate_days() . ' days'))) {
            flash('error', 'Sirf pichhle ' . report_backdate_days() . ' din tak ki report bhar sakte hain (Settings → Reports).');
            redirect('reports', ['tab' => 'status', 'd' => $entryDate, 'from' => $from, 'to' => $to]);
        }
        [$ok, $msg] = status_report_save($uid, $date, post_str('status'), post_int('qty'), post_str('note'), (int)$me['id']);
        flash($ok ? 'success' : 'error', $msg);
        redirect('reports', ['tab' => 'status', 'd' => $date, 'user' => $uid !== (int)$me['id'] ? $uid : null, 'from' => $from, 'to' => $to]);
    }

    /* -- delete one count row (Recycle Bin me) -- */
    if ($action === 'delete_status_report') {
        $id = post_int('id');
        $stmt = db()->prepare("SELECT * FROM status_reports WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            flash('error', 'Report row nahi mili.');
            redirect('reports', ['tab' => 'status']);
        }
        if (!$canDelete && (int)$row['user_id'] !== (int)$me['id']) {
            deny_access('Ye report row delete karne ki permission nahi hai.');
        }
        rb_push('status_report', (int)$row['id'], 'Status report · ' . $row['status'] . ' · ' . $row['report_date'],
            ['report' => $row], 'qty=' . (int)$row['qty']);
        db()->prepare("DELETE FROM status_reports WHERE id = ?")->execute([$id]);
        audit_log('status_report_deleted', 'id=' . $id . ' status=' . $row['status'] . ' qty=' . $row['qty']);
        flash('success', 'Report row delete ho gayi — Recycle Bin me hai.');
        redirect('reports', ['tab' => 'status', 'd' => (string)$row['report_date'], 'from' => $from, 'to' => $to]);
    }

    /* -- EOD report (v2.0 se chal raha hai) -- */
    if ($action === 'save_eod') {
        $uid = post_int('user_id') ?: (int)$me['id'];
        if ($uid !== (int)$me['id'] && (!$entryOthers || ($reportScopeIds && !in_array($uid, $reportScopeIds, true)))) {
            deny_access('Doosre ki report nahi bhar sakte.');
        }
        eod_save($uid, [
            'clients_new' => post_int('clients_new'),
            'clients_updated' => post_int('clients_updated'),
            'calls_total' => 0,
            'requirement' => mb_substr(post_str('requirement'), 0, 2000),
            'notes' => mb_substr(post_str('notes'), 0, 1000),
        ]);
        flash('success', 'Aaj ki EOD report submit ho gayi.');
        redirect('reports', ['tab' => 'eod', 'from' => $from, 'to' => $to]);
    }
}

/* ---------------- Data ---------------- */
$statusNames = status_names();
$dayReport   = daily_report_get($targetUser, $entryDate);
$seqRows     = status_report_rows($entryDate, $targetUser);
$seqTotal    = array_sum(array_map(fn($r) => (int)$r['qty'], $seqRows));

$rangeTotals  = status_report_totals($from, $to, $targetUser);
$rangeSum     = array_sum(array_column($rangeTotals, 'qty'));
$dayTotals    = daily_report_totals($from, $to, $targetUser);
$dayRows      = daily_report_rows($from, $to, $targetUser);
$clientsAdded = status_report_clients_added($from, $to, $targetUser);

$autoByStatus = [];
try {
    $sql = "SELECT status, COUNT(*) AS c FROM clients WHERE DATE(created_at) BETWEEN ? AND ?";
    $args = [$from, $to];
    if ($targetUser) { $sql .= " AND assigned_user_id = ?"; $args[] = $targetUser; }
    $sql .= " GROUP BY status";
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    foreach ($stmt->fetchAll() as $r) $autoByStatus[(string)$r['status']] = (int)$r['c'];
} catch (Throwable $e) {}

/* Edit prefill (legacy count rows) */
$editRow = null;
$editId = (int)q('edit', '0');
if ($editId) {
    $stmt = db()->prepare("SELECT * FROM status_reports WHERE id = ? LIMIT 1");
    $stmt->execute([$editId]);
    $editRow = $stmt->fetch() ?: null;
    if ($editRow) {
        if ((int)$editRow['user_id'] !== (int)$me['id'] && !$entryOthers) {
            deny_access('Ye report row edit karne ki permission nahi hai.');
        }
        $entryDate = (string)$editRow['report_date'];
    }
}

/* Team (admin) per-user totals */
$teamRows = [];
if ($seeAll) {
    try {
        $sql = "SELECT u.id, u.username, u.role,
                   COALESCE(r.calls_total,0) AS calls,
                   COALESCE(r.prospect,0) AS prospect,
                   COALESCE(r.completed,0) AS completed,
                   COALESCE(r.talk_seconds,0) AS talk
                FROM users u
                LEFT JOIN daily_reports r ON r.user_id = u.id AND r.report_date BETWEEN ? AND ?
                ORDER BY calls DESC, u.username ASC";
        $stmt = db()->prepare($sql);
        $stmt->execute([$from, $to]);
        $teamRows = $stmt->fetchAll();
    } catch (Throwable $e) { $teamRows = []; }
}
$teamUsers = $seeAll ? db()->query("SELECT id, username FROM users ORDER BY username ASC")->fetchAll() : [];
$targetUserData = find_user($targetUser);

/* EOD rows */
$eodWhere = "e.report_date BETWEEN ? AND ?";
$eodParams = [$from, $to];
if (!$seeAll) { $eodWhere .= " AND e.user_id = ?"; $eodParams[] = (int)$me['id']; }
$stmt = db()->prepare("SELECT e.*, u.username FROM eod_reports e LEFT JOIN users u ON u.id = e.user_id
    WHERE {$eodWhere} ORDER BY e.report_date DESC, e.id DESC LIMIT 200");
$stmt->execute($eodParams);
$eodRows = $stmt->fetchAll();
$myEod = eod_report_today((int)$me['id']);

/* Form values */
$fv = [
    'date'     => $entryDate,
    'total'    => $dayReport ? (int)$dayReport['calls_total'] : 0,
    'incoming' => $dayReport ? (int)$dayReport['calls_incoming'] : 0,
    'outgoing' => $dayReport ? (int)$dayReport['calls_outgoing'] : 0,
    'talk'     => $dayReport ? seconds_to_talktime((int)$dayReport['talk_seconds']) : '00:00:00',
    'prospect' => $dayReport ? (int)$dayReport['prospect'] : 0,
    'completed'=> $dayReport ? (int)$dayReport['completed'] : 0,
    'note'     => $dayReport ? (string)$dayReport['note'] : '',
];

/* ---------------- CSV export ---------------- */
if (q('export') === 'csv') {
    if (!can('clients.export')) { deny_access('Export ki permission aapke paas nahi hai.'); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="daily-report-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Date', 'User', 'Total Calls', 'Incoming', 'Outgoing', 'Talk time', 'Talk (seconds)', 'Prospect', 'Completed', 'Note'], ',', '"', '\\');
    foreach ($dayRows as $r) {
        fputcsv($out, [
            $r['report_date'], $r['username'] ?: '',
            (int)$r['calls_total'], (int)$r['calls_incoming'], (int)$r['calls_outgoing'],
            seconds_to_talktime((int)$r['talk_seconds']), (int)$r['talk_seconds'],
            (int)$r['prospect'], (int)$r['completed'], (string)$r['note'],
        ], ',', '"', '\\');
    }
    fputcsv($out, []);
    fputcsv($out, ['TOTAL', '', $dayTotals['calls'], $dayTotals['incoming'], $dayTotals['outgoing'],
        seconds_to_talktime($dayTotals['talk']), $dayTotals['talk'], $dayTotals['prospect'], $dayTotals['completed'], '']);
    fclose($out);
    exit;
}

$pageTitle = 'Reports';
$activePage = 'calls';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Daily reporting</p>
    <h1>Reports</h1>
    <p class="sub"><?= $seeAll ? 'Team ki daily report' : 'Aapki daily report' ?> · <?= e(fmt_date($from)) ?> → <?= e(fmt_date($to)) ?></p>
  </div>
  <div class="page-actions">
    <?php if ($tab === 'status'): ?>
      <a class="btn btn-ghost" href="#reportForm"><?= icon('plus', 15) ?> New Report</a>
    <?php endif; ?>
  </div>
</div>

<div class="segmented-tabs mb-3">
  <a class="seg-tab <?= $tab === 'status' ? 'active' : '' ?>" href="<?= e(url('reports', ['tab' => 'status', 'from' => $from, 'to' => $to])) ?>"><?= icon('file', 14) ?> Daily Report</a>
  <a class="seg-tab <?= $tab === 'eod' ? 'active' : '' ?>" href="<?= e(url('reports', ['tab' => 'eod', 'from' => $from, 'to' => $to])) ?>"><?= icon('clock', 14) ?> EOD Reports<?= $myEod ? '' : ' <span class="dot" style="background:var(--danger)"></span>' ?></a>
</div>

<form class="filter-bar mb-3" method="get" action="<?= e(base_url()) ?>/index.php">
  <input type="hidden" name="page" value="reports">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="segmented">
    <a class="<?= $range === 'today' ? 'active' : '' ?>" href="<?= e(url('reports', ['tab' => $tab, 'range' => 'today'])) ?>">Aaj</a>
    <a class="<?= $range === 'week' ? 'active' : '' ?>" href="<?= e(url('reports', ['tab' => $tab, 'range' => 'week'])) ?>">7 din</a>
    <a class="<?= $range === 'month' ? 'active' : '' ?>" href="<?= e(url('reports', ['tab' => $tab, 'range' => 'month'])) ?>">Is mahine</a>
    <a class="<?= $range === 'last30' ? 'active' : '' ?>" href="<?= e(url('reports', ['tab' => $tab, 'range' => 'last30'])) ?>">30 din</a>
  </div>
  <input class="input" type="date" name="from" value="<?= e($from) ?>" style="max-width:150px">
  <input class="input" type="date" name="to" value="<?= e($to) ?>" style="max-width:150px">
  <?php if ($seeAll): ?>
    <select class="select" name="user" style="max-width:210px">
      <option value="<?= (int)$me['id'] ?>" <?= $targetUser === (int)$me['id'] ? 'selected' : '' ?>>My report (<?= e($me['username']) ?>)</option>
      <?php foreach ($teamUsers as $u): if ((int)$u['id'] === (int)$me['id']) continue; ?>
        <option value="<?= (int)$u['id'] ?>" <?= $targetUser === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?></option>
      <?php endforeach; ?>
    </select>
  <?php endif; ?>
  <button class="btn btn-primary" type="submit"><?= icon('filter', 14) ?> Apply</button>
</form>

<?php if ($tab === 'status'): ?>

<!-- Stats -->
<div class="grid grid-4 mb-3">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon"><?= icon('phone', 18) ?></div><div class="stat-label">Total Calls</div></div>
    <div class="stat-value"><?= number_format($dayTotals['calls']) ?></div>
    <div class="stat-foot"><?= number_format($dayTotals['incoming']) ?> in · <?= number_format($dayTotals['outgoing']) ?> out</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon green"><?= icon('clock', 18) ?></div><div class="stat-label">Talk time</div></div>
    <div class="stat-value" style="font-size:26px"><?= e(seconds_to_talktime($dayTotals['talk'])) ?></div>
    <div class="stat-foot"><?= $dayTotals['days'] ?> report<?= $dayTotals['days'] === 1 ? '' : 's' ?> bhare</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon indigo"><?= icon('sparkle', 18) ?></div><div class="stat-label">Prospect</div></div>
    <div class="stat-value"><?= number_format($dayTotals['prospect']) ?></div>
    <div class="stat-foot">report ke hisaab se</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon green"><?= icon('check', 18) ?></div><div class="stat-label">Completed</div></div>
    <div class="stat-value"><?= number_format($dayTotals['completed']) ?></div>
    <div class="stat-foot">report ke hisaab se</div>
  </div>
</div>

<div class="split-grid">
  <!-- ================= REPORT FORM ================= -->
  <?php if (rp_report_form_enabled()): ?>
  <div class="card" id="reportForm">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('file', 17) ?> <?= $dayReport ? 'Report edit karein' : 'Daily Report form' ?></div>
        <div class="card-sub"><?= e($targetUserData['username'] ?? '') ?> · <?= e(fmt_date($entryDate)) ?><?= $dayReport ? ' · already bhara hua' : '' ?></div>
      </div>
      <div class="card-actions">
        <form method="get" action="<?= e(base_url()) ?>/index.php" class="row" style="gap:6px">
          <input type="hidden" name="page" value="reports">
          <input type="hidden" name="tab" value="status">
          <?php if ($targetUser !== (int)$me['id']): ?><input type="hidden" name="user" value="<?= $targetUser ?>"><?php endif; ?>
          <input class="input" type="date" name="d" value="<?= e($entryDate) ?>" max="<?= e(today()) ?>" style="max-width:150px">
          <button class="btn btn-ghost btn-sm" type="submit"><?= icon('calendar', 13) ?> Go</button>
        </form>
      </div>
    </div>
    <div class="card-body">
      <?php if (!$canEntry): ?>
        <div class="notice"><?= icon('shield', 14) ?><span>Aapko sirf report dekhne ki permission hai — entry Admin/Editor karte hain.</span></div>
        <div class="table-wrap mt-3">
          <table class="data table-compact">
            <tbody>
              <tr><td>Total Calls</td><td style="text-align:right"><b><?= (int)$fv['total'] ?></b></td></tr>
              <tr><td>Incoming</td><td style="text-align:right"><b><?= (int)$fv['incoming'] ?></b></td></tr>
              <tr><td>Outgoing</td><td style="text-align:right"><b><?= (int)$fv['outgoing'] ?></b></td></tr>
              <tr><td>Talk time</td><td style="text-align:right"><b><?= e($fv['talk']) ?></b></td></tr>
              <tr><td>Prospect</td><td style="text-align:right"><b><?= (int)$fv['prospect'] ?></b></td></tr>
              <tr><td>Completed</td><td style="text-align:right"><b><?= (int)$fv['completed'] ?></b></td></tr>
            </tbody>
          </table>
        </div>
        <?php if ($fv['note'] !== ''): ?>
          <div class="notice mt-3"><?= icon('file', 14) ?><span><?= nl2br(e($fv['note'])) ?></span></div>
        <?php endif; ?>
      <?php else: ?>
      <form method="post" class="stack" style="gap:13px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_daily_report">
        <div class="form-grid" style="gap:12px">
          <div class="field">
            <label class="label">Date <span class="req">*</span></label>
            <input class="input" type="date" name="report_date" value="<?= e($fv['date']) ?>" max="<?= e(today()) ?>" min="<?= e($minDate) ?>" required>
            <span class="hint">Pichhle <?= report_backdate_days() ?> din tak allowed.</span>
          </div>
          <?php if ($entryOthers): ?>
          <div class="field">
            <label class="label">User</label>
            <select class="select" name="user_id">
              <?php foreach ($teamUsers as $u): ?>
                <option value="<?= (int)$u['id'] ?>" <?= $targetUser === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>

          <div class="field">
            <label class="label">Total Calls <span class="req">*</span></label>
            <input class="input" type="number" name="calls_total" min="0" max="99999" required value="<?= (int)$fv['total'] ?>">
            <span class="hint">Aaj kitni calls hui (total).</span>
          </div>
          <div class="field">
            <label class="label">Talk time (HH:MM:SS)</label>
            <input class="input" name="talk_time" id="talkInput" value="<?= e($fv['talk']) ?>" inputmode="numeric"
                   pattern="[0-9]{1,3}:[0-5][0-9]:[0-5][0-9]" placeholder="00:00:00" maxlength="9">
            <span class="hint">Jaise <b>01:25:30</b> = 1 ghanta 25 min 30 sec.</span>
          </div>
          <div class="field">
            <label class="label">Incoming <span class="req">*</span></label>
            <input class="input" type="number" name="calls_incoming" min="0" max="99999" required value="<?= (int)$fv['incoming'] ?>">
          </div>
          <div class="field">
            <label class="label">Outgoing <span class="req">*</span></label>
            <input class="input" type="number" name="calls_outgoing" min="0" max="99999" required value="<?= (int)$fv['outgoing'] ?>">
            <span class="hint">Incoming + Outgoing, Total se zyada nahi.</span>
          </div>
          <div class="field">
            <label class="label">Prospect <span class="req">*</span></label>
            <input class="input" type="number" name="prospect" min="0" max="99999" required value="<?= (int)$fv['prospect'] ?>">
            <span class="hint">Aaj kitne Prospect bane.</span>
          </div>
          <div class="field">
            <label class="label">Completed <span class="req">*</span></label>
            <input class="input" type="number" name="completed" min="0" max="99999" required value="<?= (int)$fv['completed'] ?>">
            <span class="hint">Aaj kitne Completed hue.</span>
          </div>
          <div class="field full">
            <label class="label">Note (detail)</label>
            <textarea class="textarea" name="note" rows="3" maxlength="2000" placeholder="Aaj ke kaam ki detail — kisse baat hui, kya follow-up chahiye…"><?= e($fv['note']) ?></textarea>
          </div>
        </div>
        <div class="row" style="gap:8px">
          <button class="btn btn-primary" type="submit" style="flex:1"><?= icon('check', 16) ?> <?= $dayReport ? 'Update Report' : 'Save Report' ?></button>
          <?php if ($dayReport && ($canDelete || (int)$dayReport['user_id'] === (int)$me['id'])): ?>
            <button class="btn btn-ghost" type="button" style="color:var(--red)"
              onclick="document.getElementById('delReportForm').submit()"><?= icon('trash', 15) ?> Delete</button>
          <?php endif; ?>
        </div>
        <span class="hint" style="text-align:center">Ek din ki ek hi report hoti hai — dobara save karne par update ho jati hai.</span>
      </form>
      <?php if ($dayReport && ($canDelete || (int)$dayReport['user_id'] === (int)$me['id'])): ?>
        <form method="post" id="delReportForm" class="hidden" data-confirm="Report delete karein? Recycle Bin me chali jayegi.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete_daily_report">
          <input type="hidden" name="id" value="<?= (int)$dayReport['id'] ?>">
        </form>
      <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- ================= Summary side ================= -->
  <div class="stack">
    <div class="card">
      <div class="card-head">
        <div><div class="card-title"><?= icon('trending', 17) ?> <?= e(fmt_date($from)) ?> → <?= e(fmt_date($to)) ?></div>
          <div class="card-sub"><?= e($targetUserData['username'] ?? '') ?> · <?= (int)$dayTotals['days'] ?> reports</div></div>
      </div>
      <div class="card-body" style="padding:8px 20px">
        <?php
        $sumRows = [
            ['Total Calls', number_format($dayTotals['calls']), 'phone'],
            ['Incoming', number_format($dayTotals['incoming']), 'download'],
            ['Outgoing', number_format($dayTotals['outgoing']), 'upload'],
            ['Talk time', seconds_to_talktime($dayTotals['talk']), 'clock'],
            ['Prospect', number_format($dayTotals['prospect']), 'sparkle'],
            ['Completed', number_format($dayTotals['completed']), 'check'],
        ];
        foreach ($sumRows as [$lbl, $val, $ic]): ?>
          <div class="detail-row" style="padding:10px 0">
            <span class="dr-label"><?= icon($ic, 13) ?> <?= e($lbl) ?></span>
            <span class="dr-value" style="text-align:right;font-weight:700"><?= e($val) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($dayReport): ?>
    <div class="card">
      <div class="card-head"><div class="card-title"><?= icon('file', 17) ?> <?= e(fmt_date($entryDate)) ?> ka note</div></div>
      <div class="card-body">
        <p class="text-sm" style="white-space:pre-line;margin:0"><?= $dayReport['note'] !== '' ? e($dayReport['note']) : '<span class="text-muted">Koi note nahi likha.</span>' ?></p>
        <div class="text-xs text-muted mt-2">Last update: <?= e(date('d M Y, h:i A', strtotime((string)($dayReport['updated_at'] ?: $dayReport['created_at'])))) ?></div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($seqRows): ?>
    <div class="card">
      <div class="card-head"><div class="card-title"><?= icon('list', 17) ?> Status counts (<?= e(fmt_date($entryDate)) ?>)</div></div>
      <div class="table-wrap">
        <table class="data table-compact">
          <thead><tr><th>Status</th><th style="text-align:right">Number</th></tr></thead>
          <tbody>
          <?php foreach ($seqRows as $r): ?>
            <tr>
              <td><span class="pill" style="--c: <?= e(status_color((string)$r['status'])) ?>"><?= e($r['status']) ?></span></td>
              <td style="text-align:right"><b><?= (int)$r['qty'] ?></b></td>
            </tr>
          <?php endforeach; ?>
          <tr><th>Total</th><th style="text-align:right"><?= number_format($seqTotal) ?></th></tr>
          </tbody>
        </table>
      </div>
      <div class="card-foot"><a class="btn btn-ghost btn-sm btn-block" href="<?= e(url('reports', ['tab' => 'status', 'd' => $entryDate, 'statusform' => 1])) ?>"><?= icon('plus', 13) ?> Status count add / edit</a></div>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Range rows -->
<div class="card mt-3">
  <div class="card-head">
    <div><div class="card-title"><?= icon('list', 17) ?> Report sheet</div>
      <div class="card-sub"><?= e(fmt_date($from)) ?> → <?= e(fmt_date($to)) ?> · <?= count($dayRows) ?> reports</div></div>
    <div class="card-actions"><a class="btn btn-ghost btn-sm" href="<?= e(url('reports', ['tab' => 'status', 'from' => $from, 'to' => $to, 'export' => 'csv'])) ?>"><?= icon('download', 13) ?> CSV</a></div>
  </div>
  <div class="table-wrap">
    <table class="data table-compact">
      <thead><tr>
        <th style="width:38px">No.</th><th>Date</th><?php if ($seeAll): ?><th>User</th><?php endif; ?>
        <th style="text-align:right">Total Calls</th><th style="text-align:right">In</th><th style="text-align:right">Out</th>
        <th style="text-align:right">Talk time</th><th style="text-align:right">Prospect</th><th style="text-align:right">Completed</th><th>Note</th>
      </tr></thead>
      <tbody>
      <?php foreach ($dayRows as $i => $r): ?>
        <tr>
          <td class="num"><?= $i + 1 ?></td>
          <td class="nowrap fw-600"><a href="<?= e(url('reports', ['tab' => 'status', 'd' => $r['report_date'], 'user' => $seeAll ? (int)$r['user_id'] : null])) ?>"><?= e(fmt_date($r['report_date'])) ?></a></td>
          <?php if ($seeAll): ?><td class="nowrap text-xs"><?= e($r['username'] ?: '—') ?></td><?php endif; ?>
          <td style="text-align:right"><b><?= (int)$r['calls_total'] ?></b></td>
          <td style="text-align:right"><?= (int)$r['calls_incoming'] ?></td>
          <td style="text-align:right"><?= (int)$r['calls_outgoing'] ?></td>
          <td style="text-align:right" class="mono"><?= e(seconds_to_talktime((int)$r['talk_seconds'])) ?></td>
          <td style="text-align:right"><span class="badge indigo"><?= (int)$r['prospect'] ?></span></td>
          <td style="text-align:right"><span class="badge green"><?= (int)$r['completed'] ?></span></td>
          <td class="text-xs text-muted" style="max-width:260px"><?= $r['note'] !== '' ? e(mb_strimwidth((string)$r['note'], 0, 90, '…')) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$dayRows): ?>
        <tr><td colspan="<?= $seeAll ? 10 : 9 ?>"><div class="empty-state" style="padding:26px">
          <div class="es-icon"><?= icon('file', 22) ?></div>
          <h4>Is range me koi report nahi</h4>
          <p>Upar form se aaj ki report bharein.</p>
        </div></td></tr>
      <?php endif; ?>
      </tbody>
      <?php if ($dayRows): ?>
      <tfoot><tr>
        <th colspan="<?= $seeAll ? 2 : 2 ?>">Total</th>
        <?php if ($seeAll): ?><th></th><?php endif; ?>
        <th style="text-align:right"><?= number_format($dayTotals['calls']) ?></th>
        <th style="text-align:right"><?= number_format($dayTotals['incoming']) ?></th>
        <th style="text-align:right"><?= number_format($dayTotals['outgoing']) ?></th>
        <th style="text-align:right"><?= e(seconds_to_talktime($dayTotals['talk'])) ?></th>
        <th style="text-align:right"><?= number_format($dayTotals['prospect']) ?></th>
        <th style="text-align:right"><?= number_format($dayTotals['completed']) ?></th>
        <th></th>
      </tr></tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php if ($seeAll): ?>
<!-- User-wise -->
<div class="card mt-3">
  <div class="card-head">
    <div><div class="card-title"><?= icon('users', 17) ?> User-wise summary</div>
      <div class="card-sub"><?= e(fmt_date($from)) ?> → <?= e(fmt_date($to)) ?></div></div>
    <div class="card-actions"><span class="badge indigo"><?= count($teamRows) ?> users</span></div>
  </div>
  <div class="table-wrap">
    <table class="data table-compact">
      <thead><tr><th style="width:38px">#</th><th>User</th><th style="text-align:right">Total Calls</th><th style="text-align:right">Talk time</th><th style="text-align:right">Prospect</th><th style="text-align:right">Completed</th></tr></thead>
      <tbody>
      <?php foreach ($teamRows as $i => $t): ?>
        <tr style="cursor:pointer" onclick="location.href='<?= e(url('reports', ['tab' => 'status', 'user' => (int)$t['id'], 'from' => $from, 'to' => $to])) ?>'" class="<?= (int)$t['id'] === $targetUser ? 'active-row' : '' ?>">
          <td class="num"><?= $i + 1 ?></td>
          <td>
            <div class="user-cell">
              <span class="avatar avatar-xs" style="background: <?= e(avatar_color((string)$t['username'])) ?>"><?= e(initials((string)$t['username'])) ?></span>
              <span class="user-cell-meta"><span class="user-cell-name"><?= e($t['username']) ?></span><span class="user-cell-sub"><?= e($t['role']) ?></span></span>
            </div>
          </td>
          <td style="text-align:right"><b><?= number_format((int)$t['calls']) ?></b></td>
          <td style="text-align:right" class="mono"><?= e(seconds_to_talktime((int)$t['talk'])) ?></td>
          <td style="text-align:right"><?= number_format((int)$t['prospect']) ?></td>
          <td style="text-align:right"><?= number_format((int)$t['completed']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php else: /* ================= EOD TAB ================= */ ?>

<div class="grid grid-3 mb-3">
  <div class="card">
    <div class="card-head"><div><div class="card-title"><?= icon('file', 17) ?> Aaj ki EOD report</div>
      <div class="card-sub"><?= e(fmt_date(today())) ?> · <?= $myEod ? 'submit ho chuki' : 'abhi baaki' ?></div></div></div>
    <div class="card-body">
      <?php if (!eod_gate_enabled()): ?>
        <div class="notice"><?= icon('shield', 14) ?><span>EOD gate Settings se OFF hai — OUT ke liye report zaroori nahi.</span></div>
      <?php endif; ?>
      <form method="post" class="stack" style="gap:12px">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_eod">
        <div class="form-grid" style="gap:11px">
          <div class="field"><label class="label">Naye clients bane</label>
            <input class="input" type="number" name="clients_new" min="0" value="<?= (int)($myEod['clients_new'] ?? 0) ?>"></div>
          <div class="field"><label class="label">Status updates</label>
            <input class="input" type="number" name="clients_updated" min="0" value="<?= (int)($myEod['clients_updated'] ?? 0) ?>"></div>
        </div>
        <div class="field"><label class="label">Status + Requirement <span class="req">*</span></label>
          <textarea class="textarea" name="requirement" rows="4" placeholder="jaise: 3 clients Warm ho gaye (Shah Textiles — demo chahiye), 1 Hot (Kapoor Steel — quotation bhejna hai)…" required><?= e((string)($myEod['requirement'] ?? '')) ?></textarea></div>
        <div class="field"><label class="label">Notes (optional)</label>
          <input class="input" name="notes" value="<?= e((string)($myEod['notes'] ?? '')) ?>" placeholder="Koi dikkat / follow-up"></div>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 16) ?> <?= $myEod ? 'Update' : 'Submit' ?> EOD report</button>
      </form>
    </div>
  </div>

  <div class="card" style="grid-column: span 2">
    <div class="card-head">
      <div><div class="card-title"><?= icon('file', 17) ?> Submitted reports</div>
        <div class="card-sub"><?= e(fmt_date($from)) ?> → <?= e(fmt_date($to)) ?> · <?= count($eodRows) ?> reports</div></div>
      <div class="card-actions"><span class="badge indigo"><?= count($eodRows) ?></span></div>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Date</th><?php if ($seeAll): ?><th>User</th><?php endif; ?><th>New</th><th>Updates</th><th>Status / Requirement</th></tr></thead>
        <tbody>
        <?php foreach ($eodRows as $r): ?>
          <tr>
            <td class="nowrap" style="font-weight:600"><?= e(fmt_date($r['report_date'])) ?></td>
            <?php if ($seeAll): ?><td class="nowrap"><?= e($r['username'] ?: '—') ?></td><?php endif; ?>
            <td><span class="badge green"><?= (int)$r['clients_new'] ?></span></td>
            <td><span class="badge indigo"><?= (int)$r['clients_updated'] ?></span></td>
            <td class="text-sm"><?= nl2br(e(mb_strimwidth((string)$r['requirement'], 0, 220, '…'))) ?>
              <?php if ($r['notes']): ?><div class="text-xs text-muted">Note: <?= e($r['notes']) ?></div><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$eodRows): ?>
          <tr><td colspan="<?= $seeAll ? 5 : 4 ?>"><div class="empty-state" style="padding:24px"><div class="es-icon"><?= icon('file', 22) ?></div><h4>Koi report nahi</h4><p>OUT mark karte waqt report khud submit hoti hai.</p></div></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php';
?>

<?php
/**
 * Attendance — IN/OUT rules + Admin edit + special permission
 * ------------------------------------------------------------
 *  IN  : 12:00 AM – 10:00 AM  => green | 10:00 AM ke baad => red (late)
 *  OUT : 6:30 PM – 11:59 PM   => green | usse pehle        => red (early)
 *  OUT sirf IN ke baad · ek date me ek hi entry · Admin edit kar sakta hai
 */
if (!defined('CRM_APP')) { exit; }
ensure_attendance_v2();
$me = current_user();
$eodToday = null;
$eodNeeded = false;
sync_auto_leave();

$isAdminUser = is_admin();
$canAttEdit  = can('attendance.edit_others');   // manual entry + edit button/modal
$canAttPerm  = can('attendance.permissions');   // timing permission section
$canViewAll  = can('attendance.view_all') || (function_exists('rp_can_view_team_scope') && rp_can_view_team_scope());   // v2.3: TL + admin-power
$canManage   = $canViewAll;

$attStatuses = ['Present', 'Absent', 'Leave', 'Half Day'];
$onlyAdminLeave = setting('rp_only_admin_leave', '1') === '1';

/** Us user + date ki row (ek hi entry per date) */
$attRow = function (int $userId, string $date): ?array {
    $stmt = db()->prepare("SELECT * FROM attendance WHERE user_id = ? AND att_date = ? LIMIT 1");
    $stmt->execute([$userId, $date]);
    $row = $stmt->fetch();
    return $row ?: null;
};

/* =========================================================
   ACTIONS
   ========================================================= */
if (is_post()) {
    $action = post_str('action');

    /* ---------- 0. EOD report + OUT (ek saath) ---------- */
    if ($action === 'eod_and_out') {
        $userId = post_int('user_id') ?: (int)$me['id'];
        if (!$isAdminUser) $userId = (int)$me['id'];
        if (!find_user($userId) || !can_add_attendance_for($userId)) {
            flash('error', 'Aap is user ki attendance mark nahi kar sakte.');
            redirect('attendance');
        }
        $requirement = mb_substr(post_str('requirement'), 0, 2000);
        if (mb_strlen($requirement) < 5) {
            flash('error', 'EOD report me status + requirement likhna zaroori hai (kam se kam 5 characters).');
            redirect('attendance', ['user' => $userId, 'eod' => 1]);
        }
        $date = today();
        $row  = $attRow($userId, $date);
        if (!$row || (string)$row['in_time'] === '') {
            flash('error', 'Pehle IN mark karein — OUT sirf IN ke baad hi lag sakta hai.');
            redirect('attendance', ['user' => $userId]);
        }
        if ((string)$row['out_time'] !== '') {
            flash('error', 'Aaj ka OUT pehle se mark hai — ' . fmt_time($row['out_time']) . '.');
            redirect('attendance', ['user' => $userId]);
        }
        eod_save($userId, [
            'clients_new' => post_int('clients_new'),
            'clients_updated' => post_int('clients_updated'),
            'calls_total' => 0,
            'requirement' => $requirement,
            'notes' => mb_substr(post_str('notes'), 0, 1000),
        ]);
        $time = date('H:i');
        $cut  = att_effective($userId, $date);
        $permNote = ($cut['source'] !== 'default')
            ? trim($cut['label'] . ' · IN ' . fmt_time($cut['in']) . ' tak / OUT ' . fmt_time($cut['out']) . ' ke baad')
            : '';
        $tone = att_tone_out($time, $cut['out']);
        db()->prepare("UPDATE attendance SET out_time = ?, out_cutoff = ?, perm_note = ?, status = 'Present',
                note = ?, out_by = ?, out_ip = ?, updated_at = ? WHERE id = ?")
            ->execute([$time, $cut['out'], $permNote ?: (string)($row['perm_note'] ?? ''),
                mb_substr(post_str('note'), 0, 250) ?: (string)$row['note'],
                (int)$me['id'], client_ip(), now(), $row['id']]);
        audit_log('attendance_out', 'user=' . $userId . ' time=' . $time . ' tone=' . $tone . ' eod=1');
        flash('success', 'EOD report submit ho gayi · OUT mark ho gaya — ' . fmt_time($time) . ' · ' . ($tone === 'green'
            ? 'ON TIME (office timing ke baad)'
            : 'EARLY OUT — expected ' . fmt_time($cut['out']) . ' ke baad'));
        redirect('attendance', ['user' => $userId]);
    }

    /* ---------- 1. IN / OUT mark (aaj) ---------- */
    if ($action === 'mark_attendance') {
        $userId = post_int('user_id') ?: (int)$me['id'];
        $mark   = strtoupper(post_str('mark'));
        $note   = mb_substr(post_str('note'), 0, 250);
        $date   = today();

        if (!$isAdminUser) {
            $userId = (int)$me['id'];   // apni hi
        }
        if (!in_array($mark, ['IN', 'OUT'], true)) {
            flash('error', 'IN ya OUT select karein.');
            redirect('attendance', ['user' => $userId]);
        }
        if (!find_user($userId)) {
            flash('error', 'User nahi mila.');
            redirect('attendance');
        }
        if (!can_add_attendance_for($userId)) {
            flash('error', !att_self_mark_enabled()
                ? 'Attendance mark karna abhi Admin ke paas hai — apni IN/OUT ke liye admin se kehein.'
                : 'Aap sirf apni attendance mark kar sakte hain.');
            redirect('attendance');
        }

        $time = date('H:i');
        $row  = $attRow($userId, $date);
        $cut  = att_effective($userId, $date);
        $permNote = ($cut['source'] !== 'default')
            ? trim($cut['label'] . ' · IN ' . fmt_time($cut['in']) . ' tak / OUT ' . fmt_time($cut['out']) . ' ke baad')
            : '';

        if ($mark === 'IN') {
            if ($row && (string)$row['in_time'] !== '') {
                flash('error', 'Aaj ka IN pehle se mark hai — ' . fmt_time($row['in_time']) . '. Ek date me ek hi IN hota hai.');
                redirect('attendance', ['user' => $userId]);
            }
            $tone = att_tone_in($time, $cut['in']);
            if ($row) {
                // auto-marked (Absent/Leave) note ko clean karo; manual note rakh lo
                $oldNote = (string)$row['note'];
                $isAutoNote = str_starts_with($oldNote, 'Auto marked');
                $keepNote = $isAutoNote ? '' : $oldNote;
                db()->prepare("UPDATE attendance SET in_time = ?, in_cutoff = ?, perm_note = ?, status = 'Present',
                        note = ?, leave_reason = '', in_by = ?, in_ip = ?, updated_at = ? WHERE id = ?")
                    ->execute([$time, $cut['in'], $permNote, $note !== '' ? $note : $keepNote,
                        (int)$me['id'], client_ip(), now(), $row['id']]);
            } else {
                db()->prepare("INSERT INTO attendance
                        (user_id, att_date, day_name, in_time, out_time, in_cutoff, out_cutoff, perm_note, in_by, out_by, in_ip, out_ip, status, note, created_at, updated_at)
                        VALUES (?,?,?,?,NULL,?,NULL,?,?,0,?,'','Present',?,?,?)")
                    ->execute([$userId, $date, date('D'), $time, $cut['in'], $permNote,
                        (int)$me['id'], client_ip(), $note, now(), now()]);
            }
            audit_log('attendance_in', 'user=' . $userId . ' time=' . $time . ' tone=' . $tone . ' cutoff=' . $cut['in']);
            flash('success', 'IN mark ho gaya — ' . fmt_time($time) . ' · ' . ($tone === 'green'
                ? 'ON TIME (allowed till ' . fmt_time($cut['in']) . ')'
                : 'LATE — allowed time ' . fmt_time($cut['in']) . ' tha'));
            redirect('attendance', ['user' => $userId]);
        }

        /* OUT */
        if (!$row || (string)$row['in_time'] === '') {
            // Sabse important rule: bina IN ke OUT nahi
            flash('error', 'Pehle IN mark karein — OUT sirf IN ke baad hi lag sakta hai. Aaj ka IN abhi mark nahi hua hai.');
            redirect('attendance', ['user' => $userId]);
        }
        if (eod_gate_enabled() && $userId === (int)$me['id'] && !eod_report_today($userId)) {
            flash('error', 'OUT se pehle aaj ki EOD report submit karein — kitne clients bane aur status + requirement.');
            redirect('attendance', ['user' => $userId, 'eod' => 1]);
        }
        if ((string)$row['out_time'] !== '') {
            flash('error', 'Aaj ka OUT pehle se mark hai — ' . fmt_time($row['out_time']) . '.');
            redirect('attendance', ['user' => $userId]);
        }
        $tone = att_tone_out($time, $cut['out']);
        $permNoteOut = $permNote !== '' ? $permNote : (string)($row['perm_note'] ?? '');
        db()->prepare("UPDATE attendance SET out_time = ?, out_cutoff = ?, perm_note = ?, status = 'Present',
                note = ?, out_by = ?, out_ip = ?, updated_at = ? WHERE id = ?")
            ->execute([$time, $cut['out'], $permNoteOut, $note !== '' ? $note : (string)$row['note'],
                (int)$me['id'], client_ip(), now(), $row['id']]);
        audit_log('attendance_out', 'user=' . $userId . ' time=' . $time . ' tone=' . $tone . ' cutoff=' . $cut['out']);
        flash('success', 'OUT mark ho gaya — ' . fmt_time($time) . ' · ' . ($tone === 'green'
            ? 'ON TIME (office timing ke baad)'
            : 'EARLY OUT — expected ' . fmt_time($cut['out']) . ' ke baad'));
        redirect('attendance', ['user' => $userId]);
    }

    /* ---------- 2. Admin: edit / manual entry ---------- */
    if ($action === 'att_save') {
        if (!can_edit_attendance()) {
            deny_access('Attendance edit ki permission aapke paas nahi hai.');
        }
        $id     = post_int('id');
        $userId = post_int('user_id');
        $date   = safe_date(post_str('date')) ?? '';
        $inRaw  = post_str('in_time');
        $outRaw = post_str('out_time');
        $status = post_str('status');
        $note   = mb_substr(post_str('note'), 0, 250);
        $leaveReason = mb_substr(trim(post_str('leave_reason')), 0, 250);
        $back   = ['user' => $userId];

        if (!find_user($userId)) {
            flash('error', 'User nahi mila.');
            redirect('attendance');
        }
        if ($date === '' || $date > today()) {
            flash('error', 'Date valid honi chahiye — future date ki attendance nahi lag sakti.');
            redirect('attendance', $back);
        }
        $editDays = (int)setting('rp_leave_edit_days', '31');
        if ($editDays > 0 && $date < date('Y-m-d', strtotime('-' . $editDays . ' days'))) {
            flash('error', 'Sirf pichhle ' . $editDays . ' din tak ki attendance edit ho sakti hai (Settings → Attendance).');
            redirect('attendance', $back);
        }
        if (!in_array($status, $attStatuses, true)) {
            $status = 'Present';
        }

        $inTime  = $inRaw  === '' ? null : att_norm_hhmm($inRaw);
        $outTime = $outRaw === '' ? null : att_norm_hhmm($outRaw);
        if ($inRaw !== '' && $inTime === null) {
            flash('error', 'IN time sahi nahi hai (HH:MM me likhein).');
            redirect('attendance', $back);
        }
        if ($outRaw !== '' && $outTime === null) {
            flash('error', 'OUT time sahi nahi hai (HH:MM me likhein).');
            redirect('attendance', $back);
        }
        if ($outTime !== null && $inTime === null) {
            flash('error', 'OUT ke liye IN zaroori hai — pehle IN time bharein.');
            redirect('attendance', $back);
        }
        // LEAVE — sirf Admin; Leave me timing KABHI nahi lagti (times clear)
        if ($status === 'Leave') {
            if ($onlyAdminLeave && !$isAdminUser) {
                flash('error', 'Leave sirf Admin mark kar sakta hai.');
                redirect('attendance', $back);
            }
            $inTime = null; $outTime = null;
            $inRaw = ''; $outRaw = '';
            if ($leaveReason === '') {
                flash('error', 'Leave mark karne ke liye vajah (reason) likhna zaroori hai.');
                redirect('attendance', $back);
            }
            $note = $leaveReason;
        } elseif ($status === 'Absent' && setting('rp_absent_rule', '1') === '1') {
            // Admin kisi bhi din ko Absent kar de to timing bhi hat jati hai
            $leaveReason = '';
            $inTime = null; $outTime = null;
        } else {
            $leaveReason = '';
            // Times ho to status Present hi rahega (Half Day chhod ke)
            if ($inTime !== null && in_array($status, ['Absent'], true)) $status = 'Present';
        }

        $existing = $attRow($userId, $date);
        if ($existing && $id && (int)$existing['id'] !== $id) {
            flash('error', 'Is date ki attendance pehle se hai — ek date me ek hi entry hoti hai.');
            redirect('attendance', $back);
        }
        $targetId = $existing ? (int)$existing['id'] : $id;
        if (!$targetId) {
            $targetId = 0;
        }

        $cut    = att_effective($userId, $date);
        $inCut  = $inTime !== null ? $cut['in'] : null;
        $outCut = $outTime !== null ? $cut['out'] : null;
        $label  = (find_user($userId)['username'] ?? 'User') . ' · ' . date('d M Y', strtotime($date));

        try {
            if ($existing) {
                $changes = [];
                diff_field($changes, 'IN', $existing['in_time'] ? fmt_time($existing['in_time']) : '—', $inTime ? fmt_time($inTime) : '—');
                diff_field($changes, 'OUT', $existing['out_time'] ? fmt_time($existing['out_time']) : '—', $outTime ? fmt_time($outTime) : '—');
                diff_field($changes, 'Status', $existing['status'], $status);
                diff_field($changes, 'Note', $existing['note'], $note);

                db()->prepare("UPDATE attendance SET in_time = ?, out_time = ?, in_cutoff = ?, out_cutoff = ?,
                        status = ?, note = ?, leave_reason = ?, marked_by = ?, updated_at = ? WHERE id = ?")
                    ->execute([$inTime, $outTime, $inCut, $outCut, $status, $note, $leaveReason, (int)$me['id'], now(), $existing['id']]);
                if ($changes) {
                    log_edits('attendance', (int)$existing['id'], $label, $changes, null);
                }
                audit_log('attendance_edited', 'row=' . $existing['id'] . ' user=' . $userId . ' date=' . $date);
                flash('success', 'Attendance update ho gayi — ' . date('d M Y', strtotime($date)) . '.');
            } else {
                db()->prepare("INSERT INTO attendance
                        (user_id, att_date, day_name, in_time, out_time, in_cutoff, out_cutoff, perm_note, in_by, out_by, in_ip, out_ip, status, note, leave_reason, marked_by, created_at, updated_at)
                        VALUES (?,?,?,?,?,?,?,'',?,?,'','',?,?,?,?,?,?)")
                    ->execute([$userId, $date, date('D', strtotime($date)), $inTime, $outTime, $inCut, $outCut,
                        (int)$me['id'], (int)$me['id'], $status, $note, $leaveReason, (int)$me['id'], now(), now()]);
                $newId = (int)db()->lastInsertId();
                log_edits('attendance', $newId, $label, [
                    ['field' => 'Manual entry', 'old' => '—', 'new' => ($inTime ? 'IN ' . fmt_time($inTime) : 'IN —') . ' · ' . ($outTime ? 'OUT ' . fmt_time($outTime) : 'OUT —') . ' · ' . $status],
                ], null);
                audit_log('attendance_added_manual', 'row=' . $newId . ' user=' . $userId . ' date=' . $date);
                flash('success', 'Attendance entry ban gayi — ' . date('d M Y', strtotime($date)) . '.');
            }
        } catch (Throwable $e) {
            flash('error', 'Save nahi ho paya. Ek date me ek hi entry allowed hai.');
        }
        redirect('attendance', $back);
    }

    /* ---------- 3. Admin: date-wise special permission ---------- */
    if ($action === 'perm_date_add') {
        if (!can('attendance.permissions')) { deny_access('Timing permission dene ki permission aapke paas nahi hai.'); }
        $userId = post_int('user_id');
        $from   = safe_date(post_str('from_date')) ?? '';
        $to     = safe_date(post_str('to_date')) ?? '';
        $inCut  = att_norm_hhmm(post_str('in_cutoff'));
        $outCut = att_norm_hhmm(post_str('out_cutoff'));
        $reason = mb_substr(post_str('reason'), 0, 190);
        $back   = ['user' => $userId];

        if (!find_user($userId)) {
            flash('error', 'User nahi mila.');
            redirect('attendance');
        }
        if ($from === '' || $to === '' || $to < $from) {
            flash('error', 'Date range sahi nahi hai (From ≤ To).');
            redirect('attendance', $back);
        }
        if ((strtotime($to) - strtotime($from)) > 366 * 86400) {
            flash('error', 'Permission 1 saal se lambi nahi ho sakti.');
            redirect('attendance', $back);
        }
        if ($inCut === null && $outCut === null) {
            flash('error', 'Kam se kam ek timing dein — IN kab tak ya OUT kab se.');
            redirect('attendance', $back);
        }
        if ($inCut !== null && $outCut !== null && att_minutes($inCut) >= att_minutes($outCut)) {
            flash('error', 'IN time OUT time se pehle hona chahiye.');
            redirect('attendance', $back);
        }
        db()->prepare("INSERT INTO attendance_permissions (user_id, from_date, to_date, in_cutoff, out_cutoff, reason, created_by, created_at)
                VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$userId, $from, $to, $inCut ?? '', $outCut ?? '', $reason, (int)$me['id'], now()]);
        audit_log('attendance_permission_added', 'user=' . $userId . ' ' . $from . '~' . $to . ' in=' . ($inCut ?? '-') . ' out=' . ($outCut ?? '-'));
        flash('success', 'Special permission di gayi — ' . date('d M', strtotime($from)) . ' se ' . date('d M Y', strtotime($to)) . ' tak.');
        redirect('attendance', $back);
    }

    if ($action === 'perm_date_del') {
        if (!can('attendance.permissions')) { deny_access('Timing permission hatane ki permission aapke paas nahi hai.'); }
        $permId = post_int('perm_id');
        $userId = post_int('user_id');
        try {
            $stmt = db()->prepare("SELECT * FROM attendance_permissions WHERE id = ? LIMIT 1");
            $stmt->execute([$permId]);
            $perm = $stmt->fetch();
            if ($perm) {
                db()->prepare("DELETE FROM attendance_permissions WHERE id = ?")->execute([$permId]);
                audit_log('attendance_permission_removed', 'id=' . $permId . ' user=' . (int)$perm['user_id'] . ' ' . $perm['from_date'] . '~' . $perm['to_date']);
                flash('success', 'Permission hata di gayi.');
                redirect('attendance', ['user' => (int)$perm['user_id']]);
            }
        } catch (Throwable $e) {
            // ignore
        }
        flash('error', 'Permission nahi mili.');
        redirect('attendance', ['user' => $userId]);
    }

    /* ---------- 4. Admin: user ki default custom timing ---------- */
    if ($action === 'perm_user_save') {
        if (!can('attendance.permissions')) { deny_access('Timing permission dene ki permission aapke paas nahi hai.'); }
        $userId = post_int('user_id');
        $inCut  = att_norm_hhmm(post_str('in_cutoff'));
        $outCut = att_norm_hhmm(post_str('out_cutoff'));
        $note   = mb_substr(post_str('note'), 0, 190);
        $until  = safe_date(post_str('until')) ?? '';
        $back   = ['user' => $userId];

        if (!find_user($userId)) {
            flash('error', 'User nahi mila.');
            redirect('attendance');
        }
        if ($inCut !== null && $outCut !== null && att_minutes($inCut) >= att_minutes($outCut)) {
            flash('error', 'IN time OUT time se pehle hona chahiye.');
            redirect('attendance', $back);
        }
        $selfMode = post_str('self_mark');
        if (!in_array($selfMode, ['', '1', '0'], true)) $selfMode = '';

        if ($inCut === null && $outCut === null) {
            // reset — office default wapas (self-mark choice bani rahegi)
            db()->prepare("UPDATE users SET att_in_cutoff = NULL, att_out_cutoff = NULL, att_perm_note = '', att_perm_until = NULL, att_self_mark = ? WHERE id = ?")
                ->execute([$selfMode, $userId]);
            audit_log('attendance_permission_reset', 'user=' . $userId . ' self=' . ($selfMode === '' ? 'default' : $selfMode));
            flash('success', 'Custom timing hata di — ab office default timing lagegi.');
            redirect('attendance', $back);
        }
        db()->prepare("UPDATE users SET att_in_cutoff = ?, att_out_cutoff = ?, att_perm_note = ?, att_perm_until = ?, att_self_mark = ? WHERE id = ?")
            ->execute([$inCut, $outCut, $note, $until !== '' ? $until : null, $selfMode, $userId]);
        audit_log('attendance_permission_saved', 'user=' . $userId . ' in=' . ($inCut ?? '-') . ' out=' . ($outCut ?? '-') . ' until=' . ($until ?: 'always'));
        flash('success', 'Custom timing save ho gayi — ab is user par ye timing lagegi.');
        redirect('attendance', $back);
    }
}

/* =========================================================
   Data isolation
   ========================================================= */
$viewId = (int)q('user', '0');
// v2.4 PDF scope: HR poora office view, Team Leader sirf apni team, Member sirf khud
$attScopeIds = function_exists('rp_view_scope_ids') ? rp_view_scope_ids('attendance.view_all') : [];
if ($attScopeIds && $viewId && !in_array($viewId, $attScopeIds, true)) {
    deny_access('Doosre user ki attendance dekhne ki permission aapke paas nahi hai.');
}
if (!$canViewAll && !$viewId) {
    $viewId = (int)$me['id'];
} elseif (!$canViewAll && $attScopeIds && !in_array($viewId, $attScopeIds, true)) {
    $viewId = (int)$me['id'];
}

/* =========================================================
   DETAIL VIEW
   ========================================================= */
if ($viewId) {
    $profile = find_user($viewId);
    if (!$profile) {
        flash('error', 'User nahi mila.');
        redirect('attendance');
    }
    $canSee  = $canManage || (int)$me['id'] === $viewId;
    $canMark = can_add_attendance_for($viewId);

    $stmt = db()->prepare("SELECT * FROM attendance WHERE user_id = ? ORDER BY att_date DESC LIMIT 60");
    $stmt->execute([$viewId]);
    $rows = $stmt->fetchAll();

    $summary = attendance_summary($viewId);
    $lateCount = 0;
    $earlyCount = 0;
    foreach ($rows as $r) {
        if (att_is_late($r)) $lateCount++;
        if (att_is_early_out($r)) $earlyCount++;
    }

    $todayRow = $attRow($viewId, today());
    $inDone   = $todayRow && (string)$todayRow['in_time'] !== '';
    $outDone  = $todayRow && (string)$todayRow['out_time'] !== '';
    $cutToday = att_effective($viewId, today());
    $eodToday = eod_report_today($viewId);
    $eodNeeded = eod_gate_enabled() && $viewId === (int)$me['id'] && !$eodToday;
    $perms    = $canAttPerm ? att_permissions_for($viewId) : [];

    $clientsCount = user_clients_count($viewId);
    $totalColl = collection_total($viewId);
    $isOnline = in_array($viewId, active_user_ids(5), true);

    $pageTitle = 'Attendance · ' . $profile['username'];
    $activePage = 'attendance';
    require __DIR__ . '/../partials/header.php';
    ?>

    <div class="page-head">
      <div>
        <a class="link-more text-muted" href="<?= e($canViewAll ? url('attendance') : url('dashboard')) ?>"><?= icon('arrow-left', 14) ?> <?= $canViewAll ? 'Attendance overview' : 'Dashboard' ?></a>
        <h1 style="margin-top:6px"><?= e($profile['username']) ?> · Attendance</h1>
        <p class="sub">Ek date me ek entry · IN 10:00 AM tak green · OUT 6:30 PM ke baad green</p>
      </div>
      <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('users', ['id' => $viewId])) ?>"><?= icon('user', 15) ?> Profile</a>
        <?php if ((int)$me['id'] !== $viewId): ?>
          <a class="btn btn-soft" href="<?= e(url('chats', ['user' => $viewId])) ?>"><?= icon('chat', 15) ?> Chat</a>
        <?php endif; ?>
        <?php if ($canAttEdit): ?>
          <button class="btn btn-primary" type="button" data-modal-open="attAdminModal"><?= icon('plus', 15) ?> Manual entry</button>
        <?php endif; ?>
      </div>
    </div>

    <div class="profile-hero mb-3">
      <div class="profile-cover" style="height:88px"></div>
      <div class="profile-body">
        <div class="profile-avatar-row">
          <span class="avatar avatar-lg" style="background: <?= e(avatar_color($profile['username'])) ?>"><?= e(initials($profile['username'])) ?></span>
          <div class="profile-head-info">
            <div class="profile-name" style="font-size:18px"><?= e($profile['username']) ?></div>
            <div class="profile-sub">
              <?= icon('phone', 12) ?> <?= e($profile['mobile']) ?>
              <span class="dot-sep">·</span>
              <?= icon('mail', 12) ?> <?= e($profile['email']) ?>
              <span class="dot-sep">·</span>
              <span class="presence-state <?= $isOnline ? 'online' : 'offline' ?>"><span class="att-dot <?= $isOnline ? 'green' : '' ?>" style="<?= $isOnline ? '' : 'background:#cbd5e1' ?>"></span><?= $isOnline ? 'Online' : 'Offline' ?></span>
            </div>
          </div>
          <div class="profile-actions">
            <div class="mini-stat"><span>User Clients</span><strong><?= number_format($clientsCount) ?></strong></div>
            <div class="mini-stat"><span>Total Collection</span><strong><?= e(short_money($totalColl)) ?></strong></div>
          </div>
        </div>
      </div>
    </div>

    <div class="split-grid">
      <div class="stack">

        <!-- ================= Today / Mark attendance ================= -->
        <div class="card" id="mark">
          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('attendance', 17) ?> Aaj ki Attendance</div>
              <div class="card-sub"><?= e(date('l, d M Y')) ?> · system time auto-lock (<?= e(date('h:i A')) ?>)</div>
            </div>
            <span class="badge <?= $inDone ? (att_row_tone_in($todayRow) === 'green' ? 'green' : 'red') : 'indigo' ?>">
              <?= $inDone ? ($outDone ? 'Complete' : 'IN done') : 'IN pending' ?>
            </span>
          </div>
          <div class="card-body">

            <div class="att-slots">
              <div class="att-slot <?= $inDone ? 'is-' . att_row_tone_in($todayRow) : 'is-empty' ?>">
                <span class="att-slot-label"><?= icon('clock', 13) ?> IN</span>
                <span class="att-slot-time"><?= $inDone ? e(fmt_time($todayRow['in_time'])) : '—' ?></span>
                <span class="att-slot-note">
                  <?php if (!$inDone): ?>
                    Allowed till <?= e(fmt_time($cutToday['in'])) ?>
                  <?php elseif (att_is_late($todayRow)): ?>
                    Late (allowed <?= e(fmt_time($todayRow['in_cutoff'] ?: $cutToday['in'])) ?>)
                  <?php else: ?>
                    On time
                  <?php endif; ?>
                </span>
              </div>
              <div class="att-slot <?= $outDone ? 'is-' . att_row_tone_out($todayRow) : 'is-empty' ?>">
                <span class="att-slot-label"><?= icon('logout', 13) ?> OUT</span>
                <span class="att-slot-time"><?= $outDone ? e(fmt_time($todayRow['out_time'])) : '—' ?></span>
                <span class="att-slot-note">
                  <?php if (!$outDone): ?>
                    Green from <?= e(fmt_time($cutToday['out'])) ?>
                  <?php elseif (att_is_early_out($todayRow)): ?>
                    Early (expected <?= e(fmt_time($todayRow['out_cutoff'] ?: $cutToday['out'])) ?>)
                  <?php else: ?>
                    On time
                  <?php endif; ?>
                </span>
              </div>
              <div class="att-slot is-neutral">
                <span class="att-slot-label"><?= icon('trending', 13) ?> Hours</span>
                <span class="att-slot-time"><?= $inDone && $outDone ? e(att_duration_label($todayRow['in_time'], $todayRow['out_time'])) : '—' ?></span>
                <span class="att-slot-note"><?= $inDone && $outDone ? 'Aaj ka total' : 'IN + OUT ke baad' ?></span>
              </div>
            </div>

            <?php if ($cutToday['source'] !== 'default'): ?>
              <div class="notice" style="margin-top:14px">
                <?= icon('shield', 15) ?>
                <span><b><?= e($cutToday['label']) ?></b> lagu hai — IN <?= e(fmt_time($cutToday['in'])) ?> tak, OUT <?= e(fmt_time($cutToday['out'])) ?> ke baad.
                <?php if ($cutToday['note'] !== ''): ?><span class="text-muted">(<?= e($cutToday['note']) ?>)</span><?php endif; ?></span>
              </div>
            <?php endif; ?>

            <?php if ($canMark): ?>
              <?php if (!$inDone): ?>
                <form method="post" class="att-cta-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="mark_attendance">
                  <input type="hidden" name="user_id" value="<?= $viewId ?>">
                  <input type="hidden" name="mark" value="IN">
                  <input class="input" name="note" maxlength="250" placeholder="Note (optional) — jaise 'client visit'">
                  <button class="btn btn-primary att-cta" type="submit"><?= icon('check', 17) ?> IN mark karein</button>
                </form>
                <div class="att-hint">
                  <?= icon('lock', 13) ?>
                  <span>OUT ka button IN hone ke baad khulega. <?= e(fmt_time($cutToday['in'])) ?> ke baad IN karne par entry <b>red (late)</b> dikhegi.</span>
                </div>
              <?php elseif (!$outDone): ?>
                <div class="att-done-strip">
                  <?= icon('check', 15) ?>
                  <span>IN ho gaya <b><?= e(fmt_time($todayRow['in_time'])) ?></b> <?= att_is_late($todayRow) ? '· <b class="text-red">Late</b>' : '· on time' ?>. Ab din khatam hone par OUT mark karein.</span>
                </div>
                <?php if ($eodNeeded): ?>
                  <div class="notice notice-warn" style="margin-bottom:10px">
                    <?= icon('file', 15) ?>
                    <span>OUT se pehle <b>aaj ki EOD report</b> deni hai — kitne clients bane + status/requirement. Report submit hote hi OUT lag jayega.</span>
                  </div>
                  <button class="btn btn-primary att-cta" type="button" data-modal-open="eodOutModal"><?= icon('logout', 17) ?> EOD report + OUT mark karein</button>
                <?php else: ?>
                <form method="post" class="att-cta-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="mark_attendance">
                  <input type="hidden" name="user_id" value="<?= $viewId ?>">
                  <input type="hidden" name="mark" value="OUT">
                  <input class="input" name="note" maxlength="250" placeholder="Note (optional)">
                  <button class="btn btn-primary att-cta" type="submit"><?= icon('logout', 17) ?> OUT mark karein</button>
                </form>
                <?php endif; ?>
                <div class="att-hint">
                  <?= icon('clock', 13) ?>
                  <span><?= e(fmt_time($cutToday['out'])) ?> se pehle OUT karne par <b>red (early)</b> dikhega — uske baad green.
                  <?php if ($eodToday): ?> Aaj ki EOD report submit ho chuki hai.<?php endif; ?></span>
                </div>
              <?php else: ?>
                <div class="att-done-strip is-green">
                  <?= icon('check', 15) ?>
                  <span>Aaj ki attendance <b>complete</b> hai — IN <?= e(fmt_time($todayRow['in_time'])) ?> · OUT <?= e(fmt_time($todayRow['out_time'])) ?> · <?= e(att_duration_label($todayRow['in_time'], $todayRow['out_time'])) ?>
                  <?php if (att_is_late($todayRow) || att_is_early_out($todayRow)): ?>
                    <span class="badge red" style="margin-left:6px"><?= att_is_late($todayRow) ? 'Late IN' : '' ?><?= att_is_late($todayRow) && att_is_early_out($todayRow) ? ' · ' : '' ?><?= att_is_early_out($todayRow) ? 'Early OUT' : '' ?></span>
                  <?php endif; ?>
                  </span>
                </div>
                <?php if ($canAttEdit): ?>
                  <div class="att-hint">
                    <?= icon('edit', 13) ?>
                    <span>Kuch galat hai? Table me <b>Edit</b> se time / status badal sakte hain.</span>
                  </div>
                <?php endif; ?>
              <?php endif; ?>
            <?php else: ?>
              <div class="att-hint">
                <?= icon('lock', 13) ?>
                <span>Attendance mark karna abhi Admin ke paas hai — apni IN/OUT ke liye admin se kehein.</span>
              </div>
            <?php endif; ?>

            <div class="divider"></div>
            <div class="row" style="gap:16px;flex-wrap:wrap">
              <span class="text-xs"><span class="att-dot green"></span> IN: 12:00 AM – <?= e(fmt_time(att_default_in_cutoff())) ?> · OUT: <?= e(fmt_time(att_default_out_cutoff())) ?> – 11:59 PM</span>
              <span class="text-xs"><span class="att-dot red"></span> Late IN / Early OUT</span>
            </div>
            <p class="text-xs text-muted mt-2">Ek date me ek hi entry hoti hai. OUT sirf IN ke baad lagta hai. <?= att_absent_autosync() ? 'Jis din IN/OUT dono na ho, us din ' . e(att_absent_after()) . ' ke baad auto <b>' . e(att_absent_status()) . '</b> lag jata hai.' : 'Auto absent mark abhi Admin ne band rakha hai.' ?></p>
          </div>
        </div>

        <!-- ================= Log ================= -->
        <div class="card">
          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('calendar', 17) ?> Attendance Log</div>
              <div class="card-sub"><?= count($rows) ?> recent entries · latest first<?= $canAttEdit ? ' · Edit permission hai' : '' ?></div>
            </div>
            <div class="card-actions"><span class="badge indigo"><?= e(date('F Y')) ?></span></div>
          </div>
          <div class="table-wrap">
            <table class="data">
              <thead>
                <tr>
                  <th>Date</th><th>Day</th><th>IN</th><th>OUT</th><th>Hours</th><th>Status</th><th>Note</th>
                  <?php if ($canAttEdit): ?><th style="text-align:right">Edit</th><?php endif; ?>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td class="nowrap fw-600"><?= e(fmt_date($r['att_date'])) ?></td>
                  <td class="text-muted"><?= e($r['day_name']) ?></td>
                  <td class="nowrap">
                    <span class="tone-<?= e(att_row_tone_in($r)) ?>"><?= e(fmt_time($r['in_time'])) ?></span>
                    <?php if (att_is_late($r)): ?><span class="att-mini red">Late</span><?php endif; ?>
                  </td>
                  <td class="nowrap">
                    <span class="tone-<?= e(att_row_tone_out($r)) ?>"><?= e(fmt_time($r['out_time'])) ?></span>
                    <?php if (att_is_early_out($r)): ?><span class="att-mini red">Early</span><?php endif; ?>
                  </td>
                  <td class="text-muted nowrap"><?= e(att_duration_label($r['in_time'], $r['out_time'])) ?></td>
                  <td><span class="badge <?= $r['status'] === 'Present' ? 'green' : ($r['status'] === 'Absent' ? 'red' : 'amber') ?>"><?= e($r['status']) ?></span>
                    <?php if ((string)($r['leave_reason'] ?? '') !== ''): ?><div class="text-xs text-muted"><?= e(mb_strimwidth((string)$r['leave_reason'], 0, 40, '…')) ?></div><?php endif; ?></td>
                  <td class="text-xs" style="max-width:200px"><?= e($r['note'] ?: '—') ?><?php if (!empty($r['perm_note'])): ?><div class="text-muted" style="font-size:10.5px"><?= icon('shield', 10) ?> <?= e($r['perm_note']) ?></div><?php endif; ?></td>
                  <?php if ($canAttEdit): ?>
                    <td style="text-align:right">
                      <button class="btn btn-soft btn-sm" type="button"
                        data-att-edit
                        data-id="<?= (int)$r['id'] ?>"
                        data-user="<?= $viewId ?>"
                        data-date="<?= e($r['att_date']) ?>"
                        data-in="<?= e((string)$r['in_time']) ?>"
                        data-out="<?= e((string)$r['out_time']) ?>"
                        data-status="<?= e($r['status']) ?>"
                        data-leave="<?= e((string)($r['leave_reason'] ?? '')) ?>"
                        data-note="<?= e($r['note']) ?>"><?= icon('edit', 13) ?> Edit</button>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              <?php if (!$rows): ?><tr><td colspan="<?= $canAttEdit ? 8 : 7 ?>"><div class="empty-state" style="padding:26px"><h4>Koi record nahi</h4><p>Pehli attendance mark karein.</p></div></td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="stack">
        <!-- ================= Summary ================= -->
        <div class="card">
          <div class="card-head"><div class="card-title"><?= icon('trending', 17) ?> Summary</div></div>
          <div class="card-body">
            <div class="stack" style="gap:14px">
              <div>
                <div class="row"><span class="badge green">Present</span><strong style="margin-left:auto"><?= (int)$summary['Present'] ?> days</strong></div>
                <div class="progress green mt-2"><span style="width: <?= $summary['Present'] ? min(100, round($summary['Present'] / max(1, array_sum($summary)) * 100)) : 0 ?>%"></span></div>
              </div>
              <div>
                <div class="row"><span class="badge red">Absent</span><strong style="margin-left:auto"><?= (int)$summary['Absent'] ?> days</strong></div>
                <div class="progress red mt-2"><span style="width: <?= $summary['Absent'] ? min(100, round($summary['Absent'] / max(1, array_sum($summary)) * 100)) : 0 ?>%"></span></div>
              </div>
              <div>
                <div class="row"><span class="badge amber">Leave</span><strong style="margin-left:auto"><?= (int)$summary['Leave'] ?> days</strong></div>
                <div class="progress amber mt-2"><span style="width: <?= $summary['Leave'] ? min(100, round($summary['Leave'] / max(1, array_sum($summary)) * 100)) : 0 ?>%"></span></div>
              </div>
            </div>
            <div class="divider"></div>
            <div class="detail-list">
              <div class="detail-row"><span class="dr-label">Late IN (recent)</span><span class="dr-value"><?= $lateCount ?> din</span></div>
              <div class="detail-row"><span class="dr-label">Early OUT (recent)</span><span class="dr-value"><?= $earlyCount ?> din</span></div>
              <div class="detail-row"><span class="dr-label">Total Days</span><span class="dr-value"><?= array_sum($summary) ?></span></div>
            </div>
          </div>
        </div>

        <!-- ================= Timing & Permission ================= -->
        <?php if ($canAttPerm): ?>
        <div class="card" id="permission">
          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('shield', 17) ?> Timing &amp; Permission</div>
              <div class="card-sub">Sirf Admin — is user ke rules badal sakte hain</div>
            </div>
            <span class="badge <?= $cutToday['source'] === 'default' ? '' : 'indigo' ?>"><?= e($cutToday['label']) ?></span>
          </div>
          <div class="card-body">
            <div class="detail-list">
              <div class="detail-row"><span class="dr-label">IN allowed till</span><span class="dr-value"><?= e(fmt_time($cutToday['in'])) ?></span></div>
              <div class="detail-row"><span class="dr-label">OUT green from</span><span class="dr-value"><?= e(fmt_time($cutToday['out'])) ?></span></div>
              <div class="detail-row"><span class="dr-label">Office default</span><span class="dr-value"><?= e(fmt_time(att_default_in_cutoff())) ?> / <?= e(fmt_time(att_default_out_cutoff())) ?></span></div>
              <div class="detail-row"><span class="dr-label">Self mark</span><span class="dr-value"><?= att_self_mode($viewId) === 'yes' ? 'Haan (custom)' : (att_self_mode($viewId) === 'no' ? 'Nahi (custom)' : 'Default — ' . (att_self_mark_enabled() ? 'ON' : 'OFF')) ?></span></div>
              <?php if ($cutToday['note'] !== ''): ?>
                <div class="detail-row"><span class="dr-label">Reason</span><span class="dr-value text-xs"><?= e($cutToday['note']) ?></span></div>
              <?php endif; ?>
            </div>

            <details class="att-details">
              <summary><?= icon('user', 14) ?> Is user ke liye permanent timing</summary>
              <form method="post" class="stack" style="gap:10px;margin-top:12px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="perm_user_save">
                <input type="hidden" name="user_id" value="<?= $viewId ?>">
                <div class="form-grid" style="gap:10px">
                  <div class="field">
                    <label class="label">IN allowed till</label>
                    <input class="input" type="time" name="in_cutoff" value="<?= e(att_norm_hhmm($profile['att_in_cutoff'] ?? null) ?? '') ?>">
                  </div>
                  <div class="field">
                    <label class="label">OUT green from</label>
                    <input class="input" type="time" name="out_cutoff" value="<?= e(att_norm_hhmm($profile['att_out_cutoff'] ?? null) ?? '') ?>">
                  </div>
                  <div class="field">
                    <label class="label">Valid till</label>
                    <input class="input" type="date" name="until" value="<?= e(substr((string)($profile['att_perm_until'] ?? ''), 0, 10)) ?>">
                    <span class="hint">Khaali = hamesha ke liye</span>
                  </div>
                  <div class="field">
                    <label class="label">Reason</label>
                    <input class="input" name="note" maxlength="190" value="<?= e((string)($profile['att_perm_note'] ?? '')) ?>" placeholder="jaise: night shift">
                  </div>
                  <div class="field full">
                    <label class="label">Apni attendance khud mark kar sakta hai?</label>
                    <select class="select" name="self_mark">
                      <option value="" <?= att_self_mode($viewId) === 'default' ? 'selected' : '' ?>>Default (Settings: <?= att_self_mark_enabled() ? 'ON' : 'OFF' ?>)</option>
                      <option value="1" <?= att_self_mode($viewId) === 'yes' ? 'selected' : '' ?>>Haan — khud IN/OUT laga sakta hai</option>
                      <option value="0" <?= att_self_mode($viewId) === 'no' ? 'selected' : '' ?>>Nahi — sirf Admin laga sakta hai</option>
                    </select>
                  </div>
                </div>
                <div class="row" style="gap:8px">
                  <button class="btn btn-primary btn-sm" type="submit"><?= icon('check', 14) ?> Save timing</button>
                  <button class="btn btn-ghost btn-sm" type="submit" name="in_cutoff" value="" onclick="return confirm('Custom timing hata kar office default lagana hai?')"><?= icon('refresh', 14) ?> Default par reset</button>
                </div>
                <span class="text-xs text-muted">Dono time khaali chhod kar Save karne par bhi default wapas aa jata hai.</span>
              </form>
            </details>

            <details class="att-details">
              <summary><?= icon('calendar', 14) ?> Date-wise special permission</summary>
              <form method="post" class="stack" style="gap:10px;margin-top:12px">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="perm_date_add">
                <input type="hidden" name="user_id" value="<?= $viewId ?>">
                <div class="form-grid" style="gap:10px">
                  <div class="field">
                    <label class="label">From date</label>
                    <input class="input" type="date" name="from_date" value="<?= e(today()) ?>" required>
                  </div>
                  <div class="field">
                    <label class="label">To date</label>
                    <input class="input" type="date" name="to_date" value="<?= e(today()) ?>" required>
                  </div>
                  <div class="field">
                    <label class="label">IN till</label>
                    <input class="input" type="time" name="in_cutoff">
                  </div>
                  <div class="field">
                    <label class="label">OUT from</label>
                    <input class="input" type="time" name="out_cutoff">
                  </div>
                  <div class="field full">
                    <label class="label">Reason</label>
                    <input class="input" name="reason" maxlength="190" placeholder="jaise: doctor appointment / late night delivery">
                  </div>
                </div>
                <button class="btn btn-primary btn-sm" type="submit"><?= icon('plus', 14) ?> Permission dein</button>
              </form>

              <?php if ($perms): ?>
                <div class="perm-list">
                  <?php foreach ($perms as $p):
                    $active = ($p['from_date'] <= today() && $p['to_date'] >= today());
                  ?>
                    <div class="perm-item <?= $active ? 'is-active' : '' ?>">
                      <div>
                        <strong><?= e(date('d M', strtotime($p['from_date']))) ?> – <?= e(date('d M Y', strtotime($p['to_date']))) ?></strong>
                        <div class="text-xs text-muted">
                          IN till <b><?= e($p['in_cutoff'] !== '' ? fmt_time($p['in_cutoff']) : '—') ?></b> ·
                          OUT from <b><?= e($p['out_cutoff'] !== '' ? fmt_time($p['out_cutoff']) : '—') ?></b>
                          <?= $p['reason'] !== '' ? ' · ' . e($p['reason']) : '' ?>
                        </div>
                      </div>
                      <form method="post" onsubmit="return confirm('Ye permission hata dein?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="perm_date_del">
                        <input type="hidden" name="perm_id" value="<?= (int)$p['id'] ?>">
                        <input type="hidden" name="user_id" value="<?= $viewId ?>">
                        <button class="icon-btn" type="submit" title="Remove"><?= icon('trash', 14) ?></button>
                      </form>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </details>

            <p class="text-xs text-muted mt-2">Permission ka asar naye IN/OUT par hota hai. Purani entries tabhi badalti hain jab aap unhe <b>Edit</b> karke save karein.</p>
          </div>
        </div>
        <?php else: ?>
        <div class="card" style="border-style:dashed;background:var(--surface-2)">
          <div class="card-body">
            <div class="row" style="gap:9px;margin-bottom:7px"><span class="stat-icon amber" style="width:30px;height:30px"><?= icon('clock', 15) ?></span><strong style="font-size:12.5px">Timing Rules</strong></div>
            <p class="text-xs text-muted">Office timing: <b><?= e(fmt_time(att_default_in_cutoff())) ?> – <?= e(fmt_time(att_default_out_cutoff())) ?></b>. <?= e(fmt_time(att_default_in_cutoff())) ?> tak IN <b>green</b>, uske baad <b>red</b>. <?= e(fmt_time(att_default_out_cutoff())) ?> ke baad OUT <b>green</b>, pehle <b>red</b>. OUT sirf IN ke baad.</p>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($canAttEdit): ?>
    <!-- ================= Admin edit / manual entry modal ================= -->
    <div class="modal-backdrop" id="attEditModal">
      <div class="modal">
        <form method="post" id="attEditForm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="att_save">
          <input type="hidden" name="id" id="attEditId" value="0">
          <input type="hidden" name="user_id" value="<?= $viewId ?>">
          <div class="modal-head">
            <div class="stat-icon amber"><?= icon('edit', 20) ?></div>
            <div>
              <h3>Edit Attendance</h3>
              <p>Admin edit — time/status badalne par Edit History me record jata hai.</p>
            </div>
            <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
          </div>
          <div class="modal-body">
            <div class="form-grid">
              <div class="field">
                <label class="label">Date <span class="req">*</span></label>
                <input class="input" type="date" name="date" id="attEditDate" max="<?= e(today()) ?>" required>
              </div>
              <div class="field">
                <label class="label">Status</label>
                <select class="select" name="status" id="attEditStatus">
                  <?php foreach ($attStatuses as $st): ?>
                    <option value="<?= e($st) ?>"><?= e($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label class="label">IN time</label>
                <input class="input" type="time" name="in_time" id="attEditIn">
                <span class="hint">Khaali = IN nahi laga</span>
              </div>
              <div class="field">
                <label class="label">OUT time</label>
                <input class="input" type="time" name="out_time" id="attEditOut">
                <span class="hint">OUT ke liye IN zaroori hai</span>
              </div>
              <div class="field full">
                <label class="label">Leave ki vajah <span class="text-muted">(sirf Leave status par zaroori)</span></label>
                <input class="input" name="leave_reason" id="attEditLeaveReason" maxlength="250" placeholder="jaise: fever / family function">
                <span class="hint">Leave me timing nahi lagti — IN/OUT khaali chhod dein.</span>
              </div>
              <div class="field full">
                <label class="label">Note (internal)</label>
                <input class="input" name="note" id="attEditNote" maxlength="250">
              </div>
            </div>
            <div class="notice mt-2">
              <?= icon('info', 15) ?>
              <span>Ek date me ek hi entry hoti hai. Is date ki entry already ho to wo update hogi.</span>
            </div>
          </div>
          <div class="modal-foot">
            <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save attendance</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Manual entry modal (same form, blank) -->
    <div class="modal-backdrop" id="attAdminModal">
      <div class="modal">
        <form method="post" id="attAddForm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="att_save">
          <input type="hidden" name="id" value="0">
          <input type="hidden" name="user_id" value="<?= $viewId ?>">
          <div class="modal-head">
            <div class="stat-icon indigo" style="background:var(--primary-soft);color:var(--primary-600)"><?= icon('plus', 20) ?></div>
            <div>
              <h3>Manual attendance entry</h3>
              <p>Admin kisi bhi purani date ki attendance add/edit kar sakta hai.</p>
            </div>
            <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
          </div>
          <div class="modal-body">
            <div class="form-grid">
              <div class="field">
                <label class="label">Date <span class="req">*</span></label>
                <input class="input" type="date" name="date" value="<?= e(today()) ?>" max="<?= e(today()) ?>" required>
              </div>
              <div class="field">
                <label class="label">Status</label>
                <select class="select" name="status">
                  <?php foreach ($attStatuses as $st): ?>
                    <option value="<?= e($st) ?>"><?= e($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label class="label">IN time</label>
                <input class="input" type="time" name="in_time">
              </div>
              <div class="field">
                <label class="label">OUT time</label>
                <input class="input" type="time" name="out_time">
                <span class="hint">OUT ke liye IN zaroori hai</span>
              </div>
              <div class="field full">
                <label class="label">Leave ki vajah <span class="text-muted">(sirf Leave par)</span></label>
                <input class="input" name="leave_reason" maxlength="250" placeholder="jaise: fever / family function">
              </div>
              <div class="field full">
                <label class="label">Note (internal)</label>
                <input class="input" name="note" maxlength="250" placeholder="jaise: client visit / half day">
              </div>
            </div>
          </div>
          <div class="modal-foot">
            <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save entry</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <?php
    $inlineScript = "
    (function(){
      document.querySelectorAll('[data-att-edit]').forEach(function(btn){
        btn.addEventListener('click', function(){
          document.getElementById('attEditId').value = btn.dataset.id || '0';
          document.getElementById('attEditDate').value = btn.dataset.date || '';
          document.getElementById('attEditIn').value = btn.dataset.in || '';
          document.getElementById('attEditOut').value = btn.dataset.out || '';
          document.getElementById('attEditStatus').value = btn.dataset.status || 'Present';
          document.getElementById('attEditNote').value = btn.dataset.note || '';
          var lr = document.getElementById('attEditLeaveReason');
          if (lr) lr.value = btn.dataset.leave || '';
          if (window.rpModal) window.rpModal.open('attEditModal');
        });
      });
    })();";
    ?>

    <?php if ($eodNeeded): ?>
<!-- EOD report + OUT modal -->
<div class="modal-backdrop" id="eodOutModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="eod_and_out">
      <input type="hidden" name="user_id" value="<?= $viewId ?>">
      <div class="modal-head">
        <div class="stat-icon"><?= icon('file', 20) ?></div>
        <div><h3>End of Day report</h3><p><?= e(fmt_date(today())) ?> · OUT se pehle zaroori</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid" style="gap:12px">
          <div class="field"><label class="label">Aaj naye clients bane</label>
            <input class="input" type="number" name="clients_new" min="0" value="0"></div>
          <div class="field"><label class="label">Status updates</label>
            <input class="input" type="number" name="clients_updated" min="0" value="0"></div>
          <div class="field full"><label class="label">Status + Requirement <span class="req">*</span></label>
            <textarea class="textarea" name="requirement" rows="3" required minlength="5"
              placeholder="jaise: 2 clients Warm (Shah Textiles — demo), 1 Hot (Kapoor Steel — quote bhejni hai)"></textarea>
            <span class="hint">Kinte clients bane, unka status aur aage kya requirement — short me likhein.</span></div>
          <div class="field full"><label class="label">Notes (optional)</label>
            <input class="input" name="notes" maxlength="1000" placeholder="Koi dikkat / follow-up"></div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Report submit + OUT</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>
    <?php
    return;
}

/* =========================================================
   OVERVIEW (team dekhe jiske paas attendance.view_all ho)
   ========================================================= */
if (!$canViewAll) {
    deny_access('Team ki attendance dekhne ki permission aapke paas nahi hai.');
}
[$ovScopeSql, $ovScopeArgs] = function_exists('rp_view_scope_sql')
    ? rp_view_scope_sql('id', 'attendance.view_all') : ['1=1', []];
[$ovCntSql, $ovCntArgs] = function_exists('rp_view_scope_sql')
    ? rp_view_scope_sql('user_id', 'attendance.view_all') : ['1=1', []];
$stmt = db()->prepare("SELECT * FROM users WHERE {$ovScopeSql} ORDER BY username ASC");
$stmt->execute($ovScopeArgs);
$users = $stmt->fetchAll();
$onlineIds = active_user_ids(5);
if ($ovScopeArgs) {
    $onlineIds = array_values(array_intersect($onlineIds, array_map('intval', $ovScopeArgs)));
}

$attToday = ['Present' => 0, 'Absent' => 0, 'Leave' => 0];
$stmt = db()->prepare("SELECT status, COUNT(*) c FROM attendance WHERE att_date = ? AND {$ovCntSql} GROUP BY status");
$stmt->execute(array_merge([today()], $ovCntArgs));
foreach ($stmt->fetchAll() as $r) $attToday[$r['status']] = (int)$r['c'];
$notMarked = max(0, count($users) - array_sum($attToday));

$userSummaries = [];
$lateToday = 0;
foreach ($users as $u) {
    $uid = (int)$u['id'];
    $userSummaries[$uid] = attendance_summary($uid);
    $userSummaries[$uid]['today'] = $attRow($uid, today());
    $userSummaries[$uid]['perm'] = att_effective($uid, today());
    if ($userSummaries[$uid]['today'] && att_is_late($userSummaries[$uid]['today'])) $lateToday++;
}

$pageTitle = 'Attendance';
$activePage = 'attendance';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Team presence</p>
    <h1>Attendance</h1>
    <p class="sub"><?= e(date('l, d F Y')) ?> · <?= count($users) ?> team members · IN till <?= e(fmt_time(att_default_in_cutoff())) ?>, OUT from <?= e(fmt_time(att_default_out_cutoff())) ?></p>
  </div>
  <div class="page-actions">
    <?php if (att_self_mark_enabled()): ?>
      <a class="btn btn-primary" href="<?= e(url('attendance', ['user' => $me['id']])) ?>"><?= icon('check', 15) ?> Mark My Attendance</a>
    <?php endif; ?>
  </div>
</div>

<div class="grid grid-4 mb-3">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon green"><?= icon('check', 18) ?></div><div class="stat-label">Present Today</div></div>
    <div class="stat-value"><?= (int)$attToday['Present'] ?></div>
    <div class="stat-foot">out of <?= count($users) ?> users</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon red"><?= icon('x', 18) ?></div><div class="stat-label">Absent Today</div></div>
    <div class="stat-value"><?= (int)$attToday['Absent'] ?></div>
    <div class="stat-foot"><?= $notMarked ?> not marked</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon amber"><?= icon('calendar', 18) ?></div><div class="stat-label">On Leave</div></div>
    <div class="stat-value"><?= (int)$attToday['Leave'] ?></div>
    <div class="stat-foot">auto / manual</div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon red"><?= icon('clock', 18) ?></div><div class="stat-label">Late Today</div></div>
    <div class="stat-value"><?= $lateToday ?></div>
    <div class="stat-foot">IN after <?= e(fmt_time(att_default_in_cutoff())) ?></div>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <div>
      <div class="card-title"><?= icon('users', 17) ?> Users Attendance Overview</div>
      <div class="card-sub">Kisi bhi user par click karke history dekhein ya Edit karein</div>
    </div>
    <div class="card-actions">
      <span class="text-xs"><span class="att-dot green"></span> IN <?= e(fmt_time(att_default_in_cutoff())) ?> tak / OUT <?= e(fmt_time(att_default_out_cutoff())) ?> ke baad</span>
      <span class="text-xs"><span class="att-dot red"></span> Late / Early</span>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th style="width:38px">No.</th><th>Name</th><th style="width:118px">Today IN</th><th style="width:118px">Today OUT</th><th style="width:104px">Timing</th><th style="width:66px">Pre.</th><th style="width:66px">Abs.</th><th style="width:66px">Leave</th><th style="width:96px">Status</th><th style="width:112px;text-align:right">Action</th></tr></thead>
      <tbody>
      <?php foreach ($users as $i => $u):
        $s = $userSummaries[(int)$u['id']];
        $t = $s['today'];
        $perm = $s['perm'];
      ?>
        <tr>
          <td class="num"><?= $i + 1 ?></td>
          <td>
            <a class="user-cell" href="<?= e(url('attendance', ['user' => $u['id']])) ?>" style="color:inherit">
              <div class="avatar-wrap">
                <span class="avatar avatar-sm" style="background: <?= e(avatar_color($u['username'])) ?>"><?= e(initials($u['username'])) ?></span>
                <span class="online-dot <?= in_array((int)$u['id'], $onlineIds, true) ? '' : 'off' ?>"></span>
              </div>
              <span class="user-cell-meta">
                <span class="user-cell-name"><?= e($u['username']) ?></span>
                <span class="user-cell-sub"><?= e($u['role']) ?> · @<?= e($u['userid']) ?></span>
              </span>
            </a>
          </td>
          <td class="nowrap">
            <span class="tone-<?= e(att_row_tone_in($t ?? [])) ?>"><?= e(fmt_time($t['in_time'] ?? null)) ?></span>
            <?php if ($t && att_is_late($t)): ?><span class="att-mini red">Late</span><?php endif; ?>
          </td>
          <td class="nowrap">
            <span class="tone-<?= e(att_row_tone_out($t ?? [])) ?>"><?= e(fmt_time($t['out_time'] ?? null)) ?></span>
            <?php if ($t && att_is_early_out($t)): ?><span class="att-mini red">Early</span><?php endif; ?>
          </td>
          <td class="nowrap text-xs">
            <?php if ($perm['source'] === 'default'): ?>
              <span class="text-muted">Default</span>
            <?php else: ?>
              <span class="badge indigo" title="<?= e($perm['label'] . ($perm['note'] !== '' ? ' · ' . $perm['note'] : '')) ?>"><?= icon('shield', 11) ?> <?= e(fmt_time($perm['in'])) ?> / <?= e(fmt_time($perm['out'])) ?></span>
            <?php endif; ?>
          </td>
          <td><span class="badge green"><?= (int)$s['Present'] ?></span></td>
          <td><span class="badge red"><?= (int)$s['Absent'] ?></span></td>
          <td><span class="badge amber"><?= (int)$s['Leave'] ?></span></td>
          <td>
            <?php if ($t): ?>
              <span class="badge <?= $t['status'] === 'Present' ? 'green' : ($t['status'] === 'Absent' ? 'red' : 'amber') ?>"><?= e($t['status']) ?></span>
            <?php else: ?>
              <span class="badge">Not marked</span>
            <?php endif; ?>
          </td>
          <td>
            <div class="actions" style="justify-content:flex-end;flex-wrap:nowrap">
              <a class="btn btn-soft btn-sm" href="<?= e(url('attendance', ['user' => $u['id']])) ?>" title="Attendance kholein"><?= icon('eye', 13) ?> View</a>
              <a class="icon-btn" href="<?= e(url('attendance', ['user' => $u['id']])) ?>#permission" title="Timing & Permission" style="border:1px solid var(--border);border-radius:9px"><?= icon('shield', 14) ?></a>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card mt-3" style="border-style:dashed;background:var(--surface-2)">
  <div class="card-body" style="padding:16px 20px">
    <div class="row" style="gap:10px">
      <span class="stat-icon amber" style="width:32px;height:32px"><?= icon('clock', 15) ?></span>
      <div>
        <strong style="font-size:13px">Attendance Rules</strong>
        <p class="text-xs text-muted">
          IN <b>12:00 AM – <?= e(fmt_time(att_default_in_cutoff())) ?></b> = green, uske baad = red ·
          OUT <b><?= e(fmt_time(att_default_out_cutoff())) ?> – 11:59 PM</b> = green, pehle = red ·
          OUT sirf IN ke baad · ek date me ek entry.
          <?= att_absent_autosync() ? 'IN/OUT dono na ho to ' . e(att_absent_after()) . ' ke baad auto <b>' . e(att_absent_status()) . '</b> lag jata hai. Leave sirf Admin mark karta hai (vajah ke saath).' : 'Auto absent OFF hai.' ?>
          Kisi user ke liye timing badalni ho to uske attendance page par <b>Timing &amp; Permission</b> se karein.
        </p>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>

<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
$id = (int)q('id', '0');
$client = find_client($id);
if (!$client) {
    flash('error', 'Client nahi mila ya delete ho chuka hai.');
    redirect('clients');
}
// DATA ISOLATION: User sirf apne client ka profile khol sakta hai
if (!can_view_client($client)) {
    deny_access('Ye client profile aapko assigned nahi hai, isliye aap ise nahi dekh sakte.');
}
$assigned = $client['assigned_user_id'] ? find_user((int)$client['assigned_user_id']) : null;
$statuses = status_list();
$canRemark = can_add_remark_for($client);
$canEdit = can_edit_records();
$canRemarkEdit = can('clients.remarks_edit');      // purana remark edit (alag setting)
$canRemarkDelete = can('clients.remarks_delete');  // remark delete (alag setting, TL OFF by default)
$finalStatus = final_status_name();
$statusLocked = client_lock_active($client);      // Completed = final (scope + admin unlock respect)
$adminOverride = is_admin() && final_admin_unlock() && !empty($client['status_unlocked']);
$remarkFormOpen = $canRemark && client_can_add_remark_locked($client);
$statusSelectable = remark_status_selectable($client);
$lockScope = final_lock_scope();

/* ---------- Add remark ---------- */
if (is_post() && post_str('action') === 'add_remark') {
    if (!$canRemark) {
        flash('error', 'Aap is client ke liye remark add nahi kar sakte.');
        redirect_to(url('client', ['id' => $id]));
    }
    $status = post_str('status');
    $remarkText = post_str('remark');
    $remarkDate = safe_date(post_str('remark_date')) ?: today();
    $remarkTime = safe_time(post_str('remark_time')) ?: date('H:i');
    $followNote = mb_substr(post_str('follow_note'), 0, 250);
    // v2.4 — EK HI calendar (PDF): remark ki date/time future me ho to wahi
    // follow-up time ban jata hai. Alag follow-up date option nahi hai.
    $remarkDateTime = $remarkDate . ' ' . $remarkTime . ':00';
    $nextFollowAt = ($remarkDateTime > now()) ? $remarkDateTime : null;
    // FINAL STATUS LOCK (Settings → Client Statuses se control)
    //  entry  = sirf Completed wali entry lock, naya remark kisi bhi status ke saath
    //  status = Completed ke baad status freeze, remark allowed
    //  full   = Completed ke baad koi naya remark nahi
    if ($statusLocked && $lockScope === 'full') {
        flash('error', 'Status "' . $finalStatus . '" final hai aur lock scope "full" hai — naya remark add nahi ho sakta. Admin Settings → Client Statuses se badal sakta hai.');
        redirect_to(url('client', ['id' => $id]));
    }
    if ($statusLocked && $lockScope === 'status') $status = $finalStatus;
    $oldStatus = (string)$client['status'];

    $errors = [];
    if (!in_array($status, status_names(), true)) $errors[] = 'Valid status select karein.';
    if (mb_strlen($remarkText) < 3) $errors[] = 'Remark kam se kam 3 characters ka likhein.';
    // Future date allowed hai (ek hi calendar) — bas bahut door tak nahi.
    if ($remarkDate > date('Y-m-d', strtotime('+5 years'))) {
        $errors[] = 'Date bahut aage ki hai — 5 saal se zyada aage nahi ho sakti.';
    }
    if ($errors) {
        flash('error', implode(' ', $errors));
        redirect_to(url('client', ['id' => $id]));
    }

    $stmt = db()->prepare("INSERT INTO client_remarks (client_id, status, remark, remark_date, remark_time, created_by, created_at, next_follow_at, follow_note)
        VALUES (?,?,?,?,?,?,?,?,?)");
    $stmt->execute([$id, $status, $remarkText, $remarkDate, $remarkTime, (int)$me['id'], now(), $nextFollowAt, $followNote]);
    sync_client_status($id);
    try { db()->prepare("UPDATE clients SET last_contact_at = ? WHERE id = ?")->execute([now(), $id]); } catch (Throwable $e) {}

    // HISTORY: status change admin ko dikhega
    if (strcasecmp($oldStatus, $status) !== 0) {
        $changes = [];
        diff_field($changes, 'Status', $oldStatus, $status);
        log_edits('client', $id, $client['client_name'] . ' · ' . $client['company_name'], $changes, $id);
    }

    audit_log('remark_added', 'client=' . $id . ' status=' . $status . ($nextFollowAt ? ' follow=' . $nextFollowAt : ''));
    $followMsg = $nextFollowAt
        ? ' Ye future follow-up hai — client hide NAHI hoga, list me sabse neeche rahega aur ' . date('d M, h:i A', strtotime($nextFollowAt)) . ' ko due hote hi sabse upar aa jayega. "Future Follow-ups" view me bhi dikhega.'
        : '';
    flash('success', ($statusLocked && $lockScope === 'status'
        ? 'Note add ho gaya. Status "' . $finalStatus . '" final hai — change nahi hoga.'
        : 'Remark add ho gaya — client ka status ab "' . $status . '" hai.') . $followMsg);
    redirect_to(url('client', ['id' => $id]));
}

/* ---------- Edit remark / status ---------- */
if (is_post() && post_str('action') === 'edit_remark') {
    if (!$canRemarkEdit) {
        flash('error', 'Remark edit karne ki permission aapke paas nahi hai. (Settings → Access & Roles me Admin set karta hai.)');
        redirect_to(url('client', ['id' => $id]));
    }
    $remarkId = post_int('remark_id');
    $stmt = db()->prepare("SELECT * FROM client_remarks WHERE id = ? AND client_id = ? LIMIT 1");
    $stmt->execute([$remarkId, $id]);
    $rm = $stmt->fetch();
    if (!$rm) {
        flash('error', 'Remark nahi mila.');
        redirect_to(url('client', ['id' => $id]));
    }
    // FINAL LOCK: Completed entry locked — sirf Admin override se khulti hai
    if (remark_is_final($rm) && !$adminOverride) {
        flash('error', '"' . $finalStatus . '" status lock hai — ise edit ya change nahi kiya ja sakta. Admin pehle "Unlock status" kare.');
        redirect_to(url('client', ['id' => $id]));
    }

    $newStatus = post_str('status');
    $newText   = post_str('remark');
    $newDate   = safe_date(post_str('remark_date')) ?: (string)$rm['remark_date'];
    $newTime   = safe_time(post_str('remark_time')) ?: (string)$rm['remark_time'];
    // FINAL LOCK: 'status' scope me status freeze; 'entry' scope me admin/server rule lagu
    if ($statusLocked && $lockScope === 'status' && !$adminOverride) $newStatus = (string)$rm['status'];

    $errors = [];
    if (!in_array($newStatus, status_names(), true)) $errors[] = 'Valid status select karein.';
    if (mb_strlen($newText) < 3) $errors[] = 'Remark kam se kam 3 characters ka likhein.';
    if ($newDate > date('Y-m-d', strtotime('+5 years'))) $errors[] = 'Date bahut aage ki hai — 5 saal se zyada aage nahi ho sakti.';
    if ($errors) {
        flash('error', implode(' ', $errors));
        redirect_to(url('client', ['id' => $id]));
    }

    $oldStatus = (string)$rm['status'];
    $changes = [];
    diff_field($changes, 'Status', $oldStatus, $newStatus);
    diff_field($changes, 'Remark', $rm['remark'], $newText);
    diff_field($changes, 'Remark Date', $rm['remark_date'], $newDate);
    diff_field($changes, 'Remark Time', fmt_time($rm['remark_time']), fmt_time($newTime));
    // v2.4 single-calendar: date/time BADLA ho tabhi follow-up dobara banta hai
    // (text-only edit par purana follow-up waise ka waisa rehta hai).
    $newFollowAt = $rm['next_follow_at'] ?? null;
    $editedDT = $newDate . ' ' . $newTime;
    $storedDT = (string)$rm['remark_date'] . ' ' . substr((string)$rm['remark_time'], 0, 5);
    if ($editedDT !== $storedDT) {
        $newFollowAt = ($editedDT . ':00' > now()) ? ($editedDT . ':00') : null;
    }
    diff_field($changes, 'Follow-up', (string)($rm['next_follow_at'] ?? ''), (string)($newFollowAt ?? ''));

    if (!$changes) {
        flash('info', 'Koi change nahi kiya gaya.');
        redirect_to(url('client', ['id' => $id]));
    }

    db()->prepare("UPDATE client_remarks SET status = ?, remark = ?, remark_date = ?, remark_time = ?, next_follow_at = ? WHERE id = ?")
        ->execute([$newStatus, $newText, $newDate, $newTime, $newFollowAt, $remarkId]);
    sync_client_status($id);

    log_edits('remark', $remarkId, $client['client_name'] . ' · remark #' . $remarkId, $changes, $id);
    audit_log('remark_edited', 'client=' . $id . ' remark=' . $remarkId . ' status=' . $oldStatus . '->' . $newStatus);
    flash('success', 'Status/remark update ho gaya — client ka current status ab "' . ($newStatus) . '" hai.');
    redirect_to(url('client', ['id' => $id]));
}

/* ---------- Admin: Completed lock hatana / wapas lagana ---------- */
if (is_post() && post_str('action') === 'unlock_status') {
    if (!is_admin() || !final_admin_unlock()) {
        flash('error', 'Status unlock karne ki permission sirf Admin ke paas hai (Settings → Client Statuses).');
        redirect_to(url('client', ['id' => $id]));
    }
    $newStatus = admin_unlock_client($id, (int)$me['id']);
    if ($newStatus !== null) {
        flash('success', 'Lock hata diya — client ka status ab "' . $newStatus . '" hai. Ab aap status/remark edit kar sakte hain.');
    } else {
        flash('error', 'Client nahi mila.');
    }
    redirect_to(url('client', ['id' => $id]));
}

if (is_post() && post_str('action') === 'relock_status') {
    if (!is_admin() || !final_admin_unlock()) {
        flash('error', 'Permission nahi hai.');
        redirect_to(url('client', ['id' => $id]));
    }
    admin_relock_client($id);
    flash('success', 'Lock wapas lag gaya — client ka status final hai.');
    redirect_to(url('client', ['id' => $id]));
}

/* ---------- Delete client ---------- */
if (is_post() && post_str('action') === 'delete_remark') {
    if (!$canRemarkDelete) {
        flash('error', 'Remark delete karne ki permission aapke paas nahi hai. (Settings → Access & Roles me Admin set karta hai.)');
        redirect_to(url('client', ['id' => $id]));
    }
    $remarkId = post_int('remark_id');
    $stmt = db()->prepare("SELECT * FROM client_remarks WHERE id = ? AND client_id = ? LIMIT 1");
    $stmt->execute([$remarkId, $id]);
    $rm2 = $stmt->fetch();
    if (!$rm2) {
        flash('error', 'Remark nahi mila.');
        redirect_to(url('client', ['id' => $id]));
    }
    if (remark_is_final($rm2) && !$adminOverride) {
        flash('error', 'Ye final remark lock hai — delete nahi ho sakta.');
        redirect_to(url('client', ['id' => $id]));
    }
    db()->prepare("DELETE FROM client_remarks WHERE id = ?")->execute([$remarkId]);
    audit_log('remark_deleted', 'client=' . $id . ' remark=' . $remarkId);
    flash('success', 'Remark delete ho gaya.');
    redirect_to(url('client', ['id' => $id]));
}

if (is_post() && post_str('action') === 'delete_client' && can('clients.delete')) {
    $cRow = find_client($id);
    if ($cRow) {
        $remarks = []; $colls = [];
        try {
            $st = db()->prepare("SELECT * FROM client_remarks WHERE client_id = ? ORDER BY id ASC");
            $st->execute([$id]); $remarks = $st->fetchAll();
            $st = db()->prepare("SELECT * FROM collections WHERE client_id = ? ORDER BY id ASC");
            $st->execute([$id]); $colls = $st->fetchAll();
        } catch (Throwable $e) {}
        $cascade = rp_rb_client_cascade();
        rb_push('client', $id, $cRow['client_name'] . ' · ' . $cRow['company_name'], [
            'client' => $cRow,
            'remarks' => $cascade ? $remarks : [],
            'collections' => $cascade ? $colls : [],
            'collection_ids' => array_map(fn($c) => (int)$c['id'], $colls),
        ], $cRow['mobile'] . ' · ' . count($remarks) . ' remarks, ' . count($colls) . ' collections');

        db()->prepare("DELETE FROM client_remarks WHERE client_id = ?")->execute([$id]);
        if ($cascade) {
            db()->prepare("DELETE FROM collections WHERE client_id = ?")->execute([$id]);
        } else {
            db()->prepare("UPDATE collections SET client_id = NULL WHERE client_id = ?")->execute([$id]);
        }
        db()->prepare("DELETE FROM clients WHERE id = ?")->execute([$id]);
        // Registry saaf karo (restore par features.php wapas sync karega)
        try { db()->prepare("DELETE FROM mobile_registry WHERE client_id = ?")->execute([$id]); } catch (Throwable $e) {}
        audit_log('client_deleted', 'id=' . $id . ' cascade=' . ($cascade ? '1' : '0'));
        flash('success', 'Client delete ho gaya — Recycle Bin me hai (Admin wapas la sakta hai).');
    }
    redirect('clients');
}

$stmt = db()->prepare("SELECT r.*, u.username AS by_name, u.role AS by_role FROM client_remarks r
    LEFT JOIN users u ON u.id = r.created_by WHERE r.client_id = ?
    ORDER BY r.remark_date DESC, r.remark_time DESC, r.id DESC");
$stmt->execute([$id]);
$remarks = $stmt->fetchAll();

// DATA ISOLATION: non-admin ko sirf apni collections dikhengi (client profile par bhi)
if (can('collections.view_all')) {
    $stmt = db()->prepare("SELECT c.*, u.username AS by_name FROM collections c LEFT JOIN users u ON u.id = c.user_id
        WHERE c.client_id = ? ORDER BY c.collection_date DESC, c.id DESC");
    $stmt->execute([$id]);
} else {
    $stmt = db()->prepare("SELECT c.*, u.username AS by_name FROM collections c LEFT JOIN users u ON u.id = c.user_id
        WHERE c.client_id = ? AND c.user_id = ? ORDER BY c.collection_date DESC, c.id DESC");
    $stmt->execute([$id, (int)$me['id']]);
}
$clientCollections = $stmt->fetchAll();
$clientTotal = array_sum(array_column($clientCollections, 'amount'));

$daysWithUs = max(1, (int)floor((time() - strtotime($client['created_at'])) / 86400) + 1);
$latestRemark = $remarks[0] ?? null;

// Admin-only: is client ka edit history card (right column me)
$historyCard = '';
if (can('history.view')) {
    $clientHistory = client_edit_history($id, 8);
    ob_start();
?>
<?php $clientHistory = client_edit_history($id, 8); ?>
<div class="card">
  <div class="card-head">
    <div>
      <div class="card-title"><?= icon('history', 17) ?> Edit History <span class="badge amber">Admin only</span></div>
      <div class="card-sub">Is client par hue saare edits — kaun, kab, kya badla</div>
    </div>
    <div class="card-actions">
      <a class="link-more" href="<?= e(url('history', ['client' => $id])) ?>">Full history <?= icon('arrow-right', 13) ?></a>
    </div>
  </div>
  <div class="card-body">
    <?php if ($clientHistory): ?>
      <div class="history-list">
        <?php foreach ($clientHistory as $hb): ?>
          <div class="history-item">
            <span class="avatar avatar-sm" style="background: <?= e(avatar_color($hb['by_name'])) ?>"><?= e(initials($hb['by_name'])) ?></span>
            <div class="history-body">
              <div class="history-top">
                <strong><?= e($hb['by_name']) ?></strong>
                <span class="text-xs text-muted"><?= e(fmt_date(substr($hb['at'], 0, 10))) ?> · <?= e(fmt_time(substr($hb['at'], 11, 5))) ?></span>
              </div>
              <?php foreach ($hb['changes'] as $ch): ?>
                <div class="history-change">
                  <span class="hc-field"><?= e($ch['field_name']) ?></span>
                  <span class="hc-old"><?= e(mb_strimwidth((string)$ch['old_value'], 0, 60, '…')) ?></span>
                  <span class="hc-arrow">→</span>
                  <span class="hc-new"><?= e(mb_strimwidth((string)$ch['new_value'], 0, 60, '…')) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="text-sm text-muted">Abhi koi edit record nahi hai. Client details ya status edit karne par yahan history dikhegi.</p>
    <?php endif; ?>
  </div>
</div>
<?php
    $historyCard = ob_get_clean();
}


$pageTitle = $client['client_name'];
$activePage = 'clients';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <a class="link-more text-muted" href="<?= e(url('clients')) ?>"><?= icon('arrow-left', 14) ?> Back to clients</a>
    <h1 style="margin-top:6px"><?= e($client['client_name']) ?></h1>
    <p class="sub"><?= e(trim(implode(' · ', array_filter([
        $client['company_name'],
        $client['city'] !== '' && $client['state'] !== '' ? $client['city'] . ', ' . $client['state'] : ($client['city'] ?: $client['state']),
    ]))) ?: 'Details pending') ?></p>
  </div>
  <div class="page-actions">
    <a class="btn btn-ghost" href="<?= e(url('clients')) ?>"><?= icon('list', 15) ?> Client list</a>
    <?php if ($canEdit): ?>
      <a class="btn btn-soft" href="<?= e(url('clients', ['edit' => $id])) ?>"><?= icon('edit', 15) ?> Edit client</a>
    <?php endif; ?>
    <?php if (can('clients.delete')): ?>
      <form method="post" data-confirm="Client aur uske remarks permanently delete ho jayenge. Continue?" data-no-spinner>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_client">
        <button class="btn btn-danger" type="submit"><?= icon('trash', 15) ?> Delete</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="profile-hero mb-3">
  <div class="profile-cover"></div>
  <div class="profile-body">
    <div class="profile-avatar-row">
      <span class="avatar avatar-xl" style="background: <?= e(avatar_color($client['client_name'])) ?>"><?= e(initials($client['client_name'])) ?></span>
      <div class="profile-head-info">
        <div class="profile-name"><?= e($client['client_name']) ?></div>
        <div class="profile-sub">
          <span class="pill pill-lg" style="--c: <?= e(status_color($client['status'])) ?>"><?= e($client['status']) ?></span>
          <?php if ($statusLocked): ?>
            <span class="badge amber" title="<?= e($finalStatus) ?> final hai — status change nahi hoga"><?= icon('lock', 11) ?> Final · <?= e($lockScope === 'entry' ? 'entries locked' : ($lockScope === 'status' ? 'status locked' : 'fully locked')) ?></span>
            <?php if (is_admin() && final_admin_unlock()): ?>
              <form method="post" style="display:inline" data-confirm="Completed lock hata dein? Client ka status pichle status par chala jayega aur aap dobara edit kar sakenge." data-no-spinner>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="unlock_status">
                <button class="btn btn-ghost btn-xs" type="submit" title="Admin: lock hatayein"><?= icon('lock', 11) ?> Unlock (Admin)</button>
              </form>
            <?php endif; ?>
          <?php elseif (!empty($client['status_unlocked']) && is_admin()): ?>
            <span class="badge green" title="Admin ne lock hataya hai"><?= icon('lock', 11) ?> Unlocked by admin</span>
            <form method="post" style="display:inline" data-confirm="Lock wapas lagayein? Client ka status final ho jayega." data-no-spinner>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="relock_status">
              <button class="btn btn-ghost btn-xs" type="submit"><?= icon('lock', 11) ?> Re-lock</button>
            </form>
          <?php endif; ?>
          <?php if ($client['company_name'] !== ''): ?>
            <span><?= icon('building', 13) ?> <?= e($client['company_name']) ?></span>
            <span class="dot-sep">·</span>
          <?php endif; ?>
          <span><?= icon('clock', 13) ?> <?= $daysWithUs ?> days with us</span>
        </div>
      </div>
      <div class="profile-actions">
        <?php if ($remarkFormOpen): ?>
          <button class="btn btn-primary" type="button" data-modal-open="remarkModal"><?= icon('plus', 16) ?> Add Status / Remark</button>
        <?php endif; ?>
        <?php if ($assigned && (int)$assigned['id'] !== (int)$me['id']): ?>
          <a class="btn btn-ghost" href="<?= e(url('chats', ['user' => $assigned['id']])) ?>"><?= icon('chat', 15) ?> Chat with <?= e(explode(' ', $assigned['username'])[0]) ?></a>
        <?php endif; ?>
      </div>
    </div>

    <div class="profile-stats">
      <div class="mini-stat"><span>Total Collection</span><strong><?= e(inr($clientTotal)) ?></strong></div>
      <div class="mini-stat"><span>Remarks</span><strong><?= count($remarks) ?></strong></div>
      <div class="mini-stat"><span>Last Update</span><strong style="font-size:13px"><?= e($latestRemark ? fmt_date($latestRemark['remark_date']) : fmt_date($client['created_at'])) ?></strong></div>
      <div class="mini-stat"><span>Assigned To</span><strong style="font-size:13px"><?= e($assigned['username'] ?? 'Unassigned') ?></strong></div>
    </div>
  </div>
</div>

<div class="split-grid">
  <!-- Left : details + remarks -->
  <div class="stack">
    <div class="card">
      <div class="card-head">
        <div class="card-title"><?= icon('briefcase', 17) ?> Client Details</div>
      </div>
      <div class="card-body">
        <div class="info-grid">
          <div class="info-item">
            <div class="ii-label"><?= icon('user', 12) ?> Client Name</div>
            <div class="ii-value"><?= e($client['client_name']) ?></div>
          </div>
          <div class="info-item">
            <div class="ii-label"><?= icon('building', 12) ?> Company Name</div>
            <div class="ii-value"><?= e($client['company_name'] !== '' ? $client['company_name'] : '—') ?></div>
          </div>
          <div class="info-item">
            <div class="ii-label"><?= icon('phone', 12) ?> Mobile No.</div>
            <div class="ii-value"><a href="tel:<?= e($client['mobile']) ?>"><?= e($client['mobile']) ?></a></div>
            <?php foreach ((function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($client) : []) as $altNo): ?>
              <div class="ii-value" style="margin-top:4px"><a href="tel:<?= e($altNo) ?>"><?= e($altNo) ?></a> <span class="badge blue" title="Extra number">extra</span></div>
            <?php endforeach; ?>
          </div>
          <div class="info-item">
            <div class="ii-label"><?= icon('mail', 12) ?> Email</div>
            <div class="ii-value"><?= $client['email'] !== '' ? '<a href="mailto:' . e($client['email']) . '">' . e($client['email']) . '</a>' : '—' ?></div>
          </div>
          <div class="info-item">
            <div class="ii-label"><?= icon('pin', 12) ?> Location</div>
            <div class="ii-value"><?= e(trim(($client['city'] !== '' && $client['state'] !== '') ? $client['city'] . ', ' . $client['state'] : ($client['city'] ?: $client['state'])) ?: '—') ?></div>
          </div>
          <div class="info-item">
            <div class="ii-label"><?= icon('collection', 12) ?> Plan</div>
            <div class="ii-value"><?= e($client['plan'] !== '' ? $client['plan'] : '—') ?></div>
          </div>
          <div class="info-item">
            <div class="ii-label"><?= icon('users', 12) ?> Assigned To</div>
            <div class="ii-value">
              <?php if ($assigned): ?>
                <span class="user-cell" style="display:inline-flex"><span class="avatar avatar-xs" style="background: <?= e(avatar_color($assigned['username'])) ?>"><?= e(initials($assigned['username'])) ?></span><?= e($assigned['username']) ?> <span class="badge"><?= e($assigned['role']) ?></span></span>
              <?php else: ?>—<?php endif; ?>
            </div>
          </div>
          <div class="info-item">
            <div class="ii-label"><?= icon('calendar', 12) ?> Created On</div>
            <div class="ii-value"><?= e(fmt_date($client['created_at'])) ?></div>
          </div>
        </div>

        <div class="divider"></div>
        <div class="row" style="gap:10px;flex-wrap:wrap">
          <span class="text-xs text-muted fw-600">CLIENT PORTAL LOGIN</span>
          <?php if ($client['portal_userid'] !== '' || $client['portal_password'] !== ''): ?>
            <span class="badge indigo"><?= icon('lock', 11) ?> <?= e($client['portal_userid'] ?: '—') ?></span>
            <?php if ($client['portal_password'] !== ''): ?>
              <span class="mono-snippet"><?= e(str_repeat('•', max(4, strlen($client['portal_password'])))) ?></span>
              <button class="copy-btn" type="button" data-copy="<?= e($client['portal_password']) ?>" title="Copy password"><?= icon('eye', 14) ?></button>
            <?php endif; ?>
          <?php else: ?>
            <span class="badge"><?= icon('lock', 11) ?> Not set</span>
            <?php if (can_edit_records()): ?>
              <a class="link-more" href="<?= e(url('clients', ['edit' => $id])) ?>">Add portal login</a>
            <?php endif; ?>
          <?php endif; ?>
          <span class="text-xs text-muted" style="margin-left:auto"><?= can_edit_records() ? 'Sirf admin/editor dekh sakte hain' : 'Aapka client login' ?></span>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('chat', 17) ?> Remark History</div>
          <div class="card-sub"><?= count($remarks) ?> entries · latest sabse upar</div>
        </div>
        <?php if ($remarkFormOpen): ?>
          <div class="card-actions"><button class="btn btn-soft btn-sm" type="button" data-modal-open="remarkModal"><?= icon('plus', 14) ?> Add Remark</button></div>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <?php if ($remarks): ?>
          <div class="remark-list">
            <?php foreach ($remarks as $r): ?>
              <div class="remark-item">
                <span class="avatar avatar-sm" style="background: <?= e(avatar_color($r['by_name'] ?: 'System')) ?>"><?= e(initials($r['by_name'] ?: 'S')) ?></span>
                <div class="remark-body">
                  <div class="remark-top">
                    <span class="pill" style="--c: <?= e(status_color($r['status'])) ?>"><?= e($r['status']) ?></span>
                    <span class="text-xs text-muted">
                      <?php if (can_edit_records()): ?>
                        by <?= e($r['by_name'] ?: 'System') ?>
                      <?php else: ?>
                        by <?= (int)$r['created_by'] === (int)$me['id'] ? 'you' : 'team' ?>
                      <?php endif; ?>
                    </span>
                    <span class="remark-date"><?= e(fmt_date($r['remark_date'])) ?> · <?= e(fmt_time($r['remark_time'])) ?></span>
                    <?php if (!empty($r['next_follow_at'])): $rDue = $r['next_follow_at'] <= now(); ?>
                      <span class="pill" style="--c:<?= $rDue ? '#dc2626' : '#d97706' ?>" title="<?= e($r['follow_note'] ?? '') ?>"><?= icon('clock', 11) ?> <?= $rDue ? 'Follow-up due' : 'Follow-up' ?>: <?= e(date('d M, h:i A', strtotime((string)$r['next_follow_at']))) ?></span>
                    <?php endif; ?>
                    <span class="remark-tools">
                      <?php if (remark_is_final($r) && !$adminOverride): ?>
                        <span class="badge amber" title="<?= e($finalStatus) ?> lock — edit nahi ho sakta"><?= icon('lock', 10) ?> Locked</span>
                      <?php else: ?>
                        <?php if ($canRemarkEdit): ?>
                        <button class="btn btn-ghost btn-xs remark-edit"
                                type="button"
                                data-remark='<?= e(json_encode([
                                    'id' => (int)$r['id'],
                                    'status' => $r['status'],
                                    'remark' => $r['remark'],
                                    'date' => $r['remark_date'],
                                    'time' => substr((string)$r['remark_time'], 0, 5),
                                ], JSON_UNESCAPED_UNICODE)) ?>'
                                title="Is status/remark ko edit karein"><?= icon('edit', 12) ?> Edit</button>
                        <?php endif; ?>
                        <?php if ($canRemarkDelete): ?>
                        <form method="post" data-confirm="Ye remark delete kar dein? Follow-up bhi iske saath hat jayega." style="display:inline">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_remark">
                          <input type="hidden" name="remark_id" value="<?= (int)$r['id'] ?>">
                          <button class="btn btn-ghost btn-xs" type="submit" style="color:var(--red)" title="Remark delete karein"><?= icon('trash', 12) ?> Delete</button>
                        </form>
                        <?php endif; ?>
                      <?php endif; ?>
                    </span>
                  </div>
                  <div class="remark-text"><?= nl2br(e($r['remark'])) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="empty-state" style="padding:24px">
            <div class="es-icon"><?= icon('chat', 24) ?></div>
            <h4>Koi remark nahi</h4>
            <p>Pehla status remark add karke follow-up track karein.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Right : status form + collections -->
  <div class="stack">
    <?php if ($canRemark && !$remarkFormOpen): ?>
    <div class="card">
      <div class="card-body" style="padding:16px 18px">
        <div class="notice notice-warn" style="margin:0"><?= icon('lock', 14) ?><span><b><?= e($finalStatus) ?></b> final hai aur lock scope <b>full</b> hai — naya remark band hai. Admin Settings → Client Statuses me ise "Sirf entry lock" ya "Status lock" karke ise khol sakta hai.</span></div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($remarkFormOpen): ?>
    <div class="card">
      <div class="card-head">
        <div class="card-title"><?= icon('sparkle', 17) ?> Update Status</div>
      </div>
      <div class="card-body">
        <form method="post" class="stack" style="gap:13px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_remark">
          <div class="field">
            <label class="label">Status <span class="req">*</span></label>
            <?php if (!$statusSelectable): ?>
              <input type="hidden" name="status" value="<?= e($client['status']) ?>">
              <div class="input locked-field"><?= icon('lock', 13) ?> <?= e($client['status']) ?> — final</div>
              <span class="hint"><?= e($finalStatus) ?> status freeze hai — aap note add kar sakte hain.</span>
            <?php else: ?>
              <select class="select" name="status" required>
                <?php foreach ($statuses as $s): ?>
                  <option value="<?= e($s['name']) ?>" <?= $client['status'] === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <span class="hint">Status change karte hi client ka current status update ho jayega</span>
            <?php endif; ?>
          </div>
          <div class="form-grid" style="gap:12px">
            <div class="field">
              <label class="label">Date <span class="req">*</span></label>
              <input class="input" type="date" name="remark_date" value="<?= e(today()) ?>" required>
              <span class="hint">Future ki date bhi select kar sakte hain — wahi follow-up time ban jayega.</span>
            </div>
            <div class="field">
              <label class="label">Time <span class="req">*</span></label>
              <input class="input" type="time" name="remark_time" value="<?= e(date('H:i')) ?>" required>
            </div>
          </div>
          <div class="field">
            <label class="label">Remark <span class="req">*</span></label>
            <textarea class="textarea" name="remark" rows="3" placeholder="Client se kya baat hui? Next step kya hai?" required></textarea>
          </div>
          <div class="follow-box">
            <div class="follow-head"><?= icon('clock', 14) ?> <b>Follow-up note</b> <span class="text-xs text-muted">(optional — sirf tab kaam aayega jab date/time future me ho)</span></div>
            <div class="field">
              <input class="input" name="follow_note" maxlength="250" placeholder="jaise: 10 din baad call karna hai — quotation bhejna hai">
            </div>
            <div class="hint" style="margin-top:6px">
              <?= icon('info', 12) ?> Upar ki date/time <b>future</b> me select karne par client hide <b>nahi</b> hoga — list me <b>sabse neeche</b> chala jayega aur time aate hi <b>sabse upar</b> aa jayega. "Future Follow-ups" view me kabhi bhi dekha ja sakta hai.
            </div>
          </div>
          <button class="btn btn-primary btn-block" type="submit"><?= icon('check', 16) ?> Submit Remark</button>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('collection', 17) ?> Collections</div>
          <div class="card-sub"><?= count($clientCollections) ?> payments</div>
        </div>
        <div class="card-actions"><a class="link-more" href="<?= e(url('collections', ['client' => $id])) ?>">View <?= icon('arrow-right', 13) ?></a></div>
      </div>
      <div class="table-wrap">
        <table class="data table-compact">
          <thead><tr><th>Date</th><th>Plan</th><th style="text-align:right">Amount</th></tr></thead>
          <tbody>
          <?php foreach (array_slice($clientCollections, 0, 6) as $col): ?>
            <tr>
              <td class="nowrap"><?= e(fmt_date($col['collection_date'])) ?></td>
              <td class="text-xs text-muted"><?= e(mb_strimwidth($col['plan'], 0, 22, '…')) ?></td>
              <td class="money" style="text-align:right"><?= e(inr($col['amount'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$clientCollections): ?>
            <tr><td colspan="3"><p class="text-sm text-muted" style="padding:10px 0">Abhi koi collection nahi.</p></td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
      <?php if ($clientCollections): ?>
        <div class="card-foot"><div class="row"><span class="text-xs text-muted">Total collection</span><strong style="margin-left:auto"><?= e(inr($clientTotal)) ?></strong></div></div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head"><div class="card-title"><?= icon('mouse-pointer', 17) ?> Quick Actions</div></div>
      <div class="card-body">
        <div class="quick-grid" style="grid-template-columns:repeat(2,1fr)">
          <a class="quick-action" href="<?= e(url('collections', ['add' => 1, 'client' => $id])) ?>">
            <span class="qa-ic"><?= icon('collection', 17) ?></span> Add Collection
          </a>
          <a class="quick-action" href="<?= e(url('clients', ['edit' => $id])) ?>">
            <span class="qa-ic"><?= icon('edit', 17) ?></span> Edit Details
          </a>
        </div>
      </div>
    </div>

    <?= $historyCard ?>
  </div>
</div>

<!-- Remark modal -->
<?php if ($remarkFormOpen): ?>
<div class="modal-backdrop" id="remarkModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_remark">
      <div class="modal-head">
        <div class="stat-icon"><?= icon('sparkle', 20) ?></div>
        <div>
          <h3>Add Status &amp; Remark</h3>
          <p><?= e($client['client_name']) ?> · <?= e($client['company_name']) ?></p>
        </div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid" style="gap:13px">
          <div class="field">
            <label class="label">Status <span class="req">*</span></label>
            <?php if (!$statusSelectable): ?>
              <input type="hidden" name="status" value="<?= e($client['status']) ?>">
              <div class="input locked-field"><?= icon('lock', 13) ?> <?= e($client['status']) ?> — final</div>
              <span class="hint"><?= e($finalStatus) ?> status freeze hai (Settings → Client Statuses).</span>
            <?php else: ?>
              <select class="select" name="status" required>
                <?php foreach ($statuses as $s): ?>
                  <option value="<?= e($s['name']) ?>" <?= $client['status'] === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?><?= strcasecmp($s['name'], $finalStatus) === 0 ? ' — final' : '' ?></option>
                <?php endforeach; ?>
              </select>
              <span class="hint"><?= $statusLocked ? 'Completed ke baad bhi naya remark add kar sakte hain — status badalne par client naye stage me chala jayega.' : 'Status change karte hi client ka current status update ho jayega' ?></span>
            <?php endif; ?>
          </div>
          <div class="field">
            <label class="label">Date <span class="req">*</span></label>
            <input class="input" type="date" name="remark_date" value="<?= e(today()) ?>" required>
          </div>
          <div class="field">
            <label class="label">Time <span class="req">*</span></label>
            <input class="input" type="time" name="remark_time" value="<?= e(date('H:i')) ?>" required>
          </div>
          <div class="field full">
            <label class="label">Remark <span class="req">*</span></label>
            <textarea class="textarea" name="remark" rows="4" placeholder="Details likhein…" required></textarea>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Submit</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- ================= Edit Status / Remark Modal ================= -->
<?php if ($canRemarkEdit): ?>
<div class="modal-backdrop" id="editRemarkModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit_remark">
      <input type="hidden" name="remark_id" id="erId" value="0">
      <div class="modal-head">
        <div class="stat-icon amber"><?= icon('edit', 20) ?></div>
        <div>
          <h3>Edit Status &amp; Remark</h3>
          <p><?= e($client['client_name']) ?> · <?= e($client['company_name']) ?></p>
        </div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid" style="gap:13px">
          <div class="field">
            <label class="label">Status <span class="req">*</span></label>
            <?php if ($statusLocked && ($lockScope !== 'entry') && !$adminOverride): ?>
              <div class="input locked-field"><?= icon('lock', 13) ?> <span id="erStatusText"><?= e($client['status']) ?></span></div>
              <input type="hidden" name="status" id="erStatusHidden" value="<?= e($client['status']) ?>">
              <span class="hint">Client ka status "<?= e($finalStatus) ?>" final hai — sirf remark text / date edit hoga</span>
            <?php else: ?>
              <select class="select" name="status" id="erStatus" required>
                <?php foreach ($statuses as $s): ?>
                  <option value="<?= e($s['name']) ?>"><?= e($s['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <span class="hint">"<?= e($finalStatus) ?>" select karte hi ye status lock ho jayega</span>
            <?php endif; ?>
          </div>
          <div class="field">
            <label class="label">Date <span class="req">*</span></label>
            <input class="input" type="date" name="remark_date" id="erDate" required>
          </div>
          <div class="field">
            <label class="label">Time <span class="req">*</span></label>
            <input class="input" type="time" name="remark_time" id="erTime" required>
          </div>
          <div class="field full">
            <label class="label">Remark <span class="req">*</span></label>
            <textarea class="textarea" name="remark" id="erText" rows="4" required></textarea>
          </div>
        </div>
        <div class="notice notice-warn mt-2">
          <?= icon('shield', 14) ?>
          <span>Ye edit <b>Admin ki Edit History</b> me record hoga (purana → naya).</span>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save changes</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canRemarkEdit): ?>
<?php
$inlineScript = "
(function(){
  var btns = document.querySelectorAll('.remark-edit');
  btns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var d;
      try { d = JSON.parse(btn.getAttribute('data-remark')); } catch (e) { return; }
      document.getElementById('erId').value = d.id;
      var sel = document.getElementById('erStatus');
      if (sel) { sel.value = d.status; }
      var locked = document.getElementById('erStatusText');
      if (locked) { locked.textContent = d.status; }
      var hiddenStatus = document.getElementById('erStatusHidden');
      if (hiddenStatus) { hiddenStatus.value = d.status; }
      document.getElementById('erDate').value = d.date;
      document.getElementById('erTime').value = d.time;
      document.getElementById('erText').value = d.remark;
      if (window.rpModal) window.rpModal.open('editRemarkModal');
    });
  });
})();
";
?>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>

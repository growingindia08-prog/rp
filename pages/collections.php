<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
$isAdminUser = is_admin();
$canViewAll = can('collections.view_all') || (($me['role'] ?? '') === 'Team Leader');   // TL team picker dekhega (data scoped rahega)
$collScopeIds = function_exists('rp_scope_user_ids') ? rp_scope_user_ids() : [];
$scopeWhere = '';
$scopeArgs = [];
$canManage = can('collections.edit');       // (delete alag setting: collections.delete, coll_can_delete me)
$canAdd = can('collections.create');
$canForOthers = can('collections.for_others');   // brought by = kisi aur ke naam par entry
$canExport = can('clients.export');
$canAssignOthers = $canForOthers;   // user-picker sirf collections.for_others walo ko

/* =========================================================
   Client resolve — collection ka client CRM me hona chahiye
   Rule: pehle link (mobile se), warna auto-create (setting ON)
   ========================================================= */
function rp_coll_resolve_client(array $d, int $assignTo, array &$notes): ?int
{
    /* 1) Form se client chuna gaya */
    if (!empty($d['client_id'])) {
        $c = find_client((int)$d['client_id']);
        if ($c) return (int)$c['id'];
    }

    /* 2) Mobile se existing client dhundo (wahi mobile = wahi client) */
    $mobile = (string)$d['mobile'];
    if ($mobile === '') return null;

    $stmt = db()->prepare("SELECT * FROM clients WHERE mobile = ? ORDER BY id ASC");
    $stmt->execute([$mobile]);
    $rows = $stmt->fetchAll();
    if ($rows) {
        foreach ($rows as $r) {
            if (strcasecmp(trim((string)$r['client_name']), trim((string)$d['client'])) === 0) {
                $notes[] = 'Existing client link ho gaya: ' . $r['client_name'];
                return (int)$r['id'];
            }
        }
        $notes[] = 'Is mobile ka client pehle se hai — usi se link kiya (' . $rows[0]['client_name'] . ').';
        return (int)$rows[0]['id'];
    }

    /* 3) Naya client banao (agar setting ON + permission) */
    if (!coll_auto_client()) {
        $notes[] = 'Client auto-create Settings me OFF hai — collection sirf entry ke roop me save hui.';
        return null;
    }
    if (!can('clients.create')) {
        $notes[] = 'Client banane ki permission nahi hai — collection bina client link ke save hui.';
        return null;
    }

    $status = 'New';
    try {
        $stmt = db()->prepare("INSERT INTO clients (client_name, company_name, mobile, email, state, city, plan, assigned_user_id, portal_userid, portal_password, status, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $d['client'], $d['company'], $mobile, '', '', '', $d['plan'],
            $assignTo > 0 ? $assignTo : (int)current_user()['id'],
            '', '', $status, now(), now(),
        ]);
    } catch (Throwable $e) {
        error_log('[RP-CRM] collection->client create: ' . $e->getMessage());
        $notes[] = 'Client auto-create fail hui — collection bina link ke save hui.';
        return null;
    }
    $clientId = (int)db()->lastInsertId();

    try {
        db()->prepare("INSERT INTO client_remarks (client_id, status, remark, remark_date, remark_time, created_by, created_at) VALUES (?,?,?,?,?,?,?)")
            ->execute([$clientId, $status, 'Collection entry se client profile bani — first payment ' . inr((float)$d['amount']) . '.', today(), date('H:i'), (int)current_user()['id'], now()]);
    } catch (Throwable $e) {}
    log_edits('client', $clientId, $d['client'] . ' · ' . $d['company'], [
        ['field' => 'New Client', 'old' => '—', 'new' => $d['client'] . ' (collection entry se)'],
    ], $clientId);
    audit_log('client_created_from_collection', 'client_id=' . $clientId . ' mobile=' . $mobile);

    $notes[] = 'Naya client ban gaya aur collection se link ho gaya.';
    return $clientId;
}

/* =========================================================
   Add collection
   ========================================================= */
if (is_post() && post_str('action') === 'add_collection') {
    if (!$canAdd) {
        deny_access('Collection add karne ki permission aapke paas nahi hai.');
    }
    $data = [
        'client_id' => post_int('client_id'),
        'company'   => post_str('company_name'),
        'client'    => post_str('client_name'),
        'mobile'    => preg_replace('/\D/', '', post_str('mobile')),
        'plan'      => post_str('plan'),
        'amount'    => post_float('amount'),
        'date'      => safe_date(post_str('collection_date')) ?: today(),
        'user_id'   => post_int('user_id'),
        'assigned_user_id' => post_int('assigned_user_id'),
    ];
    // DATA ISOLATION: kisi aur ke naam par entry sirf permission wale ko
    if (!$canForOthers) $data['user_id'] = (int)$me['id'];
    if (!$canAssignOthers) $data['assigned_user_id'] = (int)$data['user_id'];

    $errors = [];
    if ($data['company'] === '') $errors[] = 'Company name required hai.';
    if ($data['client'] === '') $errors[] = 'Client name required hai.';
    if (!valid_mobile($data['mobile'])) $errors[] = 'Valid 10-digit mobile number daalein.';
    if ($data['plan'] === '') $errors[] = 'Plan detail required hai.';
    if ($data['amount'] <= 0) $errors[] = 'Amount 0 se zyada hona chahiye.';
    if ($data['date'] > today()) $errors[] = 'Future date ki collection allowed nahi hai.';
    if (!find_user($data['user_id'])) $errors[] = 'Valid user select karein.';
    if ($data['assigned_user_id'] > 0 && !find_user($data['assigned_user_id'])) $errors[] = 'Valid assign user select karein.';

    if ($errors) {
        back_with_error('collections', implode(' ', $errors), ['add' => 1], $data);
    }

    if ($data['assigned_user_id'] <= 0) $data['assigned_user_id'] = $data['user_id'];

    $notes = [];
    $clientId = rp_coll_resolve_client($data, (int)$data['assigned_user_id'], $notes);

    // Linked client ka owner hi asli "Assigned To" hai
    if ($clientId) {
        $linked = find_client($clientId);
        if ($linked && (int)$linked['assigned_user_id'] > 0) {
            $data['assigned_user_id'] = (int)$linked['assigned_user_id'];
        }
        // Client ki company/plan khaali ho to collection se bhar do
        if ($linked) {
            $fill = [];
            if (trim((string)$linked['company_name']) === '' && $data['company'] !== '') $fill['company_name'] = $data['company'];
            if (trim((string)$linked['plan']) === '' && $data['plan'] !== '') $fill['plan'] = $data['plan'];
            if ($fill) {
                $sets = []; $args = [];
                foreach ($fill as $k => $v) { $sets[] = "$k = ?"; $args[] = $v; }
                $args[] = $clientId;
                db()->prepare("UPDATE clients SET " . implode(', ', $sets) . ", updated_at = ? WHERE id = ?")
                    ->execute(array_merge(array_slice($args, 0, -1), [now(), $clientId]));
            }
        }
    }

    $stmt = db()->prepare("INSERT INTO collections (client_id, company_name, client_name, mobile, plan, amount, collection_date, user_id, assigned_user_id, created_by, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $stmt->execute([
        $clientId ?: null, $data['company'], $data['client'], $data['mobile'],
        $data['plan'], $data['amount'], $data['date'], $data['user_id'], (int)$data['assigned_user_id'],
        (int)$me['id'], now(),
    ]);
    $newId = (int)db()->lastInsertId();

    $byName  = $data['user_id'] !== (int)$me['id'] ? (string)(find_user((int)$data['user_id'])['username'] ?? '') : '';
    $asgName = (string)(find_user((int)$data['assigned_user_id'])['username'] ?? '');
    log_edits('collection', $newId, $data['client'] . ' · ' . inr($data['amount']), [
        ['field' => 'New Collection', 'old' => '—', 'new' => inr($data['amount']) . ' · ' . $data['date'] . ' · brought by ' . ($byName ?: $me['username']) . ' · assigned ' . ($asgName ?: '—')],
    ], $clientId ?: null);
    audit_log('collection_added', 'amount=' . $data['amount'] . ' client=' . $data['client'] . ' brought_by=' . $data['user_id'] . ' assigned=' . $data['assigned_user_id'] . ' client_id=' . (int)$clientId);

    $msg = 'Collection ' . inr($data['amount']) . ' add ho gayi.';
    if ($notes) $msg .= ' ' . implode(' ', array_unique($notes));
    flash('success', $msg);
    clear_old();
    redirect('collections');
}

/* =========================================================
   Edit collection
   ========================================================= */
if (is_post() && post_str('action') === 'edit_collection') {
    $id = post_int('id');
    $stmt = db()->prepare("SELECT * FROM collections WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        flash('error', 'Collection entry nahi mili.');
        redirect('collections');
    }
    if (!coll_can_edit($row)) {
        deny_access('Ye collection edit karne ki permission aapke paas nahi hai.');
    }

    $data = [
        'id'        => $id,
        'client_id' => post_int('client_id'),
        'company'   => post_str('company_name'),
        'client'    => post_str('client_name'),
        'mobile'    => preg_replace('/\D/', '', post_str('mobile')),
        'plan'      => post_str('plan'),
        'amount'    => post_float('amount'),
        'date'      => safe_date(post_str('collection_date')) ?: today(),
        'user_id'   => post_int('user_id'),
        'assigned_user_id' => post_int('assigned_user_id'),
    ];
    if (!$canForOthers) $data['user_id'] = (int)$row['user_id'];
    if (!$canAssignOthers) $data['assigned_user_id'] = (int)($row['assigned_user_id'] ?? 0) ?: (int)$row['user_id'];

    $errors = [];
    if ($data['company'] === '') $errors[] = 'Company name required hai.';
    if ($data['client'] === '') $errors[] = 'Client name required hai.';
    if (!valid_mobile($data['mobile'])) $errors[] = 'Valid 10-digit mobile number daalein.';
    if ($data['plan'] === '') $errors[] = 'Plan detail required hai.';
    if ($data['amount'] <= 0) $errors[] = 'Amount 0 se zyada hona chahiye.';
    if ($data['date'] > today()) $errors[] = 'Future date ki collection allowed nahi hai.';
    if (!find_user($data['user_id'])) $errors[] = 'Valid user select karein.';
    if ($data['assigned_user_id'] > 0 && !find_user($data['assigned_user_id'])) $errors[] = 'Valid assign user select karein.';
    if ($errors) {
        back_with_error('collections', implode(' ', $errors), ['edit' => $id], $data);
    }
    if ($data['assigned_user_id'] <= 0) $data['assigned_user_id'] = (int)$row['assigned_user_id'] ?: $data['user_id'];

    // Client link dobara resolve (mobile badla ho to bhi sahi client)
    $notes = [];
    $clientId = rp_coll_resolve_client($data, (int)$data['assigned_user_id'], $notes);
    if (!$clientId && !empty($row['client_id'])) $clientId = (int)$row['client_id'];
    if ($clientId) {
        $linked = find_client($clientId);
        if ($linked && (int)$linked['assigned_user_id'] > 0) $data['assigned_user_id'] = (int)$linked['assigned_user_id'];
    }

    $changes = [];
    diff_field($changes, 'Date', (string)$row['collection_date'], (string)$data['date']);
    diff_field($changes, 'Company', (string)$row['company_name'], (string)$data['company']);
    diff_field($changes, 'Client', (string)$row['client_name'], (string)$data['client']);
    diff_field($changes, 'Mobile', (string)$row['mobile'], (string)$data['mobile']);
    diff_field($changes, 'Plan', (string)$row['plan'], (string)$data['plan']);
    diff_field($changes, 'Amount', inr((float)$row['amount']), inr((float)$data['amount']));
    if ((int)$row['user_id'] !== (int)$data['user_id']) {
        diff_field($changes, 'Brought By', (string)(find_user((int)$row['user_id'])['username'] ?? '—'), (string)(find_user((int)$data['user_id'])['username'] ?? '—'));
    }
    if ((int)($row['assigned_user_id'] ?? 0) !== (int)$data['assigned_user_id']) {
        diff_field($changes, 'Assigned To', (string)(find_user((int)($row['assigned_user_id'] ?? 0))['username'] ?? '—'), (string)(find_user((int)$data['assigned_user_id'])['username'] ?? '—'));
    }

    db()->prepare("UPDATE collections SET client_id = ?, company_name = ?, client_name = ?, mobile = ?, plan = ?, amount = ?, collection_date = ?, user_id = ?, assigned_user_id = ? WHERE id = ?")
        ->execute([$clientId ?: null, $data['company'], $data['client'], $data['mobile'], $data['plan'], $data['amount'], $data['date'], $data['user_id'], (int)$data['assigned_user_id'], $id]);

    if ($changes) {
        log_edits('collection', $id, $data['client'] . ' · ' . inr($data['amount']), $changes, $clientId ?: null);
    }
    audit_log('collection_edited', 'id=' . $id . ' amount=' . $data['amount']);
    $msg = 'Collection entry update ho gayi.';
    if ($notes) $msg .= ' ' . implode(' ', array_unique($notes));
    flash('success', $msg);
    clear_old();
    redirect('collections');
}

/* ---------- Delete ---------- */
if (is_post() && post_str('action') === 'delete_collection') {
    $id = post_int('id');
    $stmt = db()->prepare("SELECT * FROM collections WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $colRow = $stmt->fetch();
    if (!$colRow) {
        flash('error', 'Collection entry nahi mili.');
        redirect('collections');
    }
    if (!coll_can_delete($colRow)) {
        deny_access('Collection delete karne ki permission aapke paas nahi hai.');
    }
    log_edits('collection', $id, ($colRow['client_name'] ?: 'Collection') . ' · ' . inr($colRow['amount']), [
        ['field' => 'Delete Collection', 'old' => inr($colRow['amount']) . ' · ' . $colRow['collection_date'], 'new' => 'Deleted'],
    ], (int)($colRow['client_id'] ?? 0) ?: null);
    rb_push('collection', $id, ($colRow['client_name'] ?: 'Collection') . ' · ' . inr($colRow['amount']),
        ['collection' => $colRow], $colRow['collection_date'] . ' · ' . $colRow['mobile']);
    db()->prepare("DELETE FROM collections WHERE id = ?")->execute([$id]);
    audit_log('collection_deleted', 'id=' . $id);
    flash('success', 'Collection entry delete ho gayi — Recycle Bin me hai.');
    redirect('collections');
}

/* =========================================================
   Filters
   ========================================================= */
$viewUser = (int)q('user', '0');       // Brought by
$viewOwner = (int)q('assigned', '0');  // Assigned to
// DATA ISOLATION: view_all na ho to sirf apni (brought/assigned) collections
if (!$canViewAll) {
    if ($viewUser && $viewUser !== (int)$me['id']) {
        deny_access('Doosre user ki collections dekhna allowed nahi hai.');
    }
    if ($viewOwner && $viewOwner !== (int)$me['id']) {
        deny_access('Doosre user ki collections dekhna allowed nahi hai.');
    }
    $viewUser = (int)$me['id'];
    $viewOwner = 0;
}
// v2.3 — Team Leader ko apni team ki collections (scope)
if ($collScopeIds && function_exists('rp_can_view_team_scope') && rp_can_view_team_scope()) {
    $ph = implode(',', array_fill(0, count($collScopeIds), '?'));
    $scopeWhere = "(c.user_id IN ($ph) OR c.assigned_user_id IN ($ph))";
    // do baar — IN clause do jagah hai
    foreach ($collScopeIds as $v) $scopeArgs[] = $v;
    foreach ($collScopeIds as $v) $scopeArgs[] = $v;
}
$from = safe_date(q('from'));
$to = safe_date(q('to'));
$search = q('q');
$clientParam = (int)q('client', '0');
$viewUserData = $viewUser ? find_user($viewUser) : null;
if ($viewUser && !$viewUserData) $viewUser = 0;

$where = [];
$args = [];
if ($canViewAll) {
    if (!empty($scopeWhere)) {
        $where[] = $scopeWhere;
        foreach ($scopeArgs as $v) $args[] = $v;
    }
    if ($viewUser) { $where[] = "c.user_id = ?"; $args[] = $viewUser; }
    if ($viewOwner) { $where[] = "c.assigned_user_id = ?"; $args[] = $viewOwner; }
} else {
    $where[] = "(c.user_id = ? OR c.assigned_user_id = ?)";
    $args[] = (int)$me['id'];
    $args[] = (int)$me['id'];
}
if ($from) { $where[] = "c.collection_date >= ?"; $args[] = $from; }
if ($to) { $where[] = "c.collection_date <= ?"; $args[] = $to; }
if ($search !== '') {
    $where[] = "(c.client_name LIKE ? OR c.company_name LIKE ? OR c.mobile LIKE ? OR c.plan LIKE ?)";
    $like = '%' . $search . '%';
    array_push($args, $like, $like, $like, $like);
}
if ($clientParam) {
    $pcCheck = find_client($clientParam);
    if (!$pcCheck || !can_view_client($pcCheck)) {
        deny_access('Ye client aapko assigned nahi hai.');
    }
    $where[] = "c.client_id = ?"; $args[] = $clientParam;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = db()->prepare("SELECT c.*, u.username AS user_name, cb.username AS created_by_name, au.username AS assigned_name, cl.client_name AS linked_name
    FROM collections c
    LEFT JOIN users u ON u.id = c.user_id
    LEFT JOIN users cb ON cb.id = c.created_by
    LEFT JOIN users au ON au.id = c.assigned_user_id
    LEFT JOIN clients cl ON cl.id = c.client_id
    {$whereSql} ORDER BY c.collection_date DESC, c.id DESC");
$stmt->execute($args);
$collections = $stmt->fetchAll();
$filteredTotal = array_sum(array_column($collections, 'amount'));

/* ---------- CSV export ---------- */
if (q('export') === 'csv') {
    if (!$canExport) { deny_access('Export ki permission aapke paas nahi hai.'); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="collections-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['No.', 'Date', 'Company', 'Client', 'Mobile', 'Plan', 'Amount', 'Brought By', 'Assigned To', 'Client Linked'], ',', '"', '\\');
    foreach ($collections as $i => $c) {
        fputcsv($out, [$i + 1, $c['collection_date'], $c['company_name'], $c['client_name'], $c['mobile'], $c['plan'], $c['amount'],
            $c['user_name'], $c['assigned_name'], $c['client_id'] ? 'Yes' : 'No'], ',', '"', '\\');
    }
    fclose($out);
    exit;
}

/* ---------- Metric buckets (v2.4: scope ke hisaab se — TL team, HR office, Member apna) ---------- */
$bucketIds = $viewUser ? [(int)$viewUser]
    : (function_exists('rp_view_scope_ids') ? rp_view_scope_ids('collections.view_all') : []);
$collToday = collection_total_ids($bucketIds, today(), today());
$collYesterday = collection_total_ids($bucketIds, date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day')));
$collWeek = collection_total_ids($bucketIds, date('Y-m-d', strtotime('monday this week')), today());
$collMonth = collection_total_ids($bucketIds, date('Y-m-01'), today());
$collSixMonths = collection_total_ids($bucketIds, date('Y-m-01', strtotime('-5 months')), today());
$collYear = collection_total_ids($bucketIds, date('Y-01-01'), today());
$collTotal = collection_total_ids($bucketIds);

/* ---------- User totals (sirf Admin) ---------- */
$userTotals = [];
if ($canViewAll) {
    [$utScopeSql, $utScopeArgs] = function_exists('rp_view_scope_sql')
        ? rp_view_scope_sql('u.id', 'collections.view_all') : ['1=1', []];
    $stmt = db()->prepare("SELECT u.id, u.username, u.role,
        COUNT(DISTINCT c.id) AS entries,
        COALESCE(SUM(c.amount),0) AS total,
        COALESCE(SUM(CASE WHEN c.collection_date >= ? THEN c.amount ELSE 0 END),0) AS month_total
        FROM users u LEFT JOIN collections c ON c.user_id = u.id
        WHERE {$utScopeSql}
        GROUP BY u.id, u.username, u.role
        ORDER BY total DESC");
    $stmt->execute(array_merge([date('Y-m-01')], $utScopeArgs));
    $userTotals = $stmt->fetchAll();
}
$grandAll = max(1, array_sum(array_column($userTotals, 'total')));

$allUsers = db()->query("SELECT id, username, role FROM users ORDER BY username ASC")->fetchAll();

// DATA ISOLATION: client picker me sirf scope wale clients (v2.4 PDF scope)
[$cpScopeSql, $cpScopeArgs] = function_exists('rp_view_scope_sql')
    ? rp_view_scope_sql('assigned_user_id', 'clients.view_all') : ['1=1', []];
$stmt = db()->prepare("SELECT id, client_name, company_name, mobile, plan, assigned_user_id FROM clients WHERE {$cpScopeSql} ORDER BY client_name ASC");
$stmt->execute($cpScopeArgs);
$allClients = $stmt->fetchAll();

$oldData = old();
clear_old();
$openAdd = q('add') === '1' || (!empty($oldData) && empty($oldData['id']));

// Client profile se "Add Collection" prefill
$clientPrefill = null;
if ($clientParam) {
    $pc = find_client($clientParam);
    if ($pc && can_view_client($pc)) $clientPrefill = $pc;
}
$formClientId = (int)($oldData['client_id'] ?? ($clientPrefill['id'] ?? 0));

/* ---------- Edit prefill ---------- */
$editRow = null;
$editId = (int)q('edit', '0');
if ($editId) {
    $stmt = db()->prepare("SELECT * FROM collections WHERE id = ? LIMIT 1");
    $stmt->execute([$editId]);
    $editRow = $stmt->fetch() ?: null;
    if ($editRow && !coll_can_edit($editRow)) {
        deny_access('Ye collection edit karne ki permission aapke paas nahi hai.');
    }
    if (!$editRow) $editId = 0;
}
if (!empty($oldData['id'])) {
    $editRow = array_merge($editRow ?: [], $oldData);
    $editId = (int)$oldData['id'];
    $openAdd = false;
}

$pageTitle = 'Collections';
$activePage = 'collections';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Revenue</p>
    <h1>Collections</h1>
    <p class="sub"><?= e(date('F Y')) ?> · <?= count($collections) ?> entries <?= $canViewAll ? ($viewUser ? 'for ' . e($viewUserData['username'] ?? '') : 'across the team') : 'of your collections' ?></p>
  </div>
  <div class="page-actions">
    <?php if ($canExport): ?><a class="btn btn-ghost" href="<?= e(url('collections', array_filter(['user' => $viewUser ?: null, 'assigned' => $viewOwner ?: null, 'from' => $from, 'to' => $to, 'q' => $search ?: null, 'export' => 'csv']))) ?>"><?= icon('download', 15) ?> Export CSV</a><?php endif; ?>
    <?php if ($canAdd): ?>
      <button class="btn btn-primary" type="button" data-modal-open="addCollectionModal"><?= icon('plus', 16) ?> Add Collection</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($viewUserData): ?>
<div class="profile-hero mb-3">
  <div class="profile-cover" style="height:80px"></div>
  <div class="profile-body">
    <div class="profile-avatar-row">
      <span class="avatar avatar-lg" style="background: <?= e(avatar_color($viewUserData['username'])) ?>"><?= e(initials($viewUserData['username'])) ?></span>
      <div class="profile-head-info">
        <div class="profile-name" style="font-size:17px"><?= e($viewUserData['username']) ?></div>
        <div class="profile-sub">
          <?= icon('phone', 12) ?> <?= e($viewUserData['mobile']) ?>
          <span class="dot-sep">·</span>
          <?= icon('mail', 12) ?> <?= e($viewUserData['email']) ?>
          <span class="badge <?= $viewUserData['role'] === 'Admin' ? 'indigo' : (in_array($viewUserData['role'], ['Manager','Technical','HR'], true) ? 'amber' : 'blue') ?>"><?= e(rp_role_label($viewUserData['role'])) ?></span>
        </div>
      </div>
      <div class="profile-actions">
        <div class="mini-stat"><span><?= $canViewAll ? 'User Clients' : 'My Clients' ?></span><strong><?= user_clients_count($viewUser) ?></strong></div>
        <div class="mini-stat"><span>Total Collection</span><strong><?= e(short_money($collTotal)) ?></strong></div>
        <?php if ($isAdminUser && $viewUser !== (int)$me['id']): ?>
          <a class="btn btn-soft" href="<?= e(url('chats', ['user' => $viewUser])) ?>"><?= icon('chat', 15) ?> Chat</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Stats -->
<div class="grid grid-4 mb-3">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon green"><?= icon('rupee', 18) ?></div><div class="stat-label">Today</div></div>
    <div class="stat-value"><?= e(inr($collToday)) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon blue"><?= icon('calendar', 18) ?></div><div class="stat-label">Yesterday</div></div>
    <div class="stat-value"><?= e(inr($collYesterday)) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon amber"><?= icon('trending', 18) ?></div><div class="stat-label">This Week</div></div>
    <div class="stat-value"><?= e(inr($collWeek)) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon pink"><?= icon('collection', 18) ?></div><div class="stat-label">This Month</div></div>
    <div class="stat-value"><?= e(inr($collMonth)) ?></div>
  </div>
</div>

<!-- Filter bar -->
<form class="filter-bar" method="get" action="<?= e(base_url()) ?>/index.php">
  <input type="hidden" name="page" value="collections">
  <?php if ($viewUser): ?><input type="hidden" name="user" value="<?= $viewUser ?>"><?php endif; ?>
  <?php if ($viewOwner): ?><input type="hidden" name="assigned" value="<?= $viewOwner ?>"><?php endif; ?>
  <span class="label-inline">From</span>
  <input class="input" type="date" name="from" value="<?= e($from ?? '') ?>" max="<?= e(today()) ?>">
  <span class="label-inline">To</span>
  <input class="input" type="date" name="to" value="<?= e($to ?? '') ?>" max="<?= e(today()) ?>">
  <?php if ($canViewAll && !$viewUser && !$viewOwner): ?>
    <select class="select" name="user">
      <option value="">Brought by — all</option>
      <?php foreach ($allUsers as $u): ?>
        <option value="<?= (int)$u['id'] ?>"><?= e($u['username']) ?></option>
      <?php endforeach; ?>
    </select>
    <select class="select" name="assigned">
      <option value="">Assigned to — all</option>
      <?php foreach ($allUsers as $u): ?>
        <option value="<?= (int)$u['id'] ?>"><?= e($u['username']) ?></option>
      <?php endforeach; ?>
    </select>
  <?php endif; ?>
  <div class="input-icon" style="flex:1 1 180px">
    <?= icon('search', 15) ?>
    <input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search client / company…">
  </div>
  <button class="btn btn-primary btn-sm" type="submit"><?= icon('filter', 14) ?> Apply Filter</button>
  <a class="btn btn-ghost btn-sm" href="<?= e(url('collections', $viewUser ? ['user' => $viewUser] : [])) ?>"><?= icon('x', 14) ?> Clear</a>
</form>

<div class="card mb-3">
  <div class="card-head">
    <div>
      <div class="card-title"><?= icon('collection', 17) ?> Collection Entries</div>
      <div class="card-sub"><?= count($collections) ?> records · filtered total <b><?= e(inr($filteredTotal)) ?></b></div>
    </div>
    <div class="card-actions">
      <span class="badge indigo"><?= e(date('d M Y', strtotime($from ?: date('Y-01-01')))) ?> → <?= e(date('d M Y', strtotime($to ?: today()))) ?></span>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data table-compact" id="collTable">
      <thead>
        <tr>
          <th style="width:44px">No.</th><th>Date</th><th>Company</th><th>Client</th><th>Mobile</th>
          <th>Plan</th><th style="text-align:right">Amount</th><th>Brought By</th><th>Assigned To</th><th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($collections as $i => $c): ?>
        <tr>
          <td class="num"><?= $i + 1 ?></td>
          <td class="nowrap fw-600"><?= e(fmt_date($c['collection_date'])) ?></td>
          <td class="nowrap" style="max-width:150px"><div class="truncate" title="<?= e($c['company_name']) ?>"><?= e($c['company_name']) ?><?php if ($c['client_id']): ?> <a class="text-xs" href="<?= e(url('client', ['id' => $c['client_id']])) ?>" title="Client profile">↗</a><?php endif; ?></div></td>
          <td class="nowrap" style="max-width:130px"><div class="truncate" title="<?= e($c['client_name']) ?>"><?= e($c['client_name']) ?></div></td>
          <td class="nowrap"><?= e($c['mobile']) ?></td>
          <td class="plan-cell" style="max-width:110px"><div class="truncate" title="<?= e($c['plan']) ?>"><?= e($c['plan']) ?></div></td>
          <td class="money" style="text-align:right"><?= e(inr($c['amount'])) ?></td>
          <td class="nowrap text-xs" style="max-width:100px">
            <span class="badge <?= (int)$c['user_id'] === (int)$me['id'] ? 'green' : 'blue' ?>"><?= e($c['user_name'] ?: '—') ?></span>
          </td>
          <td class="nowrap text-xs" style="max-width:100px">
            <?php if ((int)($c['assigned_user_id'] ?? 0) > 0): ?>
              <span class="badge <?= (int)$c['assigned_user_id'] === (int)$me['id'] ? 'green' : '' ?>"><?= e($c['assigned_name'] ?: '—') ?></span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td>
            <div class="actions">
              <?php if (coll_can_edit($c)): ?>
                <a class="icon-btn" href="<?= e(url('collections', ['edit' => (int)$c['id']])) ?>" style="width:28px;height:28px" title="Edit"><?= icon('edit', 13) ?></a>
              <?php endif; ?>
              <?php if (coll_can_delete($c)): ?>
                <form method="post" data-confirm="Ye collection entry delete karni hai?" data-no-spinner style="display:inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_collection">
                  <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <button class="icon-btn" type="submit" style="width:28px;height:28px;color:var(--red)" title="Delete"><?= icon('trash', 13) ?></button>
                </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$collections): ?>
        <tr><td colspan="10">
          <div class="empty-state">
            <div class="es-icon"><?= icon('collection', 26) ?></div>
            <h4>Koi collection nahi mili</h4>
            <p>Date range change karein ya nayi collection add karein.</p>
            <?php if ($canAdd): ?>
              <button class="btn btn-primary btn-sm" type="button" data-modal-open="addCollectionModal"><?= icon('plus', 14) ?> Add Collection</button>
            <?php endif; ?>
          </div>
        </td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($collections): ?>
  <div class="table-foot">
    <span class="text-xs text-muted">Showing all <?= count($collections) ?> filtered entries</span>
    <span class="spacer"></span>
    <span class="text-sm">Filtered total: <strong><?= e(inr($filteredTotal)) ?></strong></span>
  </div>
  <?php endif; ?>
</div>

<div class="split-grid">
  <?php if ($canViewAll): ?>
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('users', 17) ?> User's Collection List</div>
        <div class="card-sub">Total share by team member — row par click karke us user ki entries dekhein</div>
      </div>
      <div class="card-actions"><span class="badge indigo"><?= count($userTotals) ?> users</span></div>
    </div>
    <div class="table-wrap">
      <table class="data table-compact">
        <thead><tr><th style="width:36px">No.</th><th>Username</th><th>Entries</th><th>Month</th><th style="text-align:right">Total Collection</th></tr></thead>
        <tbody>
        <?php foreach ($userTotals as $i => $ut): ?>
          <tr style="cursor:pointer" onclick="location.href='<?= e(url('collections', ['user' => $ut['id']])) ?>'" class="<?= (int)$ut['id'] === $viewUser ? 'active-row' : '' ?>">
            <td class="num"><?= $i + 1 ?></td>
            <td>
              <div class="user-cell">
                <span class="avatar avatar-xs" style="background: <?= e(avatar_color($ut['username'])) ?>"><?= e(initials($ut['username'])) ?></span>
                <span class="user-cell-meta">
                  <span class="user-cell-name"><?= e($ut['username']) ?></span>
                  <span class="user-cell-sub"><?= e($ut['role']) ?></span>
                </span>
              </div>
            </td>
            <td><span class="badge"><?= (int)$ut['entries'] ?></span></td>
            <td class="nowrap text-muted text-xs"><?= e(short_money($ut['month_total'])) ?></td>
            <td class="money" style="text-align:right">
              <?= e(inr($ut['total'])) ?>
              <div class="progress mt-2" style="height:4px;width:90px;margin-left:auto"><span style="width:<?= round((float)$ut['total'] / $grandAll * 100) ?>%"></span></div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($viewUser): ?>
      <div class="card-foot"><a class="btn btn-ghost btn-sm btn-block" href="<?= e(url('collections')) ?>"><?= icon('users', 14) ?> View all users</a></div>
    <?php endif; ?>
  </div>

  <?php endif; ?>

  <div class="stack" style="<?= $canViewAll ? '' : 'grid-column: 1 / -1' ?>">
    <div class="card">
      <div class="card-head"><div class="card-title"><?= icon('trending', 17) ?> Collection Summary</div></div>
      <div class="card-body" style="padding:8px 20px">
        <?php
        $summaryRows = [
            ['Today', $collToday, 'green'],
            ['Yesterday', $collYesterday, 'slate'],
            ['This Week', $collWeek, 'blue'],
            ['This Month', $collMonth, 'amber'],
            ['Last 6 Months', $collSixMonths, 'pink'],
            ['This Year', $collYear, 'indigo'],
            ['All Time', $collTotal, 'indigo'],
        ];
        foreach ($summaryRows as [$labelText, $amountValue, $tone]): ?>
          <div class="detail-row" style="padding:10px 0">
            <span class="dr-label"><?= e($labelText) ?></span>
            <span class="dr-value" style="text-align:right"><?= e(inr($amountValue)) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><div class="card-title"><?= icon('sparkle', 17) ?> Quick Add</div></div>
      <div class="card-body">
        <p class="text-sm text-muted mb-3">Receipt milte hi collection entry add karein — client khud CRM me link ho jayega.</p>
        <?php if ($canAdd): ?>
          <button class="btn btn-primary btn-block" type="button" data-modal-open="addCollectionModal"><?= icon('plus', 15) ?> Add Collection</button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php
/* ------- Shared form fields (add + edit) ------- */
$formMode = $editRow ? 'edit' : 'add';
$fv = [
    'date'      => $editRow ? (string)($editRow['collection_date'] ?? today()) : (string)($oldData['date'] ?? today()),
    'company'   => $editRow ? (string)($editRow['company_name'] ?? '') : (string)($oldData['company'] ?? $clientPrefill['company_name'] ?? ''),
    'client'    => $editRow ? (string)($editRow['client_name'] ?? '') : (string)($oldData['client'] ?? $clientPrefill['client_name'] ?? ''),
    'mobile'    => $editRow ? (string)($editRow['mobile'] ?? '') : (string)($oldData['mobile'] ?? $clientPrefill['mobile'] ?? ''),
    'plan'      => $editRow ? (string)($editRow['plan'] ?? '') : (string)($oldData['plan'] ?? $clientPrefill['plan'] ?? ''),
    'amount'    => $editRow ? (string)($editRow['amount'] ?? '') : (string)($oldData['amount'] ?? ''),
    'client_id' => $editRow ? (int)($editRow['client_id'] ?? 0) : (int)($oldData['client_id'] ?? ($clientPrefill['id'] ?? 0)),
    'brought'   => $editRow ? (int)($editRow['user_id'] ?? 0) : (int)($oldData['user_id'] ?? ($clientPrefill['assigned_user_id'] ?? $me['id'])),
    'assigned'  => $editRow ? (int)($editRow['assigned_user_id'] ?? 0) : (int)($oldData['assigned_user_id'] ?? ($clientPrefill['assigned_user_id'] ?? $me['id'])),
];
if ($fv['brought'] <= 0) $fv['brought'] = (int)$me['id'];
if ($fv['assigned'] <= 0) $fv['assigned'] = $fv['brought'];
if (!$canAssignOthers && !$editRow) $fv['assigned'] = $fv['brought'];
?>

<div class="modal-backdrop" id="<?= $formMode === 'edit' ? 'editCollectionModal' : 'addCollectionModal' ?>">
  <div class="modal modal-lg">
    <form method="post" id="collectionForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $formMode === 'edit' ? 'edit_collection' : 'add_collection' ?>">
      <?php if ($formMode === 'edit'): ?><input type="hidden" name="id" value="<?= (int)$editId ?>"><?php endif; ?>
      <div class="modal-head">
        <div class="stat-icon green"><?= icon('rupee', 20) ?></div>
        <div>
          <h3><?= $formMode === 'edit' ? 'Edit Collection' : 'Add Collection' ?></h3>
          <p><?= $formMode === 'edit' ? 'Entry sudharein — history Admin ko dikhegi.' : 'Client name + mobile se client khud CRM me link / create hoga.' ?></p>
        </div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="field">
            <label class="label">Date <span class="req">*</span></label>
            <input class="input" type="date" name="collection_date" value="<?= e($fv['date']) ?>" max="<?= e(today()) ?>" required>
          </div>
          <div class="field">
            <label class="label">Link Existing Client (auto-fill)</label>
            <select class="select" id="collClientPicker">
              <option value="">— Naya / manual entry —</option>
              <?php foreach ($allClients as $cl): ?>
                <option value="<?= (int)$cl['id'] ?>" <?= $fv['client_id'] === (int)$cl['id'] ? 'selected' : '' ?>
                  data-company="<?= e($cl['company_name']) ?>" data-client="<?= e($cl['client_name']) ?>"
                  data-mobile="<?= e($cl['mobile']) ?>" data-plan="<?= e($cl['plan']) ?>" data-user="<?= (int)$cl['assigned_user_id'] ?>">
                  <?= e($cl['client_name']) ?> · <?= e($cl['company_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <span class="hint">Client chunne par uska owner hi "Assigned To" banega.</span>
          </div>
          <input type="hidden" name="client_id" id="collClientId" value="<?= (int)$fv['client_id'] ?>">
          <div class="field">
            <label class="label">Company Name <span class="req">*</span></label>
            <input class="input" name="company_name" id="collCompany" required value="<?= e($fv['company']) ?>">
          </div>
          <div class="field">
            <label class="label">Client Name <span class="req">*</span></label>
            <input class="input" name="client_name" id="collClient" required value="<?= e($fv['client']) ?>">
          </div>
          <div class="field">
            <label class="label">Mobile No. <span class="req">*</span></label>
            <input class="input" name="mobile" id="collMobile" required pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric" value="<?= e($fv['mobile']) ?>">
            <span class="hint">Same mobile pehle se ho to usi client se link hoga — naya duplicate nahi banega.</span>
          </div>
          <div class="field">
            <label class="label">Plan <span class="req">*</span></label>
            <input class="input" name="plan" id="collPlan" required value="<?= e($fv['plan']) ?>">
          </div>
          <div class="field">
            <label class="label">Amount (₹) <span class="req">*</span></label>
            <input class="input" type="number" name="amount" min="1" step="0.01" required placeholder="e.g. 25000" value="<?= e($fv['amount']) ?>">
          </div>
          <div class="field">
            <label class="label">Brought By (collection kisne di) <span class="req">*</span></label>
            <?php if (!$canForOthers): ?>
              <input class="input" value="<?= e($me['username']) ?> (you)" disabled>
              <input type="hidden" name="user_id" value="<?= (int)$me['id'] ?>">
            <?php else: ?>
              <select class="select" name="user_id" required>
                <?php foreach ($allUsers as $u): ?>
                  <option value="<?= (int)$u['id'] ?>" <?= $fv['brought'] === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?><?= (int)$u['id'] === (int)$me['id'] ? ' (you)' : '' ?></option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
          </div>
          <div class="field">
            <label class="label">Assigned To (client owner)</label>
            <?php if (!$canAssignOthers): ?>
              <input class="input" value="<?= e(find_user($fv['assigned'])['username'] ?? $me['username']) ?>" disabled>
              <input type="hidden" name="assigned_user_id" value="<?= (int)$fv['assigned'] ?>">
              <span class="hint">Doosre user ko assign karna Admin setting se ON hota hai.</span>
            <?php else: ?>
              <select class="select" name="assigned_user_id">
                <?php foreach ($allUsers as $u): ?>
                  <option value="<?= (int)$u['id'] ?>" <?= $fv['assigned'] === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?><?= (int)$u['id'] === (int)$me['id'] ? ' (you)' : '' ?></option>
                <?php endforeach; ?>
              </select>
              <span class="hint">Naya client banega to is user ke naam par assign hoga.</span>
            <?php endif; ?>
          </div>
        </div>
        <div class="notice mt-3"><?= icon('shield', 14) ?><span><b>Brought By</b> = jisne payment liya · <b>Assigned To</b> = client ka owner. Dono alag-alag rakhe jaate hain, isliye user 3 laayi collection user 1 ke client par dikhegi.</span></div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> <?= $formMode === 'edit' ? 'Save Changes' : 'Submit Details' ?></button>
      </div>
    </form>
  </div>
</div>

<?php
$inlineScript = "
(function(){
  var openMap = {add: " . ($openAdd ? "'addCollectionModal'" : "null") . ", edit: " . ($formMode === 'edit' ? "'editCollectionModal'" : "null") . "};
  var key = openMap.edit ? 'edit' : (openMap.add ? 'add' : null);
  if (key && window.rpModal) window.rpModal.open(openMap[key]);
  var picker = document.getElementById('collClientPicker');
  if (picker) {
    picker.addEventListener('change', function () {
      var o = picker.options[picker.selectedIndex];
      document.getElementById('collClientId').value = picker.value || '0';
      if (!picker.value) return;
      document.getElementById('collCompany').value = o.dataset.company || '';
      document.getElementById('collClient').value = o.dataset.client || '';
      document.getElementById('collMobile').value = o.dataset.mobile || '';
      document.getElementById('collPlan').value = o.dataset.plan || '';
      var userSelect = document.querySelector('select[name=assigned_user_id]');
      if (userSelect && o.dataset.user) userSelect.value = o.dataset.user;
    });
  }
})();
";
require __DIR__ . '/../partials/footer.php';
?>

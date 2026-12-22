<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
$canEdit = can('clients.edit');
$canCreate = can('clients.create');
$canDelete = can('clients.delete');
$canExport = can('clients.export');
$isAdminUser = is_admin();
// Reassign sirf clients.assign permission se (Admin role ko hamesha true)
$canAssignOthers = can('clients.assign');

/* =========================================================
   Actions
   ========================================================= */
if (is_post()) {
    $action = post_str('action');

    if ($action === 'create') {
        if (!$canCreate) {
            flash('error', 'Aapko naya client add karne ki permission nahi hai.');
            redirect('clients');
        }
        $data = [
            'client_name'  => post_str('client_name'),
            'company_name' => post_str('company_name'),
            'mobile'       => preg_replace('/\D/', '', post_str('mobile')),
            'email'        => post_str('email'),
            'state'        => post_str('state'),
            'city'         => post_str('city'),
            'plan'         => post_str('plan'),
            'assigned'     => post_int('assigned_user_id'),
            'portal_userid'=> post_str('portal_userid'),
            'portal_pass'  => post_str('portal_password'),
        ];

        // Non-admin (ya restricted Editor) sirf khud ko assign kar sakta hai
        if (!$canAssignOthers) $data['assigned'] = (int)$me['id'];

        $errors = [];
        // Sirf Client Name + Mobile zaroori hain — baaki sab OPTIONAL
        if (!valid_alpha_name($data['client_name'])) $errors[] = 'Client name zaroori hai — sirf alphabets (min 2 characters).';
        if (!valid_mobile($data['mobile'])) $errors[] = 'Mobile number zaroori hai — 10 digit, 6-9 se shuru.';
        if ($data['email'] !== '' && !valid_email($data['email'])) $errors[] = 'Email valid nahi hai (ya ise khaali chhod dein).';
        [$state, $city, $locErr] = normalize_client_location($data['state'], $data['city']);
        if ($locErr) $errors[] = $locErr;
        $data['state'] = $state;
        $data['city']  = $city;
        if (!find_user($data['assigned'])) $data['assigned'] = (int)$me['id'];
        // Client User ID / Password OPTIONAL hain — sirf tab validate hote hain jab diye gaye hon
        if ($data['portal_userid'] !== '' && mb_strlen($data['portal_userid']) < 3) {
            $errors[] = 'Client User ID kam se kam 3 characters ka hona chahiye (ya ise khaali chhod dein).';
        }
        if ($data['portal_pass'] !== '' && mb_strlen($data['portal_pass']) < 4) {
            $errors[] = 'Client password kam se kam 4 characters ka hona chahiye (ya ise khaali chhod dein).';
        }
        if (($data['portal_userid'] === '') !== ($data['portal_pass'] === '')) {
            $errors[] = 'Client portal ke liye User ID aur Password dono bharein — ya dono khaali chhod dein.';
        }
        if (!$errors && $data['portal_userid'] !== '') {
            $stmt = db()->prepare("SELECT id FROM clients WHERE portal_userid = ? AND portal_userid <> '' LIMIT 1");
            $stmt->execute([$data['portal_userid']]);
            if ($stmt->fetchColumn()) $errors[] = 'Ye Client User ID pehle se use ho raha hai.';
        }
        // GLOBAL MOBILE LOCK — ek number poore CRM me sirf ek baar
        if (!$errors && function_exists('rp_mobile_lock_error')) {
            $lockErr = rp_mobile_lock_error($data['mobile']);
            if ($lockErr !== '') $errors[] = $lockErr;
        }
        // Extra mobile numbers (optional, ek client ke kai numbers)
        $altNorm = function_exists('rp_normalize_alt_mobiles')
            ? rp_normalize_alt_mobiles((array)($_POST['alt_mobile'] ?? []), $data['mobile'])
            : ['clean' => [], 'invalid' => []];
        $data['alt_mobiles'] = $altNorm['clean'];
        if ($altNorm['invalid']) {
            $errors[] = 'Ye extra number(s) sahi nahi hain (10 digit, 6-9 se shuru hona chahiye): ' . implode(', ', $altNorm['invalid']) . '.';
        }
        if (!$errors && function_exists('rp_alt_mobile_error')) {
            $lockErr = rp_alt_mobile_error($data['alt_mobiles']);
            if ($lockErr !== '') $errors[] = $lockErr;
        }
        // purana naam+mobile duplicate guard (agar lock off ho)
        if (!$errors) {
            $dupeErr = client_duplicate_error($data['client_name'], $data['mobile']);
            if ($dupeErr !== '') $errors[] = $dupeErr;
        }

        if ($errors) {
            back_with_error('clients', implode(' ', $errors), ['add' => 1], $data);
        }

        $hasAltCol = in_array('alt_mobiles', db_table_columns('clients'), true);
        if ($hasAltCol) {
            $stmt = db()->prepare("INSERT INTO clients (client_name, company_name, mobile, alt_mobiles, email, state, city, plan, assigned_user_id, portal_userid, portal_password, status, created_at, updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $data['client_name'], $data['company_name'], $data['mobile'], json_encode($data['alt_mobiles']),
                $data['email'], $data['state'], $data['city'], $data['plan'], $data['assigned'],
                $data['portal_userid'], $data['portal_pass'], 'New', now(), now(),
            ]);
        } else {
            $stmt = db()->prepare("INSERT INTO clients (client_name, company_name, mobile, email, state, city, plan, assigned_user_id, portal_userid, portal_password, status, created_at, updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([
                $data['client_name'], $data['company_name'], $data['mobile'], $data['email'],
                $data['state'], $data['city'], $data['plan'], $data['assigned'],
                $data['portal_userid'], $data['portal_pass'], 'New', now(), now(),
            ]);
        }
        $clientId = (int)db()->lastInsertId();

        // registry me lock kar do (primary + extras, poore CRM ke liye)
        if (function_exists('rp_sync_client_mobiles')) {
            rp_sync_client_mobiles($clientId, $data['mobile'], $data['alt_mobiles'], $data['assigned']);
        } elseif (function_exists('rp_register_mobile')) {
            rp_register_mobile($data['mobile'], $clientId, $data['assigned']);
        }

        $stmt = db()->prepare("INSERT INTO client_remarks (client_id, status, remark, remark_date, remark_time, created_by, created_at) VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$clientId, 'New', 'Client profile create hui — initial lead entry.', today(), date('H:i'), (int)$me['id'], now()]);

        log_edits('client', $clientId, $data['client_name'] . ' · ' . $data['company_name'], [
            ['field' => 'New Client', 'old' => '—', 'new' => $data['client_name'] . ' (' . $data['city'] . ', ' . $data['state'] . ')'],
        ], $clientId);
        audit_log('client_created', 'id=' . $clientId);
        flash('success', 'Client "' . $data['client_name'] . '" successfully add ho gaya.');
        clear_old();
        redirect_to(url('client', ['id' => $clientId]));
    }

    if ($action === 'update') {
        if (!$canEdit) {
            flash('error', 'Aapko clients edit karne ki permission nahi hai.');
            redirect('clients');
        }
        $id = post_int('id');
        $client = find_client($id);
        if (!$client) {
            flash('error', 'Client nahi mila.');
            redirect('clients');
        }
        // DATA ISOLATION: sirf apne (ya allowed) client hi edit ho sakte hain
        if (!can_view_client($client)) {
            deny_access('Ye client aapko assigned nahi hai, isliye edit allowed nahi hai.');
        }
        $data = [
            'id'           => $id,
            'client_name'  => post_str('client_name'),
            'company_name' => post_str('company_name'),
            'mobile'       => preg_replace('/\D/', '', post_str('mobile')),
            'email'        => post_str('email'),
            'state'        => post_str('state'),
            'city'         => post_str('city'),
            'plan'         => post_str('plan'),
            'assigned'     => post_int('assigned_user_id'),
            'portal_userid'=> post_str('portal_userid'),
            'portal_pass'  => post_str('portal_password'),
        ];
        $errors = [];
        if (!valid_alpha_name($data['client_name'])) $errors[] = 'Client name zaroori hai — sirf alphabets.';
        if (!valid_mobile($data['mobile'])) $errors[] = 'Mobile number zaroori hai — 10 digit, 6-9 se shuru.';
        if ($data['email'] !== '' && !valid_email($data['email'])) $errors[] = 'Email valid nahi hai (ya ise khaali chhod dein).';
        [$state, $city, $locErr] = normalize_client_location($data['state'], $data['city']);
        if ($locErr) $errors[] = $locErr;
        $data['state'] = $state;
        $data['city']  = $city;
        if (!find_user($data['assigned'])) $data['assigned'] = (int)$client['assigned_user_id'];
        if ($data['portal_userid'] !== '' && mb_strlen($data['portal_userid']) < 3) {
            $errors[] = 'Client User ID kam se kam 3 characters ka hona chahiye (ya khaali chhod dein).';
        }
        if ($data['portal_pass'] !== '' && mb_strlen($data['portal_pass']) < 4) {
            $errors[] = 'Client password kam se kam 4 characters ka hona chahiye (ya khaali chhod dein).';
        }
        // Password khaali = purana password hi rahega
        if ($data['portal_pass'] === '') $data['portal_pass'] = $client['portal_password'];
        // User ID khaali karne par portal login poora clear ho jayega
        if ($data['portal_userid'] === '') {
            $data['portal_pass'] = '';
        } elseif ($data['portal_pass'] === '') {
            $errors[] = 'Portal login ke liye Client Password bhi daalein (ya User ID khaali kar dein).';
        }
        // Non-admin / restricted Editor assignment change nahi kar sakta (data isolation)
        if (!$canAssignOthers) $data['assigned'] = (int)$client['assigned_user_id'];
        if (!$errors && $data['portal_userid'] !== '' && $data['portal_userid'] !== $client['portal_userid']) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM clients WHERE portal_userid = ? AND id <> ? LIMIT 1");
            $stmt->execute([$data['portal_userid'], $id]);
            if ($stmt->fetchColumn()) $errors[] = 'Ye Client User ID pehle se use ho raha hai.';
        }
        // GLOBAL MOBILE LOCK (khud ko chhod kar) — number kisi aur client ka nahi ho sakta
        if (!$errors && $data['mobile'] !== (string)$client['mobile'] && function_exists('rp_mobile_lock_error')) {
            $lockErr = rp_mobile_lock_error($data['mobile'], $id);
            if ($lockErr !== '') $errors[] = $lockErr;
        }
        // Extra mobile numbers (edit: form se poori nayi list aati hai)
        $altNormU = function_exists('rp_normalize_alt_mobiles')
            ? rp_normalize_alt_mobiles((array)($_POST['alt_mobile'] ?? []), $data['mobile'])
            : ['clean' => [], 'invalid' => []];
        $data['alt_mobiles'] = $altNormU['clean'];
        if ($altNormU['invalid']) {
            $errors[] = 'Ye extra number(s) sahi nahi hain (10 digit, 6-9 se shuru hona chahiye): ' . implode(', ', $altNormU['invalid']) . '.';
        }
        if (!$errors && function_exists('rp_alt_mobile_error')) {
            $lockErr = rp_alt_mobile_error($data['alt_mobiles'], $id);
            if ($lockErr !== '') $errors[] = $lockErr;
        }
        // DUPLICATE GUARD — same naam + same mobile (khud ko chhod kar)
        if (!$errors && ($data['mobile'] !== (string)$client['mobile'] || strcasecmp(trim($data['client_name']), trim((string)$client['client_name'])) !== 0)) {
            $dupeErr = client_duplicate_error($data['client_name'], $data['mobile'], $id);
            if ($dupeErr !== '') $errors[] = $dupeErr;
        }

        if ($errors) {
            back_with_error('clients', implode(' ', $errors), ['edit' => $id], $data);
        }

        // HISTORY ke liye purane vs naye values compare karo
        $histChanges = [];
        diff_field($histChanges, 'Client Name', $client['client_name'], $data['client_name']);
        diff_field($histChanges, 'Company', $client['company_name'], $data['company_name']);
        diff_field($histChanges, 'Mobile', $client['mobile'], $data['mobile']);
        diff_field($histChanges, 'Email', $client['email'], $data['email']);
        diff_field($histChanges, 'State', $client['state'], $data['state']);
        diff_field($histChanges, 'City', $client['city'], $data['city']);
        diff_field($histChanges, 'Plan', $client['plan'], $data['plan']);
        if ((int)$client['assigned_user_id'] !== (int)$data['assigned']) {
            $oldU = find_user((int)$client['assigned_user_id']);
            $newU = find_user((int)$data['assigned']);
            diff_field($histChanges, 'Assigned To', $oldU['username'] ?? '—', $newU['username'] ?? '—');
        }
        if ($client['portal_userid'] !== $data['portal_userid']) {
            diff_field($histChanges, 'Client User ID', $client['portal_userid'], $data['portal_userid']);
        }
        if ($client['portal_password'] !== $data['portal_pass']) {
            $histChanges[] = [
                'field' => 'Client Password',
                'old' => secret_marker((string)$client['portal_password']),
                'new' => secret_marker((string)$data['portal_pass']),
            ];
        }

        // Extra numbers ka history-diff
        $oldAlts = function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($client) : [];
        if ($oldAlts !== $data['alt_mobiles']) {
            diff_field($histChanges, 'Extra Mobiles',
                $oldAlts ? implode(', ', $oldAlts) : '—',
                $data['alt_mobiles'] ? implode(', ', $data['alt_mobiles']) : '—');
        }
        // mobile/registry sync (primary + extras)
        if (function_exists('rp_sync_client_mobiles')) {
            rp_sync_client_mobiles($id, $data['mobile'], $data['alt_mobiles'], (int)$data['assigned']);
        } elseif ($data['mobile'] !== (string)$client['mobile'] && function_exists('rp_register_mobile')) {
            try {
                db()->prepare("DELETE FROM mobile_registry WHERE client_id = ?")->execute([$id]);
            } catch (Throwable $e) {}
            rp_register_mobile($data['mobile'], $id, (int)$data['assigned']);
        }
        if (in_array('alt_mobiles', db_table_columns('clients'), true)) {
            $stmt = db()->prepare("UPDATE clients SET client_name=?, company_name=?, mobile=?, alt_mobiles=?, email=?, state=?, city=?, plan=?, assigned_user_id=?, portal_userid=?, portal_password=?, updated_at=? WHERE id=?");
            $stmt->execute([
                $data['client_name'], $data['company_name'], $data['mobile'], json_encode($data['alt_mobiles']), $data['email'],
                $data['state'], $data['city'], $data['plan'], $data['assigned'],
                $data['portal_userid'], $data['portal_pass'], now(), $id,
            ]);
        } else {
            $stmt = db()->prepare("UPDATE clients SET client_name=?, company_name=?, mobile=?, email=?, state=?, city=?, plan=?, assigned_user_id=?, portal_userid=?, portal_password=?, updated_at=? WHERE id=?");
            $stmt->execute([
                $data['client_name'], $data['company_name'], $data['mobile'], $data['email'],
                $data['state'], $data['city'], $data['plan'], $data['assigned'],
                $data['portal_userid'], $data['portal_pass'], now(), $id,
            ]);
        }
        if ($histChanges) {
            log_edits('client', $id, $data['client_name'] . ' · ' . $data['company_name'], $histChanges, $id);
        }
        audit_log('client_updated', 'id=' . $id);
        // v2.4 (PDF): purane owner ko notification — sirf client NAME, number nahi dikhega.
        if ((int)$client['assigned_user_id'] !== (int)$data['assigned']
            && (int)$client['assigned_user_id'] > 0
            && function_exists('rp_notify_user')) {
            $newUname = find_user((int)$data['assigned'])['username'] ?? 'kisi aur user';
            rp_notify_user((int)$client['assigned_user_id'],
                'Client assign change',
                'Aapka client "' . $data['client_name'] . '" ab ' . $newUname . ' ko assign kar diya gaya hai.',
                'clients', 'client_assign');
            audit_log('client_reassigned_notif', 'id=' . $id . ' from=' . (int)$client['assigned_user_id'] . ' to=' . (int)$data['assigned']);
        }
        flash('success', 'Client details update ho gayi.');
        clear_old();
        redirect_to(url('client', ['id' => $id]));
    }

    if ($action === 'delete') {
        if (!$canDelete) {
            flash('error', 'Client delete karne ki permission aapke paas nahi hai.');
            redirect('clients');
        }
        $id = post_int('id');
        $client = find_client($id);
        if ($client) {
            // RECYCLE BIN — client ke saath uska poora data snapshot
            $remarks = [];
            $colls = [];
            try {
                $st = db()->prepare("SELECT * FROM client_remarks WHERE client_id = ? ORDER BY id ASC");
                $st->execute([$id]);
                $remarks = $st->fetchAll();
                $st = db()->prepare("SELECT * FROM collections WHERE client_id = ? ORDER BY id ASC");
                $st->execute([$id]);
                $colls = $st->fetchAll();
            } catch (Throwable $e) {}

            $cascade = rp_rb_client_cascade();
            rb_push('client', $id, $client['client_name'] . ' · ' . $client['company_name'],
                [
                    'client' => $client,
                    'remarks' => $cascade ? $remarks : [],
                    'collections' => $cascade ? $colls : [],
                    'collection_ids' => array_map(fn($c) => (int)$c['id'], $colls),
                ],
                $client['mobile'] . ' · ' . count($remarks) . ' remarks, ' . count($colls) . ' collections');

            if ($cascade) {
                // poora data hi delete (restore par wapas)
                db()->prepare("DELETE FROM client_remarks WHERE client_id = ?")->execute([$id]);
                db()->prepare("DELETE FROM collections WHERE client_id = ?")->execute([$id]);
            } else {
                db()->prepare("DELETE FROM client_remarks WHERE client_id = ?")->execute([$id]);
                db()->prepare("UPDATE collections SET client_id = NULL WHERE client_id = ?")->execute([$id]);
            }
            log_edits('client', $id, $client['client_name'] . ' · ' . $client['company_name'], [
                ['field' => 'Delete Client', 'old' => $client['client_name'], 'new' => 'Deleted'],
            ], $id);
            db()->prepare("DELETE FROM clients WHERE id = ?")->execute([$id]);
            // v2.3: mobile lock registry se bhi hatao — warna number hamesha "pehle se hai" bolega
            try { db()->prepare("DELETE FROM mobile_registry WHERE client_id = ?")->execute([$id]); } catch (Throwable $e) {}
            audit_log('client_deleted', 'id=' . $id . ' name=' . $client['client_name'] . ' cascade=' . ($cascade ? '1' : '0'));
            flash('success', 'Client delete ho gaya — Recycle Bin me hai (Admin wapas la sakta hai).');
        }
        redirect('clients');
    }
}

/* ---------- CSV Export (clients.export) ---------- */
if (q('export') === 'csv') {
    if (!$canExport) deny_access('Export ki permission aapke paas nahi hai.');
    [$exSql, $exArgs] = function_exists('rp_view_scope_sql') ? rp_view_scope_sql('c.assigned_user_id', 'clients.view_all') : ['1=1', []];
    $exWhere = $exSql; $exParams = $exArgs;
    $exQ = trim((string)q('q', ''));
    if ($exQ !== '') {
        $exWhere .= " AND (c.client_name LIKE ? OR c.company_name LIKE ? OR c.mobile LIKE ? OR c.email LIKE ?)";
        $lk = '%' . $exQ . '%';
        array_push($exParams, $lk, $lk, $lk, $lk);
    }
    $stmt = db()->prepare("SELECT c.*, u.username AS assigned_name FROM clients c LEFT JOIN users u ON u.id = c.assigned_user_id WHERE {$exWhere} ORDER BY c.created_at DESC");
    $stmt->execute($exParams);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="clients-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Client Name', 'Company', 'Mobile', 'Extra Mobiles', 'Email', 'State', 'City', 'Plan', 'Status', 'Assigned To', 'Created']);
    foreach ($stmt->fetchAll() as $r) {
        $alts = function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($r) : [];
        fputcsv($out, [$r['client_name'], $r['company_name'], $r['mobile'], implode(', ', $alts), $r['email'], $r['state'], $r['city'], $r['plan'], $r['status'], $r['assigned_name'] ?? '', substr((string)($r['created_at'] ?? ''), 0, 10)]);
    }
    fclose($out);
    exit;
}

/* =========================================================
   Listing / filters
   ========================================================= */
$q = q('q');
$statusFilter = q('status');
$assignedFilter = (int)q('assigned', '0');
$seeAllClients = can_view_all_clients();   // Admin + Editor

// DATA ISOLATION (v2.4 PDF scope): Admin/Manager/Technical/HR = sab (HR view-only),
// Team Leader = sirf apni team, Team Member = sirf apne. Server-side force.
$clientScopeIds = function_exists('rp_view_scope_ids') ? rp_view_scope_ids('clients.view_all') : [];
if ($assignedFilter && $clientScopeIds && !in_array($assignedFilter, $clientScopeIds, true)) {
    $assignedFilter = 0;
} elseif ($assignedFilter && !find_user($assignedFilter)) {
    $assignedFilter = 0;
}
$sort = q('sort', 'newest');
$view = q('view', 'table');
$pageNum = max(1, (int)q('p', '1'));
$perPage = 10;

$where = [];
$args = [];
if ($q !== '') {
    $hasAltColS = in_array('alt_mobiles', db_table_columns('clients'), true);
    if ($hasAltColS) {
        $where[] = "(c.client_name LIKE ? OR c.company_name LIKE ? OR c.mobile LIKE ? OR c.alt_mobiles LIKE ? OR c.email LIKE ? OR c.portal_userid LIKE ?)";
        $like = '%' . $q . '%';
        array_push($args, $like, $like, $like, $like, $like, $like);
    } else {
        $where[] = "(c.client_name LIKE ? OR c.company_name LIKE ? OR c.mobile LIKE ? OR c.email LIKE ? OR c.portal_userid LIKE ?)";
        $like = '%' . $q . '%';
        array_push($args, $like, $like, $like, $like, $like);
    }
}
if ($statusFilter !== '') {
    $where[] = "c.status = ?";
    $args[] = $statusFilter;
}
if ($assignedFilter) {
    $where[] = "c.assigned_user_id = ?";
    $args[] = $assignedFilter;
}
// ROLE SCOPE — view scope (PDF table): HR sab dekhega (view-only), TL sirf team, Member sirf apna
if (function_exists('rp_view_scope_sql')) {
    [$scSql, $scArgs] = rp_view_scope_sql('c.assigned_user_id', 'clients.view_all');
    if ($scArgs) { $where[] = $scSql; foreach ($scArgs as $v) $args[] = $v; }
}

/* FOLLOW-UP VIEWS (PDF v2.4)
   - default      : future follow-up wale SABSE NEECHE (hide nahi), due wale sabse upar
   - follow=future: sirf future follow-ups (time ke hisaab se)
   - follow=due   : sirf due follow-ups
   - follow=all   : sab (default jaisa hi) */
$followView = (string)q('follow', '');
if (!in_array($followView, ['future', 'due', 'all'], true)) $followView = '';
$nowStr = now();
$maxExpr = function_exists('rp_follow_max_expr') ? rp_follow_max_expr('c') : "''";
$baseSort = match ($sort) {
    'oldest' => 'c.created_at ASC',
    'name' => 'c.client_name ASC',
    'status' => 'c.status ASC, c.created_at DESC',
    default => 'c.created_at DESC',
};
if ($followView === 'future') {
    $where[] = "{$maxExpr} > '{$nowStr}'";
    $orderSql = "{$maxExpr} ASC, {$baseSort}";
} elseif ($followView === 'due') {
    $where[] = "{$maxExpr} <> '' AND {$maxExpr} <= '{$nowStr}'";
    $orderSql = "{$maxExpr} ASC, {$baseSort}";
} else {
    if ($followView !== 'all' && function_exists('rp_follow_hide_sql')) {
        $where[] = rp_follow_hide_sql('c');   // 'hide' mode me hi asar; 'bottom' me 1=1
    }
    $followTop = function_exists('rp_follow_due') && setting('rp_follow_sort_top', '1') === '1'
        && (!function_exists('rp_follow_mode') || rp_follow_mode() !== 'off');
    $orderSql = $followTop
        ? "(CASE WHEN {$maxExpr} <> '' AND {$maxExpr} <= '{$nowStr}' THEN 0 WHEN {$maxExpr} > '{$nowStr}' THEN 2 ELSE 1 END) ASC, {$baseSort}"
        : $baseSort;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Future/Due follow-up counts (toolbar badges ke liye, scope ke hisaab se)
$followCounts = ['future' => 0, 'due' => 0];
try {
    [$fcSql, $fcArgs] = function_exists('rp_view_scope_sql')
        ? rp_view_scope_sql('c.assigned_user_id', 'clients.view_all') : ['1=1', []];
    $fcWhere = ($fcSql === '1=1') ? '' : "WHERE {$fcSql}";
    $fcStmt = db()->prepare("SELECT SUM(CASE WHEN {$maxExpr} > ? THEN 1 ELSE 0 END) AS f,
            SUM(CASE WHEN {$maxExpr} <> '' AND {$maxExpr} <= ? THEN 1 ELSE 0 END) AS d
            FROM clients c {$fcWhere}");
    $fcStmt->execute(array_merge([$nowStr, $nowStr], $fcArgs));
    $fcRow = $fcStmt->fetch();
    if ($fcRow) { $followCounts['future'] = (int)$fcRow['f']; $followCounts['due'] = (int)$fcRow['d']; }
} catch (Throwable $e) {}

/* v2.3 — Mobile search: number poore CRM me kahin bhi ho, owner dikhna chahiye */
$mobileHit = null;
$qDigits = preg_replace('/\D/', '', (string)$q);
if (setting('rp_search_by_mobile', '1') === '1' && strlen($qDigits) >= 7 && $view !== 'board') {
    $hit = rp_mobile_owner($qDigits);
    if ($hit['found'] && $hit['client']) {
        // Scope ke bahar ka client = "kiske paas hai" card.
        // Apna hi client ho par list me na dikhe (follow-up se hidden) = explanation card.
        $mobileHit = $hit;
        $mobileHit['mine'] = rp_can_see_user((int)($hit['client']['assigned_user_id'] ?? 0));
    }
}

$stmt = db()->prepare("SELECT COUNT(*) FROM clients c {$whereSql}");
$stmt->execute($args);
$total = (int)$stmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$pageNum = min($pageNum, $pages);
$offset = ($pageNum - 1) * $perPage;

$photoSel = in_array('photo', db_table_columns('users'), true) ? 'u.photo' : "''";
if ($view === 'board') {
    // Pipeline board me saare matching clients (pagination nahi)
    $stmt = db()->prepare("SELECT c.*, u.username AS assigned_name, {$photoSel} AS assigned_photo, {$maxExpr} AS follow_at FROM clients c
        LEFT JOIN users u ON u.id = c.assigned_user_id
        {$whereSql} ORDER BY {$orderSql}");
    $stmt->execute($args);
    $clients = $stmt->fetchAll();
} else {
    $stmt = db()->prepare("SELECT c.*, u.username AS assigned_name, {$photoSel} AS assigned_photo, {$maxExpr} AS follow_at FROM clients c
        LEFT JOIN users u ON u.id = c.assigned_user_id
        {$whereSql} ORDER BY {$orderSql} LIMIT {$perPage} OFFSET {$offset}");
    $stmt->execute($args);
    $clients = $stmt->fetchAll();
}

$allUsers = db()->query("SELECT id, username, role, status FROM users ORDER BY username ASC")->fetchAll();
if ($clientScopeIds) {
    $allUsers = array_values(array_filter($allUsers, fn($u) => in_array((int)$u['id'], $clientScopeIds, true)));
}
$statuses = status_list();

// Summary (role ke hisaab se scoped — v2.4 PDF scope)
$statusCounts = [];
[$sumSql, $sumArgs] = function_exists('rp_view_scope_sql')
    ? rp_view_scope_sql('assigned_user_id', 'clients.view_all') : ['1=1', []];
$stmtSc = db()->prepare("SELECT status, COUNT(*) c FROM clients WHERE {$sumSql} GROUP BY status");
$stmtSc->execute($sumArgs);
foreach ($stmtSc->fetchAll() as $r) $statusCounts[$r['status']] = (int)$r['c'];
$grandTotal = array_sum($statusCounts);

$baseParams = array_filter([
    'q' => $q, 'status' => $statusFilter, 'assigned' => $assignedFilter ?: null,
    'sort' => $sort !== 'newest' ? $sort : null, 'view' => $view !== 'table' ? $view : null,
    'follow' => $followView !== '' ? $followView : null,
], fn($v) => $v !== null && $v !== '');

$oldData = old();
clear_old();
$openAdd = q('add') === '1' || ($oldData && !isset($_GET['edit']));
$openEditId = (int)q('edit', '0');
$prefill = null;
if ($openEditId && $canEdit) {
    $ec = find_client($openEditId);
    if ($ec && can_view_client($ec)) {
        if ($oldData && (int)($oldData['id'] ?? 0) === $openEditId) {
            // Validation error ke baad user ke bhare hue values wapas dikhayein
            $prefill = [
                'id' => $openEditId,
                'client_name' => (string)($oldData['client_name'] ?? $ec['client_name']),
                'company_name' => (string)($oldData['company_name'] ?? $ec['company_name']),
                'mobile' => (string)($oldData['mobile'] ?? $ec['mobile']),
                'email' => (string)($oldData['email'] ?? $ec['email']),
                'state' => (string)($oldData['state'] ?? $ec['state']),
                'city' => (string)($oldData['city'] ?? $ec['city']),
                'plan' => (string)($oldData['plan'] ?? $ec['plan']),
                'assigned' => (int)($oldData['assigned'] ?? $ec['assigned_user_id']),
                'assigned_name' => '',
                'portal_userid' => (string)($oldData['portal_userid'] ?? $ec['portal_userid']),
                'portal_password' => (string)($oldData['portal_pass'] ?? $ec['portal_password']),
                'alt_mobiles' => isset($oldData['alt_mobiles']) && is_array($oldData['alt_mobiles']) ? $oldData['alt_mobiles'] : (function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($ec) : []),
            ];
        } else {
            $prefill = [
                'id' => $ec['id'], 'client_name' => $ec['client_name'], 'company_name' => $ec['company_name'],
                'mobile' => $ec['mobile'], 'email' => $ec['email'], 'state' => $ec['state'], 'city' => $ec['city'],
                'plan' => $ec['plan'], 'assigned' => $ec['assigned_user_id'],
                'assigned_name' => '',
                'portal_userid' => $ec['portal_userid'], 'portal_password' => $ec['portal_password'],
            'alt_mobiles' => function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($ec) : [],
            ];
        }
    }
}
$locations = location_data();
$locationsJson = json_encode($locations);

$pageTitle = 'Clients';
$activePage = 'clients';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Sales pipeline</p>
    <h1>Clients</h1>
    <p class="sub"><?= number_format($grandTotal) ?> <?= $seeAllClients ? 'total clients' : 'clients assigned to you' ?> · <?= number_format($total) ?> matching your filters</p>
  </div>
  <div class="page-actions">
    <div class="segmented">
      <a class="<?= $view === 'table' ? 'active' : '' ?>" href="<?= e(url('clients', array_merge($baseParams, ['view' => 'table']))) ?>"><?= icon('list', 13) ?> Table</a>
      <a class="<?= $view === 'board' ? 'active' : '' ?>" href="<?= e(url('clients', array_merge($baseParams, ['view' => 'board']))) ?>"><?= icon('grid', 13) ?> Pipeline</a>
    </div>
    <?php if ($canEdit): ?>
      <a class="btn btn-ghost" href="<?= e(url('import')) ?>"><?= icon('upload', 16) ?> Bulk Import</a>
    <?php endif; ?>
    <?php if ($canExport): ?>
    <a class="btn btn-ghost" href="<?= e(url('clients', ['export' => 'csv'])) ?>"><?= icon('download', 15) ?> Export CSV</a>
    <?php endif; ?>
    <?php if ($canCreate): ?>
    <button class="btn btn-primary" type="button" data-modal-open="addClientModal"><?= icon('plus', 16) ?> Add Client</button>
    <?php endif; ?>
  </div>
</div>

<!-- Summary -->
<div class="grid grid-4 mb-3">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon"><?= icon('clients', 18) ?></div><div class="stat-label"><?= $seeAllClients ? 'Total Clients' : 'My Clients' ?></div></div>
    <div class="stat-value"><?= number_format($grandTotal) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon amber"><?= icon('sparkle', 18) ?></div><div class="stat-label">New Leads</div></div>
    <div class="stat-value"><?= number_format((int)($statusCounts['New'] ?? 0)) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon red"><?= icon('target', 18) ?></div><div class="stat-label">Hot / Closing</div></div>
    <div class="stat-value"><?= number_format((int)($statusCounts['Hot'] ?? 0) + (int)($statusCounts['Expected Closing'] ?? 0)) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon green"><?= icon('check', 18) ?></div><div class="stat-label">Active / Completed</div></div>
    <div class="stat-value"><?= number_format((int)($statusCounts['Active'] ?? 0) + (int)($statusCounts['Completed'] ?? 0)) ?></div>
  </div>
</div>

<!-- Filters -->
<form class="filter-bar" method="get" action="<?= e(base_url()) ?>/index.php">
  <input type="hidden" name="page" value="clients">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <div class="input-icon" style="flex:1 1 230px;min-width:200px">
    <?= icon('search', 16) ?>
    <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, company, mobile, email…">
  </div>
  <select class="select" name="status">
    <option value="">All statuses</option>
    <?php foreach ($statuses as $s): ?>
      <option value="<?= e($s['name']) ?>" <?= $statusFilter === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php if ($seeAllClients): ?>
    <select class="select" name="assigned">
      <option value="">All users</option>
      <?php foreach ($allUsers as $u): ?>
        <option value="<?= (int)$u['id'] ?>" <?= $assignedFilter === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?></option>
      <?php endforeach; ?>
    </select>
  <?php endif; ?>
  <select class="select" name="sort">
    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
    <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
    <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Name A–Z</option>
    <option value="status" <?= $sort === 'status' ? 'selected' : '' ?>>By status</option>
  </select>
  <button class="btn btn-ghost btn-sm" type="submit"><?= icon('filter', 14) ?> Apply</button>
  <?php if ($q !== '' || $statusFilter !== '' || ($seeAllClients && $assignedFilter)): ?>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('clients', ['view' => $view !== 'table' ? $view : null])) ?>"><?= icon('x', 14) ?> Clear</a>
  <?php endif; ?>
</form>

<?php $fvParams = $baseParams; unset($fvParams['follow']); ?>
<div class="row" style="gap:8px;flex-wrap:wrap;margin-bottom:14px">
  <a class="btn btn-sm <?= $followView === '' || $followView === 'all' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('clients', $fvParams)) ?>"><?= icon('clients', 14) ?> All Clients</a>
  <a class="btn btn-sm <?= $followView === 'future' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('clients', array_merge($fvParams, ['follow' => 'future']))) ?>"><?= icon('clock', 14) ?> Future Follow-ups (<?= (int)$followCounts['future'] ?>)</a>
  <a class="btn btn-sm <?= $followView === 'due' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= e(url('clients', array_merge($fvParams, ['follow' => 'due']))) ?>" style="<?= $followCounts['due'] > 0 && $followView !== 'due' ? 'border-color:var(--red);color:var(--red)' : '' ?>"><?= icon('bell', 14) ?> Due Follow-ups (<?= (int)$followCounts['due'] ?>)</a>
  <?php if ($followView === 'future'): ?><span class="text-xs text-muted" style="align-self:center">Future follow-up wale clients yahan hain — koi bhi dekh sakta hai, status bhi. Time aate hi ye normal list me upar aa jayenge.</span><?php endif; ?>
</div>

<?php if ($view === 'board'): ?>
  <!-- ================= Board view ================= -->
  <div class="kanban">
    <?php foreach ($statuses as $s):
      $colClients = array_values(array_filter($clients, fn($c) => $c['status'] === $s['name']));
    ?>
      <div class="kanban-col">
        <div class="kanban-col-head">
          <span class="kc-dot" style="--c: <?= e($s['color']) ?>"></span>
          <span class="kc-name"><?= e($s['name']) ?></span>
          <span class="kc-count"><?= (int)($statusCounts[$s['name']] ?? 0) ?></span>
        </div>
        <div class="kanban-cards">
          <?php foreach ($colClients as $c): ?>
            <a class="kanban-card" href="<?= e(url('client', ['id' => $c['id']])) ?>">
              <div class="k-name"><?= e($c['client_name']) ?></div>
              <div class="k-company"><?= e($c['company_name'] !== '' ? $c['company_name'] : '—') ?></div>
              <?php if (!empty($c['follow_at'])): $fDueK = $c['follow_at'] <= now(); ?>
                <div class="text-xs" style="color:<?= $fDueK ? 'var(--red)' : 'var(--amber, #d97706)' ?>;font-weight:600;margin-bottom:4px"><?= icon('clock', 11) ?> <?= $fDueK ? 'Follow-up DUE' : 'Follow-up' ?>: <?= e(date('d M, h:i A', strtotime((string)$c['follow_at']))) ?></div>
              <?php endif; ?>
              <div class="k-foot">
                <?= avatar_html(['username' => ($c['assigned_name'] ?: 'User'), 'photo' => $c['assigned_photo'] ?? ''], 'avatar-xs') ?>
                <span class="k-plan"><?= e($c['plan'] !== '' ? mb_strimwidth($c['plan'], 0, 18, '…') : 'No plan') ?></span>
              </div>
            </a>
          <?php endforeach; ?>
          <?php if (!$colClients): ?>
            <div style="border:1px dashed var(--border);border-radius:10px;padding:14px;text-align:center;font-size:11px;color:var(--muted-2)">No clients</div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="text-xs text-muted mt-2"><?= number_format($total) ?> clients · pipeline view current filters ke hisaab se hai. Poora board dekhne ke liye filters clear karein.</p>

<?php else: ?>
  <!-- ================= Table view ================= -->
  <div class="card">
    <div class="table-wrap">
      <table class="data" id="clientsTable">
        <thead>
          <tr>
            <th style="width:44px">No.</th>
            <th>Status</th>
            <th>Client</th>
            <th>Company</th>
            <?php if ($seeAllClients): ?><th>Assigned</th><?php endif; ?>
            <th>Mobile</th>
            <th>Created</th>
            <th style="text-align:right">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($clients as $i => $c): ?>
          <tr>
            <td class="num"><?= $offset + $i + 1 ?></td>
            <td>
              <span class="pill" style="--c: <?= e(status_color($c['status'])) ?>"><?= e($c['status']) ?></span>
              <?php if (client_lock_active($c)): ?><span class="text-xs text-muted" title="<?= e(final_status_name()) ?> = final, status locked" style="margin-left:4px"><?= icon('lock', 11) ?></span><?php endif; ?>
              <?php if (!empty($c['follow_at'])): $fDue = $c['follow_at'] <= now(); ?>
                <span class="pill" title="<?= $fDue ? 'Follow-up ka time aa gaya' : 'Future follow-up — time aane par upar aa jayega' ?>" style="--c:<?= $fDue ? '#dc2626' : '#d97706' ?>;margin-left:4px"><?= icon('clock', 11) ?> <?= $fDue ? 'Due' : 'Follow-up' ?>: <?= e(date('d M, h:i A', strtotime((string)$c['follow_at']))) ?></span>
              <?php endif; ?>
            </td>
            <td>
              <a class="user-cell" href="<?= e(url('client', ['id' => $c['id']])) ?>" style="color:inherit">
                <span class="avatar avatar-sm" style="background: <?= e(avatar_color($c['client_name'])) ?>"><?= e(initials($c['client_name'])) ?></span>
                <span class="user-cell-meta">
                  <span class="user-cell-name"><?= e($c['client_name']) ?></span>
                  <span class="user-cell-sub"><?= e($c['email']) ?></span>
                </span>
              </a>
            </td>
            <td>
              <div class="cell-strong" title="<?= e($c['company_name'] !== '' ? $c['company_name'] : '—') ?>"><?= e($c['company_name'] !== '' ? $c['company_name'] : '—') ?></div>
              <?php if ($c['city'] !== '' || $c['state'] !== ''): ?>
                <div class="text-xs text-muted"><?= e(trim($c['city'] . ($c['city'] !== '' && $c['state'] !== '' ? ', ' : '') . $c['state'])) ?></div>
              <?php endif; ?>
            </td>
            <?php if ($seeAllClients): ?>
              <td class="nowrap">
                <?php if ($c['assigned_name']): ?>
                  <span class="user-cell"><?= avatar_html(['username' => $c['assigned_name'], 'photo' => $c['assigned_photo'] ?? ''], 'avatar-xs') ?><span style="font-size:12.5px"><?= e($c['assigned_name']) ?></span></span>
                <?php else: ?><span class="text-muted">—</span><?php endif; ?>
              </td>
            <?php endif; ?>
            <td class="nowrap"><?= e($c['mobile']) ?><?php $cAlts = function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($c) : []; if ($cAlts): ?> <span class="badge blue" title="Extra numbers: <?= e(implode(', ', $cAlts)) ?>" style="cursor:help">+<?= count($cAlts) ?></span><?php endif; ?></td>
            <td class="text-muted nowrap"><?= e(fmt_date($c['created_at'])) ?></td>
            <td>
              <div class="actions">
                <a class="icon-btn btn-sm" href="<?= e(url('client', ['id' => $c['id']])) ?>" title="View profile" style="width:32px;height:32px"><?= icon('eye', 15) ?></a>
                <?php if ($canEdit): ?>
                  <button class="icon-btn" type="button" style="width:32px;height:32px" title="Edit client"
                    data-edit-client='<?= e(json_encode([
                      'id' => $c['id'], 'client_name' => $c['client_name'], 'company_name' => $c['company_name'],
                      'mobile' => $c['mobile'], 'email' => $c['email'], 'state' => $c['state'], 'city' => $c['city'],
                      'plan' => $c['plan'], 'assigned' => $c['assigned_user_id'],
                      'assigned_name' => $c['assigned_name'],
                      'portal_userid' => $c['portal_userid'], 'portal_password' => $c['portal_password'],
                      'alt_mobiles' => function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($c) : [],
                    ], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'><?= icon('edit', 15) ?></button>
                <?php endif; ?>
                <?php if ($canDelete): ?>
                  <form method="post" data-confirm="Client '<?= e($c['client_name']) ?>' aur uske saare remarks delete ho jayenge. Continue?" style="display:inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button class="icon-btn" type="submit" style="width:32px;height:32px;color:var(--red)" title="Delete"><?= icon('trash', 15) ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$clients): ?>
          <tr><td colspan="<?= $seeAllClients ? 8 : 7 ?>">
            <?php if ($mobileHit):
              $mc = $mobileHit['client']; $ow = $mobileHit['owner'];
              $showOwner = setting('rp_show_owner_on_dupe', '1') === '1' && $ow;
              $mask = setting('rp_dup_mask_owner', '0') === '1';
              $isMine = !empty($mobileHit['mine']);
            ?>
            <div class="empty-state" style="max-width:480px">
              <div class="es-icon" style="background:<?= $isMine ? '#eef2ff' : '#fef2f2' ?>;color:<?= $isMine ? '#4f46e5' : '#dc2626' ?>"><?= icon($isMine ? 'clock' : 'phone', 26) ?></div>
              <?php if ($isMine): ?>
                <h4>Ye client aapka hi hai</h4>
                <p style="margin-bottom:6px">
                  <b><?= e($mc['client_name']) ?></b> (#<?= (int)$mc['id'] ?>) — ye client follow-up ki wajah se normal list me neeche hai (chhupa hua nahi). Follow-up ka time aate hi sabse upar aa jayega.
                </p>
                <p class="text-xs text-muted">Abhi kholein to pura profile dikhega.</p>
                <div class="row" style="gap:8px;justify-content:center;margin-top:8px;flex-wrap:wrap">
                  <a class="btn btn-primary btn-sm" href="<?= e(url('client', ['id' => (int)$mc['id']])) ?>"><?= icon('arrow-right', 14) ?> Client kholein</a>
                  <a class="btn btn-ghost btn-sm" href="<?= e(url('clients', ['follow' => 'future'])) ?>"><?= icon('clock', 14) ?> Future Follow-ups me dekhein</a>
                </div>
              <?php else: ?>
                <h4>Ye number <?= $showOwner ? e($ow['username']) . ' ke paas hai' : 'CRM me already hai' ?></h4>
                <p style="margin-bottom:6px">
                  <?php /* Scope ke bahar ke client ka naam/ID bilkul na dikhe — sirf "number taken" info (API mask jaisa hi standard). */ ?>
                  <?php if ($showOwner && !$mask): ?>
                    Owner: <b><?= e($ow['username']) ?></b> · <?= e(rp_role_label($ow['role'])) ?>
                  <?php elseif ($mask): ?>
                    <span class="text-xs text-muted">Owner ka naam chhupa hua hai.</span>
                  <?php endif; ?>
                </p>
                <p class="text-xs text-muted">Ek mobile number poore CRM me sirf ek baar add ho sakta hai — duplicate se bachne ke liye.</p>
              <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="empty-state">
              <div class="es-icon"><?= icon('clients', 26) ?></div>
              <h4>Koi client nahi mila</h4>
              <p>Filters change karein ya naya client add karein.</p>
              <?php if ($canCreate): ?>
              <button class="btn btn-primary btn-sm" type="button" data-modal-open="addClientModal"><?= icon('plus', 14) ?> Add Client</button>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot">
      <span class="text-xs text-muted">Showing <?= $total ? $offset + 1 : 0 ?>–<?= min($offset + $perPage, $total) ?> of <?= $total ?></span>
      <div class="pagination">
        <?php for ($p = 1; $p <= $pages; $p++): ?>
          <a class="page-btn <?= $p === $pageNum ? 'active' : '' ?>" href="<?= e(url('clients', array_merge($baseParams, ['view' => $view !== 'table' ? $view : null, 'p' => $p]))) ?>"><?= $p ?></a>
        <?php endfor; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($canCreate): ?>
<!-- ================= Add Client Modal ================= -->
<div class="modal-backdrop" id="addClientModal">
  <div class="modal modal-lg">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-head">
        <div class="stat-icon"><?= icon('user-plus', 20) ?></div>
        <div>
          <h3>Add New Client</h3>
          <p>Sirf <b>Client Name</b> aur <b>Mobile</b> zaroori hai — baaki details baad me bhi bhar sakte hain.</p>
        </div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="field">
            <label class="label">Client Name <span class="req">*</span></label>
            <input class="input" name="client_name" required pattern="[A-Za-z][A-Za-z .']{1,79}" title="Sirf alphabets aur spaces"
                   placeholder="e.g. Kunal Shah" value="<?= e($oldData['client_name'] ?? '') ?>">
            <span class="hint">Only alphabets allowed</span>
          </div>
          <div class="field">
            <label class="label">Company Name <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="company_name" maxlength="160" placeholder="e.g. Shah Textiles Pvt Ltd" value="<?= e($oldData['company_name'] ?? '') ?>">
          </div>
          <div class="field">
            <label class="label">Mobile No. <span class="req">*</span></label>
            <input class="input" name="mobile" id="addMobile" required inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10"
                   placeholder="10 digit mobile" value="<?= e($oldData['mobile'] ?? '') ?>" autocomplete="off"
                   data-mobile-check="1">
            <span class="hint">Only numbers · 10 digits · <b>poore CRM me ek hi baar</b></span>
            <div id="addMobileMsg" class="mt-2" style="font-size:12.5px"></div>
          </div>
          <div class="field full">
            <label class="label">Extra Mobile Numbers <span class="text-xs text-muted">(optional — is client ke aur numbers, max 5)</span></label>
            <div data-alt-list>
              <?php foreach ((array)($oldData['alt_mobiles'] ?? []) as $av): ?>
              <div class="alt-row" style="display:flex;gap:8px;margin-bottom:8px">
                <input class="input" name="alt_mobile[]" inputmode="numeric" maxlength="10" pattern="[6-9][0-9]{9}" placeholder="10 digit extra number" value="<?= e($av) ?>">
                <button class="icon-btn" type="button" data-alt-remove title="Hatayein"><?= icon('x', 14) ?></button>
              </div>
              <?php endforeach; ?>
            </div>
            <button class="btn btn-ghost btn-sm" type="button" data-alt-add><?= icon('plus', 13) ?> Ek aur number add karein</button>
            <span class="hint">Ye numbers bhi poore CRM me sirf ek baar add ho sakte hain.</span>
          </div>
          <div class="field">
            <label class="label">Email <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" type="email" name="email" placeholder="client@company.com" value="<?= e($oldData['email'] ?? '') ?>">
          </div>

          <div class="field">
            <label class="label">State <span class="text-xs text-muted">(optional)</span></label>
            <select class="select" name="state" id="addState"
                    data-state-select="addCity" data-cities="<?= e($locationsJson) ?>">
              <option value="">Select state</option>
              <?php foreach ($locations as $state => $cities): ?>
                <option value="<?= e($state) ?>" <?= ($oldData['state'] ?? '') === $state ? 'selected' : '' ?>><?= e($state) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="label">City <span class="text-xs text-muted">(optional)</span></label>
            <?php
              // Server-side fallback: agar JS load/fail ho jaye tab bhi city options render hon
              $addState  = (string)($oldData['state'] ?? '');
              $addCity   = (string)($oldData['city'] ?? '');
              $addCities = ($addState !== '' && isset($locations[$addState])) ? $locations[$addState] : [];
            ?>
            <select class="select" name="city" id="addCity" data-current="<?= e($addCity) ?>">
              <option value=""><?= $addState !== '' ? 'Select city' : 'Select state first' ?></option>
              <?php foreach ($addCities as $city): ?>
                <option value="<?= e($city) ?>" <?= $addCity === $city ? 'selected' : '' ?>><?= e($city) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field full">
            <label class="label">Plan Details <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="plan" maxlength="190" placeholder="e.g. Growth Plan · ₹60,000 / year" value="<?= e($oldData['plan'] ?? '') ?>">
          </div>

          <div class="field">
            <label class="label">Assign To <span class="req">*</span></label>
            <?php if (!$canAssignOthers): ?>
              <input class="input" value="<?= e($me['username']) ?> (you)" disabled>
              <input type="hidden" name="assigned_user_id" value="<?= (int)$me['id'] ?>">
              <span class="hint">Aap sirf apne naam par client add kar sakte hain</span>
            <?php else: ?>
              <select class="select" name="assigned_user_id" required>
                <?php $assignDefault = (int)($oldData['assigned'] ?? $me['id']); ?>
                <?php foreach ($allUsers as $u): ?>
                  <option value="<?= (int)$u['id'] ?>" <?= $assignDefault === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['username']) ?> · <?= e($u['role']) ?> <?= (int)$u['id'] === (int)$me['id'] ? '(you)' : '' ?></option>
                <?php endforeach; ?>
              </select>
              <span class="hint">Default: aap khud — kisi aur ko dena ho to badal dein</span>
            <?php endif; ?>
          </div>

          <div class="field">
            <label class="label">Client User ID <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="portal_userid" minlength="3" placeholder="client login id (khaali chhod sakte hain)" value="<?= e($oldData['portal_userid'] ?? '') ?>">
            <span class="hint">Client portal ke liye — baad me edit se bhi add kar sakte hain</span>
          </div>
          <div class="field">
            <label class="label">Client Password <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="portal_password" minlength="4" placeholder="client password (optional)" value="<?= e($oldData['portal_pass'] ?? '') ?>">
            <span class="hint">Blank chhodne par koi portal login set nahi hoga</span>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Add Client</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canEdit): ?>
<!-- ================= Edit Client Modal ================= -->
<div class="modal-backdrop" id="editClientModal">
  <div class="modal modal-lg">
    <form method="post" id="editClientForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" id="editId">
      <div class="modal-head">
        <div class="stat-icon amber"><?= icon('edit', 20) ?></div>
        <div>
          <h3>Edit Client</h3>
          <p>Client ki details update karein.</p>
        </div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="field">
            <label class="label">Client Name <span class="req">*</span></label>
            <input class="input" name="client_name" id="edClientName" required pattern="[A-Za-z][A-Za-z .']{1,79}">
          </div>
          <div class="field">
            <label class="label">Company Name <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="company_name" id="edCompany">
          </div>
          <div class="field">
            <label class="label">Mobile No. <span class="req">*</span></label>
            <input class="input" name="mobile" id="edMobile" required pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric">
          </div>
          <div class="field full">
            <label class="label">Extra Mobile Numbers <span class="text-xs text-muted">(optional, max 5)</span></label>
            <div id="edAltList" data-alt-list></div>
            <button class="btn btn-ghost btn-sm" type="button" data-alt-add><?= icon('plus', 13) ?> Ek aur number add karein</button>
            <span class="hint">Ye numbers bhi poore CRM me sirf ek baar add ho sakte hain.</span>
          </div>
          <div class="field">
            <label class="label">Email <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" type="email" name="email" id="edEmail">
          </div>
          <div class="field">
            <label class="label">State <span class="text-xs text-muted">(optional)</span></label>
            <select class="select" name="state" id="edState" data-state-select="edCity" data-cities="<?= e($locationsJson) ?>">
              <option value="">Select state</option>
              <?php foreach ($locations as $state => $cities): ?>
                <option value="<?= e($state) ?>"><?= e($state) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="label">City <span class="text-xs text-muted">(optional)</span></label>
            <select class="select" name="city" id="edCity"><option value="">Select city</option></select>
          </div>
          <div class="field full">
            <label class="label">Plan <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="plan" id="edPlan">
          </div>
          <div class="field">
            <label class="label">Assign To <?php if ($canAssignOthers): ?><span class="req">*</span><?php endif; ?></label>
            <?php if ($canAssignOthers): ?>
              <select class="select" name="assigned_user_id" id="edAssigned" required>
                <?php foreach ($allUsers as $u): ?>
                  <option value="<?= (int)$u['id'] ?>"><?= e($u['username']) ?> · <?= e($u['role']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input class="input" id="edAssignedLabel" value="" disabled>
              <input type="hidden" name="assigned_user_id" id="edAssigned" value="">
              <span class="hint">Client reassign karne ki permission aapke role me nahi hai</span>
            <?php endif; ?>
          </div>
          <div class="field">
            <label class="label">Client User ID <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="portal_userid" id="edPortalUserid" placeholder="khaali = koi portal login nahi">
          </div>
          <div class="field">
            <label class="label">Client Password <span class="text-xs text-muted">(optional)</span></label>
            <input class="input" name="portal_password" id="edPortalPass" placeholder="blank = unchanged">
          </div>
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

<?php
$inlineScript = "
(function(){
  if (" . ($openAdd ? 'true' : 'false') . " && window.rpModal && document.getElementById('addClientModal')) window.rpModal.open('addClientModal');

  function rpAltRow(val) {
    var d = document.createElement('div');
    d.className = 'alt-row'; d.style.cssText = 'display:flex;gap:8px;margin-bottom:8px';
    var inp = document.createElement('input');
    inp.className = 'input'; inp.name = 'alt_mobile[]'; inp.type = 'text'; inp.inputMode = 'numeric';
    inp.maxLength = 10; inp.placeholder = '10 digit extra number'; inp.value = val || '';
    inp.setAttribute('pattern', '[6-9][0-9]{9}');
    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'icon-btn'; btn.title = 'Hatayein';
    btn.setAttribute('data-alt-remove', '1'); btn.textContent = '\u2715';
    d.appendChild(inp); d.appendChild(btn);
    return d;
  }
  document.addEventListener('click', function(ev) {
    var t = ev.target;
    var add = t.closest ? t.closest('[data-alt-add]') : null;
    var rem = t.closest ? t.closest('[data-alt-remove]') : null;
    if (add) {
      var scope = add.closest('.modal') || document;
      var list = scope.querySelector('[data-alt-list]');
      if (list && list.querySelectorAll('.alt-row').length < 5) list.appendChild(rpAltRow(''));
    } else if (rem) {
      var row = rem.closest('.alt-row');
      if (row) row.remove();
    }
  });

  function fillEdit(d) {
    document.getElementById('editId').value = d.id;
    document.getElementById('edClientName').value = d.client_name;
    document.getElementById('edCompany').value = d.company_name;
    document.getElementById('edMobile').value = d.mobile;
    var edAlt = document.getElementById('edAltList');
    if (edAlt) {
      edAlt.innerHTML = '';
      (d.alt_mobiles || []).forEach(function(v) { edAlt.appendChild(rpAltRow(v)); });
    }
    document.getElementById('edEmail').value = d.email;
    document.getElementById('edPlan').value = d.plan;
    var assignEl = document.getElementById('edAssigned');
    if (assignEl) assignEl.value = d.assigned;
    var assignLabel = document.getElementById('edAssignedLabel');
    if (assignLabel) {
      var opt = assignEl && assignEl.options ? assignEl.options[assignEl.selectedIndex] : null;
      assignLabel.value = opt ? opt.text : (d.assigned_name || 'Assigned user');
    }
    document.getElementById('edPortalUserid').value = d.portal_userid;
    document.getElementById('edPortalPass').value = '';
    var st = document.getElementById('edState');
    st.value = d.state;
    st.dispatchEvent(new Event('change'));
    var cityEl = document.getElementById('edCity');
    if (cityEl) cityEl.value = d.city;
    window.rpModal.open('editClientModal');
  }

  document.querySelectorAll('[data-edit-client]').forEach(function(btn){
    btn.addEventListener('click', function(){
      fillEdit(JSON.parse(btn.getAttribute('data-edit-client')));
    });
  });

  var prefill = " . json_encode($prefill, JSON_HEX_APOS | JSON_HEX_QUOT) . ";
  if (prefill && document.getElementById('editClientModal')) {
    setTimeout(function(){ fillEdit(prefill); }, 120);
  }
})();
";
require __DIR__ . '/../partials/footer.php';
?>

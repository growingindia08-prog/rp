<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
$admin = can('users.manage');   // buttons/handler ek hi permission par (Manager ko dead buttons nahi)

/* v2.3 — Team Leader dropdown (add + edit dono modal use karte hain,
   isliye definition page ke top par hi chahiye) */
$allLeaders = [];
// Leaders dropdown sirf tab bharein jab user-manage permission ho (TL/Member ko
// non-team ke naam HTML me bhi nahi milne chahiye — PDF scope)
if (can('users.manage')) {
    try {
        $allLeaders = db()->query("SELECT id, username FROM users WHERE role IN ('Team Leader','Manager','Admin','Technical','HR') ORDER BY username ASC")->fetchAll();
    } catch (Throwable $e) {}
}                 // Admin = sab kuch
$canManage = can('users.manage');    // users add / edit / delete
$canViewTeam = can('users.view');    // team directory
$viewId = (int)q('id', '0');
// v2.4 PDF scope: TL sirf apne team ke users, Member sirf khud, HR/Manager/Tech/Admin sab
$usersScopeIds = function_exists('rp_view_scope_ids') ? rp_view_scope_ids('users.view') : [];
if ($viewId && $usersScopeIds && !in_array($viewId, $usersScopeIds, true)) {
    deny_access('Ye profile aapke scope me nahi hai (PDF role scope).');
}

if (!$admin && !$canViewTeam) {
    // DATA ISOLATION: bina permission wale sirf apna hi profile dekh sakte hain
    if ($viewId && $viewId !== (int)$me['id']) {
        deny_access('Doosre user ka profile sirf Admin dekh sakta hai.');
    }
    if (!$viewId) {
        redirect('users', ['id' => $me['id']]);
    }
}

/* =========================================================
   Per-user access overrides (sirf Admin)
   ========================================================= */
if (is_post() && post_str('action') === 'save_user_perms') {
    if (!can('users.manage')) {
        deny_access('User access badalne ki permission aapke paas nahi hai.');
    }
    $uid = post_int('user_id');
    $target = find_user($uid);
    if (!$target || $target['role'] === 'Admin') {
        flash('error', 'Is user ka access badla nahi ja sakta.');
        redirect('users');
    }
    $posted = $_POST['perm'] ?? [];
    $overrides = [];
    foreach (perm_all() as $key => $def) {
        if (!empty($def['locked'])) continue;
        $mode = (string)($posted[$key] ?? 'default');
        if ($mode === 'allow' || $mode === 'deny') $overrides[$key] = $mode;
    }
    user_save_perm_overrides($uid, $overrides);
    audit_log('user_access_saved', 'user=' . $uid . ' overrides=' . count($overrides));
    flash('success', $target['username'] . ' ka access save ho gaya — ' . count($overrides) . ' permission individually set hain.');
    redirect('users', ['access_user' => $uid]);
}

/* =========================================================
   Admin actions
   ========================================================= */
/* ---------- Profile photo upload/remove (v2.4) ---------- */
if (is_post() && post_str('action') === 'upload_photo') {
    $targetId = post_int('user_id') ?: (int)$me['id'];
    $canPhoto = ((int)$me['id'] === $targetId) || rp_is_super_admin() || can('users.manage');
    if (!$canPhoto) deny_access('Profile photo sirf khud ya Admin badal sakta hai.');
    $target = find_user($targetId);
    if (!$target) {
        flash('error', 'User nahi mila.');
        redirect('users');
    }
    if (post_str('remove') === '1') {
        if (!empty($target['photo'])) rp_delete_upload_file((string)$target['photo']);
        db()->prepare("UPDATE users SET photo = '' WHERE id = ?")->execute([$targetId]);
        audit_log('photo_removed', 'user=' . $targetId);
        flash('success', 'Profile photo hata di gayi.');
        redirect('users', ['id' => $targetId]);
    }
    $up = rp_handle_image_upload($_FILES['photo'] ?? null, 'users', 'user' . $targetId);
    if (!$up['ok']) {
        flash('error', $up['error']);
        redirect('users', ['id' => $targetId]);
    }
    if (!empty($target['photo']) && $target['photo'] !== $up['path']) {
        rp_delete_upload_file((string)$target['photo']);
    }
    db()->prepare("UPDATE users SET photo = ? WHERE id = ?")->execute([$up['path'], $targetId]);
    audit_log('photo_uploaded', 'user=' . $targetId);
    flash('success', 'Profile photo update ho gayi.');
    redirect('users', ['id' => $targetId]);
}

if (is_post() && $canManage) {
    $action = post_str('action');

    if ($action === 'create_user') {
        $data = [
            'username' => post_str('username'),
            'mobile'   => preg_replace('/\D/', '', post_str('mobile')),
            'email'    => post_str('email'),
            'userid'   => post_str('userid'),
            'password' => (string)($_POST['password'] ?? ''),
            'role'     => post_str('role'),
            'department' => mb_substr(post_str('department'), 0, 60),
            'team_id'  => post_int('team_id'),
            'team_leader_id' => post_int('team_leader_id'),
        ];
        $errors = [];
        if (!valid_alpha_name($data['username'])) $errors[] = 'Username me sirf alphabets allowed hain.';
        if (!valid_mobile($data['mobile'])) $errors[] = 'Mobile number 10 digit valid hona chahiye.';
        if (!valid_email($data['email'])) $errors[] = 'Valid email address daalein (OTP yahin aayega).';
        if (!valid_userid($data['userid'])) $errors[] = 'User ID 3–40 characters (letters, numbers, . _ -) ka hona chahiye.';
        if (strlen($data['password']) < 6) $errors[] = 'Password kam se kam 6 characters ka hona chahiye.';
        if (!in_array($data['role'], rp_all_roles(), true)) $errors[] = 'Valid role select karein.';
        if (!$errors) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE userid = ? OR email = ?");
            $stmt->execute([$data['userid'], $data['email']]);
            if ($stmt->fetchColumn()) $errors[] = 'Ye User ID ya Email pehle se registered hai.';
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('users', ['add' => 1]);
        }
        $stmt = db()->prepare("INSERT INTO users (username, mobile, email, userid, password_hash, role, status, last_seen, created_at, department, team_id, team_leader_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $data['username'], $data['mobile'], $data['email'], $data['userid'],
            password_hash($data['password'], PASSWORD_DEFAULT), $data['role'], 'Offline', null, now(),
            $data['department'], $data['team_id'], $data['team_leader_id'],
        ]);
        // agar ye leader hai aur team_id diya hai to team ka leader update
        if ($data['role'] === 'Team Leader' && $data['team_id'] > 0) {
            try { db()->prepare("UPDATE teams SET leader_id = ? WHERE id = ?")->execute([(int)db()->lastInsertId(), $data['team_id']]); } catch (Throwable $e) {}
        }
        audit_log('user_created', 'userid=' . $data['userid'] . ' role=' . $data['role']);
        flash('success', 'User "' . $data['username'] . '" create ho gaya. Ab wo OTP login use kar sakta hai.');
        redirect('users');
    }

    if ($action === 'update_user') {
        $id = post_int('id');
        $user = find_user($id);
        if (!$user) {
            flash('error', 'User nahi mila.');
            redirect('users');
        }
        $data = [
            'username' => post_str('username'),
            'mobile'   => preg_replace('/\D/', '', post_str('mobile')),
            'email'    => post_str('email'),
            'userid'   => post_str('userid'),
            'password' => (string)($_POST['password'] ?? ''),
            'role'     => post_str('role'),
            'department' => mb_substr(post_str('department'), 0, 60),
            'team_id'  => post_int('team_id'),
            'team_leader_id' => post_int('team_leader_id'),
        ];
        $errors = [];
        if (!valid_alpha_name($data['username'])) $errors[] = 'Username me sirf alphabets allowed hain.';
        if (!valid_mobile($data['mobile'])) $errors[] = 'Mobile number valid nahi hai.';
        if (!valid_email($data['email'])) $errors[] = 'Valid email daalein.';
        if (!valid_userid($data['userid'])) $errors[] = 'User ID valid nahi hai.';
        if (!in_array($data['role'], rp_all_roles(), true)) $errors[] = 'Valid role select karein.';
        if ($data['password'] !== '' && strlen($data['password']) < 6) $errors[] = 'Naya password kam se kam 6 characters ka ho.';
        if ($id === (int)$me['id'] && $data['role'] !== 'Admin') $errors[] = 'Apna hi Admin role remove nahi kar sakte.';
        if (!$errors) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE (userid = ? OR email = ?) AND id <> ?");
            $stmt->execute([$data['userid'], $data['email'], $id]);
            if ($stmt->fetchColumn()) $errors[] = 'Ye User ID ya Email kisi aur user ke paas hai.';
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('users', ['id' => $id]);
        }
        if ($data['password'] !== '') {
            db()->prepare("UPDATE users SET username=?, mobile=?, email=?, userid=?, password_hash=?, role=?, department=?, team_id=?, team_leader_id=? WHERE id=?")
                ->execute([$data['username'], $data['mobile'], $data['email'], $data['userid'], password_hash($data['password'], PASSWORD_DEFAULT), $data['role'],
                    $data['department'], $data['team_id'], $data['team_leader_id'], $id]);
        } else {
            db()->prepare("UPDATE users SET username=?, mobile=?, email=?, userid=?, role=?, department=?, team_id=?, team_leader_id=? WHERE id=?")
                ->execute([$data['username'], $data['mobile'], $data['email'], $data['userid'], $data['role'],
                    $data['department'], $data['team_id'], $data['team_leader_id'], $id]);
        }
        $histChanges = [];
        diff_field($histChanges, 'Username', $user['username'], $data['username']);
        diff_field($histChanges, 'Mobile', $user['mobile'], $data['mobile']);
        diff_field($histChanges, 'Email', $user['email'], $data['email']);
        diff_field($histChanges, 'User ID', $user['userid'], $data['userid']);
        diff_field($histChanges, 'Role', $user['role'], $data['role']);
        if ($data['password'] !== '') {
            $histChanges[] = ['field' => 'Password', 'old' => '••••••', 'new' => '•••••• (reset)'];
        }
        if ($histChanges) {
            log_edits('user', $id, $data['username'] . ' (user account)', $histChanges, null);
        }
        if ($id === (int)$me['id']) $_SESSION['role'] = $data['role'];
        audit_log('user_updated', 'id=' . $id);
        flash('success', 'User details update ho gayi.');
        redirect('users', ['id' => $id]);
    }

    if ($action === 'delete_user') {
        $id = post_int('id');
        if ($id === (int)$me['id']) {
            flash('error', 'Aap khud ko delete nahi kar sakte.');
            redirect('users');
        }
        $clientCount = user_clients_count($id);
        $stmt = db()->prepare("SELECT COUNT(*) FROM collections WHERE user_id = ?");
        $stmt->execute([$id]);
        $collCount = (int)$stmt->fetchColumn();
        if ($clientCount > 0 || $collCount > 0) {
            flash('error', 'Is user ke paas ' . $clientCount . ' clients aur ' . $collCount . ' collections hain. Pehle unhe kisi dusre user ko assign karein, tab delete karein.');
            redirect('users', ['id' => $id]);
        }
        log_edits('user', $id, 'User deleted (id ' . $id . ')', [
            ['field' => 'Delete User', 'old' => 'Active', 'new' => 'Deleted'],
        ], null);
        $uRow = db()->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $uRow->execute([$id]);
        $uRow = $uRow->fetch() ?: null;
        if ($uRow) {
            $attRows = []; $chatRows = [];
            try {
                $st = db()->prepare("SELECT * FROM attendance WHERE user_id = ? ORDER BY id ASC"); $st->execute([$id]); $attRows = $st->fetchAll();
                $st = db()->prepare("SELECT * FROM chats WHERE sender_id = ? OR receiver_id = ? ORDER BY id ASC"); $st->execute([$id, $id]); $chatRows = $st->fetchAll();
            } catch (Throwable $e) {}
            rb_push('user', $id, (string)$uRow['username'], [
                'user' => $uRow, 'attendance' => $attRows, 'chats' => $chatRows,
            ], (string)$uRow['role'] . ' · ' . count($attRows) . ' attendance');
        }
        db()->prepare("DELETE FROM attendance WHERE user_id = ?")->execute([$id]);
        db()->prepare("DELETE FROM chats WHERE sender_id = ? OR receiver_id = ?")->execute([$id, $id]);
        db()->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        audit_log('user_deleted', 'id=' . $id);
        flash('success', 'User delete ho gaya.');
        redirect('users');
    }
}

/* =========================================================
   Profile view
   ========================================================= */
if ($viewId) {
    $profile = find_user($viewId);
    if (!$profile) {
        flash('error', 'User nahi mila.');
        redirect('users');
    }
    $isOnline = in_array($viewId, active_user_ids(5), true);
    $clientCount = user_clients_count($viewId);
    $totalCollection = collection_total($viewId);
    $monthCollection = collection_total($viewId, date('Y-m-01'), today());
    $att = attendance_summary($viewId);

    $stmt = db()->prepare("SELECT c.*, r.status AS r_status, r.remark_date, r.remark_time, r.remark
        FROM clients c
        LEFT JOIN client_remarks r ON r.id = (
            SELECT x.id FROM client_remarks x WHERE x.client_id = c.id
            ORDER BY x.remark_date DESC, x.remark_time DESC, x.id DESC LIMIT 1
        )
        WHERE c.assigned_user_id = ?
        ORDER BY c.updated_at DESC");
    $stmt->execute([$viewId]);
    $userClients = $stmt->fetchAll();

    $stmt = db()->prepare("SELECT * FROM collections WHERE user_id = ? ORDER BY collection_date DESC, id DESC LIMIT 7");
    $stmt->execute([$viewId]);
    $userCollections = $stmt->fetchAll();

    $stmt = db()->prepare("SELECT * FROM attendance WHERE user_id = ? ORDER BY att_date DESC LIMIT 8");
    $stmt->execute([$viewId]);
    $attRows = $stmt->fetchAll();

    $pageTitle = $profile['username'];
    $activePage = 'users';
    require __DIR__ . '/../partials/header.php';
    ?>

    <div class="page-head">
      <div>
        <a class="link-more text-muted" href="<?= e(url('users')) ?>"><?= icon('arrow-left', 14) ?> <?= $admin ? 'Back to users' : 'Dashboard' ?></a>
        <h1 style="margin-top:6px">User Profile</h1>
        <p class="sub"><?= $admin ? 'Team member ka complete overview' : 'Aapka personal account overview' ?></p>
      </div>
      <div class="page-actions">
        <?php if ((int)$profile['id'] !== (int)$me['id']): ?>
          <a class="btn btn-primary" href="<?= e(url('chats', ['user' => $profile['id']])) ?>"><?= icon('chat', 15) ?> Chat now</a>
        <?php endif; ?>
        <?php if (function_exists('rp_is_super_admin') && rp_is_super_admin() && (int)$profile['id'] !== (int)$me['id'] && empty($_SESSION['__imp_admin'])): ?>
          <form method="post" action="<?= e(base_url()) ?>/index.php" data-confirm="Aap <?= e($profile['username']) ?> ke roop me login honge (bina password). Wapas aane ke liye banner se 'Back to Admin' dabayein. Continue?" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="switch_user">
            <input type="hidden" name="user_id" value="<?= (int)$profile['id'] ?>">
            <button class="btn btn-ghost" type="submit" title="Admin view: bina credential is user ke roop me kholein"><?= icon('refresh', 15) ?> Switch to this user</button>
          </form>
        <?php endif; ?>
        <?php if ($admin): ?>
          <button class="btn btn-ghost" type="button" onclick="openEditUser()"><?= icon('edit', 15) ?> Edit user</button>
          <?php if ((int)$profile['id'] !== (int)$me['id']): ?>
            <form method="post" data-confirm="User '<?= e($profile['username']) ?>' delete karna chahte hain?" data-no-spinner>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_user">
              <input type="hidden" name="id" value="<?= (int)$profile['id'] ?>">
              <button class="btn btn-danger" type="submit"><?= icon('trash', 15) ?> Delete</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="profile-hero mb-3">
      <div class="profile-cover"></div>
      <div class="profile-body">
        <div class="profile-avatar-row">
          <?= avatar_html($profile, 'avatar-xl') ?>
          <div class="profile-head-info">
            <div class="profile-name"><?= e($profile['username']) ?></div>
            <div class="profile-sub">
              <span class="badge <?= $profile['role'] === 'Admin' ? 'indigo' : (in_array($profile['role'], ['Manager','Technical','HR'], true) ? 'amber' : 'blue') ?>"><?= e(rp_role_label($profile['role'])) ?></span>
              <span class="presence-state <?= $isOnline ? 'online' : 'offline' ?>"><span class="att-dot <?= $isOnline ? 'green' : '' ?>" style="<?= $isOnline ? '' : 'background:#cbd5e1' ?>"></span><?= $isOnline ? 'Online now' : 'Offline' ?></span>
              <span class="dot-sep">·</span>
              <span>@<?= e($profile['userid']) ?></span>
            </div>
          </div>
          <div class="profile-actions">
            <div class="mini-stat"><span>User Clients</span><strong><?= number_format($clientCount) ?></strong></div>
            <div class="mini-stat"><span>Total Collection</span><strong><?= e(short_money($totalCollection)) ?></strong></div>
          </div>
        </div>

        <?php if ((int)$profile['id'] === (int)$me['id'] || rp_is_super_admin() || can('users.manage')): ?>
        <form method="post" enctype="multipart/form-data" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:10px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="upload_photo">
          <input type="hidden" name="user_id" value="<?= (int)$profile['id'] ?>">
          <label class="label" style="margin:0" for="photoInput">Profile photo:</label>
          <input type="file" name="photo" id="photoInput" accept=".png,.jpg,.jpeg,.webp,.gif" class="input" style="max-width:260px">
          <button class="btn btn-soft btn-sm" type="submit"><?= icon('check', 13) ?> Upload</button>
          <?php if (!empty($profile['photo'])): ?><button class="btn btn-ghost btn-sm" type="submit" name="remove" value="1">Remove</button><?php endif; ?>
        </form>
        <?php endif; ?>

        <div class="profile-stats">
          <div class="mini-stat"><span>Month Collection</span><strong><?= e(short_money($monthCollection)) ?></strong></div>
          <div class="mini-stat"><span>Present Days</span><strong class="text-green"><?= (int)$att['Present'] ?></strong></div>
          <div class="mini-stat"><span>Absent</span><strong class="text-red"><?= (int)$att['Absent'] ?></strong></div>
          <div class="mini-stat"><span>Leaves</span><strong class="text-amber"><?= (int)$att['Leave'] ?></strong></div>
        </div>
      </div>
    </div>

    <div class="split-grid">
      <div class="stack">
        <div class="card">
          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('clients', 17) ?> <?= (int)$profile['id'] === (int)$me['id'] ? 'My Clients' : e(explode(' ', $profile['username'])[0]) . "'s Clients" ?></div>
              <div class="card-sub"><?= count($userClients) ?> clients assigned</div>
            </div>
            <div class="card-actions">
              <a class="link-more" href="<?= e(url('clients', ['assigned' => $profile['id']])) ?>">Open in clients <?= icon('arrow-right', 13) ?></a>
            </div>
          </div>
          <div class="table-wrap">
            <table class="data">
              <thead><tr><th style="width:40px">No.</th><th>Status</th><th>Client</th><th>Last Update</th></tr></thead>
              <tbody>
              <?php foreach ($userClients as $i => $c): ?>
                <tr onclick="location.href='<?= e(url('client', ['id' => $c['id']])) ?>'" style="cursor:pointer">
                  <td class="num"><?= $i + 1 ?></td>
                  <td><span class="pill" style="--c: <?= e(status_color($c['r_status'] ?: $c['status'])) ?>"><?= e($c['r_status'] ?: $c['status']) ?></span></td>
                  <td>
                    <div class="user-cell">
                      <span class="avatar avatar-xs" style="background: <?= e(avatar_color($c['client_name'])) ?>"><?= e(initials($c['client_name'])) ?></span>
                      <span class="user-cell-meta">
                        <span class="user-cell-name"><?= e($c['client_name']) ?></span>
                        <span class="user-cell-sub"><?= e($c['company_name']) ?></span>
                      </span>
                    </div>
                  </td>
                  <td class="nowrap text-muted text-xs"><?= e(fmt_date($c['remark_date'] ?: $c['created_at'])) ?><div><?= e($c['remark_time'] ? fmt_time($c['remark_time']) : '') ?></div></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$userClients): ?>
                <tr><td colspan="4"><div class="empty-state" style="padding:26px"><h4>Koi client nahi</h4><p>Is user ko abhi koi client assign nahi hua.</p></div></td></tr>
              <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="card">
          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('attendance', 17) ?> Attendance</div>
              <div class="card-sub">Last 8 entries</div>
            </div>
            <div class="card-actions">
              <?php if ($admin || (int)$profile['id'] === (int)$me['id']): ?>
                <a class="btn btn-soft btn-sm" href="<?= e(url('attendance', ['user' => $profile['id']])) ?>"><?= icon('plus', 13) ?> Manage</a>
              <?php endif; ?>
            </div>
          </div>
          <div class="table-wrap">
            <table class="data table-compact">
              <thead><tr><th>Date</th><th>Day</th><th>IN</th><th>OUT</th><th>Status</th></tr></thead>
              <tbody>
              <?php foreach ($attRows as $a): ?>
                <tr>
                  <td class="nowrap"><?= e(fmt_date($a['att_date'])) ?></td>
                  <td class="text-muted"><?= e($a['day_name']) ?></td>
                  <td class="tone-<?= e(att_tone_in($a['in_time'], $a['in_cutoff'] ?? null)) ?>"><?= e(fmt_time($a['in_time'])) ?></td>
                  <td class="tone-<?= e(att_tone_out($a['out_time'], $a['out_cutoff'] ?? null)) ?>"><?= e(fmt_time($a['out_time'])) ?></td>
                  <td><span class="badge <?= $a['status'] === 'Present' ? 'green' : ($a['status'] === 'Absent' ? 'red' : 'amber') ?>"><?= e($a['status']) ?></span></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$attRows): ?><tr><td colspan="5"><p class="text-sm text-muted" style="padding:8px 0">Koi attendance record nahi.</p></td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="stack">
        <div class="card">
          <div class="card-head"><div class="card-title"><?= icon('user', 17) ?> Account Details</div></div>
          <div class="card-body">
            <div class="info-grid" style="grid-template-columns:1fr">
              <div class="info-item">
                <div class="ii-label"><?= icon('mail', 12) ?> Email</div>
                <div class="ii-value"><?= e($profile['email']) ?></div>
              </div>
              <div class="info-item">
                <div class="ii-label"><?= icon('phone', 12) ?> Mobile</div>
                <div class="ii-value"><?= e($profile['mobile']) ?></div>
              </div>
              <div class="info-item">
                <div class="ii-label"><?= icon('user', 12) ?> User ID</div>
                <div class="ii-value mono"><?= e($profile['userid']) ?></div>
              </div>
              <div class="info-item">
                <div class="ii-label"><?= icon('shield', 12) ?> Role</div>
                <div class="ii-value"><?= e($profile['role']) ?></div>
              </div>
              <div class="info-item">
                <div class="ii-label"><?= icon('calendar', 12) ?> Joined</div>
                <div class="ii-value"><?= e(fmt_date($profile['created_at'])) ?></div>
              </div>
              <div class="info-item">
                <div class="ii-label"><?= icon('clock', 12) ?> Last Seen</div>
                <div class="ii-value"><?= e($profile['last_seen'] ? time_ago($profile['last_seen']) : 'Never') ?></div>
              </div>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('collection', 17) ?> Recent Collections</div>
              <div class="card-sub">Total <?= e(inr($totalCollection)) ?></div>
            </div>
            <div class="card-actions"><a class="link-more" href="<?= e(url('collections', ['user' => $profile['id']])) ?>">All <?= icon('arrow-right', 13) ?></a></div>
          </div>
          <div class="table-wrap">
            <table class="data table-compact">
              <thead><tr><th>Date</th><th>Client</th><th style="text-align:right">Amount</th></tr></thead>
              <tbody>
              <?php foreach ($userCollections as $col): ?>
                <tr>
                  <td class="nowrap"><?= e(fmt_date($col['collection_date'])) ?></td>
                  <td><?= e($col['client_name']) ?><div class="text-xs text-muted"><?= e($col['company_name']) ?></div></td>
                  <td class="money" style="text-align:right"><?= e(inr($col['amount'])) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$userCollections): ?><tr><td colspan="3"><p class="text-sm text-muted" style="padding:8px 0">Koi collection nahi.</p></td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <?php if ($admin): ?>
    <!-- Edit user modal -->
    <div class="modal-backdrop" id="editUserModal">
      <div class="modal">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_user">
          <input type="hidden" name="id" value="<?= (int)$profile['id'] ?>">
          <div class="modal-head">
            <div class="stat-icon amber"><?= icon('edit', 20) ?></div>
            <div><h3>Edit User</h3><p>Details update karein. Password blank = unchanged.</p></div>
            <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
          </div>
          <div class="modal-body">
            <div class="form-grid">
              <div class="field">
                <label class="label">Username <span class="req">*</span></label>
                <input class="input" name="username" required pattern="[A-Za-z][A-Za-z .']{1,79}" value="<?= e($profile['username']) ?>">
              </div>
              <div class="field">
                <label class="label">Mobile No. <span class="req">*</span></label>
                <input class="input" name="mobile" required pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric" value="<?= e($profile['mobile']) ?>">
              </div>
              <div class="field">
                <label class="label">Email <span class="req">*</span></label>
                <input class="input" type="email" name="email" required value="<?= e($profile['email']) ?>">
              </div>
              <div class="field">
                <label class="label">User ID <span class="req">*</span></label>
                <input class="input" name="userid" required value="<?= e($profile['userid']) ?>">
              </div>
              <div class="field">
                <label class="label">New Password</label>
                <input class="input" type="text" name="password" minlength="6" placeholder="Blank = keep current">
              </div>
              <div class="field">
                <label class="label">Role <span class="req">*</span></label>
                <select class="select" name="role" required>
                  <?php foreach (rp_all_roles() as $r): ?>
                    <option value="<?= e($r) ?>" <?= $profile['role'] === $r ? 'selected' : '' ?>><?= e(rp_role_label($r)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label class="label">Department</label>
                <input class="input" name="department" maxlength="60" value="<?= e($profile['department'] ?? '') ?>">
              </div>
              <div class="field">
                <label class="label">Team</label>
                <select class="select" name="team_id">
                  <option value="0">— Koi team nahi —</option>
                  <?php foreach (rp_teams_all() as $t): ?>
                    <option value="<?= (int)$t['id'] ?>" <?= (int)($profile['team_id'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['team_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label class="label">Team Leader</label>
                <select class="select" name="team_leader_id">
                  <option value="0">— Koi nahi —</option>
                  <?php foreach ($allLeaders as $ld): ?>
                    <option value="<?= (int)$ld['id'] ?>" <?= (int)($profile['team_leader_id'] ?? 0) === (int)$ld['id'] ? 'selected' : '' ?>><?= e($ld['username']) ?></option>
                  <?php endforeach; ?>
                </select>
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

    <?php if ($admin): ?>
      <?php $inlineScript = "function openEditUser(){ window.rpModal.open('editUserModal'); }"; ?>
    <?php endif; ?>

    <?php require __DIR__ . '/../partials/footer.php'; ?>
    <?php
    return;
}

/* =========================================================
   Users list (admin only)
   ========================================================= */
$q = q('q');
$roleFilter = q('role');
$where = [];
$args = [];
if ($q !== '') {
    $where[] = "(username LIKE ? OR userid LIKE ? OR email LIKE ? OR mobile LIKE ?)";
    $like = '%' . $q . '%';
    array_push($args, $like, $like, $like, $like);
}
if (in_array($roleFilter, rp_all_roles(), true)) {
    $where[] = "role = ?";
    $args[] = $roleFilter;
}
// v2.4 PDF scope: list me sirf scope wale users (TL = team, HR/Manager/Tech = sab)
if ($usersScopeIds) {
    $ph = implode(',', array_fill(0, count($usersScopeIds), '?'));
    $where[] = "id IN ({$ph})";
    foreach ($usersScopeIds as $v) $args[] = $v;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = db()->prepare("SELECT * FROM users {$whereSql} ORDER BY role = 'Admin' DESC, username ASC");
$stmt->execute($args);
$users = $stmt->fetchAll();

try {
    $stmt = db()->prepare("SELECT COUNT(*) FROM users {$whereSql}");
    $stmt->execute($args);
    $totalUsers = (int)$stmt->fetchColumn();
} catch (Throwable $e) { $totalUsers = count($users); }
$onlineIds = active_user_ids(5);
$adminCount = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'Admin'")->fetchColumn();

$pageTitle = 'Users';
$activePage = 'users';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Team management</p>
    <h1>Users</h1>
    <p class="sub"><?= $totalUsers ?> team members · <?= count($onlineIds) ?> online right now</p>
  </div>
  <div class="page-actions">
    <button class="btn btn-primary" type="button" data-modal-open="addUserModal"><?= icon('user-plus', 16) ?> Add User</button>
  </div>
</div>

<div class="grid grid-4 mb-3">
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon"><?= icon('users', 18) ?></div><div class="stat-label">Total Users</div></div>
    <div class="stat-value"><?= $totalUsers ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon green"><?= icon('wifi', 18) ?></div><div class="stat-label">Online</div></div>
    <div class="stat-value"><?= count($onlineIds) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon slate"><?= icon('moon', 18) ?></div><div class="stat-label">Offline</div></div>
    <div class="stat-value"><?= max(0, $totalUsers - count($onlineIds)) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-top"><div class="stat-icon amber"><?= icon('shield', 18) ?></div><div class="stat-label">Admins</div></div>
    <div class="stat-value"><?= $adminCount ?></div>
  </div>
</div>

<form class="filter-bar" method="get" action="<?= e(base_url()) ?>/index.php">
  <input type="hidden" name="page" value="users">
  <div class="input-icon" style="flex:1 1 230px">
    <?= icon('search', 16) ?>
    <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search username, user id, email…">
  </div>
  <select class="select" name="role">
    <option value="">All roles</option>
    <?php foreach (rp_all_roles() as $r): ?>
      <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e(rp_role_label($r)) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-ghost btn-sm" type="submit"><?= icon('filter', 14) ?> Apply</button>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="data">
      <thead>
        <tr><th style="width:44px">No.</th><th>User</th><th>User ID</th><th>Mobile</th><th>Role</th><th>Status</th><th>Clients</th><th>Collection</th><th style="text-align:right">Actions</th></tr>
      </thead>
      <tbody>
      <?php foreach ($users as $i => $u):
        $online = in_array((int)$u['id'], $onlineIds, true);
        $uClients = user_clients_count((int)$u['id']);
        $uCollection = collection_total((int)$u['id']);
      ?>
        <tr>
          <td class="num"><?= $i + 1 ?></td>
          <td>
            <a class="user-cell" href="<?= e(url('users', ['id' => $u['id']])) ?>" style="color:inherit">
              <div class="avatar-wrap">
                <?= avatar_html($u, 'avatar-sm') ?>
                <span class="online-dot <?= $online ? '' : 'off' ?>"></span>
              </div>
              <span class="user-cell-meta">
                <span class="user-cell-name"><?= e($u['username']) ?></span>
                <span class="user-cell-sub"><?= e($u['email']) ?></span>
              </span>
            </a>
          </td>
          <td class="mono text-xs">@<?= e($u['userid']) ?></td>
          <td class="nowrap"><?= e($u['mobile']) ?></td>
          <td>
            <span class="badge <?= $u['role'] === 'Admin' ? 'indigo' : (in_array($u['role'], ['Manager','Technical','HR'], true) ? 'amber' : 'blue') ?>"><?= e(rp_role_label($u['role'])) ?></span>
            <?php $__ov = $u['role'] === 'Admin' ? 0 : user_perm_override_count((int)$u['id']); ?>
            <?php if ($__ov > 0): ?><span class="badge green" title="<?= $__ov ?> custom permissions"><?= icon('shield', 11) ?> <?= $__ov ?></span><?php endif; ?>
          </td>
          <td><span class="badge <?= $online ? 'green' : '' ?>"><?= $online ? 'Online' : 'Offline' ?></span></td>
          <td><a href="<?= e(url('clients', ['assigned' => $u['id']])) ?>" class="fw-600"><?= $uClients ?></a></td>
          <td class="money"><?= e(short_money($uCollection)) ?></td>
          <td>
            <div class="actions">
              <?php if ($admin && $u['role'] !== 'Admin'): ?>
                <a class="icon-btn" href="<?= e(url('users', ['access_user' => $u['id']])) ?>" style="width:32px;height:32px" title="Access control"><?= icon('shield', 15) ?></a>
              <?php endif; ?>
              <a class="icon-btn" href="<?= e(url('chats', ['user' => $u['id']])) ?>" style="width:32px;height:32px" title="Chat"><?= icon('chat', 15) ?></a>
              <?php if (function_exists('rp_is_super_admin') && rp_is_super_admin() && (int)$u['id'] !== (int)$me['id'] && empty($_SESSION['__imp_admin'])): ?>
                <form method="post" action="<?= e(base_url()) ?>/index.php" data-confirm="Aap <?= e($u['username']) ?> ke roop me login honge (bina password). Continue?" style="display:inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="switch_user">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <button class="icon-btn" type="submit" style="width:32px;height:32px" title="Switch to this user (Admin view)"><?= icon('refresh', 15) ?></button>
                </form>
              <?php endif; ?>
              <button class="icon-btn" type="button" style="width:32px;height:32px" title="View profile"
                onclick="location.href='<?= e(url('users', ['id' => $u['id']])) ?>'"><?= icon('eye', 15) ?></button>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$users): ?>
        <tr><td colspan="9"><div class="empty-state"><div class="es-icon"><?= icon('users', 26) ?></div><h4>Koi user nahi mila</h4><p>Search change karein ya naya user add karein.</p></div></td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add user modal -->
<div class="modal-backdrop" id="addUserModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_user">
      <div class="modal-head">
        <div class="stat-icon"><?= icon('user-plus', 20) ?></div>
        <div><h3>Add New User</h3><p>User email par OTP jayega — sahi email daalein.</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="field">
            <label class="label">Username <span class="req">*</span></label>
            <input class="input" name="username" required pattern="[A-Za-z][A-Za-z .']{1,79}" placeholder="e.g. Amit Mehta">
            <span class="hint">Only alphabets</span>
          </div>
          <div class="field">
            <label class="label">Mobile No. <span class="req">*</span></label>
            <input class="input" name="mobile" required pattern="[6-9][0-9]{9}" maxlength="10" inputmode="numeric" placeholder="10 digit mobile">
            <span class="hint">Only numbers</span>
          </div>
          <div class="field">
            <label class="label">Email <span class="req">*</span></label>
            <input class="input" type="email" name="email" required placeholder="user@company.com">
          </div>
          <div class="field">
            <label class="label">User ID <span class="req">*</span></label>
            <input class="input" name="userid" required minlength="3" placeholder="login id">
          </div>
          <div class="field">
            <label class="label">Password <span class="req">*</span></label>
            <input class="input" type="text" name="password" required minlength="6" placeholder="min 6 characters">
          </div>
          <div class="field">
            <label class="label">Role <span class="req">*</span></label>
            <select class="select" name="role" required>
              <?php foreach (rp_all_roles() as $r): ?>
                <option value="<?= e($r) ?>" <?= $r === 'Team Member' ? 'selected' : '' ?>><?= e(rp_role_label($r)) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">Manager / Technical / HR = Admin jaisa · Team Leader = apni team</span>
          </div>
          <div class="field">
            <label class="label">Department</label>
            <input class="input" name="department" maxlength="60" placeholder="Sales / Support / Accounts…">
          </div>
          <div class="field">
            <label class="label">Team</label>
            <select class="select" name="team_id">
              <option value="0">— Koi team nahi —</option>
              <?php foreach (rp_teams_all() as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= e($t['team_name']) ?><?= $t['leader_name'] ? ' · TL: ' . e($t['leader_name']) : '' ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label class="label">Team Leader</label>
            <select class="select" name="team_leader_id">
              <option value="0">— Koi nahi —</option>
              <?php foreach ($allLeaders as $ld): ?>
                <option value="<?= (int)$ld['id'] ?>"><?= e($ld['username']) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">Team Leader ko sirf apne members ka data dikhta hai.</span>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Create User</button>
      </div>
    </form>
  </div>
</div>

<?php
/* ---------------- Per-user access modal (Admin) ---------------- */
$accessUser = null;
$accId = (int)q('access_user', '0');
if ($admin && $accId > 0) {
    $accUser = find_user($accId);
    if ($accUser && $accUser['role'] !== 'Admin') $accessUser = $accUser;
}
?>
<?php if ($accessUser): ?>
  <?php
    $ov = user_perm_override_count((int)$accessUser['id']);
    $overrides = user_perm_override_count((int)$accessUser['id']) ? (function () use ($accessUser) { return user_perm_overrides((int)$accessUser['id']); })() : [];
    $groups = perm_definitions();
  ?>
  <div class="modal-backdrop" id="accessModal">
    <div class="modal" style="max-width:720px">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_user_perms">
        <input type="hidden" name="user_id" value="<?= (int)$accessUser['id'] ?>">
        <div class="modal-head">
          <div class="stat-icon indigo"><?= icon('shield', 20) ?></div>
          <div>
            <h3><?= e($accessUser['username']) ?> ka access</h3>
            <p><?= e($accessUser['role']) ?> · <?= e($accessUser['userid']) ?> — Default = role wala rule, Allow/Deny sirf is user par</p>
          </div>
          <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
        </div>
        <div class="modal-body" style="max-height:60vh;overflow:auto">
          <?php foreach ($groups as $gKey => $group): ?>
            <div class="perm-group">
              <div class="perm-group-head"><strong><?= e($group['label']) ?></strong></div>
              <?php foreach ($group['perms'] as $pKey => $p): ?>
                <?php
                  $locked = !empty($p['locked']);
                  $cur = $overrides[$pKey] ?? 'default';
                  $roleDefault = perm_role_value($pKey, $accessUser['role']) ? 'Allow' : 'Deny';
                ?>
                <div class="perm-row" style="grid-template-columns:minmax(0,1fr) auto">
                  <div>
                    <div class="perm-name"><?= e($p['label']) ?></div>
                    <div class="perm-desc"><?= e($p['desc']) ?></div>
                  </div>
                  <?php if ($locked): ?>
                    <span class="badge">Sirf Admin</span>
                  <?php else: ?>
                    <div class="row" style="gap:4px;flex-wrap:nowrap">
                      <?php foreach (['default' => 'Default', 'allow' => 'Allow', 'deny' => 'Deny'] as $val => $lbl): ?>
                        <label class="chip" style="cursor:pointer;height:30px;font-size:11.5px;padding:0 9px">
                          <input type="radio" name="perm[<?= e($pKey) ?>]" value="<?= $val ?>" <?= $cur === $val ? 'checked' : '' ?> style="margin:0">
                          <?= $lbl ?><?= $val === 'default' ? ' (' . $roleDefault . ')' : '' ?>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
          <p class="text-xs text-muted mt-2" style="margin-bottom:0">“Default” chunne par is user par role ka rule lagega (Editor/User matrix). Abhi <?= (int)$ov ?> permission individually set hain.</p>
        </div>
        <div class="modal-foot">
          <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Access</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php
$inlineScript = q('add') === '1' ? "window.rpModal && window.rpModal.open('addUserModal');" : '';
if ($accessUser) $inlineScript .= " window.rpModal && window.rpModal.open('accessModal');";
require __DIR__ . '/../partials/footer.php';
?>

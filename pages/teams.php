<?php
/**
 * Teams — Team Leader + Members
 * Admin/Manager/Tech/HR sab manage kar sakte hain.
 */
if (!defined('CRM_APP')) { exit; }
$me = current_user();
// v2.4 PDF: Teams page sabko (view), manage sirf Admin/Manager. TL/Member sirf apni team.
$canManage = can('teams.manage');
$isLeader  = (($me['role'] ?? '') === 'Team Leader');
if (!can('teams.view')) {
    deny_access('Teams page ka access aapko nahi hai (Settings → Access & Roles).');
}
// TL + Team Member sirf apni team dekhenge
$myTeamOnly = ($isLeader || (($me['role'] ?? '') === 'Team Member')) ? (int)($me['team_id'] ?? 0) : 0;

/* ---------------- Actions ---------------- */
if (is_post()) {
    $action = post_str('action');

    if ($action === 'save_team') {
        if (!$canManage) deny_access('Team banane/edit karne ki permission nahi hai.');
        $id     = post_int('id');
        $name   = mb_substr(trim(post_str('team_name')), 0, 100);
        $leader = post_int('leader_id');
        $desc   = mb_substr(post_str('description'), 0, 255);
        $status = post_str('status') === 'Inactive' ? 'Inactive' : 'Active';
        $errors = [];
        if (mb_strlen($name) < 2) $errors[] = 'Team ka naam kam se kam 2 characters ka ho.';
        if ($leader > 0 && !find_user($leader)) $leader = 0;
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('teams');
        }
        if ($id > 0) {
            db()->prepare("UPDATE teams SET team_name=?, leader_id=?, description=?, status=? WHERE id=?")
                ->execute([$name, $leader, $desc, $status, $id]);
            flash('success', 'Team update ho gayi.');
            audit_log('team_updated', 'id=' . $id);
        } else {
            db()->prepare("INSERT INTO teams (team_name, leader_id, description, status, created_at) VALUES (?,?,?,?,?)")
                ->execute([$name, $leader, $desc, $status, now()]);
            $id = (int)db()->lastInsertId();
            flash('success', 'Nayi team ban gayi.');
            audit_log('team_created', 'id=' . $id);
        }
        // leader ko team assign karo (agar chuna hai)
        if ($leader > 0) {
            db()->prepare("UPDATE users SET team_id = ? WHERE id = ?")->execute([$id, $leader]);
        }
        redirect('teams');
    }

    if ($action === 'delete_team') {
        if (!$canManage) deny_access('Team delete karne ki permission nahi hai.');
        $id = post_int('id');
        $t = null;
        try {
            $stmt = db()->prepare("SELECT * FROM teams WHERE id = ?"); $stmt->execute([$id]); $t = $stmt->fetch() ?: null;
        } catch (Throwable $e) {}
        if ($t) {
            if (function_exists('rb_push')) {
                $members = db()->prepare("SELECT * FROM users WHERE team_id = ?"); $members->execute([$id]);
                rb_push('team', $id, (string)$t['team_name'], ['team' => $t, 'members' => $members->fetchAll()], 'Team · ' . (int)$t['id']);
            }
            db()->prepare("UPDATE users SET team_id = 0 WHERE team_id = ?")->execute([$id]);
            db()->prepare("DELETE FROM teams WHERE id = ?")->execute([$id]);
            audit_log('team_deleted', 'id=' . $id);
            flash('success', 'Team delete ho gayi — members unassigned ho gaye. Recycle Bin me hai.');
        }
        redirect('teams');
    }

    if ($action === 'move_member') {
        if (!$canManage) deny_access('Member add/remove karne ki permission nahi hai.');
        $uid    = post_int('user_id');
        $teamId = post_int('team_id');
        $leader = post_int('team_leader_id');
        $u = find_user($uid);
        if (!$u) { flash('error', 'User nahi mila.'); redirect('teams'); }
        db()->prepare("UPDATE users SET team_id = ?, team_leader_id = ? WHERE id = ?")
            ->execute([$teamId, $leader, $uid]);
        audit_log('team_member_moved', 'user=' . $uid . ' team=' . $teamId . ' tl=' . $leader);
        flash('success', $u['username'] . ' ki team update ho gayi.');
        redirect('teams', ['id' => $teamId]);
    }
}

/* ---------------- Data ---------------- */
$editId = post_int('edit_team_id') ?: (int)q('edit', '0');
$editTeam = null;
if ($editId > 0) {
    try { $s = db()->prepare("SELECT * FROM teams WHERE id = ?"); $s->execute([$editId]); $editTeam = $s->fetch() ?: null; } catch (Throwable $e) {}
}

$teams = rp_teams_all();
$isMemberRole = ((($me['role'] ?? '') === 'Team Member'));
if ($myTeamOnly > 0) {
    $teams = array_values(array_filter($teams, fn($t) => (int)$t['id'] === $myTeamOnly));
} elseif ($isLeader || $isMemberRole) {
    $teams = [];
}

// har team ke members
$teamMembers = [];
$unassigned = [];
try {
    $all = db()->query("SELECT id, username, userid, role, team_id, team_leader_id, status, department FROM users ORDER BY role ASC, username ASC")->fetchAll();
} catch (Throwable $e) { $all = []; }
// v2.4: TL/Member ko sirf apni team ke members dikhen (unassigned list bhi nahi)
if ($isLeader || $isMemberRole) {
    $all = array_values(array_filter($all, fn($u) => $myTeamOnly > 0 && (int)$u['team_id'] === $myTeamOnly));
}
foreach ($all as $u) {
    $tid = (int)$u['team_id'];
    if ($tid > 0) $teamMembers[$tid][] = $u;
    else $unassigned[] = $u;
}
$leaders = [];
foreach ($all as $u) {
    if (in_array($u['role'], ['Team Leader', 'Manager', 'Admin'], true)) $leaders[] = $u;
}

$pageTitle = 'Teams';
$activePage = 'teams';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Team structure</p>
    <h1>Teams &amp; Reporting</h1>
    <p class="sub">Team Leader ko sirf apne members ka data dikhta hai — Manager/Technical/HR ko poora CRM.</p>
  </div>
  <?php if ($canManage): ?>
  <div class="page-actions">
    <button class="btn btn-primary" type="button" onclick="rpModal.open('teamModal')"><?= icon('plus', 16) ?> New Team</button>
  </div>
  <?php endif; ?>
</div>

<div class="notice" style="margin-bottom:16px">
  <?= icon('shield', 15) ?>
  <span><b>Hierarchy:</b> Admin · Manager · Technical · HR → poora CRM (Admin jaisa) &nbsp;|&nbsp;
  <b>Team Leader</b> → sirf apne team members &nbsp;|&nbsp; <b>Team Member</b> → sirf apna data.
  Kaun "Admin jaisa" hai wo <a href="<?= e(url('settings', ['tab' => 'roles'])) ?>">Settings → Roles &amp; Teams</a> se badal sakte hain.</span>
</div>

<div class="grid grid-3 mt-2" style="gap:16px">
<?php foreach ($teams as $t): $tid = (int)$t['id']; $members = $teamMembers[$tid] ?? []; ?>
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('users', 17) ?> <?= e($t['team_name']) ?></div>
        <div class="card-sub">
          <?= $t['leader_name'] ? 'TL: <b>' . e($t['leader_name']) . '</b>' : '<span class="text-muted">Leader assign nahi</span>' ?>
          · <?= count($members) ?> members
          <?php if ($t['status'] !== 'Active'): ?><span class="badge red" style="margin-left:6px">Inactive</span><?php endif; ?>
        </div>
      </div>
      <?php if ($canManage): ?>
      <div class="row" style="gap:2px">
        <button class="icon-btn" type="button" title="Edit team"
          onclick='rpTeamEdit(<?= json_encode(['id'=>$tid,'name'=>$t['team_name'],'leader'=>(int)$t['leader_id'],'desc'=>$t['description'],'status'=>$t['status']], JSON_UNESCAPED_UNICODE) ?>)'><?= icon('edit', 14) ?></button>
        <form method="post" data-confirm="Team delete karein? Members unassigned ho jayenge." data-no-spinner>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete_team">
          <input type="hidden" name="id" value="<?= $tid ?>">
          <button class="icon-btn" type="submit" style="color:var(--red)" title="Delete"><?= icon('trash', 14) ?></button>
        </form>
      </div>
      <?php endif; ?>
    </div>
    <div class="card-body" style="padding:6px 0">
      <?php if (!$members): ?>
        <p class="text-sm text-muted" style="padding:14px 18px;margin:0">Abhi koi member nahi. "Member add" se jodein.</p>
      <?php endif; ?>
      <?php foreach ($members as $m): ?>
        <div class="team-mem">
          <span class="avatar" style="width:28px;height:28px;font-size:10.5px;flex:0 0 auto"><?= e(strtoupper(mb_substr($m['username'], 0, 1))) ?></span>
          <span class="team-mem-meta">
            <span class="team-mem-name">
              <?= e($m['username']) ?>
              <?php if ((int)$m['id'] === (int)$t['leader_id']): ?><span class="role-pill indigo">TL</span><?php endif; ?>
            </span>
            <span class="team-mem-role"><?= e(rp_role_label((string)$m['role'])) ?><?= $m['department'] ? ' · ' . e($m['department']) : '' ?></span>
          </span>
          <?php if ($canManage): ?>
          <form method="post" style="margin:0;flex:0 0 auto">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="move_member">
            <input type="hidden" name="user_id" value="<?= (int)$m['id'] ?>">
            <input type="hidden" name="team_id" value="0">
            <input type="hidden" name="team_leader_id" value="0">
            <button class="icon-btn" type="submit" title="Team se hatao" style="width:24px;height:24px"><?= icon('x', 12) ?></button>
          </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($canManage): ?>
      <div style="padding:10px 18px">
        <form method="post" class="row" style="gap:6px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="move_member">
          <input type="hidden" name="team_id" value="<?= $tid ?>">
          <input type="hidden" name="team_leader_id" value="<?= (int)$t['leader_id'] ?>">
          <select class="select" name="user_id" style="flex:1;font-size:12.5px;padding:7px 10px">
            <option value="">Member add karein…</option>
            <?php foreach ($unassigned as $u): ?>
              <option value="<?= (int)$u['id'] ?>"><?= e($u['username']) ?> · <?= e(rp_role_label((string)$u['role'])) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-soft btn-sm" type="submit"><?= icon('plus', 13) ?></button>
        </form>
      </div>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>

<?php if (!$teams): ?>
  <div class="card" style="grid-column:1/-1">
    <div class="card-body" style="text-align:center;padding:40px">
      <div style="font-size:34px;margin-bottom:8px">👥</div>
      <h3 style="margin:0 0 6px">Abhi koi team nahi bani</h3>
      <p class="text-sm text-muted">Pehli team banayein, phir usme Team Leader aur members jodein.</p>
      <button class="btn btn-primary mt-3" type="button" onclick="rpModal.open('teamModal')"><?= icon('plus', 16) ?> New Team</button>
    </div>
  </div>
<?php endif; ?>
</div>

<?php if ($unassigned && $canManage): ?>
<div class="card mt-4">
  <div class="card-head">
    <div><div class="card-title"><?= icon('user', 17) ?> Team ke bahar ke users (<?= count($unassigned) ?>)</div>
      <div class="card-sub">Inko kisi team me add karein — warna ye sirf apna data dekhenge</div></div>
  </div>
  <div class="table-wrap">
    <table class="data table-compact">
      <thead><tr><th>User</th><th>Role</th><th>Department</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($unassigned as $u): ?>
        <tr>
          <td><b><?= e($u['username']) ?></b><div class="text-xs text-muted">@<?= e($u['userid']) ?></div></td>
          <td><span class="role-pill <?= e(rp_role_tone((string)$u['role'])) ?>"><?= e(rp_role_label((string)$u['role'])) ?></span></td>
          <td><?= $u['department'] ? e($u['department']) : '<span class="text-muted">—</span>' ?></td>
          <td><span class="badge <?= $u['status'] === 'Active' ? 'green' : '' ?>"><?= e($u['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<!-- Team modal -->
<div class="modal-backdrop" id="teamModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_team">
      <input type="hidden" name="id" id="teamId" value="0">
      <div class="modal-head">
        <div class="stat-icon indigo"><?= icon('users', 20) ?></div>
        <div><h3 id="teamModalTitle">New Team</h3><p>Team ka naam, leader aur description</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="field">
            <label class="label">Team Name <span class="req">*</span></label>
            <input class="input" name="team_name" id="teamName" required maxlength="100" placeholder="e.g. Sales Team A">
          </div>
          <div class="field">
            <label class="label">Team Leader</label>
            <select class="select" name="leader_id" id="teamLeader">
              <option value="0">— Baad me —</option>
              <?php foreach ($leaders as $ld): ?>
                <option value="<?= (int)$ld['id'] ?>"><?= e($ld['username']) ?> · <?= e(rp_role_label((string)$ld['role'])) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field full">
            <label class="label">Description</label>
            <input class="input" name="description" id="teamDesc" maxlength="255" placeholder="kaam kya karti hai ye team">
          </div>
          <div class="field">
            <label class="label">Status</label>
            <select class="select" name="status" id="teamStatus">
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Team</button>
      </div>
    </form>
  </div>
</div>

<script>
function rpTeamEdit(d) {
  document.getElementById('teamModalTitle').textContent = 'Edit Team';
  document.getElementById('teamId').value = d.id;
  document.getElementById('teamName').value = d.name;
  document.getElementById('teamLeader').value = d.leader;
  document.getElementById('teamDesc').value = d.desc || '';
  document.getElementById('teamStatus').value = d.status || 'Active';
  rpModal.open('teamModal');
}
</script>
<?php endif; ?>
<?php require __DIR__ . '/../partials/footer.php'; ?>

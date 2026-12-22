<?php
/**
 * Staff Directory — office ki phone book + kaun kis team me hai
 * Scope (PDF v2.4): HR = poora office, TL = apni team, Member = sirf khud.
 */
if (!defined('CRM_APP')) { exit; }
$me = current_user();

$q = trim((string)q('q', ''));
$dept = trim((string)q('dept', ''));

// users.status sirf presence (Active/Offline) hai — directory me sab users dikhenge,
// online/offline badge alag se last_seen se aata hai. Filter sirf role-scope ka hai.
$where = ["1=1"];
$args  = [];
if ($q !== '') {
    $where[] = "(u.username LIKE ? OR u.userid LIKE ? OR u.mobile LIKE ? OR u.email LIKE ?)";
    $like = '%' . $q . '%';
    array_push($args, $like, $like, $like, $like);
}
if ($dept !== '') { $where[] = "u.department = ?"; $args[] = $dept; }
// v2.4 PDF scope: HR poora office, Team Leader sirf apni team, Team Member sirf khud
if (function_exists('rp_view_scope_sql')) {
    [$dirScopeSql, $dirScopeArgs] = rp_view_scope_sql('u.id', 'users.view');
    if ($dirScopeArgs) { $where[] = $dirScopeSql; foreach ($dirScopeArgs as $v) $args[] = $v; }
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

try {
    $stmt = db()->prepare("SELECT u.id, u.username, u.userid, u.mobile, u.email, u.role, u.department, u.status, u.last_seen,
            t.team_name, l.username AS leader_name
        FROM users u
        LEFT JOIN teams t ON t.id = u.team_id
        LEFT JOIN users l ON l.id = u.team_leader_id
        {$whereSql}
        ORDER BY FIELD(u.role,'Admin','Manager','Technical','HR','Team Leader','Team Member'), u.username ASC");
    $stmt->execute($args);
    $people = $stmt->fetchAll();
} catch (Throwable $e) {
    $stmt = db()->prepare("SELECT u.id, u.username, u.userid, u.mobile, u.email, u.role, u.department, u.status, u.last_seen, '' AS team_name, '' AS leader_name FROM users u {$whereSql} ORDER BY u.username");
    $stmt->execute($args);
    $people = $stmt->fetchAll();
}

$depts = [];
try {
    // Department list bhi role-scope me hi (Member ko poore office ke dept na dikhein)
    $dw = ["1=1"]; $da = [];
    if (function_exists('rp_view_scope_sql')) {
        [$dsSql, $dsArgs] = rp_view_scope_sql('id', 'users.view');
        if ($dsArgs) { $dw[] = $dsSql; $da = $dsArgs; }
    }
    $stD = db()->prepare("SELECT DISTINCT department FROM users WHERE " . implode(' AND ', $dw) . " AND department <> '' ORDER BY department");
    $stD->execute($da);
    foreach ($stD->fetchAll() as $r) $depts[] = $r['department'];
} catch (Throwable $e) {}

$onlineIds = function_exists('active_user_ids') ? active_user_ids(5) : [];

$pageTitle = 'Directory';
$activePage = 'directory';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Team</p>
    <h1>Staff Directory</h1>
    <p class="sub"><?= count($people) ?> log · kaun kis team me, kaun online</p>
  </div>
</div>

<form class="filter-bar" method="get" action="<?= e(base_url()) ?>/index.php">
  <input type="hidden" name="page" value="directory">
  <div class="input-icon" style="flex:1 1 240px">
    <?= icon('search', 16) ?>
    <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Naam, user id, mobile, email…">
  </div>
  <?php if ($depts): ?>
  <select class="select" name="dept" onchange="this.form.submit()">
    <option value="">Saare departments</option>
    <?php foreach ($depts as $d): ?>
      <option value="<?= e($d) ?>" <?= $dept === $d ? 'selected' : '' ?>><?= e($d) ?></option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <button class="btn btn-ghost btn-sm" type="submit"><?= icon('filter', 14) ?> Filter</button>
</form>

<div class="grid grid-3" style="gap:14px">
<?php foreach ($people as $p): $isOn = in_array((int)$p['id'], array_map('intval', $onlineIds), true); ?>
  <div class="card">
    <div class="card-body" style="padding:16px 18px">
      <div class="row" style="gap:12px;align-items:flex-start">
        <div class="avatar" style="width:42px;height:42px;font-size:15px;background:var(--primary-soft);color:var(--primary-700)">
          <?= e(strtoupper(mb_substr($p['username'], 0, 1))) ?>
        </div>
        <div style="flex:1;min-width:0">
          <div style="font-weight:700;font-size:14px"><?= e($p['username']) ?></div>
          <div class="text-xs text-muted">@<?= e($p['userid']) ?></div>
          <div style="margin-top:6px;display:flex;gap:5px;flex-wrap:wrap">
            <span class="role-pill <?= e(rp_role_tone((string)$p['role'])) ?>"><?= e(rp_role_label((string)$p['role'])) ?></span>
            <?php if ($p['department']): ?><span class="role-pill slate"><?= e($p['department']) ?></span><?php endif; ?>
          </div>
        </div>
        <span class="badge <?= $isOn ? 'green' : '' ?>" title="<?= $isOn ? 'Online' : 'Offline' ?>"><?= $isOn ? 'Online' : 'Offline' ?></span>
      </div>
      <div class="detail-row mt-3" style="padding-top:10px;border-top:1px solid var(--border)">
        <span class="dr-label"><?= icon('phone', 12) ?> Mobile</span>
        <span class="dr-value"><a href="tel:<?= e($p['mobile']) ?>"><?= e($p['mobile']) ?></a></span>
      </div>
      <?php if ($p['email']): ?>
      <div class="detail-row">
        <span class="dr-label"><?= icon('mail', 12) ?> Email</span>
        <span class="dr-value" style="font-size:12px"><a href="mailto:<?= e($p['email']) ?>"><?= e($p['email']) ?></a></span>
      </div>
      <?php endif; ?>
      <?php if (!empty($p['team_name'])): ?>
      <div class="detail-row">
        <span class="dr-label"><?= icon('users', 12) ?> Team</span>
        <span class="dr-value"><?= e($p['team_name']) ?><?= $p['leader_name'] ? ' · TL ' . e($p['leader_name']) : '' ?></span>
      </div>
      <?php endif; ?>
      <?php if (function_exists('rp_is_super_admin') && rp_is_super_admin() && (int)$p['id'] !== (int)$me['id'] && empty($_SESSION['__imp_admin'])): ?>
      <form method="post" action="<?= e(base_url()) ?>/index.php" data-confirm="Aap <?= e($p['username']) ?> ke roop me login honge (bina password). Wapas aane ke liye upar banner se 'Back to Admin' dabayein. Continue?" class="mt-3" style="padding-top:10px;border-top:1px solid var(--border)">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="switch_user">
        <input type="hidden" name="user_id" value="<?= (int)$p['id'] ?>">
        <button class="btn btn-ghost btn-sm" type="submit" style="width:100%" title="Admin view: bina credential is user ke roop me kholein"><?= icon('refresh', 14) ?> Switch to this user</button>
      </form>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$people): ?>
  <div class="card" style="grid-column:1/-1"><div class="card-body" style="text-align:center;padding:36px">
    <p class="text-muted">Koi user nahi mila.</p>
  </div></div>
<?php endif; ?>
</div>

<?php require __DIR__ . '/../partials/footer.php'; ?>

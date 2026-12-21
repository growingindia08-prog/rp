<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
$pageTitle = 'Dashboard';
$activePage = 'dashboard';

$isAdminUser   = is_admin();
$isEditorUser  = is_editor();
$seeAllClients = can_view_all_clients();     // Admin + Editor
$seeTeamStats  = can_view_team_stats();      // Admin only
$myId          = (int)$me['id'];
$monthStart    = date('Y-m-01');
$weekStart     = date('Y-m-d', strtotime('monday this week'));
$yearStart     = date('Y-01-01');

/* =========================================================
   CLIENT STATS  (v2.4 PDF scope: Manager/Tech/HR sab, TL sirf team, Member sirf apna)
   ========================================================= */
[$clScopeSql, $clScopeArgs] = function_exists('rp_view_scope_sql')
    ? rp_view_scope_sql('assigned_user_id', 'clients.view_all') : ['1=1', []];
$statusCounts = [];
$stmt = db()->prepare("SELECT status, COUNT(*) AS c FROM clients WHERE {$clScopeSql} GROUP BY status");
$stmt->execute($clScopeArgs);
foreach ($stmt->fetchAll() as $r) {
    $statusCounts[$r['status']] = (int)$r['c'];
}
$totalClients  = array_sum($statusCounts);
$statuses      = status_list();
$activeClients = (int)($statusCounts['Active'] ?? 0) + (int)($statusCounts['Completed'] ?? 0);
$hotLeads      = (int)($statusCounts['Hot'] ?? 0) + (int)($statusCounts['Prospect'] ?? 0) + (int)($statusCounts['Expected Closing'] ?? 0);

$stmt = db()->prepare("SELECT COUNT(*) FROM clients WHERE {$clScopeSql} AND created_at >= ?");
$stmt->execute(array_merge($clScopeArgs, [$monthStart . ' 00:00:00']));
$newThisMonth = (int)$stmt->fetchColumn();

/* =========================================================
   USERS + TEAM ATTENDANCE  (sirf Admin)
   ========================================================= */
$totalUsers = $activeNow = $offlineUsers = $notMarked = 0;
$attToday = ['Present' => 0, 'Absent' => 0, 'Leave' => 0];
$team = [];
$onlineIds = [];
if ($seeTeamStats) {
    // v2.4: TL ko sirf apni team ke numbers (attendance scope), HR/Manager/Tech ko office-wide
    [$attScopeSql, $attScopeArgs] = function_exists('rp_view_scope_sql')
        ? rp_view_scope_sql('id', 'attendance.view_all') : ['1=1', []];
    [$attCntSql, $attCntArgs] = function_exists('rp_view_scope_sql')
        ? rp_view_scope_sql('user_id', 'attendance.view_all') : ['1=1', []];

    $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE {$attScopeSql}");
    $stmt->execute($attScopeArgs);
    $totalUsers = (int)$stmt->fetchColumn();

    $onlineIds = active_user_ids(5);
    if ($attScopeArgs) {
        $onlineIds = array_values(array_intersect($onlineIds, array_map('intval', $attScopeArgs)));
    }
    $activeNow  = count($onlineIds);
    $offlineUsers = max(0, $totalUsers - $activeNow);

    $stmt = db()->prepare("SELECT status, COUNT(*) c FROM attendance WHERE att_date = ? AND {$attCntSql} GROUP BY status");
    $stmt->execute(array_merge([today()], $attCntArgs));
    foreach ($stmt->fetchAll() as $r) $attToday[$r['status']] = (int)$r['c'];
    $notMarked = max(0, $totalUsers - array_sum($attToday));

    $stmt = db()->prepare("SELECT * FROM users WHERE {$attScopeSql} ORDER BY status = 'Active' DESC, username ASC LIMIT 6");
    $stmt->execute($attScopeArgs);
    $team = $stmt->fetchAll();
}

/* =========================================================
   MY ATTENDANCE  (non-admin ko apni hi)
   ========================================================= */
$myAttSummary = attendance_summary($myId);
$stmt = db()->prepare("SELECT * FROM attendance WHERE user_id = ? AND att_date = ? LIMIT 1");
$stmt->execute([$myId, today()]);
$myTodayAtt = $stmt->fetch() ?: null;

/* =========================================================
   COLLECTIONS  (Admin = team, baaki = sirf apni)
   ========================================================= */
$collScopeIds = function_exists('rp_view_scope_ids') ? rp_view_scope_ids('collections.view_all') : [$myId];
$collToday     = collection_total_ids($collScopeIds, today(), today());
$collWeek      = collection_total_ids($collScopeIds, $weekStart, today());
$collMonth     = collection_total_ids($collScopeIds, $monthStart, today());
$collYear      = collection_total_ids($collScopeIds, $yearStart, today());
$collTotal     = collection_total_ids($collScopeIds);
$myCollectionMonth = collection_total($myId, $monthStart, today());

/* =========================================================
   RECENT CLIENTS (scoped — v2.4 PDF scope)
   ========================================================= */
[$rcScopeSql, $rcScopeArgs] = function_exists('rp_view_scope_sql')
    ? rp_view_scope_sql('c.assigned_user_id', 'clients.view_all') : ['1=1', []];
$dashPhotoSel = in_array('photo', db_table_columns('users'), true) ? 'u.photo AS assigned_photo' : "'' AS assigned_photo";
$stmt = db()->prepare("SELECT c.*, u.username AS assigned_name, {$dashPhotoSel} FROM clients c
    LEFT JOIN users u ON u.id = c.assigned_user_id
    WHERE {$rcScopeSql} ORDER BY c.created_at DESC LIMIT 7");
$stmt->execute($rcScopeArgs);
$recentClients = $stmt->fetchAll();

/* =========================================================
   EVENTS (visibility ke hisaab se — All / Personal / Selected)
   ========================================================= */
[$evScope, $evParams] = event_scope_sql((int)$me['id'], 'e');
$stmt = db()->prepare("SELECT e.*, u.username AS by_name FROM events e LEFT JOIN users u ON u.id = e.created_by
    WHERE e.event_date = ? AND {$evScope} ORDER BY e.event_time ASC");
$stmt->execute(array_merge([today()], $evParams));
$todayEvents = event_filter_rows($stmt->fetchAll(), (int)$me['id']);

$stmt = db()->prepare("SELECT e.*, u.username AS by_name FROM events e LEFT JOIN users u ON u.id = e.created_by
    WHERE e.event_date > ? AND {$evScope} ORDER BY e.event_date ASC, e.event_time ASC LIMIT 12");
$stmt->execute(array_merge([today()], $evParams));
$upcomingEvents = array_slice(event_filter_rows($stmt->fetchAll(), (int)$me['id']), 0, 4);

/* =========================================================
   7-day trend (scoped)
   ========================================================= */
$trend = [];
$maxTrend = 0;
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $v = collection_total_ids($collScopeIds, $d, $d);
    $maxTrend = max($maxTrend, $v);
    $trend[] = ['date' => $d, 'value' => $v];
}

/* =========================================================
   TOP PERFORMERS + RECENT REMARKS (sirf Admin ko team-wide)
   ========================================================= */
$performers = [];
$maxPerformer = 1;
if ($seeTeamStats) {
    [$pfScopeSql, $pfScopeArgs] = function_exists('rp_view_scope_sql')
        ? rp_view_scope_sql('u.id', 'collections.view_all') : ['1=1', []];
    $stmt = db()->prepare("SELECT u.id, u.username, u.role, COALESCE(SUM(c.amount),0) AS total
        FROM users u LEFT JOIN collections c ON c.user_id = u.id AND c.collection_date >= ?
        WHERE {$pfScopeSql}
        GROUP BY u.id, u.username, u.role ORDER BY total DESC LIMIT 5");
    $stmt->execute(array_merge([$monthStart], $pfScopeArgs));
    $performers = $stmt->fetchAll();
    $maxPerformer = max(1, ...array_map(fn($p) => (float)$p['total'], $performers ?: [['total' => 0]]));
}

// v2.4: hamesha scope ke hisaab se (TL = team, Member = apna, HR/Manager/Tech = sab)
[$rrScopeSql, $rrScopeArgs] = function_exists('rp_view_scope_sql')
    ? rp_view_scope_sql('c.assigned_user_id', 'clients.view_all') : ['1=1', []];
$stmt = db()->prepare("SELECT r.*, c.client_name, c.id AS cid, u.username AS by_name
    FROM client_remarks r JOIN clients c ON c.id = r.client_id
    LEFT JOIN users u ON u.id = r.created_by
    WHERE {$rrScopeSql}
    ORDER BY r.remark_date DESC, r.remark_time DESC, r.id DESC LIMIT 6");
$stmt->execute($rrScopeArgs);
$recentRemarks = $stmt->fetchAll();

/* =========================================================
   v2.3 — DUE FOLLOW-UPS + MERI TASKS + ACTIVITY
   ========================================================= */
$dueFollows = function_exists('rp_due_followups') ? rp_due_followups($myId, 6) : [];
$myTasks = [];
try {
    $st = db()->prepare("SELECT t.*, c.client_name FROM tasks t LEFT JOIN clients c ON c.id = t.client_id
        WHERE t.assigned_to = ? AND t.status IN ('Open','Doing') ORDER BY
        CASE t.priority WHEN 'Urgent' THEN 0 WHEN 'High' THEN 1 WHEN 'Normal' THEN 2 ELSE 3 END,
        t.due_date ASC LIMIT 5");
    $st->execute([$myId]);
    $myTasks = $st->fetchAll();
} catch (Throwable $e) {}
$myOpenTasks = count($myTasks);
$activity = ($seeTeamStats && function_exists('rp_activity_recent')) ? rp_activity_recent(8) : [];
$annCount = 0;
$latestAnn = null;
try {
    $annCount = (int)db()->query("SELECT COUNT(*) FROM announcements")->fetchColumn();
    $annSt = db()->prepare("SELECT a.*, u.username FROM announcements a LEFT JOIN users u ON u.id = a.created_by
        WHERE a.audience = 'all' OR a.team_id = ? ORDER BY a.pinned DESC, a.id DESC LIMIT 1");
    $annSt->execute([(int)($me['team_id'] ?? 0)]);
    $latestAnn = $annSt->fetch() ?: null;
} catch (Throwable $e) {}

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', $me['username'])[0];

require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow"><?= $seeTeamStats ? 'Live overview' : 'Your workspace' ?></p>
    <h1><?= e($greeting) ?>, <?= e($firstName) ?> 👋</h1>
    <p class="sub"><?= e(date('l, d F Y')) ?> · <?= $seeTeamStats ? 'Aapke CRM ka aaj ka complete snapshot' : 'Aapka personal CRM snapshot' ?></p>
  </div>
  <div class="page-actions">
    <a class="btn btn-ghost" href="<?= e(url('calendar')) ?>"><?= icon('calendar', 16) ?> Calendar</a>
    <?php if (can('clients.create')): ?>
    <a class="btn btn-primary" href="<?= e(url('clients', ['add' => 1])) ?>"><?= icon('plus', 16) ?> Add Client</a>
    <?php endif; ?>
  </div>
</div>

<!-- Hero -->
<section class="hero-panel">
  <div class="hero-copy">
    <span class="eyebrow"><?= icon('sparkle', 12) ?> <?= $seeTeamStats ? 'Business at a glance' : 'My performance' ?></span>
    <h2><?= $seeTeamStats ? 'Aaj ka din productive banayein' : 'Aapka aaj ka focus' ?></h2>
    <p><?= count($todayEvents) ?> events scheduled hain aur <?= $hotLeads ?> high-intent leads follow-up ke liye ready hain.</p>
    <div class="hero-actions">
      <a class="btn btn-white btn-sm" href="<?= e(url('collections', ['add' => 1])) ?>"><?= icon('collection', 15) ?> Add Collection</a>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('attendance', ['user' => $myId])) ?>"><?= icon('attendance', 15) ?> Mark Attendance</a>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('chats')) ?>"><?= icon('chat', 15) ?> Team Chat</a>
    </div>
  </div>
  <div class="hero-stats">
    <div class="hero-stat">
      <span><?= $seeAllClients ? 'Total Clients' : 'My Clients' ?></span>
      <strong><?= number_format($totalClients) ?></strong>
      <small>+<?= $newThisMonth ?> this month</small>
    </div>
    <div class="hero-stat">
      <span><?= $seeTeamStats ? 'Month Collection' : 'My Month Collection' ?></span>
      <strong><?= e(short_money($collMonth)) ?></strong>
      <small>Total <?= e(short_money($collTotal)) ?></small>
    </div>
    <?php if ($seeTeamStats): ?>
      <div class="hero-stat">
        <span>Team Online</span>
        <strong><?= $activeNow ?>/<?= $totalUsers ?></strong>
        <small><?= $notMarked ?> attendance pending</small>
      </div>
    <?php else: ?>
      <div class="hero-stat">
        <span>My Attendance</span>
        <strong><?= e($myTodayAtt ? ($myTodayAtt['status'] === 'Present' ? 'Present' : $myTodayAtt['status']) : 'Pending') ?></strong>
        <small><?= e($myTodayAtt && $myTodayAtt['in_time'] ? 'IN ' . fmt_time($myTodayAtt['in_time']) : 'Not marked today') ?></small>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- Key numbers -->
<div class="grid grid-4 mt-4">
  <?php if ($seeTeamStats): ?>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon"><?= icon('clients', 19) ?></div><div class="stat-label">Total Clients</div></div>
      <div class="stat-value"><?= number_format($totalClients) ?></div>
      <div class="stat-foot"><span class="trend up">+<?= $newThisMonth ?></span> new this month</div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon green"><?= icon('target', 19) ?></div><div class="stat-label">Active &amp; Completed</div></div>
      <div class="stat-value"><?= number_format($activeClients) ?></div>
      <div class="stat-foot"><?= $hotLeads ?> leads closing stage par</div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon amber"><?= icon('rupee', 19) ?></div><div class="stat-label">Today's Collection</div></div>
      <div class="stat-value"><?= e(short_money($collToday)) ?></div>
      <div class="stat-foot"><span class="trend up">Week <?= e(short_money($collWeek)) ?></span></div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon blue"><?= icon('trending', 19) ?></div><div class="stat-label">Month Collection</div></div>
      <div class="stat-value"><?= e(short_money($collMonth)) ?></div>
      <div class="stat-foot">Total till date <?= e(short_money($collTotal)) ?></div>
    </div>
  <?php else: ?>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon"><?= icon('clients', 19) ?></div><div class="stat-label"><?= $seeAllClients ? 'Total Clients' : 'My Clients' ?></div></div>
      <div class="stat-value"><?= number_format($totalClients) ?></div>
      <div class="stat-foot"><span class="trend up">+<?= $newThisMonth ?></span> new this month</div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon red"><?= icon('sparkle', 19) ?></div><div class="stat-label">Hot / Closing Leads</div></div>
      <div class="stat-value"><?= number_format($hotLeads) ?></div>
      <div class="stat-foot"><?= number_format($activeClients) ?> active or completed</div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon amber"><?= icon('rupee', 19) ?></div><div class="stat-label"><?= $seeAllClients ? 'My Month Collection' : 'My Month Collection' ?></div></div>
      <div class="stat-value"><?= e(short_money($myCollectionMonth)) ?></div>
      <div class="stat-foot">Today <?= e(short_money($collToday)) ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-top"><div class="stat-icon blue"><?= icon('attendance', 19) ?></div><div class="stat-label">My Present Days</div></div>
      <div class="stat-value"><?= (int)$myAttSummary['Present'] ?></div>
      <div class="stat-foot"><?= (int)$myAttSummary['Leave'] ?> leaves · <?= (int)$myAttSummary['Absent'] ?> absent</div>
    </div>
  <?php endif; ?>
</div>

<!-- Pipeline -->
<div class="card mt-4">
  <div class="card-head">
    <div>
      <div class="card-title"><?= icon('list', 17) ?> <?= $seeAllClients ? 'Client Pipeline' : 'My Client Pipeline' ?></div>
      <div class="card-sub">Har status me kitne clients hain — total <?= number_format($totalClients) ?></div>
    </div>
    <div class="card-actions">
      <a class="link-more" href="<?= e(url('clients')) ?>"><?= $seeAllClients ? 'View all' : 'My clients' ?> <?= icon('arrow-right', 14) ?></a>
    </div>
  </div>
  <div class="card-body">
    <div class="pipeline-grid">
      <?php foreach ($statuses as $s):
        $count = (int)($statusCounts[$s['name']] ?? 0);
        $pct = $totalClients ? round($count / $totalClients * 100) : 0;
      ?>
        <a class="pipeline-card" href="<?= e(url('clients', ['status' => $s['name']])) ?>" style="--c: <?= e($s['color']) ?>">
          <div class="pc-label" title="<?= e($s['name']) ?>"><?= e($s['name']) ?></div>
          <div class="pc-value"><?= $count ?></div>
          <div class="progress pc-bar"><span style="width: <?= max($pct, 3) ?>%; background: <?= e($s['color']) ?>"></span></div>
          <div class="pc-pct"><?= $pct ?>% of pipeline</div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php if ($dueFollows || $myTasks): ?>
<div class="split-grid mt-4">
  <?php if ($dueFollows): ?>
  <div class="card" style="border-left:4px solid #dc2626">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('bell', 17) ?> Aaj ke follow-up (<?= count($dueFollows) ?>)</div>
        <div class="card-sub">Time aa gaya — in clients ko call/visit karein</div>
      </div>
      <div class="card-actions"><a class="link-more" href="<?= e(url('clients')) ?>">All <?= icon('arrow-right', 13) ?></a></div>
    </div>
    <div class="card-body" style="padding:6px 0">
      <?php foreach ($dueFollows as $f): ?>
        <a class="follow-row" href="<?= e(url('client', ['id' => (int)$f['client_id']])) ?>">
          <span class="follow-badge due"><?= icon('clock', 11) ?> <?= e(date('d M, h:i A', strtotime((string)$f['next_follow_at']))) ?></span>
          <span class="follow-meta">
            <b><?= e($f['client_name']) ?></b>
            <span><?= e(mb_strimwidth((string)($f['follow_note'] ?: $f['remark']), 0, 70, '…')) ?></span>
          </span>
          <?= icon('chevron-right', 15) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($myTasks): ?>
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('list', 17) ?> Mere tasks (<?= $myOpenTasks ?>)</div>
        <div class="card-sub">Priority order me</div>
      </div>
      <div class="card-actions"><a class="link-more" href="<?= e(url('tasks')) ?>">All <?= icon('arrow-right', 13) ?></a></div>
    </div>
    <div class="card-body" style="padding:6px 0">
      <?php foreach ($myTasks as $t):
        $overdue = $t['due_date'] && $t['due_date'] < today();
      ?>
        <div class="follow-row" style="cursor:default">
          <span class="role-pill <?= ['Urgent'=>'red','High'=>'amber','Normal'=>'blue','Low'=>'slate'][$t['priority']] ?? 'slate' ?>"><?= e($t['priority']) ?></span>
          <span class="follow-meta">
            <b><?= e($t['title']) ?></b>
            <span><?= $t['due_date'] ? ($overdue ? '⚠ Overdue · ' : 'Due ') . e(fmt_date($t['due_date'])) : 'No due date' ?><?= $t['client_name'] ? ' · ' . e($t['client_name']) : '' ?></span>
          </span>
          <span class="badge <?= $t['status'] === 'Doing' ? 'amber' : 'blue' ?>"><?= e($t['status']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="split-grid mt-4">
  <!-- Recent clients -->
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('clients', 17) ?> <?= $seeAllClients ? 'Recent Clients' : 'My Recent Clients' ?></div>
        <div class="card-sub">Latest additions</div>
      </div>
      <div class="card-actions"><a class="link-more" href="<?= e(url('clients')) ?>"><?= $seeAllClients ? 'All clients' : 'My clients' ?> <?= icon('arrow-right', 14) ?></a></div>
    </div>
    <div class="table-wrap">
      <table class="data">
        <thead><tr><th>Client</th><th>Company</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
        <?php foreach ($recentClients as $c): ?>
          <tr onclick="location.href='<?= e(url('client', ['id' => $c['id']])) ?>'" style="cursor:pointer">
            <td>
              <div class="user-cell">
                <span class="avatar avatar-sm" style="background: <?= e(avatar_color($c['client_name'])) ?>"><?= e(initials($c['client_name'])) ?></span>
                <div class="user-cell-meta">
                  <div class="user-cell-name"><?= e($c['client_name']) ?></div>
                  <div class="user-cell-sub"><?= e($c['mobile']) ?></div>
                </div>
              </div>
            </td>
            <td><?= e($c['company_name']) ?></td>
            <td><span class="pill" style="--c: <?= e(status_color($c['status'])) ?>"><?= e($c['status']) ?></span></td>
            <td class="text-muted nowrap"><?= e(fmt_date($c['created_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recentClients): ?>
          <tr><td colspan="4"><div class="empty-state"><h4>Abhi koi client nahi</h4><p>Pehla client add karke shuruaat karein.</p><?php if (can('clients.create')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('clients', ['add' => 1])) ?>">Add Client</a><?php endif; ?></div></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Today + (team presence only for admin) -->
  <div class="stack">
    <div class="card">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('calendar', 17) ?> Today's Schedule</div>
          <div class="card-sub"><?= count($todayEvents) ?> events aaj</div>
        </div>
        <div class="card-actions"><a class="link-more" href="<?= e(url('calendar')) ?>">Calendar <?= icon('arrow-right', 14) ?></a></div>
      </div>
      <div class="card-body tight">
        <?php foreach (array_slice($todayEvents, 0, 4) as $ev): ?>
          <div class="event-row">
            <div class="event-time-box">
              <div class="et-time"><?= e(fmt_time($ev['event_time'], 'All')) ?></div>
              <div class="et-day"><?= e(day_name($ev['event_date'])) ?></div>
            </div>
            <div class="event-info">
              <div class="event-title"><?= e($ev['title']) ?></div>
              <div class="event-note"><?= e(mb_strimwidth($ev['note'], 0, 54, '…')) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$todayEvents): ?>
          <div class="empty-state" style="padding:24px 10px">
            <div class="es-icon"><?= icon('calendar', 24) ?></div>
            <h4>Aaj koi event nahi</h4>
            <p>Calendar me naya event add karein.</p>
            <a class="btn btn-soft btn-sm" href="<?= e(url('calendar', ['date' => today()])) ?>">Add event</a>
          </div>
        <?php endif; ?>

        <?php if ($upcomingEvents): ?>
          <div class="divider" style="margin:12px 0"></div>
          <div class="text-xs text-muted fw-600" style="padding:0 0 6px">UPCOMING</div>
          <?php foreach ($upcomingEvents as $ev): ?>
            <div class="event-row" style="padding:8px 0">
              <div class="event-time-box">
                <div class="et-time"><?= e(date('d', strtotime($ev['event_date']))) ?></div>
                <div class="et-day"><?= e(date('M', strtotime($ev['event_date']))) ?></div>
              </div>
              <div class="event-info">
                <div class="event-title"><?= e($ev['title']) ?></div>
                <div class="event-meta"><?= e(fmt_time($ev['event_time'], 'All day')) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($seeTeamStats): ?>
      <div class="card">
        <div class="card-head">
          <div class="card-title"><?= icon('users', 17) ?> Team Presence</div>
          <div class="card-actions"><span class="badge green"><?= $activeNow ?> online</span></div>
        </div>
        <div class="card-body" style="padding:8px 20px">
          <?php foreach ($team as $t): $online = in_array((int)$t['id'], $onlineIds, true); ?>
            <div class="presence-row">
              <div class="avatar-wrap">
                <span class="avatar avatar-sm" style="background: <?= e(avatar_color($t['username'])) ?>"><?= e(initials($t['username'])) ?></span>
                <span class="online-dot <?= $online ? '' : 'off' ?>"></span>
              </div>
              <div class="presence-meta">
                <div class="presence-name"><?= e($t['username']) ?></div>
                <div class="presence-role"><?= e($t['role']) ?></div>
              </div>
              <span class="presence-state <?= $online ? 'online' : 'offline' ?>"><?= $online ? 'Online' : 'Offline' ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="card">
        <div class="card-head">
          <div class="card-title"><?= icon('attendance', 17) ?> My Attendance</div>
          <div class="card-actions"><a class="link-more" href="<?= e(url('attendance', ['user' => $myId])) ?>">Open <?= icon('arrow-right', 13) ?></a></div>
        </div>
        <div class="card-body">
          <div class="grid grid-3" style="gap:10px">
            <div class="mini-stat"><span>Present</span><strong class="text-green"><?= (int)$myAttSummary['Present'] ?></strong></div>
            <div class="mini-stat"><span>Absent</span><strong class="text-red"><?= (int)$myAttSummary['Absent'] ?></strong></div>
            <div class="mini-stat"><span>Leave</span><strong class="text-amber"><?= (int)$myAttSummary['Leave'] ?></strong></div>
          </div>
          <div class="divider"></div>
          <div class="detail-list">
            <div class="detail-row" style="padding:8px 0">
              <span class="dr-label">Today IN</span>
              <span class="dr-value tone-<?= e(att_tone_in($myTodayAtt['in_time'] ?? null, $myTodayAtt['in_cutoff'] ?? null)) ?>"><?= e(fmt_time($myTodayAtt['in_time'] ?? null)) ?></span>
            </div>
            <div class="detail-row" style="padding:8px 0">
              <span class="dr-label">Today OUT</span>
              <span class="dr-value tone-<?= e(att_tone_out($myTodayAtt['out_time'] ?? null, $myTodayAtt['out_cutoff'] ?? null)) ?>"><?= e(fmt_time($myTodayAtt['out_time'] ?? null)) ?></span>
            </div>
          </div>
          <?php
            $dashIn   = !empty($myTodayAtt['in_time']);
            $dashOut  = !empty($myTodayAtt['out_time']);
            $dashCut  = att_effective($myId, today());
          ?>
          <?php if (!$dashIn): ?>
            <div class="att-hint" style="margin-top:10px">
              <?= icon('clock', 13) ?>
              <span>Aaj IN pending — <b><?= e(fmt_time($dashCut['in'])) ?></b> tak IN karein, warna entry red (late) ho jayegi.</span>
            </div>
          <?php elseif (!$dashOut): ?>
            <div class="att-hint" style="margin-top:10px">
              <?= icon('logout', 13) ?>
              <span>OUT pending — din khatam hone par OUT mark karein. <b><?= e(fmt_time($dashCut['out'])) ?></b> ke baad OUT green hota hai.</span>
            </div>
          <?php endif; ?>
          <a class="btn btn-soft btn-block btn-sm mt-2" href="<?= e(url('attendance', ['user' => $myId])) ?>"><?= icon('check', 14) ?> Mark attendance</a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Collection trend + performers -->
<div class="split-grid mt-4">
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('trending', 17) ?> <?= $seeTeamStats ? 'Collection Trend' : 'My Collection Trend' ?></div>
        <div class="card-sub">Last 7 days · total <?= e(inr(array_sum(array_column($trend, 'value')))) ?></div>
      </div>
      <div class="card-actions"><a class="link-more" href="<?= e(url('collections')) ?>">Details <?= icon('arrow-right', 14) ?></a></div>
    </div>
    <div class="card-body">
      <div class="bar-chart">
        <?php foreach ($trend as $i => $t):
          $h = $maxTrend > 0 ? max(4, round($t['value'] / $maxTrend * 118)) : 4;
        ?>
          <div class="bar-col <?= $i === count($trend) - 1 ? 'today' : '' ?>">
            <span class="bar-value"><?= $t['value'] > 0 ? e(short_money($t['value'])) : '—' ?></span>
            <div class="bar-fill" style="height: <?= $h ?>px"></div>
            <span class="bar-label"><?= e(date('D', strtotime($t['date']))) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="divider"></div>
      <div class="grid grid-3" style="gap:10px">
        <div class="mini-stat"><span>Today</span><strong><?= e(short_money($collToday)) ?></strong></div>
        <div class="mini-stat"><span>This Week</span><strong><?= e(short_money($collWeek)) ?></strong></div>
        <div class="mini-stat"><span>This Year</span><strong><?= e(short_money($collYear)) ?></strong></div>
      </div>
    </div>
  </div>

  <?php if ($seeTeamStats): ?>
    <div class="card">
      <div class="card-head">
        <div>
          <div class="card-title"><?= icon('target', 17) ?> Top Performers</div>
          <div class="card-sub"><?= e(date('F Y')) ?> collection</div>
        </div>
      </div>
      <div class="card-body" style="padding:6px 20px 16px">
        <?php foreach ($performers as $i => $p):
          $pct = round((float)$p['total'] / $maxPerformer * 100);
        ?>
          <div class="performer-row">
            <div class="performer-rank r<?= $i + 1 ?>"><?= $i + 1 ?></div>
            <div class="performer-meta">
              <div class="row" style="gap:6px">
                <span class="performer-name"><?= e($p['username']) ?></span>
                <span class="badge" style="font-size:9.5px"><?= e($p['role']) ?></span>
              </div>
              <div class="progress performer-bar"><span style="width: <?= max($pct, 2) ?>%"></span></div>
            </div>
            <div class="performer-amount"><?= e(short_money($p['total'])) ?></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$performers): ?><p class="text-sm text-muted">Abhi koi collection data nahi.</p><?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="card">
      <div class="card-head">
        <div class="card-title"><?= icon('collection', 17) ?> My Collections</div>
        <div class="card-actions"><a class="link-more" href="<?= e(url('collections')) ?>">Open <?= icon('arrow-right', 13) ?></a></div>
      </div>
      <div class="card-body" style="padding:8px 20px">
        <div class="detail-row" style="padding:10px 0"><span class="dr-label">Today</span><span class="dr-value" style="text-align:right"><?= e(inr($collToday)) ?></span></div>
        <div class="detail-row" style="padding:10px 0"><span class="dr-label">This Week</span><span class="dr-value" style="text-align:right"><?= e(inr($collWeek)) ?></span></div>
        <div class="detail-row" style="padding:10px 0"><span class="dr-label">This Month</span><span class="dr-value" style="text-align:right"><?= e(inr($collMonth)) ?></span></div>
        <div class="detail-row" style="padding:10px 0"><span class="dr-label">This Year</span><span class="dr-value" style="text-align:right"><?= e(inr($collYear)) ?></span></div>
        <div class="detail-row" style="padding:10px 0"><span class="dr-label">All Time</span><span class="dr-value" style="text-align:right"><?= e(inr($collTotal)) ?></span></div>
      </div>
    </div>
  <?php endif; ?>
</div>

<!-- Recent remarks -->
<div class="card mt-4">
  <div class="card-head">
    <div>
      <div class="card-title"><?= icon('chat', 17) ?> <?= $seeAllClients ? 'Recent Remarks' : 'My Client Remarks' ?></div>
      <div class="card-sub"><?= $seeAllClients ? 'Team ne latest kya update kiya' : 'Aapke clients ke latest updates' ?></div>
    </div>
    <div class="card-actions"><a class="link-more" href="<?= e(url('clients')) ?>"><?= $seeAllClients ? 'All clients' : 'My clients' ?> <?= icon('arrow-right', 14) ?></a></div>
  </div>
  <div class="card-body">
    <div class="timeline">
      <?php foreach ($recentRemarks as $r): ?>
        <div class="tl-item <?= in_array($r['status'], ['Hot', 'Expected Closing'], true) ? 'hot' : (in_array($r['status'], ['Active', 'Completed', 'Closed'], true) ? 'done' : '') ?>">
          <div class="tl-dot"><?= icon('chat', 12) ?></div>
          <div class="tl-head">
            <a class="tl-title" href="<?= e(url('client', ['id' => $r['cid']])) ?>"><?= e($r['client_name']) ?></a>
            <span class="pill" style="--c: <?= e(status_color($r['status'])) ?>"><?= e($r['status']) ?></span>
            <span class="tl-time"><?= e(fmt_date($r['remark_date'])) ?> · <?= e(fmt_time($r['remark_time'])) ?></span>
          </div>
          <div class="tl-body"><?= e($r['remark']) ?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$recentRemarks): ?><p class="text-sm text-muted">Koi remark abhi tak add nahi hua.</p><?php endif; ?>
    </div>
  </div>
</div>

<?php if ($latestAnn || $activity): ?>
<div class="split-grid mt-4">
  <?php if ($latestAnn): ?>
  <div class="card" style="border-left:4px solid #4f46e5">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('bell', 17) ?> <?= $latestAnn['pinned'] ? '📌 ' : '' ?>Announcement</div>
        <div class="card-sub"><?= e($latestAnn['username'] ?? 'Office') ?> · <?= e(time_ago($latestAnn['created_at'])) ?></div>
      </div>
      <div class="card-actions"><a class="link-more" href="<?= e(url('announce')) ?>">Sab dekhein <?= icon('arrow-right', 13) ?></a></div>
    </div>
    <div class="card-body">
      <div style="font-weight:800;font-size:14.5px;margin-bottom:4px"><?= e($latestAnn['title']) ?></div>
      <p class="text-sm" style="margin:0;line-height:1.65;color:var(--muted)"><?= nl2br(e(mb_strimwidth($latestAnn['body'], 0, 260, '…'))) ?></p>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($activity): ?>
  <div class="card">
    <div class="card-head">
      <div>
        <div class="card-title"><?= icon('clock', 17) ?> Office activity</div>
        <div class="card-sub">Kisne kya kiya — live</div>
      </div>
    </div>
    <div class="card-body" style="padding:4px 0">
      <?php foreach ($activity as $a): ?>
        <div class="follow-row" style="cursor:default;padding:8px 18px">
          <span class="avatar avatar-sm" style="background: <?= e(avatar_color($a['username'] ?: 'System')) ?>;flex:0 0 auto"><?= e(initials($a['username'] ?: 'S')) ?></span>
          <span class="follow-meta">
            <b><?= e($a['username'] ?: 'System') ?></b>
            <span><?= e(rp_activity_label($a['action'])) ?><?= $a['detail'] ? ' — ' . e(mb_strimwidth($a['detail'], 0, 48, '…')) : '' ?></span>
          </span>
          <span class="text-xs text-muted" style="flex:0 0 auto"><?= e(time_ago($a['created_at'])) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>

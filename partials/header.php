<?php
/**
 * App layout header (sidebar + topbar).
 * Expects: $pageTitle, optional $activePage, optional $topbarTitle
 */
if (!defined('CRM_APP')) { exit; }

$me = current_user();
if (!$me) { redirect_to(login_url()); }
$activePage = $activePage ?? 'dashboard';
$pageTitle = $pageTitle ?? 'Dashboard';
$appName = setting('app_name', 'RP Master CRM');
$appLogo = setting('app_logo', '');
// v2.4: bell me reassignment notifications (sirf client NAME, number kabhi nahi)
$myNotifs = [];
$myNotifUnread = 0;
if (function_exists('rp_my_notifications')) {
    try {
        $myNotifs = rp_my_notifications((int)$me['id'], 8);
        $myNotifUnread = rp_my_unread_notif_count((int)$me['id']);
    } catch (Throwable $e) { $myNotifs = []; $myNotifUnread = 0; }
}
$unreadChats = unread_count();
$isAdmin = is_admin();
$isEditor = is_editor();

$nav = [
    'Workspace' => [
        ['dashboard',  'Dashboard',  'dashboard',  null],
        ['clients',    'Clients',    'clients',    null],
        ['calendar',   'Calendar',   'calendar',   null],
        ['chats',      'Chats',      'chat',       $unreadChats ?: null],
        ['attendance', 'Attendance', 'attendance', null],
        ['collections','Collections','collection', null],
    ],
];

// Reports — daily status counts + EOD (permission par)
if (can('calls.manage') || can('calls.view_all')) {
    $nav['Workspace'][] = ['calls', 'Reports', 'trending', null];
}

// Bulk Import — clients ke turant baad (permission par)
if (can('clients.import')) {
    $after = 0;
    foreach ($nav['Workspace'] as $i => $item) {
        if ($item[0] === 'clients') { $after = $i + 1; break; }
    }
    array_splice($nav['Workspace'], $after, 0, [['import', 'Bulk Import', 'upload', null]]);
}

// Team workspace — sabke liye useful
$teamNav = [];
$teamNav[] = ['directory', 'Directory', 'users', null];
if (can('teams.view')) $teamNav[] = ['teams', 'Teams', 'users', null];
if (setting('rp_tasks_enabled', '1') === '1')      $teamNav[] = ['tasks', 'Tasks', 'list', null];
if (setting('rp_announce_enabled', '1') === '1')   $teamNav[] = ['announce', 'Announcements', 'bell', null];
if ($teamNav) $nav['Team'] = $teamNav;

$manage = [];
if (rp_role_has_admin_power())             $manage[] = ['teams', 'Teams', 'grid', null];
if (can('users.view') || can('users.manage')) $manage[] = ['users', 'Users', 'users', null];
if (can('history.view'))                   $manage[] = ['history', 'Edit History', 'history', null];
if (can('settings.manage'))                $manage[] = ['settings', 'Settings', 'settings', null];
if ($manage) $nav['Manage'] = $manage;

// Aaj ke events + unread chats — bell dropdown
try {
    [$evScope, $evParams] = event_scope_sql((int)$me['id'], 'e');
    $stmt = db()->prepare("SELECT e.* FROM events e WHERE e.event_date = ? AND {$evScope} ORDER BY e.event_time ASC LIMIT 12");
    $stmt->execute(array_merge([today()], $evParams));
    $todayEvents = array_slice(event_filter_rows($stmt->fetchAll(), (int)$me['id']), 0, 6);
} catch (Throwable $e) { $todayEvents = []; }

try {
    $stmt = db()->prepare("SELECT c.*, u.username AS sender_name, u.userid AS sender_userid
        FROM chats c JOIN users u ON u.id = c.sender_id
        WHERE c.receiver_id = ? AND c.is_read = 0 AND COALESCE(c.group_id, 0) = 0
        ORDER BY c.id DESC LIMIT 5");
    $stmt->execute([$me['id']]);
    $unreadMessages = $stmt->fetchAll();
} catch (Throwable $e) { $unreadMessages = []; }

$notifCount = $unreadChats + count($todayEvents) + $myNotifUnread;

// Chat drawer users (PDF v2.4: Team Leader ko sirf apni team dikhe)
try {
    $drawerSql = "SELECT * FROM users WHERE id <> ?";
    $drawerArgs = [(int)$me['id']];
    if (($me['role'] ?? '') === 'Team Leader' && function_exists('rp_view_scope_ids')) {
        $dIds = rp_view_scope_ids('users.view', $me);
        if ($dIds) {
            $drawerSql .= " AND id IN (" . implode(',', array_fill(0, count($dIds), '?')) . ")";
            foreach ($dIds as $v) $drawerArgs[] = $v;
        }
    }
    $stmt = db()->prepare($drawerSql . " ORDER BY status = 'Active' DESC, username ASC");
    $stmt->execute($drawerArgs);
    $chatUsers = $stmt->fetchAll();
    $activeIds = active_user_ids(5);
} catch (Throwable $e) { $chatUsers = []; $activeIds = []; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($pageTitle) ?> · <?= e($appName) ?></title>
<link rel="icon" href="<?= e(base_url()) ?>/assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?php require __DIR__ . '/pwa-head.php'; ?>
</head>
<body data-page="<?= e(function_exists('rp_mask') ? rp_mask((string)$activePage) : '') ?>" data-user-id="<?= e(function_exists('rp_mask') ? rp_mask('u' . (int)$me['id']) : '') ?>">

<div class="app-shell">
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <!-- ============ Sidebar ============ -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-inner">
      <a class="brand" href="<?= e(url('dashboard')) ?>">
        <span class="brand-mark" aria-hidden="true"><?php if (!empty($appLogo)): ?><img src="<?= e(base_url()) ?>/<?= e($appLogo) ?>" alt="<?= e($appName) ?>" width="26" height="26" draggable="false" style="object-fit:contain;border-radius:6px"><?php else: ?><img src="<?= e(base_url()) ?>/assets/img/brand.svg" alt="" width="26" height="26" draggable="false"><?php endif; ?></span>
        <div class="brand-text">
          <div class="brand-name"><?= e($appName) ?></div>
          <div class="brand-sub">CRM Suite</div>
        </div>
      </a>

      <?php foreach ($nav as $groupLabel => $items): ?>
        <nav class="nav-group">
          <div class="nav-label"><?= e($groupLabel) ?></div>
          <?php foreach ($items as [$slug, $label, $ic, $badge]): ?>
            <a class="nav-link <?= $activePage === $slug ? 'active' : '' ?>" href="<?= e(url($slug)) ?>">
              <?= icon($ic, 18) ?>
              <span><?= e($label) ?></span>
              <?php if ($badge): ?><span class="nav-badge"><?= (int)$badge ?></span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </nav>
      <?php endforeach; ?>

      <div class="sidebar-footer">
        <div class="side-promo">
          <strong>Network Protected</strong>
          <span>Ye CRM sirf approved office network par chalta hai.</span>
          <div class="promo-row">
            <span class="side-status-dot"></span>
            <?= e(network_lock_enabled() ? 'Network lock active' : 'Network lock off (demo)') ?>
          </div>
        </div>
        <div class="side-user">
          <?= avatar_html($me, 'avatar-sm') ?>
          <div class="side-user-meta">
            <div class="side-user-name"><?= e($me['username']) ?></div>
            <div class="side-user-role"><?= e($me['role']) ?></div>
          </div>
          <form method="post" action="<?= e(base_url()) ?>/logout.php" data-no-spinner>
            <?= csrf_field() ?>
            <button class="icon-btn" type="submit" title="Logout"><?= icon('logout', 17) ?></button>
          </form>
        </div>
      </div>
    </div>
  </aside>

  <!-- ============ Main ============ -->
  <div class="app-main">
    <header class="topbar">
      <div class="topbar-left">
        <button class="icon-btn mobile-only" type="button" data-sidebar-toggle aria-label="Menu"><?= icon('menu', 20) ?></button>
        <div>
          <div class="topbar-title"><?= e($pageTitle) ?></div>
          <div class="topbar-crumb"><?= e($appName) ?></div>
        </div>
      </div>

      <div class="topbar-search">
        <?= icon('search', 16) ?>
        <input type="search" id="globalSearch" placeholder="Search clients, companies…" autocomplete="off"
               data-base-url="<?= e(url('clients')) ?>">
        <kbd>Press /</kbd>
      </div>

      <div class="topbar-right">
        <?php if ($notifCount): ?><div class="live-clock" id="liveClock">—</div>
        <?php else: ?><div class="live-clock" id="liveClock">—</div><?php endif; ?>

        <?php if (can('clients.create')): ?>
        <a class="btn btn-primary btn-sm desktop-only" href="<?= e(url('clients', ['add' => 1])) ?>">
          <?= icon('plus', 15) ?> Add Client
        </a>
        <?php endif; ?>

        <!-- Notifications -->
        <div class="dropdown">
          <button class="icon-btn" type="button" data-dropdown="notifMenu" aria-label="Notifications">
            <?= icon('bell', 19) ?>
            <?php if ($notifCount): ?><span class="dot"></span><?php endif; ?>
          </button>
          <div class="dropdown-menu" id="notifMenu" style="width:320px">
            <div class="dd-head">
              <strong>Notifications</strong>
              <span><?= count($todayEvents) ?> events today · <?= (int)$unreadChats ?> unread messages</span>
            </div>
            <div class="notif-list">
              <?php foreach ($myNotifs as $nt): ?>
                <a class="notif-item" href="<?= e(url('clients')) ?>">
                  <span class="notif-icon"><?= icon('bell', 15) ?></span>
                  <span class="notif-body">
                    <span class="notif-title"><?= e($nt['title']) ?></span>
                    <span class="notif-sub"><?= e($nt['body']) ?> · <?= e(time_ago($nt['created_at'])) ?></span>
                  </span>
                </a>
              <?php endforeach; ?>
              <?php foreach ($unreadMessages as $m): ?>
                <a class="notif-item" href="<?= e(url('chats', ['user' => $m['sender_id']])) ?>">
                  <span class="notif-icon"><?= icon('chat', 15) ?></span>
                  <span class="notif-body">
                    <span class="notif-title"><?= e($m['sender_name']) ?>: <?= e(mb_strimwidth($m['message'], 0, 42, '…')) ?></span>
                    <span class="notif-sub">Unread message · <?= e(time_ago($m['created_at'])) ?></span>
                  </span>
                </a>
              <?php endforeach; ?>
              <?php foreach ($todayEvents as $ev): ?>
                <a class="notif-item" href="<?= e(url('calendar', ['date' => $ev['event_date']])) ?>">
                  <span class="notif-icon amber"><?= icon('calendar', 15) ?></span>
                  <span class="notif-body">
                    <span class="notif-title"><?= e($ev['title']) ?></span>
                    <span class="notif-sub"><?= e(fmt_time($ev['event_time'])) ?> · Event today</span>
                  </span>
                </a>
              <?php endforeach; ?>
              <?php if (!$myNotifs && !$unreadMessages && !$todayEvents): ?>
                <div class="dd-note">Koi naya notification nahi hai. Aap up-to-date hain 🎉</div>
              <?php endif; ?>
            </div>
            <div class="dd-sep"></div>
            <a class="dd-item" href="<?= e(url('calendar')) ?>"><?= icon('calendar', 15) ?> View full calendar</a>
            <a class="dd-item" href="<?= e(url('chats')) ?>"><?= icon('chat', 15) ?> Open chats</a>
            <?php if ($myNotifUnread): ?><button class="dd-item" type="button" id="markNotifReadBtn"><?= icon('check', 15) ?> Mark notifications read</button><?php endif; ?>
          </div>
        </div>

        <!-- Install app -->
        <button class="icon-btn install-btn" type="button" data-install-app aria-label="Install app" title="App ki tarah install karein" hidden>
          <?= icon('download', 18) ?>
        </button>

        <!-- Theme -->
        <button class="icon-btn" type="button" data-theme-toggle aria-label="Theme badlein" title="Light / Dark mode">
          <span data-theme-icon><?= icon('moon', 18) ?></span>
        </button>

        <!-- User menu -->
        <div class="dropdown">
          <button class="topbar-user" type="button" data-dropdown="userMenu">
            <?= avatar_html($me, 'avatar-sm') ?>
            <div class="tu-meta">
              <div class="tu-name"><?= e($me['username']) ?></div>
              <div class="tu-role"><?= e($me['role']) ?></div>
            </div>
            <?= icon('chevron-down', 14) ?>
          </button>
          <div class="dropdown-menu" id="userMenu">
            <div class="dd-head">
              <strong><?= e($me['username']) ?></strong>
              <span><?= e($me['email']) ?></span>
            </div>
            <?php if ($isAdmin || $isEditor): ?>
              <a class="dd-item" href="<?= e(url('users', ['id' => $me['id']])) ?>"><?= icon('user', 15) ?> My profile</a>
            <?php else: ?>
              <a class="dd-item" href="<?= e(url('users', ['id' => $me['id']])) ?>"><?= icon('user', 15) ?> My profile</a>
            <?php endif; ?>
            <a class="dd-item" href="<?= e(url('attendance', ['user' => $me['id']])) ?>"><?= icon('attendance', 15) ?> My attendance</a>
            <a class="dd-item" href="<?= e(url('collections', ['user' => $me['id']])) ?>"><?= icon('collection', 15) ?> My collections</a>
            <?php if ($isAdmin): ?>
              <div class="dd-sep"></div>
              <a class="dd-item" href="<?= e(url('users')) ?>"><?= icon('users', 15) ?> Manage users</a>
              <a class="dd-item" href="<?= e(url('settings')) ?>"><?= icon('settings', 15) ?> Settings</a>
            <?php endif; ?>
            <div class="dd-sep"></div>
            <form method="post" action="<?= e(base_url()) ?>/logout.php" data-no-spinner>
              <?= csrf_field() ?>
              <button class="dd-item danger" type="submit"><?= icon('logout', 15) ?> Logout</button>
            </form>
          </div>
        </div>
      </div>
    </header>

    <main class="page">
      <?= flash_html() ?>
      <?php if (!empty($_SESSION['__imp_admin'])): ?>
        <div class="alert alert-amber" style="margin-bottom:12px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
          <strong>Admin view: aap <?= e($me['username']) ?> (<?= e($me['role']) ?>) ke roop me hain.</strong>
          <span style="flex:1;min-width:180px">Jo changes honge wo issi user ke naam se save honge. Asli Admin account <?= e((int)$_SESSION['__imp_admin']) ?> hai.</span>
          <form method="post" action="<?= e(base_url()) ?>/index.php" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="unswitch_user">
            <button class="btn btn-primary btn-sm" type="submit"><?= icon('arrow-left', 14) ?> Back to Admin</button>
          </form>
        </div>
      <?php endif; ?>
      <?php if ($isAdmin && fresh_install_notice()): ?>
        <?php $__demoSeeded = ((string)(function_exists('setting') ? setting('demo_seeded') : '') === '1'); ?>
        <div class="db-warn" role="alert">
          <?= icon('database', 18) ?>
          <div class="db-warn-body">
            <strong>⚠ Naya (khaali) database connect hua hai</strong> — isme pehle data nahi tha<?php if ($__demoSeeded): ?>, isliye demo data (nakli users/clients) bhara gaya hai.
            Agar aapke <b>purane clients/users</b> kisi doosri database me hain, to abhi wahi database chunein, warna ye demo data hi dikhta rahega.<?php else: ?>, isliye yahan sirf <b>aapka admin account</b> bana hai (koi demo client nahi).
            Agar aapka purana CRM data kisi doosri database me hai, to abhi wahi database chunein — warna khaali CRM dikhega.<?php endif; ?>
            <div class="db-warn-actions">
              <a class="btn btn-sm btn-primary" href="<?= e(base_url()) ?>/check-db.php"><?= icon('search', 14) ?> DB Doctor</a>
              <a class="btn btn-sm btn-ghost" href="<?= e(base_url()) ?>/db-setup.php"><?= icon('database', 14) ?> Sahi database chunein</a>
              <form method="post" action="<?= e(url('dashboard')) ?>" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="dismiss_fresh_notice">
                <button class="btn btn-sm btn-ghost" type="submit"><?= icon('x', 13) ?> Band karein</button>
              </form>
            </div>
          </div>
        </div>
      <?php endif; ?>
      <?php if ($isAdmin && db_fallback_active()): ?>
        <div class="db-warn" role="alert">
          <?= icon('database', 18) ?>
          <div class="db-warn-body">
            <strong>MySQL se connection nahi hua — app abhi temporary SQLite file par chal raha hai.</strong>
            Purana data (aur purane login) MySQL database
            &ldquo;<?= e($GLOBALS['__db_missing_db'] ?? '') ?>&rdquo; me hi safe hai, sirf app usse connect nahi kar pa raha.
            <div class="db-warn-reason"><?= e(db_fallback_reason()) ?></div>
            <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap">
              <a class="btn btn-sm btn-primary" href="<?= e(base_url()) ?>/db-setup.php">DB Setup Wizard</a>
              <a class="btn btn-sm btn-ghost" href="<?= e(base_url()) ?>/check-db.php">DB Doctor</a>
            </div>
            <div class="db-warn-actions">
              <a class="btn btn-sm btn-primary" href="<?= e(base_url()) ?>/db-setup.php" target="_blank" rel="noopener"><?= icon('settings', 14) ?> DB Setup Wizard</a>
              <a class="btn btn-sm btn-ghost" href="<?= e(base_url()) ?>/check-db.php" target="_blank" rel="noopener"><?= icon('search', 14) ?> Database check</a>
              <span class="text-xs">Wizard se sahi database chun kar config.php auto-save kar sakte hain.</span>
            </div>
          </div>
        </div>
      <?php endif; ?>

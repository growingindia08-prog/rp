<?php
/**
 * RP Master CRM — main router (index.php?page=...)
 */
require_once __DIR__ . '/includes/init.php';

if (!empty($GLOBALS['__db_error'])) {
    redirect_to(base_url() . '/setup.php');
}

auth_required();

// Fresh-install notice band karna (admin only)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'dismiss_fresh_notice' && is_admin()) {
    verify_csrf();
    try { set_setting('fresh_install_at', ''); } catch (Throwable $e) {}
    flash('success', 'Database notice band kar diya gaya.');
    redirect('dashboard');
}

$page = strtolower(preg_replace('/[^a-z0-9_]/', '', (string)($_GET['page'] ?? 'dashboard')));
if ($page === '') $page = 'dashboard';

$routes = [
    'dashboard'   => 'dashboard.php',
    'users'       => 'users.php',
    'teams'       => 'teams.php',
    'tasks'       => 'tasks.php',
    'announce'    => 'announce.php',
    'directory'   => 'directory.php',
    'clients'     => 'clients.php',
    'import'      => 'import.php',
    'client'      => 'client.php',
    'attendance'  => 'attendance.php',
    'collections' => 'collections.php',
    'reports'     => 'reports.php',
    'calls'       => 'reports.php',   // purane bookmark/links ke liye alias
    'calendar'    => 'calendar.php',
    'chats'       => 'chats.php',
    'settings'    => 'settings.php',
    'history'     => 'history.php',
];

if (!isset($routes[$page])) {
    http_response_code(404);
    $page = 'dashboard';
}

// Page-level permissions (Admin → Settings → Access & Roles se control hote hain)
if ($page === 'import' && !can('clients.import')) {
    flash('error', 'Bulk import ki permission aapke paas nahi hai.');
    redirect('dashboard');
}
if ($page === 'settings' && !can('settings.manage')) {
    flash('error', 'Settings page ki permission aapke paas nahi hai.');
    redirect('dashboard');
}
if (($page === 'calls' || $page === 'reports') && !can('calls.manage') && !can('calls.view_all')) {
    flash('error', 'Reports ki permission aapke paas nahi hai.');
    redirect('dashboard');
}
if ($page === 'chats' && !can('chats.use')) {
    flash('error', 'Team chat ki permission aapke paas nahi hai.');
    redirect('dashboard');
}
if ($page === 'history' && !can('history.view')) {
    flash('error', 'Edit History dekhne ki permission aapke paas nahi hai.');
    redirect('dashboard');
}

require __DIR__ . '/pages/' . $routes[$page];

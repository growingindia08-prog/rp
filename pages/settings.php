<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
if (!can('settings.manage')) {
    flash('error', 'Settings ki permission aapke paas nahi hai.');
    redirect('dashboard');
}

/* ---------------------------------------------------------------
   Tabs — har section apne panel me. Save ke baad wahi tab khulta hai.
   --------------------------------------------------------------- */
$tabs = [
    'overview'   => 'Overview',
    'general'    => 'General',
    'roles'      => 'Roles & Teams',
    'access'     => 'Access & Roles',
    'attendance' => 'Attendance',
    'statuses'   => 'Client Statuses',
    'calendar'   => 'Calendar & Events',
    'collections'=> 'Collections',
    'recycle'    => 'Recycle Bin',
    'calls'      => 'Reports & EOD',
    'notifications' => 'Notifications',
    'email'      => 'Email & OTP',
    'intake'     => 'Public Form',
    'privacy'    => 'Privacy & Network',
    'app'        => 'Install as App',
    'database'   => 'Database',
];
$tab = strtolower(trim((string)($_POST['tab'] ?? $_GET['tab'] ?? 'overview')));
if (!isset($tabs[$tab])) $tab = 'overview';

/* ---------- Actions ---------- */
if (is_post()) {
    $action = post_str('action');

    if ($action === 'save_general') {
        $appName = mb_substr(post_str('app_name'), 0, 80) ?: 'RP Master CRM';
        set_setting('app_name', $appName);
        set_setting('demo_mode', post_str('demo_mode') === '1' ? '1' : '0');
        audit_log('settings_general_saved');
        flash('success', 'General settings save ho gayi.');
        redirect('settings', ['tab' => 'general']);
    }

    /* ---------- App logo (v2.4, sirf Admin) ---------- */
    if ($action === 'upload_app_logo') {
        if (!rp_is_super_admin()) {
            flash('error', 'App logo sirf Admin badal sakta hai.');
            redirect('settings', ['tab' => 'general']);
        }
        if (post_str('remove_logo') === '1') {
            $oldLogo = setting('app_logo', '');
            if ($oldLogo) rp_delete_upload_file($oldLogo);
            set_setting('app_logo', '');
            audit_log('app_logo_removed');
            flash('success', 'App logo hata diya — default logo chalega.');
            redirect('settings', ['tab' => 'general']);
        }
        $up = rp_handle_image_upload($_FILES['logo'] ?? null, 'logo', 'logo');
        if (!$up['ok']) {
            flash('error', $up['error']);
            redirect('settings', ['tab' => 'general']);
        }
        $oldLogo = setting('app_logo', '');
        if ($oldLogo && $oldLogo !== $up['path']) rp_delete_upload_file($oldLogo);
        set_setting('app_logo', $up['path']);
        audit_log('app_logo_uploaded');
        flash('success', 'App logo update ho gaya. Sidebar me naya logo dikhega.');
        redirect('settings', ['tab' => 'general']);
    }

    /* ---------- Access & Roles (Admin only) ---------- */
    if ($action === 'save_perm_matrix') {
        if (!rp_is_super_admin()) {
            flash('error', 'Access Control sirf Admin badal sakta hai.');
            redirect('settings', ['tab' => 'access']);
        }
        $posted = $_POST['perm'] ?? [];
        $matrix = [];
        $matrixRoles = ['Manager', 'Technical', 'HR', 'Team Leader', 'Team Member'];
        foreach (perm_all() as $key => $def) {
            if (!empty($def['locked'])) continue;
            $row = [];
            foreach ($matrixRoles as $rName) {
                $row[$rName] = !empty($posted[$key][$rName]) ? 1 : 0;
            }
            $matrix[$key] = $row;
        }
        perm_save_matrix($matrix);
        audit_log('settings_access_saved');
        flash('success', 'Access rules save ho gaye — har role ko ab wahi screen/buttons dikhenge jo aapne allow kiye hain.');
        redirect('settings', ['tab' => 'access']);
    }

    if ($action === 'perm_reset') {
        if (!rp_is_super_admin()) { redirect('settings', ['tab' => 'access']); }
        $matrix = perm_default_matrix();
        perm_save_matrix($matrix);
        audit_log('settings_access_reset');
        flash('success', 'Access rules default par wapas aa gaye.');
        redirect('settings', ['tab' => 'access']);
    }

    /* ---------- Public client form (intake) ---------- */
    if ($action === 'save_intake') {
        $assignee = post_int('intake_assign_user_id');
        if (!find_user($assignee)) {
            $assignee = 0;
            try {
                $a = db()->query("SELECT id FROM users WHERE role = 'Admin' ORDER BY status = 'Active' DESC, id ASC LIMIT 1")->fetchColumn();
                if (!$a) $a = db()->query("SELECT id FROM users ORDER BY id ASC LIMIT 1")->fetchColumn();
                $assignee = (int)$a;
            } catch (Throwable $e) {
            }
        }
        set_setting('intake_enabled', post_str('intake_enabled') === '1' ? '1' : '0');
        set_setting('intake_assign_user_id', (string)$assignee);
        set_setting('intake_brand_name', mb_substr(post_str('intake_brand_name'), 0, 80) ?: 'RP INFOTECH');
        set_setting('intake_heading', mb_substr(post_str('intake_heading'), 0, 120) ?: 'Apni details');
        set_setting('intake_intro', mb_substr(post_str('intake_intro'), 0, 300) ?: 'Kripya yaha apni details add kare, hum jald hi aapko contact karege!');
        audit_log('settings_intake_saved', 'enabled=' . post_str('intake_enabled') . ' assignee=' . $assignee);
        flash('success', 'Public client form settings save ho gayi.');
        redirect('settings', ['tab' => 'intake']);
    }

    /* ---------- Privacy: link tokens + network lock ---------- */
    if ($action === 'save_privacy') {
        set_setting('link_privacy', post_str('link_privacy') === '1' ? '1' : '0');

        $lockEnabled = post_str('network_lock_enabled') === '1';
        $prefixes = post_str('network_allowed_prefixes');
        if ($lockEnabled) {
            $ip = normalize_ip(client_ip());
            $list = array_filter(array_map('trim', explode(',', $prefixes)));
            $matches = false;
            foreach ($list as $p) { if (str_starts_with($ip, $p)) { $matches = true; break; } }
            if (!$matches) {
                $octets = explode('.', $ip);
                $auto = count($octets) >= 3 ? implode('.', array_slice($octets, 0, 3)) . '.' : $ip;
                $list[] = $auto;
                $prefixes = implode(',', $list);
                flash('warning', 'Aapka current IP (' . $ip . ') allow-list me nahi tha — safety ke liye "' . $auto . '" automatically add kar diya gaya hai.');
            }
        }
        set_setting('network_lock_enabled', $lockEnabled ? '1' : '0');
        set_setting('network_allowed_prefixes', $prefixes);
        audit_log('settings_privacy_saved', 'lock=' . post_str('network_lock_enabled'));
        flash('success', 'Privacy aur network settings save ho gayi.');
        redirect('settings', ['tab' => 'privacy']);
    }

    if ($action === 'reset_link_tokens') {
        try {
            db()->exec("DELETE FROM route_tokens");
            audit_log('link_tokens_reset');
            flash('success', 'Saare purane private links expire ho gaye. Ab jo bhi link kholega, naya token ban jayega.');
        } catch (Throwable $e) {
            flash('error', 'Links reset nahi ho paye.');
        }
        redirect('settings', ['tab' => 'privacy']);
    }

    /* ---------- Roles & Teams (v2.3) ---------- */
    if ($action === 'save_role_rules') {
        // v2.3: Admin + admin-power roles (Manager/Tech/HR) — Settings me Manager access ON ho to
        if (!rp_is_super_admin() && !(($me['role'] ?? '') === 'Manager' && setting('rp_manager_can_settings', '1') === '1')) {
            flash('error', 'Role power sirf Admin (ya allowed Manager) badal sakta hai — Settings → Roles & Teams me Manager access ON karein.');
            redirect('settings', ['tab' => 'roles']);
        }
        $adminRoles = [];
        foreach (['Manager', 'Technical'] as $r) {
            if (post_str('adminrole_' . $r) === '1') $adminRoles[] = $r;
        }
        set_setting('rp_admin_roles', implode(',', $adminRoles));

        $bools = [
            'rp_global_mobile_lock', 'rp_show_owner_on_dupe', 'rp_dup_mask_owner',
            'rp_follow_hide_until', 'rp_follow_require_time', 'rp_follow_sort_top',
            'rp_status_datetime_lock', 'rp_search_by_mobile', 'rp_tasks_enabled',
            'rp_announce_enabled', 'rp_activity_feed', 'rp_leave_approval', 'rp_probation_reminder',
        ];
        foreach ($bools as $k) {
            set_setting($k, post_str($k) === '1' ? '1' : '0');
        }
        $techUsers = post_str('rp_tech_can_users') === '1' ? '1' : '0';
        $hrUsers   = post_str('rp_hr_can_users') === '1' ? '1' : '0';
        set_setting('rp_tech_can_users', $techUsers);
        set_setting('rp_hr_can_users', $hrUsers);
        $mgrSettings = post_str('rp_manager_can_settings') === '1' ? '1' : '0';
        set_setting('rp_manager_can_settings', $mgrSettings);

        $followMode = post_str('rp_follow_mode');
        if (in_array($followMode, ['bottom', 'hide', 'off'], true)) {
            set_setting('rp_follow_mode', $followMode);
        }
        $grace = max(0, min(72, post_int('rp_follow_grace_hours')));
        set_setting('rp_follow_grace_hours', (string)$grace);
        $stale = max(1, min(90, post_int('rp_client_stale_days')));
        set_setting('rp_client_stale_days', (string)$stale);
        $leaveMax = max(1, min(365, post_int('rp_leave_max_days')));
        set_setting('rp_leave_max_days', (string)$leaveMax);

        audit_log('settings_roles_saved', 'admin_roles=' . implode(',', $adminRoles));
        flash('success', 'Roles & team rules save ho gaye.');
        redirect('settings', ['tab' => 'roles']);
    }

    /* ---------- Attendance rules ---------- */
    if ($action === 'save_attendance_rules') {
        $inCut  = att_norm_hhmm(post_str('att_in_cutoff'));
        $outCut = att_norm_hhmm(post_str('att_out_cutoff'));

        if ($inCut === null || $outCut === null) {
            flash('error', 'IN aur OUT dono timing sahi format me dein.');
            redirect('settings', ['tab' => 'attendance']);
        }
        if (att_minutes($inCut) >= att_minutes($outCut)) {
            flash('error', 'IN ka time OUT ke time se pehle hona chahiye.');
            redirect('settings', ['tab' => 'attendance']);
        }
        set_setting('att_in_cutoff', $inCut);
        set_setting('att_out_cutoff', $outCut);
        set_setting('att_self_mark', post_str('att_self_mark') === '1' ? '1' : '0');
        set_setting('att_auto_leave', post_str('att_auto_leave') === '1' ? '1' : '0');
        set_setting('rp_absent_autosync', post_str('att_auto_leave') === '1' ? '1' : '0');
        set_setting('rp_absent_rule', '1');
        set_setting('rp_only_admin_leave', post_str('rp_only_admin_leave') === '1' ? '1' : '0');
        $afterT = att_norm_hhmm(post_str('rp_absent_after'));
        if ($afterT !== null) set_setting('rp_absent_after', $afterT);
        $absStatus = post_str('rp_absent_status') === 'Leave' ? 'Leave' : 'Absent';
        set_setting('rp_absent_status', $absStatus);
        $leaveDays = max(0, min(365, post_int('rp_leave_edit_days')));
        set_setting('rp_leave_edit_days', (string)$leaveDays);
        audit_log('settings_attendance_saved', 'in=' . $inCut . ' out=' . $outCut . ' auto=' . $absStatus);
        flash('success', 'Attendance rules save ho gaye — IN ' . fmt_time($inCut) . ' tak, OUT ' . fmt_time($outCut) . ' ke baad.');
        redirect('settings', ['tab' => 'attendance']);
    }

    if ($action === 'sync_attendance') {
        set_setting('attendance_synced_until', '');
        sync_auto_leave();
        flash('success', 'Attendance auto-mark sync complete ho gaya.');
        redirect('settings', ['tab' => 'attendance']);
    }

    /* ---------- Statuses ---------- */
    if ($action === 'save_status_rules') {
        if (!can('settings.statuses')) {
            flash('error', 'Status rules badalne ki permission aapke paas nahi hai.');
            redirect('settings', ['tab' => 'statuses']);
        }
        $final = post_str('final_status');
        if ($final !== '' && in_array($final, status_names(), true)) {
            set_setting('final_status', $final);
            audit_log('settings_final_status_saved', $final);
            flash('success', 'Final status "' . $final . '" set ho gaya — ye status ek baar lagne ke baad lock ho jayega.');
        } else {
            flash('error', 'Valid status select karein.');
        }
        redirect('settings', ['tab' => 'statuses']);
    }

    /* ---------- Completed lock rules ---------- */
    if ($action === 'save_lock_rules') {
        if (!can('settings.statuses')) {
            flash('error', 'Ye setting badalne ki permission aapke paas nahi hai.');
            redirect('settings', ['tab' => 'statuses']);
        }
        set_setting('final_lock_enabled', post_str('final_lock_enabled') === '1' ? '1' : '0');
        $scope = post_str('final_lock_scope');
        if (!in_array($scope, ['entry', 'status', 'full'], true)) $scope = 'entry';
        set_setting('final_lock_scope', $scope);
        set_setting('final_admin_unlock', post_str('final_admin_unlock') === '1' ? '1' : '0');
        audit_log('settings_lock_rules_saved', 'scope=' . $scope);
        flash('success', 'Completed lock rules save ho gaye.');
        redirect('settings', ['tab' => 'statuses']);
    }

    /* ---------- Reports + EOD ---------- */
    if ($action === 'save_calls_rules') {
        set_setting('eod_gate_enabled', post_str('eod_gate_enabled') === '1' ? '1' : '0');
        set_setting('report_entry_others', post_str('report_entry_others') === '1' ? '1' : '0');
        $bd = post_int('report_backdate_days');
        set_setting('report_backdate_days', (string)max(0, min(365, $bd)));
        set_setting('rp_report_form_enabled', post_str('rp_report_form_enabled') === '1' ? '1' : '0');
        audit_log('settings_reports_saved');
        flash('success', 'Reports aur EOD settings save ho gayi.');
        redirect('settings', ['tab' => 'calls']);
    }

    /* ---------- Recycle Bin ---------- */
    if ($action === 'save_recycle_rules') {
        if (!rp_is_super_admin()) deny_access('Ye setting sirf Admin badal sakta hai.');
        set_setting('rp_rb_enabled', post_str('rp_rb_enabled') === '1' ? '1' : '0');
        set_setting('rp_rb_client_cascade', post_str('rp_rb_client_cascade') === '1' ? '1' : '0');
        set_setting('rp_rb_retention_days', (string)max(0, min(3650, post_int('rp_rb_retention_days'))));
        audit_log('settings_recycle_saved');
        flash('success', 'Recycle Bin settings save ho gayi.');
        redirect('settings', ['tab' => 'recycle']);
    }

    if ($action === 'rb_restore') {
        if (!rp_is_super_admin()) deny_access('Recycle Bin se sirf Admin restore kar sakta hai.');
        $rbId = post_int('id');
        [$ok, $msg] = rb_restore($rbId, (int)$me['id']);
        flash($ok ? 'success' : 'error', $msg);
        redirect('settings', ['tab' => 'recycle']);
    }

    if ($action === 'rb_purge_one') {
        if (!rp_is_super_admin()) deny_access('Recycle Bin sirf Admin manage karta hai.');
        $rbId = post_int('id');
        db()->prepare("DELETE FROM recycle_bin WHERE id = ?")->execute([$rbId]);
        audit_log('recycle_purged_one', 'id=' . $rbId);
        flash('success', 'Entry hamesha ke liye delete ho gayi.');
        redirect('settings', ['tab' => 'recycle']);
    }

    if ($action === 'rb_empty') {
        if (!rp_is_super_admin()) deny_access('Recycle Bin sirf Admin manage karta hai.');
        $n = (int)db()->query("SELECT COUNT(*) FROM recycle_bin WHERE restored_at IS NULL")->fetchColumn();
        db()->exec("DELETE FROM recycle_bin");
        audit_log('recycle_emptied', 'count=' . $n);
        flash('success', 'Recycle Bin khaali kar diya (' . $n . ' entries).');
        redirect('settings', ['tab' => 'recycle']);
    }

    /* ---------- Calendar rules ---------- */
    if ($action === 'save_calendar_rules') {
        set_setting('event_visibility', post_str('event_visibility') === '1' ? '1' : '0');
        $dv = post_str('event_default_visibility');
        if (!in_array($dv, ['all', 'personal', 'selected'], true)) $dv = 'all';
        set_setting('event_default_visibility', $dv);
        set_setting('rp_cal_any_user_add', post_str('rp_cal_any_user_add') === '1' ? '1' : '0');
        set_setting('rp_cal_owner_edit_only', post_str('rp_cal_owner_edit_only') === '1' ? '1' : '0');
        set_setting('rp_cal_admin_all', post_str('rp_cal_admin_all') === '1' ? '1' : '0');
        audit_log('settings_calendar_saved');
        flash('success', 'Calendar settings save ho gayi.');
        redirect('settings', ['tab' => 'calendar']);
    }

    /* ---------- Collections (client link + edit rules) ---------- */
    if ($action === 'save_collection_rules') {
        if (!can('settings.statuses')) {
            flash('error', 'Ye setting badalne ki permission aapke paas nahi hai.');
            redirect('settings', ['tab' => 'collections']);
        }
        set_setting('coll_auto_client', post_str('coll_auto_client') === '1' ? '1' : '0');
        $scope = post_str('coll_edit_scope');
        if (!in_array($scope, ['managers', 'own', 'nobody'], true)) $scope = 'managers';
        set_setting('coll_edit_scope', $scope);
        set_setting('coll_assign_others', post_str('coll_assign_others') === '1' ? '1' : '0');
        $dup = post_str('dup_client_rule');
        set_setting('dup_client_rule', $dup === 'mobile' ? 'mobile' : 'name_mobile');
        audit_log('settings_collections_saved', 'scope=' . $scope . ' dup=' . $dup);
        flash('success', 'Collection settings save ho gayi.');
        redirect('settings', ['tab' => 'collections']);
    }

    /* ---------- Notifications ---------- */
    if ($action === 'save_notify_rules') {
        foreach (['chat_notify', 'chat_notify_sound', 'chat_notify_popup', 'chat_notify_desktop', 'chat_groups'] as $k) {
            set_setting($k, post_str($k) === '1' ? '1' : '0');
        }
        audit_log('settings_notify_saved');
        flash('success', 'Notification settings save ho gayi.');
        redirect('settings', ['tab' => 'notifications']);
    }

    if ($action === 'add_status') {
        if (!can('settings.statuses')) {
            flash('error', 'Naya status add karne ki permission aapke paas nahi hai.');
            redirect('settings', ['tab' => 'statuses']);
        }
        $name = post_str('status_name');
        $color = post_str('status_color', '#6366f1');
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) $color = '#6366f1';
        if (mb_strlen($name) < 2) {
            flash('error', 'Status name kam se kam 2 characters ka ho.');
            redirect('settings', ['tab' => 'statuses']);
        }
        $stmt = db()->prepare("SELECT COUNT(*) FROM statuses WHERE LOWER(name) = LOWER(?)");
        $stmt->execute([$name]);
        if ($stmt->fetchColumn()) {
            flash('error', 'Ye status pehle se exist karta hai.');
            redirect('settings', ['tab' => 'statuses']);
        }
        $sort = (int)db()->query("SELECT COALESCE(MAX(sort_order),0) + 1 FROM statuses")->fetchColumn();
        db()->prepare("INSERT INTO statuses (name, color, sort_order) VALUES (?,?,?)")->execute([$name, $color, $sort]);
        audit_log('status_added', $name);
        flash('success', 'Naya status "' . $name . '" add ho gaya — ab client list, pipeline aur forms me available hai.');
        redirect('settings', ['tab' => 'statuses']);
    }

    if ($action === 'delete_status') {
        if (!can('settings.statuses')) {
            flash('error', 'Status delete karne ki permission aapke paas nahi hai.');
            redirect('settings', ['tab' => 'statuses']);
        }
        $id = post_int('id');
        $stmt = db()->prepare("SELECT * FROM statuses WHERE id = ?");
        $stmt->execute([$id]);
        $st = $stmt->fetch();
        if ($st) {
            $used = db()->prepare("SELECT COUNT(*) FROM clients WHERE status = ?");
            $used->execute([$st['name']]);
            if ((int)$used->fetchColumn() > 0) {
                flash('error', 'Ye status clients me use ho raha hai — pehle un clients ka status badlein.');
                redirect('settings', ['tab' => 'statuses']);
            }
            db()->prepare("DELETE FROM statuses WHERE id = ?")->execute([$id]);
            audit_log('status_deleted', (string)$st['name']);
            flash('success', 'Status delete ho gaya.');
        }
        redirect('settings', ['tab' => 'statuses']);
    }

    /* ---------- SMTP ---------- */
    if ($action === 'save_smtp') {
        foreach (['smtp_host' => 'smtp_host', 'smtp_port' => 'smtp_port', 'smtp_secure' => 'smtp_secure',
                  'smtp_username' => 'smtp_username', 'smtp_password' => 'smtp_password',
                  'smtp_from' => 'smtp_from', 'smtp_from_name' => 'smtp_from_name'] as $field => $key) {
            set_setting($key, post_str($field));
        }
        set_setting('smtp_enabled', post_str('smtp_enabled') === '1' ? '1' : '0');
        audit_log('settings_smtp_saved');
        flash('success', 'SMTP settings save ho gayi. Ab test email bhej kar check karein.');
        redirect('settings', ['tab' => 'email']);
    }

    if ($action === 'test_email') {
        $email = mailer();
        $otp = (string)random_int(100000, 999999);
        $body = otp_email_template($me['username'], $otp, (int)cfg('otp_expiry_minutes', 10));
        $ok = $email->send($me['email'], 'SMTP Test — ' . setting('app_name', 'RP Master CRM'), $body);
        if ($ok) {
            flash('success', 'Test email ' . $me['email'] . ' par bhej di gayi hai. Inbox check karein.');
        } else {
            flash('error', 'Test email fail: ' . implode(' | ', $email->log));
        }
        redirect('settings', ['tab' => 'email']);
    }
}

/* ---------------------------------------------------------------
   Data
   --------------------------------------------------------------- */
$statuses = status_list(true);
$driver = db_driver();
$dbi = db_diagnostics();
$counts = [
    'users' => table_count('users'),
    'clients' => table_count('clients'),
    'collections' => table_count('collections'),
    'remarks' => table_count('client_remarks'),
    'attendance' => table_count('attendance'),
    'events' => table_count('events'),
    'chats' => table_count('chats'),
];
$monthTotal = collection_total(null, date('Y-m-01'), today());

$smtpOn = setting('smtp_enabled', '0') === '1';
$demoOn = setting('demo_mode', '0') === '1';
$lockOn = setting('network_lock_enabled', '0') === '1';
$linkPrivacy = setting('link_privacy', '1') === '1';

// Public form state
$intakeEnabled = setting('intake_enabled', '1') === '1';
$intakeAssignee = (int)(setting('intake_assign_user_id', '0') ?: 0);
if (!find_user($intakeAssignee)) {
    try {
        $a = db()->query("SELECT id FROM users WHERE role = 'Admin' ORDER BY status = 'Active' DESC, id ASC LIMIT 1")->fetchColumn();
        if (!$a) $a = db()->query("SELECT id FROM users ORDER BY id ASC LIMIT 1")->fetchColumn();
        $intakeAssignee = (int)$a;
    } catch (Throwable $e) {
        $intakeAssignee = (int)$me['id'];
    }
}
$intakeUsers = [];
try {
    $intakeUsers = db()->query("SELECT id, username, role, status FROM users ORDER BY status = 'Active' DESC, username ASC")->fetchAll();
} catch (Throwable $e) {
}
$intakeUrl = absolute_url('/intake.php');
$intakeCount = 0;
try {
    $stmt = db()->prepare("SELECT COUNT(*) FROM edit_logs WHERE entity_type = 'client' AND field_name = 'Source' AND new_value LIKE 'Public form%' AND changed_at >= ?");
    $stmt->execute([date('Y-m-d 00:00:00', strtotime('-30 days'))]);
    $intakeCount = (int)$stmt->fetchColumn();
} catch (Throwable $e) {
    $intakeCount = 0;
}

$linkCount = 0;
try {
    $linkCount = (int)db()->query("SELECT COUNT(*) FROM route_tokens")->fetchColumn();
} catch (Throwable $e) {
    $linkCount = 0;
}

// Permissions
$permMatrix = perm_matrix();
$permGroups = perm_definitions();
$userAccess = [];
try {
    $userAccess = db()->query("SELECT id, username, role, status FROM users WHERE role <> 'Admin' ORDER BY role ASC, username ASC")->fetchAll();
} catch (Throwable $e) {
}

$pageTitle = 'Settings';
$activePage = 'settings';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Configuration</p>
    <h1>Settings</h1>
    <p class="sub">Sab kuch 13 saaf sections me — jo chahiye usi par click karein</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-ghost" href="<?= e(url('users')) ?>"><?= icon('users', 15) ?> Users</a>
    <a class="btn btn-ghost" href="<?= e(base_url()) ?>/setup.php"><?= icon('database', 15) ?> Setup / Reset DB</a>
  </div>
</div>

<div class="settings-shell" data-tab="<?= e($tab) ?>">

  <!-- ============ Sidebar ============ -->
  <nav class="settings-nav" aria-label="Settings sections">
    <div class="snav-group">Shuruaat</div>
    <a class="snav" data-tab="overview" href="#overview">
      <span class="snav-ico"><?= icon('dashboard', 15) ?></span>
      <span class="snav-txt"><span>Overview</span><span class="snav-sub">Ek nazar me sab status</span></span>
    </a>
    <a class="snav" data-tab="general" href="#general">
      <span class="snav-ico"><?= icon('settings', 15) ?></span>
      <span class="snav-txt"><span>General</span><span class="snav-sub">App naam, demo mode</span></span>
    </a>

    <div class="snav-group">Team &amp; Access</div>
    <a class="snav" data-tab="roles" href="#roles">
      <span class="snav-ico"><?= icon('users', 15) ?></span>
      <span class="snav-txt"><span>Roles &amp; Teams</span><span class="snav-sub">Kaun kitna dekhe</span></span>
    </a>
    <a class="snav" data-tab="access" href="#access">
      <span class="snav-ico"><?= icon('shield', 15) ?></span>
      <span class="snav-txt"><span>Access &amp; Roles</span><span class="snav-sub">Kaun kya kar sakta hai</span></span>
    </a>

    <div class="snav-group">Roz ka kaam</div>
    <a class="snav" data-tab="attendance" href="#attendance">
      <span class="snav-ico"><?= icon('attendance', 15) ?></span>
      <span class="snav-txt"><span>Attendance</span><span class="snav-sub">IN / OUT timing rules</span></span>
    </a>
    <a class="snav" data-tab="statuses" href="#statuses">
      <span class="snav-ico"><?= icon('list', 15) ?></span>
      <span class="snav-txt"><span>Client Statuses</span><span class="snav-sub">Pipeline + final lock</span></span>
    </a>
    <a class="snav" data-tab="calendar" href="#calendar">
      <span class="snav-ico"><?= icon('calendar', 15) ?></span>
      <span class="snav-txt"><span>Calendar &amp; Events</span><span class="snav-sub">Kisko event dikhe</span></span>
    </a>
    <a class="snav" data-tab="collections" href="#collections">
      <span class="snav-ico"><?= icon('collection', 15) ?></span>
      <span class="snav-txt"><span>Collections</span><span class="snav-sub">Client link + edit rules</span></span>
    </a>
    <a class="snav" data-tab="calls" href="#calls">
      <span class="snav-ico"><?= icon('trending', 15) ?></span>
      <span class="snav-txt"><span>Reports &amp; EOD</span><span class="snav-sub">Calls + Prospect/Completed</span></span>
    </a>

    <div class="snav-group">Logon se judi</div>
    <a class="snav" data-tab="notifications" href="#notifications">
      <span class="snav-ico"><?= icon('bell', 15) ?></span>
      <span class="snav-txt"><span>Notifications</span><span class="snav-sub">Popup, sound, desktop</span></span>
    </a>
    <a class="snav" data-tab="email" href="#email">
      <span class="snav-ico"><?= icon('mail', 15) ?></span>
      <span class="snav-txt"><span>Email &amp; OTP</span><span class="snav-sub">SMTP, login OTP</span></span>
    </a>
    <a class="snav" data-tab="intake" href="#intake">
      <span class="snav-ico"><?= icon('user-plus', 15) ?></span>
      <span class="snav-txt"><span>Public Form</span><span class="snav-sub">Client khud details bhare</span></span>
    </a>

    <div class="snav-group">System</div>
    <?php if (rp_is_super_admin()): ?>
    <a class="snav" data-tab="recycle" href="#recycle">
      <span class="snav-ico"><?= icon('trash', 15) ?></span>
      <span class="snav-txt"><span>Recycle Bin</span><span class="snav-sub">Delete hua data wapas</span></span>
    </a>
    <?php endif; ?>
    <a class="snav" data-tab="privacy" href="#privacy">
      <span class="snav-ico"><?= icon('lock', 15) ?></span>
      <span class="snav-txt"><span>Privacy &amp; Network</span><span class="snav-sub">Links, Wi-Fi lock</span></span>
    </a>
    <a class="snav" data-tab="app" href="#app">
      <span class="snav-ico"><?= icon('download', 15) ?></span>
      <span class="snav-txt"><span>Install as App</span><span class="snav-sub">Desktop / mobile</span></span>
    </a>
    <a class="snav" data-tab="database" href="#database">
      <span class="snav-ico"><?= icon('database', 15) ?></span>
      <span class="snav-txt"><span>Database</span><span class="snav-sub">Connection &amp; tools</span></span>
    </a>
  </nav>

  <!-- ============ Panels ============ -->
  <div class="settings-panels">

    <!-- ================= OVERVIEW ================= -->
    <section class="sp" data-tab="overview">
      <div class="sp-head">
        <h2><?= icon('dashboard', 19) ?> Overview</h2>
        <p>Poori app ki sehat ek hi jagah. Jo laal / peela dikhe, usi tab par jaakar theek karein.</p>
      </div>

      <div class="ov-grid mb-3">
        <div class="ov-tile">
          <span class="ov-ico <?= $driver === 'mysql' ? 'green' : 'red' ?>"><?= icon('database', 16) ?></span>
          <div>
            <div class="ov-title">Database</div>
            <div class="ov-val"><?= e(strtoupper($driver)) ?></div>
            <div class="ov-sub"><?= e($dbi['database']) ?> · <?= e($dbi['host']) ?></div>
          </div>
        </div>
        <div class="ov-tile">
          <span class="ov-ico <?= $smtpOn ? 'green' : 'amber' ?>"><?= icon('mail', 16) ?></span>
          <div>
            <div class="ov-title">Login OTP</div>
            <div class="ov-val"><?= $smtpOn ? 'SMTP ON' : 'Demo mode' ?></div>
            <div class="ov-sub"><?= $smtpOn ? e(setting('smtp_host', 'smtp')) : 'Code screen par dikhta hai' ?></div>
          </div>
        </div>
        <div class="ov-tile">
          <span class="ov-ico <?= $lockOn ? 'green' : 'amber' ?>"><?= icon('wifi', 16) ?></span>
          <div>
            <div class="ov-title">Network lock</div>
            <div class="ov-val"><?= $lockOn ? 'ON' : 'OFF' ?></div>
            <div class="ov-sub"><?= $lockOn ? 'Sirf approved IP' : 'Har network se khulta hai' ?></div>
          </div>
        </div>
        <div class="ov-tile">
          <span class="ov-ico"><?= icon('attendance', 16) ?></span>
          <div>
            <div class="ov-title">Attendance rule</div>
            <div class="ov-val">IN <?= e(fmt_time(att_default_in_cutoff())) ?></div>
            <div class="ov-sub">OUT <?= e(fmt_time(att_default_out_cutoff())) ?> ke baad</div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><div class="card-title"><?= icon('grid', 17) ?> Data</div></div>
        <div class="card-body" style="padding:6px 20px">
          <div class="detail-row"><span class="dr-label">Users</span><span class="dr-value"><?= number_format($counts['users']) ?></span></div>
          <div class="detail-row"><span class="dr-label">Clients</span><span class="dr-value"><?= number_format($counts['clients']) ?></span></div>
          <div class="detail-row"><span class="dr-label">Collections entries</span><span class="dr-value"><?= number_format($counts['collections']) ?></span></div>
          <div class="detail-row"><span class="dr-label">Is mahine ki collection</span><span class="dr-value"><?= e(inr($monthTotal)) ?></span></div>
          <div class="detail-row"><span class="dr-label">Statuses</span><span class="dr-value"><?= count($statuses) ?></span></div>
        </div>
      </div>

      <div class="card mt-3">
        <div class="card-head"><div class="card-title"><?= icon('sparkle', 17) ?> Quick actions</div></div>
        <div class="card-body">
          <div class="quick-actions">
            <a class="btn btn-soft btn-sm" href="<?= e(url('users')) ?>"><?= icon('user-plus', 14) ?> Add User</a>
            <a class="btn btn-soft btn-sm" href="#intake" data-goto="intake"><?= icon('target', 14) ?> Public form link</a>
            <a class="btn btn-soft btn-sm" href="#access" data-goto="access"><?= icon('shield', 14) ?> Access badlein</a>
            <a class="btn btn-soft btn-sm" href="<?= e(base_url()) ?>/check-db.php"><?= icon('search', 14) ?> DB Doctor</a>
            <a class="btn btn-soft btn-sm" href="#app" data-goto="app"><?= icon('download', 14) ?> App install</a>
          </div>
          <p class="text-xs text-muted mt-3" style="margin-bottom:0">Tip: left side ke kisi bhi section par click karein — page reload nahi hota, seedha wahi section khul jata hai.</p>
        </div>
      </div>
    </section>

    <!-- ================= GENERAL ================= -->
    <section class="sp" data-tab="general">
      <div class="sp-head">
        <h2><?= icon('settings', 19) ?> General</h2>
        <p>App ka naam aur login ka demo mode. Ye sabse basic settings hain.</p>
      </div>
      <div class="sp-stack">
        <form method="post" class="card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_general">
          <input type="hidden" name="tab" value="general">
          <div class="card-head">
            <div><div class="card-title"><?= icon('settings', 17) ?> App details</div>
            <div class="card-sub">Naam sidebar, login page aur emails me dikhta hai</div></div>
          </div>
          <div class="card-body">
            <div class="field">
              <label class="label">App Name</label>
              <input class="input" name="app_name" maxlength="80" value="<?= e(setting('app_name', 'RP Master CRM')) ?>">
              <span class="hint">Poora naam badalna ho (jaise “RP INFOTECH CRM”) to yahan likhein.</span>
            </div>
            <div class="divider"></div>
            <label class="check-row">
              <input type="checkbox" name="demo_mode" value="1" <?= $demoOn ? 'checked' : '' ?>>
              <span class="check-copy">
                <strong>Demo Mode (OTP screen par code dikhana)</strong>
                <span>Sirf tab ON rakhein jab email (SMTP) set nahi hua ho. Live site par OFF — warna koi bhi code padh kar login kar sakta hai.</span>
              </span>
            </label>
          </div>
          <div class="card-foot" style="display:flex;justify-content:flex-end">
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save General</button>
          </div>
        </form>

        <div class="card">
          <div class="card-head">
            <div><div class="card-title"><?= icon('image', 17) ?> App Logo (PDF v2.4)</div>
            <div class="card-sub">Sirf <b>Admin</b> logo badal sakta hai. PNG/JPG/WebP/GIF, max 2 MB — sidebar me dikhega.</div></div>
          </div>
          <div class="card-body" style="display:grid;gap:12px">
            <?php if (setting('app_logo', '')): ?>
              <div style="display:flex;align-items:center;gap:12px">
                <img src="<?= e(base_url()) ?>/<?= e(setting('app_logo')) ?>" alt="Current app logo" style="height:48px;width:auto;border-radius:8px;border:1px solid var(--border);background:#fff;padding:4px">
                <span class="hint" style="margin:0">Abhi ye custom logo chal raha hai.</span>
              </div>
            <?php else: ?>
              <p class="hint" style="margin:0">Abhi default logo chal raha hai. Neeche se apna logo upload karein.</p>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="upload_app_logo">
              <input type="hidden" name="tab" value="general">
              <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.gif" class="input" style="max-width:300px" <?= rp_is_super_admin() ? '' : 'disabled' ?>>
              <button class="btn btn-primary btn-sm" type="submit" <?= rp_is_super_admin() ? '' : 'disabled' ?>><?= icon('check', 14) ?> Upload Logo</button>
              <?php if (setting('app_logo', '')): ?><button class="btn btn-ghost btn-sm" type="submit" name="remove_logo" value="1" <?= rp_is_super_admin() ? '' : 'disabled' ?>>Remove (default par wapas)</button><?php endif; ?>
            </form>
            <?php if (!rp_is_super_admin()): ?><p class="hint" style="margin:0">Logo badalna sirf Admin ke liye hai — aap sirf dekh sakte hain.</p><?php endif; ?>
          </div>
        </div>

        <div class="card">
          <div class="card-head"><div class="card-title"><?= icon('briefcase', 17) ?> App info</div></div>
          <div class="card-body" style="padding:6px 20px">
            <div class="detail-row"><span class="dr-label">Version</span><span class="dr-value">v<?= e(cfg('version', '1.0.0')) ?></span></div>
            <div class="detail-row"><span class="dr-label">PHP</span><span class="dr-value"><?= e(PHP_VERSION) ?> · <?= e(PHP_SAPI) ?></span></div>
            <div class="detail-row"><span class="dr-label">Timezone</span><span class="dr-value"><?= e(date_default_timezone_get()) ?></span></div>
            <div class="detail-row"><span class="dr-label">Aapka role</span><span class="dr-value"><?= e($me['role']) ?></span></div>
            <div class="detail-row"><span class="dr-label">CSS / JS build</span><span class="dr-value mono text-xs"><?= e(asset_tag('css/app.css')) ?> · <?= e(asset_tag('js/app.js')) ?></span></div>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= ROLES & TEAMS (v2.3) ================= -->
    <section class="sp" data-tab="roles">
      <div class="sp-head">
        <h2><?= icon('users', 19) ?> Roles &amp; Teams</h2>
        <p>Kaun poora CRM dekhe, kaun sirf apni team — aur client number ka global lock.</p>
      </div>

      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_role_rules">
        <input type="hidden" name="tab" value="roles">

        <div class="card-head">
          <div><div class="card-title"><?= icon('shield', 17) ?> Role hierarchy — "All as Admin"</div>
            <div class="card-sub">Ye roles poore CRM ka data dekh/kar sakte hain (Admin hamesha sab kuch)</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:12px">
          <div class="role-grid">
            <div class="role-card on"><b>Admin</b><span>Hamesha sab kuch — lock</span><span class="role-pill indigo">Always full</span></div>
            <label class="role-card <?= in_array('Manager', rp_admin_power_roles(), true) ? 'on' : '' ?>">
              <b>Manager</b><span>Poore CRM ka access</span>
              <input type="checkbox" name="adminrole_Manager" value="1" <?= in_array('Manager', rp_admin_power_roles(), true) ? 'checked' : '' ?>>
            </label>
            <label class="role-card <?= in_array('Technical', rp_admin_power_roles(), true) ? 'on' : '' ?>">
              <b>Technical</b><span>Poore CRM ka access</span>
              <input type="checkbox" name="adminrole_Technical" value="1" <?= in_array('Technical', rp_admin_power_roles(), true) ? 'checked' : '' ?>>
            </label>
            <div class="role-card locked"><b>HR</b><span>Jo Access tab me ON hai sirf wahi — khaaskar attendance/reports view, client create/delete OFF (PDF table)</span><span class="role-pill violet">Permission based</span></div>
            <div class="role-card locked"><b>Team Leader</b><span>Sirf apne team members ka data</span><span class="role-pill violet">Team only</span></div>
            <div class="role-card locked"><b>Team Member</b><span>Sirf apna data</span><span class="role-pill slate">Own only</span></div>
          </div>
          <div class="notice"><?= icon('info', 14) ?><span><b>v2.4 PDF update:</b> HR ab "All as Admin" nahi hai — HR ko poora access sirf Access &amp; Roles tab ke toggles se milega. Manager + Technical abhi bhi poora CRM dekh sakte hain.<br>Team Leader kise kahein — <a href="<?= e(url('teams')) ?>"><b>Teams</b></a> page se team banayein aur leader chunein. Users page par bhi har user ka Team / Team Leader set hota hai.</span></div>
        </div>

        <div class="divider"></div>

        <div class="card-head">
          <div><div class="card-title"><?= icon('lock', 17) ?> Client number ka global lock</div>
            <div class="card-sub">Ek mobile number poore CRM me sirf ek baar — kisi bhi user ke paas</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="rp_global_mobile_lock" value="1" <?= setting('rp_global_mobile_lock', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Ek mobile = poore CRM me ek client (recommended ON)</strong>
              <span>OFF karne par har user apne hisaab se naya client bana sakta hai — duplicate numbers badh jayenge.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_show_owner_on_dupe" value="1" <?= setting('rp_show_owner_on_dupe', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Duplicate par "kiske paas hai" dikhe</strong>
              <span>Number already hai to kis user ke paas hai — naam ke saath.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_dup_mask_owner" value="1" <?= setting('rp_dup_mask_owner', '0') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Owner ka naam chhupao (sirf role dikhe)</strong>
              <span>ON karne par "Manager ke paas hai" dikhega, naam nahi.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_search_by_mobile" value="1" <?= setting('rp_search_by_mobile', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Mobile number se global search</strong>
              <span>Koi bhi number search kare to "kiske paas hai" result milega.</span></span>
          </label>
        </div>

        <div class="divider"></div>

        <div class="card-head">
          <div><div class="card-title"><?= icon('clock', 17) ?> Follow-up &amp; status date-time</div>
            <div class="card-sub">Future follow-up ka rule — client kab hide aur kab sabse upar aaye</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="rp_status_datetime_lock" value="1" <?= setting('rp_status_datetime_lock', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Status/remark ki date future me na ja sake</strong>
              <span>Remark ki date aaj tak hi — future ke liye "Next follow-up" field hai.</span></span>
          </label>
          <div class="field">
            <label class="label">Future follow-up ka mode (PDF final rule)</label>
            <select class="select" name="rp_follow_mode" style="max-width:420px">
              <?php $fm = rp_follow_mode(); ?>
              <option value="bottom" <?= $fm === 'bottom' ? 'selected' : '' ?>>Bottom list (recommended) — future follow-up client sabse neeche, "Future Follow-ups" view me dikhega</option>
              <option value="hide" <?= $fm === 'hide' ? 'selected' : '' ?>>Hide — follow-up time tak client list se gayab (sirf purane mode)</option>
              <option value="off" <?= $fm === 'off' ? 'selected' : '' ?>>Off — koi khaas handling nahi, normal list</option>
            </select>
            <span class="hint">Ek hi calendar se date + time chuniye (remark date future bhi ho sakti hai). Time aate hi client wapas top par bhi aa sakta hai — neeche wala toggle dekhein.</span>
          </div>
          <label class="check-row">
            <input type="checkbox" name="rp_follow_hide_until" value="1" <?= setting('rp_follow_hide_until', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>(Purana) Follow-up tak client hide — sirf "Hide" mode me lagu</strong>
              <span>Mode "Bottom list" par hai to ye checkbox kaam nahi karega — client neeche jayega, gayab nahi hoga.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_follow_require_time" value="1" <?= setting('rp_follow_require_time', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Follow-up me time zaroori</strong>
              <span>Sirf date nahi — ghanta bhi chunna padega.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_follow_sort_top" value="1" <?= setting('rp_follow_sort_top', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Due follow-up wale clients sabse upar</strong>
              <span>Jiska time aa gaya wo list me top par.</span></span>
          </label>
          <div class="form-grid">
            <div class="field">
              <label class="label">Follow-up kitne ghante pehle dikhe</label>
              <input class="input" type="number" name="rp_follow_grace_hours" min="0" max="72" value="<?= (int)setting('rp_follow_grace_hours', '0') ?>">
              <span class="hint">0 = theek time par. 2 = 2 ghante pehle se.</span>
            </div>
            <div class="field">
              <label class="label">Client "purana" kab mane (din)</label>
              <input class="input" type="number" name="rp_client_stale_days" min="1" max="90" value="<?= (int)setting('rp_client_stale_days', '7') ?>">
              <span class="hint">Itne din se contact nahi = stale client alert.</span>
            </div>
          </div>
        </div>

        <div class="divider"></div>

        <div class="card-head">
          <div><div class="card-title"><?= icon('grid', 17) ?> Office modules &amp; extra powers</div>
            <div class="card-sub">Tasks, announcements, HR rules</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="rp_tasks_enabled" value="1" <?= setting('rp_tasks_enabled', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Tasks module ON</strong><span>Kaam assign karna, due date, priority, status.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_announce_enabled" value="1" <?= setting('rp_announce_enabled', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Announcements ON</strong><span>Office noticeboard — poore office ya ek team ko.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_activity_feed" value="1" <?= setting('rp_activity_feed', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Activity feed record karein</strong><span>Kisne kya kiya — dashboard par timeline.</span></span>
          </label>
          <div class="form-grid">
            <label class="check-row">
              <input type="checkbox" name="rp_tech_can_users" value="1" <?= setting('rp_tech_can_users', '0') === '1' ? 'checked' : '' ?>>
              <span class="check-copy"><strong>Technical users manage kar sake</strong><span>Users add/edit karne ki permission.</span></span>
            </label>
            <label class="check-row">
              <input type="checkbox" name="rp_hr_can_users" value="1" <?= setting('rp_hr_can_users', '1') === '1' ? 'checked' : '' ?>>
              <span class="check-copy"><strong>HR users manage kar sake</strong><span>HR ke liye natural — staff record.</span></span>
            </label>
            <label class="check-row">
              <input type="checkbox" name="rp_manager_can_settings" value="1" <?= setting('rp_manager_can_settings', '1') === '1' ? 'checked' : '' ?>>
              <span class="check-copy"><strong>Manager settings khole</strong><span>Bina iske Manager sirf data dekhega.</span></span>
            </label>
            <label class="check-row">
              <input type="checkbox" name="rp_leave_approval" value="1" <?= setting('rp_leave_approval', '1') === '1' ? 'checked' : '' ?>>
              <span class="check-copy"><strong>Leave approval chahiye</strong><span>Leave pehle request, phir Admin/HR approve kare.</span></span>
            </label>
          </div>
          <div class="form-grid">
            <div class="field">
              <label class="label">Saal me max leave (din)</label>
              <input class="input" type="number" name="rp_leave_max_days" min="1" max="365" value="<?= (int)setting('rp_leave_max_days', '15') ?>">
            </div>
          </div>
        </div>

        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Roles &amp; Team Rules</button>
        </div>
      </form>
    </section>

    <!-- ================= ACCESS & ROLES ================= -->
    <section class="sp" data-tab="access">
      <div class="sp-head">
        <h2><?= icon('shield', 19) ?> Access &amp; Roles</h2>
        <p><b>Admin ke paas hamesha poora access rehta hai.</b> Yahan tay karein ki <b>Manager, Technical, HR, Team Leader</b> aur <b>Team Member</b> ko kya kya karne dena hai —
           jo band (OFF) kar denge, wo unke screen par dikhega hi nahi. <b>Team Leader ko sirf apni team</b>, aur <b>Team Member ko sirf apna data</b> dikhega (ye scope permission OFF/ON se alag, hamesha lagu rehta hai).</p>
      </div>

      <div class="sp-stack">
        <?php if (!rp_is_super_admin()): ?>
          <div class="notice notice-warn"><?= icon('lock', 15) ?><span>Access rules sirf Admin badal sakta hai — aap sirf dekh sakte hain.</span></div>
        <?php endif; ?>

        <form method="post" class="card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_perm_matrix">
          <input type="hidden" name="tab" value="access">

          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('users', 17) ?> Role-wise permissions</div>
              <div class="card-sub">Har role ke liye alag-alag — jo aapki team ko chahiye wahi ON rakhein</div>
            </div>
            <div class="card-actions"><span class="badge indigo"><?= count(perm_all()) ?> permissions</span></div>
          </div>

          <div class="card-body" style="padding-top:12px">
            <div class="perm-head-row" style="grid-template-columns:minmax(0,1fr) 84px 84px 84px 100px 104px">
              <span>Permission</span><span style="text-align:center">Manager</span><span style="text-align:center">Technical</span><span style="text-align:center">HR</span><span style="text-align:center">Team Leader</span><span style="text-align:center">Team Member</span>
            </div>

            <?php foreach ($permGroups as $gKey => $group): ?>
              <div class="perm-group">
                <div class="perm-group-head">
                  <strong><?= e($group['label']) ?></strong>
                  <span><?= e($group['desc']) ?></span>
                </div>
                <?php foreach ($group['perms'] as $pKey => $p): ?>
                  <?php $locked = !empty($p['locked']); ?>
                  <div class="perm-row" style="grid-template-columns:minmax(0,1fr) 84px 84px 84px 100px 104px">
                    <div>
                      <div class="perm-name"><?= e($p['label']) ?></div>
                      <div class="perm-desc"><?= e($p['desc']) ?></div>
                    </div>
                    <?php if ($locked): ?>
                      <div class="perm-locked" style="grid-column:auto" title="Security ke liye sirf Admin">🔒</div>
                      <div class="perm-locked" style="grid-column:auto" title="Security ke liye sirf Admin">🔒</div>
                      <div class="perm-locked" style="grid-column:auto" title="Security ke liye sirf Admin">🔒</div>
                      <div class="perm-locked" style="grid-column:auto" title="Sirf Admin">🔒</div>
                      <div class="perm-locked" style="grid-column:auto" title="Sirf Admin">🔒</div>
                    <?php else: ?>
                      <?php foreach (['Manager', 'Technical', 'HR', 'Team Leader', 'Team Member'] as $roleName): ?>
                      <label class="switch">
                        <input type="hidden" name="perm[<?= e($pKey) ?>][<?= e($roleName) ?>]" value="0">
                        <input type="checkbox" name="perm[<?= e($pKey) ?>][<?= e($roleName) ?>]" value="1"
                          <?= !empty($permMatrix[$pKey][$roleName]) ? 'checked' : '' ?> <?= rp_is_super_admin() ? '' : 'disabled' ?>
                          aria-label="<?= e($p['label']) ?> — <?= e($roleName) ?>">
                        <span class="switch-ui"></span>
                      </label>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="card-foot" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
            <button class="btn btn-ghost" type="submit" formnovalidate
              onclick="this.form.action.value='perm_reset';this.form.submit();return false;"><?= icon('refresh', 15) ?> Default par reset</button>
            <button class="btn btn-primary" type="submit" <?= rp_is_super_admin() ? '' : 'disabled' ?>><?= icon('check', 16) ?> Save Access</button>
          </div>
        </form>

        <div class="card">
          <div class="card-head">
            <div>
              <div class="card-title"><?= icon('user', 17) ?> Ek individual user ko alag access</div>
              <div class="card-sub">Role ka rule sab par lagta hai — kisi ek bande ko extra (ya kam) dena ho to yahan se</div>
            </div>
            <div class="card-actions"><a class="btn btn-soft btn-sm" href="<?= e(url('users')) ?>"><?= icon('users', 14) ?> Users kholein</a></div>
          </div>
          <div class="card-body" style="padding-top:6px">
            <?php foreach ($userAccess as $u): ?>
              <?php $ovCount = user_perm_override_count((int)$u['id']); ?>
              <div class="acc-row">
                <span class="avatar avatar-sm" style="background: <?= e(avatar_color($u['username'])) ?>"><?= e(initials($u['username'])) ?></span>
                <div style="flex:1;min-width:0">
                  <div class="acc-name"><?= e($u['username']) ?></div>
                  <div class="acc-meta"><?= e($u['role']) ?> · <?= e($u['userid'] ?? '') ?> · <?= $ovCount > 0 ? $ovCount . ' custom access' : 'role ke hisaab se' ?></div>
                </div>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('users', ['access_user' => $u['id']])) ?>"><?= icon('shield', 13) ?> Access</a>
              </div>
            <?php endforeach; ?>
            <?php if (!$userAccess): ?>
              <p class="text-sm text-muted" style="margin:0">Admin ke alawa koi user nahi hai. Users page se team add karein.</p>
            <?php endif; ?>
            <div class="notice mt-3"><?= icon('shield', 14) ?><span>Per-user access role ke rule ko <b>override</b> karta hai — sirf us ek user par lagta hai. Baaki team par role wala rule hi chalta rehta hai.</span></div>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= ATTENDANCE ================= -->
    <section class="sp" data-tab="attendance">
      <div class="sp-head">
        <h2><?= icon('attendance', 19) ?> Attendance</h2>
        <p>Green / red ka rule, self-mark aur auto-leave — teeno ek jagah.</p>
      </div>
      <div class="sp-stack">
        <form method="post" class="card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_attendance_rules">
          <input type="hidden" name="tab" value="attendance">
          <div class="card-head"><div><div class="card-title"><?= icon('clock', 17) ?> Office timing (green / red)</div>
            <div class="card-sub">Is timing ke andar IN = green, baad me = red. OUT isi ke hisaab se check hota hai.</div></div></div>
          <div class="card-body">
            <div class="form-grid">
              <div class="field">
                <label class="label">IN ka last time</label>
                <input class="input" type="time" name="att_in_cutoff" value="<?= e(att_default_in_cutoff()) ?>">
                <span class="hint">Is samay tak IN ho gaya to green. Iske baad = <b>Late</b> (red).</span>
              </div>
              <div class="field">
                <label class="label">OUT ka time</label>
                <input class="input" type="time" name="att_out_cutoff" value="<?= e(att_default_out_cutoff()) ?>">
                <span class="hint">Is samay ke baad OUT = green. Pehle nikalna ho to <b>Early</b> (red).</span>
              </div>
            </div>
            <div class="divider"></div>
            <label class="check-row">
              <input type="checkbox" name="att_self_mark" value="1" <?= att_self_mark_enabled() ? 'checked' : '' ?>>
              <span class="check-copy"><strong>Users khud apni attendance mark kar sakein</strong>
                <span>OFF karne par sirf wahi log IN/OUT laga sakte hain jinko Access Control me “Apni IN/OUT” diya ho.</span></span>
            </label>
            <div class="divider"></div>
            <label class="check-row">
              <input type="checkbox" name="att_auto_leave" value="1" <?= att_absent_autosync() ? 'checked' : '' ?>>
              <span class="check-copy"><strong>IN/OUT dono na ho to auto mark</strong>
                <span>Jis din kisi ne IN ya OUT me se kuch bhi mark nahi kiya, us din cut-off ke baad neeche chuna hua status lag jata hai.</span></span>
            </label>
            <div class="form-grid mt-3">
              <div class="field">
                <label class="label">Cut-off time (kis time ke baad)</label>
                <input class="input" type="time" name="rp_absent_after" value="<?= e(att_absent_after()) ?>">
                <span class="hint">Is time tak IN/OUT na lage to auto mark.</span>
              </div>
              <div class="field">
                <label class="label">Auto mark ka status</label>
                <select class="select" name="rp_absent_status">
                  <option value="Absent" <?= att_absent_status() === 'Absent' ? 'selected' : '' ?>>Absent (recommended)</option>
                  <option value="Leave" <?= att_absent_status() === 'Leave' ? 'selected' : '' ?>>Leave (purana behaviour)</option>
                </select>
                <span class="hint">Aapka rule: <b>Absent</b>. Leave sirf Admin deta hai, vajah ke saath.</span>
              </div>
              <div class="field">
                <label class="label">Leave/Attendance pichhle kitne din tak edit</label>
                <input class="input" type="number" name="rp_leave_edit_days" min="0" max="365" value="<?= (int)setting('rp_leave_edit_days', '31') ?>">
                <span class="hint">Admin itne din purani attendance/Leave edit kar sakta hai (0 = koi limit nahi).</span>
              </div>
            </div>
            <label class="check-row mt-3">
              <input type="checkbox" name="rp_only_admin_leave" value="1" <?= att_only_admin_leave() ? 'checked' : '' ?>>
              <span class="check-copy"><strong>Leave sirf Admin mark kar sakta hai</strong>
                <span>User/Editor Leave nahi laga sakte. Leave me IN/OUT timing nahi lagti aur vajah likhna zaroori hai.</span></span>
            </label>
            <div class="notice mt-3"><?= icon('check', 15) ?><span><b>Absent rule (hamesha ON)</b> — IN aur OUT dono khaali = <b>Absent</b>. Admin kisi bhi din ko Absent / Leave / Present kar sakta hai. Absent karne par us din ki timing hat jati hai; Leave me vajah likhna zaroori hai aur Leave me IN/OUT nahi lagta.</span></div>
            <div class="notice mt-3"><?= icon('shield', 15) ?><span>Kisi ek user ke liye timing alag karni ho (night shift, doctor appointment) to <b>Attendance → Timing &amp; Permission</b> se permanent ya date-wise permission dein — office ka default yahan se badalta hai.</span></div>
          </div>
          <div class="card-foot" style="display:flex;justify-content:flex-end">
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Attendance Rules</button>
          </div>
        </form>

        <div class="card">
          <div class="card-head">
            <div><div class="card-title"><?= icon('refresh', 17) ?> Auto-mark sync</div>
              <div class="card-sub">Purane khaali dinon ko dobara check karke <?= e(att_absent_status()) ?> mark karta hai</div></div>
          </div>
          <div class="card-body">
            <div class="detail-row"><span class="dr-label">Last synced</span><span class="dr-value"><?= e(setting('attendance_synced_until', 'never') ?: 'never') ?></span></div>
            <div class="detail-row"><span class="dr-label">Auto mark</span><span class="dr-value"><span class="badge <?= att_absent_autosync() ? 'green' : '' ?>"><?= att_absent_autosync() ? 'ON · ' . e(att_absent_status()) : 'OFF' ?></span></span></div>
            <div class="detail-row"><span class="dr-label">Self mark (global)</span><span class="dr-value"><span class="badge <?= att_self_mark_enabled() ? 'green' : '' ?>"><?= att_self_mark_enabled() ? 'ON' : 'OFF' ?></span></span></div>
            <form method="post" class="mt-3">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="sync_attendance">
              <input type="hidden" name="tab" value="attendance">
              <button class="btn btn-soft btn-sm" type="submit"><?= icon('refresh', 14) ?> Abhi sync chalayein</button>
            </form>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= STATUSES ================= -->
    <section class="sp" data-tab="statuses">
      <div class="sp-head">
        <h2><?= icon('list', 19) ?> Client Statuses</h2>
        <p>Pipeline ke stages. Yahan se naye status add karein aur <b>final (locked)</b> status chunein.</p>
      </div>
      <div class="sp-stack">
        <div class="card">
          <div class="card-head">
            <div><div class="card-title"><?= icon('list', 17) ?> Statuses</div>
              <div class="card-sub">Naya status turant client form, filter aur dashboard pipeline me aa jata hai</div></div>
            <div class="card-actions"><span class="badge indigo"><?= count($statuses) ?> statuses</span></div>
          </div>
          <div class="card-body">
            <form method="post" class="row" style="gap:9px;align-items:flex-end;flex-wrap:wrap">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="add_status">
              <input type="hidden" name="tab" value="statuses">
              <div class="field" style="flex:1 1 200px">
                <label class="label">Naya status ka naam</label>
                <input class="input" name="status_name" required maxlength="60" placeholder="jaise: Negotiation">
              </div>
              <div class="field">
                <label class="label">Color</label>
                <input class="input" type="color" name="status_color" value="#6366f1" style="width:64px;padding:5px;height:42px">
              </div>
              <button class="btn btn-primary" type="submit" <?= can('settings.statuses') ? '' : 'disabled' ?>><?= icon('plus', 15) ?> Add</button>
            </form>

            <div class="divider"></div>

            <div class="row" style="gap:8px;flex-wrap:wrap">
              <?php foreach ($statuses as $s):
                $stmt = db()->prepare("SELECT COUNT(*) FROM clients WHERE status = ?");
                $stmt->execute([$s['name']]);
                $usedCount = (int)$stmt->fetchColumn();
              ?>
                <div class="chip" style="cursor:default;height:34px;gap:8px">
                  <span class="att-dot" style="background: <?= e($s['color']) ?>"></span>
                  <span style="color:var(--text)"><?= e($s['name']) ?></span>
                  <span class="badge" style="font-size:9.5px;padding:1px 6px"><?= $usedCount ?></span>
                  <?php if ($usedCount === 0 && can('settings.statuses')): ?>
                    <form method="post" style="display:inline" data-confirm="Status '<?= e($s['name']) ?>' delete karein?" data-no-spinner>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_status">
                      <input type="hidden" name="tab" value="statuses">
                      <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                      <button type="submit" class="copy-btn" style="color:var(--muted-2)" title="Delete status"><?= icon('x', 12) ?></button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <p class="text-xs text-muted mt-3">Jis status me clients hain use delete nahi kiya ja sakta — pehle un clients ka status badlein.</p>
          </div>
        </div>

        <form method="post" class="card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_status_rules">
          <input type="hidden" name="tab" value="statuses">
          <div class="card-head"><div><div class="card-title"><?= icon('lock', 17) ?> Final (locked) status</div>
            <div class="card-sub">Ek baar ye status lag jaye to us client ki entry edit nahi hoti — “Completed” ka rule</div></div></div>
          <div class="card-body">
            <div class="field">
              <label class="label">Final status</label>
              <select class="select" name="final_status">
                <?php foreach ($statuses as $s): ?>
                  <option value="<?= e($s['name']) ?>" <?= final_status_name() === $s['name'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <span class="hint">Default: <b>Completed</b>. Baaki saare status (New, Cold, Warm, Hot…) hamesha editable rahenge.</span>
            </div>
            <div class="notice mt-3"><?= icon('history', 14) ?><span>Har edit (client details, status/remark, user account, collection) <b>Edit History</b> me record hota hai.</span></div>
          </div>
          <div class="card-foot" style="display:flex;justify-content:flex-end">
            <button class="btn btn-primary" type="submit" <?= can('settings.statuses') ? '' : 'disabled' ?>><?= icon('check', 16) ?> Save Status Rules</button>
          </div>
        </form>

        <form method="post" class="card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_lock_rules">
          <input type="hidden" name="tab" value="statuses">
          <div class="card-head">
            <div><div class="card-title"><?= icon('lock', 17) ?> Completed lock — kitna lock ho</div>
              <div class="card-sub">Final status lagne ke baad kya band ho aur kya chalu rahe</div></div>
          </div>
          <div class="card-body" style="display:grid;gap:14px">
            <label class="check-row">
              <input type="checkbox" name="final_lock_enabled" value="1" <?= final_lock_enabled() ? 'checked' : '' ?>>
              <span class="check-copy">
                <strong>Completed lock ON</strong>
                <span>OFF karne par final status bhi normal status jaisa editable rahega (koi lock nahi).</span>
              </span>
            </label>

            <div class="field">
              <label class="label">Lock scope — kya lock hoga?</label>
              <select class="select" name="final_lock_scope">
                <option value="entry" <?= final_lock_scope() === 'entry' ? 'selected' : '' ?>>Sirf final entry lock — aage naye remarks normal (default)</option>
                <option value="status" <?= final_lock_scope() === 'status' ? 'selected' : '' ?>>Status freeze — naye remarks sirf "<?= e(final_status_name()) ?>" par</option>
                <option value="full" <?= final_lock_scope() === 'full' ? 'selected' : '' ?>>Poora lock — Completed ke baad koi naya remark nahi</option>
              </select>
              <span class="hint">
                <b>Sirf final entry lock</b> = Completed wali ek remark edit nahi hogi, lekin aap aage naye remarks (kisi bhi status ke saath) add kar sakte hain —
                client dobara pipeline me aa jayega. <b>Status freeze</b> = client Completed hi rahega, sirf note likh sakte hain.
                <b>Poora lock</b> = sab band.
              </span>
            </div>

            <label class="check-row">
              <input type="checkbox" name="final_admin_unlock" value="1" <?= final_admin_unlock() ? 'checked' : '' ?>>
              <span class="check-copy">
                <strong>Admin lock hata sake</strong>
                <span>Client profile par "Unlock (Admin)" button aayega — admin lock hatakar status badal sakta hai (Edit History me record hoga).</span>
              </span>
            </label>
          </div>
          <div class="card-foot" style="display:flex;justify-content:flex-end">
            <button class="btn btn-primary" type="submit" <?= can('settings.statuses') ? '' : 'disabled' ?>><?= icon('check', 16) ?> Save Lock Rules</button>
          </div>
        </form>
      </div>
    </section>

    <!-- ================= CALENDAR ================= -->
    <section class="sp" data-tab="calendar">
      <div class="sp-head">
        <h2><?= icon('calendar', 19) ?> Calendar &amp; Events</h2>
        <p>Event kis-kis ko dikhe — poora staff, sirf aap (personal) ya chune hue log. Ye rule har event banate waqt bhi chuna ja sakta hai.</p>
      </div>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_calendar_rules">
        <input type="hidden" name="tab" value="calendar">
        <div class="card-head">
          <div><div class="card-title"><?= icon('shield', 17) ?> Event visibility</div>
            <div class="card-sub">Team calendar me sabko sab dikhe — ye default behaviour hai; ab aap ise control kar sakte hain</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="rp_cal_any_user_add" value="1" <?= setting('rp_cal_any_user_add', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Har user event add kar sakta hai</strong>
              <span>OFF = sirf Admin/Editor event banayenge.</span>
            </span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_cal_owner_edit_only" value="1" <?= setting('rp_cal_owner_edit_only', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Sirf apne event ko edit kare</strong>
              <span>ON = user kisi doosre ke event ko edit/delete nahi kar sakta (aapka rule). OFF = team-wide edit allowed.</span>
            </span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_cal_admin_all" value="1" <?= setting('rp_cal_admin_all', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Admin ko sabke events dikhein</strong>
              <span>ON = Admin har user ke event dekh (aur edit) sakta hai; doosron ko sirf unke visible events.</span>
            </span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="event_visibility" value="1" <?= event_visibility_enabled() ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Event visibility control ON</strong>
              <span>Event banate waqt "All staff / Personal / Selected staff" ka option milega aur har user ko sirf uske events dikhenge.</span>
            </span>
          </label>
          <div class="field">
            <label class="label">Default visibility (naye event ke liye)</label>
            <select class="select" name="event_default_visibility">
              <option value="all" <?= event_visibility_default() === 'all' ? 'selected' : '' ?>>All staff — poore team ko dikhe</option>
              <option value="personal" <?= event_visibility_default() === 'personal' ? 'selected' : '' ?>>Personal — sirf banane wale ko</option>
              <option value="selected" <?= event_visibility_default() === 'selected' ? 'selected' : '' ?>>Selected staff — sirf chune hue users ko</option>
            </select>
            <span class="hint">Ye sirf default hai — har event me aap alag choose kar sakte hain.</span>
          </div>
          <div class="notice"><?= icon('bell', 14) ?><span>Dashboard ka "Today's Schedule" aur notification bell bhi wahi events dikhate hain jo us user ko visible hain.</span></div>
        </div>
        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Calendar Settings</button>
        </div>
      </form>
    </section>

    <!-- ================= COLLECTIONS ================= -->
    <section class="sp" data-tab="collections">
      <div class="sp-head">
        <h2><?= icon('collection', 19) ?> Collections</h2>
        <p>Collection aur Client ka link, "brought by vs assigned" aur duplicate client rules.</p>
      </div>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_collection_rules">
        <input type="hidden" name="tab" value="collections">
        <div class="card-head">
          <div><div class="card-title"><?= icon('collection', 17) ?> Collection rules</div>
            <div class="card-sub">Ye rules naye collection add hote waqt lagte hain</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="coll_auto_client" value="1" <?= coll_auto_client() ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Collection se client khud bane / link ho</strong>
              <span>Collection add karte waqt client naam + mobile se existing client link hota hai; na mile to naya client CRM me ban jata hai (New status ke saath).</span>
            </span>
          </label>
          <div class="field">
            <label class="label">Collection edit kaun kar sakta hai?</label>
            <select class="select" name="coll_edit_scope">
              <option value="managers" <?= coll_edit_scope() === 'managers' ? 'selected' : '' ?>>Sirf Admin / Editor (jinke paas edit permission hai)</option>
              <option value="own" <?= coll_edit_scope() === 'own' ? 'selected' : '' ?>>Admin/Editor + apni entry bhi user khud edit kar sake</option>
              <option value="nobody" <?= coll_edit_scope() === 'nobody' ? 'selected' : '' ?>>Koi edit na kare (sirf Admin)</option>
            </select>
            <span class="hint">Default "sirf managers" hai — User role ka data edit nahi kar sakta (aapka standing rule).</span>
          </div>
          <label class="check-row">
            <input type="checkbox" name="coll_assign_others" value="1" <?= coll_assign_others() ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Non-admin "Assigned To" me doosra user chun sake</strong>
              <span>ON = Editor/User collection ko kisi doosre user (client owner) ke naam par assign kar sakta hai. OFF = assign hamesha khud ya client ka owner.</span>
            </span>
          </label>
          <div class="field">
            <label class="label">Duplicate client rule</label>
            <select class="select" name="dup_client_rule">
              <option value="name_mobile" <?= dup_client_rule() === 'name_mobile' ? 'selected' : '' ?>>Same naam + same mobile = duplicate (default)</option>
              <option value="mobile" <?= dup_client_rule() === 'mobile' ? 'selected' : '' ?>>Sirf same mobile = duplicate (strict)</option>
            </select>
            <span class="hint">Duplicate hone par naya client nahi banta — Clients page aur Excel import dono par lagu.</span>
          </div>
          <div class="notice"><?= icon('shield', 14) ?><span>Collection me do cheezein alag dikhti hain — <b>Brought By</b> (jisne payment li) aur <b>Assigned To</b> (client ka owner).</span></div>
        </div>
        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Collection Settings</button>
        </div>
      </form>
    </section>

    <!-- ================= REPORTS + EOD ================= -->
    <section class="sp" data-tab="calls">
      <div class="sp-head">
        <h2><?= icon('trending', 19) ?> Reports &amp; EOD</h2>
        <p>Daily Report form (calls, talk time, prospect, completed, note) aur OUT se pehle EOD report.</p>
      </div>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_calls_rules">
        <input type="hidden" name="tab" value="calls">
        <div class="card-head">
          <div><div class="card-title"><?= icon('trending', 17) ?> Report settings</div>
            <div class="card-sub">Report form ka rule + EOD gate — sab yahan se set hota hai</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="rp_report_form_enabled" value="1" <?= setting('rp_report_form_enabled', '1') === '1' ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Daily Report form ON</strong>
              <span>Total Calls / Incoming / Outgoing / Talk time (HH:MM:SS) / Prospect / Completed / Note — sab ek form me.</span>
            </span>
          </label>
          <div class="field">
            <label class="label">Kitne din purani report entry allowed?</label>
            <input class="input" type="number" name="report_backdate_days" min="0" max="365" value="<?= report_backdate_days() ?>" style="max-width:140px">
            <span class="hint">0 = sirf aaj. Chhutti ke baad purane din ki entry bharni ho to badha dein.</span>
          </div>
          <label class="check-row">
            <input type="checkbox" name="report_entry_others" value="1" <?= report_entry_others() ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Team report doosre user ke naam par bhar sake</strong>
              <span>ON = jise team reports dekhne ki permission hai wo kisi bhi user ki daily count entry kar sakta hai. OFF = har user apni report khud bharega.</span>
            </span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="eod_gate_enabled" value="1" <?= eod_gate_enabled() ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>OUT se pehle EOD report zaroori</strong>
              <span>Attendance me OUT dabate hi form khulega (kitne clients bane, status + requirement). Report submit hone ke baad hi OUT lagega.</span>
            </span>
          </label>
          <div class="notice"><?= icon('trending', 14) ?><span><b>Report kaise bharein:</b> Reports page par sahi date chunein aur form me <b>Total Calls → Incoming → Outgoing → Talk time (HH:MM:SS) → Prospect → Completed → Note</b> bharein. Ek din ki ek hi report hoti hai — dobara save karne par update ho jati hai (nayi row nahi banti).</span></div>
        </div>
        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Report Settings</button>
        </div>
      </form>
    </section>

    <!-- ================= NOTIFICATIONS ================= -->
    <section class="sp" data-tab="notifications">
      <div class="sp-head">
        <h2><?= icon('bell', 19) ?> Notifications</h2>
        <p>Naya chat message aane par popup, sound aur desktop alert — sab yahan se control karein.</p>
      </div>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_notify_rules">
        <input type="hidden" name="tab" value="notifications">
        <div class="card-head">
          <div><div class="card-title"><?= icon('bell', 17) ?> Chat alerts</div>
            <div class="card-sub">Har page par background me chalta hai — chat page kholna zaroori nahi</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="chat_notify" value="1" <?= chat_notify_enabled() ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Notifications ON</strong><span>Naya message aane par sab alerts band/chalu.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="chat_notify_popup" value="1" <?= chat_notify_popup() ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Popup toast</strong><span>Screen ke corner me message preview ke saath popup.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="chat_notify_sound" value="1" <?= chat_notify_sound() ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Sound</strong><span>Chhota notification tone (browser ke audio se, koi file download nahi).</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="chat_notify_desktop" value="1" <?= chat_notify_desktop() ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Desktop notification</strong><span>Browser window background me ho to Windows/Mac notification. User ko ek baar permission deni hogi.</span></span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="chat_groups" value="1" <?= chat_groups_enabled() ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Group chat ON</strong><span>Admin group banaye, members add kare. Group messages sab members ko dikhte hain.</span></span>
          </label>
          <div class="row" style="gap:8px">
            <button class="btn btn-soft btn-sm" type="button" id="testSoundBtn"><?= icon('bell', 14) ?> Test sound</button>
            <button class="btn btn-soft btn-sm" type="button" id="askNotifyPerm"><?= icon('shield', 14) ?> Desktop permission maange</button>
          </div>
        </div>
        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Notification Settings</button>
        </div>
      </form>
    </section>

    <!-- ================= EMAIL ================= -->
    <section class="sp" data-tab="email">
      <div class="sp-head">
        <h2><?= icon('mail', 19) ?> Email &amp; OTP</h2>
        <p>Login ka OTP isi email server se jata hai. Set hone ke baad demo mode OFF kar dein.</p>
      </div>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_smtp">
        <input type="hidden" name="tab" value="email">
        <div class="card-head">
          <div><div class="card-title"><?= icon('mail', 17) ?> SMTP settings</div>
            <div class="card-sub">Hostinger / Gmail / koi bhi SMTP</div></div>
          <div class="card-actions">
            <button class="btn btn-soft btn-sm" type="submit" formnovalidate
              onclick="this.form.action.value='test_email';this.form.submit();return false;"><?= icon('send', 14) ?> Test email bhejein</button>
          </div>
        </div>
        <div class="card-body">
          <label class="check-row mb-3">
            <input type="checkbox" name="smtp_enabled" value="1" <?= $smtpOn ? 'checked' : '' ?>>
            <span class="check-copy"><strong>SMTP enable</strong><span>OFF hone par PHP mail() try hota hai; demo mode me OTP screen par dikhta hai</span></span>
          </label>
          <div class="form-grid">
            <div class="field">
              <label class="label">SMTP Host</label>
              <input class="input" name="smtp_host" value="<?= e(setting('smtp_host', '')) ?>" placeholder="smtp.hostinger.com / smtp.gmail.com">
            </div>
            <div class="field">
              <label class="label">Port</label>
              <input class="input" name="smtp_port" value="<?= e(setting('smtp_port', '587')) ?>" placeholder="587">
            </div>
            <div class="field">
              <label class="label">Encryption</label>
              <select class="select" name="smtp_secure">
                <?php foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => 'None'] as $val => $label): ?>
                  <option value="<?= $val ?>" <?= setting('smtp_secure', 'tls') === $val ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label class="label">SMTP Username</label>
              <input class="input" name="smtp_username" value="<?= e(setting('smtp_username', '')) ?>" placeholder="user@yourdomain.com">
            </div>
            <div class="field">
              <label class="label">SMTP Password</label>
              <input class="input" type="password" name="smtp_password" value="<?= e(setting('smtp_password', '')) ?>" placeholder="••••••••">
            </div>
            <div class="field">
              <label class="label">From Email</label>
              <input class="input" name="smtp_from" value="<?= e(setting('smtp_from', '')) ?>" placeholder="no-reply@yourdomain.com">
            </div>
            <div class="field full">
              <label class="label">From Name</label>
              <input class="input" name="smtp_from_name" value="<?= e(setting('smtp_from_name', '')) ?>" placeholder="RP Master CRM">
            </div>
          </div>
          <div class="auth-note" style="margin-top:14px">
            <strong>Gmail:</strong> 2-Step Verification ON karke App Password banayein — host <code>smtp.gmail.com</code>, port <code>587</code>, TLS.<br>
            <strong>Hostinger:</strong> Email Accounts se mailbox banayein — host <code>smtp.hostinger.com</code>, port <code>465</code>, SSL.
          </div>
        </div>
        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save SMTP</button>
        </div>
      </form>
    </section>

    <!-- ================= INTAKE ================= -->
    <section class="sp" data-tab="intake">
      <div class="sp-head">
        <h2><?= icon('user-plus', 19) ?> Public Client Form</h2>
        <p>Client khud apni details bharta hai — CRM me seedha <b>New</b> client ban jata hai. Login ki zaroorat nahi.</p>
      </div>
      <form method="post" class="card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_intake">
        <input type="hidden" name="tab" value="intake">
        <div class="card-head">
          <div><div class="card-title"><?= icon('target', 17) ?> Form link aur text</div>
            <div class="card-sub">Ye link WhatsApp / website par share karein</div></div>
          <div class="card-actions"><span class="badge <?= $intakeEnabled ? 'green' : 'red' ?>"><?= $intakeEnabled ? 'LIVE' : 'OFF' ?></span></div>
        </div>
        <div class="card-body">
          <label class="check-row mb-3">
            <input type="checkbox" name="intake_enabled" value="1" <?= $intakeEnabled ? 'checked' : '' ?>>
            <span class="check-copy"><strong>Public form ON</strong><span>OFF karne par link 404 dega — CRM par koi asar nahi.</span></span>
          </label>

          <div class="field mb-3">
            <label class="label">Form ka link</label>
            <div class="copy-row">
              <input class="input mono" readonly value="<?= e($intakeUrl) ?>" onclick="this.select()">
              <a class="btn btn-soft" href="<?= e($intakeUrl) ?>" target="_blank" rel="noopener"><?= icon('arrow-right', 14) ?> Kholen</a>
            </div>
            <span class="hint">Pichhle 30 din me is form se <b><?= (int)$intakeCount ?></b> client aaye.</span>
          </div>

          <div class="form-grid">
            <div class="field">
              <label class="label">Upar dikhne wala naam</label>
              <input class="input" name="intake_brand_name" maxlength="80" value="<?= e(setting('intake_brand_name', 'RP INFOTECH')) ?>">
              <span class="hint">Form ke top par sirf yahi naam dikhta hai.</span>
            </div>
            <div class="field">
              <label class="label">New client kis user ko assign ho</label>
              <select class="select" name="intake_assign_user_id">
                <?php foreach ($intakeUsers as $u): ?>
                  <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === $intakeAssignee ? 'selected' : '' ?>>
                    <?= e($u['username']) ?> · <?= e($u['role']) ?><?= $u['status'] === 'Active' ? '' : ' (offline)' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field full">
              <label class="label">Browser tab ka title</label>
              <input class="input" name="intake_heading" maxlength="120" value="<?= e(setting('intake_heading', 'Apni details')) ?>">
            </div>
            <div class="field full">
              <label class="label">Form ke upar ka message</label>
              <textarea class="input" name="intake_intro" rows="2" maxlength="300"><?= e(setting('intake_intro', 'Kripya yaha apni details add kare, hum jald hi aapko contact karege!')) ?></textarea>
            </div>
          </div>
        </div>
        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Public Form</button>
        </div>
      </form>
    </section>

    <!-- ================= RECYCLE BIN ================= -->
    <section class="sp" data-tab="recycle">
      <div class="sp-head">
        <h2><?= icon('trash', 19) ?> Recycle Bin</h2>
        <p>Delete hua data yahan aata hai — sirf Admin dekh / restore kar sakta hai.</p>
      </div>

      <?php if (rp_is_super_admin()): ?>
      <?php
      if (!isset($rbRows)) {
          rb_purge_old();
          $rbTypes = rb_types();
          $rbType  = post_str('rb_type', trim((string)($_GET['rb_type'] ?? '')));
          $rbQ     = trim((string)($_GET['rb_q'] ?? ''));
          $rbRows  = rb_list($rbType, $rbQ, 300);
      }
      ?>

      <form method="post" class="card mb-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_recycle_rules">
        <input type="hidden" name="tab" value="recycle">
        <div class="card-head">
          <div><div class="card-title"><?= icon('settings', 17) ?> Recycle Bin settings</div>
            <div class="card-sub">Delete hone par data turant permanently nahi jata</div></div>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
          <label class="check-row">
            <input type="checkbox" name="rp_rb_enabled" value="1" <?= rp_rb_enabled() ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Recycle Bin ON</strong>
              <span>OFF = delete seedha permanent (koi wapas nahi kar sakta).</span>
            </span>
          </label>
          <label class="check-row">
            <input type="checkbox" name="rp_rb_client_cascade" value="1" <?= rp_rb_client_cascade() ? 'checked' : '' ?>>
            <span class="check-copy">
              <strong>Client delete par uska poora data bhi Recycle Bin me</strong>
              <span>Client ke saath uski remarks + collections ka snapshot bhi jata hai. Restore par sab jaisa tha waisa wapas.</span>
            </span>
          </label>
          <div class="field">
            <label class="label">Kitne din tak Recycle Bin me rakhein?</label>
            <input class="input" type="number" name="rp_rb_retention_days" min="0" max="3650" value="<?= rp_rb_retention_days() ?>" style="max-width:140px">
            <span class="hint">0 = kabhi auto-delete nahi. Default 90 din.</span>
          </div>
          <div class="notice"><?= icon('shield', 14) ?><span>Sirf <b>Admin</b> Recycle Bin khol sakta hai (Settings ke andar). Delete hone ki jagah: client, collection, event, attendance, report, user, chat group.</span></div>
        </div>
        <div class="card-foot" style="display:flex;justify-content:flex-end">
          <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Recycle Bin Settings</button>
        </div>
      </form>

      <div class="card">
        <div class="card-head">
          <div><div class="card-title"><?= icon('trash', 17) ?> Deleted items</div>
            <div class="card-sub"><?= count($rbRows) ?> entries · restore karne par data wapas</div></div>
          <div class="card-actions">
            <form method="get" action="<?= e(base_url()) ?>/index.php" class="row" style="gap:6px">
              <input type="hidden" name="page" value="settings">
              <input type="hidden" name="tab" value="recycle">
              <select class="select" name="rb_type" style="max-width:150px">
                <option value="">Sab types</option>
                <?php foreach (rb_types() as $k => $lbl): ?>
                  <option value="<?= e($k) ?>" <?= $rbType === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
              </select>
              <input class="input" type="search" name="rb_q" value="<?= e($rbQ) ?>" placeholder="Search…" style="max-width:170px">
              <button class="btn btn-ghost btn-sm" type="submit"><?= icon('filter', 13) ?> Filter</button>
            </form>
            <?php if ($rbRows): ?>
              <form method="post" data-confirm="Recycle Bin poora khaali karein? Ye wapas nahi hoga." data-no-spinner>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="rb_empty">
                <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)"><?= icon('trash', 13) ?> Empty Bin</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
        <div class="table-wrap">
          <table class="data table-compact">
            <thead><tr>
              <th style="width:38px">#</th><th>Type</th><th>Item</th><th>Deleted by</th><th>Deleted at</th><th style="text-align:right">Action</th>
            </tr></thead>
            <tbody>
            <?php foreach ($rbRows as $i => $rb): ?>
              <tr>
                <td class="num"><?= $i + 1 ?></td>
                <td><span class="badge indigo"><?= e(rb_type_label((string)$rb['entity_type'])) ?></span></td>
                <td>
                  <div style="font-weight:600"><?= e($rb['title']) ?></div>
                  <?php if ($rb['subtitle']): ?><div class="text-xs text-muted"><?= e($rb['subtitle']) ?></div><?php endif; ?>
                </td>
                <td class="nowrap text-xs"><?= e($rb['by_name'] ?: '—') ?></td>
                <td class="nowrap text-xs"><?= e(date('d M Y, h:i A', strtotime((string)$rb['deleted_at']))) ?></td>
                <td>
                  <div class="actions" style="justify-content:flex-end">
                    <form method="post" data-confirm="Ye entry restore karni hai? Data wapas aa jayega." data-no-spinner>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="rb_restore">
                      <input type="hidden" name="id" value="<?= (int)$rb['id'] ?>">
                      <button class="btn btn-soft btn-xs" type="submit"><?= icon('refresh', 12) ?> Restore</button>
                    </form>
                    <form method="post" data-confirm="Hamesha ke liye delete karein? Wapas nahi aayega." data-no-spinner>
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="rb_purge_one">
                      <input type="hidden" name="id" value="<?= (int)$rb['id'] ?>">
                      <button class="icon-btn" type="submit" style="width:28px;height:28px;color:var(--red)" title="Permanent delete"><?= icon('trash', 13) ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rbRows): ?>
              <tr><td colspan="6"><div class="empty-state" style="padding:26px">
                <div class="es-icon"><?= icon('trash', 22) ?></div>
                <h4>Recycle Bin khaali hai</h4>
                <p>Jo bhi delete hoga, yahan dikhega aur ek click me wapas aayega.</p>
              </div></td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if (rp_rb_retention_days() > 0): ?>
          <div class="card-foot"><span class="text-xs text-muted"><?= rp_rb_retention_days() ?> din se purani entries auto-delete ho jati hain.</span></div>
        <?php endif; ?>
      </div>
          <?php else: ?>
        <div class="notice notice-warn"><?= icon('lock', 15) ?><span>Recycle Bin sirf <b>Admin</b> dekh sakta hai — delete hua data yahan se wapas aata hai.</span></div>
      <?php endif; ?>
</section>

    <!-- ================= PRIVACY ================= -->
    <section class="sp" data-tab="privacy">
      <div class="sp-head">
        <h2><?= icon('lock', 19) ?> Privacy &amp; Network</h2>
        <p>Link dekh kar page/ID ka pata na chale, aur CRM sirf office ke Wi-Fi se khule.</p>
      </div>
      <div class="sp-stack">
        <form method="post" class="card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_privacy">
          <input type="hidden" name="tab" value="privacy">
          <div class="card-head">
            <div><div class="card-title"><?= icon('shield', 17) ?> Link privacy (URL hide)</div>
              <div class="card-sub">Har link random token wala — <code>page=</code>, <code>id=</code> kuch nahi dikhta</div></div>
            <div class="card-actions"><span class="badge <?= $linkPrivacy ? 'green' : 'amber' ?>"><?= $linkPrivacy ? 'ON' : 'OFF' ?></span></div>
          </div>
          <div class="card-body">
            <label class="check-row">
              <input type="checkbox" name="link_privacy" value="1" <?= $linkPrivacy ? 'checked' : '' ?>>
              <span class="check-copy"><strong>Private links ON</strong><span>OFF karne par purane <code>?page=clients</code> jaise link wapas chalu ho jate hain (debugging ke liye).</span></span>
            </label>
            <div class="detail-row mt-3"><span class="dr-label">Active private links</span><span class="dr-value"><?= number_format($linkCount) ?></span></div>
            <div class="detail-row"><span class="dr-label">Token ka matlab</span><span class="dr-value text-xs">Sirf server ke DB me — URL me kuch nahi</span></div>
          </div>
          <div class="card-foot" style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap">
            <button class="btn btn-ghost" type="submit" formnovalidate
              onclick="this.form.action.value='reset_link_tokens';this.form.submit();return false;"><?= icon('refresh', 15) ?> Saare links expire karein</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Privacy</button>
          </div>
        </form>

        <form method="post" class="card">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_privacy">
          <input type="hidden" name="tab" value="privacy">
          <div class="card-head">
            <div><div class="card-title"><?= icon('wifi', 17) ?> Single network lock</div>
              <div class="card-sub">Sirf approved Wi-Fi / LAN se CRM khulega — bahar se 403</div></div>
            <div class="card-actions"><span class="badge <?= $lockOn ? 'green' : 'amber' ?>"><?= $lockOn ? 'ON' : 'OFF' ?></span></div>
          </div>
          <div class="card-body">
            <label class="check-row mb-3">
              <input type="checkbox" name="network_lock_enabled" value="1" <?= $lockOn ? 'checked' : '' ?>>
              <span class="check-copy"><strong>Network lock enable karein</strong><span>Hostinger live site par ye rule recommended hai. Public client form isse bahar rehta hai.</span></span>
            </label>
            <div class="field">
              <label class="label">Allowed IP prefixes (comma separated)</label>
              <input class="input mono" name="network_allowed_prefixes" value="<?= e(setting('network_allowed_prefixes', '')) ?>" placeholder="192.168.,10.,172.16.,127.">
              <span class="hint">Aapka current IP: <b><?= e(normalize_ip(client_ip())) ?></b> — enable karte waqt current network auto add ho jata hai. (Public form ke liye aapka link privacy bhi ON rakhein.)</span>
            </div>
            <input type="hidden" name="link_privacy" value="<?= $linkPrivacy ? '1' : '0' ?>">
          </div>
          <div class="card-foot" style="display:flex;justify-content:flex-end">
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save Network Lock</button>
          </div>
        </form>
      </div>
    </section>

    <!-- ================= APP ================= -->
    <section class="sp" data-tab="app">
      <div class="sp-head">
        <h2><?= icon('download', 19) ?> Install as App</h2>
        <p>Yahi CRM — browser me bhi, aur Windows / Mac / phone par alag app ki tarah.</p>
      </div>
      <div class="card">
        <div class="card-head"><div class="card-title"><?= icon('download', 17) ?> Install steps</div></div>
        <div class="card-body" style="padding:6px 20px">
          <div class="detail-row"><span class="dr-label" style="width:120px">Windows / Mac</span><span class="dr-value text-xs">Address bar me install icon (⊕) ya menu ⋮ → <b>Install app</b></span></div>
          <div class="detail-row"><span class="dr-label" style="width:120px">Android</span><span class="dr-value text-xs">Menu ⋮ → <b>Add to Home screen</b> / Install app</span></div>
          <div class="detail-row"><span class="dr-label" style="width:120px">iPhone</span><span class="dr-value text-xs">Share ⬆ → <b>Add to Home Screen</b></span></div>
          <div class="detail-row"><span class="dr-label" style="width:120px">Zaroori</span><span class="dr-value text-xs"><b>HTTPS</b> ya <b>localhost</b> — LAN IP par install prompt nahi aata (tab <code>tools/Create-Desktop-App.bat</code> use karein)</span></div>
        </div>
      </div>
    </section>

    <!-- ================= DATABASE ================= -->
    <section class="sp" data-tab="database">
      <div class="sp-head">
        <h2><?= icon('database', 19) ?> Database</h2>
        <p>App kis database par chal rahi hai, aur zarurat pade to connection theek karne ke tools.</p>
      </div>
      <div class="sp-stack">
        <div class="card">
          <div class="card-head">
            <div><div class="card-title"><?= icon('database', 17) ?> Connection</div>
              <div class="card-sub">config.php se padhi gayi values</div></div>
            <div class="card-actions"><span class="badge <?= $driver === 'mysql' ? 'green' : 'amber' ?>"><?= e(strtoupper($driver)) ?></span></div>
          </div>
          <div class="card-body" style="padding:6px 20px">
            <?php if (db_fallback_active()): ?>
              <div class="notice notice-warn" style="margin:12px 0">
                <strong>MySQL connect nahi hua.</strong> App abhi SQLite file par chal rahi hai — is database ke records alag hain, purana data yahan nahi hai.
                <div class="text-xs" style="margin-top:6px"><?= e(db_fallback_reason()) ?></div>
              </div>
            <?php endif; ?>
            <div class="detail-row"><span class="dr-label">Server</span><span class="dr-value"><?= e($dbi['host']) ?>:<?= (int)$dbi['port'] ?></span></div>
            <div class="detail-row"><span class="dr-label">Database</span><span class="dr-value"><?= e($dbi['database']) ?></span></div>
            <div class="detail-row"><span class="dr-label">DB User</span><span class="dr-value"><?= e($dbi['username']) ?></span></div>
            <div class="detail-row"><span class="dr-label">Users</span><span class="dr-value"><?= number_format($counts['users']) ?></span></div>
            <div class="detail-row"><span class="dr-label">Clients</span><span class="dr-value"><?= number_format($counts['clients']) ?></span></div>
            <div class="detail-row"><span class="dr-label">Collections</span><span class="dr-value"><?= number_format($counts['collections']) ?></span></div>
            <div class="detail-row"><span class="dr-label">Attendance</span><span class="dr-value"><?= number_format($counts['attendance']) ?></span></div>
            <div class="detail-row"><span class="dr-label">Is mahine ki collection</span><span class="dr-value"><?= e(inr($monthTotal)) ?></span></div>
          </div>
          <div class="card-foot">
            <div style="display:flex;gap:8px;flex-wrap:wrap">
              <a class="btn btn-ghost btn-sm" style="flex:1" href="<?= e(base_url()) ?>/check-db.php"><?= icon('search', 14) ?> DB Doctor</a>
              <a class="btn btn-ghost btn-sm" style="flex:1" href="<?= e(base_url()) ?>/db-setup.php"><?= icon('database', 14) ?> Setup Wizard</a>
              <a class="btn btn-ghost btn-sm" style="flex:1" href="<?= e(base_url()) ?>/setup.php"><?= icon('refresh', 14) ?> Install / Reset</a>
            </div>
          </div>
        </div>

        <div class="notice"><?= icon('lock', 15) ?><span><b>Security:</b> DB tools (DB Doctor / Setup Wizard / Reset Password) kaam ke baad server se delete kar dein —
          <code>check-db.php</code>, <code>db-setup.php</code>, <code>reset-password.php</code>.</span></div>
      </div>
    </section>

  </div>
</div>

<script>
(function () {
  var shell = document.querySelector('.settings-shell');
  if (!shell) return;
  var items = Array.prototype.slice.call(shell.querySelectorAll('.snav[data-tab]'));
  var panels = Array.prototype.slice.call(shell.querySelectorAll('.sp[data-tab]'));
  var panelsWrap = shell.querySelector('.settings-panels');
  var valid = panels.map(function (p) { return p.getAttribute('data-tab'); });

  function show(tab, scroll) {
    if (valid.indexOf(tab) < 0) tab = 'overview';
    panels.forEach(function (p) { p.classList.toggle('active', p.getAttribute('data-tab') === tab); });
    items.forEach(function (a) { a.classList.toggle('active', a.getAttribute('data-tab') === tab); });
    try { history.replaceState(null, '', '#' + tab); } catch (e) {}
    try { localStorage.setItem('rp_settings_tab', tab); } catch (e) {}
    if (scroll && panelsWrap) {
      var y = panelsWrap.getBoundingClientRect().top + window.pageYOffset - 90;
      window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
    }
  }

  items.forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      show(a.getAttribute('data-tab'), true);
    });
  });

  document.querySelectorAll('[data-goto]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      e.preventDefault();
      show(el.getAttribute('data-goto'), true);
    });
  });

  var initial = (location.hash || '').replace('#', '');
  if (valid.indexOf(initial) < 0) {
    initial = shell.getAttribute('data-tab') || 'overview';
    if (initial === 'overview') {
      try { var remembered = localStorage.getItem('rp_settings_tab'); if (remembered && valid.indexOf(remembered) >= 0) initial = remembered; } catch (e) {}
    }
  }
  show(initial, false);
})();
</script>

<?php require __DIR__ . '/../partials/footer.php'; ?>

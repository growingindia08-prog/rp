<?php
/**
 * RP Master CRM — v2.0 features
 * ------------------------------------------------------------------
 *  • Completed status lock (scope + admin unlock)
 *  • Calendar event visibility (All / Personal / Selected users)
 *  • Status-wise daily report (Reports page)
 *  • End of Day (EOD) report before OUT
 *  • Group chat
 *  • Chat notifications (popup + sound + desktop)
 *  • v2.1: collection ↔ client linking, dual attribution, client duplicate guard
 *
 * Ye file init.php se load hoti hai aur purane database par bhi
 * tables/columns khud bana leti hai (idempotent migration).
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

/* ==================================================================
   1) MIGRATION
   ================================================================== */
function ensure_v20(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;
    try {
        if (setting('v20_ready', '0') === '1') return;
    } catch (Throwable $e) {
        return;
    }

    $mysql  = db_driver() === 'mysql';
    $pk     = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int    = $mysql ? 'INT' : 'INTEGER';
    $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    try {
        /* ---- call logs ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS call_logs (
            id {$pk},
            user_id {$int} NOT NULL DEFAULT 0,
            client_id {$int} NOT NULL DEFAULT 0,
            phone VARCHAR(24) NOT NULL DEFAULT '',
            contact_name VARCHAR(120) NOT NULL DEFAULT '',
            direction VARCHAR(12) NOT NULL DEFAULT 'outgoing',
            call_at DATETIME NOT NULL,
            duration {$int} NOT NULL DEFAULT 0,
            source VARCHAR(12) NOT NULL DEFAULT 'manual',
            note VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL
        ){$engine}");

        /* ---- EOD reports ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS eod_reports (
            id {$pk},
            user_id {$int} NOT NULL DEFAULT 0,
            report_date VARCHAR(10) NOT NULL,
            clients_new {$int} NOT NULL DEFAULT 0,
            clients_updated {$int} NOT NULL DEFAULT 0,
            calls_total {$int} NOT NULL DEFAULT 0,
            requirement TEXT NOT NULL,
            notes TEXT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            UNIQUE (user_id, report_date)
        ){$engine}");

        /* ---- chat groups ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS chat_groups (
            id {$pk},
            name VARCHAR(80) NOT NULL,
            description VARCHAR(190) NOT NULL DEFAULT '',
            created_by {$int} NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL
        ){$engine}");

        db()->exec("CREATE TABLE IF NOT EXISTS chat_group_members (
            id {$pk},
            group_id {$int} NOT NULL DEFAULT 0,
            user_id {$int} NOT NULL DEFAULT 0,
            added_at DATETIME NOT NULL,
            UNIQUE (group_id, user_id)
        ){$engine}");

        db()->exec("CREATE TABLE IF NOT EXISTS chat_group_reads (
            id {$pk},
            group_id {$int} NOT NULL DEFAULT 0,
            user_id {$int} NOT NULL DEFAULT 0,
            last_read_id {$int} NOT NULL DEFAULT 0,
            UNIQUE (group_id, user_id)
        ){$engine}");

        /* ---- columns ---- */
        if (!in_array('status_unlocked', db_table_columns('clients'), true)) {
            db()->exec("ALTER TABLE clients ADD COLUMN status_unlocked {$int} NOT NULL DEFAULT 0");
        }
        if (!in_array('visibility', db_table_columns('events'), true)) {
            db()->exec("ALTER TABLE events ADD COLUMN visibility VARCHAR(12) NOT NULL DEFAULT 'all'");
        }
        if (!in_array('audience', db_table_columns('events'), true)) {
            db()->exec("ALTER TABLE events ADD COLUMN audience TEXT NULL");
        }
        if (!in_array('updated_at', db_table_columns('events'), true)) {
            db()->exec("ALTER TABLE events ADD COLUMN updated_at DATETIME NULL");
        }
        if (!in_array('group_id', db_table_columns('chats'), true)) {
            db()->exec("ALTER TABLE chats ADD COLUMN group_id {$int} NOT NULL DEFAULT 0");
        }
        if (!in_array('chat_last_id', db_table_columns('users'), true)) {
            db()->exec("ALTER TABLE users ADD COLUMN chat_last_id {$int} NOT NULL DEFAULT 0");
        }

        /* ---- settings defaults ---- */
        $defaults = [
            'final_lock_enabled'      => '1',
            'final_lock_scope'        => 'entry',
            'final_admin_unlock'      => '1',
            'event_visibility'        => '1',
            'event_default_visibility'=> 'all',
            'eod_gate_enabled'        => '1',
            'calls_enabled'           => '1',
            'chat_notify'             => '1',
            'chat_notify_sound'       => '1',
            'chat_notify_popup'       => '1',
            'chat_notify_desktop'     => '0',
            'chat_groups'             => '1',
        ];
        foreach ($defaults as $k => $v) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM settings WHERE key_name = ?");
            $stmt->execute([$k]);
            if (!(int)$stmt->fetchColumn()) set_setting($k, $v);
        }

        set_setting('v20_ready', '1');
    } catch (Throwable $e) {
        error_log('[RP-CRM] v2.0 migrate: ' . $e->getMessage());
    }
}

/* ==================================================================
   2) COMPLETED LOCK — helpers
   ================================================================== */
function final_lock_enabled(): bool
{
    return setting('final_lock_enabled', '1') === '1';
}

/**
 * entry  = sirf Completed wali entry lock, uske baad naye remarks normal (default)
 * status = Completed ke baad naya remark sirf Completed status par
 * full   = Completed ke baad koi naya remark nahi
 */
function final_lock_scope(): string
{
    $s = (string) setting('final_lock_scope', 'entry');
    return in_array($s, ['entry', 'status', 'full'], true) ? $s : 'entry';
}

function final_admin_unlock(): bool
{
    return setting('final_admin_unlock', '1') === '1';
}

/** Client ka status abhi final + locked hai? (admin unlock ko respect karta hai) */
function client_lock_active(array $client): bool
{
    if (!final_lock_enabled()) return false;
    if (!empty($client['status_unlocked'])) return false;
    return strcasecmp((string) ($client['status'] ?? ''), final_status_name()) === 0;
}

/** Naya remark is client par allowed hai? scope 'full' me nahi. */
function client_can_add_remark_locked(array $client): bool
{
    return !(client_lock_active($client) && final_lock_scope() === 'full');
}

/** Naya remark ka status user chun sakta hai? ('status'/'full' scope me nahi) */
function remark_status_selectable(array $client): bool
{
    return !(client_lock_active($client) && final_lock_scope() !== 'entry');
}

/**
 * Admin: Completed lock hatana aur status previous position par le jana.
 * Return: naya status (string) ya null agar kuch nahi hua.
 */
function admin_unlock_client(int $clientId, int $byUserId): ?string
{
    $stmt = db()->prepare("SELECT * FROM clients WHERE id = ? LIMIT 1");
    $stmt->execute([$clientId]);
    $client = $stmt->fetch();
    if (!$client) return null;

    // latest non-final remark ka status lo
    $final = final_status_name();
    $stmt = db()->prepare("SELECT status FROM client_remarks
        WHERE client_id = ? AND LOWER(status) <> LOWER(?)
        ORDER BY remark_date DESC, remark_time DESC, id DESC LIMIT 1");
    $stmt->execute([$clientId, $final]);
    $prev = $stmt->fetchColumn();
    if (!$prev) {
        $stmt = db()->prepare("SELECT name FROM statuses WHERE LOWER(name) <> LOWER(?) ORDER BY sort_order ASC LIMIT 1");
        $stmt->execute([$final]);
        $prev = $stmt->fetchColumn() ?: 'New';
    }

    db()->prepare("UPDATE clients SET status_unlocked = 1, status = ?, updated_at = ? WHERE id = ?")
        ->execute([$prev, now(), $clientId]);

    // History
    $changes = [];
    diff_field($changes, 'Status', (string) $client['status'], (string) $prev);
    $changes[] = ['field' => 'Lock', 'old' => 'Completed (locked)', 'new' => 'Unlocked by admin'];
    log_edits('client', $clientId, (string) $client['client_name'], $changes, $clientId);
    audit_log('client_unlocked', 'client=' . $clientId . ' by=' . $byUserId . ' -> ' . $prev);
    return (string) $prev;
}

/** Admin: lock wapas lagana (status_unlocked = 0) */
function admin_relock_client(int $clientId): void
{
    db()->prepare("UPDATE clients SET status_unlocked = 0, updated_at = ? WHERE id = ?")->execute([now(), $clientId]);
    audit_log('client_relocked', 'client=' . $clientId);
}

/* ==================================================================
   3) EVENT VISIBILITY
   ================================================================== */
function event_visibility_enabled(): bool
{
    return setting('event_visibility', '1') === '1';
}

function event_visibility_default(): string
{
    $v = (string) setting('event_default_visibility', 'all');
    return in_array($v, ['all', 'personal', 'selected'], true) ? $v : 'all';
}

function event_visibility_of(array $ev): string
{
    $v = (string) ($ev['visibility'] ?? 'all');
    return in_array($v, ['all', 'personal', 'selected'], true) ? $v : 'all';
}

function event_audience_ids(array $ev): array
{
    $raw = (string) ($ev['audience'] ?? '');
    if ($raw === '') return [];
    $ids = array_filter(array_map('intval', explode(',', $raw)));
    return array_values(array_unique($ids));
}

/** Kya ye event given user ko dikhna chahiye? */
function event_visible_to(array $ev, int $userId, bool $isAdmin = false): bool
{
    if (!event_visibility_enabled()) return true;
    $vis = event_visibility_of($ev);
    $owner = (int) ($ev['created_by'] ?? 0);
    if ($vis === 'all') return true;
    if ($vis === 'personal') return $owner === $userId;
    // selected
    if ($owner === $userId) return true;
    return in_array($userId, event_audience_ids($ev), true);
}

/**
 * SQL WHERE fragment + params — events ko user ke hisaab se filter karta hai.
 * @return array{0:string,1:array}
 */
function event_scope_sql(int $userId, string $alias = ''): array
{
    if (!event_visibility_enabled()) return ['1=1', []];
    $a = $alias !== '' ? $alias . '.' : '';
    $audMatch = db_driver() === 'mysql'
        ? "FIND_IN_SET(?, {$a}audience)"
        : "',' || COALESCE({$a}audience,'') || ',' LIKE ?";
    $audParam = db_driver() === 'mysql' ? (string)$userId : '%,' . $userId . ',%';
    // Admin ko har user ka event dikhta hai (rp_cal_admin_all)
    $adminAll = is_admin() && setting('rp_cal_admin_all', '1') === '1';
    if ($adminAll) return ['1=1', []];
    $sql = "(COALESCE({$a}visibility,'all') = 'all'
             OR ({$a}created_by = ? AND COALESCE({$a}visibility,'all') IN ('personal','selected'))
             OR (COALESCE({$a}visibility,'all') = 'selected' AND {$audMatch}))";
    return [$sql, [$userId, $audParam]];
}

/** audience LIKE false-positive se bachne ke liye exact check (post-filter) */
function event_filter_rows(array $rows, int $userId): array
{
    return array_values(array_filter($rows, fn($ev) => event_visible_to($ev, $userId)));
}

function event_visibility_label(array $ev): string
{
    return match (event_visibility_of($ev)) {
        'personal' => 'Personal',
        'selected' => 'Selected staff',
        default    => 'All staff',
    };
}

/* ==================================================================
   5) EOD REPORT
   ================================================================== */
function eod_gate_enabled(): bool
{
    return setting('eod_gate_enabled', '1') === '1';
}

function eod_report_today(int $userId): ?array
{
    $stmt = db()->prepare("SELECT * FROM eod_reports WHERE user_id = ? AND report_date = ? LIMIT 1");
    $stmt->execute([$userId, today()]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function eod_save(int $userId, array $data): void
{
    $existing = eod_report_today($userId);
    $params = [
        (int) ($data['clients_new'] ?? 0),
        (int) ($data['clients_updated'] ?? 0),
        (int) ($data['calls_total'] ?? 0),
        (string) ($data['requirement'] ?? ''),
        (string) ($data['notes'] ?? ''),
        now(),
    ];
    if ($existing) {
        $params[] = $userId;
        $params[] = today();
        db()->prepare("UPDATE eod_reports SET clients_new = ?, clients_updated = ?, calls_total = ?, requirement = ?,
                notes = ?, updated_at = ? WHERE user_id = ? AND report_date = ?")->execute($params);
    } else {
        db()->prepare("INSERT INTO eod_reports (clients_new, clients_updated, calls_total, requirement, notes, created_at,
                user_id, report_date) VALUES (?,?,?,?,?,?,?,?)")
            ->execute(array_merge($params, [$userId, today()]));
    }
    audit_log('eod_report', 'user=' . $userId . ' date=' . today());
}

/* ==================================================================
   6) GROUP CHAT
   ================================================================== */
function chat_groups_enabled(): bool
{
    return setting('chat_groups', '1') === '1';
}

function chat_groups_of(int $userId, bool $isAdmin = false): array
{
    if ($isAdmin) {
        return db()->query("SELECT g.*, (SELECT COUNT(*) FROM chat_group_members m WHERE m.group_id = g.id) AS member_count
            FROM chat_groups g ORDER BY g.id DESC")->fetchAll();
    }
    $stmt = db()->prepare("SELECT g.*, (SELECT COUNT(*) FROM chat_group_members m2 WHERE m2.group_id = g.id) AS member_count
        FROM chat_groups g JOIN chat_group_members m ON m.group_id = g.id
        WHERE m.user_id = ? ORDER BY g.id DESC");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function chat_group_find(int $id): ?array
{
    $stmt = db()->prepare("SELECT * FROM chat_groups WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $g = $stmt->fetch();
    return $g ?: null;
}

function chat_group_is_member(int $groupId, int $userId): bool
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM chat_group_members WHERE group_id = ? AND user_id = ?");
    $stmt->execute([$groupId, $userId]);
    return (int) $stmt->fetchColumn() > 0;
}

function chat_group_members(int $groupId): array
{
    $stmt = db()->prepare("SELECT u.* FROM chat_group_members m JOIN users u ON u.id = m.user_id
        WHERE m.group_id = ? ORDER BY u.username ASC");
    $stmt->execute([$groupId]);
    return $stmt->fetchAll();
}

function chat_group_save(int $groupId, string $name, string $desc, array $memberIds): int
{
    $me = current_user();
    if ($groupId > 0) {
        db()->prepare("UPDATE chat_groups SET name = ?, description = ? WHERE id = ?")
            ->execute([$name, $desc, $groupId]);
        db()->prepare("DELETE FROM chat_group_members WHERE group_id = ?")->execute([$groupId]);
    } else {
        db()->prepare("INSERT INTO chat_groups (name, description, created_by, created_at) VALUES (?,?,?,?)")
            ->execute([$name, $desc, (int) $me['id'], now()]);
        $groupId = (int) db()->lastInsertId();
    }
    $seen = [];
    foreach ($memberIds as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0 || isset($seen[$uid])) continue;
        $seen[$uid] = true;
        db()->prepare("INSERT INTO chat_group_members (group_id, user_id, added_at) VALUES (?,?,?)")
            ->execute([$groupId, $uid, now()]);
    }
    return $groupId;
}

function chat_group_unread(int $groupId, int $userId): int
{
    $stmt = db()->prepare("SELECT last_read_id FROM chat_group_reads WHERE group_id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$groupId, $userId]);
    $last = (int) $stmt->fetchColumn();
    $stmt = db()->prepare("SELECT COUNT(*) FROM chats WHERE group_id = ? AND id > ? AND sender_id <> ?");
    $stmt->execute([$groupId, $last, $userId]);
    return (int) $stmt->fetchColumn();
}

function chat_group_mark_read(int $groupId, int $userId): void
{
    $stmt = db()->prepare("SELECT MAX(id) FROM chats WHERE group_id = ?");
    $stmt->execute([$groupId]);
    $max = (int) $stmt->fetchColumn();
    $stmt = db()->prepare("SELECT id FROM chat_group_reads WHERE group_id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$groupId, $userId]);
    if ($stmt->fetchColumn()) {
        db()->prepare("UPDATE chat_group_reads SET last_read_id = ? WHERE group_id = ? AND user_id = ?")
            ->execute([$max, $groupId, $userId]);
    } else {
        db()->prepare("INSERT INTO chat_group_reads (group_id, user_id, last_read_id) VALUES (?,?,?)")
            ->execute([$groupId, $userId, $max]);
    }
}

/* ==================================================================
   7) NOTIFICATIONS
   ================================================================== */
function chat_notify_enabled(): bool { return setting('chat_notify', '1') === '1'; }
function chat_notify_sound(): bool   { return setting('chat_notify_sound', '1') === '1'; }
function chat_notify_popup(): bool   { return setting('chat_notify_popup', '1') === '1'; }
function chat_notify_desktop(): bool { return setting('chat_notify_desktop', '0') === '1'; }

/* ==================================================================
   1b) v2.1 MIGRATION — collections ↔ clients + daily status report
   ================================================================== */
function ensure_v21(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;
    try {
        if (setting('v21_ready', '0') === '1') return;
    } catch (Throwable $e) {
        return;
    }

    $mysql  = db_driver() === 'mysql';
    $pk     = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int    = $mysql ? 'INT' : 'INTEGER';
    $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    try {
        /* ---- collections: client owner (assign to) ---- */
        if (!in_array('assigned_user_id', db_table_columns('collections'), true)) {
            db()->exec("ALTER TABLE collections ADD COLUMN assigned_user_id {$int} NOT NULL DEFAULT 0");
        }
        // Backfill: linked client ka owner, warna jisne bring kiya wahi owner
        try {
            db()->exec("UPDATE collections SET assigned_user_id = user_id WHERE assigned_user_id = 0");
            if ($mysql) {
                db()->exec("UPDATE collections c JOIN clients cl ON cl.id = c.client_id
                            SET c.assigned_user_id = cl.assigned_user_id
                            WHERE c.client_id IS NOT NULL AND c.client_id > 0");
            } else {
                db()->exec("UPDATE collections SET assigned_user_id = (
                                SELECT cl.assigned_user_id FROM clients cl WHERE cl.id = collections.client_id
                            ) WHERE client_id IS NOT NULL AND client_id > 0");
            }
        } catch (Throwable $e) {
            error_log('[RP-CRM] collection owner backfill: ' . $e->getMessage());
        }

        /* ---- daily status report ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS status_reports (
            id {$pk},
            user_id {$int} NOT NULL DEFAULT 0,
            report_date DATE NOT NULL,
            status VARCHAR(60) NOT NULL,
            qty {$int} NOT NULL DEFAULT 0,
            note VARCHAR(250) NOT NULL DEFAULT '',
            created_by {$int} NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            UNIQUE (user_id, report_date, status)
        ){$engine}");

        /* ---- settings defaults ---- */
        $defaults = [
            'coll_auto_client'      => '1',       // collection add hote hi client link/create
            'coll_edit_scope'       => 'managers',// managers | own | nobody
            'coll_assign_others'    => '0',       // non-admin doosre user ko assign kar sakta hai?
            'dup_client_rule'       => 'mobile', // mobile = poore CRM me ek number ek baar (PDF rule) | name_mobile = purana halka rule
            'report_backdate_days'  => '7',       // kitne din purani report entry allowed
            'report_entry_others'   => '0',       // staff doosre user ki count bhar sakta hai?
            'report_show_amounts'   => '1',       // reports page par collection summary dikhe
        ];
        foreach ($defaults as $k => $v) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM settings WHERE key_name = ?");
            $stmt->execute([$k]);
            if (!(int)$stmt->fetchColumn()) set_setting($k, $v);
        }

        /* ---- one-time permission fix: Editor ko collection edit default ---- */
        try {
            if (setting('perm_v21_perm', '0') !== '1') {
                $raw = (string)setting('perm_matrix', '');
                if ($raw !== '') {
                    $m = json_decode($raw, true);
                    if (is_array($m) && isset($m['collections.edit']) && is_array($m['collections.edit'])) {
                        if ((int)($m['collections.edit']['editor'] ?? 0) === 0) {
                            $m['collections.edit']['editor'] = 1;
                            set_setting('perm_matrix', json_encode($m));
                            $GLOBALS['__perm_matrix_dirty'] = true;
                        }
                    }
                }
                set_setting('perm_v21_perm', '1');
            }
        } catch (Throwable $e) {
            error_log('[RP-CRM] v2.1 perms: ' . $e->getMessage());
        }

        set_setting('v21_ready', '1');
    } catch (Throwable $e) {
        error_log('[RP-CRM] v2.1 migrate: ' . $e->getMessage());
    }
}

/* ==================================================================
   1c) v2.2 MIGRATION — report form, calendar rule, recycle bin, attendance
   ================================================================== */
function ensure_v22(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;
    try {
        if (setting('v22_ready', '0') === '1') return;
    } catch (Throwable $e) {
        return;
    }

    $mysql  = db_driver() === 'mysql';
    $pk     = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int    = $mysql ? 'INT' : 'INTEGER';
    $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    try {
        /* ---- Recycle Bin ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS recycle_bin (
            id {$pk},
            entity_type VARCHAR(30) NOT NULL,
            entity_id {$int} NOT NULL DEFAULT 0,
            title VARCHAR(190) NOT NULL DEFAULT '',
            subtitle VARCHAR(190) NOT NULL DEFAULT '',
            payload MEDIUMTEXT NULL,
            deleted_by {$int} NOT NULL DEFAULT 0,
            deleted_at DATETIME NOT NULL,
            restored_by {$int} NOT NULL DEFAULT 0,
            restored_at DATETIME NULL
        ){$engine}");

        /* ---- daily report (calls + prospect/completed + note) ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS daily_reports (
            id {$pk},
            user_id {$int} NOT NULL DEFAULT 0,
            report_date DATE NOT NULL,
            calls_total {$int} NOT NULL DEFAULT 0,
            calls_incoming {$int} NOT NULL DEFAULT 0,
            calls_outgoing {$int} NOT NULL DEFAULT 0,
            talk_seconds {$int} NOT NULL DEFAULT 0,
            prospect {$int} NOT NULL DEFAULT 0,
            completed {$int} NOT NULL DEFAULT 0,
            note TEXT NOT NULL,
            created_by {$int} NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            UNIQUE (user_id, report_date)
        ){$engine}");

        /* ---- attendance: leave reason + marked_by ---- */
        if (!in_array('leave_reason', db_table_columns('attendance'), true)) {
            db()->exec("ALTER TABLE attendance ADD COLUMN leave_reason VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if (!in_array('marked_by', db_table_columns('attendance'), true)) {
            db()->exec("ALTER TABLE attendance ADD COLUMN marked_by {$int} NOT NULL DEFAULT 0");
        }

        /* ---- settings defaults ---- */
        $defaults = [
            'rp_report_form_enabled' => '1',   // naya report form (calls + prospect/completed + note)
            'rp_absent_rule'         => '1',   // IN/OUT dono na ho = Absent
            'rp_absent_after'        => '19:00', // us time ke baad auto Absent
            'rp_absent_status'       => 'Absent',
            'rp_absent_autosync'     => '1',
            'rp_only_admin_leave'    => '1',
            'rp_leave_edit_days'     => '31',
            'rp_rb_enabled'          => '1',
            'rp_rb_retention_days'   => '90',
            'rp_rb_client_cascade'   => '1',
            'rp_cal_any_user_add'    => '1',
            'rp_cal_owner_edit_only' => '1',
            'rp_cal_admin_all'       => '1',
        ];
        foreach ($defaults as $k => $v) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM settings WHERE key_name = ?");
            $stmt->execute([$k]);
            if (!(int)$stmt->fetchColumn()) set_setting($k, $v);
        }

        /* ---- old auto-leave rows ko leave reason do (blank hi sahi) ----
           purane 'Leave' status wale din bina reason ke the — note me "Auto marked" hai */
        set_setting('v22_ready', '1');
    } catch (Throwable $e) {
        error_log('[RP-CRM] v2.2 migrate: ' . $e->getMessage());
    }
}

/* ==================================================================
   v2.3 MIGRATION — roles, teams, follow-ups, inbox, tasks
   ================================================================== */
/* ==================================================================
   v2.4 (PDF updates) — user photo + user notifications table
   ================================================================== */
function ensure_v24(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;

    // Photo column HAR boot par verify karo — agar pehli baar ALTER fail ho
    // gaya ho (jaise XAMPP fresh install par order ki wajah se) to v24_ready
    // flag ke bawajood dobara add ho jaye. Warna dashboard/clients ke
    // SELECT u.photo queries crash (Unknown Error) karte hain.
    try {
        if (!in_array('photo', db_table_columns('users'), true)) {
            db()->exec("ALTER TABLE users ADD COLUMN photo VARCHAR(255) NOT NULL DEFAULT ''");
        }
    } catch (Throwable $e) { error_log('[RP-CRM] v24 photo: ' . $e->getMessage()); }

    // Client ke extra mobile numbers (PDF v2.4+): alt_mobiles = JSON array
    try {
        if (!in_array('alt_mobiles', db_table_columns('clients'), true)) {
            db()->exec("ALTER TABLE clients ADD COLUMN alt_mobiles TEXT");
        }
    } catch (Throwable $e) { error_log('[RP-CRM] v24 alt_mobiles: ' . $e->getMessage()); }

    try { if (setting('v24_ready', '0') === '1') return; } catch (Throwable $e) { return; }

    $mysql = db_driver() === 'mysql';
    $pk    = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int   = $mysql ? 'INT' : 'INTEGER';
    $dt    = $mysql ? 'DATETIME' : 'DATETIME';
    $eng   = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    try {
        db()->exec("CREATE TABLE IF NOT EXISTS user_notifications (
            id {$pk},
            user_id {$int} NOT NULL,
            type VARCHAR(40) NOT NULL DEFAULT '',
            title VARCHAR(160) NOT NULL DEFAULT '',
            body VARCHAR(500) NOT NULL DEFAULT '',
            page VARCHAR(40) NOT NULL DEFAULT '',
            params VARCHAR(255) NOT NULL DEFAULT '',
            is_read TINYINT NOT NULL DEFAULT 0,
            created_at {$dt} NULL
        ){$eng}");
        try {
            db()->exec($mysql
                ? "CREATE INDEX idx_notif_user ON user_notifications (user_id, is_read)"
                : "CREATE INDEX IF NOT EXISTS idx_notif_user ON user_notifications (user_id, is_read)");
        } catch (Throwable $e) { /* index pehle se ho sakta hai */ }
    } catch (Throwable $e) { error_log('[RP-CRM] v24 notifications: ' . $e->getMessage()); }

    try {
        if ((string)setting('rp_follow_mode', '') === '') set_setting('rp_follow_mode', 'bottom');
        set_setting('v24_ready', '1');
    } catch (Throwable $e) {}
}

/** User ko notification bhejo (bell me dikhega). Body me personal data
 *  (mobile number aadi) NA daalein — sirf naam/title jaisi cheezein. */
function rp_notify_user(int $userId, string $title, string $body, string $page = '', string $type = 'info'): void
{
    if ($userId <= 0) return;
    try {
        db()->prepare("INSERT INTO user_notifications (user_id, type, title, body, page, params, is_read, created_at)
                      VALUES (?,?,?,?,?, '', 0, ?)")
            ->execute([$userId, mb_substr($type, 0, 40), mb_substr($title, 0, 160), mb_substr($body, 0, 500), mb_substr($page, 0, 40), now()]);
    } catch (Throwable $e) { /* notifications optional */ }
}

/** Meri unread notifications ki list + count */
function rp_my_notifications(int $limit = 6): array
{
    $me = current_user();
    if (!$me) return [];
    try {
        $stmt = db()->prepare("SELECT * FROM user_notifications WHERE user_id = ? ORDER BY id DESC LIMIT " . max(1, $limit));
        $stmt->execute([(int)$me['id']]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) { return []; }
}

function rp_my_unread_notif_count(): int
{
    $me = current_user();
    if (!$me) return 0;
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM user_notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([(int)$me['id']]);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/** Image upload (app logo / user photo) — mime validate karke random naam se save.
 *  @return array{ok:bool,path:string,error:string} path = repo-relative (assets/img/uploads/...) */
function rp_handle_image_upload(?array $file, string $subdir, string $prefix = 'img', int $maxKb = 2048): array
{
    $fail = fn($m) => ['ok' => false, 'path' => '', 'error' => $m];
    if (!$file || !isset($file['tmp_name']) || $file['tmp_name'] === '') {
        return $fail('Koi file select nahi hui.');
    }
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) return $fail('File bahut badi hai (max ' . $maxKb . ' KB).');
    if ($err !== UPLOAD_ERR_OK) return $fail('Upload fail hua (error ' . $err . '). Dobara try karein.');

    $tmp = (string)$file['tmp_name'];
    $isUploaded = is_uploaded_file($tmp);
    if (!$isUploaded && !is_file($tmp)) return $fail('Uploaded file mili nahi.');

    $size = (int)($file['size'] ?? (@filesize($tmp) ?: 0));
    if ($size <= 0) return $fail('File khaali hai.');
    if ($size > $maxKb * 1024) return $fail('File bahut badi hai (max ' . $maxKb . ' KB).');

    $info = @getimagesize($tmp);
    $allowed = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!$info || empty($allowed[$info['mime'] ?? ''])) {
        return $fail('Sirf PNG, JPG, WEBP ya GIF image allowed hai. (SVG security ke liye band hai — PNG/JPG upload karein.)');
    }

    $sub = preg_replace('/[^a-z0-9_\-]/i', '', $subdir) ?: 'misc';
    $dirRel = 'assets/img/uploads/' . $sub;
    $dirAbs = __DIR__ . '/../' . $dirRel;
    if (!is_dir($dirAbs)) @mkdir($dirAbs, 0755, true);
    $name = preg_replace('/[^a-z0-9_\-]/i', '', $prefix) . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
    $destAbs = $dirAbs . '/' . $name;

    $moved = $isUploaded ? @move_uploaded_file($tmp, $destAbs) : @copy($tmp, $destAbs);
    if (!$moved) return $fail('File save nahi ho payi — folder permission check karein (assets/img/uploads).');
    @chmod($destAbs, 0644);
    return ['ok' => true, 'path' => $dirRel . '/' . $name, 'error' => ''];
}

/** Uploads folder ki purani file hatana (path-safety ke saath) */
function rp_delete_upload_file(string $rel): void
{
    $rel = ltrim($rel, '/');
    if (!str_starts_with($rel, 'assets/img/uploads/')) return;
    $abs = __DIR__ . '/../' . $rel;
    if (is_file($abs)) @unlink($abs);
}

function ensure_v23(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;
    try { if (setting('v23_ready', '0') === '1') return; } catch (Throwable $e) { return; }

    $mysql = db_driver() === 'mysql';
    $pk    = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int   = $mysql ? 'INT' : 'INTEGER';
    $dt    = $mysql ? 'DATETIME' : 'DATETIME';
    $eng   = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    try {
        $cols = db_table_columns('users');
        /* ---- hierarchy ---- */
        if (!in_array('team_id', $cols, true)) {
            db()->exec("ALTER TABLE users ADD COLUMN team_id {$int} NOT NULL DEFAULT 0");
        }
        if (!in_array('team_leader_id', $cols, true)) {
            db()->exec("ALTER TABLE users ADD COLUMN team_leader_id {$int} NOT NULL DEFAULT 0");
        }
        if (!in_array('department', $cols, true)) {
            db()->exec("ALTER TABLE users ADD COLUMN department VARCHAR(60) NOT NULL DEFAULT ''");
        }
        if (!in_array('must_change_pass', $cols, true)) {
            db()->exec("ALTER TABLE users ADD COLUMN must_change_pass {$int} NOT NULL DEFAULT 0");
        }

        /* ---- lead intake source tracking ---- */
        $ccols = db_table_columns('clients');
        if (!in_array('source', $ccols, true)) {
            db()->exec("ALTER TABLE clients ADD COLUMN source VARCHAR(40) NOT NULL DEFAULT ''");
        }
        if (!in_array('last_contact_at', $ccols, true)) {
            db()->exec("ALTER TABLE clients ADD COLUMN last_contact_at {$dt} NULL");
        }

        /* ---- follow-up reminders on remarks ---- */
        $rcols = db_table_columns('client_remarks');
        if (!in_array('next_follow_at', $rcols, true)) {
            db()->exec("ALTER TABLE client_remarks ADD COLUMN next_follow_at {$dt} NULL");
        }
        if (!in_array('follow_note', $rcols, true)) {
            db()->exec("ALTER TABLE client_remarks ADD COLUMN follow_note VARCHAR(255) NOT NULL DEFAULT ''");
        }

        /* ---- teams ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS teams (
            id {$pk},
            team_name VARCHAR(100) NOT NULL,
            leader_id {$int} NOT NULL DEFAULT 0,
            description VARCHAR(255) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'Active',
            created_at {$dt} NOT NULL
        ){$eng}");

        /* ---- mobile ownership lock (global unique) ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS mobile_registry (
            id {$pk},
            mobile VARCHAR(15) NOT NULL,
            client_id {$int} NOT NULL DEFAULT 0,
            user_id {$int} NOT NULL DEFAULT 0,
            note VARCHAR(190) NOT NULL DEFAULT '',
            created_at {$dt} NOT NULL,
            UNIQUE (mobile)
        ){$eng}");

        /* ---- tasks (office-wide to-do) ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS tasks (
            id {$pk},
            title VARCHAR(190) NOT NULL,
            details TEXT NOT NULL,
            assigned_to {$int} NOT NULL DEFAULT 0,
            assigned_by {$int} NOT NULL DEFAULT 0,
            team_id {$int} NOT NULL DEFAULT 0,
            client_id {$int} NOT NULL DEFAULT 0,
            priority VARCHAR(10) NOT NULL DEFAULT 'Normal',
            status VARCHAR(20) NOT NULL DEFAULT 'Open',
            due_date DATE NULL,
            due_time VARCHAR(8) NOT NULL DEFAULT '',
            completed_at {$dt} NULL,
            created_at {$dt} NOT NULL,
            updated_at {$dt} NULL
        ){$eng}");

        /* ---- announcements (Admin/HR → team) ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS announcements (
            id {$pk},
            title VARCHAR(190) NOT NULL,
            body TEXT NOT NULL,
            audience VARCHAR(20) NOT NULL DEFAULT 'all',
            team_id {$int} NOT NULL DEFAULT 0,
            created_by {$int} NOT NULL DEFAULT 0,
            pinned {$int} NOT NULL DEFAULT 0,
            created_at {$dt} NOT NULL
        ){$eng}");

        /* ---- activity timeline (kisne kya kiya — ek jagah) ---- */
        db()->exec("CREATE TABLE IF NOT EXISTS activity_feed (
            id {$pk},
            user_id {$int} NOT NULL DEFAULT 0,
            action VARCHAR(60) NOT NULL,
            entity VARCHAR(30) NOT NULL DEFAULT '',
            entity_id {$int} NOT NULL DEFAULT 0,
            detail VARCHAR(255) NOT NULL DEFAULT '',
            created_at {$dt} NOT NULL
        ){$eng}");

        /* ---- settings defaults ---- */
        $defaults = [
            'rp_admin_roles'         => 'Manager,Technical', // PDF v2.4: HR ko blanket admin-power nahi
            'rp_tl_scope'            => 'team',       // team = apne members + khud
            'rp_global_mobile_lock'  => '1',          // ek mobile poore CRM me ek baar
            'rp_show_owner_on_dupe'  => '1',          // duplicate par "kiske paas hai" dikhe
            'rp_dup_mask_owner'      => '0',          // 1 = sirf role dikhe, naam nahi
            'rp_follow_hide_until'   => '1',          // follow-up tak client list se hide
            'rp_follow_require_time' => '1',          // follow-up date+time zaroori
            'rp_follow_sort_top'     => '1',          // due follow-ups sabse upar
            'rp_follow_grace_hours'  => '0',          // itne ghante pehle se dikhe
            'rp_status_datetime_lock'=> '1',          // remark date/time future me nahi
            'rp_search_by_mobile'    => '1',          // global mobile search
            'rp_search_scope'        => 'all',        // all = poore CRM me
            'rp_tasks_enabled'       => '1',
            'rp_announce_enabled'    => '1',
            'rp_activity_feed'       => '1',
            'rp_lead_auto_assign'    => 'round_robin',
            'rp_hr_can_users'        => '1',
            'rp_tech_can_users'      => '0',
            'rp_manager_can_settings'=> '1',
            'rp_leave_approval'      => '1',
            'rp_leave_max_days'      => '15',
            'rp_probation_reminder'  => '1',
            'rp_client_stale_days'   => '7',
            'rp_export_require_perm' => '1',
        ];
        foreach ($defaults as $k => $v) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM settings WHERE key_name = ?");
            $stmt->execute([$k]);
            if (!(int)$stmt->fetchColumn()) set_setting($k, $v);
        }

        /* ---- purane roles ko naye ladder me map karo ---- */
        db()->exec("UPDATE users SET role = 'Team Member' WHERE role = 'User'");
        db()->exec("UPDATE users SET role = 'Manager' WHERE role = 'Editor'");
        if (!in_array('Admin', db()->query("SELECT role FROM users")->fetchAll(PDO::FETCH_COLUMN) ?: [], true)) {
            /* kuch nahi — purana admin yahin rehta hai */
        }

        /* ---- mobile registry backfill (ek mobile = ek client) ---- */
        try {
            $rows = db()->query("SELECT c.id, c.mobile, c.assigned_user_id, c.created_at FROM clients c
                ORDER BY c.id ASC")->fetchAll();
            $ins = db()->prepare("INSERT INTO mobile_registry (mobile, client_id, user_id, note, created_at) VALUES (?,?,?,?,?)");
            $chk = db()->prepare("SELECT id FROM mobile_registry WHERE mobile = ? LIMIT 1");
            foreach ($rows as $r) {
                $m = preg_replace('/\D/', '', (string)$r['mobile']);
                if ($m === '') continue;
                $chk->execute([$m]);
                if ($chk->fetchColumn()) continue;   // pehla hi owner
                $ins->execute([$m, (int)$r['id'], (int)$r['assigned_user_id'], 'backfill', now()]);
            }
        } catch (Throwable $e) { /* registry optional rahe */ }

        set_setting('v23_ready', '1');
    } catch (Throwable $e) {
        error_log('[RP-CRM] v2.3 migrate: ' . $e->getMessage());
    }
}

/* ==================================================================
   3a) DAILY REPORT — calls + Prospect/Completed + note (v2.2)
   ================================================================== */
function rp_report_form_enabled(): bool { return setting('rp_report_form_enabled', '1') === '1'; }

/** HH:MM:SS -> seconds */
function talktime_to_seconds(string $v): int
{
    $v = trim($v);
    if ($v === '') return 0;
    if (preg_match('/^\d{1,3}:\d{1,2}:\d{1,2}$/', $v)) {
        [$h, $m, $s] = array_map('intval', explode(':', $v));
        return max(0, $h * 3600 + $m * 60 + $s);
    }
    if (preg_match('/^\d+$/', $v)) return (int)$v;           // seconds
    if (preg_match('/^(\d{1,3}):(\d{1,2})$/', $v, $mm)) {     // HH:MM
        return max(0, (int)$mm[1] * 3600 + (int)$mm[2] * 60);
    }
    return 0;
}

/** seconds -> HH:MM:SS */
function seconds_to_talktime(int $sec): string
{
    $sec = max(0, $sec);
    return sprintf('%02d:%02d:%02d', intdiv($sec, 3600), intdiv($sec % 3600, 60), $sec % 60);
}

/** Ek din ki report (ya null) */
function daily_report_get(int $userId, string $date): ?array
{
    $stmt = db()->prepare("SELECT * FROM daily_reports WHERE user_id = ? AND report_date = ? LIMIT 1");
    $stmt->execute([$userId, $date]);
    return $stmt->fetch() ?: null;
}

/**
 * Report form save (ek din = ek row, upsert).
 * $d = [calls_total, calls_incoming, calls_outgoing, talk (HH:MM:SS), prospect, completed, note]
 * Return [ok, message]
 */
function daily_report_save(int $userId, string $date, array $d, int $actorId): array
{
    if ($date > today()) return [false, 'Future date ki report allowed nahi hai.'];
    $back = report_backdate_days();
    if ($date < date('Y-m-d', strtotime('-' . $back . ' days'))) {
        return [false, 'Sirf pichhle ' . $back . ' din tak ki report bhar sakte hain (Settings → Reports).'];
    }

    $total    = max(0, min(99999, (int)($d['calls_total'] ?? 0)));
    $incoming = max(0, min(99999, (int)($d['calls_incoming'] ?? 0)));
    $outgoing = max(0, min(99999, (int)($d['calls_outgoing'] ?? 0)));
    $talk     = talktime_to_seconds((string)($d['talk'] ?? '0'));
    $prospect = max(0, min(99999, (int)($d['prospect'] ?? 0)));
    $completed= max(0, min(99999, (int)($d['completed'] ?? 0)));
    $note     = mb_substr(trim((string)($d['note'] ?? '')), 0, 2000);

    if ($incoming + $outgoing > $total && $total > 0) {
        return [false, 'Incoming + Outgoing, Total Calls se zyada nahi ho sakte.'];
    }

    $row = daily_report_get($userId, $date);
    if ($row) {
        db()->prepare("UPDATE daily_reports SET calls_total = ?, calls_incoming = ?, calls_outgoing = ?, talk_seconds = ?,
            prospect = ?, completed = ?, note = ?, updated_at = ? WHERE id = ?")
            ->execute([$total, $incoming, $outgoing, $talk, $prospect, $completed, $note, now(), (int)$row['id']]);
        audit_log('daily_report_updated', 'id=' . (int)$row['id'] . ' date=' . $date);
        return [true, 'Report update ho gayi — ' . fmt_date($date) . '.'];
    }
    db()->prepare("INSERT INTO daily_reports (user_id, report_date, calls_total, calls_incoming, calls_outgoing, talk_seconds,
        prospect, completed, note, created_by, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$userId, $date, $total, $incoming, $outgoing, $talk, $prospect, $completed, $note, $actorId, now(), now()]);
    audit_log('daily_report_added', 'date=' . $date . ' user=' . $userId);
    return [true, 'Report save ho gayi — ' . fmt_date($date) . '.'];
}

/** Range me reports (user ke hisaab se) */
function daily_report_rows(string $from, string $to, int $userId = 0): array
{
    $sql = "SELECT r.*, u.username FROM daily_reports r LEFT JOIN users u ON u.id = r.user_id
            WHERE r.report_date BETWEEN ? AND ?";
    $args = [$from, $to];
    if ($userId > 0) { $sql .= " AND r.user_id = ?"; $args[] = $userId; }
    $sql .= " ORDER BY r.report_date DESC, r.user_id ASC";
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

/** Range totals */
function daily_report_totals(string $from, string $to, int $userId = 0): array
{
    $sql = "SELECT COUNT(*) AS days,
                   COALESCE(SUM(calls_total),0) AS calls,
                   COALESCE(SUM(calls_incoming),0) AS incoming,
                   COALESCE(SUM(calls_outgoing),0) AS outgoing,
                   COALESCE(SUM(talk_seconds),0) AS talk,
                   COALESCE(SUM(prospect),0) AS prospect,
                   COALESCE(SUM(completed),0) AS completed
            FROM daily_reports WHERE report_date BETWEEN ? AND ?";
    $args = [$from, $to];
    if ($userId > 0) { $sql .= " AND user_id = ?"; $args[] = $userId; }
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    $r = $stmt->fetch() ?: [];
    return [
        'days' => (int)($r['days'] ?? 0),
        'calls' => (int)($r['calls'] ?? 0),
        'incoming' => (int)($r['incoming'] ?? 0),
        'outgoing' => (int)($r['outgoing'] ?? 0),
        'talk' => (int)($r['talk'] ?? 0),
        'prospect' => (int)($r['prospect'] ?? 0),
        'completed' => (int)($r['completed'] ?? 0),
    ];
}

/* ==================================================================
   3b) RECYCLE BIN — snapshot delete / restore
   ================================================================== */
function rp_rb_enabled(): bool { return setting('rp_rb_enabled', '1') === '1'; }
function rp_rb_retention_days(): int { return max(0, min(3650, (int)setting('rp_rb_retention_days', '90'))); }
function rp_rb_client_cascade(): bool { return setting('rp_rb_client_cascade', '1') === '1'; }
function rp_rb_autopurge(): bool { return rp_rb_retention_days() > 0; }

/**
 * Entity ko Recycle Bin me daalo (delete se pehle poora snapshot).
 * $payload = array (json me jayega) — row + related rows.
 */
function rb_push(string $type, int $entityId, string $title, array $payload, string $subtitle = ''): int
{
    if (!rp_rb_enabled()) return 0;
    $me = current_user();
    try {
        $stmt = db()->prepare("INSERT INTO recycle_bin (entity_type, entity_id, title, subtitle, payload, deleted_by, deleted_at)
            VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$type, $entityId, mb_substr($title, 0, 185), mb_substr($subtitle, 0, 185),
            json_encode($payload, JSON_UNESCAPED_UNICODE), (int)($me['id'] ?? 0), now()]);
        return (int)db()->lastInsertId();
    } catch (Throwable $e) {
        error_log('[RP-CRM] rb_push(' . $type . '): ' . $e->getMessage());
        return 0;
    }
}

/** Recycle Bin row (active) */
function rb_find(int $id): ?array
{
    $stmt = db()->prepare("SELECT * FROM recycle_bin WHERE id = ? AND restored_at IS NULL LIMIT 1");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Purani entries purge (retention) */
function rb_purge_old(): void
{
    if (!rp_rb_autopurge()) return;
    try {
        $cut = date('Y-m-d H:i:s', time() - rp_rb_retention_days() * 86400);
        db()->prepare("DELETE FROM recycle_bin WHERE deleted_at < ? AND restored_at IS NULL")->execute([$cut]);
    } catch (Throwable $e) {}
}

/**
 * Restore — payload se rows wapas daalo.
 * Har entity ka apna handler hai. Return: [ok, message]
 */
function rb_restore(int $id, int $actorId): array
{
    $row = rb_find($id);
    if (!$row) return [false, 'Recycle Bin me ye entry nahi mili.'];
    $payload = json_decode((string)$row['payload'], true);
    if (!is_array($payload)) $payload = [];

    $type = (string)$row['entity_type'];
    $pdo  = db();

    try {
        switch ($type) {
            case 'client':
                $client = $payload['client'] ?? null;
                if (!is_array($client)) return [false, 'Client ka snapshot kharab hai.'];
                // Already wapas aa chuka?
                $chk = $pdo->prepare("SELECT id FROM clients WHERE id = ? LIMIT 1");
                $chk->execute([(int)$client['id']]);
                if ($chk->fetchColumn()) return [false, 'Ye client pehle hi restore ho chuka hai.'];
                $cols = array_keys($client);
                $ph = implode(',', array_fill(0, count($cols), '?'));
                $pdo->prepare("INSERT INTO clients (" . implode(',', $cols) . ") VALUES ({$ph})")
                    ->execute(array_values($client));
                $cid = (int)$client['id'];
                foreach (($payload['remarks'] ?? []) as $r) {
                    if (!is_array($r) || !$r) continue;
                    $cs = array_keys($r);
                    $pdo->prepare("INSERT INTO client_remarks (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                        ->execute(array_values($r));
                }
                foreach (($payload['collections'] ?? []) as $c) {
                    if (!is_array($c) || !$c) continue;
                    $cs = array_keys($c);
                    $pdo->prepare("INSERT INTO collections (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                        ->execute(array_values($c));
                }
                // collection_ids khaali ho sakte hain — IN () invalid SQL deta hai
                $collIds = array_values(array_filter(array_map('intval', $payload['collection_ids'] ?? [])));
                if ($collIds) {
                    $pdo->prepare("UPDATE collections SET client_id = ? WHERE id IN (" .
                        implode(',', array_fill(0, count($collIds), '?')) . ")")
                        ->execute(array_merge([$cid], $collIds));
                }
                // v2.3: mobile lock registry wapas register karo (primary + extra numbers)
                try {
                    if (!empty($client['mobile'])) {
                        $mob = preg_replace('/\D/', '', (string)$client['mobile']);
                        if ($mob !== '') {
                            $pdo->prepare("DELETE FROM mobile_registry WHERE mobile = ? AND client_id = 0")->execute([$mob]);
                        }
                        if (function_exists('rp_sync_client_mobiles')) {
                            $alts = function_exists('rp_client_alt_mobiles') ? rp_client_alt_mobiles($client) : [];
                            rp_sync_client_mobiles($cid, (string)$client['mobile'], $alts, (int)($client['assigned_user_id'] ?? 0));
                        } elseif (function_exists('rp_register_mobile')) {
                            rp_register_mobile((string)$client['mobile'], $cid, (int)($client['assigned_user_id'] ?? 0));
                        }
                    }
                } catch (Throwable $e) {
                    error_log('[RP-CRM] registry restore: ' . $e->getMessage());
                }
                audit_log('recycle_restore_client', 'id=' . $cid . ' by_rb=' . $id);
                break;

            case 'collection':
                $c = $payload['collection'] ?? null;
                if (!is_array($c)) return [false, 'Collection ka snapshot kharab hai.'];
                $chk = $pdo->prepare("SELECT id FROM collections WHERE id = ? LIMIT 1");
                $chk->execute([(int)$c['id']]);
                if ($chk->fetchColumn()) return [false, 'Ye collection pehle hi restore ho chuki hai.'];
                $cs = array_keys($c);
                $pdo->prepare("INSERT INTO collections (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                    ->execute(array_values($c));
                audit_log('recycle_restore_collection', 'id=' . (int)$c['id'] . ' by_rb=' . $id);
                break;

            case 'event':
                $e = $payload['event'] ?? null;
                if (!is_array($e)) return [false, 'Event ka snapshot kharab hai.'];
                $chk = $pdo->prepare("SELECT id FROM events WHERE id = ? LIMIT 1");
                $chk->execute([(int)$e['id']]);
                if ($chk->fetchColumn()) return [false, 'Ye event pehle hi restore ho chuka hai.'];
                $cs = array_keys($e);
                $pdo->prepare("INSERT INTO events (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                    ->execute(array_values($e));
                audit_log('recycle_restore_event', 'id=' . (int)$e['id'] . ' by_rb=' . $id);
                break;

            case 'attendance':
                $a = $payload['attendance'] ?? null;
                if (!is_array($a)) return [false, 'Attendance ka snapshot kharab hai.'];
                $pdo->prepare("DELETE FROM attendance WHERE user_id = ? AND att_date = ?")
                    ->execute([(int)$a['user_id'], (string)$a['att_date']]);
                $cs = array_keys($a);
                $pdo->prepare("INSERT INTO attendance (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                    ->execute(array_values($a));
                audit_log('recycle_restore_attendance', 'user=' . (int)$a['user_id'] . ' date=' . $a['att_date'] . ' by_rb=' . $id);
                break;

            case 'status_report':
                $r = $payload['report'] ?? null;
                if (!is_array($r)) return [false, 'Report ka snapshot kharab hai.'];
                $pdo->prepare("DELETE FROM status_reports WHERE user_id = ? AND report_date = ? AND status = ?")
                    ->execute([(int)$r['user_id'], (string)$r['report_date'], (string)$r['status']]);
                $cs = array_keys($r);
                $pdo->prepare("INSERT INTO status_reports (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                    ->execute(array_values($r));
                audit_log('recycle_restore_status_report', 'id=' . (int)$r['id'] . ' by_rb=' . $id);
                break;

            case 'daily_report':
                $r = $payload['report'] ?? null;
                if (!is_array($r)) return [false, 'Report ka snapshot kharab hai.'];
                $pdo->prepare("DELETE FROM daily_reports WHERE user_id = ? AND report_date = ?")
                    ->execute([(int)$r['user_id'], (string)$r['report_date']]);
                $cs = array_keys($r);
                $pdo->prepare("INSERT INTO daily_reports (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                    ->execute(array_values($r));
                audit_log('recycle_restore_daily_report', 'id=' . (int)$r['id'] . ' by_rb=' . $id);
                break;

            case 'user':
                $u = $payload['user'] ?? null;
                if (!is_array($u)) return [false, 'User ka snapshot kharab hai.'];
                $chk = $pdo->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
                $chk->execute([(int)$u['id']]);
                if ($chk->fetchColumn()) return [false, 'Ye user pehle hi restore ho chuka hai.'];
                $cs = array_keys($u);
                $pdo->prepare("INSERT INTO users (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                    ->execute(array_values($u));
                foreach (['attendance', 'chats'] as $tbl) {
                    foreach (($payload[$tbl] ?? []) as $r) {
                        if (!is_array($r) || !$r) continue;
                        $cs2 = array_keys($r);
                        $pdo->prepare("INSERT INTO {$tbl} (" . implode(',', $cs2) . ") VALUES (" . implode(',', array_fill(0, count($cs2), '?')) . ")")
                            ->execute(array_values($r));
                    }
                }
                audit_log('recycle_restore_user', 'id=' . (int)$u['id'] . ' by_rb=' . $id);
                break;

            case 'chat_group':
                $g = $payload['group'] ?? null;
                if (!is_array($g)) return [false, 'Group ka snapshot kharab hai.'];
                $cs = array_keys($g);
                $pdo->prepare("INSERT INTO chat_groups (" . implode(',', $cs) . ") VALUES (" . implode(',', array_fill(0, count($cs), '?')) . ")")
                    ->execute(array_values($g));
                foreach (['members' => 'chat_group_members', 'reads' => 'chat_group_reads'] as $k => $tbl) {
                    foreach (($payload[$k] ?? []) as $r) {
                        if (!is_array($r) || !$r) continue;
                        $cs2 = array_keys($r);
                        $pdo->prepare("INSERT INTO {$tbl} (" . implode(',', $cs2) . ") VALUES (" . implode(',', array_fill(0, count($cs2), '?')) . ")")
                            ->execute(array_values($r));
                    }
                }
                audit_log('recycle_restore_group', 'id=' . (int)$g['id'] . ' by_rb=' . $id);
                break;

            default:
                return [false, 'Is type ka restore support nahi hai: ' . $type];
        }

        db()->prepare("UPDATE recycle_bin SET restored_by = ?, restored_at = ? WHERE id = ?")
            ->execute([$actorId, now(), $id]);
        return [true, 'Entry restore ho gayi — data wapas aa gaya.'];
    } catch (Throwable $e) {
        error_log('[RP-CRM] rb_restore #' . $id . ': ' . $e->getMessage());
        return [false, 'Restore fail hui: ' . $e->getMessage()];
    }
}

/** Recycle Bin list (active) */
function rb_list(string $type = '', string $q = '', int $limit = 200): array
{
    $sql = "SELECT r.*, u.username AS by_name, ru.username AS restored_name
            FROM recycle_bin r
            LEFT JOIN users u ON u.id = r.deleted_by
            LEFT JOIN users ru ON ru.id = r.restored_by
            WHERE r.restored_at IS NULL";
    $args = [];
    if ($type !== '') { $sql .= " AND r.entity_type = ?"; $args[] = $type; }
    if ($q !== '') {
        $sql .= " AND (r.title LIKE ? OR r.subtitle LIKE ?)";
        $args[] = '%' . $q . '%';
        $args[] = '%' . $q . '%';
    }
    $sql .= " ORDER BY r.deleted_at DESC, r.id DESC LIMIT " . max(1, min(1000, $limit));
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

/** Type labels */
function rb_types(): array
{
    return [
        'client'        => 'Client',
        'collection'    => 'Collection',
        'event'         => 'Event',
        'attendance'    => 'Attendance',
        'status_report' => 'Report entry',
        'daily_report'  => 'Daily Report',
        'user'          => 'User',
        'chat_group'    => 'Chat Group',
    ];
}

function rb_type_label(string $t): string
{
    return rb_types()[$t] ?? ucfirst(str_replace('_', ' ', $t));
}

/* ==================================================================
   4) COLLECTIONS (v2.1) — settings helpers
   ================================================================== */
function coll_auto_client(): bool   { return setting('coll_auto_client', '1') === '1'; }
function coll_assign_others(): bool { return setting('coll_assign_others', '0') === '1'; }

function coll_edit_scope(): string
{
    $v = (string)setting('coll_edit_scope', 'managers');
    return in_array($v, ['managers', 'own', 'nobody'], true) ? $v : 'managers';
}

function dup_client_rule(): string
{
    // v2.4 default STRICT 'mobile' (PDF rule: ek mobile number poore CRM me
    // sirf ek baar — naam alag ho tab bhi duplicate). Admin Settings se
    // 'name_mobile' par wapas kar sakta hai.
    return setting('dup_client_rule', 'mobile') === 'name_mobile' ? 'name_mobile' : 'mobile';
}

/** Collection row edit allowed? */
function coll_can_edit(array $row): bool
{
    $me = current_user();
    if (!$me) return false;
    if (is_admin()) return true;
    $scope = coll_edit_scope();
    if ($scope === 'nobody') return false;
    $own = (int)($row['user_id'] ?? 0) === (int)$me['id'] || (int)($row['created_by'] ?? 0) === (int)$me['id'];
    if ($scope === 'own') return $own;
    return can('collections.edit');
}

/** Collection row delete allowed? (paisa ka record — strict)
 *  Alag setting `collections.delete` + sirf khud banayi entry (Admin ke alawa). */
function coll_can_delete(array $row): bool
{
    $me = current_user();
    if (!$me) return false;
    if (is_admin()) return true;
    if (coll_edit_scope() === 'nobody') return false;
    // Non-admin sirf wahi entry delete kar sakta hai jo usne khud banayi ho
    return can('collections.delete') && (int)($row['created_by'] ?? 0) === (int)$me['id'];
}

/* ==================================================================
   5) DAILY STATUS REPORT helpers
   ================================================================== */
function report_backdate_days(): int
{
    return max(0, min(365, (int)setting('report_backdate_days', '7')));
}
function report_entry_others(): bool
{
    return setting('report_entry_others', '0') === '1';
}

/** Ek din ki entries (sequence order me) */
function status_report_rows(string $date, int $userId): array
{
    $stmt = db()->prepare("SELECT * FROM status_reports WHERE user_id = ? AND report_date = ? ORDER BY id ASC");
    $stmt->execute([$userId, $date]);
    return $stmt->fetchAll();
}

/** Date range me status => total qty */
function status_report_totals(string $from, string $to, int $userId = 0): array
{
    $sql = "SELECT status, SUM(qty) AS qty, COUNT(*) AS entries FROM status_reports
            WHERE report_date BETWEEN ? AND ?";
    $args = [$from, $to];
    if ($userId > 0) { $sql .= " AND user_id = ?"; $args[] = $userId; }
    $sql .= " GROUP BY status";
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    $out = [];
    foreach ($stmt->fetchAll() as $r) {
        $out[(string)$r['status']] = ['qty' => (int)$r['qty'], 'entries' => (int)$r['entries']];
    }
    return $out;
}

/** Range me naye clients bane (auto count) */
function status_report_clients_added(string $from, string $to, int $userId = 0): int
{
    $sql = "SELECT COUNT(*) FROM clients WHERE DATE(created_at) BETWEEN ? AND ?";
    $args = [$from, $to];
    if ($userId > 0) { $sql .= " AND assigned_user_id = ?"; $args[] = $userId; }
    $stmt = db()->prepare($sql);
    $stmt->execute($args);
    return (int)$stmt->fetchColumn();
}

/** Insert / update one status row for a day. Returns [ok, message] */
function status_report_save(int $userId, string $date, string $status, int $qty, string $note, int $actorId): array
{
    $status = trim($status);
    if ($status === '') return [false, 'Status select karein.'];
    if ($qty < 0 || $qty > 99999) return [false, 'Number 0 se 99999 ke beech hona chahiye.'];
    $names = status_names();
    if ($names && !in_array($status, $names, true)) {
        // naya status Settings se add hua ho sakta hai — case-insensitive match
        $hit = null;
        foreach ($names as $n) { if (strcasecmp($n, $status) === 0) { $hit = $n; break; } }
        if ($hit === null) return [false, 'Ye status list me nahi hai.'];
        $status = $hit;
    }
    $stmt = db()->prepare("SELECT id FROM status_reports WHERE user_id = ? AND report_date = ? AND status = ? LIMIT 1");
    $stmt->execute([$userId, $date, $status]);
    $id = (int)$stmt->fetchColumn();
    if ($id) {
        db()->prepare("UPDATE status_reports SET qty = ?, note = ?, updated_at = ? WHERE id = ?")
            ->execute([$qty, mb_substr($note, 0, 250), now(), $id]);
        audit_log('status_report_updated', 'id=' . $id . ' status=' . $status . ' qty=' . $qty);
        return [true, 'Count update ho gaya — ' . $status . ' = ' . $qty . '.'];
    }
    db()->prepare("INSERT INTO status_reports (user_id, report_date, status, qty, note, created_by, created_at, updated_at)
        VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$userId, $date, $status, $qty, mb_substr($note, 0, 250), $actorId, now(), now()]);
    audit_log('status_report_added', 'status=' . $status . ' qty=' . $qty . ' date=' . $date);
    return [true, 'Count add ho gaya — ' . $status . ' = ' . $qty . '.'];
}

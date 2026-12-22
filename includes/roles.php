<?php
/**
 * RP Master CRM — v2.3 : Roles, Teams (hierarchy), Global Client Ownership
 * =======================================================================
 *
 *  ROLE LADDER
 *
 *     Admin        ─┐
 *     Manager      ─┤  "All as Admin"  (Settings → Roles & Teams)
 *     Technical    ─┤
 *     HR           ─┘
 *     Team Leader  → sirf apne team ke members ka data
 *     Team Member  → sirf apna data
 *
 *  Purane roles automatic map ho jate hain:
 *     Editor  → Manager   |   User → Team Member
 */
if (!defined('CRM_APP')) { exit; }

define('RP_ROLE_ADMIN',     'Admin');
define('RP_ROLE_MANAGER',   'Manager');
define('RP_ROLE_TECHNICAL', 'Technical');
define('RP_ROLE_HR',        'HR');
define('RP_ROLE_LEADER',    'Team Leader');
define('RP_ROLE_MEMBER',    'Team Member');

function rp_all_roles(): array
{
    return [RP_ROLE_ADMIN, RP_ROLE_MANAGER, RP_ROLE_TECHNICAL, RP_ROLE_HR, RP_ROLE_LEADER, RP_ROLE_MEMBER];
}

function rp_role_label(string $role): string
{
    return match ($role) {
        RP_ROLE_LEADER   => 'Team Leader',
        RP_ROLE_MEMBER   => 'Team Member',
        RP_ROLE_TECHNICAL=> 'Technical',
        default          => $role,
    };
}

function rp_role_short(string $role): string
{
    return match ($role) {
        RP_ROLE_LEADER    => 'TL',
        RP_ROLE_MEMBER    => 'Member',
        RP_ROLE_TECHNICAL => 'Tech',
        default           => $role,
    };
}

/** Badge colour class */
function rp_role_tone(string $role): string
{
    return match ($role) {
        RP_ROLE_ADMIN     => 'indigo',
        RP_ROLE_MANAGER   => 'amber',
        RP_ROLE_TECHNICAL => 'blue',
        RP_ROLE_HR        => 'green',
        RP_ROLE_LEADER    => 'violet',
        default           => 'slate',
    };
}

/** "All as Admin" role list — Settings se badal sakta hai */
function rp_admin_power_roles(): array
{
    $raw = (string)setting('rp_admin_roles', 'Manager,Technical');
    $out = [];
    foreach (explode(',', $raw) as $r) {
        $r = trim($r);
        if (in_array($r, rp_all_roles(), true)) $out[] = $r;
    }
    return array_values(array_unique($out));
}

/** Kya ye role poore CRM ka access rakhta hai? */
function rp_role_has_admin_power(?string $role = null): bool
{
    $role = $role ?? (string)(current_user()['role'] ?? '');
    if ($role === RP_ROLE_ADMIN) return true;
    return in_array($role, rp_admin_power_roles(), true);
}

/** Ek user ki team (lead) — user record */
function rp_user_team(int $userId): ?array
{
    static $cache = [];
    if (array_key_exists($userId, $cache)) return $cache[$userId];
    try {
        $stmt = db()->prepare("SELECT t.*, u.username AS leader_name
            FROM users me LEFT JOIN teams t ON t.id = me.team_id
            LEFT JOIN users u ON u.id = t.leader_id
            WHERE me.id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        $cache[$userId] = $row && !empty($row['id']) ? $row : null;
    } catch (Throwable $e) {
        $cache[$userId] = null;
    }
    return $cache[$userId];
}

/** Team Leader ke members (khud ko chhod ke) */
function rp_team_members(int $leaderId): array
{
    try {
        $stmt = db()->prepare("SELECT id, username, role, team_id, status FROM users
            WHERE team_leader_id = ? OR (team_id <> 0 AND team_id = (SELECT team_id FROM users WHERE id = ?))
            ORDER BY username ASC");
        $stmt->execute([$leaderId, $leaderId]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Saare teams (dropdowns ke liye) */
function rp_teams_all(): array
{
    try {
        return db()->query("SELECT t.*, u.username AS leader_name,
            (SELECT COUNT(*) FROM users m WHERE m.team_id = t.id) AS member_count
            FROM teams t LEFT JOIN users u ON u.id = t.leader_id
            ORDER BY t.team_name ASC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * User ko kaunse users "dikh" sakte hain (scope).
 *  []          = sab (admin power)
 *  [id, ...]   = sirf ye ids
 */
function rp_scope_user_ids(?array $user = null): array
{
    $u = $user ?? current_user();
    if (!$u) return [];
    $role = (string)($u['role'] ?? '');

    if (rp_role_has_admin_power($role)) return [];

    $ids = [(int)$u['id']];

    if ($role === RP_ROLE_LEADER) {
        foreach (rp_team_members((int)$u['id']) as $m) $ids[] = (int)$m['id'];
    }
    return array_values(array_unique(array_map('intval', $ids)));
}

/** SQL scope helper */
function rp_scope_sql(string $column, ?array $user = null): array
{
    $ids = rp_scope_user_ids($user);
    if (!$ids) return ['1=1', []];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    return ["{$column} IN ({$ph})", $ids];
}

/**
 * View-permission ke hisaab se data scope (v2.4, PDF access table).
 * @return int[]  [] = sab (poora office), [ids] = sirf ye users ka data
 *
 *  - Admin / admin-power roles          → [] (sab)
 *  - Team Leader                        → [khud + team members] (perm ON ho ya na ho, team se bahar nahi)
 *  - Jiska view-perm ON hai (HR aadi)   → [] (sab — view-only roles ke liye)
 *  - Baaki                              → [khud]
 */
function rp_view_scope_ids(string $viewAllPerm, ?array $user = null): array
{
    $u = $user ?? current_user();
    if (!$u) return [0];
    $role = (string)($u['role'] ?? '');
    if ($role === RP_ROLE_ADMIN || rp_role_has_admin_power($role)) return [];
    if ($role === RP_ROLE_LEADER) return rp_scope_user_ids($u);
    if (function_exists('user_can') && user_can($viewAllPerm, $u)) return [];
    return [(int)$u['id']];
}

/** SQL version — `col IN (...)` ya `1=1` jab scope sab ho */
function rp_view_scope_sql(string $column, string $viewAllPerm, ?array $user = null): array
{
    $ids = rp_view_scope_ids($viewAllPerm, $user);
    if (!$ids) return ['1=1', []];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    return ["{$column} IN ({$ph})", $ids];
}

/** Sirf asli Admin (role = Admin) — admin-power roles isme nahi aate.
 *  Profile-switch, logo upload, access-matrix save jaisi cheezo ke liye. */
function rp_is_super_admin(?array $user = null): bool
{
    $u = $user ?? current_user();
    return $u && ((string)($u['role'] ?? '') === RP_ROLE_ADMIN);
}

/** Kya current user doosre user ka data dekh sakta hai? */
function rp_can_see_user(int $targetId): bool
{
    $ids = rp_scope_user_ids();
    if (!$ids) return true;
    return in_array($targetId, $ids, true);
}

/** Scope wale users ki poori list (dropdown / filter ke liye) */
function rp_scope_users(): array
{
    [$where, $args] = rp_scope_sql('id');
    try {
        $stmt = db()->prepare("SELECT id, username, userid, role, team_id, status FROM users WHERE {$where} ORDER BY username ASC");
        $stmt->execute($args);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/* ==================================================================
   GLOBAL CLIENT OWNERSHIP — ek mobile = poore CRM me ek hi baar
   ================================================================== */

function rp_global_mobile_lock(): bool
{
    return setting('rp_global_mobile_lock', '1') === '1';
}

/**
 * Mobile kis client / user ke paas hai?
 * @return array{client:?array, owner:?array, found:bool}
 */
function rp_mobile_owner(string $mobile): array
{
    $out = ['client' => null, 'owner' => null, 'found' => false];
    $m = preg_replace('/\D/', '', $mobile);
    if ($m === '') return $out;
    try {
        $stmt = db()->prepare("SELECT c.*, u.username AS owner_name, u.userid AS owner_userid, u.role AS owner_role
            FROM clients c LEFT JOIN users u ON u.id = c.assigned_user_id
            WHERE c.mobile = ? ORDER BY c.id ASC LIMIT 1");
        $stmt->execute([$m]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return $out;
    }
    if (!$row) {
        // Extra numbers (alt_mobiles JSON) me search karo
        try {
            if (in_array('alt_mobiles', db_table_columns('clients'), true)) {
                $stmt = db()->prepare("SELECT c.*, u.username AS owner_name, u.userid AS owner_userid, u.role AS owner_role
                    FROM clients c LEFT JOIN users u ON u.id = c.assigned_user_id
                    WHERE c.alt_mobiles LIKE ? ORDER BY c.id ASC LIMIT 1");
                $stmt->execute(['%' . $m . '%']);
                $row = $stmt->fetch() ?: null;
                if ($row) $out['matched_alt'] = $m;
            }
        } catch (Throwable $e) { /* alts optional */ }
    }
    if (!$row) return $out;
    $out['found'] = true;
    $out['client'] = $row;
    if (!empty($row['owner_name'])) {
        $out['owner'] = [
            'id' => (int)$row['assigned_user_id'],
            'username' => $row['owner_name'],
            'userid' => $row['owner_userid'],
            'role' => $row['owner_role'],
        ];
    }
    return $out;
}

/** Owner label — settings ke hisaab se naam chhup bhi sakta hai */
function rp_owner_label(?array $owner, ?string $roleFallback = null): string
{
    if (!$owner) return $roleFallback ? (rp_role_label($roleFallback)) : 'kisi aur user';
    if (setting('rp_dup_mask_owner', '0') === '1') {
        return rp_role_label((string)$owner['role']) . ' (naam chhupa hua)';
    }
    return $owner['username'] . ' · ' . rp_role_label((string)$owner['role']);
}

/**
 * Naya client banane se pehle global check.
 * @return string error message ('' = OK)
 */
function rp_mobile_lock_error(string $mobile, int $excludeClientId = 0): string
{
    if (!rp_global_mobile_lock()) return '';
    $hit = rp_mobile_owner($mobile);
    if (!$hit['found']) return '';
    if ($excludeClientId > 0 && (int)$hit['client']['id'] === $excludeClientId) return '';

    $c = $hit['client'];
    $owner = rp_owner_label($hit['owner']);
    if (setting('rp_show_owner_on_dupe', '1') !== '1') {
        return 'Ye mobile number pehle se CRM me hai. Dobara add nahi ho sakta.';
    }
    // Scope ke bahar ke client ka naam/ID mat dikhao — sirf owner info (masked per setting).
    $canSee = function_exists('rp_can_see_user') && rp_can_see_user((int)($c['assigned_user_id'] ?? 0));
    if ($canSee) {
        return 'Ye mobile number pehle se CRM me hai — client "' . $c['client_name'] . '" (#' . (int)$c['id'] . '), owner: ' . $owner . '. Ek number poore CRM me sirf ek baar add ho sakta hai.';
    }
    return 'Ye mobile number pehle se CRM me hai — owner: ' . $owner . '. Ek number poore CRM me sirf ek baar add ho sakta hai.';
}

/**
 * Client ke extra mobile numbers (alt_mobiles JSON column se).
 * @return string[] sirf digits, primary se alag, duplicates hata kar
 */
function rp_client_alt_mobiles(array $client): array
{
    $raw = (string)($client['alt_mobiles'] ?? '');
    if ($raw === '' || $raw === 'null') return [];
    $list = json_decode($raw, true);
    if (!is_array($list)) {
        $list = array_map('trim', explode(',', $raw));
    }
    $primary = preg_replace('/\D/', '', (string)($client['mobile'] ?? ''));
    $out = [];
    foreach ($list as $v) {
        $d = preg_replace('/\D/', '', (string)$v);
        if ($d === '' || $d === $primary) continue;
        if (!in_array($d, $out, true)) $out[] = $d;
    }
    return $out;
}

/**
 * Form se aaye extra numbers ko saaf karo: digits only, primary/duplicates
 * hata kar. Invalid format wale alag se error ke liye return hote hain.
 * @return array{clean:string[], invalid:string[]}
 */
function rp_normalize_alt_mobiles(array $raw, string $primary): array
{
    $primary = preg_replace('/\D/', '', $primary);
    $clean = [];
    $invalid = [];
    foreach ($raw as $v) {
        $d = preg_replace('/\D/', '', (string)$v);
        if ($d === '') continue;
        if ($d === $primary) continue;              // primary hi dobara dala — chhod do
        if (!preg_match('/^[6-9][0-9]{9}$/', $d)) { $invalid[] = $d; continue; }
        if (!in_array($d, $clean, true)) $clean[] = $d;
    }
    return ['clean' => $clean, 'invalid' => $invalid];
}

/**
 * Extra number pehle se kisi aur client ke paas hai to error message
 * (primary lock jaisa hi global rule). '' = OK.
 */
function rp_alt_mobile_error(array $alts, int $excludeClientId = 0): string
{
    if (!rp_global_mobile_lock()) return '';
    foreach ($alts as $alt) {
        $hit = rp_mobile_owner($alt);
        if (!$hit['found']) continue;
        if ($excludeClientId > 0 && (int)$hit['client']['id'] === $excludeClientId) continue;
        $c = $hit['client'];
        $owner = rp_owner_label($hit['owner']);
        if (setting('rp_show_owner_on_dupe', '1') !== '1') {
            return 'Extra number ' . $alt . ' pehle se CRM me hai. Dobara add nahi ho sakta.';
        }
        $canSee = function_exists('rp_can_see_user') && rp_can_see_user((int)($c['assigned_user_id'] ?? 0));
        if ($canSee) {
            return 'Extra number ' . $alt . ' pehle se CRM me hai — client "' . $c['client_name'] . '" (#' . (int)$c['id'] . '), owner: ' . $owner . '. Ek number poore CRM me sirf ek baar add ho sakta hai.';
        }
        return 'Extra number ' . $alt . ' pehle se CRM me hai — owner: ' . $owner . '. Ek number poore CRM me sirf ek baar add ho sakta hai.';
    }
    return '';
}

/** Primary + extra numbers registry me sync karo (purane extras hatate hue) */
function rp_sync_client_mobiles(int $clientId, string $primary, array $alts, int $userId): void
{
    if (!function_exists('rp_register_mobile')) return;
    $all = array_values(array_unique(array_merge([preg_replace('/\D/', '', $primary)], $alts)));
    $all = array_values(array_filter($all, fn($m) => $m !== ''));
    try {
        db()->prepare("DELETE FROM mobile_registry WHERE client_id = ?")->execute([$clientId]);
    } catch (Throwable $e) {}
    foreach ($all as $m) {
        rp_register_mobile($m, $clientId, $userId);
    }
}

/** Naya client banate waqt registry me lock karo */
function rp_register_mobile(string $mobile, int $clientId, int $userId): void
{
    $m = preg_replace('/\D/', '', $mobile);
    if ($m === '') return;
    try {
        // Driver pehle check karo — galat dialect ka prepare SQLite par throw karke
        // poora insert hi uda deta tha (registry khaali reh gayi thi).
        if (db_driver() === 'mysql') {
            $stmt = db()->prepare("INSERT INTO mobile_registry (mobile, client_id, user_id, note, created_at)
                VALUES (?,?,?,'',?)
                ON DUPLICATE KEY UPDATE client_id = IF(client_id = 0, VALUES(client_id), client_id)");
        } else {
            $stmt = db()->prepare("INSERT OR IGNORE INTO mobile_registry (mobile, client_id, user_id, note, created_at) VALUES (?,?,?,'',?)");
        }
        $stmt->execute([$m, $clientId, $userId, now()]);
    } catch (Throwable $e) {
        /* registry optional — clients table hi source of truth hai */
    }
}

/** Registry + clients dono se count (diagnostics ke liye) */
function rp_mobile_registry_count(): int
{
    try {
        return (int)db()->query("SELECT COUNT(*) FROM mobile_registry")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/* ==================================================================
   FOLLOW-UP REMINDERS
   ================================================================== */

/** Client par pending follow-up (sabse pehla) */
function rp_next_followup(int $clientId): ?array
{
    try {
        $stmt = db()->prepare("SELECT * FROM client_remarks
            WHERE client_id = ? AND next_follow_at IS NOT NULL AND next_follow_at <> ''
            ORDER BY next_follow_at ASC LIMIT 1");
        $stmt->execute([$clientId]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** Follow-up due ho gaya? (grace hours ke saath) */
function rp_follow_due(?string $when): bool
{
    if (!$when) return false;
    $grace = (int)setting('rp_follow_grace_hours', '0') * 3600;
    return strtotime($when) - $grace <= time();
}

/**
 * Follow-up mode (PDF v2.4 final rule):
 *  'bottom' = future follow-up wale clients HIDE nahi hote — list ke SABSE NEECHE jate hain,
 *             due hote hi sabse upar. (Default — PDF page 13)
 *  'hide'   = purana behavior (future tak list se gayab) — sirf tab jab Admin Settings se chune.
 *  'off'    = koi khaas sorting/hide nahi.
 */
function rp_follow_mode(): string
{
    $m = (string)setting('rp_follow_mode', 'bottom');
    return in_array($m, ['bottom', 'hide', 'off'], true) ? $m : 'bottom';
}

/** Client ka sabse bada (latest) follow-up time — SQL expression */
function rp_follow_max_expr(string $clientAlias = 'c'): string
{
    return "(SELECT MAX(fr.next_follow_at) FROM client_remarks fr WHERE fr.client_id = {$clientAlias}.id
              AND fr.next_follow_at IS NOT NULL AND fr.next_follow_at <> '')";
}

/**
 * Client list se hide karna hai? (sirf 'hide' mode me; 'bottom' mode me koi hide nahi)
 * Admin power wale sab dekhte hain.
 */
function rp_client_hidden_by_follow(int $clientId): bool
{
    if (rp_follow_mode() !== 'hide') return false;
    if (setting('rp_follow_hide_until', '1') !== '1') return false;
    if (rp_role_has_admin_power()) return false;
    $f = rp_next_followup($clientId);
    if (!$f) return false;
    return !rp_follow_due((string)$f['next_follow_at']);
}

/** SQL — 'hide' mode me follow-up wale clients ko list se hatane ke liye ('bottom' me no-op) */
function rp_follow_hide_sql(string $clientAlias = 'c'): string
{
    if (rp_follow_mode() !== 'hide') return '1=1';
    if (setting('rp_follow_hide_until', '1') !== '1') return '1=1';
    if (rp_role_has_admin_power()) return '1=1';
    return "NOT EXISTS (SELECT 1 FROM client_remarks fr WHERE fr.client_id = {$clientAlias}.id
              AND fr.next_follow_at IS NOT NULL AND fr.next_follow_at <> ''
              AND fr.next_follow_at > '" . now() . "')";
}

/** Mere due follow-ups (dashboard ke liye) */
function rp_due_followups(int $userId, int $limit = 10): array
{
    try {
        $stmt = db()->prepare("SELECT r.*, c.client_name, c.mobile, c.id AS client_id, c.status AS client_status,
                u.username AS owner_name
            FROM client_remarks r
            JOIN clients c ON c.id = r.client_id
            LEFT JOIN users u ON u.id = c.assigned_user_id
            WHERE c.assigned_user_id = ?
              AND r.next_follow_at IS NOT NULL AND r.next_follow_at <> ''
              AND r.next_follow_at <= ?
            ORDER BY r.next_follow_at ASC LIMIT " . max(1, $limit));
        $stmt->execute([$userId, now()]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/* ==================================================================
   ACTIVITY FEED — kisne kya kiya (ek jagah timeline)
   ================================================================== */
function rp_activity(string $action, string $entity = '', int $entityId = 0, string $detail = ''): void
{
    if (setting('rp_activity_feed', '1') !== '1') return;
    try {
        $me = current_user();
        db()->prepare("INSERT INTO activity_feed (user_id, action, entity, entity_id, detail, created_at) VALUES (?,?,?,?,?,?)")
            ->execute([(int)($me['id'] ?? 0), $action, $entity, $entityId, mb_substr($detail, 0, 255), now()]);
    } catch (Throwable $e) { /* optional */ }
}

function rp_activity_recent(int $limit = 12): array
{
    try {
        $stmt = db()->prepare("SELECT a.*, u.username FROM activity_feed a LEFT JOIN users u ON u.id = a.user_id
            ORDER BY a.id DESC LIMIT " . max(1, $limit));
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function rp_activity_label(string $action): string
{
    return match ($action) {
        'task_created' => 'ne task banaya',
        'task_updated' => 'ne task update kiya',
        'task_status'  => 'ne task status badla',
        'task_deleted' => 'ne task delete kiya',
        'announcement_created' => 'ne announcement di',
        default => 'ne ' . str_replace('_', ' ', $action),
    };
}

<?php
/**
 * RP Master CRM — Access Control (permissions)
 * ---------------------------------------------------------------
 * Ek hi jagah saare permissions ki definition.
 *
 *  • Admin  → hamesha sab kuch (koi toggle nahi)
 *  • Editor / User → role-level matrix (Settings → Access & Roles)
 *  • Kisi ek user ke liye → per-user override (Users → Access)
 *
 * Matrix settings table me JSON ke roop me rehti hai (`perm_matrix`),
 * per-user overrides `user_perms` table me (allow / deny).
 */
if (!defined('CRM_APP')) { exit('Direct access not allowed'); }

/**
 * Saari permissions — group ke hisaab se.
 * `r` = role-wise default (PDF access table): Manager/Technical/HR/Team Leader/Team Member.
 * Admin matrix me nahi hota — Admin hamesha full access.
 */
function perm_definitions(): array
{
    // 'r' = PDF access-table ke hisaab se role-wise default (1 = ON).
    // Admin ke paas matrix nahi hota — Admin hamesha sab kuch (system-locked).
    return [
        'clients' => [
            'label' => 'Clients',
            'desc'  => 'Client list, profile, add / edit / delete aur export',
            'perms' => [
                'clients.view_all' => [
                    'label' => 'Sabhi clients dekhein',
                    'desc'  => 'Doosre users ke clients bhi list/profile me. Team Leader ke liye yeh sirf APNI TEAM tak seemit rehta hai (scope system se).',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>0],
                ],
                'clients.create' => [
                    'label' => 'Naya client add karein',
                    'desc'  => 'Add Client form. (HR View-Only hai isliye OFF.)',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>1,'Team Member'=>1],
                ],
                'clients.edit' => [
                    'label' => 'Client details edit karein',
                    'desc'  => 'Naam, mobile, plan, assign badalna. Team Member sirf remark add kar sakta hai, details edit nahi.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>1,'Team Member'=>0],
                ],
                'clients.delete' => [
                    'label' => 'Client delete karein',
                    'desc'  => 'Client permanently hatana — default sirf Admin (Recycle Bin se wapas aa sakta hai).',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'clients.remarks' => [
                    'label' => 'Status / remark add karein',
                    'desc'  => 'Client profile par naya status + remark likhna. (HR View-Only hai isliye OFF.)',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>1,'Team Member'=>1],
                ],
                'clients.remarks_edit' => [
                    'label' => 'Remark edit karein',
                    'desc'  => 'Pehle se likha hua remark/status badalna. (Delete isse alag setting hai — neeche wali.)',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>1,'Team Member'=>0],
                ],
                'clients.remarks_delete' => [
                    'label' => 'Remark delete karein',
                    'desc'  => 'Pehle se likha hua remark (aur uska follow-up) permanently hatana. Team Leader ke liye OFF.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'clients.import' => [
                    'label' => 'Bulk import (Excel / CSV)',
                    'desc'  => 'Ek saath bahut se clients upload karna. Sirf Admin/Manager/Technical.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'clients.export' => [
                    'label' => 'Export (Excel / CSV)',
                    'desc'  => 'Client list download karna.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'clients.assign' => [
                    'label' => 'Client kisi aur ko assign karein',
                    'desc'  => 'Client ka owner (assigned user) badalna. Team Leader/Team Member assign nahi kar sakte.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
            ],
        ],

        'collections' => [
            'label' => 'Collections',
            'desc'  => 'Payment entries aur paisa',
            'perms' => [
                'collections.view_all' => [
                    'label' => 'Sabki collections dekhein',
                    'desc'  => 'Doosre users ki collections aur total. Team Leader par sirf apni team tak seemit. OFF = sirf apni.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>0],
                ],
                'collections.create' => [
                    'label' => 'Collection add karein',
                    'desc'  => 'Naya payment entry karna (apne naam par). HR View-Only hai isliye OFF.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>1,'Team Member'=>1],
                ],
                'collections.edit' => [
                    'label' => 'Collection edit karein',
                    'desc'  => 'Purani payment entry badalna. Edit scope Settings → Collections me set hota hai. (Delete isse alag setting hai — neeche wali.)',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>1,'Team Member'=>0],
                ],
                'collections.delete' => [
                    'label' => 'Collection delete karein',
                    'desc'  => 'Payment entry delete karna (Recycle Bin me jayegi). Team Leader ke liye OFF — sirf khud banayi entry delete hogi.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'collections.for_others' => [
                    'label' => 'Kisi aur ke naam par collection add karein',
                    'desc'  => 'Team member ki taraf se entry lagana. Default sirf Admin.',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
            ],
        ],

        'attendance' => [
            'label' => 'Attendance',
            'desc'  => 'IN / OUT timing aur team ki haazri',
            'perms' => [
                'attendance.view_all' => [
                    'label' => 'Team ki attendance dekhein',
                    'desc'  => 'Doosre users ki IN/OUT aur overview. HR poora office (view-only), Team Leader sirf apni team.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>0],
                ],
                'attendance.mark_self' => [
                    'label' => 'Apni IN / OUT mark karein',
                    'desc'  => 'Khud ki attendance lagana. (Settings → Attendance me global switch bhi hai.)',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>1],
                ],
                'attendance.edit_others' => [
                    'label' => 'Kisi ki bhi attendance edit karein',
                    'desc'  => 'Manual entry, time correction aur delete. Default sirf Admin.',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'attendance.permissions' => [
                    'label' => 'Late / early permission dein',
                    'desc'  => 'Kisi user ko permanent ya date-wise timing chhoot dena. Default sirf Admin.',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
            ],
        ],

        'calls' => [
            'label' => 'Reports & EOD',
            'desc'  => 'Daily status counts, team report aur EOD',
            'perms' => [
                'calls.view_all' => [
                    'label' => 'Sabki reports dekhein',
                    'desc'  => 'Doosre users ki daily reports. Team Leader sirf apni team tak. OFF = sirf apni.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>0],
                ],
                'calls.manage' => [
                    'label' => 'Apni report entry karein',
                    'desc'  => 'Daily report / EOD bharna (Reports page).',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>1],
                ],
                'calls.delete' => [
                    'label' => 'Reports delete karein',
                    'desc'  => 'Doosre user ki report row hatana. Apni report delete har koi kar sakta hai (page rule).',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
            ],
        ],

        'team' => [
            'label' => 'Team, Chats & Announcements',
            'desc'  => 'Users directory, internal chat, announcements aur teams',
            'perms' => [
                'chats.use' => [
                    'label' => 'Team chat use karein',
                    'desc'  => 'Internal messages bhejna aur dekhna (poore office se chat).',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>1],
                ],
                'chats.delete' => [
                    'label' => 'Kisi ka bhi message delete karein',
                    'desc'  => 'Doosre user ka bheja hua message hatana (moderation). Apna message delete karne ki setting isse alag hai — neeche wali.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'chats.delete_own' => [
                    'label' => 'Apna chat message delete karein',
                    'desc'  => 'Khud bheja hua message delete karna. OFF karne par us role ke users apne messages bhi delete nahi kar payenge.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>1],
                ],
                'chats.groups' => [
                    'label' => 'Group chat banayein / manage karein',
                    'desc'  => 'Naye group banana, members add/remove karna. Default sirf Admin.',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'users.view' => [
                    'label' => 'Users page dekhein',
                    'desc'  => 'Users list/profiles. Team Leader sirf apne team ke users. Team Member ke liye page band (sirf apna profile).',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>0],
                ],
                'users.manage' => [
                    'label' => 'Users add / edit / delete karein',
                    'desc'  => 'Naye users banana, password reset karna. Default sirf Admin.',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'announce.post' => [
                    'label' => 'Announcement bhejein',
                    'desc'  => 'Poore office / team ko notice bhejna. Team Leader & Team Member sirf padh sakte hain.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>0,'Team Member'=>0],
                ],
                'teams.view' => [
                    'label' => 'Teams page dekhein',
                    'desc'  => 'Teams ki list. Team Leader/Member ko sirf apni team dikhti hai.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>1],
                ],
                'teams.manage' => [
                    'label' => 'Teams banayein / edit karein',
                    'desc'  => 'Team banana, leader badalna, members move karna. Sirf Admin/Manager.',
                    'r' => ['Manager'=>1,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'tasks.view_all' => [
                    'label' => 'Sabke tasks dekhein',
                    'desc'  => 'Doosre users ke tasks (view). HR poora office view-only, Team Leader sirf apni team.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>0],
                ],
                'tasks.manage' => [
                    'label' => 'Sabke tasks manage karein',
                    'desc'  => 'Doosre users ke tasks ka status badalna, edit/delete karna. (Apne tasks sab update kar sakte hain — ye uske liye nahi hai.)',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
            ],
        ],

        'reports' => [
            'label' => 'Reports & History',
            'desc'  => 'Team ke numbers aur edit trail',
            'perms' => [
                'reports.team_stats' => [
                    'label' => 'Dashboard par team numbers',
                    'desc'  => 'Dashboard par team/office ke collection-attendance numbers. Team Leader ko sirf apni team ke.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>1,'Team Leader'=>1,'Team Member'=>0],
                ],
                'history.view' => [
                    'label' => 'Edit History dekhein',
                    'desc'  => 'Kisne kya badla — poori audit trail. Sirf Admin/Manager/Technical.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
            ],
        ],

        'system' => [
            'label' => 'System',
            'desc'  => 'Settings aur app-level control',
            'perms' => [
                'settings.manage' => [
                    'label' => 'Settings page kholein',
                    'desc'  => 'General, attendance rules, email, public form aur database tools.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'settings.statuses' => [
                    'label' => 'Client statuses manage karein',
                    'desc'  => 'Naye status add karna, purane hatana, final status chunna.',
                    'r' => ['Manager'=>1,'Technical'=>1,'HR'=>0,'Team Leader'=>0,'Team Member'=>0],
                ],
                'settings.access' => [
                    'label' => 'Access Control badlein',
                    'desc'  => 'Permissions ka matrix — safe rehne ke liye sirf Admin. (Locked)',
                    'r' => ['Manager'=>0,'Technical'=>0,'HR'=>0,'Team Leader'=>0,'Team Member'=>0], 'locked' => true,
                ],
            ],
        ],
    ];
}

/** Flat list: key => definition (group label bhi saath) */
function perm_all(): array
{
    static $flat = null;
    if ($flat !== null) return $flat;
    $flat = [];
    foreach (perm_definitions() as $groupKey => $group) {
        foreach ($group['perms'] as $key => $def) {
            $def['group'] = $groupKey;
            $def['group_label'] = $group['label'];
            $flat[$key] = $def;
        }
    }
    return $flat;
}

function perm_exists(string $key): bool
{
    return isset(perm_all()[strtolower(trim($key))]);
}

/* ------------------------------------------------------------------
   Role matrix (Editor / User)
   ------------------------------------------------------------------ */

/** Saved matrix merged with defaults: [key => ['editor'=>0|1,'user'=>0|1]] */
/** Matrix ke role columns (Admin hamesha full — matrix me nahi hota) */
function rp_perm_roles(): array
{
    return ['Manager', 'Technical', 'HR', 'Team Leader', 'Team Member'];
}

/** Role → matrix column (purane role names naye me map) */
function rp_role_perm_column(string $role): ?string
{
    return match ($role) {
        'Manager', 'Editor'      => 'Manager',
        'Technical'              => 'Technical',
        'HR'                     => 'HR',
        'Team Leader'            => 'Team Leader',
        'Team Member', 'User'    => 'Team Member',
        default                  => null,
    };
}

/** PDF access-table ke hisaab se default matrix: [key => [Role => 0|1]] */
function perm_default_matrix(): array
{
    $out = [];
    foreach (perm_all() as $key => $def) {
        if (!empty($def['locked'])) continue;
        $row = [];
        foreach (rp_perm_roles() as $r) {
            $row[$r] = !empty($def['r'][$r]) ? 1 : 0;
        }
        $out[$key] = $row;
    }
    return $out;
}

/** Saved matrix merged with defaults: [key => [Role => 0|1]] */
function perm_matrix(): array
{
    static $matrix = null;
    if ($matrix !== null) return $matrix;

    $saved = [];
    try {
        $raw = (string) setting('perm_matrix', '');
        if ($raw !== '') {
            $json = json_decode($raw, true);
            if (is_array($json)) $saved = $json;
        }
    } catch (Throwable $e) {
    }

    $defaults = perm_default_matrix();
    $matrix = [];
    foreach (perm_all() as $key => $def) {
        if (!empty($def['locked'])) continue;
        $matrix[$key] = [];
        foreach (rp_perm_roles() as $r) {
            $matrix[$key][$r] = isset($saved[$key][$r])
                ? (int) ((bool) $saved[$key][$r])
                : (int) ($defaults[$key][$r] ?? 0);
        }
    }
    return $matrix;
}

/** @param array<string,array{editor:int|bool,user:int|bool}> $matrix */
function perm_save_matrix(array $matrix): void
{
    $out = [];
    foreach (perm_all() as $key => $def) {
        if (!empty($def['locked'])) continue;
        $out[$key] = [];
        foreach (rp_perm_roles() as $r) {
            $out[$key][$r] = !empty($matrix[$key][$r]) ? 1 : 0;
        }
    }
    set_setting('perm_matrix', json_encode($out));
    $GLOBALS['__perm_matrix_dirty'] = true;
}

/** Role ka effective (default) value — per-user override ke bina */
function perm_role_value(string $key, string $role): bool
{
    $key = strtolower(trim($key));
    if ($role === 'Admin') return true;
    $def = perm_all()[$key] ?? null;
    if (!$def) return false;
    if (!empty($def['locked'])) return false;
    $col = rp_role_perm_column($role);
    if ($col === null) return false;
    $m = perm_matrix();
    return !empty($m[$key][$col]);
}

/* ------------------------------------------------------------------
   Per-user overrides (allow / deny)
   ------------------------------------------------------------------ */

/** @return array<string,string> perm => allow|deny */
function user_perm_overrides(int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) return $cache[$userId];

    $out = [];
    try {
        $stmt = db()->prepare("SELECT perm, mode FROM user_perms WHERE user_id = ?");
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll() as $row) {
            $p = (string) $row['perm'];
            $m = (string) $row['mode'];
            if (perm_exists($p) && in_array($m, ['allow', 'deny'], true)) $out[$p] = $m;
        }
    } catch (Throwable $e) {
        // table abhi nahi bani — koi override nahi
    }
    $cache[$userId] = $out;
    return $out;
}

/** @param array<string,string> $overrides perm => allow|deny ('' = hatao) */
function user_save_perm_overrides(int $userId, array $overrides): void
{
    try {
        db()->prepare("DELETE FROM user_perms WHERE user_id = ?")->execute([$userId]);
        $ins = db()->prepare("INSERT INTO user_perms (user_id, perm, mode) VALUES (?,?,?)");
        foreach ($overrides as $perm => $mode) {
            if (!perm_exists($perm) || !in_array($mode, ['allow', 'deny'], true)) continue;
            $def = perm_all()[$perm] ?? [];
            if (!empty($def['locked'])) continue;
            $ins->execute([$userId, $perm, $mode]);
        }
    } catch (Throwable $e) {
        error_log('[RP-CRM] perms save: ' . $e->getMessage());
    }
}

/** Kisi user ke pass kitne custom overrides hain (UI badge ke liye) */
function user_perm_override_count(int $userId): int
{
    return count(user_perm_overrides($userId));
}

/* ------------------------------------------------------------------
   Main check
   ------------------------------------------------------------------ */

function user_can(string $key, ?array $user = null): bool
{
    $u = $user ?? current_user();
    if (!$u) return false;

    $key = strtolower(trim($key));
    $role = (string) ($u['role'] ?? '');
    if ($role === 'Admin') return true;                 // Admin = sab kuch
    // NOTE (v2.4): Manager/Technical/HR par blanket "admin power" NAHI lagta —
    // unka access role matrix (Settings → Access & Roles) se tay hota hai taaki
    // har toggle asal me kaam kare. Scope (kitna data dikhe) alag system hai
    // (rp_view_scope_ids) — wo admin-power roles ko poora office deta hai.

    $def = perm_all()[$key] ?? null;
    if (!$def) return false;
    if (!empty($def['locked'])) return false;           // locked = sirf Admin

    $overrides = user_perm_overrides((int) ($u['id'] ?? 0));
    if (isset($overrides[$key])) return $overrides[$key] === 'allow';

    return perm_role_value($key, $role);
}

/** Shortcut — current logged-in user */
function can(string $key): bool
{
    return user_can($key);
}

/** Admin ya permission — dono me se koi ek */
function can_any(string ...$keys): bool
{
    foreach ($keys as $k) if (can($k)) return true;
    return false;
}

/* ------------------------------------------------------------------
   Migration — purane installs par bhi table ban jaye
   ------------------------------------------------------------------ */
function ensure_perms_v1(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;

    try {
        $mysql  = db_driver() === 'mysql';
        $int    = $mysql ? 'INT' : 'INTEGER';
        db()->exec("CREATE TABLE IF NOT EXISTS user_perms (
            user_id {$int} NOT NULL,
            perm VARCHAR(60) NOT NULL,
            mode VARCHAR(8) NOT NULL DEFAULT 'allow',
            PRIMARY KEY (user_id, perm)
        )" . ($mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : ''));

        if (setting('perm_v1_ready', '0') !== '1') {
            // Fresh install: PDF-table defaults hi matrix banta hai.
            // (Purani editor_all_clients setting ho to view_all par lagu karte hain.)
            $matrix = perm_default_matrix();
            try {
                $legacy = setting('editor_all_clients', '');
                if ($legacy === '0' || $legacy === '1') {
                    foreach (['Manager', 'Technical', 'HR', 'Team Leader'] as $rc) {
                        if (isset($matrix['clients.view_all'])) $matrix['clients.view_all'][$rc] = (int) $legacy;
                    }
                }
            } catch (Throwable $e) {
            }
            perm_save_matrix($matrix);
            set_setting('perm_v1_ready', '1');
        }
    } catch (Throwable $e) {
        error_log('[RP-CRM] perms migrate: ' . $e->getMessage());
    }
}

/* ------------------------------------------------------------------
   Migration v2 (PDF access table, v2.4.0)
   ------------------------------------------------------------------
   Ek baar PDF ke role-wise defaults matrix me likh diye jate hain.
   Per-user overrides (user_perms) isse asar-andaz nahi hote — wo
   matrix se upar chalte hain jaise pehle chalte the.
   Saath hi purani default `rp_admin_roles` ("Manager,Technical,HR")
   ko naye default ("Manager,Technical") me badalte hain — HR ab
   blanket admin-power nahi rakhta, uska access matrix se tay hota hai.
   Admin chahe to Settings → Roles & Teams se wapas badal sakta hai.
*/
function ensure_perms_v2(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (!function_exists('db_ready') || !db_ready()) return;

    try {
        if (setting('perm_matrix_v2_ready', '0') !== '1') {
            perm_save_matrix(perm_default_matrix());
            set_setting('perm_matrix_v2_ready', '1');
        }
        $adminRoles = (string) setting('rp_admin_roles', '');
        if ($adminRoles === 'Manager,Technical,HR') {
            set_setting('rp_admin_roles', 'Manager,Technical');
        }
        // PDF v2.4: mobile number poore CRM me sirf ek baar — purana halka rule sakht karo
        if ((string) setting('dup_client_rule', '') === 'name_mobile') {
            set_setting('dup_client_rule', 'mobile');
        }
    } catch (Throwable $e) {
        error_log('[RP-CRM] perms v2 migrate: ' . $e->getMessage());
    }
}

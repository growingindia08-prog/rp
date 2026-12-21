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
 * `editor` / `user` = default value (jo pehli baar matrix banne par lagti hai).
 */
function perm_definitions(): array
{
    return [
        'clients' => [
            'label' => 'Clients',
            'desc'  => 'Client list, profile, add / edit / delete aur export',
            'perms' => [
                'clients.view_all' => [
                    'label' => 'Sabhi clients dekhein',
                    'desc'  => 'Doosre team members ke clients bhi list aur profile me khulenge. OFF = sirf apne assigned clients.',
                    'editor' => 1, 'user' => 0,
                ],
                'clients.create' => [
                    'label' => 'Naya client add karein',
                    'desc'  => 'Add Client form aur public form se aaye clients manage karna.',
                    'editor' => 1, 'user' => 1,
                ],
                'clients.edit' => [
                    'label' => 'Client details edit karein',
                    'desc'  => 'Naam, mobile, plan, status badalna. (Status/remark ki poori history Admin ko dikhti hai.)',
                    'editor' => 1, 'user' => 0,
                ],
                'clients.delete' => [
                    'label' => 'Client delete karein',
                    'desc'  => 'Client permanently hatana — galti se data na ude, isliye default sirf Admin.',
                    'editor' => 0, 'user' => 0,
                ],
                'clients.remarks' => [
                    'label' => 'Status / remark add karein',
                    'desc'  => 'Client profile par naya status + remark likhna.',
                    'editor' => 1, 'user' => 1,
                ],
                'clients.import' => [
                    'label' => 'Bulk import (Excel / CSV)',
                    'desc'  => 'Ek saath bahut se clients upload karna.',
                    'editor' => 1, 'user' => 0,
                ],
                'clients.export' => [
                    'label' => 'Export (Excel / CSV)',
                    'desc'  => 'Client list download karna.',
                    'editor' => 1, 'user' => 0,
                ],
                'clients.assign' => [
                    'label' => 'Client kisi aur ko assign karein',
                    'desc'  => 'Client ka owner (assigned user) badalna.',
                    'editor' => 0, 'user' => 0,
                ],
            ],
        ],

        'collections' => [
            'label' => 'Collections',
            'desc'  => 'Payment entries aur paisa',
            'perms' => [
                'collections.view_all' => [
                    'label' => 'Team ki saari collections dekhein',
                    'desc'  => 'Doosre users ki collections aur total. OFF = sirf apni collections.',
                    'editor' => 0, 'user' => 0,
                ],
                'collections.create' => [
                    'label' => 'Collection add karein',
                    'desc'  => 'Naya payment entry karna (apne naam par).',
                    'editor' => 1, 'user' => 1,
                ],
                'collections.edit' => [
                    'label' => 'Collection edit / delete karein',
                    'desc'  => 'Purani payment entry badalna. Edit scope Settings → Collections me set hota hai (managers / own / nobody). Delete sirf Admin aur apni banayi entry par.',
                    'editor' => 1, 'user' => 0,
                ],
                'collections.for_others' => [
                    'label' => 'Kisi aur ke naam par collection add karein',
                    'desc'  => 'Team member ki taraf se entry lagana.',
                    'editor' => 0, 'user' => 0,
                ],
            ],
        ],

        'attendance' => [
            'label' => 'Attendance',
            'desc'  => 'IN / OUT timing aur team ki haazri',
            'perms' => [
                'attendance.view_all' => [
                    'label' => 'Team ki attendance dekhein',
                    'desc'  => 'Doosre users ki daily IN/OUT aur monthly report.',
                    'editor' => 0, 'user' => 0,
                ],
                'attendance.mark_self' => [
                    'label' => 'Apni IN / OUT mark karein',
                    'desc'  => 'Khud ki attendance lagana. (Settings → Attendance me global switch bhi hai.)',
                    'editor' => 1, 'user' => 1,
                ],
                'attendance.edit_others' => [
                    'label' => 'Kisi ki bhi attendance edit karein',
                    'desc'  => 'Manual entry, time correction aur delete.',
                    'editor' => 0, 'user' => 0,
                ],
                'attendance.permissions' => [
                    'label' => 'Late / early permission dein',
                    'desc'  => 'Kisi user ko permanent ya date-wise timing chhoot dena.',
                    'editor' => 0, 'user' => 0,
                ],
            ],
        ],

        'calls' => [
            'label' => 'Reports & EOD',
            'desc'  => 'Daily status counts, team report aur EOD',
            'perms' => [
                'calls.view_all' => [
                    'label' => 'Poori team ki reports dekhein',
                    'desc'  => 'Doosre users ki daily status counts aur EOD report. OFF = sirf apni.',
                    'editor' => 0, 'user' => 0,
                ],
                'calls.manage' => [
                    'label' => 'Apni report entry karein',
                    'desc'  => 'Status select karke number add / update karna (Reports page).',
                    'editor' => 1, 'user' => 1,
                ],
                'calls.delete' => [
                    'label' => 'Report rows delete karein',
                    'desc'  => 'Galat ya duplicate status count hatana.',
                    'editor' => 0, 'user' => 0,
                ],
            ],
        ],

        'team' => [
            'label' => 'Team & Chats',
            'desc'  => 'Users directory aur internal chat',
            'perms' => [
                'chats.use' => [
                    'label' => 'Team chat use karein',
                    'desc'  => 'Internal messages bhejna aur dekhna.',
                    'editor' => 1, 'user' => 1,
                ],
                'chats.delete' => [
                    'label' => 'Chat messages delete karein',
                    'desc'  => 'Kisi bhi conversation ka message hatana.',
                    'editor' => 0, 'user' => 0,
                ],
                'chats.groups' => [
                    'label' => 'Group chat banayein / manage karein',
                    'desc'  => 'Naye group banana, members add/remove karna. Default sirf Admin.',
                    'editor' => 0, 'user' => 0,
                ],
                'users.view' => [
                    'label' => 'Team directory dekhein',
                    'desc'  => 'Users page, doosre users ka profile aur online status.',
                    'editor' => 0, 'user' => 0,
                ],
                'users.manage' => [
                    'label' => 'Users add / edit / delete karein',
                    'desc'  => 'Naye users banana, password reset karna. (Admin account ko chhua nahi ja sakta.)',
                    'editor' => 0, 'user' => 0,
                ],
            ],
        ],

        'reports' => [
            'label' => 'Reports & History',
            'desc'  => 'Team ke numbers aur edit trail',
            'perms' => [
                'reports.team_stats' => [
                    'label' => 'Team stats dekhein',
                    'desc'  => 'Dashboard par poori team ke collection / attendance ke numbers.',
                    'editor' => 0, 'user' => 0,
                ],
                'history.view' => [
                    'label' => 'Edit History dekhein',
                    'desc'  => 'Kisne kya badla — poori audit trail.',
                    'editor' => 0, 'user' => 0,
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
                    'editor' => 0, 'user' => 0,
                ],
                'settings.statuses' => [
                    'label' => 'Client statuses manage karein',
                    'desc'  => 'Naye status add karna, purane hatana, final status chunna.',
                    'editor' => 0, 'user' => 0,
                ],
                'settings.access' => [
                    'label' => 'Access Control badlein',
                    'desc'  => 'Permissions ka matrix — safe rehne ke liye sirf Admin. (Locked)',
                    'editor' => 0, 'user' => 0, 'locked' => true,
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

    $matrix = [];
    foreach (perm_all() as $key => $def) {
        $matrix[$key] = [
            'editor' => isset($saved[$key]['editor']) ? (int) ((bool) $saved[$key]['editor']) : (int) $def['editor'],
            'user'   => isset($saved[$key]['user'])   ? (int) ((bool) $saved[$key]['user'])   : (int) $def['user'],
        ];
    }
    return $matrix;
}

/** @param array<string,array{editor:int|bool,user:int|bool}> $matrix */
function perm_save_matrix(array $matrix): void
{
    $out = [];
    foreach (perm_all() as $key => $def) {
        if (!empty($def['locked'])) continue; // locked = sirf Admin
        $out[$key] = [
            'editor' => !empty($matrix[$key]['editor']) ? 1 : 0,
            'user'   => !empty($matrix[$key]['user']) ? 1 : 0,
        ];
    }
    set_setting('perm_matrix', json_encode($out));
    $GLOBALS['__perm_matrix_dirty'] = true;
}

/** Role ka effective (default) value — per-user override ke bina */
function perm_role_value(string $key, string $role): bool
{
    $key = strtolower(trim($key));
    if (function_exists('rp_role_has_admin_power') && rp_role_has_admin_power($role)) return true;
    if ($role === 'Admin') return true;
    $def = perm_all()[$key] ?? null;
    if (!$def) return false;
    if (!empty($def['locked'])) return false;
    $m = perm_matrix();
    if (!isset($m[$key])) return false;
    if ($role === 'Editor' || $role === 'Manager' || $role === 'Technical' || $role === 'HR') {
        return (bool) $m[$key]['editor'];
    }
    if ($role === 'Team Leader') return (bool) $m[$key]['editor'];   // TL = editor-level default
    return (bool) $m[$key]['user'];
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
    if (function_exists('rp_role_has_admin_power') && rp_role_has_admin_power($role)) return true;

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
            // Purani setting (editor_all_clients) ko matrix me le aao, warna default
            $matrix = [];
            foreach (perm_all() as $key => $def) {
                $matrix[$key] = ['editor' => (int) $def['editor'], 'user' => (int) $def['user']];
            }
            try {
                $legacy = setting('editor_all_clients', '');
                if ($legacy === '0' || $legacy === '1') {
                    $matrix['clients.view_all']['editor'] = (int) $legacy;
                }
            } catch (Throwable $e) {
            }
            $saveable = [];
            foreach ($matrix as $k => $v) {
                if (!empty(perm_all()[$k]['locked'])) continue;
                $saveable[$k] = $v;
            }
            set_setting('perm_matrix', json_encode($saveable));
            set_setting('perm_v1_ready', '1');
        }
    } catch (Throwable $e) {
        error_log('[RP-CRM] perms migrate: ' . $e->getMessage());
    }
}

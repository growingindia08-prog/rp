<?php
/**
 * Lightweight JSON API — chat polling, sending, heartbeat.
 */
require_once __DIR__ . '/includes/init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!is_logged_in() || !current_user()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not authenticated']);
    exit;
}

$action = trim((string)($_POST['action'] ?? ($_GET['action'] ?? '')));
$me = current_user();

// TL sirf apni team se chat kar sakta hai (PDF scope) — api par bhi guard
function rp_chat_peer_allowed($peerId, $me): bool
{
    if ((string)($me['role'] ?? '') !== 'Team Leader') return true;
    if (!function_exists('rp_view_scope_ids')) return true;
    $ids = rp_view_scope_ids('users.view', $me);
    return !$ids || in_array((int)$peerId, $ids, true);
}

function json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

function msg_payload(array $m): array
{
    return [
        'id' => (int)$m['id'],
        'sender_id' => (int)$m['sender_id'],
        'receiver_id' => (int)$m['receiver_id'],
        'message' => $m['message'],
        'time' => date('h:i A', strtotime($m['created_at'])),
        'created_at' => $m['created_at'],
    ];
}

// Chat permissions
if (in_array($action, ['chat_fetch', 'chat_send', 'group_fetch', 'group_send', 'notify_poll', 'chat_edit', 'chat_delete'], true) && !can('chats.use')) {
    json_out(['ok' => false, 'error' => 'Chat permission nahi hai'], 403);
}

switch ($action) {
    case 'chat_fetch':
        $peerId = (int)q('user', '0');
        $after = (int)q('after', '0');
        if (!find_user($peerId)) json_out(['ok' => false, 'error' => 'User not found'], 404);
        if (!rp_chat_peer_allowed($peerId, $me)) json_out(['ok' => false, 'error' => 'Aap sirf apni team se chat kar sakte hain'], 403);

        db()->prepare("UPDATE chats SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0")
            ->execute([$peerId, $me['id']]);

        $stmt = db()->prepare("SELECT * FROM chats
            WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)) AND id > ?
            ORDER BY id ASC LIMIT 100");
        $stmt->execute([(int)$me['id'], $peerId, $peerId, (int)$me['id'], $after]);
        $messages = array_map('msg_payload', $stmt->fetchAll());
        json_out(['ok' => true, 'messages' => $messages]);

    case 'chat_send':
        if (!is_post()) json_out(['ok' => false, 'error' => 'POST required'], 405);
        $peerId = post_int('user_id');
        $text = trim((string)($_POST['message'] ?? ''));
        if (!find_user($peerId)) json_out(['ok' => false, 'error' => 'User not found'], 404);
        if (!rp_chat_peer_allowed($peerId, $me)) json_out(['ok' => false, 'error' => 'Aap sirf apni team se chat kar sakte hain'], 403);
        if ($peerId === (int)$me['id']) json_out(['ok' => false, 'error' => 'Khud ko message nahi bhej sakte'], 422);
        if ($text === '' || mb_strlen($text) > 2000) json_out(['ok' => false, 'error' => 'Message 1–2000 characters ka hona chahiye'], 422);

        $stmt = db()->prepare("INSERT INTO chats (sender_id, receiver_id, message, is_read, created_at) VALUES (?,?,?,0,?)");
        $stmt->execute([(int)$me['id'], $peerId, $text, now()]);
        $id = (int)db()->lastInsertId();
        $stmt = db()->prepare("SELECT * FROM chats WHERE id = ?");
        $stmt->execute([$id]);
        json_out(['ok' => true, 'message' => msg_payload($stmt->fetch())]);

    case 'chat_edit':
        // v2.4: sirf apna message edit (PDF: HR/TL/TM limited — khudka hi edit/delete)
        if (!is_post()) json_out(['ok' => false, 'error' => 'POST required'], 405);
        $mid = post_int('id');
        $text = trim((string)($_POST['message'] ?? ''));
        $stmt = db()->prepare("SELECT * FROM chats WHERE id = ? LIMIT 1");
        $stmt->execute([$mid]);
        $msg = $stmt->fetch();
        if (!$msg) json_out(['ok' => false, 'error' => 'Message nahi mila'], 404);
        if ((int)$msg['sender_id'] !== (int)$me['id']) json_out(['ok' => false, 'error' => 'Sirf apna message edit kar sakte hain'], 403);
        if ($text === '' || mb_strlen($text) > 2000) json_out(['ok' => false, 'error' => 'Message 1-2000 characters ka hona chahiye'], 422);
        db()->prepare("UPDATE chats SET message = ? WHERE id = ?")->execute([$text, $mid]);
        json_out(['ok' => true, 'id' => $mid, 'message' => $text]);

    case 'chat_delete':
        // v2.4: apna message sab delete kar sakte hain; doosre ka sirf chats.delete perm holders
        if (!is_post()) json_out(['ok' => false, 'error' => 'POST required'], 405);
        $mid = post_int('id');
        $stmt = db()->prepare("SELECT * FROM chats WHERE id = ? LIMIT 1");
        $stmt->execute([$mid]);
        $msg = $stmt->fetch();
        if (!$msg) json_out(['ok' => false, 'error' => 'Message nahi mila'], 404);
        if ((int)$msg['sender_id'] !== (int)$me['id'] && !can('chats.delete')) {
            json_out(['ok' => false, 'error' => 'Doosre ka message delete karne ki permission nahi hai'], 403);
        }
        db()->prepare("DELETE FROM chats WHERE id = ?")->execute([$mid]);
        json_out(['ok' => true, 'id' => $mid]);

    case 'mark_notif_read':
        if (!is_post()) json_out(['ok' => false, 'error' => 'POST required'], 405);
        try {
            db()->prepare("UPDATE user_notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")
                ->execute([(int)$me['id']]);
        } catch (Throwable $e) {}
        json_out(['ok' => true]);

    case 'group_fetch':
        $gid = (int)q('group', '0');
        $after = (int)q('after', '0');
        $g = chat_group_find($gid);
        if (!$g) json_out(['ok' => false, 'error' => 'Group not found'], 404);
        if (!can('chats.groups') && !chat_group_is_member($gid, (int)$me['id'])) {
            json_out(['ok' => false, 'error' => 'Aap is group ke member nahi hain'], 403);
        }
        chat_group_mark_read($gid, (int)$me['id']);
        $stmt = db()->prepare("SELECT * FROM chats WHERE group_id = ? AND id > ? ORDER BY id ASC LIMIT 100");
        $stmt->execute([$gid, $after]);
        $out = [];
        foreach ($stmt->fetchAll() as $m) {
            $u = find_user((int)$m['sender_id']);
            $out[] = [
                'id' => (int)$m['id'],
                'sender_id' => (int)$m['sender_id'],
                'sender_name' => $u ? $u['username'] : 'Team',
                'group_id' => (int)$m['group_id'],
                'message' => $m['message'],
                'time' => date('h:i A', strtotime($m['created_at'])),
                'created_at' => $m['created_at'],
            ];
        }
        json_out(['ok' => true, 'messages' => $out]);

    case 'group_send':
        if (!is_post()) json_out(['ok' => false, 'error' => 'POST required'], 405);
        $gid = post_int('group_id');
        $text = trim((string)($_POST['message'] ?? ''));
        $g = chat_group_find($gid);
        if (!$g) json_out(['ok' => false, 'error' => 'Group not found'], 404);
        if (!can('chats.groups') && !chat_group_is_member($gid, (int)$me['id'])) {
            json_out(['ok' => false, 'error' => 'Aap is group ke member nahi hain'], 403);
        }
        if ($text === '' || mb_strlen($text) > 2000) json_out(['ok' => false, 'error' => 'Message 1–2000 characters ka hona chahiye'], 422);
        db()->prepare("INSERT INTO chats (sender_id, receiver_id, message, is_read, created_at, group_id) VALUES (?,0,?,1,?,?)")
            ->execute([(int)$me['id'], $text, now(), $gid]);
        $id = (int)db()->lastInsertId();
        chat_group_mark_read($gid, (int)$me['id']);
        json_out(['ok' => true, 'message' => [
            'id' => $id,
            'sender_id' => (int)$me['id'],
            'sender_name' => $me['username'],
            'group_id' => $gid,
            'message' => $text,
            'time' => date('h:i A'),
            'created_at' => now(),
        ]]);

    case 'notify_poll':
        $after = (int)q('after', '0');
        $items = [];
        $maxId = $after;

        $stmt = db()->prepare("SELECT c.*, u.username AS sender_name FROM chats c LEFT JOIN users u ON u.id = c.sender_id
            WHERE c.receiver_id = ? AND c.is_read = 0 AND COALESCE(c.group_id,0) = 0 AND c.id > ?
            ORDER BY c.id ASC LIMIT 10");
        $stmt->execute([(int)$me['id'], $after]);
        foreach ($stmt->fetchAll() as $m) {
            $items[] = [
                'id' => (int)$m['id'],
                'type' => 'direct',
                'peer_id' => (int)$m['sender_id'],
                'from' => $m['sender_name'] ?: 'Team',
                'text' => mb_strimwidth((string)$m['message'], 0, 90, '…'),
                'url' => url('chats', ['user' => (int)$m['sender_id']]),
                'time' => date('h:i A', strtotime($m['created_at'])),
            ];
            $maxId = max($maxId, (int)$m['id']);
        }

        if (function_exists('chat_groups_enabled') && chat_groups_enabled()) {
            $stmt = db()->prepare("SELECT g.id, g.name,
                    COALESCE((SELECT r.last_read_id FROM chat_group_reads r WHERE r.group_id = g.id AND r.user_id = ?), 0) AS last_read
                FROM chat_groups g JOIN chat_group_members m ON m.group_id = g.id
                WHERE m.user_id = ?");
            $stmt->execute([(int)$me['id'], (int)$me['id']]);
            foreach ($stmt->fetchAll() as $g) {
                $gid = (int)$g['id'];
                $lr = max((int)$g['last_read'], $after);
                $gs = db()->prepare("SELECT c.*, u.username AS sender_name FROM chats c LEFT JOIN users u ON u.id = c.sender_id
                    WHERE c.group_id = ? AND c.id > ? AND c.sender_id <> ? ORDER BY c.id ASC LIMIT 10");
                $gs->execute([$gid, $lr, (int)$me['id']]);
                foreach ($gs->fetchAll() as $m) {
                    $items[] = [
                        'id' => (int)$m['id'],
                        'type' => 'group',
                        'group_id' => $gid,
                        'group' => $g['name'],
                        'from' => $m['sender_name'] ?: 'Team',
                        'text' => mb_strimwidth((string)$m['message'], 0, 90, '…'),
                        'url' => url('chats', ['group' => $gid]),
                        'time' => date('h:i A', strtotime($m['created_at'])),
                    ];
                    $maxId = max($maxId, (int)$m['id']);
                }
            }
            usort($items, fn($a, $b) => $a['id'] <=> $b['id']);
        }

        json_out([
            'ok' => true,
            'items' => array_slice($items, 0, 6),
            'max_id' => $maxId,
            'unread' => unread_count(),
            'sound' => chat_notify_sound(),
            'popup' => chat_notify_popup(),
            'desktop' => chat_notify_desktop(),
        ]);

    case 'heartbeat':
        db()->prepare("UPDATE users SET status = 'Active', last_seen = ? WHERE id = ?")->execute([now(), $me['id']]);
        $_SESSION['last_seen_ping'] = time();
        json_out([
            'ok' => true,
            'online' => is_admin() ? active_user_ids(5) : [(int)$me['id']],
            'unread' => unread_count(),
        ]);

    case 'notifications':
        $stmt = db()->prepare("SELECT COUNT(*) FROM chats WHERE receiver_id = ? AND is_read = 0 AND COALESCE(group_id,0) = 0");
        $stmt->execute([$me['id']]);
        $unread = (int)$stmt->fetchColumn();
        [$evSql, $evParams] = event_scope_sql((int)$me['id'], 'e');
        $stmt = db()->prepare("SELECT COUNT(*) FROM events e WHERE e.event_date = ? AND {$evSql}");
        $stmt->execute(array_merge([today()], $evParams));
        $events = (int)$stmt->fetchColumn();
        json_out(['ok' => true, 'unread' => $unread, 'events_today' => $events, 'total' => $unread + $events]);

    /* ================================================================
       GLOBAL MOBILE LOOKUP — "ye number kiske paas hai?"
       ================================================================ */
    case 'mobile_lookup':
        if (!can('clients.create') && !can('clients.view_all')) {
            json_out(['ok' => false, 'error' => 'Permission nahi hai'], 403);
        }
        $digits = preg_replace('/\D/', '', (string)q('mobile', ''));
        if (strlen($digits) < 6) {
            json_out(['ok' => false, 'error' => 'Kam se kam 6 digit daalein'], 422);
        }
        $hit = function_exists('rp_mobile_owner') ? rp_mobile_owner($digits) : ['found' => false, 'client' => null, 'owner' => null];
        if (!$hit['found']) {
            json_out(['ok' => true, 'found' => false, 'mobile' => $digits,
                      'message' => 'Ye number CRM me nahi hai — naya client bana sakte hain.']);
        }
        $c = $hit['client'];
        $owner = $hit['owner'];
        $mine = $owner && (int)$owner['id'] === (int)$me['id'];
        $canOpen = function_exists('rp_can_see_user')
            ? (rp_can_see_user((int)$c['assigned_user_id']) && can_view_client($c))
            : false;
        $mask = setting('rp_dup_mask_owner', '0') === '1';
        json_out(['ok' => true, 'found' => true, 'mobile' => $digits,
            'client_name' => $canOpen ? $c['client_name'] : '••••',
            'client_id' => $canOpen ? (int)$c['id'] : 0,
            'status' => $canOpen ? (string)$c['status'] : '',
            'owner' => $owner ? [
                'id' => (int)$owner['id'],
                'name' => $mask ? '—' : $owner['username'],
                'role' => rp_role_label((string)$owner['role']),
                'mine' => $mine,
            ] : null,
            'can_open' => $canOpen,
            'message' => 'Ye number ' . ($owner
                ? ($mine ? 'aapke paas hai' : ($mask ? 'kisi aur user ke paas hai' : $owner['username'] . ' ke paas hai'))
                : 'CRM me hai (owner set nahi)'),
        ]);

    /* ================================================================
       FOLLOW-UP reminders (toast ke liye)
       ================================================================ */
    case 'followups':
        if (!function_exists('rp_due_followups')) json_out(['ok' => true, 'items' => [], 'count' => 0]);
        $items = rp_due_followups((int)$me['id'], 8);
        $out = [];
        foreach ($items as $f) {
            $out[] = [
                'client_id' => (int)$f['client_id'],
                'client' => $f['client_name'],
                'when' => date('d M, h:i A', strtotime((string)$f['next_follow_at'])),
                'note' => mb_strimwidth((string)($f['follow_note'] ?: $f['remark']), 0, 70, '…'),
                'url' => url('client', ['id' => (int)$f['client_id']]),
            ];
        }
        json_out(['ok' => true, 'items' => $out, 'count' => count($out)]);

    default:
        json_out(['ok' => false, 'error' => 'Unknown action'], 400);
}

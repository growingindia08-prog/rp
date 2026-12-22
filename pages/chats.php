<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
$canGroups = can('chats.groups');
$groupsOn = chat_groups_enabled();
$allUsers = [];
try {
    // PDF v2.4: Team Leader chat list me sirf apni team
    if (($me['role'] ?? '') === 'Team Leader' && function_exists('rp_view_scope_ids')) {
        $tlIds = rp_view_scope_ids('users.view', $me);
        if ($tlIds) {
            $ph = implode(',', array_fill(0, count($tlIds), '?'));
            $st = db()->prepare("SELECT id, username, role, status FROM users WHERE id IN ({$ph}) ORDER BY status = 'Active' DESC, username ASC");
            $st->execute($tlIds);
            $allUsers = $st->fetchAll();
        } else {
            $allUsers = db()->query("SELECT id, username, role, status FROM users ORDER BY status = 'Active' DESC, username ASC")->fetchAll();
        }
    } else {
        $allUsers = db()->query("SELECT id, username, role, status FROM users ORDER BY status = 'Active' DESC, username ASC")->fetchAll();
    }
} catch (Throwable $e) {}

/* ---------- Group actions (Admin / chats.groups) ---------- */
if (is_post() && in_array(post_str('action'), ['create_group', 'update_group', 'delete_group'], true)) {
    if (!$canGroups || !$groupsOn) {
        flash('error', 'Group chat manage karne ki permission sirf Admin ke paas hai.');
        redirect('chats');
    }
    $action = post_str('action');

    if ($action === 'delete_group') {
        $gid = post_int('group_id');
        if (($gRow = chat_group_find($gid))) {
            $members = []; $reads = [];
            try {
                $st = db()->prepare("SELECT * FROM chat_group_members WHERE group_id = ?"); $st->execute([$gid]); $members = $st->fetchAll();
                $st = db()->prepare("SELECT * FROM chat_group_reads WHERE group_id = ?"); $st->execute([$gid]); $reads = $st->fetchAll();
            } catch (Throwable $e) {}
            rb_push('chat_group', $gid, (string)$gRow['name'], ['group' => $gRow, 'members' => $members, 'reads' => $reads],
                count($members) . ' members');
            db()->prepare("DELETE FROM chat_group_members WHERE group_id = ?")->execute([$gid]);
            db()->prepare("DELETE FROM chat_group_reads WHERE group_id = ?")->execute([$gid]);
            db()->prepare("DELETE FROM chats WHERE group_id = ?")->execute([$gid]);
            db()->prepare("DELETE FROM chat_groups WHERE id = ?")->execute([$gid]);
            audit_log('chat_group_deleted', 'group=' . $gid);
            flash('success', 'Group delete ho gaya (uske messages bhi).');
        }
        redirect('chats');
    }

    $gid  = post_int('group_id');
    $name = mb_substr(post_str('name'), 0, 80);
    $desc = mb_substr(post_str('description'), 0, 190);
    $members = array_map('intval', (array)($_POST['members'] ?? []));
    $members[] = (int)$me['id'];
    if (mb_strlen($name) < 2) {
        flash('error', 'Group ka naam kam se kam 2 characters ka ho.');
        redirect('chats', $gid ? ['group' => $gid] : []);
    }
    $saved = chat_group_save($gid, $name, $desc, $members);
    audit_log($gid ? 'chat_group_updated' : 'chat_group_created', 'group=' . $saved . ' name=' . $name);
    flash('success', $gid ? 'Group update ho gaya.' : 'Group ban gaya — members ko messages dikhne lagenge.');
    redirect('chats', ['group' => $saved]);
}

/* ---------- Fallback send (no-JS) ---------- */
if (is_post() && post_str('action') === 'send_message') {
    $peerId = post_int('user_id');
    $groupId = post_int('group_id');
    $text = trim((string)($_POST['message'] ?? ''));
    if ($groupId > 0 && $text !== '' && mb_strlen($text) <= 2000 && ($canGroups || chat_group_is_member($groupId, (int)$me['id']))) {
        if (chat_group_find($groupId)) {
            db()->prepare("INSERT INTO chats (sender_id, receiver_id, message, is_read, created_at, group_id) VALUES (?,0,?,1,?,?)")
                ->execute([(int)$me['id'], $text, now(), $groupId]);
            chat_group_mark_read($groupId, (int)$me['id']);
        }
        redirect('chats', ['group' => $groupId]);
    }
    if (find_user($peerId) && $peerId !== (int)$me['id'] && $text !== '' && mb_strlen($text) <= 2000) {
        db()->prepare("INSERT INTO chats (sender_id, receiver_id, message, is_read, created_at, group_id) VALUES (?,?,?,0,?,0)")
            ->execute([(int)$me['id'], $peerId, $text, now()]);
    }
    redirect('chats', ['user' => $peerId]);
}

/* ---------- Team list with last message + unread ---------- */
$stmt = db()->prepare("SELECT u.*,
        (SELECT c.message FROM chats c WHERE ((c.sender_id = u.id AND c.receiver_id = ?) OR (c.sender_id = ? AND c.receiver_id = u.id)) AND COALESCE(c.group_id,0) = 0 ORDER BY c.id DESC LIMIT 1) AS last_message,
        (SELECT c.created_at FROM chats c WHERE ((c.sender_id = u.id AND c.receiver_id = ?) OR (c.sender_id = ? AND c.receiver_id = u.id)) AND COALESCE(c.group_id,0) = 0 ORDER BY c.id DESC LIMIT 1) AS last_at,
        (SELECT COUNT(*) FROM chats c WHERE c.sender_id = u.id AND c.receiver_id = ? AND c.is_read = 0 AND COALESCE(c.group_id,0) = 0) AS unread
    FROM users u WHERE u.id <> ?
    ORDER BY (last_at IS NULL) ASC, last_at DESC, u.username ASC");
$convArgs = [(int)$me['id'], (int)$me['id'], (int)$me['id'], (int)$me['id'], (int)$me['id']];
// PDF v2.4: TL ki conversation list me sirf team (direct URL se bhi guard neeche hai)
$tlConvIds = [];
if (($me['role'] ?? '') === 'Team Leader' && function_exists('rp_view_scope_ids')) {
    $tlConvIds = rp_view_scope_ids('users.view', $me);
}
if ($tlConvIds) {
    $stmt = db()->prepare("SELECT u.*,
        (SELECT c.message FROM chats c WHERE ((c.sender_id = u.id AND c.receiver_id = ?) OR (c.sender_id = ? AND c.receiver_id = u.id)) AND COALESCE(c.group_id,0) = 0 ORDER BY c.id DESC LIMIT 1) AS last_message,
        (SELECT c.created_at FROM chats c WHERE ((c.sender_id = u.id AND c.receiver_id = ?) OR (c.sender_id = ? AND c.receiver_id = u.id)) AND COALESCE(c.group_id,0) = 0 ORDER BY c.id DESC LIMIT 1) AS last_at,
        (SELECT COUNT(*) FROM chats c WHERE c.sender_id = u.id AND c.receiver_id = ? AND c.is_read = 0 AND COALESCE(c.group_id,0) = 0) AS unread
        FROM users u WHERE u.id <> ? AND u.id IN (" . implode(',', array_fill(0, count($tlConvIds), '?')) . ")
        ORDER BY (last_at IS NULL) ASC, last_at DESC, u.username ASC");
    $stmt->execute(array_merge($convArgs, [(int)$me['id']], $tlConvIds));
} else {
    $stmt->execute(array_merge($convArgs, [(int)$me['id']]));
}
$conversationUsers = $stmt->fetchAll();

$groups = $groupsOn ? chat_groups_of((int)$me['id'], $canGroups) : [];
$groupView = (int)q('group', 0);
$activeGroup = null;
if ($groupView) {
    $activeGroup = chat_group_find($groupView);
    if (!$activeGroup || (!$canGroups && !chat_group_is_member($groupView, (int)$me['id']))) {
        $activeGroup = null;
        $groupView = 0;
    }
}

$peerId = (int)q('user', '0');
if (!$groupView && !$peerId && $conversationUsers) {
    $peerId = (int)$conversationUsers[0]['id'];
}
$peer = (!$groupView && $peerId) ? find_user($peerId) : null;
if ($peer && ($me['role'] ?? '') === 'Team Leader' && $tlConvIds && !in_array((int)$peer['id'], $tlConvIds, true)) {
    $peer = null; $peerId = 0;   // TL sirf team se chat karega (PDF scope)
}
if (!$groupView && $peerId && (!$peer || $peerId === (int)$me['id'])) {
    $peerId = 0;
    $peer = null;
}
$showPresence = can('users.view');
$onlineIds = $showPresence ? active_user_ids(5) : [];
$totalUnread = unread_count();

$messages = [];
$lastId = 0;
if ($activeGroup) {
    chat_group_mark_read($groupView, (int)$me['id']);
    $stmt = db()->prepare("SELECT * FROM (
            SELECT * FROM chats WHERE group_id = ? ORDER BY id DESC LIMIT 100
        ) t ORDER BY id ASC");
    $stmt->execute([$groupView]);
    $messages = $stmt->fetchAll();
    $lastId = (int)($messages ? end($messages)['id'] : 0);
    $gMembers = chat_group_members($groupView);
} elseif ($peer) {
    db()->prepare("UPDATE chats SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0")
        ->execute([$peerId, (int)$me['id']]);
    $stmt = db()->prepare("SELECT * FROM (
            SELECT * FROM chats WHERE ((sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)) AND COALESCE(group_id,0) = 0
            ORDER BY id DESC LIMIT 100
        ) t ORDER BY id ASC");
    $stmt->execute([(int)$me['id'], $peerId, $peerId, (int)$me['id']]);
    $messages = $stmt->fetchAll();
    $lastId = (int)($messages ? end($messages)['id'] : 0);
}

$pageTitle = 'Chats';
$activePage = 'chats';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Team communication</p>
    <h1>Chats</h1>
    <p class="sub"><?= count($conversationUsers) ?> team members<?= $groupsOn ? ' · ' . count($groups) . ' groups' : '' ?> · <b><?= (int)$totalUnread ?></b> unread messages</p>
  </div>
  <div class="page-actions">
    <?php if ($canGroups && $groupsOn): ?>
      <button class="btn btn-primary" type="button" data-modal-open="groupModal"><?= icon('users', 15) ?> New Group</button>
    <?php endif; ?>
    <?php if ($showPresence): ?><span class="badge green"><?= count($onlineIds) ?> online now</span><?php endif; ?>
  </div>
</div>

<div class="chat-layout" id="chatRoot"
     data-me="<?= (int)$me['id'] ?>"
     data-peer="<?= (int)$peerId ?>"
     data-group="<?= (int)$groupView ?>"
     data-last-id="<?= $lastId ?>"
     data-csrf="<?= e(csrf_token()) ?>">

  <!-- ============ Sidebar ============ -->
  <aside class="chat-side">
    <div class="chat-side-head">
      <div class="row" style="justify-content:space-between">
        <h3>Messages</h3>
        <span class="badge indigo"><?= count($conversationUsers) ?></span>
      </div>
      <div class="chat-search">
        <?= icon('search', 15) ?>
        <input class="input" type="search" id="chatUserSearch" placeholder="Search people / groups…" autocomplete="off">
      </div>
    </div>

    <?php if ($groupsOn && $groups): ?>
      <div class="chat-section-label"><?= icon('users', 12) ?> Groups</div>
      <div class="chat-groups">
        <?php foreach ($groups as $g):
          $gu = chat_group_unread((int)$g['id'], (int)$me['id']);
          $isActive = (int)$g['id'] === $groupView;
        ?>
          <a class="chat-user <?= $isActive ? 'active' : '' ?>" href="<?= e(url('chats', ['group' => $g['id']])) ?>"
             data-name="<?= e(strtolower($g['name'])) ?>">
            <span class="avatar avatar-sm group-avatar"><?= icon('users', 15) ?></span>
            <div class="chat-user-meta">
              <div class="chat-user-name"><?= e($g['name']) ?></div>
              <div class="chat-user-preview"><?= (int)$g['member_count'] ?> members · group</div>
            </div>
            <div class="chat-user-side">
              <?php if ($gu > 0): ?><span class="chat-unread"><?= $gu ?></span><?php endif; ?>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="chat-section-label"><?= icon('user', 12) ?> Direct messages</div>
    <div class="chat-users" id="chatUserList">
      <?php foreach ($conversationUsers as $u):
        $online = in_array((int)$u['id'], $onlineIds, true);
        $isActive = !$groupView && (int)$u['id'] === $peerId;
        $preview = $u['last_message'] ? mb_strimwidth($u['last_message'], 0, 34, '…') : 'Start a conversation';
      ?>
        <a class="chat-user <?= $isActive ? 'active' : '' ?>" href="<?= e(url('chats', ['user' => $u['id']])) ?>"
           data-name="<?= e(strtolower($u['username'] . ' ' . $u['userid'])) ?>">
          <div class="avatar-wrap">
            <?= avatar_html($u, 'avatar-sm') ?>
            <?php if ($showPresence): ?><span class="online-dot <?= $online ? '' : 'off' ?>"></span><?php endif; ?>
          </div>
          <div class="chat-user-meta">
            <div class="chat-user-name"><?= e($u['username']) ?>
              <?php if (!in_array($u['role'], ['Team Member', 'User'], true)): ?><span class="badge" style="font-size:8.5px;padding:1px 5px"><?= e(function_exists('rp_role_short') ? rp_role_short($u['role']) : $u['role']) ?></span><?php endif; ?>
            </div>
            <div class="chat-user-preview"><?= e($preview) ?></div>
          </div>
          <div class="chat-user-side">
            <div class="chat-user-time"><?= e($u['last_at'] ? time_ago($u['last_at']) : '') ?></div>
            <?php if ((int)$u['unread'] > 0): ?><span class="chat-unread"><?= (int)$u['unread'] ?></span><?php endif; ?>
          </div>
        </a>
      <?php endforeach; ?>
      <?php if (!$conversationUsers): ?><p class="text-sm text-muted" style="padding:16px">Koi team member nahi.</p><?php endif; ?>
    </div>
  </aside>

  <!-- ============ Conversation ============ -->
  <section class="chat-main">
    <?php if ($activeGroup): ?>
      <?php
        $memberNames = array_map(fn($u) => $u['username'], $gMembers ?? []);
      ?>
      <div class="chat-main-head">
        <span class="avatar avatar-sm group-avatar"><?= icon('users', 15) ?></span>
        <div style="flex:1;min-width:0">
          <div class="cm-name"><?= e($activeGroup['name']) ?> <span class="badge" style="font-size:9px">Group</span></div>
          <div class="cm-sub"><?= count($gMembers ?? []) ?> members<?= $activeGroup['description'] !== '' ? ' · ' . e($activeGroup['description']) : '' ?></div>
        </div>
        <button class="icon-btn" type="button" data-modal-open="membersModal" title="Members"><?= icon('users', 17) ?></button>
        <?php if ($canGroups): ?>
          <button class="icon-btn" type="button" data-modal-open="editGroupModal" title="Group edit"><?= icon('edit', 16) ?></button>
        <?php endif; ?>
      </div>

      <div class="chat-messages" id="chatMessages" data-can-delete="<?= can('chats.delete') ? 1 : 0 ?>">
        <?php if (!$messages): ?>
          <div class="chat-empty"><div>
            <div class="es-icon" style="margin:0 auto 12px"><?= icon('users', 24) ?></div>
            <h4 style="font-size:14px;margin-bottom:4px"><?= e($activeGroup['name']) ?></h4>
            <p class="text-sm text-muted">Group ka pehla message bhejein.</p>
          </div></div>
        <?php endif; ?>
        <?php $lastDay = null; foreach ($messages as $m):
          $day = date('Y-m-d', strtotime($m['created_at']));
          if ($day !== $lastDay):
            $label = $day === today() ? 'Today' : ($day === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('d M Y', strtotime($day)));
        ?>
          <div class="msg-day"><?= e($label) ?></div>
        <?php $lastDay = $day; endif; ?>
          <div class="msg <?= (int)$m['sender_id'] === (int)$me['id'] ? 'me' : '' ?>" id="msg-<?= (int)$m['id'] ?>">
            <?php if ((int)$m['sender_id'] !== (int)$me['id']) $sender = find_user((int)$m['sender_id']); ?>
            <?php if ((int)$m['sender_id'] !== (int)$me['id'] && $sender): ?>
              <div class="msg-sender"><?= e($sender['username']) ?></div>
            <?php endif; ?>
            <div class="bubble"><?= e($m['message']) ?></div>
            <div class="msg-meta"><?= e(date('h:i A', strtotime($m['created_at']))) ?><?= (int)$m['sender_id'] === (int)$me['id'] ? ' · Sent' : '' ?></div>
            <?php if ((int)$m['sender_id'] === (int)$me['id'] || can('chats.delete')): ?>
            <div class="msg-tools">
              <?php if ((int)$m['sender_id'] === (int)$me['id']): ?><button type="button" class="icon-btn btn-sm chat-edit-btn" data-msg-id="<?= (int)$m['id'] ?>" title="Edit message"><?= icon('edit', 12) ?></button><?php endif; ?>
              <button type="button" class="icon-btn btn-sm chat-del-btn" data-msg-id="<?= (int)$m['id'] ?>" title="Delete message"><?= icon('trash', 12) ?></button>
            </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="chat-compose">
        <form method="post" id="chatForm" autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="send_message">
          <input type="hidden" name="group_id" value="<?= (int)$groupView ?>">
          <textarea class="input" id="chatInput" name="message" rows="1" data-autogrow
                    placeholder="Group ko message likhein…" required maxlength="2000"></textarea>
          <button class="btn btn-primary" type="submit" title="Send"><?= icon('send', 17) ?></button>
        </form>
      </div>

    <?php elseif ($peer): ?>
      <div class="chat-main-head">
        <div class="avatar-wrap">
          <?= avatar_html($peer, 'avatar-sm') ?>
          <?php if ($showPresence): ?><span class="online-dot <?= in_array((int)$peer['id'], $onlineIds, true) ? '' : 'off' ?>"></span><?php endif; ?>
        </div>
        <div style="flex:1;min-width:0">
          <div class="cm-name"><?= e($peer['username']) ?></div>
          <div class="cm-sub" style="<?= $showPresence && in_array((int)$peer['id'], $onlineIds, true) ? '' : 'color:var(--muted-2)' ?>">
            <?php if ($showPresence): ?>
              <span class="dot" style="<?= in_array((int)$peer['id'], $onlineIds, true) ? '' : 'background:var(--muted-2)' ?>"></span>
              <?= in_array((int)$peer['id'], $onlineIds, true) ? 'Online now' : 'Last seen ' . e($peer['last_seen'] ? time_ago($peer['last_seen']) : 'never') ?>
            <?php else: ?>
              <?= e($peer['role']) ?> · Team member
            <?php endif; ?>
          </div>
        </div>
        <?php if ($showPresence): ?>
          <a class="icon-btn" href="<?= e(url('users', ['id' => $peer['id']])) ?>" title="View profile"><?= icon('user', 17) ?></a>
          <a class="icon-btn" href="<?= e(url('attendance', ['user' => $peer['id']])) ?>" title="Attendance"><?= icon('attendance', 17) ?></a>
        <?php endif; ?>
      </div>

      <div class="chat-messages" id="chatMessages" data-can-delete="<?= can('chats.delete') ? 1 : 0 ?>">
        <?php if (!$messages): ?>
          <div class="chat-empty"><div>
            <div class="es-icon" style="margin:0 auto 12px"><?= icon('chat', 24) ?></div>
            <h4 style="font-size:14px;margin-bottom:4px">Say hello to <?= e(explode(' ', $peer['username'])[0]) ?> 👋</h4>
            <p class="text-sm text-muted">Abhi tak koi message nahi. Pehla message bhejein.</p>
          </div></div>
        <?php endif; ?>
        <?php $lastDay = null; foreach ($messages as $m):
          $day = date('Y-m-d', strtotime($m['created_at']));
          if ($day !== $lastDay):
            $label = $day === today() ? 'Today' : ($day === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('d M Y', strtotime($day)));
        ?>
          <div class="msg-day"><?= e($label) ?></div>
        <?php $lastDay = $day; endif; ?>
          <div class="msg <?= (int)$m['sender_id'] === (int)$me['id'] ? 'me' : '' ?>" id="msg-<?= (int)$m['id'] ?>">
            <div class="bubble"><?= e($m['message']) ?></div>
            <div class="msg-meta"><?= e(date('h:i A', strtotime($m['created_at']))) ?><?= (int)$m['sender_id'] === (int)$me['id'] ? ' · Sent' : '' ?></div>
            <?php if ((int)$m['sender_id'] === (int)$me['id'] || can('chats.delete')): ?>
            <div class="msg-tools">
              <?php if ((int)$m['sender_id'] === (int)$me['id']): ?><button type="button" class="icon-btn btn-sm chat-edit-btn" data-msg-id="<?= (int)$m['id'] ?>" title="Edit message"><?= icon('edit', 12) ?></button><?php endif; ?>
              <button type="button" class="icon-btn btn-sm chat-del-btn" data-msg-id="<?= (int)$m['id'] ?>" title="Delete message"><?= icon('trash', 12) ?></button>
            </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="chat-compose">
        <form method="post" id="chatForm" autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="send_message">
          <input type="hidden" name="user_id" value="<?= (int)$peer['id'] ?>">
          <textarea class="input" id="chatInput" name="message" rows="1" data-autogrow
                    placeholder="Type a message… (Enter to send, Shift+Enter for new line)" required maxlength="2000"></textarea>
          <button class="btn btn-primary" type="submit" title="Send"><?= icon('send', 17) ?></button>
        </form>
      </div>
    <?php else: ?>
      <div class="chat-empty">
        <div>
          <div class="es-icon" style="margin:0 auto 12px;width:74px;height:74px"><?= icon('chat', 32) ?></div>
          <h4 style="font-size:16px;margin-bottom:6px">Select a conversation</h4>
          <p class="text-sm text-muted" style="max-width:300px">Left side se team member ya group select karein.</p>
        </div>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php if ($activeGroup): ?>
<!-- Members modal -->
<div class="modal-backdrop" id="membersModal">
  <div class="modal">
    <div class="modal-head">
      <div class="stat-icon"><?= icon('users', 20) ?></div>
      <div><h3><?= e($activeGroup['name']) ?> — members</h3><p><?= count($gMembers ?? []) ?> log is group me hain</p></div>
      <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
    </div>
    <div class="modal-body">
      <div class="stack" style="gap:8px">
        <?php foreach ($gMembers ?? [] as $gm): ?>
          <div class="row" style="gap:9px;align-items:center">
            <?= avatar_html($gm, 'avatar-sm') ?>
            <div style="flex:1">
              <div style="font-weight:600;font-size:13px"><?= e($gm['username']) ?><?= (int)$gm['id'] === (int)$me['id'] ? ' (you)' : '' ?></div>
              <div class="text-xs text-muted"><?= e($gm['role']) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($canGroups): ?>
        <div class="notice mt-2"><?= icon('edit', 14) ?><span>Member add / remove karne ke liye "Group edit" kholen.</span></div>
      <?php endif; ?>
    </div>
    <div class="modal-foot"><button class="btn btn-ghost" type="button" data-modal-close>Close</button></div>
  </div>
</div>

<?php if ($canGroups): ?>
<!-- Edit group modal -->
<div class="modal-backdrop" id="editGroupModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_group">
      <input type="hidden" name="group_id" value="<?= (int)$activeGroup['id'] ?>">
      <div class="modal-head">
        <div class="stat-icon amber"><?= icon('edit', 20) ?></div>
        <div><h3>Edit group</h3><p>Naam, description aur members</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="field"><label class="label">Group name <span class="req">*</span></label>
          <input class="input" name="name" required maxlength="80" value="<?= e($activeGroup['name']) ?>"></div>
        <div class="field mt-2"><label class="label">Description</label>
          <input class="input" name="description" maxlength="190" value="<?= e($activeGroup['description']) ?>"></div>
        <div class="field mt-2"><label class="label">Members</label>
          <div class="audience-grid">
            <?php $memberIds = array_map(fn($u) => (int)$u['id'], $gMembers ?? []); foreach ($allUsers as $u): ?>
              <label class="check-row" style="padding:6px 8px;border:1px solid var(--border);border-radius:9px">
                <input type="checkbox" name="members[]" value="<?= (int)$u['id'] ?>" <?= in_array((int)$u['id'], $memberIds, true) ? 'checked' : '' ?>>
                <span class="check-copy"><strong style="font-weight:600"><?= e($u['username']) ?></strong></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Save group</button>
      </div>
    </form>
    <form method="post" data-confirm="Poora group delete karein? Uske saare messages bhi hat jayenge." data-no-spinner style="padding:0 20px 18px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete_group">
      <input type="hidden" name="group_id" value="<?= (int)$activeGroup['id'] ?>">
      <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 14) ?> Delete group</button>
    </form>
  </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($canGroups && $groupsOn): ?>
<!-- New group modal -->
<div class="modal-backdrop" id="groupModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_group">
      <div class="modal-head">
        <div class="stat-icon"><?= icon('users', 20) ?></div>
        <div><h3>New Group</h3><p>Sirf Admin group bana sakta hai</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="field"><label class="label">Group name <span class="req">*</span></label>
          <input class="input" name="name" required maxlength="80" placeholder="jaise: Sales Team"></div>
        <div class="field mt-2"><label class="label">Description</label>
          <input class="input" name="description" maxlength="190" placeholder="Group ka purpose"></div>
        <div class="field mt-2"><label class="label">Members</label>
          <div class="audience-grid">
            <?php foreach ($allUsers as $u): ?>
              <label class="check-row" style="padding:6px 8px;border:1px solid var(--border);border-radius:9px">
                <input type="checkbox" name="members[]" value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === (int)$me['id'] ? 'checked disabled' : '' ?>>
                <span class="check-copy"><strong style="font-weight:600"><?= e($u['username']) ?></strong></span>
              </label>
            <?php endforeach; ?>
          </div>
          <span class="hint">Aap khud group me rahenge.</span>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Create group</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php
$inlineScript = "
(function(){
  var chatApi = async function(fd) {
    try {
      var token = (document.querySelector('meta[name=csrf-token]') || {}).content || '';
      fd.append('_token', token);
      var baseEl = document.querySelector('[data-base-url]');
      var url = (window.RP_BASE || '/') + 'api.php';
      var r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' });
      return await r.json();
    } catch (e) { return { ok: false, error: 'Network error' }; }
  };
  document.addEventListener('click', async function(ev) {
    var eb = ev.target.closest ? ev.target.closest('.chat-edit-btn') : null;
    var db2 = ev.target.closest ? ev.target.closest('.chat-del-btn') : null;
    if (eb) {
      var wrap = eb.closest('.msg'); var bub = wrap ? wrap.querySelector('.bubble') : null;
      var cur = bub ? bub.textContent : '';
      var nv = prompt('Message edit karein:', cur);
      if (nv === null || nv.trim() === '' || nv === cur) return;
      var fd = new FormData(); fd.append('action', 'chat_edit'); fd.append('id', eb.dataset.msgId); fd.append('message', nv.trim());
      var res = await chatApi(fd);
      if (res.ok) { if (bub) bub.textContent = res.message; }
      else alert(res.error || 'Edit fail ho gaya');
    } else if (db2) {
      if (!confirm('Ye message delete kar dein?')) return;
      var fd2 = new FormData(); fd2.append('action', 'chat_delete'); fd2.append('id', db2.dataset.msgId);
      var res2 = await chatApi(fd2);
      if (res2.ok) { var w2 = document.getElementById('msg-' + db2.dataset.msgId); if (w2) w2.remove(); }
      else alert(res2.error || 'Delete fail ho gaya');
    }
  });
})();
(function(){
  var s = document.getElementById('chatUserSearch');
  if (s) {
    s.addEventListener('input', function(){
      var v = s.value.toLowerCase().trim();
      document.querySelectorAll('.chat-user').forEach(function(el){
        el.style.display = (el.dataset.name || '').indexOf(v) > -1 ? '' : 'none';
      });
    });
  }
})();
";
require __DIR__ . '/../partials/footer.php';
?>

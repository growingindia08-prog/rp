<?php
if (!defined('CRM_APP')) { exit; }
$me = current_user();
$activePage = $activePage ?? 'dashboard';
?>
    </main>
  </div>
</div>

<?php if ($me && $activePage !== 'chats'): ?>
<!-- Chat launcher -->
<button class="chat-fab" id="chatFab" type="button" aria-label="Open chat">
  <?= icon('chat', 22) ?>
  <?php if (($unreadChats ?? 0) > 0): ?><span class="dot-badge"><?= (int)$unreadChats ?></span><?php endif; ?>
</button>

<div class="chat-drawer" id="chatDrawer">
  <div class="chat-drawer-head">
    <div class="avatar avatar-xs" style="background: rgba(255,255,255,.2)"><?= icon('chat', 14) ?></div>
    <div style="flex:1">
      <div style="font-size:13px;font-weight:700">Team Chats</div>
      <div style="font-size:10.5px;color:#dbe0ff"><?= count($chatUsers ?? []) ?> team members</div>
    </div>
    <button class="icon-btn" type="button" data-chat-drawer-close aria-label="Close"><?= icon('x', 16) ?></button>
  </div>
  <div class="chat-drawer-body">
    <?php foreach (($chatUsers ?? []) as $u): ?>
      <?php $online = in_array((int)$u['id'], $activeIds ?? [], true); ?>
      <a class="chat-user" href="<?= e(url('chats', ['user' => $u['id']])) ?>">
        <div class="avatar avatar-sm" style="background: <?= e(avatar_color($u['username'])) ?>"><?= e(initials($u['username'])) ?></div>
        <div class="chat-user-meta">
          <div class="chat-user-name"><?= e($u['username']) ?></div>
          <div class="chat-user-preview"><?= e($u['role']) ?><?php if (is_admin()): ?> · <?= $online ? 'Online' : 'Offline' ?><?php endif; ?></div>
        </div>
        <?php if (is_admin()): ?><span class="att-dot <?= $online ? 'green' : '' ?>" style="<?= $online ? '' : 'background:#cbd5e1' ?>"></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
  <div style="padding:10px 13px;border-top:1px solid var(--border);background:var(--surface-2)">
    <a class="btn btn-soft btn-sm btn-block" href="<?= e(url('chats')) ?>"><?= icon('chat', 14) ?> Open full chat</a>
  </div>
</div>
<?php endif; ?>

<?php if ($me): ?>
<script>
window.RP_NOTIFY = <?= json_encode([
    'enabled' => chat_notify_enabled() && can('chats.use'),
    'sound'   => chat_notify_sound(),
    'popup'   => chat_notify_popup(),
    'desktop' => chat_notify_desktop(),
    'chats'   => can('chats.use'),
    'base'    => base_url() . '/api.php',
    'userId'  => (int)$me['id'],
    'unread'  => (int)unread_count(),
], JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php endif; ?>
<script src="<?= asset('js/app.js') ?>"></script>
<?php if (!empty($me)): ?>
<script>
(function(){
  var b = document.getElementById('markNotifReadBtn');
  if (!b) return;
  b.addEventListener('click', async function(){
    try {
      var fd = new FormData();
      fd.append('_token', (document.querySelector('meta[name=csrf-token]')||{}).content || '');
      fd.append('action', 'mark_notif_read');
      await fetch('<?= e(base_url()) ?>/api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
      location.reload();
    } catch (e) {}
  });
})();
</script>
<?php endif; ?>
<?php if (!empty($inlineScript)): ?>
<script><?= $inlineScript ?></script>
<?php endif; ?>
</body>
</html>

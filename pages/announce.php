<?php
/**
 * Announcements — Admin / HR / Manager ka message poore office ko
 */
if (!defined('CRM_APP')) { exit; }
if (setting('rp_announce_enabled', '1') !== '1') {
    flash('error', 'Announcements module abhi Settings se band hai.');
    redirect('dashboard');
}
$me = current_user();
$canPost = can('announce.post');   // v2.4: Admin/Manager/Technical/HR hi bhej sakte hain

if (is_post() && post_str('action') === 'add_announcement') {
    if (!$canPost) deny_access('Announcement sirf Admin / Manager / Technical / HR de sakte hain.');
    $title = mb_substr(trim(post_str('title')), 0, 190);
    $body  = mb_substr(post_str('body'), 0, 5000);
    $aud   = post_str('audience') === 'team' ? 'team' : 'all';
    $teamId = post_int('team_id');
    $pinned = post_str('pinned') === '1' ? 1 : 0;

    if (mb_strlen($title) < 3) { flash('error', 'Title kam se kam 3 characters ka ho.'); redirect('announce'); }
    if (mb_strlen($body) < 3)  { flash('error', 'Message likhein.'); redirect('announce'); }

    db()->prepare("INSERT INTO announcements (title, body, audience, team_id, created_by, pinned, created_at) VALUES (?,?,?,?,?,?,?)")
        ->execute([$title, $body, $aud, $aud === 'team' ? $teamId : 0, (int)$me['id'], $pinned, now()]);
    audit_log('announcement_created', 'title=' . $title);
    rp_activity('announcement_created', 'announcement', (int)db()->lastInsertId(), $title);
    flash('success', 'Announcement sabko chala gaya.');
    redirect('announce');
}

if (is_post() && post_str('action') === 'delete_announcement') {
    $id = post_int('id');
    $st = db()->prepare("SELECT created_by FROM announcements WHERE id = ? LIMIT 1");
    $st->execute([$id]);
    $annRow = $st->fetch();
    // Sirf announcement banane wala ya asli Admin delete kar sakta hai
    if (!$annRow || ((int)$annRow['created_by'] !== (int)$me['id'] && !rp_is_super_admin())) {
        deny_access('Ye announcement sirf banane wala ya Admin delete kar sakta hai.');
    }
    db()->prepare("DELETE FROM announcements WHERE id = ?")->execute([$id]);
    audit_log('announcement_deleted', 'id=' . $id);
    flash('success', 'Announcement delete ho gaya.');
    redirect('announce');
}

$myTeamId = 0;
try {
    $stmt = db()->prepare("SELECT team_id FROM users WHERE id = ?"); $stmt->execute([(int)$me['id']]);
    $myTeamId = (int)($stmt->fetchColumn() ?: 0);
} catch (Throwable $e) {}

try {
    $stmt = db()->prepare("SELECT a.*, u.username AS by_name,
            CASE WHEN a.audience = 'team' THEN (SELECT team_name FROM teams WHERE id = a.team_id) ELSE NULL END AS team_name
        FROM announcements a LEFT JOIN users u ON u.id = a.created_by
        WHERE a.audience = 'all' OR a.team_id = ? OR a.audience = 'all'
        ORDER BY a.pinned DESC, a.id DESC LIMIT 60");
    $stmt->execute([$myTeamId]);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) { $rows = []; }

$teams = rp_teams_all();

$pageTitle = 'Announcements';
$activePage = 'announce';
require __DIR__ . '/../partials/header.php';
?>

<div class="page-head">
  <div>
    <p class="eyebrow">Office noticeboard</p>
    <h1>Announcements</h1>
    <p class="sub">Nayi policy, holiday, target ya important update — sabko ek jagah</p>
  </div>
  <?php if ($canPost): ?>
  <div class="page-actions">
    <button class="btn btn-primary" type="button" onclick="rpModal.open('annModal')"><?= icon('plus', 16) ?> New Announcement</button>
  </div>
  <?php endif; ?>
</div>

<div class="stack" style="gap:14px">
<?php if (!$rows): ?>
  <div class="card"><div class="card-body" style="text-align:center;padding:44px">
    <div style="font-size:34px">📢</div>
    <h3 style="margin:8px 0 4px">Koi announcement nahi</h3>
    <p class="text-sm text-muted"><?= $canPost ? 'Pehla notice "New Announcement" se daalein.' : 'Admin jab notice daalega yahan dikhega.' ?></p>
  </div></div>
<?php endif; ?>

<?php foreach ($rows as $a): ?>
  <div class="card" <?= $a['pinned'] ? 'style="border-left:4px solid var(--primary-600)"' : '' ?>>
    <div class="card-head">
      <div>
        <div class="card-title">
          <?php if ($a['pinned']): ?><span class="badge amber" style="margin-right:6px">📌 Pinned</span><?php endif; ?>
          <?= e($a['title']) ?>
        </div>
        <div class="card-sub">
          <?= e($a['by_name'] ?: 'Admin') ?> · <?= e(date('d M Y, h:i A', strtotime((string)$a['created_at']))) ?>
          · <?= $a['audience'] === 'team' ? 'Team: ' . e($a['team_name'] ?: '—') : 'Poora office' ?>
        </div>
      </div>
      <?php if ((int)$a['created_by'] === (int)$me['id'] || rp_is_super_admin()): ?>
      <form method="post" data-confirm="Announcement delete karein?" data-no-spinner>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_announcement">
        <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
        <button class="icon-btn" type="submit" style="color:var(--red)"><?= icon('trash', 15) ?></button>
      </form>
      <?php endif; ?>
    </div>
    <div class="card-body">
      <div class="text-sm" style="white-space:pre-line;line-height:1.7"><?= e($a['body']) ?></div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<?php if ($canPost): ?>
<div class="modal-backdrop" id="annModal">
  <div class="modal">
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_announcement">
      <div class="modal-head">
        <div class="stat-icon amber"><?= icon('bell', 20) ?></div>
        <div><h3>New Announcement</h3><p>Poora office ya ek team ko</p></div>
        <button class="icon-btn" type="button" data-modal-close><?= icon('x', 18) ?></button>
      </div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="field full">
            <label class="label">Title <span class="req">*</span></label>
            <input class="input" name="title" required maxlength="190" placeholder="e.g. Diwali holiday 20 Nov">
          </div>
          <div class="field full">
            <label class="label">Message <span class="req">*</span></label>
            <textarea class="textarea" name="body" rows="5" required maxlength="5000" placeholder="Poora message…"></textarea>
          </div>
          <div class="field">
            <label class="label">Kisko</label>
            <select class="select" name="audience">
              <option value="all">Poora office</option>
              <option value="team">Ek team</option>
            </select>
          </div>
          <div class="field">
            <label class="label">Team (agar chuni ho)</label>
            <select class="select" name="team_id">
              <option value="0">—</option>
              <?php foreach ($teams as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= e($t['team_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field full">
            <label class="check-row"><input type="checkbox" name="pinned" value="1"> <span class="check-copy"><strong>Pin karein</strong><span>Sabse upar chipka rahe</span></span></label>
          </div>
        </div>
      </div>
      <div class="modal-foot">
        <button class="btn btn-ghost" type="button" data-modal-close>Cancel</button>
        <button class="btn btn-primary" type="submit"><?= icon('send', 16) ?> Publish</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../partials/footer.php'; ?>

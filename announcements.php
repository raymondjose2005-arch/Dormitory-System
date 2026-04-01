<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Announcements';
$activePage = 'announcements';

$pdo = db();

$errors = [];

if (is_post()) {
    csrf_verify();

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));

        if ($title === '') {
            $errors[] = 'Title is required.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare('INSERT INTO announcements (title, body) VALUES (?, ?)');
            $stmt->execute([$title, $body ?: null]);
            audit_log('announcement.create', "Announcement created: {$title}");
            flash_set('success', 'Announcement added.');
            redirect('announcements.php');
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('DELETE FROM announcements WHERE id=?');
            $stmt->execute([$id]);
            audit_log('announcement.delete', "Announcement deleted (#{$id})");
            flash_set('success', 'Announcement deleted.');
            redirect('announcements.php');
        }
    }
}

$announcements = $pdo->query('SELECT id, title, body, created_at FROM announcements ORDER BY created_at DESC LIMIT 50')->fetchAll();

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1>Announcements</h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Post important updates for residents.
    </div>
  </div>
</div>

<?php if ($errors) : ?>
<div class="alert alert-danger">
  <strong>Please fix the following:</strong>
  <ul style="margin: 8px 0 0; padding-left: 18px">
    <?php foreach ($errors as $err) : ?>
    <li><?= h($err) ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="grid">
  <section class="card col-6" aria-label="Create announcement">
    <div class="card-head">
      <h2>New announcement</h2>
    </div>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create" />

      <div class="field">
        <label for="title">Title</label>
        <input id="title" name="title" type="text" required />
      </div>
      <div class="field">
        <label for="body">Body</label>
        <textarea id="body" name="body"></textarea>
      </div>

      <div class="actions">
        <button class="btn primary" type="submit">Post</button>
      </div>
    </form>
  </section>

  <section class="card col-6" aria-label="Announcements list">
    <div class="card-head">
      <h2>Recent announcements</h2>
    </div>

    <?php if (!$announcements) : ?>
    <div class="muted">No announcements yet.</div>
    <?php else : ?>
    <ul style="list-style: none; padding: 0; margin: 0; display: grid; gap: 10px">
      <?php foreach ($announcements as $a) : ?>
      <li style="padding: 10px; border-radius: 14px; border: 1px solid var(--border); background: var(--surface-2)">
        <div style="display: flex; justify-content: space-between; gap: 10px; align-items: flex-start">
          <div style="min-width: 0">
            <div style="font-weight: 800; font-size: 13px"><?= h((string)$a['title']) ?></div>
            <div class="muted" style="font-size: 12px; margin-top: 4px">
              <?= h((string)$a['created_at']) ?>
            </div>
            <?php if ((string)($a['body'] ?? '') !== '') : ?>
            <div style="font-size: 13px; margin-top: 8px; color: var(--muted)">
              <?= h((string)$a['body']) ?>
            </div>
            <?php endif; ?>
          </div>
          <form method="post" onsubmit="return confirm('Delete this announcement?')" style="flex: 0 0 auto">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete" />
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>" />
            <button class="btn danger" type="submit">Delete</button>
          </form>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>


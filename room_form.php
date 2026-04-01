<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Room';
$activePage = 'rooms';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$editing = $id > 0;

$room = [
    'room_code' => '',
    'building' => '',
    'floor' => '',
    'capacity' => 1,
    'monthly_rate' => 0,
    'status' => 'active',
];

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM rooms WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $dbRoom = $stmt->fetch();
    if (!$dbRoom) {
        flash_set('danger', 'Room not found.');
        redirect('rooms.php');
    }
    $room = array_merge($room, $dbRoom);
    $pageTitle = 'Edit room';
} else {
    $pageTitle = 'Add room';
}

$errors = [];

if (is_post()) {
    csrf_verify();

    $room['room_code'] = trim((string)($_POST['room_code'] ?? ''));
    $room['building'] = trim((string)($_POST['building'] ?? ''));
    $room['floor'] = trim((string)($_POST['floor'] ?? ''));
    $room['capacity'] = (int)($_POST['capacity'] ?? 1);
    $room['monthly_rate'] = (float)($_POST['monthly_rate'] ?? 0);
    $room['status'] = (string)($_POST['status'] ?? 'active');

    if ($room['room_code'] === '') {
        $errors[] = 'Room code is required.';
    }
    if ($room['capacity'] <= 0) {
        $errors[] = 'Capacity must be at least 1.';
    }
    if (!in_array($room['status'], ['active', 'inactive'], true)) {
        $errors[] = 'Invalid status.';
    }

    if ($editing) {
        $occStmt = $pdo->prepare("SELECT COUNT(*) AS c FROM residents WHERE status='active' AND room_id=?");
        $occStmt->execute([$id]);
        $occ = (int)$occStmt->fetch()['c'];
        if ($room['capacity'] < $occ) {
            $errors[] = "Capacity cannot be lower than current occupants ({$occ}).";
        }
    }

    if (!$errors) {
        try {
            if ($editing) {
                $stmt = $pdo->prepare(
                    "UPDATE rooms SET room_code=?, building=?, floor=?, capacity=?, monthly_rate=?, status=? WHERE id=?"
                );
                $stmt->execute([
                    $room['room_code'],
                    $room['building'] ?: null,
                    $room['floor'] ?: null,
                    $room['capacity'],
                    $room['monthly_rate'],
                    $room['status'],
                    $id,
                ]);
                audit_log('room.update', "Updated room {$room['room_code']}");
                flash_set('success', 'Room updated.');
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO rooms (room_code, building, floor, capacity, monthly_rate, status)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $room['room_code'],
                    $room['building'] ?: null,
                    $room['floor'] ?: null,
                    $room['capacity'],
                    $room['monthly_rate'],
                    $room['status'],
                ]);
                audit_log('room.create', "Added room {$room['room_code']}");
                flash_set('success', 'Room added.');
            }

            redirect('rooms.php');
        } catch (Throwable $e) {
            $errors[] = 'Save failed: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1><?= h($editing ? 'Edit room' : 'Add room') ?></h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Configure room details and capacity.
    </div>
  </div>
  <div class="toolbar">
    <a class="btn" href="rooms.php">Back</a>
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

<div class="card">
  <div class="card-head">
    <h2>Room information</h2>
  </div>

  <form method="post" class="form">
    <?= csrf_field() ?>

    <div class="field">
      <label for="room_code">Room code</label>
      <input id="room_code" name="room_code" type="text" required value="<?= h((string)$room['room_code']) ?>" />
    </div>

    <div class="field">
      <label for="building">Building</label>
      <input id="building" name="building" type="text" value="<?= h((string)$room['building']) ?>" />
    </div>

    <div class="field">
      <label for="floor">Floor</label>
      <input id="floor" name="floor" type="text" value="<?= h((string)$room['floor']) ?>" />
    </div>

    <div class="field">
      <label for="capacity">Capacity</label>
      <input id="capacity" name="capacity" type="number" min="1" value="<?= h((string)$room['capacity']) ?>" />
    </div>

    <div class="field">
      <label for="monthly_rate">Monthly rate</label>
      <input id="monthly_rate" name="monthly_rate" type="number" step="0.01" min="0" value="<?= h((string)$room['monthly_rate']) ?>" />
    </div>

    <div class="field">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="active" <?= (string)$room['status'] === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="inactive" <?= (string)$room['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
      </select>
    </div>

    <div class="actions">
      <button class="btn primary" type="submit"><?= h($editing ? 'Save changes' : 'Create room') ?></button>
      <a class="btn" href="rooms.php">Cancel</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>


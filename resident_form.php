<?php
declare(strict_types=1);

require __DIR__ . '/includes/init.php';

require_db_ready();
require_login();

$pageTitle = 'Resident';
$activePage = 'residents';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$editing = $id > 0;

$resident = [
    'resident_code' => '',
    'first_name' => '',
    'last_name' => '',
    'gender' => '',
    'phone' => '',
    'email' => '',
    'address' => '',
    'guardian_name' => '',
    'guardian_phone' => '',
    'room_id' => null,
    'status' => 'active',
];

if ($editing) {
    $stmt = $pdo->prepare('SELECT * FROM residents WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $dbResident = $stmt->fetch();
    if (!$dbResident) {
        flash_set('danger', 'Resident not found.');
        redirect('residents.php');
    }
    $resident = array_merge($resident, $dbResident);
    $pageTitle = 'Edit resident';
} else {
    $pageTitle = 'Add resident';
}

$errors = [];

function room_options(PDO $pdo, int $currentResidentId, ?int $currentRoomId): array
{
    $stmt = $pdo->prepare(
        "SELECT rm.id, rm.room_code, rm.capacity,
                COUNT(r.id) AS occupants
         FROM rooms rm
         LEFT JOIN residents r
           ON r.room_id = rm.id
          AND r.status='active'
          AND r.id <> ?
         WHERE rm.status='active'
         GROUP BY rm.id, rm.room_code, rm.capacity
         ORDER BY rm.room_code"
    );
    $stmt->execute([$currentResidentId]);
    $rooms = $stmt->fetchAll();

    $out = [];
    foreach ($rooms as $room) {
        $rid = (int)$room['id'];
        $cap = (int)$room['capacity'];
        $occ = (int)$room['occupants'];
        $available = $occ < $cap;
        if ($available || ($currentRoomId !== null && $rid === (int)$currentRoomId)) {
            $out[] = [
                'id' => $rid,
                'label' => (string)$room['room_code'] . " ({$occ}/{$cap})",
                'available' => $available,
            ];
        }
    }
    return $out;
}

$rooms = room_options($pdo, $editing ? $id : 0, $resident['room_id'] !== null ? (int)$resident['room_id'] : null);

if (is_post()) {
    csrf_verify();

    $resident['resident_code'] = trim((string)($_POST['resident_code'] ?? ''));
    $resident['first_name'] = trim((string)($_POST['first_name'] ?? ''));
    $resident['last_name'] = trim((string)($_POST['last_name'] ?? ''));
    $resident['gender'] = trim((string)($_POST['gender'] ?? ''));
    $resident['phone'] = trim((string)($_POST['phone'] ?? ''));
    $resident['email'] = trim((string)($_POST['email'] ?? ''));
    $resident['address'] = trim((string)($_POST['address'] ?? ''));
    $resident['guardian_name'] = trim((string)($_POST['guardian_name'] ?? ''));
    $resident['guardian_phone'] = trim((string)($_POST['guardian_phone'] ?? ''));
    $resident['status'] = (string)($_POST['status'] ?? 'active');

    $roomIdRaw = (string)($_POST['room_id'] ?? '');
    $resident['room_id'] = $roomIdRaw === '' ? null : (int)$roomIdRaw;

    if ($resident['resident_code'] === '') {
        $errors[] = 'Resident code is required.';
    }
    if ($resident['first_name'] === '' || $resident['last_name'] === '') {
        $errors[] = 'First name and last name are required.';
    }
    if ($resident['email'] !== '' && !filter_var($resident['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email address.';
    }
    if (!in_array($resident['status'], ['active', 'inactive'], true)) {
        $errors[] = 'Invalid status.';
    }

    if ($resident['room_id'] !== null) {
        $allowedRoomIds = array_map(fn ($r) => (int)$r['id'], $rooms);
        if (!in_array((int)$resident['room_id'], $allowedRoomIds, true)) {
            $errors[] = 'Selected room is full or unavailable.';
        }
    }

    if (!$errors) {
        try {
            if ($editing) {
                $stmt = $pdo->prepare(
                    "UPDATE residents
                     SET resident_code=?, first_name=?, last_name=?, gender=?, phone=?, email=?, address=?,
                         guardian_name=?, guardian_phone=?, room_id=?, status=?
                     WHERE id=?"
                );
                $stmt->execute([
                    $resident['resident_code'],
                    $resident['first_name'],
                    $resident['last_name'],
                    $resident['gender'] ?: null,
                    $resident['phone'] ?: null,
                    $resident['email'] ?: null,
                    $resident['address'] ?: null,
                    $resident['guardian_name'] ?: null,
                    $resident['guardian_phone'] ?: null,
                    $resident['room_id'],
                    $resident['status'],
                    $id,
                ]);
                audit_log('resident.update', "Updated resident {$resident['resident_code']} ({$resident['last_name']}, {$resident['first_name']})");
                flash_set('success', 'Resident updated.');
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO residents
                     (resident_code, first_name, last_name, gender, phone, email, address, guardian_name, guardian_phone, room_id, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    $resident['resident_code'],
                    $resident['first_name'],
                    $resident['last_name'],
                    $resident['gender'] ?: null,
                    $resident['phone'] ?: null,
                    $resident['email'] ?: null,
                    $resident['address'] ?: null,
                    $resident['guardian_name'] ?: null,
                    $resident['guardian_phone'] ?: null,
                    $resident['room_id'],
                    $resident['status'],
                ]);
                audit_log('resident.create', "Added resident {$resident['resident_code']} ({$resident['last_name']}, {$resident['first_name']})");
                flash_set('success', 'Resident added.');
            }

            redirect('residents.php');
        } catch (Throwable $e) {
            $errors[] = 'Save failed: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/layout_top.php';
?>

<div class="page-head">
  <div>
    <h1><?= h($editing ? 'Edit resident' : 'Add resident') ?></h1>
    <div class="muted" style="font-size: 13px; margin-top: 4px">
      Fill in the resident details then save.
    </div>
  </div>
  <div class="toolbar">
    <a class="btn" href="residents.php">Back</a>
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
    <h2>Resident information</h2>
  </div>

  <form method="post" class="form">
    <?= csrf_field() ?>

    <div class="field">
      <label for="resident_code">Resident code (e.g., Student No.)</label>
      <input id="resident_code" name="resident_code" type="text" required value="<?= h((string)$resident['resident_code']) ?>" />
    </div>

    <div class="field">
      <label for="first_name">First name</label>
      <input id="first_name" name="first_name" type="text" required value="<?= h((string)$resident['first_name']) ?>" />
    </div>

    <div class="field">
      <label for="last_name">Last name</label>
      <input id="last_name" name="last_name" type="text" required value="<?= h((string)$resident['last_name']) ?>" />
    </div>

    <div class="field">
      <label for="gender">Gender</label>
      <select id="gender" name="gender">
        <option value="">—</option>
        <option value="Male" <?= (string)$resident['gender'] === 'Male' ? 'selected' : '' ?>>Male</option>
        <option value="Female" <?= (string)$resident['gender'] === 'Female' ? 'selected' : '' ?>>Female</option>
        <option value="Other" <?= (string)$resident['gender'] === 'Other' ? 'selected' : '' ?>>Other</option>
      </select>
    </div>

    <div class="field">
      <label for="room_id">Room (optional)</label>
      <select id="room_id" name="room_id">
        <option value="">— Unassigned —</option>
        <?php foreach ($rooms as $room) : ?>
        <option value="<?= (int)$room['id'] ?>" <?= (int)($resident['room_id'] ?? 0) === (int)$room['id'] ? 'selected' : '' ?>>
          <?= h((string)$room['label']) ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="phone">Phone</label>
      <input id="phone" name="phone" type="text" value="<?= h((string)$resident['phone']) ?>" />
    </div>

    <div class="field">
      <label for="email">Email</label>
      <input id="email" name="email" type="email" value="<?= h((string)$resident['email']) ?>" />
    </div>

    <div class="field">
      <label for="address">Address</label>
      <textarea id="address" name="address"><?= h((string)$resident['address']) ?></textarea>
    </div>

    <div class="field">
      <label for="guardian_name">Guardian name</label>
      <input id="guardian_name" name="guardian_name" type="text" value="<?= h((string)$resident['guardian_name']) ?>" />
    </div>

    <div class="field">
      <label for="guardian_phone">Guardian phone</label>
      <input id="guardian_phone" name="guardian_phone" type="text" value="<?= h((string)$resident['guardian_phone']) ?>" />
    </div>

    <div class="field">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="active" <?= (string)$resident['status'] === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="inactive" <?= (string)$resident['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
      </select>
    </div>

    <div class="actions">
      <button class="btn primary" type="submit"><?= h($editing ? 'Save changes' : 'Create resident') ?></button>
      <a class="btn" href="residents.php">Cancel</a>
    </div>
  </form>
</div>

<?php include __DIR__ . '/includes/layout_bottom.php'; ?>


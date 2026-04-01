<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
$db = $config['db'] ?? [];

$host = $db['host'] ?? '127.0.0.1';
$port = (int)($db['port'] ?? 3306);
$name = $db['name'] ?? 'dms';
$user = (string)($db['user'] ?? 'root');
$pass = (string)($db['pass'] ?? '');
$charset = $db['charset'] ?? 'utf8mb4';
$collation = 'utf8mb4_unicode_ci';

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function connect_server(string $host, int $port, string $charset, string $user, string $pass): PDO
{
    $dsn = "mysql:host={$host};port={$port};charset={$charset}";
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function connect_db(string $host, int $port, string $dbName, string $charset, string $user, string $pass): PDO
{
    $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset={$charset}";
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

$steps = [];
$errors = [];

try {
    $pdoServer = connect_server($host, $port, $charset, $user, $pass);
    $pdoServer->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET {$charset} COLLATE {$collation}");
    $steps[] = "Database `{$name}` ready.";

    $pdo = connect_db($host, $port, $name, $charset, $user, $pass);

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            full_name VARCHAR(120) NOT NULL,
            role VARCHAR(30) NOT NULL DEFAULT 'admin',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS rooms (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            room_code VARCHAR(20) NOT NULL UNIQUE,
            building VARCHAR(60) NULL,
            floor VARCHAR(20) NULL,
            capacity INT UNSIGNED NOT NULL DEFAULT 1,
            monthly_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS residents (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            resident_code VARCHAR(50) NOT NULL UNIQUE,
            first_name VARCHAR(80) NOT NULL,
            last_name VARCHAR(80) NOT NULL,
            gender VARCHAR(20) NULL,
            phone VARCHAR(30) NULL,
            email VARCHAR(120) NULL,
            address VARCHAR(255) NULL,
            guardian_name VARCHAR(120) NULL,
            guardian_phone VARCHAR(30) NULL,
            room_id INT UNSIGNED NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_residents_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            resident_id INT UNSIGNED NOT NULL,
            due_date DATE NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            paid_at DATETIME NULL,
            method VARCHAR(30) NULL,
            notes VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_payments_due (due_date),
            INDEX idx_payments_status (status),
            CONSTRAINT fk_payments_resident FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS tickets (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ticket_no VARCHAR(30) NOT NULL UNIQUE,
            resident_id INT UNSIGNED NULL,
            room_id INT UNSIGNED NULL,
            title VARCHAR(120) NOT NULL,
            description TEXT NULL,
            priority VARCHAR(20) NOT NULL DEFAULT 'Medium',
            status VARCHAR(30) NOT NULL DEFAULT 'Open',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_tickets_status (status),
            INDEX idx_tickets_priority (priority),
            CONSTRAINT fk_tickets_resident FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE SET NULL,
            CONSTRAINT fk_tickets_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS announcements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(160) NOT NULL,
            body TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            action VARCHAR(60) NOT NULL,
            message VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_audit_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}"
    );

    $steps[] = 'Tables ready.';

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute(['admin']);
    $admin = $stmt->fetch();

    if (!$admin) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $insert = $pdo->prepare('INSERT INTO users (username, password_hash, full_name, role) VALUES (?, ?, ?, ?)');
        $insert->execute(['admin', $hash, 'Administrator', 'admin']);
        $steps[] = 'Admin user created (username: admin / password: admin123).';
    } else {
        $steps[] = 'Admin user already exists.';
    }

    $countRooms = (int)$pdo->query('SELECT COUNT(*) AS c FROM rooms')->fetch()['c'];
    if ($countRooms === 0) {
        $pdo->prepare('INSERT INTO rooms (room_code, building, floor, capacity, monthly_rate) VALUES (?, ?, ?, ?, ?)')
            ->execute(['A-101', 'A', '1', 4, 3500]);
        $pdo->prepare('INSERT INTO rooms (room_code, building, floor, capacity, monthly_rate) VALUES (?, ?, ?, ?, ?)')
            ->execute(['A-102', 'A', '1', 4, 3500]);
        $pdo->prepare('INSERT INTO rooms (room_code, building, floor, capacity, monthly_rate) VALUES (?, ?, ?, ?, ?)')
            ->execute(['B-201', 'B', '2', 6, 3200]);
        $steps[] = 'Sample rooms inserted.';
    }

    $countAnn = (int)$pdo->query('SELECT COUNT(*) AS c FROM announcements')->fetch()['c'];
    if ($countAnn === 0) {
        $pdo->prepare('INSERT INTO announcements (title, body) VALUES (?, ?)')->execute([
            'Welcome to the Dormitory Management System',
            'You can now manage residents, rooms, payments, and maintenance tickets.',
        ]);
        $steps[] = 'Sample announcement inserted.';
    }
} catch (Throwable $e) {
    $errors[] = $e->getMessage();
}
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>DMS Setup</title>
    <style>
      body {
        font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif;
        margin: 24px;
      }
      .box {
        max-width: 860px;
        border: 1px solid #ddd;
        border-radius: 14px;
        padding: 16px;
      }
      code {
        background: #f6f6f6;
        padding: 2px 6px;
        border-radius: 8px;
      }
      .ok {
        color: #0a7a2f;
        font-weight: 700;
      }
      .err {
        color: #b42318;
        font-weight: 700;
      }
      ul {
        margin: 10px 0 0;
      }
    </style>
  </head>
  <body>
    <div class="box">
      <h2>DMS Setup</h2>
      <p>
        DB Host: <code><?= h($host) ?>:<?= h((string)$port) ?></code> • DB Name:
        <code><?= h($name) ?></code>
      </p>

      <?php if ($errors) : ?>
      <p class="err">Setup failed.</p>
      <ul>
        <?php foreach ($errors as $err) : ?>
        <li><code><?= h($err) ?></code></li>
        <?php endforeach; ?>
      </ul>
      <p>
        Check your MySQL credentials in <code>config.php</code> and make sure
        MySQL is running in XAMPP.
      </p>
      <?php else : ?>
      <p class="ok">Setup complete.</p>
      <ul>
        <?php foreach ($steps as $s) : ?>
        <li><?= h($s) ?></li>
        <?php endforeach; ?>
      </ul>
      <p><a href="login.php">Go to login</a></p>
      <p style="margin-top: 12px">
        After setup, you can delete <code>setup.php</code> for safety.
      </p>
      <?php endif; ?>
    </div>
  </body>
</html>


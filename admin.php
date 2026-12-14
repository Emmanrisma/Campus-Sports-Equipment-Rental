<?php
// admin.php — admin only: manage equipment (with pictures).
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

$msg = '';

function save_image($f) {
    if (!isset($f) || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024) {
        return null;
    }
    $info = getimagesize($f['tmp_name']);
    if (!$info) {
        return null;
    }
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $ext = $types[$info[2]] ?? null;
    if (!$ext) {
        return null;
    }
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    return move_uploaded_file($f['tmp_name'], $dir . '/' . $name) ? $name : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add'])) {
        $name = trim($_POST['name'] ?? '');
        $cat  = trim($_POST['category'] ?? '');
        $qty  = max(0, (int)($_POST['quantity'] ?? 0));
        $img  = save_image($_FILES['image'] ?? null);
        if ($name !== '' && $cat !== '') {
            $stmt = $conn->prepare('INSERT INTO equipment (name, category, quantity, image) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('ssis', $name, $cat, $qty, $img);
            $stmt->execute();
            $msg = 'Equipment added.' . ($img ? '' : ' (No picture saved. Use JPG, PNG or WEBP under 2 MB.)');
        }
    } elseif (isset($_POST['update_stock'])) {
        $eid = (int)($_POST['equipment_id'] ?? 0);
        $qty = max(0, (int)($_POST['quantity'] ?? 0));
        $stmt = $conn->prepare('UPDATE equipment SET quantity = ? WHERE equipment_id = ?');
        $stmt->bind_param('ii', $qty, $eid);
        $stmt->execute();
        $msg = 'Stock updated.';
    }
}

$items = $conn->query('SELECT equipment_id, name, category, quantity, image FROM equipment ORDER BY category, name');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Panel — Campus Sports Equipment Rental</title>
<style>
  :root {
    --navy: #14284b;
    --navy-dark: #0d1c36;
    --gold: #b8892b;
    --paper: #f4f5f7;
    --white: #ffffff;
    --ink: #1c2433;
    --muted: #5d6677;
    --line: #d9dde3;
    --ok: #1d6b3f;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    font-family: 'Segoe UI', Arial, sans-serif;
    background: var(--paper);
    color: var(--ink);
    line-height: 1.5;
  }
  h1, h2 { font-family: Georgia, 'Times New Roman', serif; font-weight: 700; }

  /* Header */
  .topbar { background: var(--navy); border-bottom: 4px solid var(--gold); color: #fff; }
  .topbar .inner {
    max-width: 1180px;
    margin: 0 auto;
    padding: 14px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
  }
  .brand { font-family: Georgia, serif; font-size: 20px; font-weight: 700; margin: 0; }
  .brand small {
    display: block;
    font-family: 'Segoe UI', Arial, sans-serif;
    font-size: 12px;
    font-weight: 400;
    color: #c9d2e3;
  }
  .nav { display: flex; gap: 4px; }
  .nav a {
    color: #fff;
    text-decoration: none;
    font-size: 14px;
    padding: 8px 14px;
    border-radius: 3px;
  }
  .nav a:hover { background: rgba(255,255,255,0.12); }
  .nav a.logout { border: 1px solid rgba(255,255,255,0.45); }

  /* Page */
  .page { max-width: 1180px; margin: 0 auto; padding: 28px 20px 48px; }
  .page-title { margin: 0; font-size: 24px; color: var(--navy); }
  .page-sub { margin: 2px 0 0; color: var(--muted); font-size: 14px; }
  .msg {
    background: #eaf5ee;
    border: 1px solid #b9dcc6;
    border-left: 4px solid var(--ok);
    color: var(--ok);
    padding: 12px 16px;
    margin-top: 16px;
    font-size: 14px;
  }
  h2.section {
    font-size: 19px;
    color: var(--navy);
    margin: 32px 0 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--line);
  }

  /* Add form */
  .form-card {
    background: var(--white);
    border: 1px solid var(--line);
    border-top: 4px solid var(--gold);
    border-radius: 4px;
    padding: 18px;
  }
  .form-card form { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
  input[type="text"], input[type="number"] {
    padding: 9px 12px;
    border: 1px solid var(--line);
    border-radius: 3px;
    font-size: 14px;
    font-family: inherit;
    color: var(--ink);
    background: #fff;
    flex: 1 1 160px;
    min-width: 0;
  }
  input[type="file"] { font-size: 13px; color: var(--muted); flex: 1 1 220px; }
  input:focus-visible { outline: 3px solid var(--gold); outline-offset: 1px; }

  button {
    padding: 9px 22px;
    border-radius: 3px;
    border: 1px solid var(--navy);
    background: var(--navy);
    color: #fff;
    font-size: 14px;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
  }
  button:hover { background: var(--navy-dark); }
  :focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }

  /* Table */
  .panel {
    background: var(--white);
    border: 1px solid var(--line);
    border-radius: 4px;
    overflow-x: auto;
  }
  table { border-collapse: collapse; width: 100%; font-size: 14px; }
  th {
    background: var(--navy);
    color: #fff;
    text-align: left;
    font-weight: 600;
    padding: 11px 14px;
    white-space: nowrap;
  }
  td { padding: 11px 14px; border-bottom: 1px solid var(--line); vertical-align: middle; }
  tbody tr:nth-child(even) td { background: #f8f9fb; }
  tbody tr:last-child td { border-bottom: none; }
  img.thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 4px; border: 1px solid var(--line); display: block; }
  td form { display: flex; gap: 8px; align-items: center; }
  td input[type="number"] { flex: 0 0 90px; width: 90px; padding: 7px 10px; }
  td button { padding: 7px 14px; font-size: 13px; }

  @media (max-width: 560px) {
    .topbar .inner { flex-direction: column; align-items: flex-start; }
  }
</style>
</head>
<body>
  <header class="topbar">
    <div class="inner">
      <p class="brand">Campus Sports Equipment Rental
        <small>Office of Sports and Athletics</small>
      </p>
      <nav class="nav">
        <a href="dashboard.php">Dashboard</a>
        <a href="staff.php">Staff Panel</a>
        <a class="logout" href="logout.php">Logout</a>
      </nav>
    </div>
  </header>

  <main class="page">
    <h1 class="page-title">Admin Panel</h1>
    <p class="page-sub">Manage the equipment list.</p>

    <?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <h2 class="section">Add Equipment</h2>
    <div class="form-card">
      <form method="post" enctype="multipart/form-data">
        <input type="text" name="name" placeholder="Name" required>
        <input type="text" name="category" placeholder="Category" required>
        <input type="number" name="quantity" placeholder="Qty" min="0" required>
        <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
        <button type="submit" name="add">Add</button>
      </form>
    </div>

    <h2 class="section">Equipment</h2>
    <div class="panel">
      <table>
        <thead>
          <tr><th>Picture</th><th>Name</th><th>Category</th><th>Qty</th><th>Update Stock</th></tr>
        </thead>
        <tbody>
          <?php while ($row = $items->fetch_assoc()): ?>
          <tr>
            <td>
              <?php if (!empty($row['image'])): ?>
                <img class="thumb" src="uploads/<?= htmlspecialchars($row['image']) ?>" alt="">
              <?php else: ?>-<?php endif; ?>
            </td>
            <td><?= htmlspecialchars($row['name']) ?></td>
            <td><?= htmlspecialchars($row['category']) ?></td>
            <td><?= (int)$row['quantity'] ?></td>
            <td>
              <form method="post">
                <input type="hidden" name="equipment_id" value="<?= (int)$row['equipment_id'] ?>">
                <input type="number" name="quantity" min="0" value="<?= (int)$row['quantity'] ?>" required>
                <button type="submit" name="update_stock">Save</button>
              </form>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </main>
</body>
</html>
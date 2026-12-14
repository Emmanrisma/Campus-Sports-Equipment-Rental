<?php
// equipment.php — receives rent requests from the dashboard and lists the user's rentals.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$uid = (int)$_SESSION['user_id'];
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SESSION['role'] ?? '') === 'admin') {
    $msg = 'Admin accounts cannot rent equipment.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eid     = (int)($_POST['equipment_id'] ?? 0);
    $name    = trim($_POST['full_name'] ?? '');
    $sid     = trim($_POST['student_id'] ?? '');
    $course  = trim($_POST['course'] ?? '');
    $contact = trim($_POST['contact'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $purpose = trim($_POST['purpose'] ?? '');
    $days    = max(1, min(7, (int)($_POST['days'] ?? 1)));

    if ($name === '' || $sid === '' || $course === '' || $contact === '' || $purpose === '') {
        $msg = 'Please fill up all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = 'Please enter a valid email address.';
    } else {
        $chk = $conn->prepare('SELECT quantity FROM equipment WHERE equipment_id = ?');
        $chk->bind_param('i', $eid);
        $chk->execute();
        $item = $chk->get_result()->fetch_assoc();

        if ($item && $item['quantity'] > 0) {
            $ins = $conn->prepare(
                'INSERT INTO rentals (user_id, equipment_id, borrower_name, student_id, course, contact, email, purpose, days, due_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL ? DAY))'
            );
            $ins->bind_param('iissssssii', $uid, $eid, $name, $sid, $course, $contact, $email, $purpose, $days, $days);
            $ins->execute();
            $msg = 'Request sent. Please wait for staff approval. You will be notified by email.';
        } else {
            $msg = 'Sorry, that item is out of stock.';
        }
    }
}

$stmt = $conn->prepare(
    'SELECT e.name, r.rent_date, r.due_date, r.return_date, r.status
     FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
     WHERE r.user_id = ? ORDER BY r.rental_id DESC'
);
$stmt->bind_param('i', $uid);
$stmt->execute();
$mine = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Rentals — Campus Sports Equipment Rental</title>
<style>
  :root {
    --navy: #14284b;
    --gold: #b8892b;
    --paper: #f4f5f7;
    --white: #ffffff;
    --ink: #1c2433;
    --muted: #5d6677;
    --line: #d9dde3;
    --ok: #1d6b3f;
    --bad: #b3261e;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    font-family: 'Segoe UI', Arial, sans-serif;
    background: var(--paper);
    color: var(--ink);
    line-height: 1.5;
  }
  h1 { font-family: Georgia, 'Times New Roman', serif; font-weight: 700; }

  /* Header */
  .topbar { background: var(--navy); border-bottom: 4px solid var(--gold); color: #fff; }
  .topbar .inner {
    max-width: 1080px;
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
  .nav { display: flex; gap: 4px; flex-wrap: wrap; }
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
  .page { max-width: 1080px; margin: 0 auto; padding: 28px 20px 48px; }
  .page-title { margin: 0; font-size: 24px; color: var(--navy); }
  .page-sub { margin: 2px 0 0; color: var(--muted); font-size: 14px; }
  .msg {
    background: #eef3fb;
    border: 1px solid #c4d3ee;
    border-left: 4px solid var(--navy);
    color: var(--navy);
    padding: 12px 16px;
    margin-top: 16px;
    font-size: 14px;
  }

  /* Table */
  .panel {
    background: var(--white);
    border: 1px solid var(--line);
    border-radius: 4px;
    overflow-x: auto;
    margin-top: 20px;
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
  td.empty { color: var(--muted); text-align: center; padding: 22px; background: var(--white) !important; }

  .tag { font-size: 12px; padding: 2px 10px; border-radius: 3px; background: #eceff3; color: #444c5a; }
  .tag.approved { background: #eaf5ee; color: var(--ok); }
  .tag.pending { background: #f8efd9; color: #7a5a14; }
  .tag.rejected { background: #fbeceb; color: var(--bad); }

  :focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }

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
        <a class="logout" href="logout.php">Logout</a>
      </nav>
    </div>
  </header>

  <main class="page">
    <h1 class="page-title">My Rentals</h1>
    <p class="page-sub">Welcome, <?= htmlspecialchars($_SESSION['username']) ?></p>

    <?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <div class="panel">
      <table>
        <thead>
          <tr><th>Item</th><th>Rented</th><th>Due</th><th>Returned</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php if ($mine->num_rows === 0): ?>
            <tr><td class="empty" colspan="5">No rentals yet.</td></tr>
          <?php endif; ?>
          <?php while ($row = $mine->fetch_assoc()): ?>
          <tr>
            <td><?= htmlspecialchars($row['name']) ?></td>
            <td><?= $row['status'] === 'pending' || $row['status'] === 'rejected' ? '-' : $row['rent_date'] ?></td>
            <td><?= $row['status'] === 'pending' || $row['status'] === 'rejected' ? '-' : $row['due_date'] ?></td>
            <td><?= $row['return_date'] ?? '-' ?></td>
            <td><span class="tag <?= htmlspecialchars($row['status']) ?>"><?= ucfirst($row['status']) ?></span></td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </main>
</body>
</html>
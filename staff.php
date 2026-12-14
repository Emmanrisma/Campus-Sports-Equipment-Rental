<?php
session_start();
date_default_timezone_set('Asia/Manila');
require_once 'db_connect.php';

// Only staff and admin can access this page
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['staff', 'admin'], true)) {
    header('Location: index.php');
    exit;
}

// ---- Email API settings (Google Apps Script) ----
// TIP: ibalhin ni sa config file ug i-regenerate ang secret kung na-share na.
const MAIL_URL    = 'https://script.google.com/macros/s/AKfycbyoR3G5YcODCVdBPg9wTRms1hJ-oQBJX3cXRQveFjIBG0xrLYQUcpAlwyw_R3idpbh43Q/exec';
const MAIL_SECRET = 'sportsrental';

// Send an email through the Apps Script Email API.
// Returns '' if sent, otherwise the error text.
function sendMail($email, $subject, $message) {
    $ch = curl_init(MAIL_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode([
            'secret'  => MAIL_SECRET,
            'email'   => $email,
            'subject' => $subject,
            'message' => $message,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $response = curl_exec($ch);
    $err      = curl_error($ch);
    curl_close($ch);

    if ($response === 'sent') {
        return '';
    }
    return $err !== '' ? $err : 'Email API did not confirm. Check the URL, secret and deployment.';
}

function notifyStudent($email, $name, $equipment, $status) {
    return sendMail(
        $email,
        "Your equipment request was $status",
        "Hello $name,\n\nYour request for \"$equipment\" has been $status.\n\nSports Office"
    );
}

function notifyConcern($email, $name, $type) {
    return sendMail(
        $email,
        'Your concern was read',
        "Hello $name,\n\nThe staff has read your concern: $type.\n\nSports Office"
    ) === '';
}

$msg = '';
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = $isPost ? ($_POST['action'] ?? '') : '';

// Handle return / review / approve / reject
if ($isPost && $action === 'return') {
    $id = (int) ($_POST['rental_id'] ?? 0);
    $stmt = $conn->prepare("UPDATE rentals SET status='returned', return_date=CURDATE() WHERE rental_id=? AND status='approved'");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        $inc = $conn->prepare("UPDATE equipment e JOIN rentals r ON r.equipment_id = e.equipment_id SET e.quantity = e.quantity + 1 WHERE r.rental_id=?");
        $inc->bind_param('i', $id);
        $inc->execute();
        $msg = "Rental #$id marked as returned.";
    }
} elseif ($isPost && $action === 'review') {
    $id = (int) ($_POST['concern_id'] ?? 0);
    $stmt = $conn->prepare("UPDATE concerns SET status='reviewed' WHERE concern_id=? AND status='open'");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    if ($stmt->affected_rows > 0) {
        $msg = "Concern #$id marked as reviewed.";
        $cs = $conn->prepare("SELECT email, full_name, type FROM concerns WHERE concern_id=?");
        $cs->bind_param('i', $id);
        $cs->execute();
        $c = $cs->get_result()->fetch_assoc();
        if ($c && $c['email'] !== '') {
            $msg .= notifyConcern($c['email'], $c['full_name'], $c['type']) ? ' Student notified by email.' : ' (Email failed.)';
        }
    }
} elseif ($isPost && in_array($action, ['approve', 'reject'], true)) {
    $id     = (int) ($_POST['rental_id'] ?? 0);
    $status = $action === 'approve' ? 'approved' : 'rejected';

    $stmt = $conn->prepare("UPDATE rentals SET status=? WHERE rental_id=? AND status='pending'");
    $stmt->bind_param('si', $status, $id);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        if ($status === 'approved') {
            $dec = $conn->prepare("UPDATE equipment e JOIN rentals r ON r.equipment_id = e.equipment_id SET e.quantity = GREATEST(e.quantity - 1, 0) WHERE r.rental_id=?");
            $dec->bind_param('i', $id);
            $dec->execute();
        }
        $info = $conn->prepare(
            "SELECT r.borrower_name, r.email, r.due_date, e.name AS equipment
             FROM rentals r
             JOIN equipment e ON e.equipment_id = r.equipment_id
             WHERE r.rental_id=?"
        );
        $info->bind_param('i', $id);
        $info->execute();
        $row = $info->get_result()->fetch_assoc();
        $error = notifyStudent($row['email'], $row['borrower_name'], $row['equipment'], $status);
        $who  = $row['borrower_name'] . ', ' . $row['equipment'];
        $due  = $status === 'approved' ? ' Return by ' . date('D, M j', strtotime($row['due_date'])) . '.' : '';
        $mail = $error === '' ? ' Student notified by email.' : " Email was not sent ($error).";
        $msg  = ucfirst($status) . ": $who.$due$mail";
    }
}

// Keep the same tab open after an action
$tab = 'pending';
if ($action === 'return') $tab = 'borrowed';
elseif ($action === 'review') $tab = 'concerns';

// Pending requests
$result = $conn->query(
    "SELECT r.rental_id, r.borrower_name, r.student_id, r.course, r.contact,
            e.name AS equipment, r.purpose, r.rent_date, r.due_date, r.days
     FROM rentals r
     JOIN equipment e ON e.equipment_id = r.equipment_id
     WHERE r.status='pending'
     ORDER BY r.rental_id ASC"
);

// Currently borrowed (approved, not yet returned)
$borrowed = $conn->query(
    "SELECT r.rental_id, r.borrower_name, r.student_id, e.name AS equipment,
            r.rent_date, r.due_date
     FROM rentals r
     JOIN equipment e ON e.equipment_id = r.equipment_id
     WHERE r.status='approved'
     ORDER BY r.due_date ASC"
);

// Open concerns from students
$concerns = $conn->query(
    "SELECT concern_id, full_name, student_id, course, email, type, message, created_at
     FROM concerns
     WHERE status='open'
     ORDER BY created_at ASC"
);

// Week strip: returns due Monday to Sunday of this week
$today   = date('Y-m-d');
$monday  = date('Y-m-d', strtotime('monday this week'));
$sunday  = date('Y-m-d', strtotime($monday . ' +6 day'));
$weekDue = [];
$wk = $conn->prepare("SELECT due_date, borrower_name FROM rentals WHERE status='approved' AND due_date BETWEEN ? AND ? ORDER BY due_date, borrower_name");
$wk->bind_param('ss', $monday, $sunday);
$wk->execute();
$wkRes = $wk->get_result();
while ($w = $wkRes->fetch_assoc()) {
    $weekDue[$w['due_date']][] = $w['borrower_name'];
}
$od = $conn->prepare("SELECT SUM(due_date < ?) AS total, SUM(due_date < ?) AS before_week FROM rentals WHERE status='approved'");
$od->bind_param('ss', $today, $monday);
$od->execute();
$odRow = $od->get_result()->fetch_assoc();
$overdueTotal  = (int) $odRow['total'];
$overdueBefore = (int) $odRow['before_week'];
$pendingCount  = $result->num_rows;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Staff Panel — Campus Sports Equipment Rental</title>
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
  h1, h2 { font-family: Georgia, 'Times New Roman', serif; font-weight: 700; }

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
  td { padding: 11px 14px; border-bottom: 1px solid var(--line); vertical-align: top; }
  tbody tr:nth-child(even) td { background: #f8f9fb; }
  tbody tr:last-child td { border-bottom: none; }
  td.empty { color: var(--muted); text-align: center; padding: 22px; background: var(--white) !important; }
  td.actions { white-space: nowrap; }

  .week-title { font-size: 14px; font-weight: 600; color: var(--navy); margin: 22px 0 8px; }
  .week-wrap { overflow-x: auto; }
  .week { display: grid; grid-template-columns: repeat(7, minmax(96px, 1fr)); gap: 6px; min-width: 700px; }
  .day {
    background: var(--white);
    border: 1px solid var(--line);
    padding: 9px 10px;
    min-height: 100px;
    font-size: 12px;
    word-break: break-word;
  }
  .day .dname { font-size: 12px; color: var(--muted); margin-bottom: 6px; }
  .day .name { margin-top: 2px; }
  .day.weekend { background: #eceff3; }
  .day.late .name { color: var(--bad); }
  .day.today { background: var(--navy); border-color: var(--navy); border-top: 4px solid var(--gold); color: #fff; }
  .day.today .dname { color: #c9d2e3; }
  .week-note { font-size: 13px; color: var(--bad); margin-top: 8px; }

  .shell { display: flex; min-height: calc(100vh - 80px); }
  aside { width: 230px; flex-shrink: 0; background: var(--white); border-right: 1px solid var(--line); padding: 20px 12px; }
  .tabs { display: flex; flex-direction: column; gap: 6px; }
  .tabs button { background: transparent; color: var(--navy); border-color: transparent; padding: 12px 14px; font-size: 14px; text-align: left; }
  .tabs button:hover { background: #e6e9ef; }
  .tabs button.active { background: var(--navy); color: #fff; }
  .shell .page { flex: 1; min-width: 0; max-width: none; }
  .tabpanel { display: none; margin-top: 24px; }
  .tabpanel.active { display: block; }
  th, td { padding: 10px 8px; }
  table { font-size: 13px; }
  @media (max-width: 760px) {
    .shell { flex-direction: column; }
    aside { width: 100%; border-right: none; }
  }

  button {
    padding: 7px 14px;
    border-radius: 3px;
    border: 1px solid var(--navy);
    background: var(--navy);
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
  }
  button:hover { background: var(--navy-dark); }
  button.approve { background: var(--ok); border-color: var(--ok); }
  button.approve:hover { background: #155230; }
  button.reject { background: #fff; color: var(--bad); border-color: var(--bad); }
  button.reject:hover { background: #fbeceb; }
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
        <a class="logout" href="logout.php">Log out</a>
      </nav>
    </div>
  </header>

  <div class="shell">
  <aside>
    <div class="tabs">
      <button type="button" data-tab="pending" class="<?= $tab === 'pending' ? 'active' : '' ?>">Pending Rental Requests</button>
      <button type="button" data-tab="borrowed" class="<?= $tab === 'borrowed' ? 'active' : '' ?>">Currently Borrowed</button>
      <button type="button" data-tab="concerns" class="<?= $tab === 'concerns' ? 'active' : '' ?>">Student Concerns</button>
    </div>
  </aside>
  <main class="page">
    <h1 class="page-title"><?= date('l, F j') ?></h1>
    <p class="page-sub"><?= $pendingCount ?> pending <?= $pendingCount === 1 ? 'request needs' : 'requests need' ?> a decision. <?= $overdueTotal ?> <?= $overdueTotal === 1 ? 'item is' : 'items are' ?> overdue.</p>

    <?php if ($msg): ?><div class="msg"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <div class="week-title">Returns due this week</div>
    <div class="week-wrap">
      <div class="week">
        <?php for ($i = 0; $i < 7; $i++):
          $d    = date('Y-m-d', strtotime($monday . " +$i day"));
          $cls  = 'day';
          if ($d === $today) $cls .= ' today';
          elseif ($d < $today) $cls .= ' late';
          if ($i >= 5 && $d !== $today) $cls .= ' weekend';
        ?>
        <div class="<?= $cls ?>">
          <div class="dname"><?= $d === $today ? 'Today' : date('D j', strtotime($d)) ?></div>
          <?php foreach ($weekDue[$d] ?? [] as $n): ?>
            <div class="name"><?= htmlspecialchars($n) ?></div>
          <?php endforeach; ?>
        </div>
        <?php endfor; ?>
      </div>
    </div>
    <?php if ($overdueBefore > 0): ?>
      <div class="week-note"><?= $overdueBefore ?> <?= $overdueBefore === 1 ? 'item was' : 'items were' ?> due before this week and <?= $overdueBefore === 1 ? 'has' : 'have' ?> not been returned.</div>
    <?php endif; ?>

    <section class="tabpanel<?= $tab === 'pending' ? ' active' : '' ?>" id="tab-pending">
    <div class="panel">
      <table>
        <thead>
          <tr>
            <th>ID</th><th>Borrower</th><th>Student ID</th><th>Course</th><th>Contact</th>
            <th>Equipment</th><th>Purpose</th><th>Rent Date</th><th>Due Date</th><th>Days</th><th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($result->num_rows === 0): ?>
            <tr><td class="empty" colspan="11">No pending requests.</td></tr>
          <?php endif; ?>
          <?php while ($r = $result->fetch_assoc()): ?>
          <tr>
            <td><?= $r['rental_id'] ?></td>
            <td><?= htmlspecialchars($r['borrower_name']) ?></td>
            <td><?= htmlspecialchars($r['student_id']) ?></td>
            <td><?= htmlspecialchars($r['course']) ?></td>
            <td><?= htmlspecialchars($r['contact']) ?></td>
            <td><?= htmlspecialchars($r['equipment']) ?></td>
            <td><?= htmlspecialchars($r['purpose']) ?></td>
            <td><?= $r['rent_date'] ?></td>
            <td><?= $r['due_date'] ?></td>
            <td><?= $r['days'] ?></td>
            <td class="actions">
              <form method="post" style="display:inline">
                <input type="hidden" name="rental_id" value="<?= $r['rental_id'] ?>">
                <button class="approve" name="action" value="approve">Approve</button>
                <button class="reject" name="action" value="reject">Reject</button>
              </form>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
    </section>

    <section class="tabpanel<?= $tab === 'borrowed' ? ' active' : '' ?>" id="tab-borrowed">
    <div class="panel">
      <table>
        <thead>
          <tr>
            <th>ID</th><th>Borrower</th><th>Student ID</th><th>Equipment</th>
            <th>Rent Date</th><th>Due Date</th><th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($borrowed->num_rows === 0): ?>
            <tr><td class="empty" colspan="7">No borrowed equipment.</td></tr>
          <?php endif; ?>
          <?php while ($b = $borrowed->fetch_assoc()): ?>
          <tr>
            <td><?= $b['rental_id'] ?></td>
            <td><?= htmlspecialchars($b['borrower_name']) ?></td>
            <td><?= htmlspecialchars($b['student_id']) ?></td>
            <td><?= htmlspecialchars($b['equipment']) ?></td>
            <td><?= $b['rent_date'] ?></td>
            <td><?= $b['due_date'] ?></td>
            <td class="actions">
              <form method="post" style="display:inline">
                <input type="hidden" name="rental_id" value="<?= $b['rental_id'] ?>">
                <button name="action" value="return">Mark as Returned</button>
              </form>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
    </section>

    <section class="tabpanel<?= $tab === 'concerns' ? ' active' : '' ?>" id="tab-concerns">
    <div class="panel">
      <table>
        <thead>
          <tr>
            <th>ID</th><th>Sender</th><th>Type</th><th>Details</th><th>Date</th><th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($concerns->num_rows === 0): ?>
            <tr><td class="empty" colspan="6">No open concerns.</td></tr>
          <?php endif; ?>
          <?php while ($c = $concerns->fetch_assoc()): ?>
          <tr>
            <td><?= $c['concern_id'] ?></td>
            <td><?= htmlspecialchars($c['full_name']) ?><br><?= htmlspecialchars($c['student_id'] . ' · ' . $c['course']) ?></td>
            <td><?= htmlspecialchars($c['type']) ?></td>
            <td><?= nl2br(htmlspecialchars($c['message'])) ?></td>
            <td><?= $c['created_at'] ?></td>
            <td class="actions">
              <form method="post" style="display:inline">
                <input type="hidden" name="concern_id" value="<?= $c['concern_id'] ?>">
                <button name="action" value="review">Mark as Reviewed</button>
              </form>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
    </section>
  </main>
  </div>

<script>
  document.querySelectorAll('.tabs button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.tabs button').forEach(function (b) { b.classList.remove('active'); });
      document.querySelectorAll('.tabpanel').forEach(function (p) { p.classList.remove('active'); });
      btn.classList.add('active');
      document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
    });
  });
</script>
</body>
</html>
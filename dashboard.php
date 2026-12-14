<?php
// dashboard.php — landing page after successful login.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

$items = $conn->query('SELECT equipment_id, name, category, quantity, image FROM equipment ORDER BY category, name');

$icons = [
    'Ball Sports'   => '🏀',
    'Racket Sports' => '🏸',
];

// Picture by equipment name first, then by category
$nameIcons = [
    'basketball'   => '🏀',
    'volleyball'   => '🏐',
    'football'     => '⚽',
    'table tennis' => '🏓',
    'badminton'    => '🏸',
    'tennis'       => '🎾',
];
function equipIcon($name, $category, $nameIcons, $icons) {
    foreach ($nameIcons as $key => $icon) {
        if (stripos($name, $key) !== false) return $icon;
    }
    return $icons[$category] ?? '🎽';
}
$role = $_SESSION['role'];
$toReturn = 0;
$nextDue = null;

if ($role === 'staff') {
    date_default_timezone_set('Asia/Manila');
    $today  = date('Y-m-d');
    $monday = date('Y-m-d', strtotime('monday this week'));
    $sunday = date('Y-m-d', strtotime($monday . ' +6 day'));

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

    $pendingCount = (int) $conn->query("SELECT COUNT(*) FROM rentals WHERE status='pending'")->fetch_row()[0];
    $pending = $conn->query(
        "SELECT r.rental_id, r.borrower_name, r.purpose, r.days, e.name AS equipment
         FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
         WHERE r.status='pending' ORDER BY r.rental_id ASC LIMIT 5"
    );
    $openConcerns = $conn->query("SELECT concern_id, type, message, full_name, student_id FROM concerns WHERE status='open' ORDER BY created_at ASC LIMIT 3");
}

if ($role === 'student') {
    date_default_timezone_set('Asia/Manila');
    $uid = (int) $_SESSION['user_id'];
    $myRentals = $conn->query(
        "SELECT r.status, r.due_date, r.return_date, e.name AS equipment
         FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
         WHERE r.user_id = $uid AND r.status <> 'returned' ORDER BY r.rental_id DESC LIMIT 6"
    );
    $dueRow = $conn->query("SELECT COUNT(*) AS n, MIN(due_date) AS next_due FROM rentals WHERE user_id = $uid AND status='approved'")->fetch_assoc();
    $toReturn = (int) $dueRow['n'];
    $nextDue  = $dueRow['next_due'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard — Campus Sports Equipment Rental</title>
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
  h1, h2, h3 { font-family: Georgia, 'Times New Roman', serif; font-weight: 700; }

  .topbar {
    background: var(--navy);
    border-bottom: 4px solid var(--gold);
    color: #fff;
  }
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

  .page { max-width: 1080px; margin: 0 auto; padding: 28px 20px 48px; }
  .welcome {
    background: var(--white);
    border: 1px solid var(--line);
    border-left: 4px solid var(--navy);
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
  }
  .welcome h1 { margin: 0; font-size: 22px; color: var(--navy); }
  .welcome p { margin: 2px 0 0; color: var(--muted); font-size: 14px; }
  .role {
    font-size: 13px;
    color: var(--navy);
    background: #e8ecf4;
    border: 1px solid #c9d2e3;
    padding: 4px 12px;
    border-radius: 3px;
    text-transform: capitalize;
  }
  .flash {
    background: #eef3fb;
    border: 1px solid #c4d3ee;
    color: var(--navy);
    padding: 12px 16px;
    margin-top: 16px;
    font-size: 14px;
  }

  h2.section {
    font-size: 20px;
    color: var(--navy);
    margin: 36px 0 16px;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--line);
  }

  .grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 20px;
  }
  .item {
    background: var(--white);
    border: 1px solid var(--line);
    border-radius: 4px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
  }
  .item .pic {
    height: 150px;
    background: #eceff3;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 52px;
    border-bottom: 1px solid var(--line);
  }
  .item .pic img { width: 100%; height: 100%; object-fit: cover; }
  .item .body { padding: 16px; display: flex; flex-direction: column; flex: 1; }
  .item h3 { margin: 0; font-size: 17px; color: var(--navy); }
  .item .cat { color: var(--muted); font-size: 13px; margin: 2px 0 0; }
  .item .stock { font-size: 13px; font-weight: 600; margin: 12px 0 0; color: var(--ok); }
  .item .stock.out { color: var(--bad); }
  .item .spacer { flex: 1; }

  button, a.btn {
    display: inline-block;
    padding: 10px 20px;
    background: var(--navy);
    color: #fff;
    border: 1px solid var(--navy);
    border-radius: 3px;
    font-size: 14px;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    text-decoration: none;
  }
  button:hover, a.btn:hover { background: var(--navy-dark); }
  .item button { margin-top: 14px; width: 100%; }
  :focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }

  .concerns {
    background: var(--white);
    border: 1px solid var(--line);
    border-radius: 4px;
    padding: 24px;
    max-width: 640px;
  }
  .concerns p { margin: 0 0 8px; color: var(--muted); font-size: 14px; }
  .concerns label, .modal label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: var(--ink);
    margin: 14px 0 5px;
  }
  .concerns input, .concerns select, .concerns textarea,
  .modal input, .modal textarea {
    width: 100%;
    padding: 10px;
    border: 1px solid #b8bfcb;
    border-radius: 3px;
    font-size: 14px;
    font-family: inherit;
    background: #fff;
  }
  .concerns select:focus, .concerns textarea:focus,
  .modal input:focus, .modal textarea:focus {
    outline: none;
    border-color: var(--navy);
    box-shadow: 0 0 0 3px rgba(20,40,75,0.18);
  }
  .concerns button { margin-top: 18px; }

  .modal-bg {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(13,28,54,0.6);
    justify-content: center;
    align-items: center;
    padding: 16px;
    overflow-y: auto;
  }
  .modal {
    background: var(--white);
    border-top: 4px solid var(--gold);
    border-radius: 4px;
    padding: 26px;
    width: 380px;
    max-width: 100%;
    max-height: 100%;
    overflow-y: auto;
  }
  .modal h3 { margin: 0 0 4px; font-size: 20px; color: var(--navy); }
  .modal .actions { display: flex; gap: 10px; margin-top: 22px; }
  .modal .actions button { flex: 1; }
  .modal .actions .cancel { background: #fff; color: var(--navy); }
  .modal .actions .cancel:hover { background: #eef1f6; }

  .r-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
  .r-card { background: var(--white); border: 1px solid var(--line); border-top: 3px solid var(--muted); padding: 12px 14px; }
  .r-card .top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
  .r-card .nm { font-weight: 600; font-size: 14px; }
  .r-card .sub { color: var(--muted); font-size: 12px; margin-top: 6px; }
  .r-card .tag { font-size: 11px; padding: 2px 8px; border-radius: 3px; background: #eceff3; color: #444c5a; }
  .r-card.approved { border-top-color: var(--ok); }
  .r-card.approved .tag { background: #eaf5ee; color: var(--ok); }
  .r-card.pending { border-top-color: var(--gold); }
  .r-card.pending .tag { background: #f8efd9; color: #7a5a14; }
  .r-card.rejected { border-top-color: var(--bad); }
  .r-card.rejected .tag { background: #fbeceb; color: var(--bad); }
  .item .unavail { margin-top: 14px; text-align: center; padding: 9px; border: 1px solid var(--line); border-radius: 3px; color: var(--muted); font-size: 13px; font-weight: 600; }
  .c-card {
    background: var(--white);
    border: 1px solid var(--line);
    border-left: 4px solid var(--gold);
    padding: 14px 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
  }
  .c-card small { display: block; color: var(--muted); font-size: 13px; }
  .c-card button { margin: 0; }

  .s-sub { color: var(--muted); font-size: 14px; margin: 24px 0 0; }
  .s-title { font-size: 14px; font-weight: 600; color: var(--navy); margin: 22px 0 8px; }
  .s-weekwrap { overflow-x: auto; }
  .s-week { display: grid; grid-template-columns: repeat(7, minmax(96px, 1fr)); gap: 6px; min-width: 700px; }
  .s-day { background: var(--white); border: 1px solid var(--line); padding: 9px 10px; min-height: 100px; font-size: 12px; word-break: break-word; }
  .s-day .dname { color: var(--muted); margin-bottom: 6px; }
  .s-day .name { margin-top: 2px; }
  .s-day.weekend { background: #eceff3; }
  .s-day.late .name { color: var(--bad); }
  .s-day.today { background: var(--navy); border-color: var(--navy); border-top: 4px solid var(--gold); color: #fff; }
  .s-day.today .dname { color: #c9d2e3; }
  .s-note { font-size: 13px; color: var(--bad); margin-top: 8px; }
  .s-two { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 16px; }
  .s-row {
    background: var(--white);
    border: 1px solid var(--line);
    border-left: 4px solid var(--gold);
    padding: 10px 14px;
    margin-bottom: 8px;
    font-size: 13px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
  }
  .s-row.concern { border-left-color: var(--navy); display: block; }
  .s-row small { display: block; color: var(--muted); font-size: 12px; }
  .s-row form { display: inline; margin: 0; }
  .s-row button { margin: 0; padding: 6px 12px; font-size: 12px; }
  .s-row .approve { background: var(--ok); border-color: var(--ok); }
  .s-row .reject { background: #fff; color: var(--bad); border-color: var(--bad); }
  .s-empty { color: var(--muted); font-size: 13px; }
  .s-stock { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 8px; }
  .s-stock div { background: var(--white); border: 1px solid var(--line); padding: 9px 12px; font-size: 13px; display: flex; justify-content: space-between; }
  .s-stock b { color: var(--ok); }
  .s-stock b.out { color: var(--bad); }
  @media (max-width: 760px) { .s-two { grid-template-columns: 1fr; } }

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
        <?php if ($role === 'admin'): ?>
          <a href="admin.php">Admin Panel</a>
        <?php endif; ?>
        <?php if (in_array($role, ['admin', 'staff'], true)): ?>
          <a href="staff.php">Staff Panel</a>
        <?php endif; ?>
        <?php if ($role === 'student'): ?>
          <a href="equipment.php">My Rentals</a>
        <?php endif; ?>
        <a class="logout" href="logout.php">Log out</a>
      </nav>
    </div>
  </header>

  <main class="page">
    <section class="welcome">
      <div>
        <h1>Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?></h1>
        <?php if ($role === 'student' && $toReturn > 0): ?>
          <p>You have <?php echo $toReturn; ?> <?php echo $toReturn === 1 ? 'item' : 'items'; ?> to return. Next due: <?php echo date('D, M j', strtotime($nextDue)); ?>.</p>
        <?php else: ?>
          <p>You're logged in to the Campus Sports Equipment Rental System.</p>
        <?php endif; ?>
      </div>
      <span class="role"><?php echo htmlspecialchars($role); ?></span>
    </section>

    <?php if ($flash): ?><div class="flash"><?php echo htmlspecialchars($flash); ?></div><?php endif; ?>

    <?php if ($role === 'staff'): ?>
    <p class="s-sub"><?php echo date('l, F j'); ?>. <?php echo $pendingCount; ?> pending <?php echo $pendingCount === 1 ? 'request needs' : 'requests need'; ?> a decision. <?php echo $overdueTotal; ?> <?php echo $overdueTotal === 1 ? 'item is' : 'items are'; ?> overdue.</p>

    <div class="s-title">Returns due this week</div>
    <div class="s-weekwrap">
      <div class="s-week">
        <?php for ($i = 0; $i < 7; $i++):
          $d   = date('Y-m-d', strtotime($monday . " +$i day"));
          $cls = 's-day';
          if ($d === $today) $cls .= ' today';
          elseif ($d < $today) $cls .= ' late';
          if ($i >= 5 && $d !== $today) $cls .= ' weekend';
        ?>
        <div class="<?php echo $cls; ?>">
          <div class="dname"><?php echo $d === $today ? 'Today' : date('D j', strtotime($d)); ?></div>
          <?php foreach ($weekDue[$d] ?? [] as $n): ?>
            <div class="name"><?php echo htmlspecialchars($n); ?></div>
          <?php endforeach; ?>
        </div>
        <?php endfor; ?>
      </div>
    </div>
    <?php if ($overdueBefore > 0): ?>
      <div class="s-note"><?php echo $overdueBefore; ?> <?php echo $overdueBefore === 1 ? 'item was' : 'items were'; ?> due before this week and <?php echo $overdueBefore === 1 ? 'has' : 'have'; ?> not been returned.</div>
    <?php endif; ?>

    <div class="s-two" style="margin-top:22px;">
      <div>
        <div class="s-title" style="margin-top:0;">Waiting for your decision</div>
        <?php if ($pending->num_rows === 0): ?><p class="s-empty">No pending requests.</p><?php endif; ?>
        <?php while ($r = $pending->fetch_assoc()): ?>
        <div class="s-row">
          <span><?php echo htmlspecialchars($r['borrower_name']); ?>, <?php echo htmlspecialchars($r['equipment']); ?>
            <small><?php echo htmlspecialchars($r['purpose']); ?>, <?php echo (int)$r['days']; ?> <?php echo (int)$r['days'] === 1 ? 'day' : 'days'; ?></small></span>
          <form method="post" action="staff.php">
            <input type="hidden" name="rental_id" value="<?php echo (int)$r['rental_id']; ?>">
            <button class="approve" name="action" value="approve">Approve</button>
            <button class="reject" name="action" value="reject">Reject</button>
          </form>
        </div>
        <?php endwhile; ?>
        <?php if ($pendingCount > 5): ?><p class="s-empty"><a href="staff.php">See all <?php echo $pendingCount; ?> requests in the Staff Panel</a></p><?php endif; ?>
      </div>

      <div>
        <div class="s-title" style="margin-top:0;">Student concerns</div>
        <?php if ($openConcerns->num_rows === 0): ?><p class="s-empty">No open concerns.</p><?php endif; ?>
        <?php while ($c = $openConcerns->fetch_assoc()): ?>
        <div class="s-row concern">
          <strong><?php echo htmlspecialchars($c['type']); ?></strong>
          <small><?php echo htmlspecialchars($c['full_name'] . ' (' . $c['student_id'] . ')'); ?></small>
          <small style="margin:2px 0 8px;"><?php echo htmlspecialchars($c['message']); ?></small>
          <form method="post" action="staff.php">
            <input type="hidden" name="concern_id" value="<?php echo (int)$c['concern_id']; ?>">
            <button name="action" value="review">Mark as reviewed</button>
          </form>
        </div>
        <?php endwhile; ?>
      </div>
    </div>

    <div class="s-title">Equipment in stock</div>
    <div class="s-stock">
      <?php while ($row = $items->fetch_assoc()): ?>
        <div><span><?php echo htmlspecialchars($row['name']); ?></span><b class="<?php echo $row['quantity'] > 0 ? '' : 'out'; ?>"><?php echo (int)$row['quantity']; ?></b></div>
      <?php endwhile; ?>
    </div>
    <?php endif; ?>

    <?php if ($role === 'student'): ?>
    <h2 class="section">My Rentals</h2>
    <?php if ($myRentals->num_rows === 0): ?><p class="s-empty">You haven't rented anything yet.</p><?php endif; ?>
    <div class="r-grid">
      <?php while ($m = $myRentals->fetch_assoc()):
        $labels = ['approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected', 'returned' => 'Returned'];
        if ($m['status'] === 'approved')      $note = 'Return by ' . date('D, M j', strtotime($m['due_date']));
        elseif ($m['status'] === 'pending')   $note = 'Waiting for staff';
        elseif ($m['status'] === 'rejected')  $note = 'Request was not approved';
        else                                   $note = 'Returned ' . ($m['return_date'] ? date('M j', strtotime($m['return_date'])) : '');
      ?>
      <div class="r-card <?php echo htmlspecialchars($m['status']); ?>">
        <div class="top"><span class="nm"><?php echo htmlspecialchars($m['equipment']); ?></span><span class="tag"><?php echo $labels[$m['status']] ?? htmlspecialchars($m['status']); ?></span></div>
        <div class="sub"><?php echo htmlspecialchars($note); ?></div>
      </div>
      <?php endwhile; ?>
    </div>
    <?php endif; ?>

    <?php if ($role !== 'staff'): ?>
    <h2 class="section">Available Equipment</h2>
    <div class="grid">
      <?php while ($row = $items->fetch_assoc()): ?>
      <div class="item">
        <div class="pic">
          <?php if (!empty($row['image'])): ?>
            <img src="uploads/<?php echo htmlspecialchars($row['image']); ?>" alt="<?php echo htmlspecialchars($row['name']); ?>">
          <?php else: ?>
            <?php echo equipIcon($row['name'], $row['category'], $nameIcons, $icons); ?>
          <?php endif; ?>
        </div>
        <div class="body">
          <h3><?php echo htmlspecialchars($row['name']); ?></h3>
          <p class="cat"><?php echo htmlspecialchars($row['category']); ?></p>
          <?php if ($row['quantity'] > 0): ?>
            <p class="stock"><?php echo (int)$row['quantity']; ?> available</p>
            <div class="spacer"></div>
            <?php if ($role !== 'admin'): ?>
            <button type="button" onclick="openRent(<?php echo (int)$row['equipment_id']; ?>, <?php echo htmlspecialchars(json_encode($row['name']), ENT_QUOTES); ?>)">Rent</button>
            <?php endif; ?>
          <?php else: ?>
            <p class="stock out">Out of stock</p>
            <div class="spacer"></div>
            <?php if ($role !== 'admin'): ?><div class="unavail">Unavailable</div><?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <?php endwhile; ?>
    </div>
    <?php endif; ?>

    <?php if ($role === 'student'): ?>
    <h2 class="section">Concern Notifications</h2>
    <?php
    $mine = $conn->query("SELECT type, status FROM concerns WHERE user_id = " . (int)$_SESSION['user_id'] . " ORDER BY created_at DESC LIMIT 5");
    if ($mine->num_rows === 0): ?><p class="s-empty">No concerns sent yet.</p><?php endif;
    while ($n = $mine->fetch_assoc()): ?>
      <div class="s-row">
        <span><?php echo htmlspecialchars($n['type']); ?></span>
        <strong><?php echo $n['status'] === 'reviewed' ? '✔ Read by staff' : 'Waiting for staff'; ?></strong>
      </div>
    <?php endwhile; ?>

    <h2 class="section">Request or Concerns</h2>
    <div class="c-card">
      <div><strong>Something missing or broken?</strong><small>Send a concern to the Sports Office.</small></div>
      <button type="button" onclick="toggleConcern()">Send a concern</button>
    </div>
    <div class="concerns" id="concernForm" style="display:none; margin-top:10px;">
      <p>Report a missing item, an unavailable item you need, or a problem with equipment you borrowed. The Sports Office will review it.</p>
      <form method="post" action="concern.php">
        <label>Full Name</label>
        <input type="text" name="full_name" maxlength="100" required>
        <label>Student ID</label>
        <input type="text" name="student_id" maxlength="30" required>
        <label>Course &amp; Year</label>
        <input type="text" name="course" maxlength="50" required>
        <label for="c_type">Type of issue</label>
        <select name="type" id="c_type" required>
          <option value="">-- Select --</option>
          <option>Unavailable or Missing Equipment</option>
          <option>Issues of borrowed equipment</option>
        </select>

        <label for="c_msg">Details</label>
        <textarea name="message" id="c_msg" rows="4" maxlength="1000" required></textarea>

        <button type="submit">Submit</button>
      </form>
    </div>
    <?php endif; ?>
  </main>

  <div class="modal-bg" id="rentModal">
    <div class="modal">
      <h3 id="m_title">Rent</h3>
      <form method="post" action="equipment.php">
        <input type="hidden" name="equipment_id" id="m_eid">

        <label>Full Name</label>
        <input type="text" name="full_name" maxlength="100" required>

        <label>Student ID</label>
        <input type="text" name="student_id" maxlength="30" required>

        <label>Course &amp; Year</label>
        <input type="text" name="course" maxlength="50" placeholder="e.g. BSIT 2" required>

        <label>Contact Number</label>
        <input type="text" name="contact" maxlength="20" required>

        <label>Email (for approval notice)</label>
        <input type="email" name="email" maxlength="100" required>

        <label>Purpose of borrowing</label>
        <textarea name="purpose" rows="3" maxlength="255" placeholder="e.g. Intramurals practice" required></textarea>

        <label>Days to borrow (1-7)</label>
        <input type="number" name="days" value="1" min="1" max="7" required>

        <div class="actions">
          <button type="button" class="cancel" onclick="closeRent()">Cancel</button>
          <button type="submit">Send Request</button>
        </div>
      </form>
    </div>
  </div>

<script>
  function openRent(id, name) {
    document.getElementById('m_eid').value = id;
    document.getElementById('m_title').textContent = 'Rent: ' + name;
    document.getElementById('rentModal').style.display = 'flex';
  }
  function toggleConcern() {
    var f = document.getElementById('concernForm');
    f.style.display = (f.style.display === 'none') ? 'block' : 'none';
  }
  function closeRent() {
    document.getElementById('rentModal').style.display = 'none';
  }
</script>
<script src="script.js"></script>
</body>
</html>
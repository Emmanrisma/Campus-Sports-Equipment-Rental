<?php
// Run once: http://localhost/emanrisma/update.php  (then delete this file)
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) die('Localhost only.');
header('Content-Type: text/plain');
require 'db_connect.php';

$dash  = str_replace("\r\n", "\n", file_get_contents('dashboard.php'));
$staff = str_replace("\r\n", "\n", file_get_contents('staff.php'));
if (strpos($dash, 'Concern Notifications') !== false || strpos($staff, 'notifyConcern') !== false) {
    die('Already (or partly) updated. Use your original files.');
}

function edit(&$code, $find, $new) {
    if (substr_count($code, $find) !== 1) die("Not found exactly once, no files changed:\n$find");
    $code = str_replace($find, $new, $code);
}

// ---------- dashboard.php ----------
$a = '<form method="post" action="concern.php">';
edit($dash, $a, $a . "\n" . <<<'CODE'
        <label>Full Name</label>
        <input type="text" name="full_name" maxlength="100" required>
        <label>Student ID</label>
        <input type="text" name="student_id" maxlength="30" required>
        <label>Course &amp; Year</label>
        <input type="text" name="course" maxlength="50" required>
        <label>Email</label>
        <input type="email" name="email" maxlength="100" required>
CODE);

edit($dash, ".concerns select, .concerns textarea,", ".concerns input, .concerns select, .concerns textarea,");

$a = '<h2 class="section">Request or Concerns</h2>';
edit($dash, $a, <<<'CODE'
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

CODE . "\n    " . $a);

edit($dash, "SELECT concern_id, type, message FROM concerns", "SELECT concern_id, type, message, full_name, student_id FROM concerns");

$a = "<strong><?php echo htmlspecialchars(\$c['type']); ?></strong>";
edit($dash, $a, $a . "\n" . <<<'CODE'
          <small><?php echo htmlspecialchars($c['full_name'] . ' (' . $c['student_id'] . ')'); ?></small>
CODE);

// ---------- staff.php ----------
edit($staff, "\$msg = '';", <<<'CODE'
function notifyConcern($email, $name, $type) {
    $ch = curl_init(MAIL_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode([
            'secret'  => MAIL_SECRET,
            'email'   => $email,
            'subject' => 'Your concern was read',
            'message' => "Hello $name,\n\nThe staff has read your concern: $type.\n\nSports Office",
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return $response === 'sent';
}

$msg = '';
CODE);

$a = '$msg = "Concern #$id marked as reviewed.";';
edit($staff, $a, $a . "\n" . <<<'CODE'
        $c = $conn->query("SELECT email, full_name, type FROM concerns WHERE concern_id=$id")->fetch_assoc();
        if ($c['email'] !== '') {
            $msg .= notifyConcern($c['email'], $c['full_name'], $c['type']) ? ' Student notified by email.' : ' (Email failed.)';
        }
CODE);

edit($staff, "SELECT concern_id, user_id,", "SELECT concern_id, full_name, student_id, course, email,");
edit($staff, "<th>User ID</th>", "<th>Sender</th>");
edit($staff, "<td><?= \$c['user_id'] ?></td>", <<<'CODE'
<td><?= htmlspecialchars($c['full_name']) ?><br><?= htmlspecialchars($c['student_id'] . ' · ' . $c['course']) ?><br><?= htmlspecialchars($c['email']) ?></td>
CODE);

// ---------- concern.php ----------
$concern = <<<'CODE'
<?php
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid     = (int) $_SESSION['user_id'];
    $name    = trim($_POST['full_name'] ?? '');
    $sid     = trim($_POST['student_id'] ?? '');
    $course  = trim($_POST['course'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $type    = $_POST['type'] ?? '';
    $message = trim($_POST['message'] ?? '');

    if ($name && $sid && $course && filter_var($email, FILTER_VALIDATE_EMAIL) && $type && $message) {
        $stmt = $conn->prepare("INSERT INTO concerns (user_id, full_name, student_id, course, email, type, message, status) VALUES (?,?,?,?,?,?,?,'open')");
        $stmt->bind_param('issssss', $uid, $name, $sid, $course, $email, $type, $message);
        $_SESSION['flash'] = $stmt->execute() ? 'Your concern was sent.' : 'Could not send your concern.';
    } else {
        $_SESSION['flash'] = 'Please complete all fields correctly.';
    }
}
header('Location: dashboard.php');
exit;
CODE;

// ---------- database, backups, save ----------
foreach (['full_name' => 100, 'student_id' => 30, 'course' => 50, 'email' => 100] as $col => $len) {
    if (!$conn->query("ALTER TABLE concerns ADD COLUMN IF NOT EXISTS $col VARCHAR($len) NOT NULL DEFAULT ''")) die($conn->error);
}
foreach (['dashboard.php', 'staff.php', 'concern.php'] as $f) {
    if (file_exists($f) && !copy($f, "$f.bak")) die("Backup failed: $f");
}
file_put_contents('dashboard.php', $dash);
file_put_contents('staff.php', $staff);
file_put_contents('concern.php', $concern);
echo "Done! Delete update.php now.";
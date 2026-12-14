<?php
// concern.php — saves a concern from the student dashboard.
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if (($_SESSION['role'] ?? '') !== 'student') {
    $_SESSION['flash'] = 'Only students can submit concerns.';
    header('Location: dashboard.php');
    exit;
}

$allowed = ['Unavailable or Missing Equipment', 'Issues of borrowed equipment'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid     = (int) $_SESSION['user_id'];
    $name    = trim($_POST['full_name'] ?? '');
    $sid     = trim($_POST['student_id'] ?? '');
    $course  = trim($_POST['course'] ?? '');
    $type    = $_POST['type'] ?? '';
    $message = trim($_POST['message'] ?? '');

    if ($name !== '' && $sid !== '' && $course !== ''
        && in_array($type, $allowed, true) && $message !== '') {
        $stmt = $conn->prepare("INSERT INTO concerns (user_id, full_name, student_id, course, type, message, status) VALUES (?,?,?,?,?,?,'open')");
        $stmt->bind_param('isssss', $uid, $name, $sid, $course, $type, $message);
        $_SESSION['flash'] = $stmt->execute() ? 'Your concern was sent to the Sports Office.' : 'Could not send your concern.';
    } else {
        $_SESSION['flash'] = 'Please complete all fields correctly.';
    }
}
header('Location: dashboard.php');
exit;
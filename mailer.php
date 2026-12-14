<?php
// concern.php — saves a Request / Concern from the dashboard box.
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
$type    = $_POST['type'] ?? '';
$message = trim($_POST['message'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($type, $allowed, true) && $message !== '') {
    $uid  = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare('INSERT INTO concerns (user_id, type, message) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $uid, $type, $message);
    $stmt->execute();
    $_SESSION['flash'] = 'Your concern was sent to the Sports Office.';
} else {
    $_SESSION['flash'] = 'Please choose an issue type and write your concern.';
}

header('Location: dashboard.php');
exit;
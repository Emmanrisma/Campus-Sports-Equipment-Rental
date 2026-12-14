<?php
// login_handler.php
// Receives username/password via POST (from the front-end's fetch() call),
// validates against the database, and returns a JSON response.
// The JS event handlers (login:attempt / login:success / login:failed)
// consume this JSON response — this file has no knowledge of the UI.

header('Content-Type: application/json');
session_start();
require_once 'db_connect.php';

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

// Server-side validation (mirrors the client-side empty-field check)
if ($username === '' || $password === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Username and password cannot be empty.'
    ]);
    exit;
}

// Prepared statement — prevents SQL injection
$stmt = $conn->prepare('SELECT user_id, username, password, full_name, role FROM users WHERE username = ? LIMIT 1');
$stmt->bind_param('s', $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid username or password.'
    ]);
    exit;
}

$user = $result->fetch_assoc();

if (!password_verify($password, $user['password'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid username or password.'
    ]);
    exit;
}

// Success — start session
$_SESSION['user_id']  = $user['user_id'];
$_SESSION['username'] = $user['username'];
$_SESSION['role']     = $user['role'];

echo json_encode([
    'success'  => true,
    'message'  => 'Login successful.',
    'username' => $user['username'],
    'full_name'=> $user['full_name'],
    'role'     => $user['role']
]);

$stmt->close();
$conn->close();
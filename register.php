<?php
// register.php — simple account creation page.
// Plain form POST (no AJAX) — processed synchronously: blocking with
// sleep(3) before responding, same pattern as index.php. The whole page
// (and browser tab) is frozen until PHP finishes.
session_start();
require_once 'db_connect.php';

$errorMessage = null;
$successMessage = null;
$oldUsername = '';
$oldFullName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');

    $oldUsername = $username;
    $oldFullName = $fullName;

    if ($username === '' || $password === '' || $confirmPassword === '' || $fullName === '') {
        $errorMessage = 'All fields are required.';
    } elseif (strlen($username) < 3) {
        $errorMessage = 'Username must be at least 3 characters.';
    } elseif (strlen($password) < 6) {
        $errorMessage = 'Password must be at least 6 characters.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errorMessage = 'Password must contain at least 1 uppercase letter.';
    } elseif ($password !== $confirmPassword) {
        $errorMessage = 'Passwords do not match.';
    } else {
        // Simulate heavy synchronous work (e.g. a slow legacy system call).
        // This blocks the PHP process AND the browser tab for 3 seconds —
        // nothing else can happen on this page until it finishes.
        sleep(3);

        // Check if username is already taken
        $stmt = $conn->prepare('SELECT user_id FROM users WHERE username = ? LIMIT 1');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $errorMessage = 'That username is already taken.';
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $insert = $conn->prepare('INSERT INTO users (username, password, full_name, role) VALUES (?, ?, ?, ?)');
            $role = 'student';
            $insert->bind_param('ssss', $username, $hashedPassword, $fullName, $role);

            if ($insert->execute()) {
                $successMessage = 'Account created! You can now log in.';
                $oldUsername = '';
                $oldFullName = '';
            } else {
                $errorMessage = 'Something went wrong. Please try again.';
            }
            $insert->close();
        }
        $stmt->close();
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Create Account — Campus Sports Equipment Rental</title>
<style>
  :root {
    --navy: #14284b;
    --gold: #b8892b;
    --gold-dark: #9c7322;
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
    min-height: 100vh;
    font-family: 'Segoe UI', Arial, sans-serif;
    background: var(--navy);
    color: var(--ink);
    line-height: 1.5;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 32px 16px;
  }

  /* Branding above the card */
  .brand { text-align: center; color: #fff; }
  .brand .mark {
    width: 60px;
    height: 60px;
    margin: 0 auto;
    border: 2px solid var(--gold);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .brand .mark svg { width: 32px; height: 32px; stroke: var(--gold); fill: none; stroke-width: 1.8; }
  .brand h1 {
    margin: 16px 0 0;
    font-family: Georgia, 'Times New Roman', serif;
    font-size: 26px;
    line-height: 1.25;
  }
  .brand p { margin: 4px 0 0; font-size: 14px; color: #c9d2e3; }
  .brand .rule { width: 60px; height: 3px; background: var(--gold); margin: 16px auto 0; }

  /* Card */
  #registerContainer {
    background: var(--white);
    border-radius: 4px;
    width: 380px;
    max-width: 100%;
    margin-top: 26px;
    padding: 30px 30px 24px;
  }
  h2 { margin: 0; font-family: Georgia, 'Times New Roman', serif; font-size: 24px; color: var(--navy); }
  .sub { margin: 4px 0 0; font-size: 14px; color: var(--muted); }

  label { display: block; margin: 18px 0 6px; font-size: 13px; font-weight: 600; color: var(--ink); }
  input[type="text"], input[type="password"] {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #b8bfcb;
    border-radius: 3px;
    font-size: 14px;
    font-family: inherit;
    color: var(--ink);
    background: #fff;
  }
  input:focus {
    outline: none;
    border-color: var(--navy);
    box-shadow: 0 0 0 3px rgba(20,40,75,0.18);
  }
  input::placeholder { color: #8a93a3; }

  #passwordRequirements {
    margin-top: 8px;
    padding: 10px 12px;
    background: #f8f9fb;
    border: 1px solid var(--line);
    border-radius: 3px;
  }
  .req-item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: var(--muted);
    line-height: 1.8;
  }
  .req-item .req-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    border: 1.5px solid #b8bfcb;
    font-size: 9px;
    color: transparent;
    flex-shrink: 0;
  }
  .req-item.met { color: var(--ok); font-weight: 600; }
  .req-item.met .req-icon { background: var(--ok); border-color: var(--ok); color: #fff; }

  button {
    width: 100%;
    margin-top: 18px;
    padding: 11px;
    background: var(--gold);
    color: var(--navy);
    border: 1px solid var(--gold);
    border-radius: 3px;
    font-size: 14px;
    font-weight: 700;
    font-family: inherit;
    cursor: pointer;
  }
  button:hover { background: var(--gold-dark); border-color: var(--gold-dark); }
  button:disabled { background: #b9bfca; border-color: #b9bfca; color: #5d6677; cursor: not-allowed; }
  :focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }

  #message { margin-top: 14px; font-size: 13px; text-align: center; min-height: 18px; }
  #message.error { color: var(--bad); }
  #message.info { color: var(--navy); }
  #message.success { color: var(--ok); font-weight: 600; }

  .link-row { margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--line); text-align: center; font-size: 13px; color: var(--muted); }
  .link-row a { color: var(--navy); font-weight: 600; text-decoration: none; }
  .link-row a:hover { text-decoration: underline; }
</style>
</head>
<body>

<div class="brand">
  <div class="mark">
    <svg viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <circle cx="12" cy="12" r="9"></circle>
      <path d="M12 3v18M3 12h18M5.6 5.6c3.4 3.4 3.4 9.4 0 12.8M18.4 5.6c-3.4 3.4-3.4 9.4 0 12.8"></path>
    </svg>
  </div>
  <h1>Campus Sports Equipment Rental</h1>
  <p>Office of Sports and Athletics</p>
  <div class="rule"></div>
</div>

<div id="registerContainer">
  <h2>Create Account</h2>
  <p class="sub">Register as a student to borrow equipment.</p>

  <form id="registerForm" method="POST" novalidate>
    <label for="full_name">Full Name</label>
    <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($oldFullName); ?>" placeholder="Enter your full name">

    <label for="username">Username</label>
    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($oldUsername); ?>" placeholder="Choose a username" autocomplete="off">

    <label for="password">Password</label>
    <input type="password" id="password" name="password" placeholder="Enter password">

    <div id="passwordRequirements">
      <div class="req-item" id="reqLength">
        <span class="req-icon">✓</span>
        <span>At least 6 characters</span>
      </div>
      <div class="req-item" id="reqUppercase">
        <span class="req-icon">✓</span>
        <span>1 uppercase letter</span>
      </div>
    </div>

    <label for="confirm_password">Confirm Password</label>
    <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password">

    <button type="submit" id="registerBtn">Create Account</button>

    <?php if ($errorMessage): ?>
      <div id="message" class="error"><?php echo htmlspecialchars($errorMessage); ?></div>
    <?php elseif ($successMessage): ?>
      <div id="message" class="success"><?php echo htmlspecialchars($successMessage); ?></div>
    <?php else: ?>
      <div id="message"></div>
    <?php endif; ?>
  </form>

  <div class="link-row">
    Already have an account? <a href="index.php">Log in</a>
  </div>
</div>

<script>
  const passwordInput = document.getElementById('password');
  const reqLength = document.getElementById('reqLength');
  const reqUppercase = document.getElementById('reqUppercase');
  const registerForm = document.getElementById('registerForm');
  const registerBtn = document.getElementById('registerBtn');
  const messageArea = document.getElementById('message');

  passwordInput.addEventListener('input', () => {
    const value = passwordInput.value;

    reqLength.classList.toggle('met', value.length >= 6);
    reqUppercase.classList.toggle('met', /[A-Z]/.test(value));
  });

  // ---- Event Source: registerBtn / Event Listener: 'submit' / Event Handler: handleRegister ----
  // Synchronous mode: no preventDefault, no AJAX. The form submits as a
  // normal POST, the browser tab freezes while PHP sleeps for 3s
  // server-side, then the page reloads with the result already rendered.
  registerForm.addEventListener('submit', () => {
    messageArea.textContent = 'Creating your account... please wait.';
    messageArea.className = 'info';
    registerBtn.disabled = true;
  });
</script>

</body>
</html>
<?php
// index.php — the login page itself.
// Login always processes synchronously: plain HTML form POST handled
// right here, blocking with sleep(3) before responding. The whole page
// (and browser tab) is frozen until PHP finishes.
session_start();
require_once 'db_connect.php';

$syncMessage = null;
$syncMessageType = null;
$oldUsername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $oldUsername = $username;

    if ($username === '' || $password === '') {
        $syncMessage = 'Error: Username and password cannot be empty.';
        $syncMessageType = 'error';
    } else {
        // Simulate heavy synchronous work (e.g. a slow legacy system call).
        // This blocks the PHP process AND the browser tab for 3 seconds —
        // nothing else can happen on this page until it finishes.
        sleep(3);

        $stmt = $conn->prepare('SELECT user_id, username, password, role FROM users WHERE username = ? LIMIT 1');
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1 && password_verify($password, $result->fetch_assoc()['password'] ?? '')) {
            // Re-fetch to get full row cleanly (fetch_assoc above consumed it for the check)
            $stmt2 = $conn->prepare('SELECT user_id, username, role FROM users WHERE username = ? LIMIT 1');
            $stmt2->bind_param('s', $username);
            $stmt2->execute();
            $user = $stmt2->get_result()->fetch_assoc();

            $_SESSION['user_id']  = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role']     = $user['role'];

            header('Location: dashboard.php');
            exit;
        } else {
            $syncMessage = 'Invalid username or password.';
            $syncMessageType = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Campus Sports Equipment Rental — Login</title>
<style>
  :root {
    --navy: #14284b;
    --navy-dark: #0d1c36;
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
  #loginContainer {
    background: var(--white);
    border-radius: 4px;
    width: 380px;
    max-width: 100%;
    margin-top: 26px;
    padding: 30px 30px 24px;
  }
  .logo-row h2 { margin: 0; font-family: Georgia, 'Times New Roman', serif; font-size: 24px; color: var(--navy); }
  .logo-row p { margin: 4px 0 0; font-size: 14px; color: var(--muted); }

  label { display: block; margin: 18px 0 6px; font-size: 13px; font-weight: 600; color: var(--ink); }
  label.show-pass { display: flex; align-items: center; gap: 6px; margin: 8px 0 0; font-weight: 400; cursor: pointer; }

  input[type="text"],
  input[type="password"] {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid #b8bfcb;
    border-radius: 3px;
    font-size: 14px;
    font-family: inherit;
    color: var(--ink);
    background: #fff;
  }
  input[type="text"]:focus,
  input[type="password"]:focus {
    outline: none;
    border-color: var(--navy);
    box-shadow: 0 0 0 3px rgba(20,40,75,0.18);
  }
  input::placeholder { color: #8a93a3; }

  #passwordHint { font-size: 12px; color: var(--muted); margin-top: 6px; min-height: 16px; }

  #loginBtn {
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
  #loginBtn:hover { background: var(--gold-dark); border-color: var(--gold-dark); }
  #loginBtn:disabled { background: #b9bfca; border-color: #b9bfca; color: #5d6677; cursor: not-allowed; }
  :focus-visible { outline: 3px solid var(--gold); outline-offset: 2px; }

  #message { margin-top: 14px; font-size: 13px; min-height: 18px; text-align: center; }
  #message.error { color: var(--bad); }
  #message.info  { color: var(--navy); }
  #message.success { color: var(--ok); font-weight: 600; }

  .link-row { margin-top: 20px; padding-top: 16px; border-top: 1px solid var(--line); text-align: center; font-size: 13px; color: var(--muted); }
  .link-row a { color: var(--navy); font-weight: 600; text-decoration: none; }
  .link-row a:hover { text-decoration: underline; }

  /* Loading overlay shown while the login request is processing */
  #loadingOverlay {
    position: fixed;
    inset: 0;
    background: rgba(13,28,54,0.65);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 10;
  }
  #loadingOverlay.active { display: flex; }
  #loadingBox {
    background: #ffffff;
    border-top: 4px solid var(--gold);
    border-radius: 4px;
    padding: 28px 36px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 14px;
  }
  #loadingBox .spinner {
    width: 32px;
    height: 32px;
    border: 3px solid var(--line);
    border-top-color: var(--navy);
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
  }
  #loadingBox span { font-size: 14px; font-weight: 600; color: var(--ink); }
  @keyframes spin { to { transform: rotate(360deg); } }
</style>
</head>
<body>

<!-- Loading overlay, shown while login is processing -->
<div id="loadingOverlay">
  <div id="loadingBox">
    <div class="spinner"></div>
    <span>Logging in...</span>
  </div>
</div>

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

<!-- Step 3: container wraps the whole login form -->
<div id="loginContainer">
  <div class="logo-row">
    <h2>Log in</h2>
    <p>Use your account to rent sports equipment.</p>
  </div>

  <form id="loginForm" method="POST" novalidate>
    <label for="username">Username</label>
    <input type="text" id="username" name="username" placeholder="Enter username" autocomplete="off" value="<?php echo htmlspecialchars($oldUsername); ?>">

    <label for="password">Password</label>
    <input type="password" id="password" name="password" placeholder="Enter password">
    <label class="show-pass"><input type="checkbox" id="showPassword"> Show password</label>
    <div id="passwordHint"></div>

    <button type="submit" id="loginBtn">Login</button>

    <div id="message"<?php if ($syncMessageType) echo ' class="' . $syncMessageType . '"'; ?>><?php echo htmlspecialchars($syncMessage ?? ''); ?></div>
  </form>

  <div class="link-row">
    Don't have an account? <a href="register.php">Create one</a>
  </div>
</div>

<script>
  const loginContainer = document.getElementById('loginContainer');
  const loginForm      = document.getElementById('loginForm');
  const loginBtn       = document.getElementById('loginBtn');
  const usernameInput  = document.getElementById('username');
  const passwordInput  = document.getElementById('password');
  const passwordHint   = document.getElementById('passwordHint');
  const messageArea    = document.getElementById('message');
  const loadingOverlay = document.getElementById('loadingOverlay');

  function showMessage(text, type) {
    messageArea.textContent = text;
    messageArea.className = type;
  }

  // ---- Event Source: loginBtn / Event Listener: 'submit' / Event Handler: handleLogin ----
  function handleLogin(event) {
    const username = usernameInput.value.trim();
    const password = passwordInput.value.trim();

    if (username === '' || password === '') {
      event.preventDefault(); // stop the page from submitting/reloading
      showMessage('Error: Username and password cannot be empty.', 'error');
      return;
    }

    // Do NOT preventDefault. The form submits normally, the browser tab
    // freezes while PHP sleeps for 3s server-side, then the page reloads
    // with the result already rendered by PHP. Show the loading box right
    // before that freeze so the user sees feedback instead of a dead page.
    loginBtn.disabled = true;
    loadingOverlay.classList.add('active');
  }

  loginForm.addEventListener('submit', handleLogin);

  // ---- Keyboard event: Enter in password field ----
  passwordInput.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      // Enter pressed in password field
    }
  });

  // ---- Focus/Blur event ----
  passwordInput.addEventListener('focus', () => {
    passwordHint.textContent = 'Hint: Password must be at least 6 characters.';
  });

  passwordInput.addEventListener('blur', () => {
    passwordHint.textContent = '';
  });

  // ---- Change event: Show password ----
  document.getElementById('showPassword').addEventListener('change', (event) => {
    passwordInput.type = event.target.checked ? 'text' : 'password';
  });
</script>

</body>
</html>
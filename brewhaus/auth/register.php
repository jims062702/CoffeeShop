<?php
session_start();
require_once '../config/db.php';

$error = ''; $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = sanitize($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    if (empty($name) || empty($email) || empty($password) || empty($confirm)) {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!validate_password($password)) {
        $error = 'Password must be at least 8 characters, include 1 uppercase letter and 1 special character.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        // Check if email exists
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'This email is already registered. <a href="login.php">Login instead</a>';
        } else {
            $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $otp = generate_otp(); // This generates a 6-digit string like "012345"
            $otp_expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));

            // Store OTP - it's already a string from generate_otp()
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, email_verified, otp_code, otp_expires_at) VALUES (?,?,?,'customer',0,?,?)");
            $stmt->execute([$name, $email, $hashed, $otp, $otp_expires]);

            // Send OTP via email using PHPMailer
            try {
                send_otp_email($email, $otp);
            } catch (Exception $e) {
                // If email fails, still allow user to continue but show warning
                error_log("OTP Email failed for $email: " . $e->getMessage());
            }

            $_SESSION['otp_email'] = $email;
            redirect(APP_URL . '/auth/verify_otp.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register — BrewHaus</title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<div class="auth-page">
  <div class="auth-card fade-in-up" style="max-width:520px">
    <div class="auth-brand">
      <div class="logo-icon">☕</div>
      <h2>Create Account</h2>
      <p>Join the BrewHaus family today</p>
    </div>

    <?php if ($error): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>

    <form method="POST" id="regForm" onsubmit="return validateForm()">
      <div class="form-group">
        <label class="form-label">Full Name</label>
        <div class="input-wrap">
          <input type="text" name="name" class="form-control" placeholder="Juan dela Cruz"
            value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
          <i class="fas fa-user input-icon"></i>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Email Address</label>
        <div class="input-wrap">
          <input type="email" name="email" class="form-control" placeholder="your@email.com"
            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
          <i class="fas fa-envelope input-icon"></i>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Password</label>
        <div class="input-wrap">
          <input type="password" name="password" id="pw1" class="form-control" placeholder="••••••••" required oninput="checkPw()">
          <i class="fas fa-eye input-icon" onclick="togglePw('pw1', this)" style="cursor:pointer"></i>
        </div>
        <div class="form-hint" id="pwHint" style="display:none">
          <span id="pwLen" style="color:var(--text-muted)">✗ Min 8 characters</span> &nbsp;
          <span id="pwUpper" style="color:var(--text-muted)">✗ 1 uppercase</span> &nbsp;
          <span id="pwSpecial" style="color:var(--text-muted)">✗ 1 special char</span>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Confirm Password</label>
        <div class="input-wrap">
          <input type="password" name="confirm" id="pw2" class="form-control" placeholder="••••••••" required>
          <i class="fas fa-eye input-icon" onclick="togglePw('pw2', this)" style="cursor:pointer"></i>
        </div>
      </div>

      <div class="form-group">
        <div class="alert alert-info" style="font-size:0.85rem;padding:10px 14px;margin:0">
          <i class="fas fa-info-circle"></i> After registering, we'll send a 6-digit OTP to verify your email address.
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-block btn-lg">
        <i class="fas fa-user-plus"></i> Create Account
      </button>
    </form>

    <div class="divider"><span>or</span></div>
    <div class="auth-footer">
      Already have an account? <a href="login.php">Sign in</a>
    </div>
    <div style="margin-top:16px;text-align:center">
      <a href="../index.php" style="font-size:0.85rem;color:var(--text-muted)">
        <i class="fas fa-arrow-left"></i> Back to Homepage
      </a>
    </div>
  </div>
</div>

<script>
function togglePw(id, icon) {
  const input = document.getElementById(id);
  if (input.type === 'password') { input.type = 'text'; icon.classList.replace('fa-eye','fa-eye-slash'); }
  else { input.type = 'password'; icon.classList.replace('fa-eye-slash','fa-eye'); }
}

function checkPw() {
  const pw = document.getElementById('pw1').value;
  document.getElementById('pwHint').style.display = pw ? 'block' : 'none';
  const len = pw.length >= 8;
  const upper = /[A-Z]/.test(pw);
  const special = /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(pw);
  const set = (id, ok) => {
    const el = document.getElementById(id);
    el.textContent = (ok ? '✓ ' : '✗ ') + el.textContent.slice(2);
    el.style.color = ok ? 'var(--success)' : 'var(--text-muted)';
  };
  set('pwLen', len);
  set('pwUpper', upper);
  set('pwSpecial', special);
}

function validateForm() {
  const pw = document.getElementById('pw1').value;
  const confirm = document.getElementById('pw2').value;
  if (pw.length < 8 || !/[A-Z]/.test(pw) || !/[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(pw)) {
    alert('Password must be at least 8 characters, include 1 uppercase letter and 1 special character.');
    return false;
  }
  if (pw !== confirm) { alert('Passwords do not match.'); return false; }
  return true;
}
</script>
</body>
</html>

<?php
session_start();
require_once '../config/db.php';

if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'];
    redirect(APP_URL . "/$role/dashboard.php");
}

$role = isset($_GET['role']) && in_array($_GET['role'], ['customer','cashier','owner']) ? $_GET['role'] : 'customer';
$error = '';
$success = isset($_GET['registered']) ? 'Account created! Please Login your account.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $post_role = $_POST['role'] ?? 'customer';

    if (!in_array($post_role, ['customer','cashier','owner'])) $post_role = 'customer';

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = ? AND is_active = 1");
        $stmt->execute([$email, $post_role]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Invalid email or password.';
        } elseif ($post_role === 'customer' && !$user['email_verified']) {
            $error = 'Please verify your email first. <a href="verify_otp.php?email=' . urlencode($email) . '">Resend OTP</a>';
        } else {
            // Login success
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['email']   = $user['email'];
            $_SESSION['role']    = $user['role'];

            // Update last login
            $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);

            switch ($user['role']) {
                case 'owner':   redirect(APP_URL . '/owner/dashboard.php'); break;
                case 'cashier': redirect(APP_URL . '/cashier/dashboard.php'); break;
                default:        redirect(APP_URL . '/index.php'); break;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — BrewHaus</title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<div class="auth-page">
  <div class="auth-card fade-in-up">
    <div class="auth-brand">
      <div class="logo-icon">☕</div>
      <h2>Welcome Back</h2>
      <p>Sign in to your BrewHaus account</p>
    </div>

    <!-- Role Tabs -->
    <div class="auth-tabs">
      <button class="auth-tab <?= $role === 'customer' ? 'active' : '' ?>" onclick="setRole('customer', this)">
        <i class="fas fa-user"></i> Customer
      </button>
      <button class="auth-tab <?= $role === 'cashier' ? 'active' : '' ?>" onclick="setRole('cashier', this)">
        <i class="fas fa-cash-register"></i> Cashier
      </button>
      <button class="auth-tab <?= $role === 'owner' ? 'active' : '' ?>" onclick="setRole('owner', this)">
        <i class="fas fa-crown"></i> Owner
      </button>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= $error ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div class="alert alert-success"><?= $success ?></div>
    <?php endif; ?>

    <form method="POST" id="loginForm">
      <input type="hidden" name="role" id="roleInput" value="<?= htmlspecialchars($role) ?>">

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
          <input type="password" name="password" class="form-control" id="passwordInput" placeholder="••••••••" required>
          <i class="fas fa-eye input-icon" id="togglePwd" onclick="togglePassword()" style="cursor:pointer"></i>
        </div>
      </div>

      <div style="text-align:right;margin-bottom:20px">
        <a href="forgot_password.php" style="font-size:0.85rem;color:var(--purple-main);font-weight:600">Forgot Password?</a>
      </div>

      <button type="submit" class="btn btn-primary btn-block btn-lg">
        <i class="fas fa-sign-in-alt"></i> Sign In
      </button>
    </form>

    <div id="registerLink" <?= $role !== 'customer' ? 'style="display:none"' : '' ?>>
      <div class="divider"><span>or</span></div>
      <div class="auth-footer">
        Don't have an account? <a href="register.php">Create one for free</a>
      </div>
    </div>

    <div style="margin-top:20px;text-align:center">
      <a href="../index.php" style="font-size:0.85rem;color:var(--text-muted)">
        <i class="fas fa-arrow-left"></i> Back to Homepage
      </a>
    </div>
  </div>
</div>

<script>
function setRole(role, btn) {
  document.getElementById('roleInput').value = role;
  document.querySelectorAll('.auth-tab').forEach(t => t.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById('registerLink').style.display = role === 'customer' ? '' : 'none';
}
function togglePassword() {
  const input = document.getElementById('passwordInput');
  const icon = document.getElementById('togglePwd');
  if (input.type === 'password') {
    input.type = 'text'; icon.classList.replace('fa-eye', 'fa-eye-slash');
  } else {
    input.type = 'password'; icon.classList.replace('fa-eye-slash', 'fa-eye');
  }
}
</script>
</body>
</html>

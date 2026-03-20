<?php
/**
 * BrewHaus — Password Fix Helper
 * Run this ONCE after importing database.sql to set correct passwords.
 * DELETE this file immediately after use!
 *
 * Visit: http://localhost/brewhaus/install/reset_pass.php
 */
require_once '../config/db.php';

$done = false;
$correct_hash = password_hash('Admin@1234', PASSWORD_BCRYPT, ['cost' => 10]);

if (isset($_GET['fix'])) {
    $pdo->prepare("UPDATE users SET password = ? WHERE email = 'owner@brewhaus.ph'")->execute([$correct_hash]);
    $pdo->prepare("UPDATE users SET password = ? WHERE email = 'cashier@brewhaus.ph'")->execute([$correct_hash]);
    $done = true;
}

// Verify current passwords
$owner   = $pdo->query("SELECT email, password FROM users WHERE email = 'owner@brewhaus.ph'")->fetch();
$cashier = $pdo->query("SELECT email, password FROM users WHERE email = 'cashier@brewhaus.ph'")->fetch();
$owner_ok   = $owner   && password_verify('Admin@1234', $owner['password']);
$cashier_ok = $cashier && password_verify('Admin@1234', $cashier['password']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Password Fix — BrewHaus</title>
<style>
  body { font-family: sans-serif; max-width: 520px; margin: 60px auto; padding: 0 20px; }
  h2 { color: #3D1F6B; }
  .ok  { color: #2D9E6B; font-weight: bold; }
  .bad { color: #D63B3B; font-weight: bold; }
  .btn { display:inline-block; background:#6B3FA0; color:white; padding:12px 28px; border-radius:10px; text-decoration:none; font-weight:700; margin-top:16px; }
  .box { background:#F7F3FD; border:1px solid #EDE4F7; border-radius:12px; padding:20px; margin:16px 0; }
  code { background:#EDE4F7; padding:2px 8px; border-radius:6px; font-size:0.9rem; color:#3D1F6B; }
</style>
</head>
<body>
<h2>☕ BrewHaus — Password Helper</h2>

<?php if ($done): ?>
  <div class="box" style="background:#f0fdf4;border-color:#bbf7d0">
    <p class="ok">✅ Passwords updated successfully!</p>
    <p>Both accounts now use: <code>Admin@1234</code></p>
  </div>
<?php endif; ?>

<div class="box">
  <strong>Account Status:</strong><br><br>
  Owner (<code>owner@brewhaus.ph</code>):
  <?= $owner_ok ? '<span class="ok">✓ Password correct</span>' : '<span class="bad">✗ Password wrong / account missing</span>' ?>
  <br><br>
  Cashier (<code>cashier@brewhaus.ph</code>):
  <?= $cashier_ok ? '<span class="ok">✓ Password correct</span>' : '<span class="bad">✗ Password wrong / account missing</span>' ?>
</div>

<?php if (!$owner_ok || !$cashier_ok): ?>
  <p>Click below to set both account passwords to <code>Admin@1234</code>:</p>
  <a href="?fix=1" class="btn">🔑 Fix Passwords Now</a>
<?php else: ?>
  <p style="color:#2D9E6B">✅ All passwords are correct! You can log in.</p>
  <p><a href="../auth/login.php" class="btn">Go to Login →</a></p>
  <p style="color:#D63B3B;margin-top:16px;font-size:0.85rem">⚠️ <strong>Delete this file</strong> from your server now: <code>install/reset_pass.php</code></p>
<?php endif; ?>

</body>
</html>

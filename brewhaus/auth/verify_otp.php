<?php
session_start();
require_once '../config/db.php';

$email = $_SESSION['otp_email'] ?? $_GET['email'] ?? '';
if (!$email) redirect(APP_URL . '/auth/register.php');

$error = ''; $success = '';

// Resend OTP
if (isset($_GET['resend'])) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND email_verified = 0");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user) {
        $otp = generate_otp(); // This generates a 6-digit string like "012345"
        $expires = date('Y-m-d H:i:s', strtotime('+10 minutes'));
        // Store OTP - it's already a string from generate_otp()
        $stmt = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE email = ?");
        $stmt->execute([$otp, $expires, $email]);
        try {
            send_otp_email($email, $otp);
            $success = 'A new OTP has been sent to your email.';
        } catch (Exception $e) {
            $error = 'Failed to send OTP: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Combine OTP from 6 input fields
    $otp_parts = [];
    for ($i = 1; $i <= 6; $i++) {
        $part = isset($_POST["otp$i"]) ? trim($_POST["otp$i"]) : '';
        if ($part === '') {
            $error = 'Please enter all 6 digits of the OTP.';
            break;
        }
        // Validate each part is a single digit
        if (!preg_match('/^\d$/', $part)) {
            $error = 'OTP must contain only digits (0-9).';
            break;
        }
        $otp_parts[] = $part;
    }
    
    if (empty($error)) {
        $entered_otp = implode('', $otp_parts);
        
        // Get user and check OTP
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND email_verified = 0");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if (!$user) {
            $error = 'Email not found or already verified.';
        } else {
            $stored_otp = $user['otp_code'] ?? '';
            $otp_expires = $user['otp_expires_at'] ?? '';
            
            // Check if OTP exists
            if (empty($stored_otp)) {
                $error = 'No OTP found. Please request a new one.';
            } 
            // Check if OTP has expired
            elseif (empty($otp_expires) || strtotime($otp_expires) < time()) {
                $error = 'OTP has expired. Please request a new one.';
            } 
            // Compare OTP (both as strings, trimmed)
            elseif (trim($stored_otp) !== trim($entered_otp)) {
                error_log("OTP Mismatch for $email: Expected '$stored_otp', Got '$entered_otp'");
                $error = 'Invalid OTP. Please try again.';
            } 
            else {
                // OTP is valid, mark email as verified
                $pdo->prepare("UPDATE users SET email_verified = 1, otp_code = NULL, otp_expires_at = NULL WHERE id = ?")->execute([$user['id']]);
                unset($_SESSION['otp_email']);
                redirect(APP_URL . '/auth/login.php?registered=1');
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
<title>Verify Email — BrewHaus</title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
.otp-inputs { display: flex; gap: 10px; justify-content: center; margin: 24px 0; }
.otp-input {
  width: 52px; height: 60px; text-align: center; font-size: 1.6rem;
  font-weight: 800; border: 2px solid var(--border); border-radius: var(--radius-md);
  font-family: 'Playfair Display', serif; color: var(--purple-deep);
  transition: var(--transition); background: white;
}
.otp-input:focus { border-color: var(--purple-main); outline: none; box-shadow: 0 0 0 3px rgba(107,63,160,0.12); }
</style>
</head>
<body>
<div class="auth-page">
  <div class="auth-card fade-in-up" style="text-align:center">
    <div class="auth-brand">
      <div class="logo-icon" style="background:linear-gradient(135deg,var(--success),#1a7a50)">✉️</div>
      <h2>Verify Your Email</h2>
      <p>We sent a 6-digit code to<br><strong style="color:var(--purple-main)"><?= htmlspecialchars($email) ?></strong></p>
    </div>

    <?php if ($error): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>

    <form method="POST" onsubmit="combineOTP()">
      <div class="otp-inputs">
        <?php for ($i = 1; $i <= 6; $i++): ?>
          <input type="text" name="otp<?= $i ?>" class="otp-input" maxlength="1"
            pattern="[0-9]" inputmode="numeric" required
            onkeyup="moveNext(this, <?= $i ?>)"
            onkeydown="movePrev(event, <?= $i ?>)"
            onpaste="<?= $i === 1 ? 'handlePaste(event)' : '' ?>">
        <?php endfor; ?>
      </div>

      <div id="countdown" style="color:var(--text-muted);font-size:0.85rem;margin-bottom:20px"></div>

      <button type="submit" class="btn btn-primary btn-block btn-lg">
        <i class="fas fa-check-circle"></i> Verify Email
      </button>
    </form>

    <div class="auth-footer" style="margin-top:20px">
      Didn't get the code?
      <a href="?resend=1&email=<?= urlencode($email) ?>" style="color:var(--purple-main);font-weight:700">Resend OTP</a>
    </div>
    <div style="margin-top:12px">
      <a href="register.php" style="font-size:0.85rem;color:var(--text-muted)">
        <i class="fas fa-arrow-left"></i> Back to Register
      </a>
    </div>
  </div>
</div>

<script>
function moveNext(input, idx) {
  if (input.value.length === 1 && idx < 6) {
    document.querySelectorAll('.otp-input')[idx].focus();
  }
}
function movePrev(e, idx) {
  if (e.key === 'Backspace' && !e.target.value && idx > 1) {
    document.querySelectorAll('.otp-input')[idx-2].focus();
  }
}
function handlePaste(e) {
  e.preventDefault();
  const text = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g,'').slice(0,6);
  document.querySelectorAll('.otp-input').forEach((inp, i) => { inp.value = text[i] || ''; });
}
function combineOTP() { return true; }

// Countdown timer - 10 min
let secs = 600;
const el = document.getElementById('countdown');
const tick = () => {
  const m = Math.floor(secs/60), s = secs%60;
  el.textContent = `Code expires in ${m}:${s.toString().padStart(2,'0')}`;
  if (secs-- <= 0) { el.textContent = 'Code expired. Please resend.'; el.style.color = 'var(--danger)'; }
  else setTimeout(tick, 1000);
};
tick();
document.querySelectorAll('.otp-input')[0].focus();
</script>
</body>
</html>

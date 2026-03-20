<?php
session_start();
require_once '../config/db.php';
require_auth('owner');

$store = get_store_settings($pdo);
$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_cashier') {
        $name     = sanitize($_POST['name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (empty($name) || empty($email) || empty($password)) {
            $error = 'All fields are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email address.';
        } elseif (!validate_password($password)) {
            $error = 'Password must be 8+ chars, 1 uppercase, 1 special character.';
        } else {
            $check = $pdo->prepare("SELECT id FROM users WHERE email=?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $error = 'Email already in use.';
            } else {
                $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $pdo->prepare("INSERT INTO users (name,email,password,role,email_verified) VALUES (?,?,?,'cashier',1)")
                    ->execute([$name, $email, $hashed]);
                $success = "Cashier account created for $name!";
            }
        }
    }

    if ($action === 'toggle_staff') {
        $id = (int)$_POST['staff_id'];
        $pdo->prepare("UPDATE users SET is_active = NOT is_active WHERE id=? AND role='cashier'")->execute([$id]);
        $success = 'Staff status updated.';
    }

    if ($action === 'delete_staff') {
        $id = (int)$_POST['staff_id'];
        $pdo->prepare("DELETE FROM users WHERE id=? AND role='cashier'")->execute([$id]);
        $success = 'Staff account deleted.';
    }

    if ($action === 'reset_password') {
        $id       = (int)$_POST['staff_id'];
        $password = $_POST['new_password'] ?? '';
        if (!validate_password($password)) {
            $error = 'New password must be 8+ chars, 1 uppercase, 1 special character.';
        } else {
            $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare("UPDATE users SET password=? WHERE id=? AND role='cashier'")->execute([$hashed, $id]);
            $success = 'Password reset successfully.';
        }
    }
}

$staff = $pdo->query("SELECT * FROM users WHERE role='cashier' ORDER BY created_at DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Staff — BrewHaus Owner</title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* Page Load Animation */
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes shimmer { 0% { background-position: -1000px 0; } 100% { background-position: 1000px 0; } }
body.page-loaded { animation: fadeIn 0.6s ease-out; }
#skeletonLoader { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: white; display: flex; align-items: center; justify-content: center; z-index: 9999; opacity: 1; transition: opacity 0.5s ease-out; }
#skeletonLoader.fade-out { opacity: 0; pointer-events: none; }
.skeleton-item { background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%); background-size: 1000px 100%; animation: shimmer 2s infinite; border-radius: 8px; margin-bottom: 20px; }
</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader" style="background:var(--cream)">
  <div style="width:100%;padding:40px">
    <div class="skeleton-item" style="height:60px"></div>
    <div class="skeleton-item" style="height:200px"></div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_owner.php'; ?>
  <div class="dashboard-main">
    <div class="dash-header"><div class="dash-header-title">Manage Staff</div></div>
    <div class="dash-content">
      <?php if ($success): ?><div class="alert alert-success"><?= $success ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= $error ?></div><?php endif; ?>

      <div style="display:grid;grid-template-columns:380px 1fr;gap:28px;align-items:start">

        <!-- CREATE CASHIER -->
        <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border);position:sticky;top:90px">
          <h3 style="font-size:1.1rem;color:var(--purple-deep);margin-bottom:20px">
            <i class="fas fa-user-plus" style="color:var(--purple-main)"></i> Add Cashier Account
          </h3>
          <form method="POST">
            <input type="hidden" name="action" value="create_cashier">
            <div class="form-group">
              <label class="form-label">Full Name *</label>
              <input type="text" name="name" class="form-control" required placeholder="e.g. Maria Santos">
            </div>
            <div class="form-group">
              <label class="form-label">Email Address *</label>
              <input type="email" name="email" class="form-control" required placeholder="cashier@email.com">
            </div>
            <div class="form-group">
              <label class="form-label">Password *</label>
              <div class="input-wrap">
                <input type="password" name="password" id="newPw" class="form-control" required placeholder="Min 8 chars, 1 uppercase, 1 special">
                <i class="fas fa-eye input-icon" onclick="togglePw('newPw',this)" style="cursor:pointer"></i>
              </div>
              <div class="form-hint">Min 8 characters · 1 uppercase · 1 special character (!@#$...)</div>
            </div>
            <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-user-plus"></i> Create Account</button>
          </form>
        </div>

        <!-- STAFF LIST -->
        <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
          <h3 style="font-size:1.1rem;color:var(--purple-deep);margin-bottom:20px">Cashier Accounts (<?= count($staff) ?>)</h3>
          <?php if (empty($staff)): ?>
          <div style="text-align:center;padding:60px 20px;color:var(--text-muted)">
            <i class="fas fa-users" style="font-size:3rem;color:var(--border);display:block;margin-bottom:12px"></i>
            No cashier accounts yet
          </div>
          <?php else: ?>
          <?php foreach ($staff as $st): ?>
          <div style="display:flex;align-items:center;gap:16px;padding:18px 0;border-bottom:1px solid var(--border)">
            <div style="width:46px;height:46px;border-radius:50%;background:<?= $st['is_active']?'linear-gradient(135deg,var(--purple-main),var(--purple-deep))':'#ddd' ?>;display:flex;align-items:center;justify-content:center;color:white;font-weight:800;font-size:1rem;flex-shrink:0">
              <?= strtoupper(substr($st['name'],0,1)) ?>
            </div>
            <div style="flex:1;min-width:0">
              <div style="font-weight:700;color:var(--purple-deep)"><?= htmlspecialchars($st['name']) ?></div>
              <div style="font-size:0.82rem;color:var(--text-muted)"><?= htmlspecialchars($st['email']) ?></div>
              <div style="font-size:0.75rem;margin-top:3px;color:<?= $st['is_active']?'var(--success)':'var(--danger)' ?>">
                <?= $st['is_active']?'● Active':'● Inactive' ?>
                <?php if ($st['last_login']): ?> · Last login: <?= date('M j, Y', strtotime($st['last_login'])) ?><?php endif; ?>
              </div>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
              <!-- Reset Password -->
              <button class="btn btn-sm btn-outline" onclick="resetPw(<?= $st['id'] ?>, '<?= addslashes($st['name']) ?>')">
                <i class="fas fa-key"></i>
              </button>
              <!-- Toggle -->
              <form method="POST" onsubmit="return confirm('<?= $st['is_active']?'Deactivate':'Activate' ?> this account?')">
                <input type="hidden" name="action" value="toggle_staff">
                <input type="hidden" name="staff_id" value="<?= $st['id'] ?>">
                <button class="btn btn-sm btn-cream" title="<?= $st['is_active']?'Deactivate':'Activate' ?>">
                  <i class="fas fa-<?= $st['is_active']?'user-slash':'user-check' ?>"></i>
                </button>
              </form>
              <!-- Delete -->
              <form method="POST" onsubmit="return confirm('Delete this account permanently?')">
                <input type="hidden" name="action" value="delete_staff">
                <input type="hidden" name="staff_id" value="<?= $st['id'] ?>">
                <button class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Reset Password Modal -->
<div class="modal-overlay" id="resetModal">
  <div class="modal" style="max-width:420px">
    <div class="modal-header">
      <div class="modal-title">Reset Password</div>
      <button class="modal-close" onclick="document.getElementById('resetModal').classList.remove('open')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="staff_id" id="resetStaffId">
      <div class="modal-body">
        <p style="color:var(--text-mid);margin-bottom:16px">Setting new password for: <strong id="resetStaffName"></strong></p>
        <div class="form-group">
          <label class="form-label">New Password</label>
          <div class="input-wrap">
            <input type="password" name="new_password" id="resetPwInput" class="form-control" placeholder="Min 8 chars, 1 uppercase, 1 special" required>
            <i class="fas fa-eye input-icon" onclick="togglePw('resetPwInput',this)" style="cursor:pointer"></i>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-cream" onclick="document.getElementById('resetModal').classList.remove('open')">Cancel</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-key"></i> Reset Password</button>
      </div>
    </form>
  </div>
</div>

<script>
function togglePw(id, icon) {
  const input = document.getElementById(id);
  if (input.type==='password'){input.type='text';icon.classList.replace('fa-eye','fa-eye-slash');}
  else{input.type='password';icon.classList.replace('fa-eye-slash','fa-eye');}
}
function resetPw(id, name) {
  document.getElementById('resetStaffId').value = id;
  document.getElementById('resetStaffName').textContent = name;
  document.getElementById('resetModal').classList.add('open');
}
document.getElementById('resetModal').addEventListener('click', function(e){ if(e.target===this) this.classList.remove('open'); });
</script>
<script>
window.addEventListener('load', () => {
  const loader = document.getElementById('skeletonLoader');
  if (loader) {
    loader.classList.add('fade-out');
    document.body.classList.add('page-loaded');
    setTimeout(() => loader.style.display = 'none', 500);
  }
});
setTimeout(() => {
  const loader = document.getElementById('skeletonLoader');
  if (loader && loader.style.display !== 'none') {
    loader.classList.add('fade-out');
    setTimeout(() => loader.style.display = 'none', 500);
  }
}, 3000);
</script>
</body>
</html>

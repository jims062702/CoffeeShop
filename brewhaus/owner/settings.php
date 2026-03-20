<?php
session_start();
require_once '../config/db.php';
require_auth('owner');

$store = get_store_settings($pdo);
$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'update_settings';

    if ($action === 'update_settings') {
        $store_name   = sanitize($_POST['store_name'] ?? '');
        $owner_name   = sanitize($_POST['owner_name'] ?? '');
        $address      = sanitize($_POST['address'] ?? '');
        $phone        = sanitize($_POST['phone'] ?? '');
        $email        = sanitize($_POST['email'] ?? '');
        $maps_embed   = $_POST['google_maps_embed'] ?? '';
        $facebook     = sanitize($_POST['facebook_url'] ?? '');
        $instagram    = sanitize($_POST['instagram_url'] ?? '');
        $twitter      = sanitize($_POST['twitter_url'] ?? '');

        // Sanitize maps embed (allow iframe only)
        $maps_embed = strip_tags($maps_embed, '<iframe>');

        $logo_path = $store['logo'] ?? null;
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','webp'])) {
                $logo_filename = uniqid('logo_') . '.' . $ext;
                $logo_upload_path = __DIR__ . '/../uploads/avatars/' . $logo_filename;
                if (@move_uploaded_file($_FILES['logo']['tmp_name'], $logo_upload_path)) {
                    $logo_path = $logo_filename;
                }
            }
        }

        try {
            // First ensure a row exists in store_settings
            $check = $pdo->query("SELECT COUNT(*) FROM store_settings WHERE id=1");
            if ($check->fetchColumn() == 0) {
                $pdo->prepare("INSERT INTO store_settings (id, store_name, owner_name) VALUES (1, ?, ?)")
                    ->execute(['BrewHaus', 'The Owner']);
            }
            
            $stmt = $pdo->prepare("UPDATE store_settings SET store_name=?,owner_name=?,address=?,phone=?,email=?,google_maps_embed=?,facebook_url=?,instagram_url=?,twitter_url=?,logo=? WHERE id=1");
            $stmt->execute([$store_name,$owner_name,$address,$phone,$email,$maps_embed,$facebook,$instagram,$twitter,$logo_path]);

            $store = get_store_settings($pdo);
            $success = 'Store settings updated successfully!';
        } catch (Exception $e) {
            $error = 'Failed to save settings: ' . $e->getMessage();
        }
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $owner = $pdo->prepare("SELECT * FROM users WHERE id=?");
        $owner->execute([$_SESSION['user_id']]);
        $owner = $owner->fetch();

        if (!password_verify($current, $owner['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (!validate_password($new)) {
            $error = 'New password must be 8+ chars, 1 uppercase, 1 special character.';
        } elseif ($new !== $confirm) {
            $error = 'New passwords do not match.';
        } else {
            $hashed = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hashed, $_SESSION['user_id']]);
            $success = 'Password changed successfully!';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Store Settings — BrewHaus Owner</title>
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
    <div class="skeleton-item" style="height:400px"></div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_owner.php'; ?>
  <div class="dashboard-main">
    <div class="dash-header"><div class="dash-header-title">Store Settings</div></div>
    <div class="dash-content">
      <?php if ($success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div><?php endif; ?>

      <div style="display:grid;grid-template-columns:1fr 380px;gap:28px">

        <!-- MAIN SETTINGS -->
        <div>
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="update_settings">

            <!-- Basic Info -->
            <div style="background:white;border-radius:var(--radius-xl);padding:28px;margin-bottom:20px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
              <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:20px"><i class="fas fa-store" style="color:var(--purple-main)"></i> Basic Information</h3>
              <div class="form-row">
                <div class="form-group">
                  <label class="form-label">Store Name *</label>
                  <input type="text" name="store_name" class="form-control" required value="<?= htmlspecialchars($store['store_name'] ?? '') ?>">
                </div>
                <div class="form-group">
                  <label class="form-label">Owner Name</label>
                  <input type="text" name="owner_name" class="form-control" value="<?= htmlspecialchars($store['owner_name'] ?? '') ?>">
                </div>
              </div>
              <div class="form-group">
                <label class="form-label">Store Logo</label>
                <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
                  <?php if (!empty($store['logo'])): ?>
                    <img src="../uploads/avatars/<?= htmlspecialchars($store['logo']) ?>" style="width:80px;height:80px;border-radius:var(--radius-md);object-fit:cover;border:2px solid var(--border)">
                  <?php else: ?>
                    <div style="width:80px;height:80px;border-radius:var(--radius-md);background:var(--purple-pale);display:flex;align-items:center;justify-content:center;font-size:2rem">☕</div>
                  <?php endif; ?>
                  <input type="file" name="logo" class="form-control" style="flex:1" accept="image/*">
                </div>
              </div>
            </div>

            <!-- Contact Info -->
            <div style="background:white;border-radius:var(--radius-xl);padding:28px;margin-bottom:20px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
              <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:20px"><i class="fas fa-address-card" style="color:var(--purple-main)"></i> Contact Information</h3>
              <div class="form-group">
                <label class="form-label">Address</label>
                <input type="text" name="address" class="form-control" value="<?= htmlspecialchars($store['address'] ?? '') ?>" placeholder="e.g. 123 Rizal St, Davao City">
              </div>
              <div class="form-row">
                <div class="form-group">
                  <label class="form-label">Phone</label>
                  <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($store['phone'] ?? '') ?>" placeholder="+63 912 345 6789">
                </div>
                <div class="form-group">
                  <label class="form-label">Email</label>
                  <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($store['email'] ?? '') ?>">
                </div>
              </div>
            </div>

            <!-- Social Media -->
            <div style="background:white;border-radius:var(--radius-xl);padding:28px;margin-bottom:20px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
              <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:20px"><i class="fas fa-share-alt" style="color:var(--purple-main)"></i> Social Media</h3>
              <div class="form-group">
                <label class="form-label"><i class="fab fa-facebook" style="color:#1877f2"></i> Facebook URL</label>
                <input type="url" name="facebook_url" class="form-control" value="<?= htmlspecialchars($store['facebook_url'] ?? '') ?>" placeholder="https://facebook.com/yourpage">
              </div>
              <div class="form-group">
                <label class="form-label"><i class="fab fa-instagram" style="color:#e1306c"></i> Instagram URL</label>
                <input type="url" name="instagram_url" class="form-control" value="<?= htmlspecialchars($store['instagram_url'] ?? '') ?>" placeholder="https://instagram.com/yourhandle">
              </div>
              <div class="form-group">
                <label class="form-label"><i class="fab fa-twitter" style="color:#1da1f2"></i> Twitter URL</label>
                <input type="url" name="twitter_url" class="form-control" value="<?= htmlspecialchars($store['twitter_url'] ?? '') ?>" placeholder="https://twitter.com/yourhandle">
              </div>
            </div>

            <!-- Google Maps -->
            <div style="background:white;border-radius:var(--radius-xl);padding:28px;margin-bottom:20px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
              <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:8px"><i class="fas fa-map-marked-alt" style="color:var(--purple-main)"></i> Google Maps Embed</h3>
              <p style="font-size:0.85rem;color:var(--text-muted);margin-bottom:14px">Go to Google Maps → Share → Embed a map → Copy the &lt;iframe&gt; code</p>
              <div class="form-group">
                <textarea name="google_maps_embed" class="form-control" rows="4" placeholder='<iframe src="https://www.google.com/maps/embed?..." ...></iframe>'><?= htmlspecialchars($store['google_maps_embed'] ?? '') ?></textarea>
              </div>
              <?php if (!empty($store['google_maps_embed'])): ?>
              <div style="border-radius:var(--radius-md);overflow:hidden;margin-top:12px">
                <?= $store['google_maps_embed'] ?>
              </div>
              <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary btn-lg" id="save_settings_btn">
              <i class="fas fa-save"></i> Save All Settings
            </button>
          </form>
        </div>

        <!-- RIGHT: Password Change -->
        <div>
          <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border);position:sticky;top:90px">
            <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:20px">
              <i class="fas fa-lock" style="color:var(--purple-main)"></i> Change Password
            </h3>
            <form method="POST">
              <input type="hidden" name="action" value="change_password">
              <div class="form-group">
                <label class="form-label">Current Password</label>
                <div class="input-wrap">
                  <input type="password" name="current_password" id="cpw1" class="form-control" required>
                  <i class="fas fa-eye input-icon" onclick="togglePw('cpw1',this)" style="cursor:pointer"></i>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label">New Password</label>
                <div class="input-wrap">
                  <input type="password" name="new_password" id="cpw2" class="form-control" required>
                  <i class="fas fa-eye input-icon" onclick="togglePw('cpw2',this)" style="cursor:pointer"></i>
                </div>
                <div class="form-hint">Min 8 chars · 1 uppercase · 1 special character</div>
              </div>
              <div class="form-group">
                <label class="form-label">Confirm New Password</label>
                <div class="input-wrap">
                  <input type="password" name="confirm_password" id="cpw3" class="form-control" required>
                  <i class="fas fa-eye input-icon" onclick="togglePw('cpw3',this)" style="cursor:pointer"></i>
                </div>
              </div>
              <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-key"></i> Change Password</button>
            </form>

            <!-- Account Info -->
            <div style="margin-top:28px;padding-top:20px;border-top:1px solid var(--border)">
              <div style="font-size:0.85rem;font-weight:700;color:var(--purple-deep);margin-bottom:12px">Account Info</div>
              <div style="font-size:0.85rem;color:var(--text-mid)"><strong>Name:</strong> <?= htmlspecialchars($_SESSION['name']) ?></div>
              <div style="font-size:0.85rem;color:var(--text-mid);margin-top:6px"><strong>Email:</strong> <?= htmlspecialchars($_SESSION['email']) ?></div>
              <div style="font-size:0.85rem;color:var(--text-mid);margin-top:6px"><strong>Role:</strong> Owner (Single Account)</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
function togglePw(id, icon) {
  const input = document.getElementById(id);
  if (input.type==='password'){input.type='text';icon.classList.replace('fa-eye','fa-eye-slash');}
  else{input.type='password';icon.classList.replace('fa-eye-slash','fa-eye');}
}

// Prevent double submission
document.querySelectorAll('form').forEach(form => {
  form.addEventListener('submit', function(e) {
    const submitBtn = this.querySelector('button[type="submit"]');
    if (submitBtn && submitBtn.disabled) {
      e.preventDefault();
      return;
    }
    if (submitBtn) {
      submitBtn.disabled = true;
      const originalText = submitBtn.innerHTML;
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    }
  });
});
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

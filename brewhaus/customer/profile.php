<?php
session_start();
require_once '../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') redirect(APP_URL . '/auth/login.php?role=customer');

$user_id = $_SESSION['user_id'];
$store = get_store_settings($pdo);
$success = ''; $error = '';

$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'update_profile') {
        $name = sanitize($_POST['name'] ?? '');
        if (empty($name)) { $error = 'Name cannot be empty.'; }
        else {
            $avatar_path = $user['avatar'];
            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === 0) {
                $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','webp','gif'])) {
                    $avatar_filename = uniqid('av_') . '.' . $ext;
                    $avatar_upload_path = __DIR__ . '/../uploads/avatars/' . $avatar_filename;
                    if (@move_uploaded_file($_FILES['avatar']['tmp_name'], $avatar_upload_path)) {
                        $avatar_path = $avatar_filename;
                    }
                }
            }
            $pdo->prepare("UPDATE users SET name=?, avatar=? WHERE id=?")->execute([$name, $avatar_path, $user_id]);
            $_SESSION['name'] = $name;
            $user['name'] = $name; $user['avatar'] = $avatar_path;
            $success = 'Profile updated!';
        }
    }
    if ($action === 'change_password') {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $con = $_POST['confirm_password'] ?? '';
        if (!password_verify($cur, $user['password'])) { $error = 'Current password is incorrect.'; }
        elseif (!validate_password($new)) { $error = 'New password must be 8+ chars, 1 uppercase, 1 special character.'; }
        elseif ($new !== $con) { $error = 'Passwords do not match.'; }
        else {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($new, PASSWORD_BCRYPT, ['cost'=>12]), $user_id]);
            $success = 'Password changed successfully!';
        }
    }
    if ($action === 'submit_review') {
        // Check if customer has a delivered order
        $has_order = $pdo->prepare("SELECT id FROM orders WHERE user_id=? AND order_status='delivered' LIMIT 1");
        $has_order->execute([$user_id]);
        if (!$has_order->fetch()) { $error = 'You need at least one delivered order to leave a review.'; }
        else {
            $display_name = sanitize($_POST['display_name'] ?? '');
            $rating = (int)($_POST['rating'] ?? 0);
            $comment = sanitize($_POST['comment'] ?? '');
            if (empty($display_name) || $rating < 1 || $rating > 5 || empty($comment)) { $error = 'All review fields are required.'; }
            else {
                $pdo->prepare("INSERT INTO reviews (user_id,display_name,rating,comment) VALUES (?,?,?,?)")->execute([$user_id,$display_name,$rating,$comment]);
                $success = 'Review submitted! It will appear on the homepage once approved by the owner.';
            }
        }
    }
}

$order_count = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=?"); $order_count->execute([$user_id]); $order_count = $order_count->fetchColumn();
$fav_count = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id=?"); $fav_count->execute([$user_id]); $fav_count = $fav_count->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?></title>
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

body{padding-top:80px;background:#F2EDF9;} .profile-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px;}</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader">
  <div style="width:100%;max-width:900px;padding:40px 24px">
    <div class="skeleton-item" style="height:50px"></div>
    <div class="skeleton-item" style="height:300px"></div>
  </div>
</div>
<?php include '../includes/nav_customer.php'; ?>
<div style="max-width:840px;margin:0 auto;padding:40px 24px">
  <h1 style="font-size:2rem;color:var(--purple-deep);margin-bottom:32px">My Profile</h1>

  <?php if ($success): ?><div class="alert alert-success"><?=$success?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?=$error?></div><?php endif; ?>

  <!-- Stats -->
  <div class="profile-stats">
    <div style="background:white;border-radius:var(--radius-lg);padding:20px;text-align:center;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
      <div style="font-size:1.8rem;font-weight:800;color:var(--purple-main)"><?=$order_count?></div>
      <div style="font-size:0.85rem;color:var(--text-muted)">Total Orders</div>
    </div>
    <div style="background:white;border-radius:var(--radius-lg);padding:20px;text-align:center;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
      <div style="font-size:1.8rem;font-weight:800;color:#e53935"><?=$fav_count?></div>
      <div style="font-size:0.85rem;color:var(--text-muted)">Favorites</div>
    </div>
    <div style="background:white;border-radius:var(--radius-lg);padding:20px;text-align:center;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
      <div style="font-size:1.8rem;font-weight:800;color:var(--success)">✓</div>
      <div style="font-size:0.85rem;color:var(--text-muted)">Verified Account</div>
    </div>
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px">
    <!-- Profile Form -->
    <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
      <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:20px"><i class="fas fa-user" style="color:var(--purple-main)"></i> Profile Info</h3>
      <!-- Avatar -->
      <div style="text-align:center;margin-bottom:20px">
        <?php if ($user['avatar']): ?>
          <img src="../uploads/avatars/<?=htmlspecialchars($user['avatar'])?>" style="width:90px;height:90px;border-radius:50%;object-fit:cover;border:3px solid var(--purple-pale);margin-bottom:10px">
        <?php else: ?>
          <div style="width:90px;height:90px;border-radius:50%;background:linear-gradient(135deg,var(--purple-main),var(--purple-deep));display:flex;align-items:center;justify-content:center;color:white;font-size:2rem;font-weight:800;margin:0 auto 10px"><?=strtoupper(substr($user['name'],0,1))?></div>
        <?php endif; ?>
      </div>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="update_profile">
        <div class="form-group"><label class="form-label">Full Name</label><input type="text" name="name" class="form-control" value="<?=htmlspecialchars($user['name'])?>" required></div>
        <div class="form-group"><label class="form-label">Email</label><input type="email" class="form-control" value="<?=htmlspecialchars($user['email'])?>" disabled style="background:var(--purple-ghost);color:var(--text-muted)"></div>
        <div class="form-group"><label class="form-label">Profile Photo</label><input type="file" name="avatar" class="form-control" accept="image/*"></div>
        <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-save"></i> Update Profile</button>
      </form>
    </div>

    <!-- Password & Review -->
    <div style="display:flex;flex-direction:column;gap:20px">
      <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:20px"><i class="fas fa-lock" style="color:var(--purple-main)"></i> Change Password</h3>
        <form method="POST">
          <input type="hidden" name="action" value="change_password">
          <div class="form-group"><label class="form-label">Current Password</label><input type="password" name="current_password" class="form-control" required placeholder="••••••••"></div>
          <div class="form-group"><label class="form-label">New Password</label><input type="password" name="new_password" class="form-control" required placeholder="Min 8 chars, 1 uppercase, 1 special"></div>
          <div class="form-group"><label class="form-label">Confirm Password</label><input type="password" name="confirm_password" class="form-control" required placeholder="••••••••"></div>
          <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-key"></i> Change Password</button>
        </form>
      </div>
      <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:8px"><i class="fas fa-star" style="color:var(--gold)"></i> Leave a Review</h3>
        <p style="font-size:0.82rem;color:var(--text-muted);margin-bottom:16px">Share your experience (requires a delivered order)</p>
        <form method="POST">
          <input type="hidden" name="action" value="submit_review">
          <div class="form-group"><label class="form-label">Display Name</label><input type="text" name="display_name" class="form-control" placeholder="How you want to appear" required></div>
          <div class="form-group">
            <label class="form-label">Rating</label>
            <div style="display:flex;gap:6px;font-size:1.8rem" id="star_rating">
              <?php for($i=1;$i<=5;$i++): ?>
              <input type="radio" name="rating" id="star<?=$i?>" value="<?=$i?>" style="display:none" required>
              <label for="star<?=$i?>" class="star-label" data-value="<?=$i?>" style="cursor:pointer;color:#ddd;transition:color 0.2s">★</label>
              <?php endfor; ?>
            </div>
          </div>
          <div class="form-group"><label class="form-label">Your Review</label><textarea name="comment" class="form-control" rows="3" placeholder="Tell us about your experience..." required></textarea></div>
          <button type="submit" class="btn btn-gold btn-block" id="submit_review_btn"><i class="fas fa-paper-plane"></i> Submit Review</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
function highlightStars(n) {
  document.querySelectorAll('.star-label').forEach(label => {
    const val = parseInt(label.getAttribute('data-value'));
    label.style.color = val <= n ? 'var(--gold)' : '#ddd';
  });
}
function resetStars() {
  const checked = document.querySelector('input[name="rating"]:checked');
  const checkedValue = checked ? parseInt(checked.value) : 0;
  document.querySelectorAll('.star-label').forEach(label => {
    const val = parseInt(label.getAttribute('data-value'));
    label.style.color = val <= checkedValue ? 'var(--gold)' : '#ddd';
  });
}
document.querySelectorAll('.star-label').forEach(label => {
  label.addEventListener('mouseover', () => highlightStars(parseInt(label.getAttribute('data-value'))));
  label.addEventListener('mouseout', resetStars);
});
document.querySelectorAll('input[name="rating"]').forEach(r => {
  r.addEventListener('change', resetStars);
});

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
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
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

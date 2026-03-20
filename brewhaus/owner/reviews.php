<?php
session_start();
require_once '../config/db.php';
require_auth('owner');

$store = get_store_settings($pdo);
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int)$_POST['review_id'];
    $action = $_POST['action'];
    if (in_array($action, ['approved','rejected'])) {
        $pdo->prepare("UPDATE reviews SET status=? WHERE id=?")->execute([$action, $id]);
        $success = 'Review ' . ($action === 'approved' ? 'approved and published!' : 'rejected.');
    }
}

$filter = $_GET['filter'] ?? 'pending';
$valid_filters = ['all','pending','approved','rejected'];
if (!in_array($filter, $valid_filters)) $filter = 'pending';

$where = $filter !== 'all' ? "WHERE r.status = " . $pdo->quote($filter) : '';
$reviews = $pdo->query("
    SELECT r.*, u.name as user_name, u.email as user_email
    FROM reviews r LEFT JOIN users u ON u.id = r.user_id
    $where ORDER BY r.created_at DESC
")->fetchAll();

$counts = $pdo->query("SELECT status, COUNT(*) as cnt FROM reviews GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$counts['all'] = array_sum($counts);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Reviews — BrewHaus Owner</title>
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
    <div class="skeleton-item" style="height:200px"></div>
    <div class="skeleton-item" style="height:200px"></div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_owner.php'; ?>
  <div class="dashboard-main">
    <div class="dash-header">
      <div class="dash-header-title">Manage Reviews</div>
    </div>
    <div class="dash-content">
      <?php if ($success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div><?php endif; ?>

      <!-- Tabs -->
      <div class="tabs" style="margin-bottom:24px">
        <?php foreach (['all'=>'All','pending'=>'⏳ Pending','approved'=>'✅ Approved','rejected'=>'❌ Rejected'] as $k=>$v): ?>
          <a href="?filter=<?= $k ?>" class="tab-btn <?= $filter===$k?'active':'' ?>">
            <?= $v ?>
            <?php if (isset($counts[$k])): ?><span style="font-size:0.75rem;font-weight:800;background:<?= $filter===$k?'var(--purple-main)':'var(--border)' ?>;color:<?= $filter===$k?'white':'var(--text-mid)' ?>;padding:2px 8px;border-radius:10px;margin-left:4px"><?= $counts[$k] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>

      <?php if (empty($reviews)): ?>
      <div style="text-align:center;padding:80px 40px;background:white;border-radius:var(--radius-xl);border:1px solid var(--border)">
        <div style="font-size:4rem;margin-bottom:16px">⭐</div>
        <h3 style="color:var(--purple-deep)">No reviews here</h3>
        <p style="color:var(--text-light)">Customer reviews will appear here</p>
      </div>
      <?php else: ?>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(360px,1fr));gap:20px">
        <?php foreach ($reviews as $r): ?>
        <div class="review-card" style="position:relative">
          <!-- Status badge -->
          <div style="position:absolute;top:16px;right:16px">
            <span class="status-badge <?= $r['status']==='approved'?'status-delivered':($r['status']==='rejected'?'status-rejected':'status-waiting') ?>">
              <?= ucfirst($r['status']) ?>
            </span>
          </div>

          <div class="review-stars" style="margin-bottom:8px">
            <?php for ($s=1;$s<=5;$s++): ?><i class="fas fa-star" style="<?= $s<=$r['rating']?'color:var(--gold)':'color:#ddd' ?>"></i><?php endfor; ?>
          </div>
          <p class="review-comment"><?= htmlspecialchars($r['comment']) ?></p>
          <div class="review-author" style="margin-bottom:16px">
            <div class="review-avatar"><?= strtoupper(substr($r['display_name'],0,1)) ?></div>
            <div>
              <div class="review-name"><?= htmlspecialchars($r['display_name']) ?></div>
              <div class="review-date">
                <?= htmlspecialchars($r['user_name'] ?? $r['user_email'] ?? 'Customer') ?> ·
                <?= date('M j, Y', strtotime($r['created_at'])) ?>
              </div>
            </div>
          </div>

          <?php if ($r['status'] === 'pending'): ?>
          <div style="display:flex;gap:10px">
            <form method="POST" style="flex:1">
              <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
              <input type="hidden" name="action" value="approved">
              <button class="btn btn-success btn-block"><i class="fas fa-check"></i> Approve & Publish</button>
            </form>
            <form method="POST" style="flex:1">
              <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
              <input type="hidden" name="action" value="rejected">
              <button class="btn btn-danger btn-block"><i class="fas fa-times"></i> Reject</button>
            </form>
          </div>
          <?php elseif ($r['status'] === 'approved'): ?>
          <form method="POST">
            <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="action" value="rejected">
            <button class="btn btn-sm btn-danger"><i class="fas fa-times"></i> Unpublish</button>
          </form>
          <?php elseif ($r['status'] === 'rejected'): ?>
          <form method="POST">
            <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="action" value="approved">
            <button class="btn btn-sm btn-success"><i class="fas fa-check"></i> Approve</button>
          </form>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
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

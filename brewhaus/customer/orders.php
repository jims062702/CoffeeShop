<?php
session_start();
require_once '../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') redirect(APP_URL . '/auth/login.php?role=customer');

$user_id = $_SESSION['user_id'];
$store = get_store_settings($pdo);
$focus_order = isset($_GET['order']) ? (int)$_GET['order'] : null;

$stmt = $pdo->prepare("
    SELECT o.*, COUNT(oi.id) as item_count
    FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.id
    WHERE o.user_id = ? GROUP BY o.id ORDER BY o.created_at DESC
");
$stmt->execute([$user_id]);
$orders = $stmt->fetchAll();

$status_steps = [
    'waiting'    => ['label' => 'Waiting for Confirmation', 'icon' => '⏳', 'index' => 0],
    'preparing'  => ['label' => 'Preparing Orders',         'icon' => '☕', 'index' => 1],
    'in_transit' => ['label' => 'In Transit',               'icon' => '🚗', 'index' => 2],
    'delivered'  => ['label' => 'Delivered',                'icon' => '✅', 'index' => 3],
    'rejected'   => ['label' => 'Rejected',                 'icon' => '❌', 'index' => -1],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Orders — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?></title>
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


body { padding-top: 80px; background: #F2EDF9; }
.orders-page { max-width: 860px; margin: 0 auto; padding: 40px 24px; }
.order-full-card { background: white; border-radius: var(--radius-xl); margin-bottom: 24px; border: 1px solid var(--border); box-shadow: var(--shadow-sm); overflow: hidden; transition: var(--transition); }
.order-full-card:hover { box-shadow: var(--shadow-md); }
.order-head { padding: 20px 24px; border-bottom: 1px solid var(--border); display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.order-id-tag { font-weight: 800; color: var(--purple-deep); font-size: 1rem; }
.order-body { padding: 20px 24px; }
.order-items-list { margin-bottom: 16px; }
.order-item-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--purple-ghost); font-size: 0.9rem; color: var(--text-mid); }
.order-item-row:last-child { border-bottom: none; }
.order-total-row { display: flex; justify-content: space-between; font-weight: 800; color: var(--purple-deep); font-size: 1rem; padding-top: 12px; border-top: 2px solid var(--border); }
.proof-img { max-width: 200px; border-radius: var(--radius-md); margin-top: 12px; }
.rejection-box { background: #fef2f2; border: 1px solid #fecaca; border-radius: var(--radius-md); padding: 12px 16px; margin-top: 12px; font-size: 0.88rem; color: var(--danger); }
</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader">
  <div style="width:100%;max-width:900px;padding:40px 24px">
    <div class="skeleton-item" style="height:50px"></div>
    <div class="skeleton-item" style="height:60px"></div>
    <div class="skeleton-item" style="height:200px"></div>
    <div class="skeleton-item" style="height:200px"></div>
  </div>
</div>
<?php include '../includes/nav_customer.php'; ?>

<div class="orders-page">
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:32px">
    <div>
      <h1 style="font-size:2rem;color:var(--purple-deep)">My Orders</h1>
      <p style="color:var(--text-light)"><?= count($orders) ?> total order(s)</p>
    </div>
    <a href="../index.php#items" class="btn btn-outline"><i class="fas fa-plus"></i> Order More</a>
  </div>

  <?php if (empty($orders)): ?>
  <div style="text-align:center;padding:80px 40px;background:white;border-radius:var(--radius-xl);border:1px solid var(--border)">
    <div style="font-size:4rem;margin-bottom:16px"></div>
    <h3 style="color:var(--purple-deep);margin-bottom:8px">No orders yet</h3>
    <p style="color:var(--text-light);margin-bottom:24px">Start ordering your favorite drinks!</p>
    <a href="../index.php#items" class="btn btn-primary">Browse Menu</a>
  </div>
  <?php else: ?>
  <?php foreach ($orders as $order): ?>
  <?php
    $status = $order['order_status'];
    $step_info = $status_steps[$status] ?? $status_steps['waiting'];
    $current_step = $step_info['index'];
    $steps = [
      ['label'=>'Waiting for Confirmation','icon'=>'⏳'],
      ['label'=>'Preparing Orders','icon'=>'☕'],
      ['label'=>'In Transit','icon'=>'🚗'],
      ['label'=>'Delivered','icon'=>'✅'],
    ];
    // Fetch items for this order
    $items_stmt = $pdo->prepare("SELECT oi.*, p.name, p.image FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?");
    $items_stmt->execute([$order['id']]);
    $order_items = $items_stmt->fetchAll();
  ?>
  <div class="order-full-card <?= $focus_order == $order['id'] ? 'ring' : '' ?> <?= $status === 'rejected' ? 'rejected-order' : '' ?>" id="order_<?= $order['id'] ?>" style="<?= $status === 'rejected' ? 'background:#fef2f2;border-color:#fecaca;opacity:0.95' : '' ?>">
    <div class="order-head">
      <div>
        <div class="order-id-tag">Order #<?= str_pad($order['id'], 5, '0', STR_PAD_LEFT) ?></div>
        <div style="font-size:0.8rem;color:var(--text-muted);margin-top:2px">
          <?= date('M j, Y · g:i A', strtotime($order['created_at'])) ?>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span class="status-badge status-<?= $status ?>">
          <?= $step_info['icon'] ?> <?= $step_info['label'] ?>
        </span>
        <span class="status-badge status-<?= $order['payment_status'] ?>">
          <i class="fas fa-credit-card"></i> <?= strtoupper($order['payment_method']) ?> · <?= ucfirst($order['payment_status']) ?>
        </span>
      </div>
    </div>

    <div class="order-body">
      <?php if ($status !== 'rejected'): ?>
      <!-- Progress Stepper -->
      <div class="order-stepper" style="margin-bottom:24px">
        <?php foreach ($steps as $si => $step): ?>
        <div class="step <?= $current_step > $si ? 'done' : ($current_step === $si ? 'current' : '') ?>">
          <div class="step-circle">
            <?php if ($current_step > $si): ?>
              <i class="fas fa-check" style="font-size:0.85rem"></i>
            <?php else: ?>
              <?= $step['icon'] ?>
            <?php endif; ?>
          </div>
          <div class="step-label"><?= $step['label'] ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="rejection-box">
        <strong><i class="fas fa-times-circle"></i> Order Rejected</strong>
        <?php if ($order['rejection_reason']): ?>
          <p style="margin-top:4px"><?= htmlspecialchars($order['rejection_reason']) ?></p>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-primary" onclick="reorderItems(<?= $order['id'] ?>)" style="margin-top:12px">
          <i class="fas fa-redo"></i> Re-order Same Items
        </button>
      </div>
      <?php endif; ?>

      <!-- Items -->
      <div class="order-items-list">
        <?php foreach ($order_items as $oi): ?>
        <div class="order-item-row">
          <span>
            <strong><?= htmlspecialchars($oi['name'] ?? 'Product removed') ?></strong>
            <?php if ($oi['sugar_level']): ?> · <?= htmlspecialchars($oi['sugar_level']) ?> sugar<?php endif; ?>
            <span style="color:var(--text-muted)"> × <?= $oi['quantity'] ?></span>
          </span>
          <span><?= format_price($oi['price'] * $oi['quantity']) ?></span>
        </div>
        <?php endforeach; ?>
        <div class="order-total-row">
          <span>Total</span>
          <span style="color:var(--purple-main)"><?= format_price($order['total_amount']) ?></span>
        </div>
      </div>

      <!-- Proof of Delivery -->
      <?php if ($status === 'delivered' && $order['proof_image']): ?>
      <div style="margin-top:16px">
        <strong style="font-size:0.88rem;color:var(--purple-deep)"><i class="fas fa-image"></i> Proof of Delivery</strong>
        <br>
        <img src="../uploads/proofs/<?= htmlspecialchars($order['proof_image']) ?>" class="proof-img" alt="Proof of delivery">
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<script>
// Scroll to focused order
<?php if ($focus_order): ?>
const el = document.getElementById('order_<?= $focus_order ?>');
if (el) setTimeout(() => { el.scrollIntoView({behavior:'smooth', block:'center'}); el.style.borderColor = 'var(--purple-main)'; }, 300);
<?php endif; ?>

// Poll for status updates every 15s
setInterval(() => {
  fetch('../api/notifications.php?action=count')
    .then(r => r.json()).then(d => { if (d.count > 0) location.reload(); });
}, 15000);

// Re-order rejected items
function reorderItems(orderId) {
    const btn = event.target.closest('button');
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
    btn.disabled = true;

    const formData = new FormData();
    formData.append('order_id', orderId);

    fetch('../api/reorder.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('Items added to cart! Redirecting to checkout...');
            window.location.href = '../customer/cart.php';
        } else {
            alert('Error: ' + (data.error || 'Unable to re-order'));
            btn.innerHTML = '<i class="fas fa-redo"></i> Re-order Same Items';
            btn.disabled = false;
        }
    })
    .catch(err => {
        console.error(err);
        alert('Unable to re-order. Please try again.');
        btn.innerHTML = '<i class="fas fa-redo"></i> Re-order Same Items';
        btn.disabled = false;
    });
}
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

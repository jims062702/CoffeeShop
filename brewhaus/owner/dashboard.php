<?php
session_start();
require_once '../config/db.php';
require_auth('owner');

$store = get_store_settings($pdo);

// All-time stats
$stats = $pdo->query("
    SELECT
        COUNT(*) as total_orders,
        SUM(CASE WHEN order_status != 'rejected' THEN total_amount ELSE 0 END) as total_revenue,
        SUM(CASE WHEN order_status = 'delivered' THEN total_amount ELSE 0 END) as delivered_revenue,
        SUM(CASE WHEN order_status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN order_status = 'waiting' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN order_status = 'delivered' THEN 1 ELSE 0 END) as delivered
    FROM orders
")->fetch();

$total_customers = $pdo->query("SELECT COUNT(*) FROM users WHERE role='customer' AND email_verified=1")->fetchColumn();
$total_products  = $pdo->query("SELECT COUNT(*) FROM products WHERE is_active=1")->fetchColumn();
$total_reviews   = $pdo->query("SELECT COUNT(*) FROM reviews WHERE status='pending'")->fetchColumn();

// Monthly revenue (last 6 months)
$monthly = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%b %Y') as month,
           SUM(CASE WHEN order_status != 'rejected' THEN total_amount ELSE 0 END) as revenue,
           COUNT(*) as orders
    FROM orders
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY MIN(created_at)
")->fetchAll();

// Recent orders
$recent = $pdo->query("
    SELECT o.*, u.name as customer_name FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    ORDER BY o.created_at DESC LIMIT 8
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Owner Dashboard — BrewHaus</title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
/* Page Load Animation */
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes shimmer { 0% { background-position: -1000px 0; } 100% { background-position: 1000px 0; } }
body.page-loaded { animation: fadeIn 0.6s ease-out; }
#skeletonLoader { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: white; display: flex; align-items: center; justify-content: center; z-index: 9999; opacity: 1; transition: opacity 0.5s ease-out; }
#skeletonLoader.fade-out { opacity: 0; pointer-events: none; }
.skeleton-item { background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%); background-size: 1000px 100%; animation: shimmer 2s infinite; border-radius: 8px; margin-bottom: 20px; }
.skeleton-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; }
.skeleton-grid .skeleton-item { height: 120px; margin-bottom: 0; }
</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader" style="background:var(--cream)">
  <div style="width:100%;padding:40px">
    <div class="skeleton-item" style="height:150px;margin-bottom:30px"></div>
    <div class="skeleton-grid">
      <div class="skeleton-item" style="height:120px"></div>
      <div class="skeleton-item" style="height:120px"></div>
      <div class="skeleton-item" style="height:120px"></div>
      <div class="skeleton-item" style="height:120px"></div>
    </div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_owner.php'; ?>
  <div class="dashboard-main">
    <div class="dash-header">
      <div class="dash-header-title">Owner Dashboard</div>
      <div style="display:flex;align-items:center;gap:10px">
        <span style="font-size:0.85rem;color:var(--text-muted)"><?= date('l, F j, Y') ?></span>
        <a href="../auth/logout.php" class="btn btn-sm" style="background:var(--danger);color:white"><i class="fas fa-sign-out-alt"></i> Logout</a>
      </div>
    </div>

    <div class="dash-content">
      <!-- Welcome -->
      <div style="background:linear-gradient(135deg,var(--purple-deep),var(--purple-main));border-radius:var(--radius-xl);padding:32px;margin-bottom:28px;color:white;position:relative;overflow:hidden">
        <div style="position:absolute;right:32px;top:50%;transform:translateY(-50%);font-size:6rem;opacity:0.15">☕</div>
        <h2 style="color:white;font-size:1.8rem;margin-bottom:6px">Welcome back, <?= htmlspecialchars(explode(' ', $_SESSION['name'])[0]) ?>!</h2>
        <p style="opacity:0.8;margin-bottom:20px">Here's your store overview</p>
        <div style="display:flex;gap:24px;flex-wrap:wrap">
          <div><div style="font-size:1.6rem;font-weight:800"><?= format_price($stats['total_revenue'] ?? 0) ?></div><div style="opacity:0.7;font-size:0.85rem">Total Revenue</div></div>
          <div style="border-left:1px solid rgba(255,255,255,0.3);padding-left:24px"><div style="font-size:1.6rem;font-weight:800"><?= $stats['total_orders'] ?></div><div style="opacity:0.7;font-size:0.85rem">Total Orders</div></div>
          <div style="border-left:1px solid rgba(255,255,255,0.3);padding-left:24px"><div style="font-size:1.6rem;font-weight:800"><?= $total_customers ?></div><div style="opacity:0.7;font-size:0.85rem">Customers</div></div>
        </div>
      </div>

      <!-- Metric Cards -->
      <div class="metrics-grid stagger" style="margin-bottom:28px">
        <div class="metric-card">
          <div class="metric-icon gold"><i class="fas fa-peso-sign"></i></div>
          <div class="metric-value" style="font-size:1.3rem"><?= format_price($stats['total_revenue'] ?? 0) ?></div>
          <div class="metric-label">All-time Revenue</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon purple"><i class="fas fa-shopping-bag"></i></div>
          <div class="metric-value"><?= $stats['total_orders'] ?></div>
          <div class="metric-label">Total Orders</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon green"><i class="fas fa-users"></i></div>
          <div class="metric-value"><?= $total_customers ?></div>
          <div class="metric-label">Customers</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon blue"><i class="fas fa-box"></i></div>
          <div class="metric-value"><?= $total_products ?></div>
          <div class="metric-label">Active Products</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon green"><i class="fas fa-check-double"></i></div>
          <div class="metric-value"><?= $stats['delivered'] ?></div>
          <div class="metric-label">Delivered</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon red"><i class="fas fa-times-circle"></i></div>
          <div class="metric-value"><?= $stats['rejected'] ?></div>
          <div class="metric-label">Rejected</div>
        </div>
        <?php if ($stats['pending'] > 0): ?>
        <div class="metric-card" style="border-color:var(--warning)">
          <div class="metric-icon" style="background:#fffbeb;color:var(--warning)"><i class="fas fa-clock"></i></div>
          <div class="metric-value" style="color:var(--warning)"><?= $stats['pending'] ?></div>
          <div class="metric-label">Pending Orders</div>
        </div>
        <?php endif; ?>
        <?php if ($total_reviews > 0): ?>
        <div class="metric-card" style="border-color:var(--info)">
          <div class="metric-icon blue"><i class="fas fa-star"></i></div>
          <div class="metric-value" style="color:var(--info)"><?= $total_reviews ?></div>
          <div class="metric-label">Reviews Pending</div>
        </div>
        <?php endif; ?>
      </div>

      <!-- Revenue Chart -->
      <div style="background:white;border-radius:var(--radius-xl);padding:24px;margin-bottom:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:20px">Monthly Revenue (Last 6 Months)</h3>
        <canvas id="revenueChart" height="70"></canvas>
      </div>

      <!-- Quick Actions -->
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:16px;margin-bottom:28px">
        <a href="reviews.php" class="metric-card" style="text-decoration:none;text-align:center;cursor:pointer">
          <div class="metric-icon gold" style="margin:0 auto 12px"><i class="fas fa-star"></i></div>
          <div style="font-weight:700;color:var(--purple-deep)">Manage Reviews</div>
          <?php if ($total_reviews > 0): ?><div style="font-size:0.8rem;color:var(--warning);margin-top:4px"><?= $total_reviews ?> pending</div><?php endif; ?>
        </a>
        <a href="staff.php" class="metric-card" style="text-decoration:none;text-align:center;cursor:pointer">
          <div class="metric-icon purple" style="margin:0 auto 12px"><i class="fas fa-users-cog"></i></div>
          <div style="font-weight:700;color:var(--purple-deep)">Manage Staff</div>
        </a>
        <a href="settings.php" class="metric-card" style="text-decoration:none;text-align:center;cursor:pointer">
          <div class="metric-icon blue" style="margin:0 auto 12px"><i class="fas fa-cog"></i></div>
          <div style="font-weight:700;color:var(--purple-deep)">Store Settings</div>
        </a>
        <a href="reports.php" class="metric-card" style="text-decoration:none;text-align:center;cursor:pointer">
          <div class="metric-icon green" style="margin:0 auto 12px"><i class="fas fa-chart-line"></i></div>
          <div style="font-weight:700;color:var(--purple-deep)">Full Reports</div>
        </a>
      </div>

      <!-- Recent Orders -->
      <div style="background:white;border-radius:var(--radius-xl);padding:24px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
          <h3 style="font-size:1.05rem;color:var(--purple-deep)">Recent Orders</h3>
          <a href="reports.php" class="btn btn-sm btn-outline">View Reports</a>
        </div>
        <div style="overflow-x:auto">
          <table class="data-table">
            <thead><tr><th>Order</th><th>Customer</th><th>Total</th><th>Payment</th><th>Status</th><th>Date</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $r): ?>
            <tr>
              <td><strong>#<?= str_pad($r['id'],5,'0',STR_PAD_LEFT) ?></strong></td>
              <td><?= htmlspecialchars($r['customer_name'] ?? 'N/A') ?></td>
              <td><strong><?= format_price($r['total_amount']) ?></strong></td>
              <td style="text-transform:uppercase;font-size:0.82rem;font-weight:700"><?= $r['payment_method'] ?></td>
              <td><span class="status-badge status-<?= $r['order_status'] ?>"><?= ucwords(str_replace('_',' ',$r['order_status'])) ?></span></td>
              <td style="font-size:0.82rem;color:var(--text-muted)"><?= date('M j, g:i A', strtotime($r['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
new Chart(document.getElementById('revenueChart'), {
  type: 'line',
  data: {
    labels: <?= json_encode(array_column($monthly, 'month')) ?>,
    datasets: [{
      label: 'Revenue (₱)',
      data: <?= json_encode(array_column($monthly, 'revenue')) ?>,
      borderColor: '#6B3FA0', backgroundColor: 'rgba(107,63,160,0.1)',
      tension: 0.4, fill: true, pointRadius: 5, pointBackgroundColor: '#6B3FA0'
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false } },
    scales: { y: { beginAtZero: true, ticks: { callback: v => '₱' + v.toLocaleString() } } }
  }
});

// Owner Notification Sound - Customizable and Louder
const OWNER_SOUND_CONFIG = {
  volume: 3,  // Increased from 0.35 - 0.0 to 1.0
  frequencies: [1200, 600],
  duration: 0.15,
  type: 'premium'  // 'premium', 'gentle', 'notification'
};

let lastOwnerNotifCount = 0;
function playOwnerNotificationSound(config = OWNER_SOUND_CONFIG) {
  try {
    const audioContext = new (window.AudioContext || window.webkitAudioContext)();
    const now = audioContext.currentTime;
    
    if (config.type === 'premium') {
      // Premium two-tone notification
      const osc = audioContext.createOscillator();
      const gain = audioContext.createGain();
      
      osc.connect(gain);
      gain.connect(audioContext.destination);
      
      osc.frequency.setValueAtTime(config.frequencies[0], now);
      osc.frequency.exponentialRampToValueAtTime(config.frequencies[1], now + 0.15);
      
      gain.gain.setValueAtTime(config.volume, now);
      gain.gain.exponentialRampToValueAtTime(0.01, now + config.duration);
      
      osc.type = 'sine';
      osc.start(now);
      osc.stop(now + config.duration);
    }
    else if (config.type === 'notification') {
      // Quick notification tone
      for(let i = 0; i < 2; i++) {
        const osc = audioContext.createOscillator();
        const gain = audioContext.createGain();
        
        osc.connect(gain);
        gain.connect(audioContext.destination);
        
        const startTime = now + (i * 0.08);
        osc.frequency.setValueAtTime(1000 - (i * 200), startTime);
        
        gain.gain.setValueAtTime(config.volume, startTime);
        gain.gain.exponentialRampToValueAtTime(0.01, startTime + 0.1);
        
        osc.type = 'sine';
        osc.start(startTime);
        osc.stop(startTime + 0.1);
      }
    }
    else if (config.type === 'gentle') {
      // Soft gentle chime
      const osc = audioContext.createOscillator();
      const gain = audioContext.createGain();
      
      osc.connect(gain);
      gain.connect(audioContext.destination);
      
      osc.frequency.setValueAtTime(900, now);
      osc.frequency.exponentialRampToValueAtTime(500, now + 0.2);
      
      gain.gain.setValueAtTime(config.volume * 0.8, now);
      gain.gain.exponentialRampToValueAtTime(0.01, now + 0.2);
      
      osc.type = 'sine';
      osc.start(now);
      osc.stop(now + 0.2);
    }
  } catch (e) {
    console.log('Audio not available');
  }
}

// Real-time notification checking - every 8 seconds for faster updates
const ownerNotifInterval = setInterval(() => {
  fetch('../api/notifications.php?action=count').then(r=>r.json()).then(d=>{
    if(d.count > lastOwnerNotifCount && d.count > 0) {
      playOwnerNotificationSound();
    }
    lastOwnerNotifCount = d.count;
  });
}, 8000);

// Check on tab focus for immediate updates
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) {
    fetch('../api/notifications.php?action=count').then(r=>r.json()).then(d=>{
      if(d.count > lastOwnerNotifCount && d.count > 0) {
        playOwnerNotificationSound();
      }
      lastOwnerNotifCount = d.count;
    });
  }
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

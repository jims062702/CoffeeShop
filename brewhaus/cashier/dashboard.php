<?php
session_start();
require_once '../config/db.php';
require_auth('cashier');

$store = get_store_settings($pdo);
$filter = $_GET['filter'] ?? 'month';
$date = $_GET['date'] ?? date('Y-m');

// Build date condition
if ($filter === 'day') {
    $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
    $cond = "DATE(o.created_at) = '$day'";
} else {
    $month = preg_match('/^\d{4}-\d{2}$/', $date) ? $date : date('Y-m');
    $cond = "DATE_FORMAT(o.created_at, '%Y-%m') = '$month'";
}

$stats_q = $pdo->query("
    SELECT
        COUNT(*) as total_orders,
        SUM(CASE WHEN order_status != 'rejected' THEN total_amount ELSE 0 END) as total_income,
        SUM(CASE WHEN order_status IN ('preparing','in_transit','delivered') THEN 1 ELSE 0 END) as total_accepted,
        SUM(CASE WHEN order_status = 'rejected' THEN 1 ELSE 0 END) as total_rejected,
        SUM(CASE WHEN order_status = 'preparing' THEN 1 ELSE 0 END) as total_preparing,
        SUM(CASE WHEN order_status = 'in_transit' THEN 1 ELSE 0 END) as total_in_transit,
        SUM(CASE WHEN order_status = 'delivered' THEN 1 ELSE 0 END) as total_delivered,
        SUM(CASE WHEN order_status = 'waiting' THEN 1 ELSE 0 END) as total_waiting
    FROM orders o WHERE $cond
")->fetch();

// Recent orders
$recent = $pdo->query("SELECT o.*, u.name as customer_name FROM orders o LEFT JOIN users u ON u.id = o.user_id ORDER BY o.created_at DESC LIMIT 5")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?> Cashier</title>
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
  <div style="width:100%;max-width:1400px;padding:40px">
    <div class="skeleton-grid">
      <div class="skeleton-item" style="height:120px"></div>
      <div class="skeleton-item" style="height:120px"></div>
      <div class="skeleton-item" style="height:120px"></div>
      <div class="skeleton-item" style="height:120px"></div>
    </div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_cashier.php'; ?>
  <div class="dashboard-main">
    <div class="dash-header">
      <div class="dash-header-title">Cashier Dashboard</div>
      <div style="display:flex;align-items:center;gap:12px">
        <form method="GET" style="display:flex;gap:8px;align-items:center">
          <select name="filter" class="form-control form-select" style="width:auto;padding:8px 36px 8px 12px" onchange="this.form.submit()">
            <option value="day" <?= $filter==='day'?'selected':'' ?>>By Day</option>
            <option value="month" <?= $filter==='month'?'selected':'' ?>>By Month</option>
          </select>
          <?php if ($filter === 'day'): ?>
            <input type="date" name="date" class="form-control" style="width:auto" value="<?= htmlspecialchars($day ?? date('Y-m-d')) ?>" onchange="this.form.submit()">
          <?php else: ?>
            <input type="month" name="date" class="form-control" style="width:auto" value="<?= htmlspecialchars($month ?? date('Y-m')) ?>" onchange="this.form.submit()">
          <?php endif; ?>
        </form>
        <a href="../auth/logout.php" class="btn btn-sm" style="background:var(--danger);color:white"><i class="fas fa-sign-out-alt"></i> Logout</a>
      </div>
    </div>

    <div class="dash-content">
      <!-- Metric Cards -->
      <div class="metrics-grid stagger">
        <div class="metric-card">
          <div class="metric-icon purple"><i class="fas fa-shopping-bag"></i></div>
          <div class="metric-value"><?= number_format($stats_q['total_orders']) ?></div>
          <div class="metric-label">Total Orders</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon gold"><i class="fas fa-peso-sign"></i></div>
          <div class="metric-value" style="font-size:1.5rem"><?= format_price($stats_q['total_income'] ?? 0) ?></div>
          <div class="metric-label">Total Income</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon green"><i class="fas fa-check-circle"></i></div>
          <div class="metric-value"><?= number_format($stats_q['total_accepted']) ?></div>
          <div class="metric-label">Accepted</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon red"><i class="fas fa-times-circle"></i></div>
          <div class="metric-value"><?= number_format($stats_q['total_rejected']) ?></div>
          <div class="metric-label">Rejected</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon blue"><i class="fas fa-coffee"></i></div>
          <div class="metric-value"><?= number_format($stats_q['total_preparing']) ?></div>
          <div class="metric-label">Preparing</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon purple"><i class="fas fa-motorcycle"></i></div>
          <div class="metric-value"><?= number_format($stats_q['total_in_transit']) ?></div>
          <div class="metric-label">In Transit</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon green"><i class="fas fa-box-open"></i></div>
          <div class="metric-value"><?= number_format($stats_q['total_delivered']) ?></div>
          <div class="metric-label">Delivered</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon gold"><i class="fas fa-clock"></i></div>
          <div class="metric-value"><?= number_format($stats_q['total_waiting']) ?></div>
          <div class="metric-label">Waiting</div>
        </div>
      </div>

      <!-- Chart -->
      <div style="background:white;border-radius:var(--radius-lg);padding:24px;margin-bottom:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <h3 style="font-size:1.1rem;color:var(--purple-deep);margin-bottom:20px">Order Status Overview</h3>
        <canvas id="statusChart" height="80"></canvas>
      </div>

      <!-- Recent Orders -->
      <div style="background:white;border-radius:var(--radius-lg);padding:24px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
          <h3 style="font-size:1.1rem;color:var(--purple-deep)">Recent Orders</h3>
          <a href="orders.php" class="btn btn-sm btn-outline">View All</a>
        </div>
        <table class="data-table">
          <thead><tr>
            <th>Order</th><th>Customer</th><th>Amount</th><th>Payment</th><th>Status</th><th>Time</th>
          </tr></thead>
          <tbody>
          <?php foreach ($recent as $r): ?>
          <tr>
            <td><strong>#<?= str_pad($r['id'],5,'0',STR_PAD_LEFT) ?></strong></td>
            <td><?= htmlspecialchars($r['customer_name'] ?? 'N/A') ?></td>
            <td><strong><?= format_price($r['total_amount']) ?></strong></td>
            <td><span style="text-transform:uppercase;font-weight:700;font-size:0.82rem"><?= $r['payment_method'] ?></span></td>
            <td><span class="status-badge status-<?= $r['order_status'] ?>"><?= ucwords(str_replace('_',' ',$r['order_status'])) ?></span></td>
            <td style="font-size:0.82rem;color:var(--text-muted)"><?= date('M j, g:i A', strtotime($r['created_at'])) ?></td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($recent)): ?>
          <tr><td colspan="6" style="text-align:center;padding:40px;color:var(--text-muted)">No orders yet</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
const ctx = document.getElementById('statusChart').getContext('2d');
new Chart(ctx, {
  type: 'doughnut',
  data: {
    labels: ['Waiting', 'Preparing', 'In Transit', 'Delivered', 'Rejected'],
    datasets: [{
      data: [
        <?= $stats_q['total_waiting'] ?>, <?= $stats_q['total_preparing'] ?>,
        <?= $stats_q['total_in_transit'] ?>, <?= $stats_q['total_delivered'] ?>,
        <?= $stats_q['total_rejected'] ?>
      ],
      backgroundColor: ['#E8A020','#3B8BD6','#2D9E6B','#6B3FA0','#D63B3B'],
      borderWidth: 0, hoverOffset: 8
    }]
  },
  options: {
    responsive: true, maintainAspectRatio: true,
    plugins: { legend: { position: 'right' } }
  }
});

// Cashier Order Notification Sound - Customizable and LOUD
const CASHIER_SOUND_CONFIG = {
  volume: 3,  // Increased from 0.4 - 0.0 to 1.0
  frequencies: [1200, 900],
  duration: 0.15,
  type: 'alert'  // 'alert', 'double-ring', 'urgent'
};

let lastOrderCount = 0;
function playOrderSound(config = CASHIER_SOUND_CONFIG) {
  try {
    const audioContext = new (window.AudioContext || window.webkitAudioContext)();
    const now = audioContext.currentTime;
    
    if (config.type === 'double-ring') {
      // Double ring sound for urgent alerts
      for(let i=0; i<2; i++) {
        const osc = audioContext.createOscillator();
        const gain = audioContext.createGain();
        
        osc.connect(gain);
        gain.connect(audioContext.destination);
        
        const startTime = now + (i * 0.15);
        osc.frequency.setValueAtTime(1000 + (i * 200), startTime);
        osc.frequency.exponentialRampToValueAtTime(700 + (i * 150), startTime + 0.12);
        
        gain.gain.setValueAtTime(config.volume, startTime);
        gain.gain.exponentialRampToValueAtTime(0.01, startTime + 0.12);
        
        osc.type = 'sine';
        osc.start(startTime);
        osc.stop(startTime + 0.12);
      }
    }
    else if (config.type === 'alert') {
      // Sharp alert sound
      const osc = audioContext.createOscillator();
      const gain = audioContext.createGain();
      
      osc.connect(gain);
      gain.connect(audioContext.destination);
      
      osc.frequency.setValueAtTime(config.frequencies[0], now);
      osc.frequency.exponentialRampToValueAtTime(config.frequencies[1], now + 0.1);
      
      gain.gain.setValueAtTime(config.volume, now);
      gain.gain.exponentialRampToValueAtTime(0.01, now + config.duration);
      
      osc.type = 'sine';
      osc.start(now);
      osc.stop(now + config.duration);
    }
    else if (config.type === 'urgent') {
      // Very urgent triple tone
      for(let i=0; i<3; i++) {
        const osc = audioContext.createOscillator();
        const gain = audioContext.createGain();
        
        osc.connect(gain);
        gain.connect(audioContext.destination);
        
        const startTime = now + (i * 0.1);
        osc.frequency.setValueAtTime(1100 + (i * 100), startTime);
        
        gain.gain.setValueAtTime(config.volume, startTime);
        gain.gain.exponentialRampToValueAtTime(0.01, startTime + 0.08);
        
        osc.type = 'sine';
        osc.start(startTime);
        osc.stop(startTime + 0.08);
      }
    }
  } catch (e) {
    console.log('Audio not available');
  }
}

// Real-time order checking - every 5 seconds for faster updates
const orderCheckInterval = setInterval(() => {
  fetch('../api/notifications.php?action=count').then(r=>r.json()).then(d=>{
    if(d.count>0) { 
      document.title = '('+d.count+') Dashboard — BrewHaus Cashier';
      if(d.count > lastOrderCount) {
        playOrderSound();
      }
    } else {
      document.title = 'Dashboard — BrewHaus Cashier';
    }
    lastOrderCount = d.count;
  });
}, 5000);

// Check on tab focus
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) {
    fetch('../api/notifications.php?action=count').then(r=>r.json()).then(d=>{
      if(d.count>lastOrderCount && d.count>0) playOrderSound();
      lastOrderCount = d.count;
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

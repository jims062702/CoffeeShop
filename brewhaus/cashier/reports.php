<?php
session_start();
require_once '../config/db.php';
require_auth('cashier');

$store = get_store_settings($pdo);
$period = $_GET['period'] ?? 'month';
$from   = $_GET['from']   ?? date('Y-m-01');
$to     = $_GET['to']     ?? date('Y-m-d');

if ($period === 'month') {
    $from = date('Y-m-01');
    $to   = date('Y-m-t');
} elseif ($period === 'week') {
    $from = date('Y-m-d', strtotime('monday this week'));
    $to   = date('Y-m-d');
} elseif ($period === 'today') {
    $from = $to = date('Y-m-d');
}

// Summary stats
$summary = $pdo->prepare("
    SELECT
        COUNT(*) as total_orders,
        SUM(CASE WHEN order_status != 'rejected' THEN total_amount ELSE 0 END) as revenue,
        SUM(CASE WHEN order_status = 'delivered' THEN total_amount ELSE 0 END) as delivered_revenue,
        SUM(CASE WHEN order_status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        AVG(CASE WHEN order_status != 'rejected' THEN total_amount ELSE NULL END) as avg_order
    FROM orders WHERE DATE(created_at) BETWEEN ? AND ?
");
$summary->execute([$from, $to]);
$s = $summary->fetch();

// Daily revenue for chart
$daily = $pdo->prepare("
    SELECT DATE(created_at) as day, SUM(total_amount) as revenue, COUNT(*) as orders
    FROM orders WHERE DATE(created_at) BETWEEN ? AND ? AND order_status != 'rejected'
    GROUP BY DATE(created_at) ORDER BY day
");
$daily->execute([$from, $to]);
$daily_data = $daily->fetchAll();

// Category breakdown
$cat_data = $pdo->prepare("
    SELECT p.category, SUM(oi.quantity * oi.price) as revenue, SUM(oi.quantity) as qty
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    JOIN products p ON p.id = oi.product_id
    WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.order_status != 'rejected'
    GROUP BY p.category
");
$cat_data->execute([$from, $to]);
$cats = $cat_data->fetchAll();

// Top products
$top = $pdo->prepare("
    SELECT p.name, p.category, SUM(oi.quantity) as sold, SUM(oi.quantity * oi.price) as revenue
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    JOIN products p ON p.id = oi.product_id
    WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.order_status != 'rejected'
    GROUP BY p.id ORDER BY sold DESC LIMIT 10
");
$top->execute([$from, $to]);
$top_prods = $top->fetchAll();

// All orders table
$all_orders = $pdo->prepare("
    SELECT 
        o.id,
        o.user_id,
        o.total_amount,
        o.payment_method,
        o.order_status,
        o.created_at,
        u.name as customer_name,
        oi.product_name,
        oi.quantity,
        oi.price,
        (oi.quantity * oi.price) as item_total
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    LEFT JOIN order_items oi ON oi.order_id = o.id
    WHERE DATE(o.created_at) BETWEEN ? AND ?
    ORDER BY o.created_at DESC, o.id, oi.id
");
$all_orders->execute([$from, $to]);
$raw_orders = $all_orders->fetchAll();

// Group orders by ID
$orders_list = [];
$current_order_id = null;
foreach ($raw_orders as $row) {
    if ($current_order_id !== $row['id']) {
        $current_order_id = $row['id'];
        $orders_list[$row['id']] = [
            'order' => $row,
            'items' => []
        ];
    }
    if ($row['product_name']) {
        $orders_list[$row['id']]['items'][] = $row;
    }
}

$chart_labels = json_encode(array_column($daily_data, 'day'));
$chart_revenue = json_encode(array_column($daily_data, 'revenue'));
$cat_labels = json_encode(array_column($cats, 'category'));
$cat_revenues = json_encode(array_column($cats, 'revenue'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?> Cashier</title>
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
</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader" style="background:var(--cream)">
  <div style="width:100%;padding:40px">
    <div class="skeleton-item" style="height:300px"></div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_cashier.php'; ?>
  <div class="dashboard-main">
    <div class="dash-header">
      <div class="dash-header-title">Reports</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <!-- Period shortcuts -->
        <?php foreach (['today'=>'Today','week'=>'This Week','month'=>'This Month','custom'=>'Custom'] as $k=>$v): ?>
          <a href="?period=<?= $k ?>" class="btn btn-sm <?= $period===$k?'btn-primary':'btn-cream' ?>"><?= $v ?></a>
        <?php endforeach; ?>
        <?php if ($period === 'custom'): ?>
        <form method="GET" style="display:flex;gap:8px">
          <input type="hidden" name="period" value="custom">
          <input type="date" name="from" class="form-control" style="width:auto" value="<?= $from ?>">
          <input type="date" name="to"   class="form-control" style="width:auto" value="<?= $to ?>">
          <button class="btn btn-primary btn-sm">Go</button>
        </form>
        <?php endif; ?>
        <a href="?period=<?= $period ?>&from=<?= $from ?>&to=<?= $to ?>&export=csv" class="btn btn-sm btn-gold"><i class="fas fa-download"></i> Export CSV</a>
      </div>
    </div>

    <div class="dash-content">
      <div style="margin-bottom:6px;font-size:0.85rem;color:var(--text-muted)">
        Showing: <strong><?= date('M j, Y', strtotime($from)) ?></strong> — <strong><?= date('M j, Y', strtotime($to)) ?></strong>
      </div>

      <!-- Summary -->
      <div class="metrics-grid stagger" style="margin-bottom:28px">
        <div class="metric-card">
          <div class="metric-icon gold"><i class="fas fa-peso-sign"></i></div>
          <div class="metric-value" style="font-size:1.5rem"><?= format_price($s['revenue'] ?? 0) ?></div>
          <div class="metric-label">Total Revenue</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon purple"><i class="fas fa-shopping-bag"></i></div>
          <div class="metric-value"><?= $s['total_orders'] ?></div>
          <div class="metric-label">Total Orders</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon green"><i class="fas fa-box-open"></i></div>
          <div class="metric-value"><?= format_price($s['delivered_revenue'] ?? 0) ?></div>
          <div class="metric-label">Delivered Revenue</div>
        </div>
        <div class="metric-card">
          <div class="metric-icon blue"><i class="fas fa-receipt"></i></div>
          <div class="metric-value" style="font-size:1.4rem"><?= format_price($s['avg_order'] ?? 0) ?></div>
          <div class="metric-label">Avg Order Value</div>
        </div>
      </div>

      <!-- Charts Row -->
      <div style="display:grid;grid-template-columns:2fr 1fr;gap:24px;margin-bottom:28px">
        <div style="background:white;border-radius:var(--radius-lg);padding:24px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
          <h3 style="font-size:1rem;color:var(--purple-deep);margin-bottom:16px">Daily Revenue</h3>
          <canvas id="revenueChart"></canvas>
        </div>
        <div style="background:white;border-radius:var(--radius-lg);padding:24px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
          <h3 style="font-size:1rem;color:var(--purple-deep);margin-bottom:16px">Sales by Category</h3>
          <canvas id="catChart"></canvas>
        </div>
      </div>

      <!-- Top Products -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:28px">
        <div style="background:white;border-radius:var(--radius-lg);padding:24px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
          <h3 style="font-size:1rem;color:var(--purple-deep);margin-bottom:16px">🏆 Top Products</h3>
          <?php if (empty($top_prods)): ?>
            <p style="color:var(--text-muted);text-align:center;padding:20px">No data</p>
          <?php else: ?>
            <?php foreach ($top_prods as $i => $tp): ?>
            <div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--border)">
              <div style="width:28px;height:28px;border-radius:50%;background:var(--purple-pale);color:var(--purple-main);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:0.8rem;flex-shrink:0"><?= $i+1 ?></div>
              <div style="flex:1;min-width:0">
                <div style="font-weight:700;font-size:0.9rem;color:var(--purple-deep);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($tp['name']) ?></div>
                <div style="font-size:0.75rem;color:var(--text-muted)"><?= $tp['category'] ?></div>
              </div>
              <div style="text-align:right;flex-shrink:0">
                <div style="font-weight:800;color:var(--purple-main);font-size:0.9rem"><?= $tp['sold'] ?> sold</div>
                <div style="font-size:0.75rem;color:var(--text-muted)"><?= format_price($tp['revenue']) ?></div>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <!-- Category Table -->
        <div style="background:white;border-radius:var(--radius-lg);padding:24px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
          <h3 style="font-size:1rem;color:var(--purple-deep);margin-bottom:16px">📂 Category Revenue</h3>
          <table class="data-table">
            <thead><tr><th>Category</th><th>Sold</th><th>Revenue</th></tr></thead>
            <tbody>
            <?php foreach ($cats as $c): ?>
            <tr>
              <td><strong><?= htmlspecialchars($c['category']) ?></strong></td>
              <td><?= $c['qty'] ?> items</td>
              <td><strong><?= format_price($c['revenue']) ?></strong></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($cats)): ?>
              <tr><td colspan="3" style="text-align:center;color:var(--text-muted);padding:20px">No data</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Orders Table -->
      <div style="background:white;border-radius:var(--radius-xl);padding:24px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <h3 style="font-size:1rem;color:var(--purple-deep);margin-bottom:16px">All Orders (<?= count($orders_list) ?>)</h3>
        <div style="overflow-x:auto">
          <table class="data-table" id="ordersTable">
            <thead><tr>
              <th>Order ID</th><th>Customer</th><th>Product</th><th>Item Price</th><th>Qty</th><th>Item Total</th><th>Order Total</th><th>Payment</th><th>Status</th><th>Date</th>
            </tr></thead>
            <tbody>
            <?php foreach ($orders_list as $order_id => $order_data): ?>
              <?php $o = $order_data['order']; ?>
              <?php $items = $order_data['items']; ?>
              <?php foreach ($items as $idx => $item): ?>
              <tr>
                <?php if ($idx === 0): ?>
                  <td rowspan="<?= count($items) ?>"><strong>#<?= str_pad($o['id'],5,'0',STR_PAD_LEFT) ?></strong></td>
                  <td rowspan="<?= count($items) ?>"><?= htmlspecialchars($o['customer_name'] ?? 'N/A') ?></td>
                <?php endif; ?>
                <td><?= htmlspecialchars($item['product_name'] ?? 'N/A') ?></td>
                <td style="text-align:center">₱<?= number_format($item['price'], 2) ?></td>
                <td style="text-align:center"><?= $item['quantity'] ?></td>
                <td style="text-align:right"><strong>₱<?= number_format($item['item_total'], 2) ?></strong></td>
                <?php if ($idx === 0): ?>
                  <td rowspan="<?= count($items) ?>"><strong><?= format_price($o['total_amount']) ?></strong></td>
                  <td rowspan="<?= count($items) ?>"><span style="text-transform:uppercase;font-size:0.8rem;font-weight:700"><?= $o['payment_method'] ?></span></td>
                  <td rowspan="<?= count($items) ?>"><span class="status-badge status-<?= $o['order_status'] ?>"><?= ucwords(str_replace('_',' ',$o['order_status'])) ?></span></td>
                  <td rowspan="<?= count($items) ?>" style="font-size:0.82rem;color:var(--text-muted)"><?= date('M j, Y g:i A', strtotime($o['created_at'])) ?></td>
                <?php endif; ?>
              </tr>
              <?php endforeach; ?>
            <?php endforeach; ?>
            <?php if (empty($orders_list)): ?>
              <tr><td colspan="10" style="text-align:center;color:var(--text-muted);padding:40px">No orders in this period</td></tr>
            <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="brewhaus_report_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order ID','Customer','Total','Payment Method','Status','Date']);
    foreach ($orders_list as $o) {
        fputcsv($out, [
            str_pad($o['id'],5,'0',STR_PAD_LEFT),
            $o['customer_name'] ?? 'N/A',
            $o['total_amount'],
            $o['payment_method'],
            $o['order_status'],
            $o['created_at']
        ]);
    }
    fclose($out);
    exit;
}
?>

<script>
// Revenue Chart
new Chart(document.getElementById('revenueChart'), {
  type: 'bar',
  data: {
    labels: <?= $chart_labels ?>,
    datasets: [{
      label: 'Revenue (₱)', data: <?= $chart_revenue ?>,
      backgroundColor: 'rgba(107,63,160,0.8)', borderRadius: 6,
      borderSkipped: false
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { display: false } },
    scales: { y: { beginAtZero: true, ticks: { callback: v => '₱' + v.toLocaleString() } } }
  }
});

// Category Chart
new Chart(document.getElementById('catChart'), {
  type: 'doughnut',
  data: {
    labels: <?= $cat_labels ?>,
    datasets: [{
      data: <?= $cat_revenues ?>,
      backgroundColor: ['#6B3FA0','#3B8BD6','#2D9E6B','#E8A020'],
      borderWidth: 0, hoverOffset: 6
    }]
  },
  options: { responsive: true, plugins: { legend: { position: 'bottom', labels: { font: { size: 11 } } } } }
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

<?php
session_start();
require_once '../config/db.php';
require_auth('cashier');

$store = get_store_settings($pdo);
$status_filter = $_GET['status'] ?? 'all';

// ── Handle status update actions ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $order_id = (int)$_POST['order_id'];

    $stmt = $pdo->prepare("SELECT o.*, u.id as customer_id, u.name as customer_name FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();

    if ($order) {
        $order_num = str_pad($order_id, 5, '0', STR_PAD_LEFT);

        switch ($_POST['action']) {

            case 'verify_receipt':
                // Cashier verified receipt → accept the order → start preparing
                $pdo->prepare("UPDATE orders SET payment_status='verified', order_status='preparing' WHERE id=?")
                    ->execute([$order_id]);
                create_notification($pdo, $order['customer_id'],
                    'Payment Verified — Order Accepted! ✅',
                    'Your payment for Order #'.$order_num.' was verified. We are now preparing your order. ☕',
                    $order_id);
                break;

            case 'reject_receipt':
                // Cashier rejects receipt — order goes back to waiting, customer must re-upload
                $reason = sanitize($_POST['reason'] ?? '');
                $pdo->prepare("UPDATE orders SET payment_status='rejected', order_status='waiting', receipt_image=NULL WHERE id=?")
                    ->execute([$order_id]);
                create_notification($pdo, $order['customer_id'],
                    'Receipt Rejected ❌',
                    'Your receipt for Order #'.$order_num.' was rejected. Reason: '.($reason ?: 'Please re-upload a valid receipt.'),
                    $order_id);
                break;

            case 'accept':
                // Cash on delivery — accept directly without receipt
                $pdo->prepare("UPDATE orders SET order_status='preparing', payment_status='verified' WHERE id=?")
                    ->execute([$order_id]);
                create_notification($pdo, $order['customer_id'],
                    'Order Accepted! ☕',
                    'Your Order #'.$order_num.' has been accepted and is now being prepared.',
                    $order_id);
                break;

            case 'reject':
                $reason = sanitize($_POST['reason'] ?? '');
                $pdo->prepare("UPDATE orders SET order_status='rejected', rejection_reason=? WHERE id=?")
                    ->execute([$reason, $order_id]);
                create_notification($pdo, $order['customer_id'],
                    'Order Rejected ❌',
                    'Your Order #'.$order_num.' was rejected. '.($reason ? 'Reason: '.$reason : ''),
                    $order_id);
                break;

            case 'in_transit':
                $pdo->prepare("UPDATE orders SET order_status='in_transit' WHERE id=?")->execute([$order_id]);
                create_notification($pdo, $order['customer_id'],
                    'Order On The Way! 🚗',
                    'Your Order #'.$order_num.' is now on the way to you!',
                    $order_id);
                break;

            case 'delivered':
                $proof_path = null;
                if (isset($_FILES['proof']) && $_FILES['proof']['error'] === 0) {
                    $ext = strtolower(pathinfo($_FILES['proof']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                        $proof_path = uniqid('proof_').'.'.$ext;
                        if (!is_dir(UPLOAD_DIR.'proofs/')) mkdir(UPLOAD_DIR.'proofs/', 0755, true);
                        move_uploaded_file($_FILES['proof']['tmp_name'], UPLOAD_DIR.'proofs/'.$proof_path);
                    }
                }
                $pdo->prepare("UPDATE orders SET order_status='delivered', proof_image=? WHERE id=?")
                    ->execute([$proof_path, $order_id]);
                create_notification($pdo, $order['customer_id'],
                    'Order Delivered! 🎉',
                    'Your Order #'.$order_num.' has been delivered. Enjoy your drink!',
                    $order_id);
                break;
        }
        header("Location: orders.php?status=$status_filter&msg=updated");
        exit;
    }
}

// ── Build query ──────────────────────────────────────────────────────────────
$valid_filters = ['all','waiting','receipt_review','preparing','in_transit','delivered','rejected'];
if (!in_array($status_filter, $valid_filters)) $status_filter = 'all';

if ($status_filter === 'receipt_review') {
    $where = "WHERE o.payment_status = 'receipt_uploaded' AND o.order_status = 'waiting'";
} elseif ($status_filter === 'rejected') {
    $where = "WHERE o.order_status = 'rejected'";
} elseif ($status_filter === 'all') {
    $where = "";
} elseif ($status_filter === 'waiting') {
    $where = "WHERE o.order_status = 'waiting' AND o.payment_method = 'cash'";
} else {
    $where = "WHERE o.order_status = " . $pdo->quote($status_filter);
}

$orders = $pdo->query("
    SELECT o.*, u.name as customer_name, u.email as customer_email,
           COUNT(oi.id) as item_count
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    LEFT JOIN order_items oi ON oi.order_id = o.id
    $where
    GROUP BY o.id
    ORDER BY
      CASE WHEN o.payment_status='receipt_uploaded' AND o.order_status='waiting' THEN 0 ELSE 1 END,
      o.created_at DESC
")->fetchAll();

// Tab counts
$counts_raw = $pdo->query("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN payment_status='receipt_uploaded' AND order_status='waiting' THEN 1 ELSE 0 END) as receipt_review,
        SUM(CASE WHEN order_status='waiting' AND payment_method='cash' THEN 1 ELSE 0 END) as cash_waiting,
        SUM(CASE WHEN order_status='preparing'  THEN 1 ELSE 0 END) as preparing,
        SUM(CASE WHEN order_status='in_transit' THEN 1 ELSE 0 END) as in_transit,
        SUM(CASE WHEN order_status='delivered'  THEN 1 ELSE 0 END) as delivered,
        SUM(CASE WHEN order_status='rejected'   THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN order_status NOT IN ('rejected','delivered') THEN 1 ELSE 0 END) as active
    FROM orders
")->fetch();

$tab_counts = [
    'all'            => $counts_raw['active'] + $counts_raw['delivered'] + $counts_raw['rejected'],
    'receipt_review' => $counts_raw['receipt_review'],
    'waiting'        => $counts_raw['cash_waiting'],
    'preparing'      => $counts_raw['preparing'],
    'in_transit'     => $counts_raw['in_transit'],
    'delivered'      => $counts_raw['delivered'],
    'rejected'       => $counts_raw['rejected'],
];

$tab_labels = [
    'all'            => 'All Orders',
    'receipt_review' => '🧾 Review Receipts',
    'waiting'        => '💵 Cash Orders',
    'preparing'      => '☕ Preparing',
    'in_transit'     => '🚗 In Transit',
    'delivered'      => '✅ Delivered',
    'rejected'       => '❌ Rejected',
];

$pay_labels = [
    'gcash'         => ['label'=>'GCash',         'color'=>'#0070f3'],
    'paymaya'       => ['label'=>'PayMaya',        'color'=>'#00a854'],
    'bank_transfer' => ['label'=>'Bank Transfer',  'color'=>'#6B3FA0'],
    'cash'          => ['label'=>'Cash on Delivery','color'=>'#E8A020'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orders — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?> Cashier</title>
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

.receipt-card {
    border: 2px solid #fde68a; border-radius: var(--radius-md);
    background: #fffbeb; padding: 16px 18px; margin: 14px 0;
}
.receipt-thumb {
    width: 100%; max-height: 200px; object-fit: contain;
    border-radius: var(--radius-sm); border: 1.5px solid var(--border);
    cursor: pointer; transition: var(--transition);
}
.receipt-thumb:hover { transform: scale(1.02); box-shadow: var(--shadow-md); }
.pay-badge {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 4px 12px; border-radius: 20px;
    font-size: 0.78rem; font-weight: 800;
}
.receipt-actions { display: flex; gap: 10px; margin-top: 12px; flex-wrap: wrap; }
</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader" style="background:var(--cream)">
  <div style="width:100%;padding:40px">
    <div class="skeleton-item" style="height:60px"></div>
    <div class="skeleton-item" style="height:80px"></div>
    <div class="skeleton-item" style="height:200px"></div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_cashier.php'; ?>
  <div class="dashboard-main">

    <div class="dash-header">
      <div class="dash-header-title">View Orders</div>
      <div style="display:flex;align-items:center;gap:10px">
        <?php if (isset($_GET['msg'])): ?>
          <div class="alert alert-success" style="margin:0;padding:8px 16px;font-size:0.85rem">
            <i class="fas fa-check-circle"></i> Order updated!
          </div>
        <?php endif; ?>
        <?php if ($counts_raw['receipt_review'] > 0): ?>
          <div style="background:#fef9e7;border:1px solid #fde68a;border-radius:var(--radius-md);padding:8px 16px;font-size:0.85rem;font-weight:700;color:#92400e">
            <i class="fas fa-clock"></i> <?= $counts_raw['receipt_review'] ?> receipt(s) waiting for review
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="dash-content">

      <!-- Tabs -->
      <div class="tabs" style="margin-bottom:24px">
        <?php foreach ($tab_labels as $key => $label): ?>
        <a href="?status=<?= $key ?>" class="tab-btn <?= $status_filter===$key?'active':'' ?>">
          <?= $label ?>
          <?php if (!empty($tab_counts[$key])): ?>
            <span style="font-size:0.72rem;font-weight:800;margin-left:4px;padding:2px 7px;border-radius:10px;background:<?= $status_filter===$key?'var(--purple-main)':'var(--border)' ?>;color:<?= $status_filter===$key?'white':'var(--text-mid)' ?>"><?= $tab_counts[$key] ?></span>
          <?php endif; ?>
        </a>
        <?php endforeach; ?>
      </div>

      <?php if (empty($orders)): ?>
      <div style="text-align:center;padding:80px 40px;background:white;border-radius:var(--radius-xl);border:1px solid var(--border)">
        <div style="font-size:4rem;margin-bottom:16px">📭</div>
        <h3 style="color:var(--purple-deep)">No orders here</h3>
        <p style="color:var(--text-light);margin-top:8px">Check back when new orders come in</p>
      </div>
      <?php else: ?>

      <?php foreach ($orders as $order): ?>
      <?php
        $items_stmt = $pdo->prepare("SELECT oi.*, p.image FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?");
        $items_stmt->execute([$order['id']]);
        $order_items = $items_stmt->fetchAll();
        $pm = $pay_labels[$order['payment_method']] ?? ['label'=>strtoupper($order['payment_method']),'color'=>'#888'];
        $is_receipt_pending = ($order['payment_status'] === 'receipt_uploaded' && $order['order_status'] === 'waiting');
      ?>
      <div class="order-card" style="<?= $is_receipt_pending ? 'border-color:#fbbf24;box-shadow:0 0 0 3px #fef9e7' : '' ?><?= $order['order_status'] === 'rejected' ? 'opacity:0.7;border-color:#d63b3b;background:#fef2f2' : '' ?>">
        <div class="order-card-header">
          <div>
            <div class="order-id">
              <?= $is_receipt_pending ? '🔔 ' : ($order['order_status'] === 'rejected' ? '❌ ' : '') ?>Order #<?= str_pad($order['id'],5,'0',STR_PAD_LEFT) ?>
            </div>
            <div class="order-time">
              <i class="fas fa-user" style="color:var(--purple-light)"></i>
              <?= htmlspecialchars($order['customer_name'] ?? 'Unknown') ?> ·
              <?= date('M j, Y g:i A', strtotime($order['created_at'])) ?>
            </div>
          </div>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <!-- Payment method badge -->
            <span class="pay-badge" style="background:<?= $pm['color'] ?>22;color:<?= $pm['color'] ?>">
              <?= htmlspecialchars($pm['label']) ?>
            </span>
            <!-- Payment status -->
            <?php
              $ps_map = [
                'pending'          => ['⏳ Awaiting Receipt', '#E8A020'],
                'receipt_uploaded' => ['🧾 Receipt Uploaded', '#0070f3'],
                'verified'         => ['✅ Payment Verified', '#2D9E6B'],
                'rejected'         => ['❌ Receipt Rejected', '#D63B3B'],
              ];
              $ps = $ps_map[$order['payment_status']] ?? [$order['payment_status'],'#888'];
            ?>
            <span class="pay-badge" style="background:<?= $ps[1] ?>18;color:<?= $ps[1] ?>">
              <?= $ps[0] ?>
            </span>
            <!-- Order status -->
            <span class="status-badge status-<?= $order['order_status'] ?>">
              <?= ucwords(str_replace('_',' ',$order['order_status'])) ?>
            </span>
          </div>
        </div>

        <div class="order-card-body">
          <!-- Items summary -->
          <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px">
            <?php foreach ($order_items as $oi): ?>
            <span style="background:var(--purple-ghost);color:var(--purple-main);padding:4px 12px;border-radius:20px;font-size:0.82rem;font-weight:700">
              <?= htmlspecialchars($oi['product_name'] ?: 'Item') ?> ×<?= $oi['quantity'] ?>
              <?php if ($oi['sugar_level']): ?>(<?= htmlspecialchars($oi['sugar_level']) ?> sugar)<?php endif; ?>
            </span>
            <?php endforeach; ?>
          </div>
          <div style="font-size:1.1rem;font-weight:800;color:var(--purple-main)">
            <?= format_price($order['total_amount']) ?>
          </div>

          <!-- RECEIPT REVIEW PANEL -->
          <?php if ($order['receipt_image']): ?>
          <div class="receipt-card">
            <div style="font-weight:800;color:#92400e;margin-bottom:10px;font-size:0.9rem">
              <i class="fas fa-receipt"></i> Payment Receipt
              <?php if ($order['receipt_note']): ?>
                <span style="font-weight:400;color:#78716c;margin-left:8px">— "<?= htmlspecialchars($order['receipt_note']) ?>"</span>
              <?php endif; ?>
            </div>
            <?php
              $ext = strtolower(pathinfo($order['receipt_image'], PATHINFO_EXTENSION));
              $receipt_url = '../uploads/receipts/' . htmlspecialchars($order['receipt_image']);
            ?>
            <?php if ($ext === 'pdf'): ?>
              <div style="text-align:center;padding:20px;background:white;border-radius:var(--radius-sm);border:1px solid var(--border)">
                <i class="fas fa-file-pdf" style="font-size:2.5rem;color:var(--danger);display:block;margin-bottom:8px"></i>
                <a href="<?= $receipt_url ?>" target="_blank" class="btn btn-sm btn-primary">
                  <i class="fas fa-eye"></i> View PDF Receipt
                </a>
              </div>
            <?php else: ?>
              <img src="<?= $receipt_url ?>" class="receipt-thumb"
                   onclick="viewReceipt('<?= $receipt_url ?>')"
                   alt="Payment receipt">
            <?php endif; ?>

            <?php if ($is_receipt_pending): ?>
            <div class="receipt-actions">
              <form method="POST" style="flex:1" onsubmit="return confirm('Verify this receipt and accept the order?')">
                <input type="hidden" name="action"   value="verify_receipt">
                <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                <button class="btn btn-success btn-block">
                  <i class="fas fa-check-circle"></i> Verify & Accept Order
                </button>
              </form>
              <button class="btn btn-danger" style="flex:1" onclick="rejectReceipt(<?= $order['id'] ?>)">
                <i class="fas fa-times-circle"></i> Reject Receipt
              </button>
            </div>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <!-- Rejection reason -->
          <?php if ($order['order_status'] === 'rejected' && $order['rejection_reason']): ?>
          <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:var(--radius-md);padding:10px 14px;font-size:0.85rem;color:var(--danger);margin-top:10px">
            <i class="fas fa-times-circle"></i> <strong>Rejected:</strong> <?= htmlspecialchars($order['rejection_reason']) ?>
          </div>
          <?php endif; ?>
        </div>

        <div class="order-card-footer">
          <div style="font-size:0.8rem;color:var(--text-muted)">
            <?= $order['item_count'] ?> item(s) · <?= htmlspecialchars($pm['label']) ?>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($order['order_status'] === 'waiting' && $order['payment_method'] === 'cash'): ?>
              <button class="btn btn-success btn-sm" onclick="quickAction(<?= $order['id'] ?>,'accept')">
                <i class="fas fa-check"></i> Accept COD Order
              </button>
            <?php endif; ?>
            <?php if ($order['order_status'] === 'waiting'): ?>
              <button class="btn btn-danger btn-sm" onclick="rejectOrder(<?= $order['id'] ?>)">
                <i class="fas fa-times"></i> Reject Order
              </button>
            <?php elseif ($order['order_status'] === 'preparing'): ?>
              <button class="btn btn-primary btn-sm" onclick="quickAction(<?= $order['id'] ?>,'in_transit')">
                <i class="fas fa-motorcycle"></i> Mark In Transit
              </button>
            <?php elseif ($order['order_status'] === 'in_transit'): ?>
              <button class="btn btn-sm" style="background:var(--purple-main);color:white" onclick="deliverOrder(<?= $order['id'] ?>)">
                <i class="fas fa-check-double"></i> Mark Delivered
              </button>
            <?php elseif ($order['order_status'] === 'delivered'): ?>
              <span style="color:var(--success);font-weight:700;font-size:0.88rem">
                <i class="fas fa-check-circle"></i> Completed
              </span>
              <?php if ($order['proof_image']): ?>
                <a href="../uploads/proofs/<?= htmlspecialchars($order['proof_image']) ?>" target="_blank" class="btn btn-cream btn-sm">
                  <i class="fas fa-image"></i> View Proof
                </a>
              <?php endif; ?>
            <?php elseif ($order['order_status'] === 'rejected'): ?>
              <span style="color:var(--danger);font-weight:700;font-size:0.88rem">
                <i class="fas fa-times-circle"></i> Rejected / Closed
              </span>
            <?php elseif ($is_receipt_pending): ?>
              <span style="color:#E8A020;font-weight:700;font-size:0.88rem">
                <i class="fas fa-clock"></i> Awaiting receipt review above ↑
              </span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Receipt Viewer Lightbox -->
<div id="lightbox" onclick="this.style.display='none'" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.85);z-index:9999;display:none;align-items:center;justify-content:center;padding:20px;cursor:zoom-out">
  <img id="lightboxImg" style="max-width:100%;max-height:90vh;border-radius:var(--radius-md);box-shadow:0 20px 60px rgba(0,0,0,0.5)">
</div>

<!-- Reject Receipt Modal -->
<div class="modal-overlay" id="rejectReceiptModal">
  <div class="modal" style="max-width:440px">
    <div class="modal-header">
      <div class="modal-title">Reject Receipt</div>
      <button class="modal-close" onclick="closeModal('rejectReceiptModal')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action"   value="reject_receipt">
      <input type="hidden" name="order_id" id="rejectReceiptOrderId">
      <div class="modal-body">
        <div class="alert alert-warning" style="font-size:0.85rem">
          The customer will be notified and asked to re-upload a valid receipt.
        </div>
        <div class="form-group">
          <label class="form-label">Reason for Rejection</label>
          <textarea name="reason" class="form-control" rows="3"
            placeholder="e.g. Screenshot is blurry, wrong amount, invalid reference number..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-cream" onclick="closeModal('rejectReceiptModal')">Cancel</button>
        <button type="submit" class="btn btn-danger"><i class="fas fa-times-circle"></i> Reject Receipt</button>
      </div>
    </form>
  </div>
</div>

<!-- Reject Order Modal -->
<div class="modal-overlay" id="rejectOrderModal">
  <div class="modal" style="max-width:440px">
    <div class="modal-header">
      <div class="modal-title">Reject Order</div>
      <button class="modal-close" onclick="closeModal('rejectOrderModal')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action"   value="reject">
      <input type="hidden" name="order_id" id="rejectOrderId">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Reason (optional)</label>
          <textarea name="reason" class="form-control" rows="3"
            placeholder="e.g. Out of stock, store closed..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-cream" onclick="closeModal('rejectOrderModal')">Cancel</button>
        <button type="submit" class="btn btn-danger"><i class="fas fa-times"></i> Reject Order</button>
      </div>
    </form>
  </div>
</div>

<!-- Deliver Modal -->
<div class="modal-overlay" id="deliverModal">
  <div class="modal" style="max-width:440px">
    <div class="modal-header">
      <div class="modal-title">Mark as Delivered</div>
      <button class="modal-close" onclick="closeModal('deliverModal')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action"   value="delivered">
      <input type="hidden" name="order_id" id="deliverOrderId">
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Proof of Delivery <span style="font-weight:400;color:var(--text-muted)">(Optional)</span></label>
          <div class="upload-area" onclick="document.getElementById('proofFile').click()">
            <i class="fas fa-camera" style="font-size:2rem;color:var(--purple-light);display:block;margin-bottom:8px"></i>
            <p>Click to upload photo <strong id="proofName" style="color:var(--purple-main)"></strong></p>
          </div>
          <input type="file" name="proof" id="proofFile" accept="image/*" style="display:none"
                 onchange="document.getElementById('proofName').textContent = this.files[0]?.name">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-cream" onclick="closeModal('deliverModal')">Cancel</button>
        <button type="submit" class="btn btn-success"><i class="fas fa-check-double"></i> Confirm Delivered</button>
      </div>
    </form>
  </div>
</div>

<script>
function viewReceipt(url) {
  const lb = document.getElementById('lightbox');
  document.getElementById('lightboxImg').src = url;
  lb.style.display = 'flex';
}
document.getElementById('lightbox').addEventListener('click', function() {
  this.style.display = 'none';
});

function rejectReceipt(id) {
  const modal = document.getElementById('rejectReceiptModal');
  document.getElementById('rejectReceiptOrderId').value = id;
  modal.classList.add('open');
}
function rejectOrder(id) {
  const modal = document.getElementById('rejectOrderModal');
  document.getElementById('rejectOrderId').value = id;
  modal.classList.add('open');
}
function deliverOrder(id) {
  const modal = document.getElementById('deliverModal');
  document.getElementById('deliverOrderId').value = id;
  modal.classList.add('open');
}
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(m => {
  m.addEventListener('click', function(e){ if(e.target===this) this.classList.remove('open'); });
});

function quickAction(id, action) {
  if (!confirm('Update order status?')) return;
  const f = document.createElement('form');
  f.method = 'POST'; f.style.display = 'none';
  f.innerHTML = `<input name="action" value="${action}"><input name="order_id" value="${id}">`;
  document.body.appendChild(f); f.submit();
}

// Auto-refresh every 20s
setInterval(() => location.reload(), 20000);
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

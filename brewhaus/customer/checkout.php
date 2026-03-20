<?php
session_start();
require_once '../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') redirect(APP_URL . '/auth/login.php?role=customer');

$user_id = $_SESSION['user_id'];
$store   = get_store_settings($pdo);

// Fetch cart
$stmt = $pdo->prepare("
    SELECT c.id, c.quantity, c.sugar_level,
           p.id as product_id, p.name, p.price, p.image, p.stock
    FROM cart c JOIN products p ON p.id = c.product_id
    WHERE c.user_id = ? AND p.is_active = 1
");
$stmt->execute([$user_id]);
$items = $stmt->fetchAll();

if (empty($items)) redirect(APP_URL . '/customer/cart.php');

$total = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));
$error = '';
$selected_payment = 'gcash';

$payment_methods = [
    'gcash'         => ['label' => 'GCash',         'icon' => '📱', 'color' => '#0070f3', 'account' => '09XX-XXX-XXXX'],
    'paymaya'       => ['label' => 'PayMaya',        'icon' => '💳', 'color' => '#00a854', 'account' => '09XX-XXX-XXXX'],
    'bank_transfer' => ['label' => 'Bank Transfer',  'icon' => '🏦', 'color' => '#6B3FA0', 'account' => 'BDO / BPI — Acct #XXXX-XXXX'],
    'cash'          => ['label' => 'Cash on Delivery','icon' => '💵', 'color' => '#E8A020', 'account' => 'Pay when order arrives'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment = sanitize($_POST['payment_method'] ?? '');
    $selected_payment = $payment ?: $selected_payment;
    $note = sanitize($_POST['receipt_note'] ?? '');

    if (!array_key_exists($payment, $payment_methods)) {
        $error = 'Please select a valid payment method.';
    } else {
        $receipt_path = null;

        if ($payment !== 'cash') {
            if (!isset($_FILES['receipt']) || empty($_FILES['receipt']['name'])) {
                $error = 'Please upload your payment receipt / screenshot.';
            } elseif ($_FILES['receipt']['error'] !== UPLOAD_ERR_OK) {
                $uploadErrors = [
                    UPLOAD_ERR_INI_SIZE => 'Receipt file exceeds server size limit.',
                    UPLOAD_ERR_FORM_SIZE => 'Receipt file exceeds max size (5MB).',
                    UPLOAD_ERR_PARTIAL => 'Receipt upload was incomplete. Please try again.',
                    UPLOAD_ERR_NO_FILE => 'Please upload your payment receipt / screenshot.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Server temporary folder is missing. Contact support.',
                    UPLOAD_ERR_CANT_WRITE => 'Unable to save receipt. Contact support.',
                    UPLOAD_ERR_EXTENSION => 'Receipt upload blocked by PHP extension.',
                ];
                $error = $uploadErrors[$_FILES['receipt']['error']] ?? 'Receipt upload failed. Please try again.';
            } else {
                $allowed = ['jpg','jpeg','png','gif','webp','pdf'];
                $ext = strtolower(pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed)) {
                    $error = 'Receipt must be an image (JPG, PNG, WebP) or PDF.';
                } elseif ($_FILES['receipt']['size'] > 5 * 1024 * 1024) {
                    $error = 'Receipt file must be under 5MB.';
                } else {
                    $receipt_path = 'rcpt_' . uniqid() . '.' . $ext;
                    $target = UPLOAD_DIR . 'receipts/' . $receipt_path;
                    if (!move_uploaded_file($_FILES['receipt']['tmp_name'], $target)) {
                        $error = 'Failed to upload receipt. Please try again.';
                        $receipt_path = null;
                    }
                }
            }
        }

        if (!$error) {
            // Create order — pending until cashier verifies receipt
            $pay_status = ($payment === 'cash') ? 'pending' : 'receipt_uploaded';
            try {
                $pdo->beginTransaction();

                $orderStmt = $pdo->prepare("INSERT INTO orders
                    (user_id, total_amount, payment_method, payment_status, order_status, receipt_image, receipt_note)
                    VALUES (?,?,?,?,'waiting',?,?)");
                $orderStmt->execute([$user_id, $total, $payment, $pay_status, $receipt_path, $note ?: null]);
                $order_id = $pdo->lastInsertId();

                $itemStmt = $pdo->prepare("INSERT INTO order_items
                        (order_id, product_id, product_name, quantity, sugar_level, price)
                        VALUES (?,?,?,?,?,?)");
                foreach ($items as $item) {
                    $itemStmt->execute([
                        $order_id,
                        $item['product_id'],
                        $item['name'],
                        $item['quantity'],
                        $item['sugar_level'] ?: null,
                        $item['price']
                    ]);
                }

                $pdo->prepare("DELETE FROM cart WHERE user_id = ?")->execute([$user_id]);

                // Notify all cashiers of new order
                $cashiers = $pdo->query("SELECT id FROM users WHERE role IN ('cashier','owner') AND is_active = 1")->fetchAll();
                $order_num = str_pad($order_id, 5, '0', STR_PAD_LEFT);
                foreach ($cashiers as $c) {
                    create_notification($pdo, $c['id'],
                        'New Order #' . $order_num,
                        'Order placed via ' . $payment_methods[$payment]['label'] .
                        ($payment !== 'cash' ? ' — receipt uploaded, awaiting verification.' : ' — Cash on Delivery.'),
                        $order_id
                    );
                }

                $pdo->commit();
                redirect(APP_URL . '/customer/orders.php?order=' . $order_id . '&placed=1');
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log('Checkout order failed: ' . $e->getMessage());
                $error = 'Unable to place your order right now. Please refresh and try again.';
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
<title>Checkout — BrewHaus</title>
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
.checkout-page { max-width: 860px; margin: 0 auto; padding: 40px 24px; }
.checkout-grid { display: grid; grid-template-columns: 1fr 320px; gap: 28px; }
.box { background: white; border-radius: var(--radius-xl); padding: 28px; box-shadow: var(--shadow-sm); border: 1px solid var(--border); }
.pay-options { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px; }
.pay-opt {
    border: 2px solid var(--border); border-radius: var(--radius-md);
    padding: 16px 14px; cursor: pointer; transition: var(--transition);
    text-align: center; position: relative;
}
.pay-opt:hover { border-color: var(--purple-light); background: var(--purple-ghost); }
.pay-opt.selected { border-color: var(--purple-main); background: var(--purple-ghost); }
.pay-opt.selected::after {
    content: '✓'; position: absolute; top: 8px; right: 10px;
    color: var(--purple-main); font-weight: 900; font-size: 1rem;
}
.pay-opt input { display: none; }
.pay-icon { font-size: 1.8rem; margin-bottom: 6px; display: block; }
.pay-label { font-weight: 800; font-size: 0.88rem; color: var(--text-dark); }
.pay-sub { font-size: 0.75rem; color: var(--text-muted); margin-top: 3px; }
.pay-info-box {
    border-radius: var(--radius-md); padding: 16px 18px;
    margin-bottom: 20px; border: 1.5px dashed;
    display: none;
}
.pay-info-box.show { display: block; }
.pay-info-title { font-weight: 800; font-size: 0.9rem; margin-bottom: 6px; }
.pay-info-account {
    font-size: 1.1rem; font-weight: 800; letter-spacing: 0.04em;
    padding: 10px 14px; background: rgba(255,255,255,0.7);
    border-radius: var(--radius-sm); margin: 8px 0;
    display: flex; align-items: center; justify-content: space-between;
}
.copy-btn {
    background: none; border: none; cursor: pointer;
    font-size: 0.85rem; color: inherit; font-weight: 700;
    opacity: 0.6; transition: var(--transition);
}
.copy-btn:hover { opacity: 1; }
.upload-zone {
    border: 2px dashed var(--border); border-radius: var(--radius-md);
    padding: 32px 20px; text-align: center; cursor: pointer;
    transition: var(--transition); background: var(--purple-ghost);
    position: relative;
}
.upload-zone:hover, .upload-zone.dragover { border-color: var(--purple-main); background: var(--purple-pale); }
.upload-zone input[type=file] { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
.upload-zone .icon { font-size: 2.5rem; margin-bottom: 10px; }
.upload-preview { display: none; position: relative; border-radius: var(--radius-md); overflow: hidden; margin-top: 12px; }
.upload-preview img { width: 100%; max-height: 220px; object-fit: contain; border-radius: var(--radius-md); border: 1.5px solid var(--border); }
.upload-preview .remove-btn {
    position: absolute; top: 8px; right: 8px;
    background: var(--danger); color: white; border: none;
    border-radius: 50%; width: 28px; height: 28px;
    cursor: pointer; font-size: 0.85rem; display: flex;
    align-items: center; justify-content: center;
}
.cash-note {
    background: #fffbeb; border: 1.5px solid #fde68a;
    border-radius: var(--radius-md); padding: 16px;
    font-size: 0.9rem; color: #92400e;
    display: none;
}
.cash-note.show { display: block; }
.summary-row { display: flex; justify-content: space-between; padding: 9px 0; font-size: 0.95rem; color: var(--text-mid); }
.summary-total { font-weight: 800; font-size: 1.1rem; color: var(--purple-deep); border-top: 2px solid var(--border); margin-top: 8px; padding-top: 12px; }
@media(max-width:768px){ .checkout-grid { grid-template-columns: 1fr; } .pay-options { grid-template-columns: 1fr 1fr; } }
</style>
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

<div class="checkout-page">
  <h1 style="font-size:2rem;color:var(--purple-deep);margin-bottom:8px">🧾 Checkout</h1>
  <p style="color:var(--text-light);margin-bottom:32px">Choose how you'll pay, upload your receipt, and we'll take care of the rest.</p>

  <?php if ($error): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" id="checkoutForm" onsubmit="return validateForm()">
    <div class="checkout-grid">

      <!-- LEFT COLUMN -->
      <div>

        <!-- ORDER ITEMS -->
        <div class="box" style="margin-bottom:20px">
          <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:18px">
            <i class="fas fa-shopping-bag" style="color:var(--purple-main)"></i> Your Order
          </h3>
          <?php foreach ($items as $item): ?>
          <div style="display:flex;gap:14px;align-items:center;padding:11px 0;border-bottom:1px solid var(--border)">
            <?php if ($item['image']): ?>
              <img src="../uploads/products/<?= htmlspecialchars($item['image']) ?>"
                   style="width:54px;height:54px;border-radius:var(--radius-sm);object-fit:cover;flex-shrink:0">
            <?php else: ?>
              <div style="width:54px;height:54px;border-radius:var(--radius-sm);background:var(--purple-ghost);display:flex;align-items:center;justify-content:center;font-size:1.6rem;flex-shrink:0">☕</div>
            <?php endif; ?>
            <div style="flex:1;min-width:0">
              <div style="font-weight:700;color:var(--purple-deep)"><?= htmlspecialchars($item['name']) ?></div>
              <div style="font-size:0.8rem;color:var(--text-muted)">
                Qty: <?= $item['quantity'] ?>
                <?php if ($item['sugar_level']): ?> · <?= htmlspecialchars($item['sugar_level']) ?> Sugar<?php endif; ?>
              </div>
            </div>
            <div style="font-weight:800;color:var(--purple-main);flex-shrink:0"><?= format_price($item['price'] * $item['quantity']) ?></div>
          </div>
          <?php endforeach; ?>
          <div style="display:flex;justify-content:space-between;padding-top:14px;font-weight:800;font-size:1.05rem;color:var(--purple-deep)">
            <span>Order Total</span>
            <span style="color:var(--purple-main)"><?= format_price($total) ?></span>
          </div>
        </div>

        <!-- PAYMENT METHOD -->
        <div class="box" style="margin-bottom:20px">
          <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:18px">
            <i class="fas fa-wallet" style="color:var(--purple-main)"></i> Payment Method
          </h3>

          <div class="pay-options">
            <?php foreach ($payment_methods as $key => $pm): ?>
            <label class="pay-opt" id="opt_<?= $key ?>" onclick="selectPay('<?= $key ?>')">
              <input type="radio" name="payment_method" value="<?= $key ?>" <?= $key === $selected_payment ? 'checked' : '' ?>>
              <span class="pay-icon"><?= $pm['icon'] ?></span>
              <div class="pay-label"><?= $pm['label'] ?></div>
            </label>
            <?php endforeach; ?>
          </div>

          <!-- Payment info boxes (shown per selection) -->
          <?php foreach ($payment_methods as $key => $pm): if ($key === 'cash') continue; ?>
          <div class="pay-info-box" id="info_<?= $key ?>"
               style="border-color:<?= $pm['color'] ?>;background:<?= $pm['color'] ?>18;color:<?= $pm['color'] ?>">
            <div class="pay-info-title"><?= $pm['icon'] ?> Send <?= format_price($total) ?> to:</div>
            <div class="pay-info-account">
              <span id="acct_<?= $key ?>"><?= htmlspecialchars($pm['account']) ?></span>
              <button type="button" class="copy-btn" onclick="copyAcct('acct_<?= $key ?>', event)">
                <i class="fas fa-copy"></i> Copy
              </button>
            </div>
            <div style="font-size:0.82rem;opacity:0.85">After sending, upload your screenshot or receipt below.</div>
          </div>
          <?php endforeach; ?>

          <!-- Cash note -->
          <div class="cash-note" id="cashNote">
            <strong>💵 Cash on Delivery</strong><br>
            Please prepare the exact amount of <strong><?= format_price($total) ?></strong> when your order arrives.
            No receipt upload needed — the cashier will confirm your order shortly.
          </div>
        </div>

        <!-- RECEIPT UPLOAD -->
        <div class="box" id="uploadBox">
          <h3 style="font-size:1.05rem;color:var(--purple-deep);margin-bottom:6px">
            <i class="fas fa-image" style="color:var(--purple-main)"></i> Upload Payment Receipt
          </h3>
          <p style="font-size:0.85rem;color:var(--text-muted);margin-bottom:16px">
            Upload a screenshot or photo of your payment confirmation. JPG, PNG, WebP or PDF · Max 5MB.
          </p>
          <div class="upload-zone" id="uploadZone">
            <input type="file" name="receipt" id="receiptFile" accept="image/*,.pdf"
                   onchange="previewReceipt(this)">
            <div id="uploadPrompt">
              <div class="icon">📎</div>
              <div style="font-weight:700;color:var(--purple-main);margin-bottom:4px">Click or drag to upload receipt</div>
              <div style="font-size:0.82rem;color:var(--text-muted)">JPG, PNG, WebP, PDF — max 5MB</div>
            </div>
          </div>
          <div class="upload-preview" id="uploadPreview">
            <img src="" id="previewImg" alt="Receipt preview">
            <button type="button" class="remove-btn" onclick="removeReceipt()" title="Remove">✕</button>
          </div>

          <div class="form-group" style="margin-top:16px;margin-bottom:0">
            <label class="form-label">Note to Cashier <span style="font-weight:400;color:var(--text-muted)">(optional)</span></label>
            <input type="text" name="receipt_note" class="form-control"
                   placeholder="e.g. Sent via GCash at 3:45PM, ref #12345">
          </div>
        </div>

      </div><!-- /LEFT -->

      <!-- RIGHT COLUMN -->
      <div>
        <div class="box" style="position:sticky;top:90px">
          <h3 style="font-size:1rem;color:var(--purple-deep);margin-bottom:16px">Order Summary</h3>
          <div class="summary-row"><span><?= count($items) ?> item(s)</span><span><?= format_price($total) ?></span></div>
          <div class="summary-row"><span>Delivery</span><span style="color:var(--success);font-weight:700">FREE</span></div>
          <div class="summary-row summary-total"><span>Total</span><span style="color:var(--purple-main)"><?= format_price($total) ?></span></div>

          <div style="background:var(--purple-ghost);border-radius:var(--radius-md);padding:13px 15px;margin:18px 0;font-size:0.82rem;color:var(--text-mid)">
            <i class="fas fa-info-circle" style="color:var(--purple-main)"></i>
            Your order will be confirmed once the cashier reviews and verifies your payment.
          </div>

          <button type="submit" class="btn btn-primary btn-block btn-lg" id="placeBtn">
            <i class="fas fa-check-circle"></i> Place Order
          </button>
          <a href="cart.php" class="btn btn-cream btn-block" style="margin-top:10px">
            <i class="fas fa-arrow-left"></i> Back to Cart
          </a>
        </div>
      </div>

    </div>
  </form>
</div>

<script>
let selectedMethod = '';

function getSelectedMethod() {
    const selectedRadio = document.querySelector('input[name="payment_method"]:checked');
    return selectedRadio ? selectedRadio.value : '';
}

function selectPay(method) {
    selectedMethod = method;
    // Update radio
    document.querySelectorAll('.pay-opt').forEach(o => o.classList.remove('selected'));
    const active = document.getElementById('opt_' + method);
    if (active) active.classList.add('selected');
    const radio = document.querySelector('input[name="payment_method"][value="' + method + '"]');
    if (radio) radio.checked = true;

    // Show/hide info boxes
    document.querySelectorAll('.pay-info-box').forEach(b => b.classList.remove('show'));
    document.getElementById('cashNote').classList.remove('show');
    if (method === 'cash') {
        document.getElementById('cashNote').classList.add('show');
        document.getElementById('uploadBox').style.display = 'none';
    } else {
        const box = document.getElementById('info_' + method);
        if (box) box.classList.add('show');
        document.getElementById('uploadBox').style.display = '';
    }
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('input[name="payment_method"]').forEach(radio => {
        radio.addEventListener('change', () => selectPay(radio.value));
    });

    const initialMethod = '<?= $selected_payment ?>';
    if (initialMethod) {
        selectPay(initialMethod);
    } else {
        const auto = getSelectedMethod();
        if (auto) selectPay(auto);
    }
});

function copyAcct(id, event) {
    const text = document.getElementById(id).textContent.trim();
    navigator.clipboard.writeText(text).then(() => {
        const btn = event.target.closest('button');
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-check"></i> Copied!';
        setTimeout(() => btn.innerHTML = orig, 2000);
    });
}

function previewReceipt(input) {
    if (!input.files[0]) return;
    const file = input.files[0];
    const preview = document.getElementById('uploadPreview');
    const img = document.getElementById('previewImg');
    const prompt = document.getElementById('uploadPrompt');

    if (file.type.startsWith('image/')) {
        img.src = URL.createObjectURL(file);
        preview.style.display = 'block';
    } else {
        // PDF — show filename instead
        preview.style.display = 'block';
        img.src = '';
        img.alt = '';
        img.style.display = 'none';
        preview.innerHTML = `
            <div style="background:var(--purple-ghost);border-radius:var(--radius-md);padding:20px;text-align:center;border:1.5px solid var(--border)">
                <i class="fas fa-file-pdf" style="font-size:2.5rem;color:var(--danger);display:block;margin-bottom:8px"></i>
                <strong style="color:var(--purple-deep)">${file.name}</strong>
                <div style="font-size:0.8rem;color:var(--text-muted);margin-top:4px">${(file.size/1024).toFixed(1)} KB</div>
            </div>
            <button type="button" class="remove-btn" onclick="removeReceipt()" title="Remove">✕</button>`;
    }
    prompt.style.display = 'none';
}

function removeReceipt() {
    document.getElementById('receiptFile').value = '';
    document.getElementById('uploadPreview').style.display = 'none';
    document.getElementById('uploadPreview').innerHTML = `
        <img src="" id="previewImg" alt="Receipt preview">
        <button type="button" class="remove-btn" onclick="removeReceipt()" title="Remove">✕</button>`;
    document.getElementById('uploadPrompt').style.display = '';
}

function validateForm() {
    const selectedMethod = getSelectedMethod();
    if (!selectedMethod) {
        alert('Please select a payment method.');
        return false;
    }
    if (selectedMethod !== 'cash') {
        const file = document.getElementById('receiptFile');
        if (!file || !file.files.length) {
            alert('Please upload your payment receipt before placing the order.');
            document.getElementById('uploadZone').style.borderColor = 'var(--danger)';
            document.getElementById('uploadZone').scrollIntoView({ behavior: 'smooth', block: 'center' });
            return false;
        }
    }
    const placeBtn = document.getElementById('placeBtn');
    placeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Placing Order...';
    placeBtn.disabled = true;
    return true;
}

// Support non-button submit (Enter key in text field)
const checkoutForm = document.getElementById('checkoutForm');
if (checkoutForm) {
    checkoutForm.addEventListener('submit', function (e) {
        if (!validateForm()) {
            e.preventDefault();
        }
    });
}

// Drag and drop
const zone = document.getElementById('uploadZone');
zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('dragover'); });
zone.addEventListener('dragleave',  () => zone.classList.remove('dragover'));
zone.addEventListener('drop', e => {
    e.preventDefault(); zone.classList.remove('dragover');
    const file = e.dataTransfer.files[0];
    if (file) {
        const input = document.getElementById('receiptFile');
        const dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        previewReceipt(input);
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

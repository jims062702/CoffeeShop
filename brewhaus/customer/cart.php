<?php
session_start();
require_once '../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') redirect(APP_URL . '/auth/login.php?role=customer');

$user_id = $_SESSION['user_id'];
$store = get_store_settings($pdo);

$stmt = $pdo->prepare("
    SELECT c.id, c.quantity, c.sugar_level,
           p.id as product_id, p.name, p.price, p.image, p.stock, p.category
    FROM cart c JOIN products p ON p.id = c.product_id
    WHERE c.user_id = ? AND p.is_active = 1 ORDER BY c.created_at DESC
");
$stmt->execute([$user_id]);
$items = $stmt->fetchAll();
$subtotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Cart — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?></title> 
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body { padding-top: 80px; background: var(--cream); }
.cart-page { max-width: 900px; margin: 0 auto; padding: 40px 24px; }
.cart-layout { display: grid; grid-template-columns: 1fr 340px; gap: 32px; align-items: start; }
.cart-box, .summary-box { background: white; border-radius: var(--radius-lg); padding: 28px; box-shadow: var(--shadow-sm); border: 1px solid var(--border); }
.summary-row { display: flex; justify-content: space-between; padding: 10px 0; font-size: 0.95rem; color: var(--text-mid); }
.summary-total { font-weight: 800; font-size: 1.15rem; color: var(--purple-deep); border-top: 2px solid var(--border); margin-top: 8px; padding-top: 12px; }
@media(max-width:768px) { .cart-layout { grid-template-columns: 1fr; } }

/* Page Load Animation */
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes shimmer { 0% { background-position: -1000px 0; } 100% { background-position: 1000px 0; } }
body.page-loaded { animation: fadeIn 0.6s ease-out; }
#skeletonLoader { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: white; display: flex; align-items: center; justify-content: center; z-index: 9999; opacity: 1; transition: opacity 0.5s ease-out; }
#skeletonLoader.fade-out { opacity: 0; pointer-events: none; }
.skeleton-item { background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%); background-size: 1000px 100%; animation: shimmer 2s infinite; border-radius: 8px; }
.skeleton-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
.skeleton-grid .skeleton-item { height: 280px; }
</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader">
  <div style="width:100%;max-width:900px;padding:40px 24px">
    <div class="skeleton-item" style="height:50px;margin-bottom:30px"></div>
    <div class="skeleton-grid">
      <div class="skeleton-item"></div>
      <div class="skeleton-item"></div>
    </div>
  </div>
</div>
<?php include '../includes/nav_customer.php'; ?>

<div class="cart-page">
  <h1 style="font-size:2rem;color:var(--purple-deep);margin-bottom:8px">My Cart</h1>
  <p style="color:var(--text-light);margin-bottom:32px"><?= count($items) ?> item(s) in your cart</p>

  <?php if (empty($items)): ?>
  <div style="text-align:center;padding:80px 40px;background:white;border-radius:var(--radius-xl);border:1px solid var(--border)">
    <div style="font-size:4rem;margin-bottom:16px"></div>
    <h3 style="color:var(--purple-deep);margin-bottom:8px">Your cart is empty</h3>
    <p style="color:var(--text-light);margin-bottom:24px">Looks like you haven't added anything yet</p>
    <a href="../index.php#items" class="btn btn-primary">Browse Menu</a>
  </div>
  <?php else: ?>
  <div class="cart-layout">
    <div class="cart-box">
      <h3 style="font-size:1.1rem;color:var(--purple-deep);margin-bottom:20px">Order Items</h3>
      <div id="cartItems">
        <?php foreach ($items as $item): ?>
        <div class="cart-item" id="cartItem_<?= $item['id'] ?>">
          <?php if ($item['image']): ?>
            <img src="../uploads/products/<?= htmlspecialchars($item['image']) ?>" class="cart-item-img" alt="">
          <?php else: ?>
            <div class="cart-item-img" style="display:flex;align-items:center;justify-content:center;font-size:2rem">☕</div>
          <?php endif; ?>
          <div class="cart-item-info">
            <div class="cart-item-name"><?= htmlspecialchars($item['name']) ?></div>
            <div class="cart-item-meta">
              <?= htmlspecialchars($item['category']) ?>
              <?php if ($item['sugar_level']): ?> · <?= htmlspecialchars($item['sugar_level']) ?> sugar<?php endif; ?>
            </div>
            <div style="margin-top:8px;display:flex;align-items:center;gap:16px">
              <div class="qty-control">
                <button class="qty-btn" onclick="updateQty(<?= $item['id'] ?>, -1)" title="Decrease quantity">-</button>
                <input type="number" id="qty_input_<?= $item['id'] ?>" min="1" max="<?= $item['stock'] ?>" value="<?= $item['quantity'] ?>" onchange="updateQtyDirect(<?= $item['id'] ?>, this.value)" style="width:100px;text-align:center;padding:6px;border:1px solid var(--border);border-radius:4px;font-size:0.95rem" title="Enter quantity">
                <button class="qty-btn" onclick="updateQty(<?= $item['id'] ?>, 1)" title="Increase quantity (Max: <?= $item['stock'] ?>)" <?= $item['quantity'] >= $item['stock'] ? 'disabled' : '' ?>>+</button>
              </div>
              <span class="cart-item-price" id="price_<?= $item['id'] ?>"><?= format_price($item['price'] * $item['quantity']) ?></span>
            </div>
            <div style="font-size:0.75rem;color:var(--text-muted);margin-top:4px">
              <i class="fas fa-boxes" style="color:var(--purple-light)"></i> Stock: <?= $item['stock'] ?> available
            </div>
          </div>
          <button onclick="removeItem(<?= $item['id'] ?>)" style="background:none;border:none;color:var(--danger);cursor:pointer;font-size:1rem;padding:8px;border-radius:50%;transition:var(--transition)" title="Remove">
            <i class="fas fa-trash-alt"></i>
          </button>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="summary-box" style="position:sticky;top:90px">
      <h3 style="font-size:1.1rem;color:var(--purple-deep);margin-bottom:20px">Order Summary</h3>
      <div class="summary-row"><span>Subtotal</span><span id="subtotal"><?= format_price($subtotal) ?></span></div>
      <div class="summary-row"><span>Delivery Fee</span><span style="color:var(--success);font-weight:700">FREE</span></div>
      <div class="summary-row summary-total"><span>Total</span><span id="total"><?= format_price($subtotal) ?></span></div>
      <a href="checkout.php" class="btn btn-primary btn-block btn-lg" style="margin-top:20px">
        <i class="fas fa-credit-card"></i> Proceed to Checkout
      </a>
      <a href="../index.php#items" class="btn btn-cream btn-block" style="margin-top:10px">
        <i class="fas fa-arrow-left"></i> Continue Shopping
      </a>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
const prices = {<?php foreach ($items as $item): ?><?= $item['id'] ?>: <?= $item['price'] ?>, <?php endforeach; ?>};
const qtys = {<?php foreach ($items as $item): ?><?= $item['id'] ?>: <?= $item['quantity'] ?>, <?php endforeach; ?>};
const stocks = {<?php foreach ($items as $item): ?><?= $item['id'] ?>: <?= $item['stock'] ?>, <?php endforeach; ?>};

function updateQtyDirect(id, newQty) {
  newQty = parseInt(newQty) || 1;
  const maxStock = stocks[id];
  
  if (newQty < 1) {
    alert('Quantity must be at least 1');
    document.getElementById('qty_input_' + id).value = qtys[id];
    return;
  }
  if (newQty > maxStock) {
    alert('Maximum stock limit is ' + maxStock + ' item(s)');
    document.getElementById('qty_input_' + id).value = qtys[id];
    return;
  }
  
  if (newQty === qtys[id]) return;
  
  qtys[id] = newQty;
  document.getElementById('qty_input_' + id).value = qtys[id];
  updateButtonStates(id);
  document.getElementById('price_' + id).textContent = '₱' + (prices[id] * qtys[id]).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  
  fetch('../api/cart.php', {
    method: 'POST', headers: {'Content-Type':'application/json'},
    body: JSON.stringify({action:'update', cart_id: id, quantity: qtys[id]})
  }).then(r => r.json()).then(data => {
    if (!data.success) {
      alert(data.message || 'Failed to update quantity');
      qtys[id] = qtys[id] - (newQty - qtys[id]); // Revert
      document.getElementById('qty_input_' + id).value = qtys[id];
      updateButtonStates(id);
      document.getElementById('price_' + id).textContent = '₱' + (prices[id] * qtys[id]).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    } else {
      recalc();
    }
  });
}

function updateButtonStates(id) {
  const plusBtn = document.querySelector(`button[onclick="updateQty(${id}, 1)"]`);
  if (qtys[id] >= stocks[id]) {
    plusBtn.disabled = true;
    plusBtn.title = 'Maximum stock reached (' + stocks[id] + ')';
  } else {
    plusBtn.disabled = false;
    plusBtn.title = 'Increase quantity (Max: ' + stocks[id] + ')';
  }
}

function updateQty(id, delta) {
  const newQty = qtys[id] + delta;
  const maxStock = stocks[id];
  
  if (newQty < 1) {
    alert('Quantity must be at least 1');
    return;
  }
  if (newQty > maxStock) {
    alert('Maximum stock limit is ' + maxStock + ' item(s)');
    return;
  }
  
  updateQtyDirect(id, newQty);
}

function removeItem(id) {
  if (!confirm('Remove this item from cart?')) return;
  fetch('../api/cart.php', {
    method: 'POST', headers: {'Content-Type':'application/json'},
    body: JSON.stringify({action:'remove', cart_id: id})
  }).then(() => {
    document.getElementById('cartItem_' + id).remove();
    delete qtys[id]; delete prices[id]; delete stocks[id];
    recalc();
  });
}

function recalc() {
  let total = 0;
  for (const id in qtys) total += prices[id] * qtys[id];
  const fmt = '₱' + total.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  document.getElementById('subtotal').textContent = fmt;
  document.getElementById('total').textContent = fmt;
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

<?php
session_start();
require_once '../config/db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') redirect(APP_URL . '/auth/login.php?role=customer');

$user_id = $_SESSION['user_id'];
$store = get_store_settings($pdo);

$stmt = $pdo->prepare("
    SELECT p.*, f.id as fav_id,
           pc.options as sugar_options
    FROM favorites f
    JOIN products p ON p.id = f.product_id
    LEFT JOIN product_customizations pc ON pc.product_id = p.id AND pc.customization_type = 'sugar_level'
    WHERE f.user_id = ? AND p.is_active = 1
    ORDER BY f.created_at DESC
");
$stmt->execute([$user_id]);
$favorites = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Favorites — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?></title>
<link rel="stylesheet" href="../assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
/* Page Load Animation */
@keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes shimmer { 0% { background-position: -1000px 0; } 100% { background-position: 1000px 0; } }
body.page-loaded { animation: fadeIn 0.6s ease-out; }
#skeletonLoader { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: white; display: flex; align-items: center; justify-content: center; z-index: 9999; opacity: 1; transition: opacity 0.5s ease-out; }
#skeletonLoader.fade-out { opacity: 0; pointer-events: none; }
.skeleton-item { background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%); background-size: 1000px 100%; animation: shimmer 2s infinite; border-radius: 8px; }
.skeleton-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; }
.skeleton-grid .skeleton-item { height: 250px; margin-bottom: 0; }

body { padding-top: 80px; background: #F2EDF9; }</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader">
  <div style="width:100%;max-width:1200px;padding:40px 24px">
    <div class="skeleton-item" style="height:50px;margin-bottom:30px"></div>
    <div class="skeleton-grid">
      <div class="skeleton-item"></div>
      <div class="skeleton-item"></div>
      <div class="skeleton-item"></div>
      <div class="skeleton-item"></div>
    </div>
  </div>
</div>
<?php include '../includes/nav_customer.php'; ?>
<div style="max-width:1100px;margin:0 auto;padding:40px 24px">
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:32px">
    <div>
      <h1 style="font-size:2rem;color:var(--purple-deep)">My Favorites</h1>
      <p style="color:var(--text-light)"><?= count($favorites) ?> saved item(s)</p>
    </div>
    <a href="../index.php#items" class="btn btn-outline"><i class="fas fa-search"></i> Discover More</a>
  </div>

  <?php if (empty($favorites)): ?>
  <div style="text-align:center;padding:80px 40px;background:white;border-radius:var(--radius-xl);border:1px solid var(--border)">
    <div style="font-size:4rem;margin-bottom:16px"></div>
    <h3 style="color:var(--purple-deep);margin-bottom:8px">No favorites yet</h3>
    <p style="color:var(--text-light);margin-bottom:24px">Tap the heart icon on any product to save it here</p>
    <a href="../index.php#items" class="btn btn-primary">Browse Menu</a>
  </div>
  <?php else: ?>
  <div class="products-grid stagger">
    <?php foreach ($favorites as $p): ?>
    <?php $sugar_opts = $p['sugar_options'] ? json_decode($p['sugar_options'], true) : []; ?>
    <div class="product-card">
      <div class="product-img-wrap">
        <?php if ($p['image']): ?>
          <img src="../uploads/products/<?= htmlspecialchars($p['image']) ?>" alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy">
        <?php else: ?>
          <div class="product-img-placeholder">☕</div>
        <?php endif; ?>
        <?php if ($p['is_best_seller']): ?><span class="best-seller-badge">⭐ Best Seller</span><?php endif; ?>
        <button class="fav-btn active" onclick="removeFav(this, <?= $p['product_id'] ?? $p['id'] ?>, <?= $p['fav_id'] ?>)" title="Remove from favorites">
          <i class="fas fa-heart"></i>
        </button>
      </div>
      <div class="product-body">
        <div class="product-category"><?= htmlspecialchars($p['category']) ?></div>
        <div class="product-name"><?= htmlspecialchars($p['name']) ?></div>
        <div class="product-desc"><?= htmlspecialchars($p['description']) ?></div>
        <div class="product-price"><?= format_price($p['price']) ?></div>
        <?php if ($p['is_customizable'] && !empty($sugar_opts)): ?>
          <select class="sugar-select" id="sugar_fav_<?= $p['id'] ?>">
            <option value="">🍬 Select Sugar Level</option>
            <?php foreach ($sugar_opts as $opt): ?>
              <option value="<?= $opt ?>"><?= $opt ?> Sugar</option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <div class="product-actions">
          <button class="btn btn-outline btn-sm" onclick="addToCartFav(<?= $p['id'] ?>)">
            <i class="fas fa-cart-plus"></i> Cart
          </button>
          <button class="btn btn-primary btn-sm" onclick="buyNowFav(<?= $p['id'] ?>)">
            <i class="fas fa-bolt"></i> Buy
          </button>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<div id="toast" style="position:fixed;bottom:30px;right:30px;z-index:9999;display:none">
  <div id="toastMsg" style="background:var(--purple-deep);color:white;padding:14px 24px;border-radius:var(--radius-md);box-shadow:var(--shadow-lg);font-weight:600;font-size:0.92rem;display:flex;align-items:center;gap:10px"></div>
</div>

<script>
function showToast(msg, type='success') {
  const t=document.getElementById('toast'); const m=document.getElementById('toastMsg');
  m.innerHTML=(type==='success'?'✅ ':'❌ ')+msg;
  m.style.background=type==='error'?'var(--danger)':'var(--purple-deep)';
  t.style.display='block'; setTimeout(()=>t.style.display='none',3500);
}
function removeFav(btn, productId, favId) {
  fetch('../api/favorites.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'toggle',product_id:productId})})
    .then(r=>r.json()).then(d=>{
      if (!d.favorited) btn.closest('.product-card').style.transition='opacity 0.3s',btn.closest('.product-card').style.opacity='0';
      setTimeout(()=>btn.closest('.product-card').remove(),300);
      showToast('Removed from favorites','info');
    });
}
function addToCartFav(productId) {
  const sugar = document.getElementById('sugar_fav_'+productId);
  const sugarVal = sugar ? sugar.value : '';
  fetch('../api/cart.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'add',product_id:productId,sugar_level:sugarVal})})
    .then(r=>r.json()).then(d=>{ if(d.success) showToast('Added to cart!'); else showToast(d.message||'Failed','error'); });
}
function buyNowFav(productId) {
  const sugar = document.getElementById('sugar_fav_'+productId);
  fetch('../api/cart.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'add',product_id:productId,sugar_level:sugar?sugar.value:''})})
    .then(r=>r.json()).then(d=>{ if(d.success) window.location='../customer/cart.php'; else showToast(d.message||'Failed','error'); });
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

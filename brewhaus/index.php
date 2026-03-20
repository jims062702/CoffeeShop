<?php
session_start();
require_once 'config/db.php';

// Get store settings — installer redirect is handled inside get_store_settings()
$store = get_store_settings($pdo);

// Wrap all DB queries in try/catch in case tables aren't ready
try {
    // Get carousel images
    $carousel = $pdo->query("SELECT * FROM carousel_images ORDER BY sort_order ASC, id ASC")->fetchAll();

    // Get products by category
    $all_products = $pdo->query("SELECT p.*, pc.options as sugar_options FROM products p LEFT JOIN product_customizations pc ON pc.product_id = p.id AND pc.customization_type = 'sugar_level' WHERE p.is_active = 1 ORDER BY p.is_best_seller DESC, p.name ASC")->fetchAll();
} catch (PDOException $e) {
    header('Location: install.php');
    exit;
}

// Group and count by category
$categories = ['Coffee','Non-Coffee','Iced-Coffee','Milk-Tea'];
$cat_counts = ['All' => count($all_products)];
foreach ($categories as $cat) {
    $cat_counts[$cat] = count(array_filter($all_products, fn($p) => $p['category'] === $cat));
}

// Approved reviews
$reviews = $pdo->query("SELECT r.*, u.avatar FROM reviews r LEFT JOIN users u ON u.id = r.user_id WHERE r.status = 'approved' ORDER BY r.created_at DESC LIMIT 9")->fetchAll();

// Cart count for logged-in customer
$cart_count = 0;
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'customer') {
    $stmt = $pdo->prepare("SELECT SUM(quantity) as total FROM cart WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $cart_count = (int)($stmt->fetchColumn() ?? 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?> — Coffee and More.</title>
<link rel="stylesheet" href="assets/css/main.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
body { padding-top: 70px; }
.hero-section { margin: 0; }

/* Fade-in animation */
@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes fadeOut {
  from { opacity: 1; }
  to { opacity: 0; }
}

/* Skeleton screen animation */
@keyframes shimmer {
  0% { background-position: -1000px 0; }
  100% { background-position: 1000px 0; }
}

/* Page content fade in on load */
body.page-loaded {
  animation: fadeIn 0.6s ease-out;
}

/* Skeleton loader overlay */
#skeletonLoader {
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: white;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 9999;
  opacity: 1;
  transition: opacity 0.5s ease-out;
}

#skeletonLoader.fade-out {
  opacity: 0;
  pointer-events: none;
}

.skeleton-container {
  width: 100%;
  max-width: 1200px;
  padding: 20px;
}

.skeleton-item {
  background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
  background-size: 1000px 100%;
  animation: shimmer 2s infinite;
  border-radius: 8px;
  margin-bottom: 20px;
}

.skeleton-hero {
  height: 400px;
  margin-bottom: 40px;
}

.skeleton-product {
  height: 200px;
  margin-bottom: 15px;
}

.skeleton-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 20px;
  margin-bottom: 30px;
}

.skeleton-grid .skeleton-item {
  height: 250px;
  margin-bottom: 0;
}

/* Smooth section transitions */
section {
  animation: fadeIn 0.8s ease-out;
}

.carousel-slide {
  opacity: 0;
  transition: opacity 0.6s ease-in-out;
}

.carousel-slide.active {
  opacity: 1;
}
</style>
</head>
<body>

<!-- SKELETON LOADER -->
<div id="skeletonLoader">
  <div class="skeleton-container">
    <div class="skeleton-item skeleton-hero"></div>
    <div class="skeleton-item" style="height: 50px; margin-bottom: 30px;"></div>
    <div class="skeleton-grid">
      <div class="skeleton-item"></div>
      <div class="skeleton-item"></div>
      <div class="skeleton-item"></div>
      <div class="skeleton-item"></div>
    </div>
  </div>
</div>

<!-- NAVBAR -->
<nav class="navbar">
  <div class="container">
    <div class="nav-inner">
      <a href="index.php" class="nav-brand">
        <?php if (!empty($store['logo'])): ?>
          <img src="uploads/avatars/<?= htmlspecialchars($store['logo']) ?>" alt="Logo" style="width:60px;height:60px;border-radius:50%;object-fit:cover;margin-right:8px">
        <?php else: ?>
          <div class="brand-icon">☕</div>
        <?php endif; ?>
        <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?>
      </a>

      <div class="nav-links" id="navLinks">
        <a href="#home" class="active">Home</a>
        <a href="#items">Items</a>
        <a href="#reviews">Reviews</a>
        <a href="#contact">Contact</a>
      </div>

      <div class="nav-actions">
        <?php if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'customer'): ?>
          <!-- Cart -->
          <button class="nav-cart-btn" onclick="window.location='customer/cart.php'">
            <i class="fas fa-shopping-cart"></i>
            <?php if ($cart_count > 0): ?>
              <span class="cart-badge" id="cartBadge"><?= $cart_count ?></span>
            <?php endif; ?>
          </button>
          <!-- Notifications -->
          <div class="notif-wrapper">
            <button class="notif-btn" id="notifBtn">
              <i class="fas fa-bell"></i>
              <span class="notif-badge" id="notifBadge" style="display:none">0</span>
            </button>
            <div class="notif-dropdown" id="notifDropdown">
              <div class="notif-header">
                <h4>Notifications</h4>
                <a href="#" onclick="markAllRead()" style="font-size:0.8rem;color:var(--purple-main)">Mark all read</a>
              </div>
              <div class="notif-list" id="notifList">
                <div class="notif-empty"><i class="fas fa-bell-slash" style="font-size:2rem;color:var(--border);margin-bottom:8px;display:block"></i>No notifications yet</div>
              </div>
              <div style="padding:12px 20px;border-top:1px solid var(--border);text-align:center">
                <a href="customer/orders.php" style="font-size:0.85rem;font-weight:700;color:var(--purple-main)">View All Orders</a>
              </div>
            </div>
          </div>
          <!-- Account -->
          <div class="login-dropdown">
            <button class="login-dropdown-btn">
              <i class="fas fa-user-circle"></i> <?= htmlspecialchars(explode(' ', $_SESSION['name'])[0]) ?>
              <i class="fas fa-chevron-down" style="font-size:0.7rem"></i>
            </button>
            <div class="login-dropdown-menu">
              <a href="customer/orders.php"><i class="fas fa-box"></i> My Orders</a>
              <a href="customer/favorites.php"><i class="fas fa-heart"></i> Favorites</a>
              <a href="customer/profile.php"><i class="fas fa-user"></i> Profile</a>
              <a href="auth/logout.php" style="color:var(--danger)"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
          </div>
        <?php else: ?>
          <div class="login-dropdown">
            <button class="login-dropdown-btn">
              <i class="fas fa-sign-in-alt"></i> Login / Register
              <i class="fas fa-chevron-down" style="font-size:0.7rem"></i>
            </button>
            <div class="login-dropdown-menu">
              <a href="auth/login.php?role=customer"><i class="fas fa-user"></i> Customer</a>
              <a href="auth/login.php?role=cashier"><i class="fas fa-cash-register"></i> Cashier / Worker</a>
              <a href="auth/login.php?role=owner"><i class="fas fa-crown"></i> Owner</a>
            </div>
          </div>
        <?php endif; ?>
        <button class="hamburger" id="hamburger" onclick="toggleMenu()">
          <span></span><span></span><span></span>
        </button>
      </div>
    </div>
  </div>
</nav>

<!-- HERO CAROUSEL -->
<section class="hero-section carousel-section" id="home">
  <?php if (empty($carousel)): ?>
  <div class="carousel" style="background:linear-gradient(135deg,var(--purple-deep),var(--purple-main));display:flex;align-items:center;justify-content:center">
    <div class="carousel-overlay"></div>
    <div class="carousel-content" style="position:relative;text-align:center;padding:0 40px">
      <h1 style="font-size:3.5rem;margin-bottom:16px">Sip the Extraordinary</h1>
      <p style="font-size:1.2rem;opacity:0.85;max-width:500px;margin:0 auto 32px">Crafted with passion, served with warmth. Every cup tells a story.</p>
      <a href="#items" class="btn btn-gold btn-lg">Explore Our Menu</a>
    </div>
  </div>
  <?php else: ?>
  <div class="carousel" id="carousel">
    <?php foreach ($carousel as $i => $img): ?>
    <div class="carousel-slide <?= $i === 0 ? 'active' : '' ?>">
      <img src="uploads/carousel/<?= htmlspecialchars($img['image_path']) ?>" alt="<?= htmlspecialchars($img['caption'] ?? '') ?>">
      <div class="carousel-overlay"></div>
      <?php if ($img['caption']): ?>
      <div class="carousel-content">
        <h1><?= htmlspecialchars($img['caption']) ?></h1>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <?php if (count($carousel) > 1): ?>
    <button class="carousel-arrow prev" onclick="changeSlide(-1)"><i class="fas fa-chevron-left"></i></button>
    <button class="carousel-arrow next" onclick="changeSlide(1)"><i class="fas fa-chevron-right"></i></button>
    <?php endif; ?>

    <div class="carousel-controls" id="carouselDots" <?= count($carousel) <= 1 ? 'style="display:none"' : '' ?>>
      <?php foreach ($carousel as $i => $img): ?>
      <button class="carousel-dot <?= $i === 0 ? 'active' : '' ?>" onclick="goToSlide(<?= $i ?>)"></button>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
</section>

<!-- PRODUCTS SECTION -->
<section class="section" id="items">
  <div class="container">
    <div class="text-center">
      <h2 class="section-title">Our <span class="text-purple">Menu</span></h2>
      <p class="section-sub">Freshly crafted beverages made with the finest ingredients</p>
    </div>
    <div class="products-layout">
      <!-- Sidebar Filter -->
      <div class="products-sidebar">
        <div class="filter-title"><i class="fas fa-filter" style="color:var(--purple-light);margin-right:8px"></i>Filter by</div>
        <button class="filter-item active" onclick="filterProducts('All', this)">
          All Items <span class="filter-count"><?= $cat_counts['All'] ?></span>
        </button>
        <?php foreach ($categories as $cat): ?>
        <button class="filter-item" onclick="filterProducts('<?= $cat ?>', this)">
          <?= $cat ?> <span class="filter-count"><?= $cat_counts[$cat] ?></span>
        </button>
        <?php endforeach; ?>
      </div>

      <!-- Products Grid -->
      <div class="products-grid stagger" id="productsGrid">
        <?php foreach ($all_products as $product): ?>
        <?php $sugar_opts = $product['sugar_options'] ? json_decode($product['sugar_options'], true) : []; ?>
        <div class="product-card" data-category="<?= htmlspecialchars($product['category']) ?>">
          <div class="product-img-wrap">
            <?php if ($product['image']): ?>
              <img src="uploads/products/<?= htmlspecialchars($product['image']) ?>" alt="<?= htmlspecialchars($product['name']) ?>" loading="lazy">
            <?php else: ?>
              <div class="product-img-placeholder">☕</div>
            <?php endif; ?>
            <?php if ($product['is_best_seller']): ?>
              <span class="best-seller-badge">Best Seller</span>
            <?php endif; ?>
            <button class="fav-btn <?= (isset($_SESSION['user_id'])) ? '' : '' ?>"
              onclick="toggleFav(this, <?= $product['id'] ?>)"
              title="Add to favorites">
              <i class="fas fa-heart"></i>
            </button>
          </div>
          <div class="product-body">
            <div class="product-category"><?= htmlspecialchars($product['category']) ?></div>
            <div class="product-name"><?= htmlspecialchars($product['name']) ?></div>
            <div class="product-desc"><?= htmlspecialchars($product['description']) ?></div>
            <div class="product-price"><?= format_price($product['price']) ?></div>
            <div style="font-size:0.85rem;margin:8px 0;font-weight:700;display:flex;align-items:center;gap:6px">
              <i class="fas fa-boxes" style="color:var(--purple-light)"></i>
              <span style="color:<?= $product['stock'] > 0 ? 'var(--success)' : 'var(--danger)' ?>">
                <?= $product['stock'] > 0 ? $product['stock'] . ' in stock' : 'Out of Stock' ?>
              </span>
            </div>
            <?php if ($product['is_customizable'] && !empty($sugar_opts)): ?>
            <select class="sugar-select" id="sugar_<?= $product['id'] ?>" <?= $product['stock'] <= 0 ? 'disabled' : '' ?>>
              <option value="">Select Sugar Level</option>
              <?php foreach ($sugar_opts as $opt): ?>
              <option value="<?= $opt ?>"><?= $opt ?> Sugar</option>
              <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <div class="product-actions">
              <button class="btn btn-outline btn-sm" onclick="addToCart(<?= $product['id'] ?>, '<?= addslashes($product['name']) ?>')" <?= $product['stock'] <= 0 ? 'disabled' : '' ?> title="<?= $product['stock'] <= 0 ? 'Out of stock' : 'Add to cart' ?>">
                <i class="fas fa-cart-plus"></i> Cart
              </button>
              <button class="btn btn-primary btn-sm" onclick="buyNow(<?= $product['id'] ?>, '<?= addslashes($product['name']) ?>')" <?= $product['stock'] <= 0 ? 'disabled' : '' ?> title="<?= $product['stock'] <= 0 ? 'Out of stock' : 'Buy now' ?>">
                <i class="fas fa-bolt"></i> Buy
              </button>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- REVIEWS SECTION -->
<?php if (!empty($reviews)): ?>
<section class="section reviews-section" id="reviews">
  <div class="container">
    <div class="text-center">
      <h2 class="section-title">What Our <span class="text-purple">Customers</span> Say</h2>
      <p class="section-sub">Real reviews from our beloved community</p>
    </div>
    <div class="reviews-grid stagger">
      <?php foreach ($reviews as $review): ?>
      <div class="review-card">
        <div class="review-stars">
          <?php for ($s = 1; $s <= 5; $s++): ?>
            <i class="fas fa-star" style="<?= $s <= $review['rating'] ? 'color:var(--gold)' : 'color:#ddd' ?>"></i>
          <?php endfor; ?>
        </div>
        <p class="review-comment"><?= htmlspecialchars($review['comment']) ?></p>
        <div class="review-author">
          <div class="review-avatar"><?= strtoupper(substr($review['display_name'], 0, 1)) ?></div>
          <div>
            <div class="review-name"><?= htmlspecialchars($review['display_name']) ?></div>
            <div class="review-date"><?= date('F j, Y', strtotime($review['created_at'])) ?></div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- CONTACT SECTION -->
<section class="section" id="contact" style="background:white">
  <div class="container">
    <div class="text-center">
      <h2 class="section-title">Find <span class="text-purple">Us</span></h2>
      <p class="section-sub">We'd love to hear from you</p>
    </div>
    <div class="contact-grid">
      <div>
        <div class="contact-info-list">
          <div class="contact-info-item">
            <div class="contact-icon"><i class="fas fa-map-marker-alt"></i></div>
            <div><strong>Address</strong><span><?= htmlspecialchars($store['address'] ?? 'Davao City, Philippines') ?></span></div>
          </div>
          <div class="contact-info-item">
            <div class="contact-icon"><i class="fas fa-phone"></i></div>
            <div><strong>Phone</strong><span><?= htmlspecialchars($store['phone'] ?? '+63 912 345 6789') ?></span></div>
          </div>
          <div class="contact-info-item">
            <div class="contact-icon"><i class="fas fa-envelope"></i></div>
            <div><strong>Email</strong><span><?= htmlspecialchars($store['email'] ?? 'hello@brewhaus.ph') ?></span></div>
          </div>
          <?php if (!empty($store['facebook_url'])): ?>
          <div class="contact-info-item">
            <div class="contact-icon"><i class="fab fa-facebook-f"></i></div>
            <div><strong>Facebook</strong><a href="<?= htmlspecialchars($store['facebook_url']) ?>" target="_blank" style="color:var(--purple-main)">Follow us on Facebook</a></div>
          </div>
          <?php endif; ?>
          <?php if (!empty($store['instagram_url'])): ?>
          <div class="contact-info-item">
            <div class="contact-icon"><i class="fab fa-instagram"></i></div>
            <div><strong>Instagram</strong><a href="<?= htmlspecialchars($store['instagram_url']) ?>" target="_blank" style="color:var(--purple-main)">@brewhaus</a></div>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="contact-map">
        <?php if (!empty($store['google_maps_embed'])): ?>
          <?= $store['google_maps_embed'] ?>
        <?php else: ?>
          <div class="map-placeholder">
            <i class="fas fa-map-marked-alt" style="font-size:3rem;color:var(--purple-light)"></i>
            <p style="color:var(--text-light)">Google Maps embed will appear here<br>Set it in Owner Settings</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer class="footer">
  <div class="footer-main">
    <div class="container">
      <div class="footer-grid">
        <div class="footer-brand">
          <div class="nav-brand" style="color:white;margin-bottom:16px">
            <?php if (!empty($store['logo'])): ?>
              <img src="uploads/avatars/<?= htmlspecialchars($store['logo']) ?>" alt="Logo" style="width:80px;height:80px;border-radius:50%;object-fit:cover;margin-right:8px">
            <?php else: ?>
              <div class="brand-icon">☕</div>
            <?php endif; ?>
            <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?>
          </div>
          <p>Crafted with love and served with warmth. Your neighborhood coffee destination in Balingasag, Misamis Oriental.</p>
          <div class="social-links">
            <?php if (!empty($store['facebook_url'])): ?>
              <a href="<?= htmlspecialchars($store['facebook_url']) ?>" target="_blank" class="social-link"><i class="fab fa-facebook-f"></i></a>
            <?php endif; ?>
            <?php if (!empty($store['instagram_url'])): ?>
              <a href="<?= htmlspecialchars($store['instagram_url']) ?>" target="_blank" class="social-link"><i class="fab fa-instagram"></i></a>
            <?php endif; ?>
            <?php if (!empty($store['twitter_url'])): ?>
              <a href="<?= htmlspecialchars($store['twitter_url']) ?>" target="_blank" class="social-link"><i class="fab fa-twitter"></i></a>
            <?php endif; ?>
          </div>
        </div>
        <div>
          <h4 class="footer-heading">Quick Links</h4>
          <div class="footer-links">
            <a href="#home">Home</a>
            <a href="#items">Items</a>
            <a href="#reviews">Reviews</a>
            <a href="#contact">Contact Us</a>
          </div>
        </div>
        <div>
          <h4 class="footer-heading">Contact Info</h4>
          <div class="footer-contact-item"><i class="fas fa-map-marker-alt"></i><?= htmlspecialchars($store['address'] ?? '') ?></div>
          <div class="footer-contact-item"><i class="fas fa-phone"></i><?= htmlspecialchars($store['phone'] ?? '') ?></div>
          <div class="footer-contact-item"><i class="fas fa-envelope"></i><?= htmlspecialchars($store['email'] ?? '') ?></div>
        </div>
      </div>
    </div>
  </div>
  <div class="footer-bottom">
    <div class="container">
      &copy; <?= date('Y') ?> <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?>. All rights reserved.
      <?php if (!empty($store['owner_name'])): ?>
        &nbsp;|&nbsp; Owner: <?= htmlspecialchars($store['owner_name']) ?>
      <?php endif; ?>
    </div>
  </div>
</footer>

<!-- TOAST -->
<div id="toast" style="position:fixed;bottom:30px;right:30px;z-index:9999;display:none">
  <div id="toastMsg" style="background:var(--purple-deep);color:white;padding:14px 24px;border-radius:var(--radius-md);box-shadow:var(--shadow-lg);font-weight:600;font-size:0.92rem;display:flex;align-items:center;gap:10px;min-width:260px"></div>
</div>

<script>
// ===== CAROUSEL =====
let currentSlide = 0;
const slides = document.querySelectorAll('.carousel-slide');
const dots = document.querySelectorAll('.carousel-dot');
let autoTimer;

function goToSlide(n) {
  slides[currentSlide]?.classList.remove('active');
  dots[currentSlide]?.classList.remove('active');
  currentSlide = (n + slides.length) % slides.length;
  slides[currentSlide]?.classList.add('active');
  dots[currentSlide]?.classList.add('active');
}
function changeSlide(dir) { goToSlide(currentSlide + dir); resetAuto(); }
function resetAuto() {
  clearInterval(autoTimer);
  if (slides.length > 1) autoTimer = setInterval(() => changeSlide(1), 5000);
}
if (slides.length > 1) resetAuto();

// ===== FILTER =====
function filterProducts(cat, btn) {
  document.querySelectorAll('.filter-item').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('.product-card').forEach(card => {
    card.style.display = (cat === 'All' || card.dataset.category === cat) ? '' : 'none';
  });
}

// ===== MOBILE MENU =====
function toggleMenu() {
  document.getElementById('navLinks').classList.toggle('open');
}

// ===== TOAST =====
function showToast(msg, type = 'success') {
  const t = document.getElementById('toast');
  const m = document.getElementById('toastMsg');
  const icons = { success: '✅', error: '❌', info: 'ℹ️', warn: '⚠️' };
  m.innerHTML = `${icons[type] || '✅'} ${msg}`;
  m.style.background = type === 'error' ? 'var(--danger)' : type === 'warn' ? 'var(--warning)' : 'var(--purple-deep)';
  t.style.display = 'block';
  setTimeout(() => t.style.display = 'none', 3500);
}

// ===== CART =====
function addToCart(productId, name) {
  <?php if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer'): ?>
    if (confirm('Please login as a customer to add items to cart. Go to login page?')) {
      window.location = 'auth/login.php?role=customer';
    }
    return;
  <?php endif; ?>
  const sugar = document.getElementById('sugar_' + productId);
  const sugarVal = sugar ? sugar.value : '';
  fetch('api/cart.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({ action: 'add', product_id: productId, sugar_level: sugarVal })
  }).then(r => r.json()).then(d => {
    if (d.success) {
      showToast(name + ' added to cart!');
      const badge = document.getElementById('cartBadge');
      if (badge) badge.textContent = d.cart_count;
      else {
        const btn = document.querySelector('.nav-cart-btn');
        if (btn) btn.innerHTML += `<span class="cart-badge" id="cartBadge">${d.cart_count}</span>`;
      }
    } else {
      showToast(d.message || 'Failed to add to cart', 'error');
    }
  }).catch(() => showToast('Something went wrong', 'error'));
}

function buyNow(productId, name) {
  <?php if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer'): ?>
    if (confirm('Please login as a customer to buy. Go to login page?')) {
      window.location = 'auth/login.php?role=customer';
    }
    return;
  <?php endif; ?>
  const sugar = document.getElementById('sugar_' + productId);
  const sugarVal = sugar ? sugar.value : '';
  fetch('api/cart.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({ action: 'add', product_id: productId, sugar_level: sugarVal })
  }).then(r => r.json()).then(d => {
    if (d.success) window.location = 'customer/cart.php';
    else showToast(d.message || 'Failed', 'error');
  });
}

function toggleFav(btn, productId) {
  <?php if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer'): ?>
    if (confirm('Please login to save favorites. Go to login page?')) window.location = 'auth/login.php?role=customer';
    return;
  <?php endif; ?>
  fetch('api/favorites.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({ product_id: productId })
  }).then(r => r.json()).then(d => {
    btn.classList.toggle('active', d.favorited);
    showToast(d.favorited ? 'Added to favorites!' : 'Removed from favorites', d.favorited ? 'success' : 'info');
  });
}

// ===== NOTIFICATIONS =====
<?php if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'customer'): ?>
const notifBtn = document.getElementById('notifBtn');
const notifDropdown = document.getElementById('notifDropdown');
notifBtn.addEventListener('click', (e) => {
  e.stopPropagation();
  notifDropdown.classList.toggle('open');
  if (notifDropdown.classList.contains('open')) loadNotifications();
});
document.addEventListener('click', () => notifDropdown.classList.remove('open'));
notifDropdown.addEventListener('click', e => e.stopPropagation());

function loadNotifications() {
  fetch('api/notifications.php?action=list')
    .then(r => r.json()).then(d => {
      const badge = document.getElementById('notifBadge');
      const list = document.getElementById('notifList');
      if (d.unread_count > 0) {
        badge.style.display = 'flex';
        badge.textContent = d.unread_count > 9 ? '9+' : d.unread_count;
      } else {
        badge.style.display = 'none';
      }
      if (!d.notifications || d.notifications.length === 0) {
        list.innerHTML = '<div class="notif-empty"><i class="fas fa-bell-slash" style="font-size:2rem;color:var(--border);margin-bottom:8px;display:block"></i>No notifications yet</div>';
        return;
      }
      list.innerHTML = d.notifications.map(n => `
        <div class="notif-item ${n.is_read ? '' : 'unread'}" onclick="goToOrder(${n.order_id}, ${n.id})">
          <div class="notif-title">${n.title}</div>
          <div class="notif-msg">${n.message}</div>
          <div class="notif-time">${n.time_ago}</div>
        </div>
      `).join('');
    });
}

function goToOrder(orderId, notifId) {
  fetch('api/notifications.php?action=mark_read&id=' + notifId);
  window.location = 'customer/orders.php' + (orderId ? '?order=' + orderId : '');
}

function markAllRead() {
  fetch('api/notifications.php?action=mark_all_read')
    .then(() => { document.getElementById('notifBadge').style.display = 'none'; loadNotifications(); });
}

// Poll every 12 seconds
setInterval(() => {
  fetch('api/notifications.php?action=count')
    .then(r => r.json()).then(d => {
      const badge = document.getElementById('notifBadge');
      if (d.count > 0) { badge.style.display = 'flex'; badge.textContent = d.count > 9 ? '9+' : d.count; }
      else badge.style.display = 'none';
    });
}, 12000);
loadNotifications();
<?php endif; ?>

// Hide skeleton loader when page is fully loaded
window.addEventListener('load', () => {
  const loader = document.getElementById('skeletonLoader');
  loader.classList.add('fade-out');
  document.body.classList.add('page-loaded');
  
  // Remove the loader from DOM after fade out completes
  setTimeout(() => {
    loader.style.display = 'none';
  }, 500);
});

// Fallback: Hide loader after 3 seconds just in case
setTimeout(() => {
  const loader = document.getElementById('skeletonLoader');
  if (loader && loader.style.display !== 'none') {
    loader.classList.add('fade-out');
    setTimeout(() => {
      loader.style.display = 'none';
    }, 500);
  }
}, 3000);

// Smooth scroll nav
document.querySelectorAll('a[href^="#"]').forEach(a => {
  a.addEventListener('click', e => {
    e.preventDefault();
    const target = document.querySelector(a.getAttribute('href'));
    if (target) { target.scrollIntoView({ behavior: 'smooth' }); document.getElementById('navLinks').classList.remove('open'); }
  });
});

// Active nav on scroll
const sections = document.querySelectorAll('section[id]');
window.addEventListener('scroll', () => {
  let current = '';
  sections.forEach(s => { if (window.scrollY >= s.offsetTop - 100) current = s.id; });
  document.querySelectorAll('.nav-links a').forEach(a => {
    a.classList.toggle('active', a.getAttribute('href') === '#' + current);
  });
});
</script>
</body>
</html>

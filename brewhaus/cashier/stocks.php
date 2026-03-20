<?php
session_start();
require_once '../config/db.php';
require_auth('cashier');

$store = get_store_settings($pdo);
$success = ''; $error = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Add/Edit Product
    if ($action === 'save_product') {
        $id          = (int)($_POST['product_id'] ?? 0);
        $name        = sanitize($_POST['name'] ?? '');
        $category    = sanitize($_POST['category'] ?? '');
        $description = sanitize($_POST['description'] ?? '');
        $price       = (float)($_POST['price'] ?? 0);
        $stock       = (int)($_POST['stock'] ?? 0);
        $is_best     = isset($_POST['is_best_seller']) ? 1 : 0;
        $is_custom   = isset($_POST['is_customizable']) ? 1 : 0;
        $is_active   = isset($_POST['is_active']) ? 1 : 0;

        if (empty($name) || empty($category) || $price <= 0) {
            $error = 'Name, category and price are required.';
        } else {
            $image_path = null;
            if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
                $allowed = ['jpg','jpeg','png','gif','webp'];
                $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed)) {
                    $error = 'Invalid image format. Use JPG, PNG, GIF or WebP.';
                } elseif ($_FILES['image']['size'] > 3 * 1024 * 1024) {
                    $error = 'Image must be under 3MB.';
                } else {
                    $image_path = uniqid('prod_') . '.' . $ext;
                    move_uploaded_file($_FILES['image']['tmp_name'], UPLOAD_DIR . 'products/' . $image_path);
                }
            }

            if (!$error) {
                if ($id > 0) {
                    // Edit
                    if ($image_path) {
                        $pdo->prepare("UPDATE products SET name=?,category=?,description=?,price=?,stock=?,is_best_seller=?,is_customizable=?,is_active=?,image=? WHERE id=?")
                            ->execute([$name,$category,$description,$price,$stock,$is_best,$is_custom,$is_active,$image_path,$id]);
                    } else {
                        $pdo->prepare("UPDATE products SET name=?,category=?,description=?,price=?,stock=?,is_best_seller=?,is_customizable=?,is_active=? WHERE id=?")
                            ->execute([$name,$category,$description,$price,$stock,$is_best,$is_custom,$is_active,$id]);
                    }
                    // Update customization
                    if ($is_custom) {
                        $opts = json_encode(['0%','25%','50%','75%','100%']);
                        $pdo->prepare("INSERT INTO product_customizations (product_id,customization_type,options) VALUES (?,?,?) ON DUPLICATE KEY UPDATE options=VALUES(options)")
                            ->execute([$id,'sugar_level',$opts]);
                    } else {
                        $pdo->prepare("DELETE FROM product_customizations WHERE product_id=?")->execute([$id]);
                    }
                    $success = 'Product updated successfully!';
                } else {
                    // New
                    $pdo->prepare("INSERT INTO products (name,category,description,price,stock,is_best_seller,is_customizable,is_active,image) VALUES (?,?,?,?,?,?,?,?,?)")
                        ->execute([$name,$category,$description,$price,$stock,$is_best,$is_custom,$is_active,$image_path]);
                    $new_id = $pdo->lastInsertId();
                    if ($is_custom) {
                        $opts = json_encode(['0%','25%','50%','75%','100%']);
                        $pdo->prepare("INSERT INTO product_customizations (product_id,customization_type,options) VALUES (?,?,?)")
                            ->execute([$new_id,'sugar_level',$opts]);
                    }
                    $success = 'Product added successfully!';
                }
            }
        }
    }

    // Add stock only
    if ($action === 'add_stock') {
        $id    = (int)$_POST['product_id'];
        $qty   = (int)$_POST['qty'];
        $pdo->prepare("UPDATE products SET stock = stock + ? WHERE id = ?")->execute([$qty, $id]);
        $success = 'Stock updated!';
    }

    // Toggle active
    if ($action === 'toggle_active') {
        $id = (int)$_POST['product_id'];
        $pdo->prepare("UPDATE products SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $success = 'Product visibility updated!';
    }

    // Delete product
    if ($action === 'delete_product') {
        $id = (int)$_POST['product_id'];
        $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
        $success = 'Product deleted.';
    }

    // Upload carousel image
    if ($action === 'upload_carousel') {
        if (isset($_FILES['carousel_img']) && $_FILES['carousel_img']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['carousel_img']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                $filename = uniqid('carousel_') . '.' . $ext;
                move_uploaded_file($_FILES['carousel_img']['tmp_name'], UPLOAD_DIR . 'carousel/' . $filename);
                $caption = sanitize($_POST['caption'] ?? '');
                $pdo->prepare("INSERT INTO carousel_images (image_path, caption, uploaded_by) VALUES (?,?,?)")
                    ->execute([$filename, $caption, $_SESSION['user_id']]);
                $success = 'Carousel image uploaded!';
            }
        }
    }

    // Delete carousel image
    if ($action === 'delete_carousel') {
        $id = (int)$_POST['carousel_id'];
        $img = $pdo->prepare("SELECT image_path FROM carousel_images WHERE id=?");
        $img->execute([$id]);
        $row = $img->fetch();
        if ($row) {
            @unlink(UPLOAD_DIR . 'carousel/' . $row['image_path']);
            $pdo->prepare("DELETE FROM carousel_images WHERE id=?")->execute([$id]);
        }
        $success = 'Carousel image removed.';
    }
}

$products  = $pdo->query("SELECT * FROM products ORDER BY category, name")->fetchAll();
$carousels = $pdo->query("SELECT * FROM carousel_images ORDER BY sort_order, id")->fetchAll();
$cats = ['Coffee','Non-Coffee','Iced-Coffee','Milk-Tea'];

// Get product for edit
$edit_product = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id=?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_product = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Add Stocks — <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?> Cashier</title>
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

.img-preview { width:100%;height:160px;object-fit:cover;border-radius:var(--radius-md);margin-top:10px;display:none; }
.product-row { display:grid;grid-template-columns:60px 1fr auto auto auto auto;gap:12px;align-items:center;padding:14px 0;border-bottom:1px solid var(--border); }
.product-row:last-child { border-bottom:none; }
.stock-chip { background:var(--purple-ghost);color:var(--purple-main);padding:4px 12px;border-radius:20px;font-weight:800;font-size:0.85rem; }
.low-stock { background:#fef2f2;color:var(--danger); }
</style>
</head>
<body>
<!-- SKELETON LOADER -->
<div id="skeletonLoader" style="background:var(--cream)">
  <div style="width:100%;padding:40px">
    <div class="skeleton-item" style="height:60px"></div>
    <div class="skeleton-item" style="height:200px"></div>
  </div>
</div>
<div class="dashboard-layout">
  <?php include '../includes/sidebar_cashier.php'; ?>
  <div class="dashboard-main">
    <div class="dash-header">
      <div class="dash-header-title">Add Stocks & Products</div>
    </div>
    <div class="dash-content">

      <?php if ($success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $success ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= $error ?></div><?php endif; ?>

      <div style="display:grid;grid-template-columns:1fr 1fr;gap:28px;margin-bottom:28px">

        <!-- ADD/EDIT PRODUCT FORM -->
        <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
          <h3 style="font-size:1.1rem;color:var(--purple-deep);margin-bottom:20px">
            <i class="fas fa-plus-circle" style="color:var(--purple-main)"></i>
            <?= $edit_product ? 'Edit Product' : 'Add New Product' ?>
          </h3>
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="save_product">
            <input type="hidden" name="product_id" value="<?= $edit_product['id'] ?? 0 ?>">
            <div class="form-group">
              <label class="form-label">Product Name *</label>
              <input type="text" name="name" class="form-control" required value="<?= htmlspecialchars($edit_product['name'] ?? '') ?>" placeholder="e.g. Caramel Macchiato">
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label">Category *</label>
                <select name="category" class="form-control form-select" required>
                  <option value="">Select category</option>
                  <?php foreach ($cats as $c): ?>
                    <option value="<?= $c ?>" <?= ($edit_product['category'] ?? '') === $c ? 'selected' : '' ?>><?= $c ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Price (₱) *</label>
                <input type="number" name="price" class="form-control" step="0.01" min="0" required value="<?= $edit_product['price'] ?? '' ?>" placeholder="0.00">
              </div>
            </div>
            <div class="form-group">
              <label class="form-label">Description</label>
              <textarea name="description" class="form-control" rows="2" placeholder="Short description..."><?= htmlspecialchars($edit_product['description'] ?? '') ?></textarea>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label">Stock Quantity</label>
                <input type="number" name="stock" class="form-control" min="0" value="<?= $edit_product['stock'] ?? 0 ?>">
              </div>
              <div class="form-group">
                <label class="form-label">Product Image</label>
                <input type="file" name="image" class="form-control" accept="image/*" onchange="previewImg(this)">
              </div>
            </div>
            <img id="imgPreview" class="img-preview" src="" alt="Preview">
            <?php if (!empty($edit_product['image'])): ?>
              <img src="../uploads/products/<?= htmlspecialchars($edit_product['image']) ?>" class="img-preview" style="display:block" alt="Current">
            <?php endif; ?>
            <div style="display:flex;gap:20px;flex-wrap:wrap;margin:16px 0">
              <label class="checkbox-wrap">
                <input type="checkbox" name="is_best_seller" <?= !empty($edit_product['is_best_seller']) ? 'checked' : '' ?>>
                <label>⭐ Best Seller</label>
              </label>
              <label class="checkbox-wrap">
                <input type="checkbox" name="is_customizable" <?= !isset($edit_product) || !empty($edit_product['is_customizable']) ? 'checked' : '' ?>>
                <label>🍬 Sugar Level</label>
              </label>
              <label class="checkbox-wrap">
                <input type="checkbox" name="is_active" <?= !isset($edit_product) || !empty($edit_product['is_active']) ? 'checked' : '' ?>>
                <label>👁 Visible</label>
              </label>
            </div>
            <div style="display:flex;gap:10px">
              <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $edit_product ? 'Update Product' : 'Add Product' ?></button>
              <?php if ($edit_product): ?>
                <a href="stocks.php" class="btn btn-cream"><i class="fas fa-times"></i> Cancel</a>
              <?php endif; ?>
            </div>
          </form>
        </div>

        <!-- CAROUSEL UPLOAD -->
        <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
          <h3 style="font-size:1.1rem;color:var(--purple-deep);margin-bottom:20px">
            <i class="fas fa-images" style="color:var(--purple-main)"></i> Manage Carousel
          </h3>
          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="upload_carousel">
            <div class="form-group">
              <label class="form-label">Upload Image</label>
              <input type="file" name="carousel_img" class="form-control" accept="image/*" required onchange="previewCarousel(this)">
              <img id="carouselPreview" class="img-preview" src="" alt="">
            </div>
            <div class="form-group">
              <label class="form-label">Caption (Optional)</label>
              <input type="text" name="caption" class="form-control" placeholder="e.g. Sip the Extraordinary">
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-upload"></i> Upload</button>
          </form>

          <?php if (!empty($carousels)): ?>
          <div style="margin-top:20px;border-top:1px solid var(--border);padding-top:16px">
            <div style="font-weight:700;color:var(--purple-deep);font-size:0.9rem;margin-bottom:12px">Current Slides</div>
            <div style="display:flex;flex-direction:column;gap:10px">
            <?php foreach ($carousels as $ci): ?>
            <div style="display:flex;align-items:center;gap:12px;background:var(--purple-ghost);padding:10px;border-radius:var(--radius-md)">
              <img src="../uploads/carousel/<?= htmlspecialchars($ci['image_path']) ?>" style="width:64px;height:44px;object-fit:cover;border-radius:var(--radius-sm)">
              <div style="flex:1;min-width:0">
                <div style="font-size:0.85rem;font-weight:700;color:var(--purple-deep);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($ci['caption'] ?: 'No caption') ?></div>
              </div>
              <form method="POST" onsubmit="return confirm('Delete this carousel image?')">
                <input type="hidden" name="action" value="delete_carousel">
                <input type="hidden" name="carousel_id" value="<?= $ci['id'] ?>">
                <button class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
              </form>
            </div>
            <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- PRODUCT LIST -->
      <div style="background:white;border-radius:var(--radius-xl);padding:28px;box-shadow:var(--shadow-sm);border:1px solid var(--border)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:12px">
          <h3 style="font-size:1.1rem;color:var(--purple-deep)">All Products (<?= count($products) ?>)</h3>
          <input type="text" id="searchProd" class="form-control" style="width:220px" placeholder="🔍 Search products..." oninput="filterTable()">
        </div>

        <?php foreach ($cats as $cat): ?>
        <?php $cat_prods = array_filter($products, fn($p) => $p['category'] === $cat); ?>
        <?php if (empty($cat_prods)) continue; ?>
        <div style="margin-bottom:24px">
          <div style="font-size:0.78rem;text-transform:uppercase;letter-spacing:0.1em;font-weight:800;color:var(--purple-light);margin-bottom:10px;padding:8px 0;border-bottom:2px solid var(--purple-pale)"><?= $cat ?></div>
          <?php foreach ($cat_prods as $prod): ?>
          <div class="product-row" data-name="<?= htmlspecialchars(strtolower($prod['name'])) ?>">
            <?php if ($prod['image']): ?>
              <img src="../uploads/products/<?= htmlspecialchars($prod['image']) ?>" style="width:56px;height:56px;border-radius:var(--radius-sm);object-fit:cover">
            <?php else: ?>
              <div style="width:56px;height:56px;border-radius:var(--radius-sm);background:var(--purple-ghost);display:flex;align-items:center;justify-content:center;font-size:1.5rem">☕</div>
            <?php endif; ?>
            <div>
              <div style="font-weight:700;color:var(--purple-deep)"><?= htmlspecialchars($prod['name']) ?></div>
              <div style="font-size:0.8rem;color:var(--text-muted)">
                <?= format_price($prod['price']) ?>
                <?php if ($prod['is_best_seller']): ?> · <span style="color:var(--gold)">⭐ Best Seller</span><?php endif; ?>
                <?php if (!$prod['is_active']): ?> · <span style="color:var(--danger)">Hidden</span><?php endif; ?>
              </div>
            </div>
            <span class="stock-chip <?= $prod['stock'] <= 5 ? 'low-stock' : '' ?>">
              <?= $prod['stock'] <= 5 ? '⚠️ ' : '' ?><?= $prod['stock'] ?> left
            </span>
            <!-- Quick Add Stock -->
            <form method="POST" style="display:flex;gap:6px;align-items:center">
              <input type="hidden" name="action" value="add_stock">
              <input type="hidden" name="product_id" value="<?= $prod['id'] ?>">
              <input type="number" name="qty" class="form-control" style="width:64px;padding:6px 8px;font-size:0.85rem" min="1" value="10">
              <button class="btn btn-sm btn-success" title="Add stock"><i class="fas fa-plus"></i></button>
            </form>
            <!-- Edit -->
            <a href="stocks.php?edit=<?= $prod['id'] ?>" class="btn btn-sm btn-outline"><i class="fas fa-edit"></i></a>
            <!-- Toggle/Delete -->
            <div style="display:flex;gap:6px">
              <form method="POST" onsubmit="return confirm('Toggle visibility?')">
                <input type="hidden" name="action" value="toggle_active">
                <input type="hidden" name="product_id" value="<?= $prod['id'] ?>">
                <button class="btn btn-sm btn-cream" title="<?= $prod['is_active']?'Hide':'Show' ?>">
                  <i class="fas fa-<?= $prod['is_active']?'eye-slash':'eye' ?>"></i>
                </button>
              </form>
              <form method="POST" onsubmit="return confirm('Delete this product permanently?')">
                <input type="hidden" name="action" value="delete_product">
                <input type="hidden" name="product_id" value="<?= $prod['id'] ?>">
                <button class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<script>
function previewImg(input) {
  const img = document.getElementById('imgPreview');
  if (input.files[0]) { img.src = URL.createObjectURL(input.files[0]); img.style.display='block'; }
}
function previewCarousel(input) {
  const img = document.getElementById('carouselPreview');
  if (input.files[0]) { img.src = URL.createObjectURL(input.files[0]); img.style.display='block'; }
}
function filterTable() {
  const q = document.getElementById('searchProd').value.toLowerCase();
  document.querySelectorAll('.product-row').forEach(row => {
    row.style.display = row.dataset.name.includes(q) ? '' : 'none';
  });
}
<?php if ($edit_product): ?>
document.querySelector('[name="name"]').scrollIntoView({behavior:'smooth', block:'center'});
<?php endif; ?>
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

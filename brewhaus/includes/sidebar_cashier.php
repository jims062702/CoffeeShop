<?php $current = basename($_SERVER['PHP_SELF']); ?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="sidebar-brand-icon">
      <?php if (!empty($store['logo'])): ?>
        <img src="<?= APP_URL ?>/uploads/avatars/<?= htmlspecialchars($store['logo']) ?>" alt="Logo" style="width:100%;height:100%;border-radius:50%;object-fit:cover">
      <?php else: ?>
        <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:1.5rem">☕</div>
      <?php endif; ?>
    </div>
    <div class="sidebar-brand-text">
      Gasang Coffee Cashier
      <span>Cashier Panel</span>
    </div>
  </div>
  <nav class="sidebar-nav">
    <div class="sidebar-section-label">Main</div>
    <a href="dashboard.php" class="sidebar-link <?= $current==='dashboard.php'?'active':'' ?>">
      <i class="fas fa-th-large"></i> Dashboard
    </a>
    <a href="orders.php" class="sidebar-link <?= $current==='orders.php'?'active':'' ?>">
      <i class="fas fa-clipboard-list"></i> View Orders
      <?php
      $new = $pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'waiting'")->fetchColumn();
      if ($new > 0): ?>
        <span style="margin-left:auto;background:var(--danger);color:white;font-size:0.7rem;font-weight:800;padding:2px 7px;border-radius:10px"><?= $new ?></span>
      <?php endif; ?>
    </a>
    <a href="stocks.php" class="sidebar-link <?= $current==='stocks.php'?'active':'' ?>">
      <i class="fas fa-box-open"></i> Add Stocks
    </a>
    <a href="reports.php" class="sidebar-link <?= $current==='reports.php'?'active':'' ?>">
      <i class="fas fa-chart-bar"></i> Reports
    </a>
    <div class="sidebar-section-label" style="margin-top:24px">Tools</div>
    <a href="../index.php" class="sidebar-link">
      <i class="fas fa-store"></i> View Storefront
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-user-avatar"><?= strtoupper(substr($_SESSION['name'] ?? 'C', 0, 1)) ?></div>
      <div class="sidebar-user-info">
        <div class="sidebar-user-name"><?= htmlspecialchars($_SESSION['name'] ?? 'Cashier') ?></div>
        <div class="sidebar-user-role">Cashier</div>
      </div>
    </div>
    <a href="../auth/logout.php" style="display:flex;align-items:center;gap:8px;padding:10px 14px;color:rgba(255,255,255,0.5);font-size:0.85rem;margin-top:8px;transition:var(--transition)" onmouseover="this.style.color='white'" onmouseout="this.style.color='rgba(255,255,255,0.5)'">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </div>
</aside>

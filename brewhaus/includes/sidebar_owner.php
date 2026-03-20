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
      Gasang Coffee Shop
      <span>Owner Panel</span>
    </div>
  </div>
  <nav class="sidebar-nav">
    <div class="sidebar-section-label">Overview</div>
    <a href="dashboard.php" class="sidebar-link <?= $current==='dashboard.php'?'active':'' ?>">
      <i class="fas fa-th-large"></i> Dashboard
    </a>
    <a href="reports.php" class="sidebar-link <?= $current==='reports.php'?'active':'' ?>">
      <i class="fas fa-chart-line"></i> Full Reports
    </a>
    <div class="sidebar-section-label">Management</div>
    <a href="reviews.php" class="sidebar-link <?= $current==='reviews.php'?'active':'' ?>">
      <i class="fas fa-star"></i> Manage Reviews
      <?php
      $pending_rev = $pdo->query("SELECT COUNT(*) FROM reviews WHERE status='pending'")->fetchColumn();
      if ($pending_rev > 0): ?>
        <span style="margin-left:auto;background:var(--warning);color:white;font-size:0.7rem;font-weight:800;padding:2px 7px;border-radius:10px"><?= $pending_rev ?></span>
      <?php endif; ?>
    </a>
    <a href="staff.php" class="sidebar-link <?= $current==='staff.php'?'active':'' ?>">
      <i class="fas fa-users-cog"></i> Manage Staff
    </a>
    <a href="settings.php" class="sidebar-link <?= $current==='settings.php'?'active':'' ?>">
      <i class="fas fa-cog"></i> Store Settings
    </a>
    <div class="sidebar-section-label">Links</div>
    <a href="../index.php" class="sidebar-link">
      <i class="fas fa-store"></i> View Storefront
    </a>
    <a href="../cashier/dashboard.php" class="sidebar-link">
      <i class="fas fa-cash-register"></i> Cashier Panel
    </a>
  </nav>
  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-user-avatar">
        <?php if (!empty($_SESSION['avatar'])): ?>
          <img src="<?= APP_URL ?>/uploads/avatars/<?= htmlspecialchars($_SESSION['avatar']) ?>" alt="Avatar" style="width:100%;height:100%;border-radius:50%;object-fit:cover">
        <?php else: ?>
          <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--gold);color:var(--brown-dark);font-weight:800;font-size:1.2rem"><?= strtoupper(substr($_SESSION['name'] ?? 'O', 0, 1)) ?></div>
        <?php endif; ?>
      </div>
      <div class="sidebar-user-info">
        <div class="sidebar-user-name"><?= htmlspecialchars($_SESSION['name'] ?? 'Owner') ?></div>
        <div class="sidebar-user-role">Store Owner</div>
      </div>
    </div>
    <a href="../auth/logout.php" style="display:flex;align-items:center;gap:8px;padding:10px 14px;color:rgba(255,255,255,0.5);font-size:0.85rem;margin-top:8px;transition:var(--transition)" onmouseover="this.style.color='white'" onmouseout="this.style.color='rgba(255,255,255,0.5)'">
      <i class="fas fa-sign-out-alt"></i> Logout
    </a>
  </div>
</aside>

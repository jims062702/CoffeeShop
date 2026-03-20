<?php
// Customer Navigation Bar include
if (!isset($store)) $store = get_store_settings($pdo);
$cart_count = 0;
if (isset($_SESSION['user_id'])) {
    $cc = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
    $cc->execute([$_SESSION['user_id']]);
    $cart_count = (int)$cc->fetchColumn();
}
?>
<nav class="navbar">
  <div class="container">
    <div class="nav-inner">
      <a href="<?= APP_URL ?>/index.php" class="nav-brand">
        <?php if (!empty($store['logo'])): ?>
          <img src="<?= APP_URL ?>/uploads/avatars/<?= htmlspecialchars($store['logo']) ?>" alt="Logo" style="width:60px;height:60px;border-radius:50%;object-fit:cover;margin-right:8px">
        <?php else: ?>
          <div class="brand-icon">☕</div>
        <?php endif; ?>
        <?= htmlspecialchars($store['store_name'] ?? 'BrewHaus') ?>
      </a>
      <div class="nav-links" id="navLinks">
        <a href="<?= APP_URL ?>/index.php">Home</a>
        <a href="<?= APP_URL ?>/index.php#items">Menu</a>
        <a href="orders.php" <?= basename($_SERVER['PHP_SELF']) === 'orders.php' ? 'class="active"' : '' ?>>Orders</a>
        <a href="favorites.php" <?= basename($_SERVER['PHP_SELF']) === 'favorites.php' ? 'class="active"' : '' ?>>Favorites</a>
      </div>
      <div class="nav-actions">
        <!-- Cart -->
        <button class="nav-cart-btn" onclick="window.location='<?= APP_URL ?>/customer/cart.php'">
          <i class="fas fa-shopping-cart"></i>
          <?php if ($cart_count > 0): ?><span class="cart-badge" id="cartBadge"><?= $cart_count ?></span><?php endif; ?>
        </button>
        <!-- Notifications -->
        <div class="notif-wrapper">
          <button class="notif-btn" id="notifBtn"><i class="fas fa-bell"></i><span class="notif-badge" id="notifBadge" style="display:none">0</span></button>
          <div class="notif-dropdown" id="notifDropdown">
            <div class="notif-header">
              <h4>Notifications</h4>
              <a href="#" onclick="markAllRead();return false" style="font-size:0.8rem;color:var(--purple-main)">Mark all read</a>
            </div>
            <div class="notif-list" id="notifList"><div class="notif-empty">Loading...</div></div>
            <div style="padding:12px 20px;border-top:1px solid var(--border);text-align:center">
              <a href="orders.php" style="font-size:0.85rem;font-weight:700;color:var(--purple-main)">View All Orders</a>
            </div>
          </div>
        </div>
        <!-- Account -->
        <div class="login-dropdown">
          <button class="login-dropdown-btn">
            <i class="fas fa-user-circle"></i> <?= htmlspecialchars(explode(' ', $_SESSION['name'] ?? 'User')[0]) ?>
            <i class="fas fa-chevron-down" style="font-size:0.7rem"></i>
          </button>
          <div class="login-dropdown-menu">
            <a href="orders.php"><i class="fas fa-box"></i> My Orders</a>
            <a href="favorites.php"><i class="fas fa-heart"></i> Favorites</a>
            <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
            <a href="<?= APP_URL ?>/auth/logout.php" style="color:var(--danger)"><i class="fas fa-sign-out-alt"></i> Logout</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</nav>

<script>
// Notification Sound Handler & Real-Time Updates
const notificationAudio = new Audio('data:audio/wav;base64,UklGRiYAAABXQVZFZm10IBAAAAABAAEAQB8AAAB9AAACABAAZGF0YQIAAAAAAA==');
let lastNotificationCount = 0;

// Sound Configuration - Easily customizable
const SOUND_CONFIG = {
  customer: {
    volume: 3,  // 0.0 to 1.0 (increased from 0.3)
    frequencies: [800, 600, 400],
    duration: 0.3,
    type: 'bell'  // 'bell', 'chime', 'ping', 'custom'
  }
};

if (notifBtn) {
  notifBtn.addEventListener('click', e => { e.stopPropagation(); notifDropdown.classList.toggle('open'); if (notifDropdown.classList.contains('open')) loadNotifications(); });
  document.addEventListener('click', () => notifDropdown.classList.remove('open'));
  notifDropdown.addEventListener('click', e => e.stopPropagation());
}

// Create customizable notification sound using Web Audio API
function playNotificationSound(config = SOUND_CONFIG.customer) {
  try {
    const audioContext = new (window.AudioContext || window.webkitAudioContext)();
    const now = audioContext.currentTime;
    
    if (config.type === 'bell') {
      // Bell-like sound
      const osc = audioContext.createOscillator();
      const gain = audioContext.createGain();
      const filter = audioContext.createBiquadFilter();
      
      osc.connect(filter);
      filter.connect(gain);
      gain.connect(audioContext.destination);
      
      osc.frequency.setValueAtTime(config.frequencies[0], now);
      osc.frequency.exponentialRampToValueAtTime(config.frequencies[1], now + 0.1);
      osc.frequency.exponentialRampToValueAtTime(config.frequencies[2], now + 0.2);
      
      filter.type = 'highpass';
      filter.frequency.setValueAtTime(400, now);
      
      gain.gain.setValueAtTime(config.volume, now);
      gain.gain.exponentialRampToValueAtTime(0.01, now + config.duration);
      
      osc.type = 'sine';
      osc.start(now);
      osc.stop(now + config.duration);
    } 
    else if (config.type === 'chime') {
      // Soft chime sound
      for(let i = 0; i < 2; i++) {
        const osc = audioContext.createOscillator();
        const gain = audioContext.createGain();
        
        osc.connect(gain);
        gain.connect(audioContext.destination);
        
        const startTime = now + (i * 0.1);
        osc.frequency.setValueAtTime(1000 - (i * 200), startTime);
        
        gain.gain.setValueAtTime(config.volume, startTime);
        gain.gain.exponentialRampToValueAtTime(0.01, startTime + 0.15);
        
        osc.type = 'sine';
        osc.start(startTime);
        osc.stop(startTime + 0.15);
      }
    }
    else if (config.type === 'ping') {
      // Quick ping sound
      const osc = audioContext.createOscillator();
      const gain = audioContext.createGain();
      
      osc.connect(gain);
      gain.connect(audioContext.destination);
      
      osc.frequency.setValueAtTime(1200, now);
      osc.frequency.exponentialRampToValueAtTime(800, now + 0.1);
      
      gain.gain.setValueAtTime(config.volume, now);
      gain.gain.exponentialRampToValueAtTime(0.01, now + 0.1);
      
      osc.type = 'sine';
      osc.start(now);
      osc.stop(now + 0.1);
    }
  } catch (e) {
    console.log('Audio context not available');
  }
}

function loadNotifications() {
  fetch('<?= APP_URL ?>/api/notifications.php?action=list').then(r=>r.json()).then(d=>{
    const badge = document.getElementById('notifBadge');
    const list = document.getElementById('notifList');
    
    // Play sound if new unread notifications
    if(d.unread_count > lastNotificationCount && d.unread_count > 0) {
      playNotificationSound();
    }
    lastNotificationCount = d.unread_count;
    
    if(d.unread_count>0){badge.style.display='flex';badge.textContent=d.unread_count>9?'9+':d.unread_count;}else badge.style.display='none';
    if(!d.notifications||d.notifications.length===0){list.innerHTML='<div class="notif-empty"><i class="fas fa-bell-slash" style="font-size:2rem;color:var(--border);display:block;margin-bottom:8px"></i>No notifications</div>';return;}
    list.innerHTML=d.notifications.map(n=>`<div class="notif-item ${n.is_read?'':'unread'}" onclick="goToOrder(${n.order_id},${n.id})"><div class="notif-title">${n.title}</div><div class="notif-msg">${n.message}</div><div class="notif-time">${n.time_ago}</div></div>`).join('');
  });
}

function goToOrder(oid,nid){fetch('<?= APP_URL ?>/api/notifications.php?action=mark_read&id='+nid);window.location='<?= APP_URL ?>/customer/orders.php'+(oid?'?order='+oid:'');}

function markAllRead(){fetch('<?= APP_URL ?>/api/notifications.php?action=mark_all_read').then(()=>{document.getElementById('notifBadge').style.display='none';loadNotifications();});}

// Real-time notification checking - every 3 seconds for faster updates
const notificationCheckInterval = setInterval(()=>{fetch('<?= APP_URL ?>/api/notifications.php?action=count').then(r=>r.json()).then(d=>{const b=document.getElementById('notifBadge');if(d.count>0){b.style.display='flex';b.textContent=d.count>9?'9+':d.count;if(d.count>lastNotificationCount){playNotificationSound();}}else b.style.display='none';lastNotificationCount=d.count;});},3000);

// Also check when page becomes visible (tab focus)
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) {
    loadNotifications();
  }
});

// Check on user activity
document.addEventListener('click', () => { if (document.getElementById('notifDropdown')?.classList.contains('open')) loadNotifications(); }, true);

loadNotifications();
</script>

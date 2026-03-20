<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    redirect(APP_URL . '/auth/login.php?role=customer');
}

$user_id = $_SESSION['user_id'];
$order_id = (int)($_POST['order_id'] ?? 0);
$note     = sanitize($_POST['receipt_note'] ?? '');

// Verify this order belongs to the customer and is in rejected receipt state
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ? AND payment_status = 'rejected'");
$stmt->execute([$order_id, $user_id]);
$order = $stmt->fetch();

if (!$order) {
    redirect(APP_URL . '/customer/orders.php?error=invalid');
}

if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] !== 0) {
    redirect(APP_URL . '/customer/orders.php?order=' . $order_id . '&error=no_file');
}

$allowed = ['jpg','jpeg','png','gif','webp','pdf'];
$ext = strtolower(pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION));

if (!in_array($ext, $allowed)) {
    redirect(APP_URL . '/customer/orders.php?order=' . $order_id . '&error=invalid_type');
}

if ($_FILES['receipt']['size'] > 5 * 1024 * 1024) {
    redirect(APP_URL . '/customer/orders.php?order=' . $order_id . '&error=too_large');
}

// Delete old receipt if exists
if (!empty($order['receipt_image'])) {
    $old_path = UPLOAD_DIR . 'receipts/' . $order['receipt_image'];
    if (file_exists($old_path)) @unlink($old_path);
}

// Save new receipt
if (!is_dir(UPLOAD_DIR . 'receipts/')) {
    mkdir(UPLOAD_DIR . 'receipts/', 0755, true);
}

$receipt_path = 'rcpt_' . uniqid() . '.' . $ext;
move_uploaded_file($_FILES['receipt']['tmp_name'], UPLOAD_DIR . 'receipts/' . $receipt_path);

// Update order
$pdo->prepare("
    UPDATE orders
    SET receipt_image = ?, receipt_note = ?, payment_status = 'receipt_uploaded', order_status = 'waiting'
    WHERE id = ?
")->execute([$receipt_path, $note ?: null, $order_id]);

// Notify cashiers
$order_num = str_pad($order_id, 5, '0', STR_PAD_LEFT);
$cashiers = $pdo->query("SELECT id FROM users WHERE role IN ('cashier','owner') AND is_active = 1")->fetchAll();
foreach ($cashiers as $c) {
    create_notification($pdo, $c['id'],
        'Receipt Re-uploaded — Order #' . $order_num,
        'Customer re-uploaded a payment receipt for Order #' . $order_num . '. Please review.',
        $order_id
    );
}

redirect(APP_URL . '/customer/orders.php?order=' . $order_id . '&resubmitted=1');

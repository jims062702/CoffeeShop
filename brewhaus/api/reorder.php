<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    http_response_code(401);
    exit(json_encode(['error' => 'Unauthorized']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['error' => 'Method not allowed']));
}

$user_id = $_SESSION['user_id'];
$order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;

if (!$order_id) {
    http_response_code(400);
    exit(json_encode(['error' => 'Order ID required']));
}

try {
    // Verify order belongs to user and is rejected
    $orderStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND user_id = ? AND order_status = 'rejected'");
    $orderStmt->execute([$order_id, $user_id]);
    $order = $orderStmt->fetch();

    if (!$order) {
        http_response_code(404);
        exit(json_encode(['error' => 'Order not found or cannot be re-ordered']));
    }

    // Fetch items from rejected order
    $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $itemsStmt->execute([$order_id]);
    $order_items = $itemsStmt->fetchAll();

    if (empty($order_items)) {
        http_response_code(400);
        exit(json_encode(['error' => 'Order has no items']));
    }

    $pdo->beginTransaction();

    // Add items back to cart
    $cartStmt = $pdo->prepare("
        INSERT INTO cart (user_id, product_id, quantity, sugar_level)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)
    ");

    foreach ($order_items as $item) {
        $cartStmt->execute([
            $user_id,
            $item['product_id'],
            $item['quantity'],
            $item['sugar_level'] ?: null
        ]);
    }

    $pdo->commit();

    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'Items added to cart']);
    exit;

} catch (PDOException $e) {
    $pdo->rollBack();
    error_log('Reorder failed: ' . $e->getMessage());
    http_response_code(500);
    exit(json_encode(['error' => 'Unable to re-order. Please try again.']));
}

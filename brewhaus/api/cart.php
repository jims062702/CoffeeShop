<?php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    json_response(['success' => false, 'message' => 'Please login as customer first.'], 401);
}

$user_id = $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'add':
        $product_id  = (int)($input['product_id'] ?? 0);
        $quantity    = max(1, (int)($input['quantity'] ?? 1));
        $sugar_level = sanitize($input['sugar_level'] ?? '');

        // Validate product
        $stmt = $pdo->prepare("SELECT id, stock, is_active FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();

        if (!$product || !$product['is_active']) {
            json_response(['success' => false, 'message' => 'Product not found.']);
        }
        if ($product['stock'] < $quantity) {
            json_response(['success' => false, 'message' => 'Insufficient stock.']);
        }

        // Check if already in cart
        $stmt = $pdo->prepare("SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ? AND (sugar_level = ? OR (sugar_level IS NULL AND ? = ''))");
        $stmt->execute([$user_id, $product_id, $sugar_level, $sugar_level]);
        $existing = $stmt->fetch();

        if ($existing) {
            $pdo->prepare("UPDATE cart SET quantity = quantity + ? WHERE id = ?")->execute([$quantity, $existing['id']]);
        } else {
            $pdo->prepare("INSERT INTO cart (user_id, product_id, quantity, sugar_level) VALUES (?,?,?,?)")
                ->execute([$user_id, $product_id, $quantity, $sugar_level ?: null]);
        }

        $count = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
        $count->execute([$user_id]);
        json_response(['success' => true, 'cart_count' => (int)$count->fetchColumn()]);

    case 'remove':
        $cart_id = (int)($input['cart_id'] ?? 0);
        $pdo->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?")->execute([$cart_id, $user_id]);
        json_response(['success' => true]);

    case 'update':
        $cart_id  = (int)($input['cart_id'] ?? 0);
        $quantity = max(1, (int)($input['quantity'] ?? 1));
        
        // Get product stock to validate
        $stmt = $pdo->prepare("
            SELECT p.stock FROM cart c 
            JOIN products p ON p.id = c.product_id 
            WHERE c.id = ? AND c.user_id = ?
        ");
        $stmt->execute([$cart_id, $user_id]);
        $item = $stmt->fetch();
        
        if (!$item) {
            json_response(['success' => false, 'message' => 'Item not found.']);
        }
        
        if ($quantity > $item['stock']) {
            json_response(['success' => false, 'message' => 'Insufficient stock. Only ' . $item['stock'] . ' available.']);
        }
        
        $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?")->execute([$quantity, $cart_id, $user_id]);
        json_response(['success' => true]);

    case 'count':
        $stmt = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
        $stmt->execute([$user_id]);
        json_response(['count' => (int)$stmt->fetchColumn()]);

    case 'list':
        $stmt = $pdo->prepare("
            SELECT c.id, c.quantity, c.sugar_level, 
                   p.id as product_id, p.name, p.price, p.image, p.stock
            FROM cart c JOIN products p ON p.id = c.product_id
            WHERE c.user_id = ? AND p.is_active = 1
            ORDER BY c.created_at DESC
        ");
        $stmt->execute([$user_id]);
        $items = $stmt->fetchAll();
        $total = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));
        json_response(['success' => true, 'items' => $items, 'total' => $total]);

    default:
        json_response(['success' => false, 'message' => 'Invalid action.']);
}

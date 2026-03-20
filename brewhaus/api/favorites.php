<?php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    json_response(['success' => false, 'message' => 'Login required.'], 401);
}

$user_id = $_SESSION['user_id'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? $_GET['action'] ?? 'toggle';
$product_id = (int)($input['product_id'] ?? $_GET['product_id'] ?? 0);

if ($action === 'toggle' && $product_id) {
    $stmt = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND product_id = ?");
    $stmt->execute([$user_id, $product_id]);
    if ($stmt->fetch()) {
        $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND product_id = ?")->execute([$user_id, $product_id]);
        json_response(['success' => true, 'favorited' => false]);
    } else {
        $pdo->prepare("INSERT INTO favorites (user_id, product_id) VALUES (?,?)")->execute([$user_id, $product_id]);
        json_response(['success' => true, 'favorited' => true]);
    }
}

if ($action === 'list') {
    $stmt = $pdo->prepare("SELECT p.*, f.id as fav_id FROM favorites f JOIN products p ON p.id = f.product_id WHERE f.user_id = ? ORDER BY f.created_at DESC");
    $stmt->execute([$user_id]);
    json_response(['success' => true, 'items' => $stmt->fetchAll()]);
}

json_response(['success' => false]);

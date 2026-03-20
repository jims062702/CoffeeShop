<?php
session_start();
require_once '../config/db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    json_response(['success' => false], 401);
}

$user_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? 'list';

function time_ago($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return floor($diff/60) . 'm ago';
    if ($diff < 86400) return floor($diff/3600) . 'h ago';
    return date('M j', strtotime($datetime));
}

switch ($action) {
    case 'count':
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$user_id]);
        json_response(['count' => (int)$stmt->fetchColumn()]);

    case 'list':
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
        $stmt->execute([$user_id]);
        $notifs = $stmt->fetchAll();
        foreach ($notifs as &$n) $n['time_ago'] = time_ago($n['created_at']);
        $unread = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $unread->execute([$user_id]);
        json_response(['notifications' => $notifs, 'unread_count' => (int)$unread->fetchColumn()]);

    case 'mark_read':
        $id = (int)($_GET['id'] ?? 0);
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")->execute([$id, $user_id]);
        json_response(['success' => true]);

    case 'mark_all_read':
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$user_id]);
        json_response(['success' => true]);
}

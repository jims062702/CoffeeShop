<?php
// BrewHaus - Database Configuration

// ===============================
// START SESSION
// ===============================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ===============================
// DATABASE CONFIG
// ===============================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'brewhaus');
define('DB_CHARSET', 'utf8mb4');

// ===============================
// APP SETTINGS
// ===============================
define('APP_NAME', 'BrewHaus');
define('APP_URL', 'http://localhost/claude%20ai/brewhaus');
define('TIMEZONE', 'Asia/Manila');
define('CURRENCY', '₱');

date_default_timezone_set(TIMEZONE);

// ===============================
// MAIL SETTINGS (PHPMailer)
// ===============================
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USER', 'gasang143x@gmail.com');
define('MAIL_PASS', 'bqmkfiupfjovegby'); // App Password
define('MAIL_FROM', MAIL_USER); // FIXED: must match Gmail
define('MAIL_FROM_NAME', 'Gasang Coffee Shop');

// ===============================
// UPLOAD SETTINGS
// ===============================
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_URL', APP_URL . '/uploads/');

// Ensure upload folder exists
if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0777, true);
}

// ===============================
// DATABASE CONNECTION
// ===============================
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed.']));
}

// ===============================
// PHPMailer (OTP EMAIL)
// ===============================
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function send_otp_email($toEmail, $otp) {

    require __DIR__ . '/../vendor/autoload.php';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USER;
        $mail->Password   = MAIL_PASS;
        $mail->SMTPSecure = 'tls';
        $mail->Port       = MAIL_PORT;

        // DEBUG (set to 2 if error)
        $mail->SMTPDebug = 0;

        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($toEmail);

        $mail->isHTML(true);
        $mail->Subject = 'BrewHaus OTP Verification';
        $mail->Body = "
            <h2>BrewHaus Verification</h2>
            <p>Your OTP code is:</p>
            <h1 style='color:#6b3fa0;font-family:monospace;'>$otp</h1>
            <p>This code will expire in 10 minutes.</p>
            <p style='color:#999;font-size:12px;'>If you didn't request this code, please ignore this email.</p>
        ";

        $mail->send();
        return true;

    } catch (Exception $e) {
        throw new Exception("Failed to send OTP email: " . $mail->ErrorInfo);
    }
}

// ===============================
// HELPERS
// ===============================

// JSON response
function json_response($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// Redirect
function redirect($url) {
    header("Location: $url");
    exit;
}

// Sanitize
function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

// Generate OTP
function generate_otp() {
    return str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
}

// Validate password
function validate_password($password) {
    return strlen($password) >= 8
        && preg_match('/[A-Z]/', $password)
        && preg_match('/[!@#$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/', $password);
}

// Auth check
function require_auth($role = null) {
    if (!isset($_SESSION['user_id'])) {
        redirect(APP_URL . '/auth/login.php');
    }
    if ($role && $_SESSION['role'] !== $role) {
        redirect(APP_URL . '/auth/login.php?error=unauthorized');
    }
}

// Get store settings
function get_store_settings($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM store_settings WHERE id = 1");
        return $stmt->fetch() ?: [
            'store_name'  => 'BrewHaus',
            'owner_name'  => 'The Owner',
            'address'     => '',
            'phone'       => '',
            'email'       => '',
            'google_maps_embed' => '',
            'facebook_url'  => '',
            'instagram_url' => '',
            'twitter_url'   => '',
            'logo'          => null,
        ];
    } catch (PDOException $e) {
        if (strpos($_SERVER['REQUEST_URI'], 'install.php') === false) {
            header('Location: ' . APP_URL . '/install.php');
            exit;
        }
        return [
            'store_name' => 'BrewHaus',
            'owner_name' => '',
            'address' => '',
            'phone' => '',
            'email' => '',
            'google_maps_embed' => '',
            'facebook_url' => '',
            'instagram_url' => '',
            'twitter_url' => '',
            'logo' => null,
        ];
    }
}

// Create notification
function create_notification($pdo, $user_id, $title, $message, $order_id = null) {
    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message, order_id)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$user_id, $title, $message, $order_id]);
}

// Format price
function format_price($amount) {
    return CURRENCY . number_format($amount, 2);
}
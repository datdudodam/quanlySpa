<?php
session_start();
define('BASE_PATH', dirname(__DIR__)); // Đường dẫn hệ thống tệp: C:\xampp\htdocs\quanLySpa
define('BASE_URL', '/quanLySpa');

// Tạo CSRF token nếu chưa tồn tại
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$host = "127.0.0.1";
$user = "root";
$password = "";
$dbname = "qlspa";

$conn = new mysqli($host, $user, $password, $dbname);

// Kiểm tra kết nối
if ($conn->connect_error) {
    die("Kết nối thất bại: " . $conn->connect_error);
}

// Đặt charset để hỗ trợ tiếng Việt
$conn->set_charset("utf8mb4");

// $googleClientID = getenv('GOOGLE_CLIENT_ID');
// $googleClientSecret = getenv('GOOGLE_CLIENT_SECRET');

?>
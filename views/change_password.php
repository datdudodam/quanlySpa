<?php
require_once __DIR__ . '/../config/config.php';

// Thiết lập múi giờ
date_default_timezone_set('Asia/Ho_Chi_Minh');
$conn->query("SET time_zone = '+7:00'");

// Debug: Log thời gian hệ thống
error_log("\n\n[".date('Y-m-d H:i:s')."] change_password.php accessed");

// Kiểm tra token có trong URL không
$token = isset($_GET['token']) ? trim($_GET['token']) : '';
error_log("Token received: $token");

if (empty($token)) {
    error_log("Empty token - Redirecting to forgot_password.php");
    header("Location: forgot_password.php");
    exit();
}

// Kiểm tra token trong database và lấy username tương ứng
$stmt = $conn->prepare("SELECT username, expiry FROM reset_tokens WHERE token = ?");
$stmt->bind_param("s", $token);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    error_log("Token not found in database");
    $error = "Mã đặt lại mật khẩu không hợp lệ!";
} else {
    $token_data = $result->fetch_assoc();
    $username = $token_data['username'];
    $expiry_time = strtotime($token_data['expiry']);
    $current_time = time();
    
    error_log("Token found for user: $username");
    error_log("Expiry time: ".date('Y-m-d H:i:s', $expiry_time));
    error_log("Current time: ".date('Y-m-d H:i:s', $current_time));
    
    if ($current_time > $expiry_time) {
        error_log("Token expired");
        $error = "Mã đặt lại mật khẩu đã hết hạn!";
    } else {
        error_log("Token is valid");
    }
}
$stmt->close();

// Tạo token CSRF nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Xử lý đổi mật khẩu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
    error_log("Password change request received");
    
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        error_log("CSRF token mismatch");
        $error = "Lỗi bảo mật. Vui lòng thử lại!";
    } else {
        $new_password = trim($_POST['new_password']);
        $confirm_password = trim($_POST['confirm_password']);
        
        if (empty($new_password) || empty($confirm_password)) {
            error_log("Empty password fields");
            $error = "Vui lòng nhập đầy đủ mật khẩu mới!";
        } elseif ($new_password !== $confirm_password) {
            error_log("Password confirmation mismatch");
            $error = "Mật khẩu xác nhận không khớp!";
        } elseif (strlen($new_password) < 8) {
            error_log("Password too short");
            $error = "Mật khẩu phải có ít nhất 8 ký tự!";
        } else {
            // Hash mật khẩu mới
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            // Bắt đầu transaction
            $conn->begin_transaction();
            
            try {
                // Cập nhật mật khẩu mới
                $stmt = $conn->prepare("UPDATE admin SET password_hash = ? WHERE username = ?");
                $stmt->bind_param("ss", $hashed_password, $username);
                $stmt->execute();
                
                // Xóa token đã sử dụng
                $stmt = $conn->prepare("DELETE FROM reset_tokens WHERE token = ?");
                $stmt->bind_param("s", $token);
                $stmt->execute();
                
                $conn->commit();
                
                error_log("Password changed successfully for user: $username");
                $success = "Đổi mật khẩu thành công! Bạn có thể đăng nhập bằng mật khẩu mới.";
                $password_changed = true;
            } catch (Exception $e) {
                $conn->rollback();
                error_log("Database error: " . $e->getMessage());
                $error = "Đổi mật khẩu thất bại. Vui lòng thử lại!";
            }
            
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đổi Mật Khẩu</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e0f7fa, #b2ebf2);
            height: 100vh;
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .change-container {
            background-color: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 400px;
            text-align: center;
        }
        .change-container h2 {
            color: #2c3e50;
            margin-bottom: 20px;
            font-weight: 700;
        }
        .change-container .form-label {
            color: #34495e;
            font-weight: 500;
            text-align: left;
        }
        .change-container .form-control {
            border-radius: 8px;
            border-color: #ddd;
            padding: 10px;
            font-size: 1rem;
        }
        .btn-change {
            background-color: #3498db;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-change:hover {
            background-color: #2980b9;
            transform: translateY(-2px);
        }
        .error, .success {
            font-size: 0.9rem;
            margin-bottom: 15px;
            text-align: left;
        }
        .error { color: #e74c3c; }
        .success { color: #2ecc71; }
    </style>
</head>
<body>
    <div class="change-container">
        <h2>Đổi Mật Khẩu Mới</h2>
        <?php if (isset($error)): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php elseif (isset($success)): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
            <?php if (isset($password_changed) && $password_changed): ?>
                <a href="login_view.php" class="btn-change d-block mt-3">Đăng nhập ngay</a>
            <?php endif; ?>
        <?php elseif (!isset($error)): ?>
            <?php if (isset($username)): ?>
                <p>Bạn đang đổi mật khẩu cho tài khoản: <strong><?php echo htmlspecialchars($username); ?></strong></p>
            <?php endif; ?>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                <div class="mb-3">
                    <label for="new_password" class="form-label">Mật khẩu mới:</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" placeholder="Nhập mật khẩu mới" required minlength="8">
                </div>

                <div class="mb-3">
                    <label for="confirm_password" class="form-label">Xác nhận mật khẩu:</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Nhập lại mật khẩu mới" required minlength="8">
                </div>

                <button type="submit" class="btn-change">Đổi mật khẩu</button>
                <a href="forgot_password.php" class="d-block mt-3" style="color: #3498db;">Yêu cầu mã khác</a>
            </form>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelector('form')?.addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('Mật khẩu xác nhận không khớp!');
            }
        });
    </script>
</body>
</html>
<?php

// Tạo token CSRF nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Vui lòng nhập email hợp lệ!";
    } else {
        // Kiểm tra email trong cơ sở dữ liệu
        require_once __DIR__ . '/../config/config.php';
        $stmt = $conn->prepare("SELECT username FROM admin WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $reset_token = bin2hex(random_bytes(16));
            $expiry = date('Y-m-d H:i:s', time() + 3600); // Token hết hạn sau 1 giờ

            // Xóa token cũ trước khi tạo mới
            $stmt = $conn->prepare("DELETE FROM reset_tokens WHERE username = ?");
            $stmt->bind_param("s", $user['username']);
            $stmt->execute();

            // Tạo token mới
            $stmt = $conn->prepare("INSERT INTO reset_tokens (username, token, expiry) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $user['username'], $reset_token, $expiry);
            $stmt->execute();

            $reset_link = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]/quanLySpa/views/change_password.php?token=$reset_token";
            
            // Sử dụng PHPMailer để gửi email
            require_once __DIR__ . '/../vendor/autoload.php';
            
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            try {
                // Cấu hình server mail Gmail
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'spahoanggia75@gmail.com'; // Thay bằng email Gmail của bạn
                $mail->Password = 'japt cnpp jtor bycz'; // Thay bằng mật khẩu ứng dụng
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = 587;
                $mail->CharSet = 'UTF-8';
                $mail->Encoding = 'base64';
                // Thiết lập email
                $mail->setFrom('spahoanggia75@gmail.com', 'Hệ thống Quản lý Spa');
                $mail->addAddress($email);
                $mail->isHTML(true);
                $mail->Subject = 'Đặt lại mật khẩu - Hệ thống Quản lý Spa';
                $mail->Body = '
                    <p>Xin chào,</p>
                    <p>Bạn đã yêu cầu đặt lại mật khẩu. Vui lòng nhấp vào liên kết sau:</p>
                    <p><a href="' . $reset_link . '">Đặt lại mật khẩu</a></p>
                    <p>Liên kết này sẽ hết hạn sau 1 giờ.</p>
                    <p>Nếu bạn không yêu cầu đặt lại mật khẩu, vui lòng bỏ qua email này.</p>
                ';
                
                $mail->send();
                $success = "Hướng dẫn đặt lại mật khẩu đã được gửi đến email của bạn. Vui lòng kiểm tra hộp thư đến và thư mục spam.";
            } catch (Exception $e) {
                // Ghi log lỗi nhưng không hiển thị chi tiết cho người dùng
                error_log("Gửi email thất bại: " . $e->getMessage());
                $error = "Có lỗi xảy ra khi gửi email. Vui lòng thử lại sau hoặc liên hệ quản trị viên.";
            }
        } else {
            $error = "Email không tồn tại trong hệ thống!";
        }
        $stmt->close();
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quên Mật Khẩu</title>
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
        .forgot-container {
            background-color: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 400px;
            text-align: center;
        }
        .forgot-container h2 {
            color: #2c3e50;
            margin-bottom: 20px;
            font-weight: 700;
        }
        .forgot-container .form-label {
            color: #34495e;
            font-weight: 500;
            text-align: left;
        }
        .forgot-container .form-control {
            border-radius: 8px;
            border-color: #ddd;
            padding: 10px;
            font-size: 1rem;
        }
        .btn-forgot {
            background-color: #3498db;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-forgot:hover {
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
    <div class="forgot-container">
        <h2>Quên Mật Khẩu</h2>
        <?php if (isset($error)): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php elseif (isset($success)): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

            <div class="mb-3">
                <label for="email" class="form-label">Email:</label>
                <input type="email" id="email" name="email" class="form-control" placeholder="Nhập email" required>
            </div>

            <button type="submit" class="btn-forgot">Gửi yêu cầu</button>
            <a href="login_view.php" class="d-block mt-3" style="color: #3498db;">Quay lại đăng nhập</a>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
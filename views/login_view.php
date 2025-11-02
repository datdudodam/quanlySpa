<?php
// Khởi động session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Tạo token CSRF nếu chưa có
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập Quản trị SPA</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome CSS -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e6f0fa, #b3e0ff);
            height: 100vh;
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            overflow: hidden;
            position: relative;
        }
        .login-container {
            background: rgba(255, 255, 255, 0.95);
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 420px;
            text-align: center;
            position: relative;
            backdrop-filter: blur(5px);
            overflow: hidden;
            transition: transform 0.3s ease;
        }
        .login-container:hover {
            transform: scale(1.02);
        }
        .login-container::before {
            content: '';
            position: absolute;
            top: -20%;
            left: -20%;
            width: 140%;
            height: 140%;
            background: url('https://images.unsplash.com/photo-1501785888041-af3ef285b470?ixlib=rb-4.0.3&auto=format&fit=crop&w=1350&q=80') no-repeat center;
            background-size: cover;
            opacity: 0.05;
            z-index: 0;
        }
        .login-container > * {
            position: relative;
            z-index: 1;
        }
        .login-container h2 {
            color: #2c3e50;
            margin-bottom: 25px;
            font-weight: 700;
            font-size: 1.8rem;
        }
        .login-container .form-label {
            color: #34495e;
            font-weight: 500;
            text-align: left;
            margin-bottom: 5px;
        }
        .login-container .form-control {
            border-radius: 10px;
            border-color: #d1e8ff;
            padding: 12px 12px 12px 40px; /* Thêm padding trái để có chỗ cho icon */
            font-size: 1rem;
            background-color: #f9fbff;
            transition: border-color 0.3s ease;
        }
        .login-container .form-control:focus {
            border-color: #3498db;
            box-shadow: 0 0 5px rgba(52, 152, 219, 0.3);
        }
        .login-container .form-check-label {
            color: #7f8c8d;
            font-size: 0.95rem;
        }
        .btn-login {
            background: linear-gradient(90deg, #3498db, #2980b9);
            color: white;
            border: none;
            padding: 12px;
            border-radius: 10px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s ease;
        }
        .btn-login:hover {
            background: linear-gradient(90deg, #2980b9, #1f6f9c);
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.4);
        }
        .forgot-password, .change-password {
            display: block;
            color: #3498db;
            text-decoration: none;
            font-size: 0.9rem;
            margin-top: 10px;
            transition: color 0.3s ease;
        }
        .forgot-password:hover, .change-password:hover {
            color: #2980b9;
            text-decoration: underline;
        }
        .error {
            color: #e74c3c;
            font-size: 0.9rem;
            margin-bottom: 15px;
            text-align: left;
        }
        .input-group-text {
            background-color: #f9fbff;
            border-radius: 10px;
            border-color: #d1e8ff;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }
        .input-group-text:hover {
            background-color: #e9f0f7;
        }
        .input-group {
            position: relative;
        }
        .input-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #7f8c8d;
            z-index: 2;
        }
        @media (max-width: 480px) {
            .login-container {
                padding: 25px;
                margin: 10px;
            }
            .login-container h2 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>Đăng nhập Quản trị SPA</h2>
        <?php
        // Hiển thị thông báo lỗi từ session
        if (isset($_SESSION['error'])) {
            echo '<div class="error">' . htmlspecialchars($_SESSION['error']) . '</div>';
            unset($_SESSION['error']); // Xóa lỗi sau khi hiển thị
        }
        ?>
        <form action="../controllers/login_controller.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

            <div class="mb-4">
                <label for="username" class="form-label">Tên đăng nhập:</label>
                <div class="input-group">
                    <i class="fas fa-user input-icon"></i>
                    <input type="text" id="username" name="username" class="form-control" placeholder="Nhập tên đăng nhập" required>
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">Mật khẩu:</label>
                <div class="input-group">
                    <i class="fas fa-lock input-icon"></i>
                    <input type="password" id="password" name="password" class="form-control" placeholder="Nhập mật khẩu" required>
                    <span class="input-group-text" id="togglePassword">
                        <i class="fas fa-eye" id="eyeIcon"></i>
                    </span>
                </div>
            </div>

            <div class="mb-4 form-check d-flex align-items-center">
                <input type="checkbox" class="form-check-input me-2" id="remember" name="remember">
                <label class="form-check-label" for="remember">Ghi nhớ đăng nhập</label>
            </div>

            <button type="submit" class="btn-login">Đăng nhập</button>
            <a href="forgot_password.php" class="forgot-password">Quên mật khẩu?</a>
            <a href="change_password.php" class="change-password">Đổi mật khẩu</a>
        </form>
        <p style="color: #7f8c8d; font-size: 0.85rem; margin-top: 15px;">Hệ thống quản lý SPA thông minh.</p>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const togglePassword = document.getElementById('togglePassword');
        const password = document.getElementById('password');
        const eyeIcon = document.getElementById('eyeIcon');

        togglePassword.addEventListener('click', function () {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            eyeIcon.classList.toggle('fa-eye');
            eyeIcon.classList.toggle('fa-eye-slash');
        });
    </script>
</body>
</html>
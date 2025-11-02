<?php
// Sử dụng file config.php với đường dẫn tương đối chính xác
require_once __DIR__ . '/../config/config.php';

// Xử lý form đăng nhập
function handleLogin($conn) {
    if ($_SERVER["REQUEST_METHOD"] == "POST") {
        // Kiểm tra CSRF token
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            return "Lỗi bảo mật: Token CSRF không hợp lệ!";
        }

        // Kiểm tra dữ liệu đầu vào
        $username = isset($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) ? trim($_POST['password']) : '';
        $remember = isset($_POST['remember']);

        // Kiểm tra xem các trường có rỗng hay không
        if (empty($username) || empty($password)) {
            return "Vui lòng điền đầy đủ thông tin!";
        }

        $stmt = null;

        // Chuẩn bị câu truy vấn để kiểm tra username trong bảng admin
        $sql = "SELECT * FROM admin WHERE username = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            return "Lỗi chuẩn bị câu lệnh SQL: " . $conn->error;
        }
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        // Kiểm tra kết quả
        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            $role = $user['role']; // Lấy vai trò từ cơ sở dữ liệu
            $hashed_password = $user['password_hash']; // Lấy mật khẩu từ cơ sở dữ liệu

            // Kiểm tra mật khẩu
            $passwordMatch = false;
            if ($role === 'admin') {
                // Đối với admin: So sánh trực tiếp mật khẩu (không mã hóa)
                $passwordMatch = ($password === $hashed_password);
            } else {
                // Đối với vai trò khác: Sử dụng password_verify
                $passwordMatch = password_verify($password, $hashed_password);
            }

            if ($passwordMatch) {
                $_SESSION['username'] = $username;
                $_SESSION['role'] = $role;
                // Chỉ lưu branch_id cho các vai trò khác, không phải admin
                if ($role !== 'admin') {
                    $_SESSION['branch_id'] = $user['branch_id'] ?? null; // Lưu branch_id nếu có
                } else {
                    $_SESSION['branch_id'] = null; // Đảm bảo branch_id là null cho admin
                }
                $_SESSION['tasks'] = json_decode($user['tasks'], true) ?: []; // Lưu tasks vào session

                // Xử lý "Ghi nhớ đăng nhập"
                if ($remember) {
                    $token = bin2hex(random_bytes(32));
                    $expiry = time() + (30 * 24 * 60 * 60); // 30 ngày
                    setcookie('remember_me', $token, $expiry, '/', '', true, true);
                    // Lưu token vào database (cần bảng riêng, ví dụ: remember_tokens)
                    // $stmt = $conn->prepare("INSERT INTO remember_tokens (username, token, expiry) VALUES (?, ?, ?)");
                    // $stmt->bind_param("ssi", $username, $token, $expiry);
                    // $stmt->execute();
                }

                // Xóa token CSRF sau khi đăng nhập thành công
                unset($_SESSION['csrf_token']);

                // Điều hướng dựa trên vai trò
                if ($role == "admin") {
                    header("Location: ../index.php");
                } elseif ($role == "receptionist") {
                    header("Location: ../views/receptionist_dashboard.php");
                } elseif ($role == "manager") {
                    header("Location: ../views/branch_manager_dashboard.php");
                } elseif ($role == "storekeeper") {
                    header("Location: ../views/storekeeper_dashboard.php");
                } else {
                    return "Vai trò không hợp lệ!";
                }
                exit();
            } else {
                return "Mật khẩu không đúng! Vui lòng kiểm tra lại.";
            }
        } else {
            return "Tên đăng nhập không tồn tại!";
        }

        // Đóng statement
        if ($stmt !== null) {
            $stmt->close();
        }
    }
    return null;
}

// Xử lý đăng nhập
$error = handleLogin($conn);

// Đóng kết nối database nếu tồn tại
if (isset($conn) && $conn->ping()) {
    $conn->close();
}

// Nếu có lỗi, lưu lỗi vào session và chuyển hướng về trang đăng nhập
if ($error !== null) {
    $_SESSION['error'] = $error;
    header("Location: ../views/login_view.php");
    exit();
}
?>
<?php
require_once __DIR__ . '/../config/config.php'; // Điều chỉnh đường dẫn đến config.php

if (!isset($_SESSION['username'])) {
    header("Location: " . BASE_URL . "/login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($title) ? htmlspecialchars($title) : 'Quản lý SPA'; ?></title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <!-- Liên kết CSS tùy chỉnh -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css">
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <?php include __DIR__ . '/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Navbar -->
            <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm">
                <div class="container-fluid">
                    <div class="logo">
                    </div>
                    <a class="navbar-brand" href="<?php echo BASE_URL; ?>/index.php"><img src="<?php echo BASE_URL; ?>/assets/img/logoSPA.png" alt="Logo" style="height: 40px;"></a>
                    <div class="ms-auto d-flex align-items-center">
                        <input type="text" class="form-control me-2" placeholder="Tìm kiếm..." style="width: 200px;">
                        <button class="btn btn-primary me-2">Tìm kiếm</button>
                        <button class="btn btn-success me-2">Đặt lịch nhanh</button>
                        <a href="<?php echo BASE_URL; ?>/views/admin_management.php" class="navbar-text text-primary me-2" style="text-decoration: none;">
                            Xin chào, <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo $_SESSION['role'] === 'admin' ? 'Admin' : 'Quản lý'; ?>)
                        </a>
                    </div>
                </div>
            </nav>
            
            <!-- Page Content -->
            <div class="content">
                <?php echo $content; ?>
            </div>

            <!-- Footer -->
            <footer class="bg-light text-center p-3">
                <p>© 2025 Quản lý SPA. Tất cả quyền được bảo lưu. | <a href="#">Liên hệ</a> | <a href="#">Điều khoản</a></p>
            </footer>
        </div>
    </div>

    <!-- Bootstrap JS and Popper.js -->
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.min.js" integrity="sha384-0pUGZvbkm6XF6gxjEnlmuGrJXVbNuzT9qBBavbLwCsOGabYfZo0T0to5eqruptLy" crossorigin="anonymous"></script>
    <script>
        // Hàm chuyển đổi form (nếu cần)
        function toggleForm(action) {
            const spaForm = document.getElementById('spa-form');
            const branchForm = document.getElementById('branch-form');
            if (action === 'add_spa') {
                spaForm.style.display = 'block';
                branchForm.style.display = 'none';
            } else if (action === 'add_branch') {
                spaForm.style.display = 'none';
                branchForm.style.display = 'block';
            } else {
                spaForm.style.display = 'none';
                branchForm.style.display = 'none';
            }
        }
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Kiểm tra và gán sự kiện cho nút Thêm Khách hàng
            const addButton = document.getElementById('add-customer-btn');
            if (addButton) {
                console.log("Add button found");
                addButton.addEventListener('click', function() {
                    console.log("Add button clicked");
                    toggleForm('add-customer');
                });
            } else {
                console.error("Add button with ID 'add-customer-btn' not found!");
            }

            // Kiểm tra và gán sự kiện cho nút Hủy
            const cancelButton = document.getElementById('cancel-add-btn');
            if (cancelButton) {
                console.log("Cancel button found");
                cancelButton.addEventListener('click', function() {
                    console.log("Cancel button clicked");
                    toggleForm('add-customer');
                });
            } else {
                console.error("Cancel button with ID 'cancel-add-btn' not found!");
            }

            // Kiểm tra form
            const form = document.getElementById('add-customer-form');
            if (form) {
                console.log("Form with ID 'add-customer-form' found");
            } else {
                console.error("Form with ID 'add-customer-form' not found!");
            }
        });

        function toggleForm(formId) {
            console.log("toggleForm called with formId: " + formId);
            const form = document.getElementById(formId + '-form');
            if (form) {
                console.log("Form found, current display: " + form.style.display);
                form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'block' : 'none';
            } else {
                console.error("Form with ID " + formId + '-form not found!');
            }
        }
    </script>
</body>
</html>
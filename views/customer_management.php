<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role'])) {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

// Kiểm tra vai trò
$role = $_SESSION['role'];
if ($role === 'warehouse') {
    header("Location: " . BASE_URL . "/views/warehouse_dashboard.php"); // Redirect thủ kho
    exit();
}

require_once __DIR__ . '/../controllers/CustomerController.php';

$controller = new CustomerController($conn);
$data = $controller->handleRequest();

$title = 'Quản lý Khách hàng';
ob_start();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($title); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f5f7fa;
            font-family: 'Inter', sans-serif;
        }
        .container {
            max-width: 1200px;
            margin-top: 2rem;
            padding: 2rem;
            background: #ffffff;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            position: relative;
            z-index: 1;
        }
        h2, h4 {
            color: #2c3e50;
            font-weight: 600;
        }
        .btn-primary {
            background-color: #6c5ce7;
            border-color: #6c5ce7;
            transition: all 0.3s ease;
        }
        .btn-primary:hover {
            background-color: #5a4cd1;
            border-color: #5a4cd1;
            transform: translateY(-2px);
        }
        .btn-warning {
            background-color: #f1c40f;
            border-color: #f1c40f;
        }
        .btn-warning:hover {
            background-color: #d4ac0d;
            border-color: #d4ac0d;
        }
        .btn-danger {
            background-color: #e74c3c;
            border-color: #e74c3c;
        }
        .btn-danger:hover {
            background-color: #c0392b;
            border-color: #c0392b;
        }
        .btn-info {
            background-color: #3498db;
            border-color: #3498db;
        }
        .btn-info:hover {
            background-color: #2980b9;
            border-color: #2980b9;
        }
        .btn-secondary {
            background-color: #7f8c8d;
            border-color: #7f8c8d;
        }
        .btn-secondary:hover {
            background-color: #6d7676;
            border-color: #6d7676;
        }
        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid #ced4da;
            transition: border-color 0.3s ease;
        }
        .form-control:focus, .form-select:focus {
            border-color: #6c5ce7;
            box-shadow: 0 0 5px rgba(108, 92, 231, 0.3);
        }
        .table {
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        .table thead {
            background-color: #2c3e50;
            color: #ffffff;
        }
        .table tbody tr {
            transition: background-color 0.2s ease;
        }
        .table tbody tr:hover {
            background-color: #f8f9fa;
        }
        .alert {
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
            padding: 1.5rem;
            position: relative;
            z-index: 2;
        }
        .btn-icon {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        #add-customer-form {
            display: none ; /* Ban đầu ẩn form */
            opacity: 1;
            visibility: visible;
            background-color: #fff;
            border: 2px solid #6c5ce7; /* viền để dễ nhận biết */
        }
        #add-customer-form.visible {
            display: block;
        }
    </style>
</head>
<body>
    <div class="container">
        <?php if (!empty($data['message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($data['message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($data['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($data['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <h2><i class="fas fa-users me-2"></i>Quản lý Khách hàng</h2>

        <!-- Nút thêm khách hàng -->
        <?php if ($role === 'admin' || $role === 'manager' || $role === 'receptionist'): ?>
            <div class="mb-4">
                <button class="btn btn-primary btn-icon" id="add-customer-btn">
                    <i class="fas fa-plus"></i> Thêm khách hàng
                </button>
            </div>
        <?php endif; ?>

        <!-- Form thêm khách hàng -->
        <?php if ($role === 'admin' || $role === 'manager' || $role === 'receptionist'): ?>
            <div id="add-customer-form" class="card">
                <h4><i class="fas fa-user-plus me-2"></i>Thêm Khách hàng mới</h4>
                <?php if (!empty($data['error']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_customer'): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($data['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                <form action="" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="add_customer">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="full_name" class="form-label">Họ và tên:</label>
                            <input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="dob" class="form-label">Ngày sinh:</label>
                            <input type="date" class="form-control" id="dob" name="dob" value="<?php echo htmlspecialchars($_POST['dob'] ?? ''); ?>" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="phone" class="form-label">Số điện thoại:</label>
                            <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" maxlength="15" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label">Email:</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="membership_level" class="form-label">Cấp độ thành viên:</label>
                            <select class="form-select" id="membership_level" name="membership_level" required>
                                <option value="regular" <?php echo (isset($_POST['membership_level']) && $_POST['membership_level'] === 'regular') ? 'selected' : ''; ?>>Regular</option>
                                <option value="silver" <?php echo (isset($_POST['membership_level']) && $_POST['membership_level'] === 'silver') ? 'selected' : ''; ?>>Silver</option>
                                <option value="gold" <?php echo (isset($_POST['membership_level']) && $_POST['membership_level'] === 'gold') ? 'selected' : ''; ?>>Gold</option>
                                <option value="diamond" <?php echo (isset($_POST['membership_level']) && $_POST['membership_level'] === 'diamond') ? 'selected' : ''; ?>>Diamond</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="points" class="form-label">Điểm:</label>
                            <input type="number" class="form-control" id="points" name="points" value="<?php echo htmlspecialchars($_POST['points'] ?? '0'); ?>" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="customer_type" class="form-label">Loại khách hàng:</label>
                        <select class="form-select" id="customer_type" name="customer_type" required>
                            <option value="retail" <?php echo (isset($_POST['customer_type']) && $_POST['customer_type'] === 'retail') ? 'selected' : ''; ?>>Khách lẻ</option>
                            <option value="vip" <?php echo (isset($_POST['customer_type']) && $_POST['customer_type'] === 'vip') ? 'selected' : ''; ?>>Khách VIP</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-icon"><i class="fas fa-save"></i> Thêm Khách hàng</button>
                    <button type="button" class="btn btn-secondary btn-icon" id="cancel-add-btn"><i class="fas fa-times"></i> Hủy</button>
                </form>
            </div>
        <?php endif; ?>

        <!-- Danh sách khách hàng -->
        <h4 class="mt-4"><i class="fas fa-list me-2"></i>Danh sách Khách hàng</h4>
        <?php if (empty($data['customer'])): ?>
            <p class="text-muted">Không có khách hàng nào để hiển thị.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Họ và tên</th>
                            <th>Ngày sinh</th>
                            <th>Số điện thoại</th>
                            <th>Email</th>
                            <th>Cấp độ thành viên</th>
                            <th>Điểm</th>
                            <th>Loại khách hàng</th>
                            <th>Số lịch sử</th>
                            <th>Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['customer'] as $customer): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($customer['customer_id']); ?></td>
                                <td><?php echo htmlspecialchars($customer['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($customer['dob']); ?></td>
                                <td><?php echo htmlspecialchars($customer['phone']); ?></td>
                                <td><?php echo htmlspecialchars($customer['email'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($customer['membership_level']); ?></td>
                                <td><?php echo htmlspecialchars($customer['points']); ?></td>
                                <td><?php echo htmlspecialchars($customer['customer_type'] === 'retail' ? 'Khách lẻ' : 'Khách VIP'); ?></td>
                                <td><?php echo htmlspecialchars($customer['appointment_count']); ?></td>
                                <td>
                                    <?php if ($role === 'admin' || $role === 'manager' || $role === 'receptionist'): ?>
                                        <a href="<?php echo BASE_URL; ?>/views/edit_customer.php?customer_id=<?php echo htmlspecialchars($customer['customer_id']); ?>" class="btn btn-warning btn-sm btn-icon">
                                            <i class="fas fa-edit"></i> Sửa
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($role === 'admin' || $role === 'manager'): ?>
                                        <form action="" method="POST" style="display: inline;" onsubmit="return confirm('Bạn có chắc muốn xóa khách hàng này?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="delete_customer">
                                            <input type="hidden" name="customer_id" value="<?php echo htmlspecialchars($customer['customer_id']); ?>">
                                            <button type="submit" class="btn btn-danger btn-sm btn-icon">
                                                <i class="fas fa-trash"></i> Xóa
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($role === 'admin' || $role === 'manager' || $role === 'receptionist'): ?>
                                        <a href="<?php echo BASE_URL; ?>/views/customer_history.php?customer_id=<?php echo htmlspecialchars($customer['customer_id']); ?>" class="btn btn-info btn-sm btn-icon">
                                            <i class="fas fa-history"></i> Lịch sử
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const addCustomerBtn = document.getElementById('add-customer-btn');
            const addCustomerForm = document.getElementById('add-customer-form');
            const cancelAddBtn = document.getElementById('cancel-add-btn');

            if (addCustomerBtn && addCustomerForm && cancelAddBtn) {
                console.log('Sự kiện đã được gắn vào nút "Thêm Khách hàng"');
                addCustomerBtn.addEventListener('click', function() {
                    console.log('Add button clicked');
                    toggleForm('add-customer');
                });

                cancelAddBtn.addEventListener('click', function() {
                    console.log('Cancel button clicked');
                    addCustomerForm.classList.remove('visible');
                });
            } else {
                console.error('Không tìm thấy các phần tử: add-customer-btn, add-customer-form, hoặc cancel-add-btn');
            }

            function toggleForm(formId) {
                console.log('toggleForm called with formId:', formId);
                const form = document.getElementById(formId);
                if (form) {
                    console.log('Form found, current display:', window.getComputedStyle(form).display);
                    if (form.classList.contains('visible')) {
                        form.classList.remove('visible');
                    } else {
                        form.classList.add('visible');
                    }
                    console.log('Form visibility after toggle:', form.classList.contains('visible'));
                } else {
                    console.error('Form not found with ID:', formId);
                }
            }
        });
    </script>
</body>
</html>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
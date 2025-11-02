<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

require_once __DIR__ . '/../controllers/SpaController.php';

$controller = new SpaController($conn);
$data = $controller->handleRequest();

$title = 'Quản lý SPA và Chi nhánh';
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
        .btn-success {
            background-color: #2ecc71;
            border-color: #2ecc71;
        }
        .btn-success:hover {
            background-color: #27ae60;
            border-color: #27ae60;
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
        }
        .btn-icon {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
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

        <h2><i class="fas fa-store me-2"></i>Quản lý SPA và Chi nhánh</h2>

        <!-- Form buttons -->
        <div class="mb-4">
            <button class="btn btn-primary btn-icon" onclick="showForm('spa')">
                <i class="fas fa-plus"></i> Thêm SPA
            </button>
            <button class="btn btn-primary btn-icon" onclick="showForm('branch')">
                <i class="fas fa-code-branch"></i> Thêm chi nhánh
            </button>
        </div>

        <!-- Form thêm SPA -->
        <div id="spa-form" class="card" style="display: none;">
            <h4><i class="fas fa-spa me-2"></i>Thêm SPA mới</h4>
            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="add_spa">
                <div class="mb-3">
                    <label for="spa_name" class="form-label">Tên SPA:</label>
                    <input type="text" class="form-control" id="spa_name" name="spa_name" required>
                </div>
                <div class="mb-3">
                    <label for="spa_address" class="form-label">Địa chỉ:</label>
                    <input type="text" class="form-control" id="spa_address" name="spa_address" required>
                </div>
                <div class="mb-3">
                    <label for="spa_phone" class="form-label">Số điện thoại:</label>
                    <input type="text" class="form-control" id="spa_phone" name="spa_phone" required>
                </div>
                <div class="mb-3">
                    <label for="spa_email" class="form-label">Email:</label>
                    <input type="email" class="form-control" id="spa_email" name="spa_email">
                </div>
                <button type="submit" class="btn btn-primary btn-icon"><i class="fas fa-save"></i> Thêm SPA</button>
            </form>
        </div>

        <!-- Form thêm chi nhánh -->
        <div id="branch-form" class="card" style="display: none;">
            <h4><i class="fas fa-code-branch me-2"></i>Thêm chi nhánh mới</h4>
            <form action="" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="add_branch">
                <div class="mb-3">
                    <label for="spa_id" class="form-label">Chọn SPA:</label>
                    <select class="form-select" id="spa_id" name="spa_id" required>
                        <option value="">Chọn SPA</option>
                        <?php foreach ($data['spas'] as $spa): ?>
                            <option value="<?php echo htmlspecialchars($spa['spa_id']); ?>">
                                <?php echo htmlspecialchars($spa['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="branch_name" class="form-label">Tên chi nhánh:</label>
                    <input type="text" class="form-control" id="branch_name" name="branch_name" required>
                </div>
                <div class="mb-3">
                    <label for="branch_address" class="form-label">Địa chỉ:</label>
                    <input type="text" class="form-control" id="branch_address" name="branch_address" required>
                </div>
                <div class="mb-3">
                    <label for="branch_phone" class="form-label">Số điện thoại:</label>
                    <input type="text" class="form-control" id="branch_phone" name="branch_phone" required>
                </div>
                <div class="mb-3">
                    <label for="branch_email" class="form-label">Email:</label>
                    <input type="email" class="form-control" id="branch_email" name="branch_email">
                </div>
                <button type="submit" class="btn btn-primary btn-icon"><i class="fas fa-save"></i> Thêm chi nhánh</button>
            </form>
        </div>

        <!-- Danh sách SPA -->
        <h4 class="mt-4"><i class="fas fa-list me-2"></i>Danh sách SPA</h4>
        <?php if (empty($data['spas'])): ?>
            <p class="text-muted">Không có SPA nào để hiển thị.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Tên SPA</th>
                            <th>Địa chỉ</th>
                            <th>Số điện thoại</th>
                            <th>Email</th>
                            <th>Trạng thái</th>
                            <th>Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['spas'] as $spa): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($spa['spa_id']); ?></td>
                                <td><?php echo htmlspecialchars($spa['name']); ?></td>
                                <td><?php echo htmlspecialchars($spa['address']); ?></td>
                                <td><?php echo htmlspecialchars($spa['phone']); ?></td>
                                <td><?php echo htmlspecialchars($spa['email'] ?: 'N/A'); ?></td>
                                <td>
                                    <form action="" method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="toggle_spa_lock">
                                        <input type="hidden" name="spa_id" value="<?php echo htmlspecialchars($spa['spa_id']); ?>">
                                        <input type="hidden" name="is_locked" value="<?php echo $spa['is_locked'] ? 0 : 1; ?>">
                                        <button type="submit" class="btn btn-sm <?php echo $spa['is_locked'] ? 'btn-danger' : 'btn-success'; ?> btn-icon">
                                            <i class="fas <?php echo $spa['is_locked'] ? 'fa-lock-open' : 'fa-lock'; ?>"></i>
                                            <?php echo $spa['is_locked'] ? 'Mở khóa' : 'Khóa'; ?>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/views/edit_spa.php?spa_id=<?php echo htmlspecialchars($spa['spa_id']); ?>" class="btn btn-sm btn-warning btn-icon">
                                        <i class="fas fa-edit"></i> Sửa
                                    </a>
                                    <form action="" method="POST" style="display: inline;" onsubmit="return confirm('Bạn có chắc muốn xóa SPA này?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="delete_spa">
                                        <input type="hidden" name="spa_id" value="<?php echo htmlspecialchars($spa['spa_id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-danger btn-icon">
                                            <i class="fas fa-trash"></i> Xóa
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Danh sách chi nhánh -->
        <h4 class="mt-4"><i class="fas fa-list me-2"></i>Danh sách chi nhánh</h4>
        <?php if (empty($data['branches'])): ?>
            <p class="text-muted">Không có chi nhánh nào để hiển thị.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>SPA</th>
                            <th>Tên chi nhánh</th>
                            <th>Địa chỉ</th>
                            <th>Số điện thoại</th>
                            <th>Email</th>
                            <th>Trạng thái</th>
                            <th>Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['branches'] as $branch): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($branch['branch_id']); ?></td>
                                <td>
                                    <?php
                                    $spa_name = 'N/A';
                                    foreach ($data['spas'] as $spa) {
                                        if ($spa['spa_id'] == $branch['spa_id']) {
                                            $spa_name = $spa['name'];
                                            break;
                                        }
                                    }
                                    echo htmlspecialchars($spa_name);
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($branch['name']); ?></td>
                                <td><?php echo htmlspecialchars($branch['address']); ?></td>
                                <td><?php echo htmlspecialchars($branch['phone']); ?></td>
                                <td><?php echo htmlspecialchars($branch['email'] ?: 'N/A'); ?></td>
                                <td>
                                    <form action="" method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="toggle_branch_lock">
                                        <input type="hidden" name="branch_id" value="<?php echo htmlspecialchars($branch['branch_id']); ?>">
                                        <input type="hidden" name="is_locked" value="<?php echo $branch['is_locked'] ? 0 : 1; ?>">
                                        <button type="submit" class="btn btn-sm <?php echo $branch['is_locked'] ? 'btn-danger' : 'btn-success'; ?> btn-icon">
                                            <i class="fas <?php echo $branch['is_locked'] ? 'fa-lock-open' : 'fa-lock'; ?>"></i>
                                            <?php echo $branch['is_locked'] ? 'Mở khóa' : 'Khóa'; ?>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/views/edit_branch.php?branch_id=<?php echo htmlspecialchars($branch['branch_id']); ?>" class="btn btn-sm btn-warning btn-icon">
                                        <i class="fas fa-edit"></i> Sửa
                                    </a>
                                    <form action="" method="POST" style="display: inline;" onsubmit="return confirm('Bạn có chắc muốn xóa chi nhánh này?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="delete_branch">
                                        <input type="hidden" name="branch_id" value="<?php echo htmlspecialchars($branch['branch_id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-danger btn-icon">
                                            <i class="fas fa-trash"></i> Xóa
                                        </button>
                                    </form>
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
        // Hàm mới: Hiển thị form được chọn và ẩn form còn lại
        function showForm(formType) {
            // Ẩn cả hai form
            document.getElementById('spa-form').style.display = 'none';
            document.getElementById('branch-form').style.display = 'none';
            
            // Hiển thị form được chọn
            if (formType === 'spa') {
                document.getElementById('spa-form').style.display = 'block';
            } else if (formType === 'branch') {
                document.getElementById('branch-form').style.display = 'block';
            }
        }
        
        // Đảm bảo form ẩn khi trang load xong
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('spa-form').style.display = 'none';
            document.getElementById('branch-form').style.display = 'none';
        });
    </script>
</body>
</html>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
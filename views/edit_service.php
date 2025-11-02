<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

require_once __DIR__ . '/../controllers/ServiceController.php';

if (!isset($_GET['service_id']) || empty($_GET['service_id'])) {
    header("Location: " . BASE_URL . "/views/service_management.php");
    exit();
}

$service_id = (int)$_GET['service_id'];
$controller = new ServiceController($conn);
$service = $controller->getService($service_id);

if (!$service) {
    header("Location: " . BASE_URL . "/views/service_management.php");
    exit();
}

// Nếu là manager, kiểm tra xem dịch vụ có thuộc chi nhánh của họ không
if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
    if ($service['branch_id'] != $_SESSION['branch_id']) {
        header("Location: " . BASE_URL . "/views/service_management.php?error=" . urlencode("Bạn không có quyền chỉnh sửa dịch vụ của chi nhánh khác."));
        exit();
    }
}

$title = 'Chỉnh sửa Dịch vụ';
ob_start();
?>

<div class="container mt-4">
    <h2><i class="fas fa-edit me-2"></i> Chỉnh sửa Dịch vụ: <?php echo htmlspecialchars($service['name']); ?></h2>

    <a href="<?php echo BASE_URL; ?>/views/service_management.php" class="btn btn-secondary mb-3">Quay lại</a>

    <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars(urldecode($_GET['error'])); ?></div>
    <?php endif; ?>

    <form action="<?php echo BASE_URL; ?>/views/service_management.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="action" value="update_service">
        <input type="hidden" name="service_id" value="<?php echo htmlspecialchars($service['service_id']); ?>">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="branch_id" class="form-label">ID Chi nhánh:</label>
                <?php if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])): ?>
                    <input type="number" class="form-control" id="branch_id" name="branch_id" value="<?php echo htmlspecialchars($service['branch_id']); ?>" readonly>
                <?php else: ?>
                    <input type="number" class="form-control" id="branch_id" name="branch_id" value="<?php echo htmlspecialchars($service['branch_id']); ?>" required>
                <?php endif; ?>
            </div>
            <div class="col-md-6 mb-3">
                <label for="name" class="form-label">Tên dịch vụ:</label>
                <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($service['name']); ?>" required>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12 mb-3">
                <label for="description" class="form-label">Mô tả:</label>
                <textarea class="form-control" id="description" name="description"><?php echo htmlspecialchars($service['description'] ?? ''); ?></textarea>
            </div>
        </div>
        <div class="row">
            <div class="col-md-4 mb-3">
                <label for="price" class="form-label">Giá:</label>
                <input type="number" class="form-control" id="price" name="price" step="0.01" value="<?php echo htmlspecialchars($service['price']); ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="duration" class="form-label">Thời gian (phút):</label>
                <input type="number" class="form-control" id="duration" name="duration" value="<?php echo htmlspecialchars($service['duration']); ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="quantity" class="form-label">Số lượng:</label>
                <input type="number" class="form-control" id="quantity" name="quantity" value="<?php echo htmlspecialchars($service['quantity']); ?>" required>
            </div>
        </div>
        <div class="mb-3">
            <label for="status" class="form-label">Trạng thái:</label>
            <select class="form-control" id="status" name="status" required>
                <option value="active" <?php echo $service['status'] === 'active' ? 'selected' : ''; ?>>Hoạt động</option>
                <option value="inactive" <?php echo $service['status'] === 'inactive' ? 'selected' : ''; ?>>Ngừng hoạt động</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Cập nhật Dịch vụ</button>
    </form>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
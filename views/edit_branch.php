<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

require_once __DIR__ . '/../controllers/SpaController.php';

if (!isset($_GET['branch_id']) || empty($_GET['branch_id'])) {
    header("Location: " . BASE_URL . "/views/spa_management.php");
    exit();
}

$branch_id = $_GET['branch_id'];
$controller = new SpaController($conn);
$branch = null;
$spas = [];

// Lấy thông tin chi nhánh và danh sách SPA
try {
    $data = $controller->handleRequest();
    $spas = $data['spas'];
    foreach ($data['branches'] as $b) {
        if ($b['branch_id'] == $branch_id) {
            $branch = $b;
            break;
        }
    }
} catch (Exception $e) {
    error_log("Lỗi khi lấy thông tin chi nhánh: " . $e->getMessage());
}

if (!$branch) {
    header("Location: " . BASE_URL . "/views/spa_management.php");
    exit();
}

$title = 'Sửa thông tin chi nhánh';
ob_start();
?>

<div class="container mt-4">
    <h2><i class="fas fa-store me-2"></i> Sửa thông tin chi nhánh</h2>

    <form action="<?php echo BASE_URL; ?>/views/spa_management.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="action" value="update_branch">
        <input type="hidden" name="branch_id" value="<?php echo htmlspecialchars($branch['branch_id']); ?>">
        <div class="mb-3">
            <label for="spa_id" class="form-label">Chọn SPA:</label>
            <select class="form-control" id="spa_id" name="spa_id" required>
                <option value="">Chọn SPA</option>
                <?php foreach ($spas as $spa): ?>
                    <option value="<?php echo htmlspecialchars($spa['spa_id']); ?>" <?php echo $spa['spa_id'] == $branch['spa_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($spa['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="mb-3">
            <label for="branch_name" class="form-label">Tên chi nhánh:</label>
            <input type="text" class="form-control" id="branch_name" name="branch_name" value="<?php echo htmlspecialchars($branch['name']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="branch_address" class="form-label">Địa chỉ:</label>
            <input type="text" class="form-control" id="branch_address" name="branch_address" value="<?php echo htmlspecialchars($branch['address']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="branch_phone" class="form-label">Số điện thoại:</label>
            <input type="text" class="form-control" id="branch_phone" name="branch_phone" value="<?php echo htmlspecialchars($branch['phone']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="branch_email" class="form-label">Email:</label>
            <input type="email" class="form-control" id="branch_email" name="branch_email" value="<?php echo htmlspecialchars($branch['email']); ?>">
        </div>
        <button type="submit" class="btn btn-primary">Cập nhật chi nhánh</button>
        <a href="<?php echo BASE_URL; ?>/views/spa_management.php" class="btn btn-secondary">Hủy</a>
    </form>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

require_once __DIR__ . '/../controllers/SpaController.php';

if (!isset($_GET['spa_id']) || empty($_GET['spa_id'])) {
    header("Location: " . BASE_URL . "/views/spa_management.php");
    exit();
}

$spa_id = $_GET['spa_id'];
$controller = new SpaController($conn);
$spa = null;

// Lấy thông tin SPA
try {
    $spas = $controller->handleRequest()['spas'];
    foreach ($spas as $s) {
        if ($s['spa_id'] == $spa_id) {
            $spa = $s;
            break;
        }
    }
} catch (Exception $e) {
    error_log("Lỗi khi lấy thông tin SPA: " . $e->getMessage());
}

if (!$spa) {
    header("Location: " . BASE_URL . "/views/spa_management.php");
    exit();
}

$title = 'Sửa thông tin SPA';
ob_start();
?>

<div class="container mt-4">
    <h2><i class="fas fa-store me-2"></i> Sửa thông tin SPA</h2>

    <form action="<?php echo BASE_URL; ?>/views/spa_management.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="action" value="update_spa">
        <input type="hidden" name="spa_id" value="<?php echo htmlspecialchars($spa['spa_id']); ?>">
        <div class="mb-3">
            <label for="spa_name" class="form-label">Tên SPA:</label>
            <input type="text" class="form-control" id="spa_name" name="spa_name" value="<?php echo htmlspecialchars($spa['name']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="spa_address" class="form-label">Địa chỉ:</label>
            <input type="text" class="form-control" id="spa_address" name="spa_address" value="<?php echo htmlspecialchars($spa['address']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="spa_phone" class="form-label">Số điện thoại:</label>
            <input type="text" class="form-control" id="spa_phone" name="spa_phone" value="<?php echo htmlspecialchars($spa['phone']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="spa_email" class="form-label">Email:</label>
            <input type="email" class="form-control" id="spa_email" name="spa_email" value="<?php echo htmlspecialchars($spa['email']); ?>">
        </div>
        <button type="submit" class="btn btn-primary">Cập nhật SPA</button>
        <a href="<?php echo BASE_URL; ?>/views/spa_management.php" class="btn btn-secondary">Hủy</a>
    </form>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
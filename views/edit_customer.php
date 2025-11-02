<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager', 'receptionist'])) {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

require_once __DIR__ . '/../controllers/CustomerController.php';

if (!isset($_GET['customer_id']) || empty($_GET['customer_id'])) {
    header("Location: " . BASE_URL . "/views/customer_management.php");
    exit();
}

$customer_id = $_GET['customer_id'];
$controller = new CustomerController($conn);
$customer = $controller->getCustomer($customer_id);

if (!$customer) {
    header("Location: " . BASE_URL . "/views/customer_management.php");
    exit();
}

$title = 'Sửa thông tin Khách hàng';
ob_start();
?>

<div class="container mt-4">
    <h2><i class="fas fa-user-edit me-2"></i> Sửa thông tin Khách hàng</h2>

    <form action="<?php echo BASE_URL; ?>/views/customer_management.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <input type="hidden" name="action" value="update_customer">
        <input type="hidden" name="customer_id" value="<?php echo htmlspecialchars($customer['customer_id']); ?>">
        <div class="mb-3">
            <label for="full_name" class="form-label">Họ và tên:</label>
            <input type="text" class="form-control" id="full_name" name="full_name" value="<?php echo htmlspecialchars($customer['full_name']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="dob" class="form-label">Ngày sinh:</label>
            <input type="date" class="form-control" id="dob" name="dob" value="<?php echo htmlspecialchars($customer['dob']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="phone" class="form-label">Số điện thoại:</label>
            <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($customer['phone']); ?>" maxlength="15" required>
        </div>
        <div class="mb-3">
            <label for="email" class="form-label">Email:</label>
            <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($customer['email']); ?>">
        </div>
        <div class="mb-3">
            <label for="membership_level" class="form-label">Cấp độ thành viên:</label>
            <select class="form-control" id="membership_level" name="membership_level" required>
                <option value="regular" <?php echo $customer['membership_level'] === 'regular' ? 'selected' : ''; ?>>Regular</option>
                <option value="silver" <?php echo $customer['membership_level'] === 'silver' ? 'selected' : ''; ?>>Silver</option>
                <option value="gold" <?php echo $customer['membership_level'] === 'gold' ? 'selected' : ''; ?>>Gold</option>
                <option value="diamond" <?php echo $customer['membership_level'] === 'diamond' ? 'selected' : ''; ?>>Diamond</option>
            </select>
        </div>
        <div class="mb-3">
            <label for="points" class="form-label">Điểm:</label>
            <input type="number" class="form-control" id="points" name="points" value="<?php echo htmlspecialchars($customer['points']); ?>" required>
        </div>
        <div class="mb-3">
            <label for="customer_type" class="form-label">Loại khách hàng:</label>
            <select class="form-control" id="customer_type" name="customer_type" required>
                <option value="retail" <?php echo $customer['customer_type'] === 'retail' ? 'selected' : ''; ?>>Khách lẻ</option>
                <option value="vip" <?php echo $customer['customer_type'] === 'vip' ? 'selected' : ''; ?>>Khách VIP</option>
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Cập nhật Khách hàng</button>
        <a href="<?php echo BASE_URL; ?>/views/customer_management.php" class="btn btn-secondary">Hủy</a>
    </form>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
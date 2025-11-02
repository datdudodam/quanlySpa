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
$appointment_history = $controller->getCustomerHistory($customer_id);
$payment_history = $controller->getPaymentHistory($customer_id);
$treatment_history = $controller->getTreatmentBookingHistory($customer_id);

if (!$customer) {
    header("Location: " . BASE_URL . "/views/customer_management.php");
    exit();
}

$title = 'Lịch sử của Khách hàng';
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
        .btn-secondary {
            background-color: #7f8c8d;
            border-color: #7f8c8d;
            transition: all 0.3s ease;
        }
        .btn-secondary:hover {
            background-color: #6d7676;
            border-color: #6d7676;
            transform: translateY(-2px);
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
        .text-muted {
            color: #6c757d;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2><i class="fas fa-history me-2"></i>Lịch sử của Khách hàng: <?php echo htmlspecialchars($customer['full_name']); ?></h2>

        <a href="<?php echo BASE_URL; ?>/views/customer_management.php" class="btn btn-secondary btn-icon mb-3">
            <i class="fas fa-arrow-left"></i> Quay lại
        </a>

        <div class="card">
            <div class="card-body">
                <h5 class="card-title"><i class="fas fa-user me-2"></i>Thông tin Khách hàng</h5>
                <p><strong>ID:</strong> <?php echo htmlspecialchars($customer['customer_id']); ?></p>
                <p><strong>Họ và tên:</strong> <?php echo htmlspecialchars($customer['full_name']); ?></p>
                <p><strong>Số điện thoại:</strong> <?php echo htmlspecialchars($customer['phone']); ?></p>
                <p><strong>Email:</strong> <?php echo htmlspecialchars($customer['email'] ?: 'N/A'); ?></p>
                <p><strong>Cấp độ thành viên:</strong> <?php echo htmlspecialchars($customer['membership_level']); ?></p>
                <p><strong>Điểm:</strong> <?php echo htmlspecialchars($customer['points']); ?></p>
                <p><strong>Loại khách hàng:</strong> <?php echo htmlspecialchars($customer['customer_type'] === 'retail' ? 'Khách lẻ' : 'Khách VIP'); ?></p>
            </div>
        </div>

        <h4 class="mt-4"><i class="fas fa-calendar-check me-2"></i>Lịch sử Đặt lịch</h4>
        <?php if (empty($appointment_history)) { ?>
            <p class="text-muted">Không có lịch sử đặt lịch nào.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>ID Lịch hẹn</th>
                            <th>ID Khách hàng</th>
                            <th>ID Dịch vụ</th>
                            <th>ID Gói</th>
                            <th>ID Chi nhánh</th>
                            <th>Thời gian</th>
                            <th>Số lượng</th>
                            <th>Trạng thái</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointment_history as $record) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($record['appointment_id']); ?></td>
                                <td><?php echo htmlspecialchars($record['customer_id'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['service_id'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['package_id'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['branch_id'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['appointment_time']); ?></td>
                                <td><?php echo htmlspecialchars($record['quantity']); ?></td>
                                <td><?php echo htmlspecialchars($record['status']); ?></td>
                                <td><?php echo htmlspecialchars($record['note'] ?: 'N/A'); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>

        <h4 class="mt-4"><i class="fas fa-money-bill-wave me-2"></i>Lịch sử Thanh toán</h4>
        <?php if (empty($payment_history)) { ?>
            <p class="text-muted">Không có lịch sử thanh toán nào.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>ID Khách hàng</th>
                            <th>Số tiền</th>
                            <th>Ngày thanh toán</th>
                            <th>Phương thức</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payment_history as $record) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($record['customer_id'] ?: 'N/A'); ?></td>
                                <td><?php echo number_format($record['amount'], 0, ',', '.') . ' VND'; ?></td>
                                <td><?php echo htmlspecialchars($record['payment_date']); ?></td>
                                <td><?php echo htmlspecialchars($record['payment_method']); ?></td>
                                <td><?php echo htmlspecialchars($record['status']); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>

        <h4 class="mt-4"><i class="fas fa-procedures me-2"></i>Lịch sử Đặt liệu trình</h4>
        <?php if (empty($treatment_history)) { ?>
            <p class="text-muted">Không có lịch sử đặt liệu trình nào.</p>
        <?php } else { ?>
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>ID Liệu trình</th>
                            <th>ID Khách hàng</th>
                            <th>ID Dịch vụ</th>
                            <th>ID Chi nhánh</th>
                            <th>Thời gian đặt</th>
                            <th>Trạng thái</th>
                            <th>Số lượt hoàn thành</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($treatment_history as $record) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($record['booking_id']); ?></td>
                                <td><?php echo htmlspecialchars($record['customer_id'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['treatment_id'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['branch_id'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($record['booking_date']); ?></td>
                                <td><?php echo htmlspecialchars($record['status']); ?></td>
                                <td><?php echo htmlspecialchars($record['completed_sessions']); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
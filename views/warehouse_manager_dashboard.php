<?php
// Kết nối cơ sở dữ liệu
require_once __DIR__ . '/../config/config.php';

// Kiểm tra đăng nhập và vai trò
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'warehouse_manager') {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

// Lấy thông tin chi nhánh từ cơ sở dữ liệu
$branch_name = "Không tìm thấy chi nhánh";
if (isset($_SESSION['branch_id'])) {
    $stmt = $conn->prepare("SELECT name FROM branch WHERE branch_id = ?");
    $stmt->bind_param("i", $_SESSION['branch_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $branch_name = $row['name'];
    }
    $stmt->close();
}

// Lấy tổng số mặt hàng trong kho
$total_inventory_items = 0;
if (isset($_SESSION['branch_id'])) {
    $stmt = $conn->prepare("SELECT SUM(quantity) as total FROM inventory WHERE branch_id = ?");
    $stmt->bind_param("i", $_SESSION['branch_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $total_inventory_items = $row['total'] ?? 0;
    }
    $stmt->close();
}

// Lấy tổng số giao dịch kho (nhập/xuất) trong tháng hiện tại
$total_transactions_month = 0;
if (isset($_SESSION['branch_id'])) {
    $current_year = date('Y');
    $current_month = date('m');
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM inventory_history WHERE branch_id = ? AND YEAR(created_at) = ? AND MONTH(created_at) = ?");
    $stmt->bind_param("iii", $_SESSION['branch_id'], $current_year, $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $total_transactions_month = $row['total'];
    }
    $stmt->close();
}

// Lấy dữ liệu giao dịch kho theo ngày trong tháng hiện tại
$transaction_data = [];
$sql = "SELECT 
            DAY(created_at) AS day_num,
            SUM(CASE WHEN action_type = 'import' THEN 1 ELSE 0 END) AS import_count,
            SUM(CASE WHEN action_type = 'export' THEN 1 ELSE 0 END) AS export_count
        FROM inventory_history
        WHERE branch_id = ? AND YEAR(created_at) = ? AND MONTH(created_at) = ?
        GROUP BY DAY(created_at)
        ORDER BY day_num";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("iii", $_SESSION['branch_id'], $current_year, $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $transaction_data[] = [
            'day' => "Ngày {$row['day_num']}",
            'import' => $row['import_count'],
            'export' => $row['export_count']
        ];
    }
    $stmt->close();
}

$title = 'Bảng điều khiển Thủ kho';
ob_start();
?>

<div class="content">
    <h2 class="welcome-text">Chào mừng, <?php echo htmlspecialchars($_SESSION['username']); ?>!</h2>
    <div class="row">
        <div class="col-md-4 mb-4">
            <div class="card">
                <h5>Thông tin Chi nhánh</h5>
                <p class="text-muted"><?php echo htmlspecialchars($branch_name); ?></p>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card">
                <h5>Tổng mặt hàng trong kho</h5>
                <p class="text-muted"><?php echo number_format($total_inventory_items); ?></p>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card">
                <h5>Giao dịch Tháng <?php echo $current_month . '/' . $current_year; ?> </h5>
                <p class="text-muted"><?php echo number_format($total_transactions_month); ?></p>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <h5>Biểu đồ Giao dịch Kho Tháng <?php echo $current_month . '/' . $current_year; ?></h5>
                <div style="position: relative; height: 400px; width: 100%;">
                    <canvas id="transactionChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('transactionChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($transaction_data, 'day')); ?>,
            datasets: [
                {
                    label: 'Nhập kho',
                    data: <?php echo json_encode(array_column($transaction_data, 'import')); ?>,
                    backgroundColor: 'rgba(52, 152, 219, 0.6)',
                    borderColor: 'rgba(52, 152, 219, 1)',
                    borderWidth: 1
                },
                {
                    label: 'Xuất kho',
                    data: <?php echo json_encode(array_column($transaction_data, 'export')); ?>,
                    backgroundColor: 'rgba(231, 76, 60, 0.6)',
                    borderColor: 'rgba(231, 76, 60, 1)',
                    borderWidth: 1
                }
            ]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            responsive: true,
            maintainAspectRatio: false
        }
    });
});
</script>
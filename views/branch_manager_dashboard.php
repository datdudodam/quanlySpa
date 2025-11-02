<?php
// Kết nối cơ sở dữ liệu
require_once __DIR__ . '/../config/config.php';

// Kiểm tra đăng nhập và vai trò
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'manager') {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

// Lấy thông tin chi nhánh từ cơ sở dữ liệu
$branch_name = "Không tìm thấy chi nhánh"; // Giá trị mặc định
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

// Lấy tổng dịch vụ (giả định từ bảng bookings)
$total_services = 0;
if (isset($_SESSION['branch_id'])) {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM appointment WHERE branch_id = ?");
    $stmt->bind_param("i", $_SESSION['branch_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $total_services = $row['total'];
    }
    $stmt->close();
}

// Tích hợp ReportController
require_once __DIR__ . '/../controllers/ReportController.php';
$reportController = new ReportController($conn);

// Lấy báo cáo tài chính cho chi nhánh hiện tại (tháng hiện tại)
$current_year = date('Y'); // 2025
$current_month = date('m'); // 05
$date_filter = "$current_year-$current_month";
$financial_report = $reportController->getFinancialReport('monthly', $date_filter);
$total_revenue = 0;
if (!empty($financial_report)) {
    foreach ($financial_report as $report) {
        if ($report['branch_id'] == $_SESSION['branch_id']) {
            $total_revenue = $report['total_revenue'];
            break;
        }
    }
}

// Lấy dữ liệu doanh thu theo tháng cho chi nhánh hiện tại
$revenue_data = [];
$sql = "SELECT 
            MONTH(p.payment_date) AS month_num,
            SUM(p.amount) + COALESCE((SELECT SUM(ih.amount) FROM inventory_history ih WHERE ih.action_type = 'export' AND ih.branch_id = ? AND MONTH(ih.created_at) = MONTH(p.payment_date) AND YEAR(ih.created_at) = YEAR(p.payment_date)), 0) AS revenue
        FROM payment p
        JOIN appointment a ON a.appointment_id = p.appointment_id
        WHERE a.branch_id = ? AND YEAR(p.payment_date) = ? AND p.amount IS NOT NULL
        GROUP BY MONTH(p.payment_date)
        ORDER BY month_num";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $year = $current_year;
    $stmt->bind_param("iii", $_SESSION['branch_id'], $_SESSION['branch_id'], $year);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $month_name = date('F', mktime(0, 0, 0, $row['month_num'], 1));
        $revenue_data[] = ['month' => "Tháng $month_name", 'revenue' => $row['revenue']];
    }
    $stmt->close();
}

$title = 'Bảng điều khiển Quản lý Chi nhánh';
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
                <h5>Tổng Dịch vụ</h5>
                <p class="text-muted"><?php echo number_format($total_services); ?></p>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card">
                <h5>Doanh thu Tháng <?php echo $current_month . '/' . $current_year; ?> (VNĐ)</h5>
                <p class="text-muted"><?php echo number_format($total_revenue); ?></p>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <h5>Biểu đồ Doanh thu <?php echo $current_year; ?></h5>
                <div style="position: relative; height: 400px; width: 100%;">
                    <canvas id="revenueChart"></canvas>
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
    const ctx = document.getElementById('revenueChart').getContext('2d');
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($revenue_data, 'month')); ?>,
            datasets: [{
                label: 'Doanh thu (VNĐ)',
                data: <?php echo json_encode(array_column($revenue_data, 'revenue')); ?>,
                backgroundColor: 'rgba(52, 152, 219, 0.6)',
                borderColor: 'rgba(52, 152, 219, 1)',
                borderWidth: 1
            }]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value.toLocaleString('vi-VN') + ' VNĐ';
                        }
                    }
                }
            },
            responsive: true,
            maintainAspectRatio: false
        }
    });
});
</script>
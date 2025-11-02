<?php
// Kết nối cơ sở dữ liệu
require_once __DIR__ . '/../config/config.php';

// Kiểm tra đăng nhập và vai trò
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'receptionist') {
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

// Lấy tổng số lịch hẹn trong ngày hiện tại
$total_appointments_today = 0;
if (isset($_SESSION['branch_id'])) {
    $today = date('Y-m-d');
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM appointment WHERE branch_id = ? AND DATE(appointment_time) = ?");
    $stmt->bind_param("is", $_SESSION['branch_id'], $today);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $total_appointments_today = $row['total'];
    }
    $stmt->close();
}

// Lấy tổng số khách hàng phục vụ trong tháng hiện tại
$total_customers_month = 0;
if (isset($_SESSION['branch_id'])) {
    $current_year = date('Y');
    $current_month = date('m');
    $stmt = $conn->prepare("SELECT COUNT(DISTINCT customer_id) as total FROM appointment WHERE branch_id = ? AND YEAR(appointment_time) = ? AND MONTH(appointment_time) = ?");
    $stmt->bind_param("iii", $_SESSION['branch_id'], $current_year, $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $total_customers_month = $row['total'];
    }
    $stmt->close();
}

// Lấy dữ liệu số lịch hẹn theo ngày trong tháng hiện tại
$appointment_data = [];
$sql = "SELECT DAY(appointment_time) AS day_num, COUNT(*) AS appointment_count
        FROM appointment
        WHERE branch_id = ? AND YEAR(appointment_time) = ? AND MONTH(appointment_time) = ?
        GROUP BY DAY(appointment_time)
        ORDER BY day_num";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("iii", $_SESSION['branch_id'], $current_year, $current_month);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $appointment_data[] = ['day' => "Ngày {$row['day_num']}", 'count' => $row['appointment_count']];
    }
    $stmt->close();
}

$title = 'Bảng điều khiển Lễ tân';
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
                <h5>Lịch hẹn Hôm nay (<?php echo date('d/m/Y'); ?>)</h5>
                <p class="text-muted"><?php echo number_format($total_appointments_today); ?></p>
            </div>
        </div>
        <div class="col-md-4 mb-4">
            <div class="card">
                <h5>Khách hàng Tháng <?php echo $current_month . '/' . $current_year; ?></h5>
                <p class="text-muted"><?php echo number_format($total_customers_month); ?></p>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <h5>Biểu đồ Lịch hẹn Tháng <?php echo $current_month . '/' . $current_year; ?></h5>
                <div style="position: relative; height: 400px; width: 100%;">
                    <canvas id="appointmentChart"></canvas>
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
    const ctx = document.getElementById('appointmentChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_column($appointment_data, 'day')); ?>,
            datasets: [{
                label: 'Số lịch hẹn',
                data: <?php echo json_encode(array_column($appointment_data, 'count')); ?>,
                backgroundColor: 'rgba(46, 204, 113, 0.2)',
                borderColor: 'rgba(46, 204, 113, 1)',
                borderWidth: 2,
                fill: true
            }]
        },
        options: {
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            },
            responsive: true,
            maintainAspectRatio: false
        }
    });
});
</script>
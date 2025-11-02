<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/ReportController.php';

// Check login và vai trò
if (!isset($_SESSION['username']) || !isset($_SESSION['role'])) {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit;
}

// Khởi tạo CSRF token
$csrf_token = isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') : bin2hex(random_bytes(16));
$_SESSION['csrf_token'] = $csrf_token;

$reportType = isset($_GET['report']) ? $_GET['report'] : 'overview';
$reportController = new ReportController($conn);

// Xử lý filter
$type = isset($_POST['type']) ? $_POST['type'] : 'daily';
$date = isset($_POST['date']) ? trim($_POST['date']) : date('Y-m-d', strtotime('yesterday'));

if ($date) {
    if ($type === 'monthly') $date = substr($date, 0, 7);
    elseif ($type === 'yearly') $date = substr($date, 0, 4);
}

$reports = $reportController->getOverviewReport($type, $date);
$serviceData = $reportController->getServiceStatistics($type, $date);
$packageData = $reportController->getPackageStatistics($type, $date);
$employeeData = $reportController->getEmployeePerformance($type, $date);
$role = $_SESSION['role'];

// Debug dữ liệu (bỏ comment khi cần kiểm tra)
// echo "<pre>"; print_r($reports); echo "</pre>"; exit;

// Xử lý AJAX request
if (isset($_POST['action']) && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json');
    $data = match ($_POST['action']) {
        'filter_overview' => ['reports' => $reports],
        default => ['error' => 'Hành động không hợp lệ']
    };
    echo json_encode($data);
    exit;
}

// Lọc dữ liệu theo branch nếu là receptionist
$data = $reports;
if ($role === 'receptionist') {
    $branchId = $_SESSION['branch_id'] ?? null;
    if ($branchId) {
        $data = array_filter($reports, fn($r) => $r['branch_id'] == $branchId);
        $data = array_values($data);
    }
}

$title = 'Báo cáo & Thống kê Spa - ' . ucfirst($reportType);
ob_start();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .container { max-width: 1400px; margin: 20px auto; padding: 20px; }
        .card { background: white; border-radius: 8px; padding: 15px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .chart-container { height: 400px; width: 100%; position: relative; }
        .filter-section { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; align-items: center; }
        .filter-section select, .filter-section input { padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; min-width: 150px; }
        .btn { padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer; background: #4a90e2; color: white; transition: background 0.3s; }
        .btn:hover { background: #357abd; }
        .no-data { text-align: center; padding: 20px; color: #666; }
        @media print {
            body * { visibility: hidden; }
            #print-content, #print-content * { visibility: visible; }
            #print-content { position: absolute; left: 0; top: 0; width: 100%; }
            .chart-container canvas { max-width: 100% !important; height: auto !important; }
        }
    </style>
</head>
<body>
    <div class="container">
        <h2 class="text-2xl font-bold mb-4"><i class="fas fa-chart-line mr-2"></i>Tổng quan Báo cáo & Thống kê</h2>
        
        <div class="filter-section bg-gray-50 p-4 rounded-lg">
            <div class="flex items-center">
                <label class="mr-2 font-medium">Loại báo cáo:</label>
                <select id="overview-type" class="mr-4">
                    <option value="daily" <?= $type === 'daily' ? 'selected' : '' ?>>Hàng ngày</option>
                    <option value="monthly" <?= $type === 'monthly' ? 'selected' : '' ?>>Hàng tháng</option>
                    <option value="yearly" <?= $type === 'yearly' ? 'selected' : '' ?>>Hàng năm</option>
                </select>
            </div>
            
            <div class="flex items-center">
                <label class="mr-2 font-medium">Ngày/Tháng:</label>
                <input type="date" id="overview-date" value="<?= htmlspecialchars($date) ?>" class="mr-4">
            </div>
            
            <button id="overview-filter-btn" class="btn bg-blue-600 hover:bg-blue-700">
                <i class="fas fa-filter mr-2"></i>Lọc
            </button>
            <button id="print-btn" class="btn bg-green-600 hover:bg-green-700">
                <i class="fas fa-print mr-2"></i>In báo cáo
            </button>
        </div>
        <div class="chart-section mt-8">
        <h3 class="text-xl font-semibold mb-4">
            <i class="fas fa-spa mr-2"></i>Thống kê dịch vụ
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="card">
                <h4 class="text-lg font-medium mb-3">Theo số lượt sử dụng</h4>
                <div class="chart-container">
                    <canvas id="serviceUsageChart"></canvas>
                </div>
            </div>
            <div class="card">
                <h4 class="text-lg font-medium mb-3">Theo doanh thu</h4>
                <div class="chart-container">
                    <canvas id="serviceRevenueChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Section gói dịch vụ -->
    <div class="chart-section mt-8">
        <h3 class="text-xl font-semibold mb-4">
            <i class="fas fa-box-open mr-2"></i>Thống kê gói dịch vụ
        </h3>
        <div class="card">
            <div class="chart-container">
                <canvas id="packageChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Section nhân viên -->
    <div class="chart-section mt-8">
        <h3 class="text-xl font-semibold mb-4">
            <i class="fas fa-users mr-2"></i>Hiệu suất nhân viên
        </h3>
        <div class="card">
            <div class="chart-container">
                <canvas id="employeeChart"></canvas>
            </div>
        </div>
    </div>

        <div id="overview-charts" class="mt-6"></div>
        <div id="print-content" style="display: none;"></div>
    </div>
    

    <script>
        let charts = {};
        
        // Định dạng số với dấu phẩy
        function numberWithCommas(x) {
            return x.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }
        
        // Hủy tất cả biểu đồ cũ
        function destroyCharts() {
            Object.values(charts).forEach(c => {
                if (c && typeof c.destroy === 'function') {
                    c.destroy();
                }
            });
            charts = {};
        }
        
        // Vẽ biểu đồ mới
        function drawCharts(data, containerId) {
            destroyCharts();
            const container = document.getElementById(containerId);
            if (!container) return;
            
            container.innerHTML = '';
            
            if (!data || data.length === 0) {
                container.innerHTML = `
                    <div class="card no-data">
                        <i class="fas fa-chart-pie text-4xl mb-3 text-gray-400"></i>
                        <p class="text-lg">Không có dữ liệu thống kê</p>
                        <p class="text-sm text-gray-500 mt-2">Vui lòng chọn khoảng thời gian khác</p>
                    </div>
                `;
                return;
            }
            
            data.forEach((branch, index) => {
                const chartId = `chart-${index}`;
                const card = document.createElement('div');
                card.className = 'card mb-6';
                card.innerHTML = `
                    <h3 class="text-xl font-semibold mb-4 text-gray-800">
                        <i class="fas fa-store mr-2"></i>${branch.branch_name || 'Tất cả chi nhánh'}
                    </h3>
                    <div class="chart-container">
                        <canvas id="${chartId}"></canvas>
                    </div>
                `;
                container.appendChild(card);
                
                const months = Object.keys(branch.revenue_per_period || {}).sort();
                const revenueData = months.map(m => branch.revenue_per_period[m] || 0);
                const costData = months.map(m => branch.cost_per_period[m] || 0);
                const profitData = months.map((m, i) => revenueData[i] - costData[i]);
                
                const ctx = document.getElementById(chartId);
                if (!ctx) return;
                
                charts[chartId] = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: months,
                        datasets: [
                            {
                                label: 'Doanh thu (VNĐ)',
                                data: revenueData,
                                backgroundColor: 'rgba(59, 130, 246, 0.7)',
                                borderColor: 'rgba(59, 130, 246, 1)',
                                borderWidth: 1,
                                borderRadius: 4
                            },
                            {
                                label: 'Chi phí (VNĐ)',
                                data: costData,
                                backgroundColor: 'rgba(239, 68, 68, 0.7)',
                                borderColor: 'rgba(239, 68, 68, 1)',
                                borderWidth: 1,
                                borderRadius: 4
                            },
                            {
                                label: 'Lợi nhuận (VNĐ)',
                                data: profitData,
                                borderColor: 'rgba(16, 185, 129, 1)',
                                backgroundColor: 'rgba(16, 185, 129, 0.1)',
                                borderWidth: 2,
                                type: 'line',
                                tension: 0.1,
                                fill: true
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        let label = context.dataset.label || '';
                                        if (label) {
                                            label += ': ';
                                        }
                                        label += numberWithCommas(context.raw) + ' VNĐ';
                                        return label;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    callback: function(value) {
                                        return numberWithCommas(value) + ' VNĐ';
                                    }
                                },
                                title: {
                                    display: true,
                                    text: 'Số tiền (VNĐ)'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Thời gian'
                                }
                            }
                        }
                    }
                });
            });
        }
        
        // Khởi tạo biểu đồ lần đầu
        drawCharts(<?= json_encode($data) ?>, 'overview-charts');
        
        // Xử lý filter
        function handleFilter(type) {
            const btn = document.getElementById(`${type}-filter-btn`);
            if (!btn) return;
            
            btn.addEventListener('click', () => {
                const reportType = document.getElementById(`${type}-type`).value;
                let dateValue = document.getElementById(`${type}-date`).value;
                
                if (!dateValue) {
                    alert('Vui lòng chọn ngày/tháng/năm');
                    return;
                }
                
                // Định dạng lại date nếu là monthly/yearly
                if (reportType === 'monthly') {
                    dateValue = dateValue.substring(0, 7);
                } else if (reportType === 'yearly') {
                    dateValue = dateValue.substring(0, 4);
                }
                
                $.ajax({
                    url: '',
                    type: 'POST',
                    data: {
                        action: `filter_${type}`,
                        type: reportType,
                        date: dateValue,
                        csrf_token: '<?= $csrf_token ?>'
                    },
                    dataType: 'json',
                    success: function(response) {
                        if (response.error) {
                            alert(response.error);
                        } else {
                            let filteredData = response.reports;
                            
                            // Lọc theo branch nếu là receptionist
                            <?php if ($role === 'receptionist'): ?>
                                const branchId = <?= $_SESSION['branch_id'] ?? 'null' ?>;
                                if (branchId) {
                                    filteredData = filteredData.filter(r => r.branch_id == branchId);
                                }
                            <?php endif; ?>
                            
                            drawCharts(filteredData, 'overview-charts');
                        }
                    },
                    error: function() {
                        alert('Lỗi khi tải dữ liệu. Vui lòng thử lại.');
                    }
                });
            });
        }
        
        // Xử lý sự kiện in
        document.getElementById('print-btn')?.addEventListener('click', () => {
            const printContent = document.getElementById('print-content');
            if (printContent) {
                printContent.innerHTML = document.querySelector('.container').innerHTML;
                window.print();
            }
        });
        
        // Khởi tạo filter handler
        handleFilter('overview');
    </script>
</body>
</html>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
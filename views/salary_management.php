<?php
ob_start();

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/EmployeeController.php';
require_once __DIR__ . '/../controllers/SalaryController.php';

// Kiểm tra đăng nhập và quyền truy cập
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    echo "<h1>403 Forbidden</h1><p>Bạn không có quyền truy cập trang này.</p>";
    echo "<a href='" . BASE_URL . "/views/login_view.php'>Quay lại trang đăng nhập</a>";
    exit();
}

$role = $_SESSION['role'];
$branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;

// Lấy tháng/năm từ GET hoặc mặc định là tháng/năm hiện tại
$month = isset($_GET['month']) ? (int)$_GET['month'] : date('m');
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');

// Lấy branch_id từ GET (cho admin) hoặc SESSION (cho manager)
$selected_branch_id = ($role === 'manager') ? $branch_id : (isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : null);

// Lấy danh sách nhân viên có lương hợp lệ từ bảng employee và branch cho autocomplete
$employees = [];
if ($conn) {
    $sql = "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS full_name, e.salary, e.branch_id, b.name 
            FROM employee e 
            LEFT JOIN branch b ON e.branch_id = b.branch_id 
            WHERE e.salary > 0";
    if ($role === 'manager' && $branch_id) {
        $sql .= " AND e.branch_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $branch_id);
    } else {
        $stmt = $conn->prepare($sql);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $employees[] = $row;
    }
    $stmt->close();
} else {
    error_log("ERROR: Database connection failed");
}

// Lấy danh sách chi nhánh
$branches = [];
if ($conn) {
    $result = $conn->query("SELECT branch_id, name FROM branch");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $branches[$row['branch_id']] = ['branch_id' => $row['branch_id'], 'name' => $row['name']];
        }
    } else {
        error_log("ERROR: Failed to fetch branches: " . $conn->error);
    }
}

// Tạo CSRF token để bảo mật
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Bắt đầu ghi nội dung vào biến $content
ob_start();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <title>Quản Lý Lương</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css" rel="stylesheet">
    <link href="https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css" rel="stylesheet">
    <style>
        .container { max-width: 1200px; margin-top: 20px; }
        .card { margin-bottom: 20px; }
        .table-responsive { margin-top: 20px; }
        .btn-sm { margin-right: 5px; }
        .filter-container { margin-bottom: 20px; display: flex; gap: 20px; align-items: center; }
        .invalid-salary { color: red; font-style: italic; }
        .ui-autocomplete { max-height: 200px; overflow-y: auto; overflow-x: hidden; }
        .month-year-container { display: flex; gap: 10px; }
        .action-buttons { display: flex; gap: 10px; }
        .search-container { margin-bottom: 10px; }
    </style>
</head>
<body>
    <div class="container">
        <h2 class="mb-4">Quản Lý Lương</h2>

        <!-- Hiển thị thông báo nếu có -->
        <?php if (isset($_SESSION['message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <!-- Bộ lọc chi nhánh và tháng/năm -->
        <div class="filter-container">
            <div>
                <label for="branch_filter" class="form-label">Chi Nhánh:</label>
                <?php if ($role === 'admin'): ?>
                <select id="branch_filter" class="form-select" style="width: 200px;" onchange="updateBranchFilter()">
                    <option value="">Tất cả chi nhánh</option>
                    <?php foreach ($branches as $branch): ?>
                    <option value="<?php echo htmlspecialchars($branch['branch_id']); ?>" <?php echo $selected_branch_id == $branch['branch_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($branch['name']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php else: ?>
                <input type="text" id="branch_filter" class="form-control" style="width: 200px;" value="<?php echo isset($branches[$branch_id]) ? htmlspecialchars($branches[$branch_id]['name']) : 'Chưa có chi nhánh'; ?>" disabled>
                <input type="hidden" id="branch_id_hidden" value="<?php echo htmlspecialchars($branch_id); ?>">
                <?php endif; ?>
            </div>
            <div>
                <label for="month_year_picker" class="form-label">Tháng/Năm:</label>
                <input type="text" id="month_year_picker" class="form-control" style="width: 150px;" value="<?php echo sprintf('%02d/%d', $month, $year); ?>" readonly>
            </div>
        </div>

        <!-- Nút mở form tính lương và cập nhật tất cả -->
        <div class="action-buttons">
            <button id="btn-tinh-luong" class="btn btn-primary btn-sm mb-3">Tính Lương</button>
            <form action="<?php echo BASE_URL; ?>/controllers/SalaryController.php?action=updateAll" method="POST" onsubmit="return confirm('Bạn có chắc muốn cập nhật lương cho tất cả nhân viên?')">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="month" id="form_month" value="<?php echo htmlspecialchars($month); ?>">
                <input type="hidden" name="year" id="form_year" value="<?php echo htmlspecialchars($year); ?>">
                <input type="hidden" name="branch_id" value="<?php echo htmlspecialchars($selected_branch_id ?? ''); ?>">
                <button type="submit" class="btn btn-success btn-sm mb-3">Cập nhật tất cả</button>
            </form>
        </div>

        <!-- Form tính lương (ẩn mặc định) -->
        <div id="form-tinh-luong" style="display: none;" class="card mt-4">
            <div class="card-header">Tính Lương Nhân Viên</div>
            <div class="card-body">
                <form action="<?php echo BASE_URL; ?>/controllers/SalaryController.php?action=calculate" method="POST" onsubmit="return validateForm()">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="employee_id" id="employee_id">
                    <input type="hidden" name="branch_id" id="branch_id_form" value="<?php echo $role === 'manager' ? htmlspecialchars($branch_id) : ''; ?>">
                    <div class="mb-3">
                        <label for="full_name" class="form-label">Họ và Tên</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" placeholder="Nhập tên nhân viên" required>
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label">Số Điện Thoại</label>
                        <input type="text" id="phone" name="phone" class="form-control" disabled>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" id="email" name="email" class="form-control" disabled>
                    </div>
                    <div class="mb-3">
                        <label for="basic_salary" class="form-label">Lương Cơ Bản</label>
                        <input type="number" id="basic_salary" name="basic_salary" class="form-control" disabled>
                    </div>
                    <div class="mb-3">
                        <label for="insurance_bhtn" class="form-label">Bảo Hiểm Thất Nghiệp (1%)</label>
                        <input type="number" id="insurance_bhtn" name="insurance_bhtn" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="insurance_bhyt" class="form-label">Bảo Hiểm Y Tế (1.5%)</label>
                        <input type="number" id="insurance_bhyt" name="insurance_bhyt" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="insurance_bhxh" class="form-label">Bảo Hiểm Xã Hội (8%)</label>
                        <input type="number" id="insurance_bhxh" name="insurance_bhxh" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="advance_salary" class="form-label">Lương Ứng Trước</label>
                        <input type="number" name="advance_salary" id="advance_salary" class="form-control" value="0" min="0">
                    </div>
                    <div class="mb-3">
                        <label for="overtime_bonus" class="form-label">Thưởng Tăng Ca</label>
                        <input type="number" name="overtime_bonus" id="overtime_bonus" class="form-control" value="0" min="0">
                    </div>
                    <div class="mb-3">
                        <label for="commission_bonus" class="form-label">Thưởng % Chiết Khấu Lịch Hẹn</label>
                        <input type="number" name="commission_bonus" id="commission_bonus" class="form-control" value="0" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="net_salary" class="form-label">Thực Lĩnh</label>
                        <input type="number" id="net_salary" class="form-control" readonly>
                    </div>
                    <div class="mb-3 month-year-container">
                        <div class="flex-grow-1">
                            <label for="month" class="form-label">Tháng</label>
                            <select id="month" name="month" class="form-select" required>
                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?php echo sprintf('%02d', $m); ?>" <?php echo $m == $month ? 'selected' : ''; ?>>
                                    <?php echo sprintf('%02d', $m); ?>
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="flex-grow-1">
                            <label for="year" class="form-label">Năm</label>
                            <select id="year" name="year" class="form-select" required>
                                <?php for ($y = 2020; $y <= 2025; $y++): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y == $year ? 'selected' : ''; ?>>
                                    <?php echo $y; ?>
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="notes" class="form-label">Ghi chú</label>
                        <textarea name="notes" id="notes" class="form-control" rows="4"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Tính Lương</button>
                    <a href="<?php echo BASE_URL; ?>/controllers/SalaryController.php?action=list" class="btn btn-secondary">Hủy</a>
                </form>
            </div>
        </div>

        <!-- Danh sách nhân viên -->
        <div class="card mt-4">
            <div class="card-header">Danh Sách Nhân Viên</div>
            <div class="card-body">
                <div class="search-container">
                    <label for="search_employee" class="form-label">Tìm kiếm nhân viên:</label>
                    <input type="text" id="search_employee" class="form-control" style="width: 300px;" placeholder="Nhập tên nhân viên">
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover" id="employeeTable">
                        <thead class="table-light">
                            <tr>
                                <th>Tên Nhân Viên</th>
                                <th>Lương Cơ Bản</th>
                                <th>Thưởng</th>
                                <th>Khấu Trừ</th>
                                <th>Tổng Lương</th>
                                <th>Hành Động</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $salaryController = new SalaryController($conn);
                            $table_employees = $salaryController->getEmployeesWithSalary($month, $year, $selected_branch_id);
                            ?>
                            <?php if (empty($table_employees)): ?>
                            <tr><td colspan="6" class="text-center">Không có dữ liệu nhân viên.</td></tr>
                            <?php else: ?>
                            <?php foreach ($table_employees as $employee): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($employee['full_name']); ?></td>
                                <td><?php echo number_format($employee['salary']); ?></td>
                                <td><?php echo number_format($employee['bonus']); ?></td>
                                <td><?php echo number_format($employee['deduction']); ?></td>
                                <td><?php echo number_format($employee['total_salary']); ?></td>
                                <td>
                                    <button onclick="printEmployee(<?php echo htmlspecialchars($employee['employee_id']); ?>)" class="btn btn-info btn-sm">In Lương</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Thư viện JavaScript -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js" integrity="sha256-/xUj+3OJU5yExlq6GSYGSHk7tPXikynS7ogEvDej/m4=" crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js" integrity="sha256-VazP97ZCwtekAsvgPBSUwPFKdrwD3unUfSGVYrahUqU=" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script>
        // Hiển thị/Ẩn form tính lương
        window.toggleCalculateForm = function() {
            const form = document.getElementById('form-tinh-luong');
            if (!form) {
                console.error('Error: Form with ID "form-tinh-luong" not found');
                return;
            }
            form.style.display = form.style.display === 'none' ? 'block' : 'none';
            if (form.style.display === 'block') {
                updateEmployeeSuggestions();
            }
        };

        // Kiểm tra dữ liệu nhập vào form
        function validateForm() {
            const month = document.getElementById('month').value;
            const year = document.getElementById('year').value;
            if (!month || !year) {
                alert('Vui lòng chọn Tháng và Năm.');
                return false;
            }
            if (!document.getElementById('employee_id').value) {
                alert('Vui lòng chọn một nhân viên từ danh sách gợi ý.');
                return false;
            }
            const inputs = ['advance_salary', 'overtime_bonus'];
            for (let id of inputs) {
                const value = document.getElementById(id).value;
                if (value < 0) {
                    alert('Vui lòng nhập giá trị không âm cho ' + document.querySelector(`label[for="${id}"]`).textContent);
                    return false;
                }
            }
            const branchFilter = document.getElementById('branch_filter');
            const branchIdForm = document.getElementById('branch_id_form');
            if (branchFilter && branchIdForm && '<?php echo $role; ?>' === 'admin') {
                branchIdForm.value = branchFilter.value;
            }
            return true;
        }

        // Cập nhật danh sách gợi ý nhân viên dựa trên chi nhánh
        function updateEmployeeSuggestions() {
            const branchFilter = document.getElementById('branch_filter');
            const branchIdHidden = document.getElementById('branch_id_hidden');
            const branchId = branchFilter ? branchFilter.value : (branchIdHidden ? branchIdHidden.value : '');
            const employees = <?php
                $jsArray = array_map(function($employee) {
                    return [
                        'label' => htmlspecialchars($employee['full_name']) . ' (' . ($employee['name'] ? htmlspecialchars($employee['name']) : 'Chưa có chi nhánh') . ')',
                        'value' => htmlspecialchars($employee['employee_id']),
                        'branch_id' => isset($employee['branch_id']) ? htmlspecialchars($employee['branch_id']) : ''
                    ];
                }, $employees);
                echo json_encode($jsArray);
            ?>;

            const filteredEmployees = branchId ? employees.filter(emp => emp.branch_id === branchId) : employees;

            $("#full_name").autocomplete({
                source: filteredEmployees,
                minLength: 1,
                select: function(event, ui) {
                    $("#full_name").val(ui.item.label.split(' (')[0]);
                    $("#employee_id").val(ui.item.value);
                    fetchEmployeeDetails(ui.item.value);
                    return false;
                },
                focus: function(event, ui) {
                    $("#full_name").val(ui.item.label.split(' (')[0]);
                    return false;
                }
            });
        }

        // Cập nhật bộ lọc chi nhánh và reload trang
        function updateBranchFilter() {
            const branchFilter = document.getElementById('branch_filter');
            const branchId = branchFilter.value;
            const monthYearPicker = document.getElementById('month_year_picker').value;
            const [month, year] = monthYearPicker.split('/');
            window.location.href = '<?php echo BASE_URL; ?>/views/salary_management.php?month=' + month + '&year=' + year + '&branch_id=' + branchId;
        }

        // Lấy thông tin nhân viên từ server
        async function fetchEmployeeDetails(employeeId) {
            if (!employeeId) {
                ['phone', 'email', 'basic_salary', 'insurance_bhtn', 'insurance_bhyt', 'insurance_bhxh', 'commission_bonus', 'net_salary'].forEach(id => {
                    const element = document.getElementById(id);
                    if (element) element.value = '';
                });
                return;
            }
            try {
                const month = document.getElementById('month').value;
                const year = document.getElementById('year').value;
                const url = `<?php echo BASE_URL; ?>/controllers/SalaryController.php?action=getEmployeeDetails&employee_id=${encodeURIComponent(employeeId)}&month=${encodeURIComponent(month)}&year=${encodeURIComponent(year)}`;
                console.log('Fetching employee details from:', url);
                const response = await fetch(url);
                if (!response.ok) {
                    throw new Error(`HTTP error! Status: ${response.status}, Text: ${await response.text()}`);
                }
                const text = await response.text();
                console.log('Raw response:', text);
                if (!text.trim()) {
                    throw new Error('Empty response from server');
                }
                const data = JSON.parse(text);
                if (data.error) {
                    console.error('Server error:', data.error);
                    alert('Lỗi: ' + data.error);
                    return;
                }
                document.getElementById('phone').value = data.phone || '';
                document.getElementById('email').value = data.email || '';
                document.getElementById('basic_salary').value = data.salary || 0;
                document.getElementById('insurance_bhtn').value = (data.salary * 0.01).toFixed(2);
                document.getElementById('insurance_bhyt').value = (data.salary * 0.015).toFixed(2);
                document.getElementById('insurance_bhxh').value = (data.salary * 0.08).toFixed(2);
                document.getElementById('commission_bonus').value = data.commission_bonus || 0;
                calculateNetSalary();
            } catch (error) {
                console.error('Lỗi khi lấy thông tin nhân viên:', error);
                alert('Không thể lấy thông tin nhân viên. Vui lòng kiểm tra console để biết thêm chi tiết.');
            }
        }

        // Tính thực lĩnh
        function calculateNetSalary() {
            const basicSalary = parseFloat(document.getElementById('basic_salary').value) || 0;
            const insuranceBHTN = parseFloat(document.getElementById('insurance_bhtn').value) || 0;
            const insuranceBHYT = parseFloat(document.getElementById('insurance_bhyt').value) || 0;
            const insuranceBHXH = parseFloat(document.getElementById('insurance_bhxh').value) || 0;
            const advanceSalary = parseFloat(document.getElementById('advance_salary').value) || 0;
            const overtimeBonus = parseFloat(document.getElementById('overtime_bonus').value) || 0;
            const commissionBonus = parseFloat(document.getElementById('commission_bonus').value) || 0;

            const netSalary = basicSalary - insuranceBHTN - insuranceBHYT - insuranceBHXH - advanceSalary + overtimeBonus + commissionBonus;
            document.getElementById('net_salary').value = netSalary.toFixed(2);
        }

        // Tìm kiếm nhân viên trong bảng
        function searchEmployees() {
            const input = document.getElementById('search_employee').value.toLowerCase();
            const table = document.getElementById('employeeTable');
            const rows = table.getElementsByTagName('tr');

            for (let i = 1; i < rows.length; i++) {
                const cells = rows[i].getElementsByTagName('td');
                if (cells.length > 0) {
                    const fullName = cells[0].textContent.toLowerCase();
                    rows[i].style.display = fullName.includes(input) ? '' : 'none';
                }
            }
        }

        // Gắn sự kiện cho các trường nhập liệu
        const advanceSalaryInput = document.getElementById('advance_salary');
        const overtimeBonusInput = document.getElementById('overtime_bonus');
        if (advanceSalaryInput) advanceSalaryInput.addEventListener('input', calculateNetSalary);
        if (overtimeBonusInput) overtimeBonusInput.addEventListener('input', calculateNetSalary);

        // Gắn sự kiện cho nút Tính Lương
        document.getElementById('btn-tinh-luong').addEventListener('click', function() {
            if (typeof toggleCalculateForm === 'undefined') {
                console.error('toggleCalculateForm is not defined');
                return;
            }
            toggleCalculateForm();
        });

        // Gắn sự kiện cho tìm kiếm nhân viên
        document.getElementById('search_employee').addEventListener('input', searchEmployees);

        // Khởi tạo Flatpickr cho tháng/năm
        flatpickr('#month_year_picker', {
            plugins: [
                new monthSelectPlugin({
                    shorthand: true,
                    dateFormat: 'm/Y',
                    altFormat: 'F Y',
                    theme: 'light'
                })
            ],
            defaultDate: '<?php echo sprintf("%02d/%d", $month, $year); ?>',
            onChange: function(selectedDates, dateStr) {
                const [month, year] = dateStr.split('/');
                document.getElementById('form_month').value = month;
                document.getElementById('form_year').value = year;
                const branchFilter = document.getElementById('branch_filter');
                const branchId = branchFilter ? branchFilter.value : '';
                window.location.href = '<?php echo BASE_URL; ?>/views/salary_management.php?month=' + month + '&year=' + year + '&branch_id=' + branchId;
            }
        });

        // Khởi tạo gợi ý khi tải trang
        $(document).ready(function() {
            updateEmployeeSuggestions();
        });
        document.querySelector('form').addEventListener('submit', function(e) {
    e.preventDefault();
    console.log("Form data:", $(this).serialize()); // Debug dữ liệu gửi đi
    
    // Gửi bằng AJAX để dễ debug
    $.ajax({
        url: $(this).attr('action'),
        method: 'POST',
        data: $(this).serialize(),
        success: function(response) {
            console.log("Server response:", response);
            window.location.reload(); // Tải lại trang sau khi thành công
        },
        error: function(xhr) {
            console.error("Error:", xhr.responseText);
            alert("Có lỗi xảy ra: " + xhr.responseText);
        }
    });
});

    </script>
</body>
</html>

<?php
// Ghi nội dung vào biến $content và kết thúc buffering
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
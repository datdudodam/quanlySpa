<?php
require_once __DIR__ . '/../config/config.php';

// Thiết lập múi giờ
date_default_timezone_set('Asia/Ho_Chi_Minh');

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập và vai trò
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || in_array($_SESSION['role'], ['receptionist', 'storekeeper'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit();
    } else {
        error_log("Truy cập không được phép bởi: " . ($_SESSION['username'] ?? 'khách') . " với vai trò: " . ($_SESSION['role'] ?? 'không xác định'));
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit();
    }
}

// Kiểm tra branch_id cho manager
if ($_SESSION['role'] === 'manager' && !isset($_SESSION['branch_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Không tìm thấy chi nhánh cho tài khoản quản lý.', 'csrf_token' => '']);
        exit();
    } else {
        error_log("Quản lý không có chi nhánh: " . $_SESSION['username']);
        header("Location: " . BASE_URL . "/views/error.php");
        exit();
    }
}

require_once __DIR__ . '/../controllers/AttendanceController.php';

// Xử lý yêu cầu AJAX (thêm, sửa, xóa, cập nhật hàng loạt)
$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'attendance' => []];
if ($isAjax) {
    $controller = new AttendanceController($conn);
    $data = $controller->handleRequest();
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit();
}

// Xử lý thời gian vào (check_in_time)
$current_time = date('H:i');
if (!isset($_SESSION['last_check_in_update']) || (time() - $_SESSION['last_check_in_update']) >= 1800) {
    $_SESSION['check_in_time'] = $current_time;
    $_SESSION['last_check_in_update'] = time();
}
$default_check_in_time = $_SESSION['check_in_time'];

// Lấy danh sách chi nhánh (chỉ cần cho admin)
$branches = [];
if ($_SESSION['role'] !== 'manager' && $conn) {
    $result = $conn->query("SELECT branch_id FROM branch");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $branches[] = $row['branch_id'];
        }
    }
}

// Lấy danh sách nhân viên
$employees = [];
if ($conn) {
    $sql = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS full_name FROM employee";
    if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
        $sql .= " WHERE branch_id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("s", $_SESSION['branch_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $employees[$row['employee_id']] = $row['full_name'];
            }
            $stmt->close();
        }
    } else {
        $result = $conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $employees[$row['employee_id']] = $row['full_name'];
            }
        }
    }
}

// Lấy danh sách nhân viên có lịch làm việc hôm nay và không trong lịch nghỉ được duyệt
$selected_date = isset($_GET['selected_date']) ? $_GET['selected_date'] : date('Y-m-d');
$today_employees = [];
if ($conn) {
    $sql = "SELECT DISTINCT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS full_name 
            FROM employee e 
            JOIN shifts s ON e.employee_id = s.employee_id 
            LEFT JOIN leaves l ON e.employee_id = l.employee_id 
                AND ? BETWEEN l.start_date AND l.end_date 
                AND l.status = 'approved'
            WHERE s.date = ? 
            AND l.leave_id IS NULL";
    if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
        $sql .= " AND e.branch_id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("sss", $selected_date, $selected_date, $_SESSION['branch_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $today_employees[$row['employee_id']] = $row['full_name'];
            }
            $stmt->close();
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ss", $selected_date, $selected_date);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $today_employees[$row['employee_id']] = $row['full_name'];
            }
            $stmt->close();
        }
    }
}

// Lấy danh sách chấm công theo ngày được chọn và tìm kiếm nhân viên
$attendance = [];
$branch_id = isset($_GET['branch_id']) && $_SESSION['role'] !== 'manager' ? $_GET['branch_id'] : '';
$search_employee = isset($_GET['search_employee']) ? trim($_GET['search_employee']) : '';

if ($conn) {
    $sql = "SELECT a.* FROM attendance a 
            JOIN employee e ON a.employee_id = e.employee_id 
            JOIN shifts s ON a.employee_id = s.employee_id AND a.date = s.date
            WHERE (e.branch_id = ? OR ? = '') 
            AND a.date = ?";
    $params = [$branch_id, $branch_id, $selected_date];
    $types = "sss";

    if ($search_employee) {
        $sql .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
        $search_term = "%$search_employee%";
        $params[] = $search_term;
        $types .= "s";
    }

    if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
        $sql .= " AND e.branch_id = ?";
        $params[] = $_SESSION['branch_id'];
        $types .= "s";
    }

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $attendance[] = $row;
        }
        $stmt->close();
    }
}

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Quản lý Chấm Công';
ob_start();
?>

<style>
    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        font-weight: 600;
    }

    #attendance-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }

    #attendance-table th, #attendance-table td {
        border: 1px solid #dee2e6;
        padding: 12px;
        text-align: center;
    }

    #attendance-table th {
        background-color: #e9ecef;
        font-weight: bold;
    }

    #attendance-table tbody tr:hover {
        background-color: #f8f9fa;
    }

    #add-attendance-form, #edit-attendance-form, #bulk-update-form {
        display: none;
        background-color: #fff;
        padding: 20px;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        margin-top: 20px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }

    #add-attendance-form.active, #edit-attendance-form.active, #bulk-update-form.active {
        display: block;
    }

    .status-present {
        background-color: #d4edda;
        color: #155724;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 0.9rem;
    }

    .status-absent {
        background-color: #f8d7da;
        color: #721c24;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 0.9rem;
    }

    .status-late {
        background-color: #fff3cd;
        color: #856404;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 0.9rem;
    }

    .shift-info {
        background-color: #f1f1f1;
        padding: 10px;
        border-radius: 4px;
        margin-bottom: 15px;
        font-size: 0.9rem;
    }

    .search-form {
        background-color: #f9f9f9;
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 20px;
    }
</style>

<div class="container mt-4">
    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($data['message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($data['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <h2><i class="fas fa-check-square me-2"></i> Quản lý Chấm Công</h2>

    <div class="search-form">
        <form id="search-form" method="GET">
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="selected_date">Chọn ngày:</label>
                        <input type="date" class="form-control" id="selected_date" name="selected_date" 
                               value="<?php echo htmlspecialchars($selected_date); ?>" 
                               onchange="updateSchedule()" required>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="search_employee">Tên nhân viên:</label>
                        <input type="text" class="form-control" id="search_employee" name="search_employee" 
                               value="<?php echo htmlspecialchars($search_employee); ?>" 
                               placeholder="Nhập tên nhân viên...">
                    </div>
                </div>
                <?php if ($_SESSION['role'] !== 'manager'): ?>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="branch_id">Chọn chi nhánh:</label>
                        <select class="form-control" id="branch_id" name="branch_id" onchange="updateSchedule()">
                            <option value="">Tất cả chi nhánh</option>
                            <?php foreach ($branches as $branch): ?>
                                <option value="<?php echo htmlspecialchars($branch); ?>" 
                                        <?php echo $branch_id === $branch ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($branch); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="button" class="btn btn-primary" onclick="updateSchedule()">Tìm kiếm</button>
                </div>
            </div>
        </form>
    </div>

    <div class="mb-4">
        <button class="btn btn-primary" id="add-attendance-btn"><i class="fas fa-plus"></i> Thêm Chấm Công</button>
        <button class="btn btn-info" id="bulk-update-btn"><i class="fas fa-edit"></i> Cập nhật hàng loạt</button>
    </div>

    <div id="add-attendance-form">
        <h4>Thêm Chấm Công Mới</h4>
        <form id="add-attendance-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="attendance-action" value="add_attendance">
            <input type="hidden" name="attendance_id" id="attendance-id">
            <input type="hidden" name="employee_id" id="add_employee_id">

            <div class="form-group">
                <label for="add_date">Ngày:</label>
                <input type="date" class="form-control" id="add_date" name="date" value="<?php echo htmlspecialchars($selected_date); ?>" readonly>
            </div>
            <div class="form-group">
                <label for="add_employee_select">Chọn nhân viên:</label>
                <select class="form-control" id="add_employee_select" name="employee_select" required>
                    <option value="">-- Chọn nhân viên --</option>
                    <?php foreach ($today_employees as $id => $name): ?>
                        <option value="<?php echo htmlspecialchars($id); ?>"><?php echo htmlspecialchars($name); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="add_shift_info" class="shift-info" style="display: none;"></div>
            <div class="form-group">
                <label for="add_check_in_time">Thời gian vào:</label>
                <input type="time" class="form-control" id="add_check_in_time" name="check_in_time" value="<?php echo htmlspecialchars($default_check_in_time); ?>" required>
            </div>
            <div class="form-group">
                <label for="add_check_out_time">Thời gian ra:</label>
                <input type="time" class="form-control" id="add_check_out_time" name="check_out_time">
            </div>
            <div class="form-group">
                <label for="add_status">Trạng thái:</label>
                <select class="form-control" id="add_status" name="status" required>
                    <option value="present">Có mặt</option>
                    <option value="absent">Vắng</option>
                    <option value="late">Trễ</option>
                </select>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Chấm Công</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-attendance-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="edit-attendance-form">
        <h4>Sửa Chấm Công</h4>
        <form id="edit-attendance-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="edit-attendance-action" value="update_attendance">
            <input type="hidden" name="attendance_id" id="edit-attendance-id">
            <input type="hidden" name="employee_id" id="edit_employee_id">

            <div class="form-group">
                <label for="edit_date">Ngày:</label>
                <input type="date" class="form-control" id="edit_date" name="date" readonly>
            </div>
            <div class="form-group">
                <label for="edit_employee_select">Chọn nhân viên:</label>
                <select class="form-control" id="edit_employee_select" name="employee_select" required>
                    <option value="">-- Chọn nhân viên --</option>
                    <?php foreach ($today_employees as $id => $name): ?>
                        <option value="<?php echo htmlspecialchars($id); ?>"><?php echo htmlspecialchars($name); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div id="edit_shift_info" class="shift-info" style="display: none;"></div>
            <div class="form-group">
                <label for="edit_check_in_time">Thời gian vào:</label>
                <input type="time" class="form-control" id="edit_check_in_time" name="check_in_time" required>
            </div>
            <div class="form-group">
                <label for="edit_check_out_time">Thời gian ra:</label>
                <input type="time" class="form-control" id="edit_check_out_time" name="check_out_time">
            </div>
            <div class="form-group">
                <label for="edit_status">Trạng thái:</label>
                <select class="form-control" id="edit_status" name="status" required>
                    <option value="present">Có mặt</option>
                    <option value="absent">Vắng</option>
                    <option value="late">Trễ</option>
                </select>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Lưu Thay Đổi</button>
                <button type="button" class="btn btn-secondary" id="cancel-edit-attendance-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="bulk-update-form">
        <h4>Cập nhật Hàng Loạt</h4>
        <form id="bulk-update-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" value="bulk_update_attendance">
            <div class="form-group">
                <label for="bulk_status">Trạng thái:</label>
                <select class="form-control" id="bulk_status" name="status" required>
                    <option value="">-- Chọn trạng thái --</option>
                    <option value="present">Có mặt</option>
                    <option value="absent">Vắng</option>
                    <option value="late">Trễ</option>
                </select>
            </div>
            <div class="form-group">
                <label>Chọn bản ghi:</label>
                <div id="bulk-attendance-checkboxes">
                    <?php foreach ($attendance as $record): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="attendance_ids[]" 
                                   value="<?php echo htmlspecialchars($record['attendance_id']); ?>" 
                                   id="bulk_attendance_<?php echo htmlspecialchars($record['attendance_id']); ?>">
                            <label class="form-check-label" for="bulk_attendance_<?php echo htmlspecialchars($record['attendance_id']); ?>">
                                <?php echo htmlspecialchars($employees[$record['employee_id']] . ' - ' . date('d/m/Y', strtotime($record['date']))); ?>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Cập nhật</button>
                <button type="button" class="btn btn-secondary" id="cancel-bulk-update-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="attendance-container">
        <table id="attendance-table">
            <thead>
                <tr>
                    <th><input type="checkbox" id="select-all-attendance"></th>
                    <th>Ngày</th>
                    <th>Nhân viên</th>
                    <th>Thời gian vào</th>
                    <th>Thời gian ra</th>
                    <th>Trạng thái</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody id="attendance-body">
                <?php if (!empty($attendance)): ?>
                    <?php foreach ($attendance as $record): ?>
                        <tr>
                            <td><input type="checkbox" class="attendance-checkbox" 
                                       value="<?php echo htmlspecialchars($record['attendance_id']); ?>"></td>
                            <td><?php echo htmlspecialchars(date('d/m/Y', strtotime($record['date']))); ?></td>
                            <td><?php echo htmlspecialchars($employees[$record['employee_id']] ?? $record['employee_id']); ?></td>
                            <td><?php echo htmlspecialchars($record['check_in_time']); ?></td>
                            <td><?php echo htmlspecialchars($record['check_out_time'] ?? ''); ?></td>
                            <td>
                                <span class="status-<?php echo htmlspecialchars($record['status']); ?>">
                                    <?php
                                    $statusLabels = [
                                        'present' => 'Có mặt',
                                        'absent' => 'Vắng',
                                        'late' => 'Trễ'
                                    ];
                                    echo htmlspecialchars($statusLabels[$record['status']] ?? $record['status']);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn btn-warning btn-sm edit-attendance-btn" 
                                        data-attendance-id="<?php echo htmlspecialchars($record['attendance_id']); ?>" 
                                        data-date="<?php echo htmlspecialchars($record['date']); ?>" 
                                        data-check-in-time="<?php echo htmlspecialchars($record['check_in_time']); ?>" 
                                        data-check-out-time="<?php echo htmlspecialchars($record['check_out_time'] ?? ''); ?>" 
                                        data-employee-id="<?php echo htmlspecialchars($record['employee_id']); ?>" 
                                        data-status="<?php echo htmlspecialchars($record['status']); ?>">Sửa</button>
                                <button class="btn btn-danger btn-sm delete-attendance-btn" 
                                        data-attendance-id="<?php echo htmlspecialchars($record['attendance_id']); ?>">Xóa</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="text-center">Không có bản ghi chấm công cho ngày được chọn.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const employees = <?php echo json_encode($employees, JSON_UNESCAPED_UNICODE); ?>;
    const todayEmployees = <?php echo json_encode($today_employees, JSON_UNESCAPED_UNICODE); ?>;

    window.updateSchedule = function() {
        const branchId = document.getElementById('branch_id')?.value || '';
        const selectedDate = document.getElementById('selected_date').value;
        const searchEmployee = document.getElementById('search_employee').value;
        const url = new URL(window.location.href);
        url.searchParams.set('branch_id', branchId);
        url.searchParams.set('selected_date', selectedDate);
        url.searchParams.set('search_employee', searchEmployee);
        window.location.href = url.toString();
    };

    document.addEventListener('DOMContentLoaded', function() {
        const addAttendanceBtn = document.getElementById('add-attendance-btn');
        const addAttendanceForm = document.getElementById('add-attendance-form');
        const editAttendanceForm = document.getElementById('edit-attendance-form');
        const bulkUpdateBtn = document.getElementById('bulk-update-btn');
        const bulkUpdateForm = document.getElementById('bulk-update-form');
        const addShiftInfo = document.getElementById('add_shift_info');
        const editShiftInfo = document.getElementById('edit_shift_info');
        const addEmployeeSelect = document.getElementById('add_employee_select');
        const editEmployeeSelect = document.getElementById('edit_employee_select');
        const selectAllCheckbox = document.getElementById('select-all-attendance');

        // Hiển thị form thêm chấm công
        if (addAttendanceBtn) {
            addAttendanceBtn.addEventListener('click', function() {
                if (editAttendanceForm) editAttendanceForm.classList.remove('active');
                if (bulkUpdateForm) bulkUpdateForm.classList.remove('active');
                if (addAttendanceForm) {
                    addAttendanceForm.classList.toggle('active');
                    if (addAttendanceForm.classList.contains('active')) {
                        document.getElementById('attendance-action').value = 'add_attendance';
                        document.getElementById('attendance-id').value = '';
                        document.getElementById('add_check_in_time').value = '<?php echo htmlspecialchars($default_check_in_time); ?>';
                        document.getElementById('add_check_out_time').value = '';
                        document.getElementById('add_status').value = 'present';
                        document.getElementById('add_employee_id').value = '';
                        addEmployeeSelect.value = '';
                        addShiftInfo.style.display = 'none';
                    }
                }
            });
        }

        // Hủy form thêm
        const cancelAddAttendanceBtn = document.getElementById('cancel-add-attendance-btn');
        if (cancelAddAttendanceBtn) {
            cancelAddAttendanceBtn.addEventListener('click', function() {
                if (addAttendanceForm) addAttendanceForm.classList.remove('active');
                addShiftInfo.style.display = 'none';
            });
        }

        // Xử lý submit form thêm
        if (addAttendanceFormSubmit) {
            addAttendanceFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const employeeId = addEmployeeSelect.value;
                document.getElementById('add_employee_id').value = employeeId;
                const checkInTime = document.getElementById('add_check_in_time').value;
                const checkOutTime = document.getElementById('add_check_out_time').value;
                if (!employeeId) {
                    alert('Vui lòng chọn một nhân viên.');
                    return;
                }
                if (checkOutTime && checkOutTime <= checkInTime) {
                    alert('Thời gian ra phải sau thời gian vào.');
                    return;
                }
                const formData = new FormData(document.getElementById('add-attendance-form-submit'));
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => response.json())
                .then(data => {
                    if (data.message) alert(data.message);
                    if (data.error) alert(data.error);
                    if (data.csrf_token) document.querySelector('input[name="csrf_token"]').value = data.csrf_token;
                    window.location.reload();
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            });
        }

        // Hiển thị form sửa
        document.querySelectorAll('.edit-attendance-btn').forEach(button => {
            button.addEventListener('click', function() {
                if (addAttendanceForm) addAttendanceForm.classList.remove('active');
                if (bulkUpdateForm) bulkUpdateForm.classList.remove('active');
                if (editAttendanceForm) {
                    editAttendanceForm.classList.add('active');
                    const attendanceId = this.getAttribute('data-attendance-id');
                    const date = this.getAttribute('data-date');
                    const checkInTime = this.getAttribute('data-check-in-time');
                    const checkOutTime = this.getAttribute('data-check-out-time');
                    const employeeId = this.getAttribute('data-employee-id');
                    const status = this.getAttribute('data-status');
                    document.getElementById('edit-attendance-id').value = attendanceId;
                    document.getElementById('edit-attendance-action').value = 'update_attendance';
                    document.getElementById('edit_date').value = date.slice(0, 10);
                    document.getElementById('edit_check_in_time').value = checkInTime.slice(0, 5);
                    document.getElementById('edit_check_out_time').value = checkOutTime ? checkOutTime.slice(0, 5) : '';
                    document.getElementById('edit_status').value = status;
                    document.getElementById('edit_employee_id').value = employeeId;
                    editEmployeeSelect.value = employeeId;
                    fetchShiftInfo(employeeId, date, 'edit');
                }
            });
        });

        // Hủy form sửa
        const cancelEditAttendanceBtn = document.getElementById('cancel-edit-attendance-btn');
        if (cancelEditAttendanceBtn) {
            cancelEditAttendanceBtn.addEventListener('click', function() {
                if (editAttendanceForm) editAttendanceForm.classList.remove('active');
                editShiftInfo.style.display = 'none';
            });
        }

        // Xử lý submit form sửa
        const editAttendanceFormSubmit = document.getElementById('edit-attendance-form-submit');
        if (editAttendanceFormSubmit) {
            editAttendanceFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const employeeId = editEmployeeSelect.value;
                document.getElementById('edit_employee_id').value = employeeId;
                const checkInTime = document.getElementById('edit_check_in_time').value;
                const checkOutTime = document.getElementById('edit_check_out_time').value;
                if (!employeeId) {
                    alert('Vui lòng chọn một nhân viên.');
                    return;
                }
                if (checkOutTime && checkOutTime <= checkInTime) {
                    alert('Thời gian ra phải sau thời gian vào.');
                    return;
                }
                const formData = new FormData(document.getElementById('edit-attendance-form-submit'));
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => response.json())
                .then(data => {
                    if (data.message) alert(data.message);
                    if (data.error) alert(data.error);
                    if (data.csrf_token) document.querySelector('input[name="csrf_token"]').value = data.csrf_token;
                    window.location.reload();
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            });
        }

        // Hiển thị form cập nhật hàng loạt
        if (bulkUpdateBtn) {
            bulkUpdateBtn.addEventListener('click', function() {
                if (addAttendanceForm) addAttendanceForm.classList.remove('active');
                if (editAttendanceForm) editAttendanceForm.classList.remove('active');
                if (bulkUpdateForm) {
                    bulkUpdateForm.classList.toggle('active');
                    if (bulkUpdateForm.classList.contains('active')) {
                        document.getElementById('bulk_status').value = '';
                        document.querySelectorAll('.attendance-checkbox').forEach(checkbox => {
                            checkbox.checked = false;
                        });
                        selectAllCheckbox.checked = false;
                    }
                }
            });
        }

        // Hủy form cập nhật hàng loạt
        const cancelBulkUpdateBtn = document.getElementById('cancel-bulk-update-btn');
        if (cancelBulkUpdateBtn) {
            cancelBulkUpdateBtn.addEventListener('click', function() {
                if (bulkUpdateForm) bulkUpdateForm.classList.remove('active');
            });
        }

        // Xử lý submit form cập nhật hàng loạt
        const bulkUpdateFormSubmit = document.getElementById('bulk-update-form-submit');
        if (bulkUpdateFormSubmit) {
            bulkUpdateFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const status = document.getElementById('bulk_status').value;
                const selectedIds = Array.from(document.querySelectorAll('.attendance-checkbox:checked')).map(cb => cb.value);
                if (!status) {
                    alert('Vui lòng chọn trạng thái.');
                    return;
                }
                if (selectedIds.length === 0) {
                    alert('Vui lòng chọn ít nhất một bản ghi chấm công.');
                    return;
                }
                const formData = new FormData();
                formData.append('action', 'bulk_update_attendance');
                formData.append('csrf_token', '<?php echo htmlspecialchars($csrf_token); ?>');
                formData.append('status', status);
                selectedIds.forEach(id => formData.append('attendance_ids[]', id));
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => response.json())
                .then(data => {
                    if (data.message) alert(data.message);
                    if (data.error) alert(data.error);
                    if (data.csrf_token) document.querySelector('input[name="csrf_token"]').value = data.csrf_token;
                    window.location.reload();
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            });
        }

        // Xử lý chọn tất cả
        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                document.querySelectorAll('.attendance-checkbox').forEach(checkbox => {
                    checkbox.checked = this.checked;
                });
            });
        }

        // Xử lý xóa
        document.querySelectorAll('.delete-attendance-btn').forEach(button => {
            button.addEventListener('click', function() {
                const attendanceId = this.getAttribute('data-attendance-id');
                deleteAttendance(attendanceId);
            });
        });

        // Xử lý chọn nhân viên trong combobox
        addEmployeeSelect.addEventListener('change', function() {
            const employeeId = this.value;
            document.getElementById('add_employee_id').value = employeeId;
            const date = document.getElementById('add_date').value;
            document.getElementById('add_check_in_time').value = '<?php echo htmlspecialchars($default_check_in_time); ?>';
            document.getElementById('add_check_out_time').value = '';
            if (employeeId && date) {
                fetchShiftInfo(employeeId, date, 'add');
            } else {
                addShiftInfo.style.display = 'none';
            }
        });

        editEmployeeSelect.addEventListener('change', function() {
            const employeeId = this.value;
            document.getElementById('edit_employee_id').value = employeeId;
            const date = document.getElementById('edit_date').value;
            document.getElementById('edit_check_in_time').value = '';
            document.getElementById('edit_check_out_time').value = '';
            if (employeeId && date) {
                fetchShiftInfo(employeeId, date, 'edit');
            } else {
                editShiftInfo.style.display = 'none';
            }
        });

        // Hàm lấy thông tin ca làm
        function fetchShiftInfo(employeeId, date, formType) {
            fetch('<?php echo BASE_URL; ?>/controllers/AttendanceController.php', {
                method: 'POST',
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                body: new URLSearchParams({
                    'action': 'get_shift_info',
                    'employee_id': employeeId,
                    'date': date,
                    'csrf_token': '<?php echo htmlspecialchars($csrf_token); ?>'
                })
            })
            .then(response => response.json())
            .then(data => {
                const shiftInfo = formType === 'add' ? addShiftInfo : editShiftInfo;
                const checkInTimeInput = formType === 'add' ? document.getElementById('add_check_in_time') : document.getElementById('edit_check_in_time');
                const checkOutTimeInput = formType === 'add' ? document.getElementById('add_check_out_time') : document.getElementById('edit_check_out_time');
                if (data.shift) {
                    shiftInfo.innerHTML = `Ca làm: ${data.shift.start_time} - ${data.shift.end_time}`;
                    if (formType === 'add') {
                        checkInTimeInput.value = '<?php echo htmlspecialchars($default_check_in_time); ?>';
                    } else {
                        checkInTimeInput.value = data.shift.start_time.slice(0, 5);
                    }
                    checkOutTimeInput.value = data.shift.end_time.slice(0, 5);
                    shiftInfo.style.display = 'block';
                } else {
                    shiftInfo.innerHTML = 'Không tìm thấy ca làm.';
                    if (formType === 'add') {
                        checkInTimeInput.value = '<?php echo htmlspecialchars($default_check_in_time); ?>';
                    } else {
                        checkInTimeInput.value = '';
                    }
                    checkOutTimeInput.value = '';
                    shiftInfo.style.display = 'block';
                }
            })
            .catch(error => console.error('Lỗi khi lấy thông tin ca làm:', error));
        }

        function deleteAttendance(attendanceId) {
            if (confirm('Bạn có chắc muốn xóa bản ghi chấm công này?')) {
                const formData = new FormData();
                formData.append('action', 'delete_attendance');
                formData.append('attendance_id', attendanceId);
                formData.append('csrf_token', '<?php echo htmlspecialchars($csrf_token); ?>');
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => response.json())
                .then(data => {
                    if (data.message) alert(data.message);
                    if (data.error) alert(data.error);
                    if (data.csrf_token) document.querySelector('input[name="csrf_token"]').value = data.csrf_token;
                    window.location.reload();
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            }
        }
    });
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
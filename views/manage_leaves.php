<?php
require_once __DIR__ . '/../config/config.php';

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

require_once __DIR__ . '/../controllers/LeaveController.php';

// Xử lý yêu cầu AJAX (thêm, sửa, xóa)
$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'leaves' => []];
if ($isAjax) {
    $controller = new LeaveController($conn);
    $data = $controller->handleRequest();
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit();
}

// Lấy danh sách chi nhánh
$branches = [];
if ($conn) {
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
            $stmt->bind_param("i", $_SESSION['branch_id']);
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

// Lấy danh sách lịch nghỉ theo ngày/tháng được chọn và bộ lọc tìm kiếm
$leaves = [];
$branch_id = isset($_GET['branch_id']) ? $_GET['branch_id'] : '';
$selected_date = isset($_GET['selected_date']) ? $_GET['selected_date'] : date('Y-m-d');
$search_employee = isset($_GET['search_employee']) ? trim($_GET['search_employee']) : '';
$search_status = isset($_GET['search_status']) ? $_GET['search_status'] : '';

// Xác định tháng và năm từ selected_date
$selected_month = date('m', strtotime($selected_date));
$selected_year = date('Y', strtotime($selected_date));

if ($conn) {
    $sql = "SELECT l.* FROM leaves l 
            JOIN employee e ON l.employee_id = e.employee_id 
            WHERE (e.branch_id = ? OR ? = '')";

    $params = [$branch_id, $branch_id];
    $types = "ii";

    // Nếu có tìm kiếm theo nhân viên, lấy toàn bộ lịch nghỉ trong tháng
    if ($search_employee) {
        $sql .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
        $sql .= " AND MONTH(l.start_date) = ? AND YEAR(l.start_date) = ?";
        $search_term = "%$search_employee%";
        $params[] = $search_term;
        $params[] = $selected_month;
        $params[] = $selected_year;
        $types .= "sis";
    } else {
        // Nếu không tìm kiếm theo nhân viên, lấy lịch nghỉ theo ngày cụ thể
        $sql .= " AND (l.start_date <= ? AND l.end_date >= ?)";
        $params[] = $selected_date;
        $params[] = $selected_date;
        $types .= "ss";
    }

    if ($search_status && $search_status !== 'all') {
        $sql .= " AND l.status = ?";
        $params[] = $search_status;
        $types .= "s";
    }

    if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
        $sql .= " AND e.branch_id = ?";
        $params[] = $_SESSION['branch_id'];
        $types .= "i";
    }

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $leaves[] = $row;
        }
        $stmt->close();
    }
}

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Quản lý Lịch Nghỉ';
ob_start();
?>

<style>
    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        font-weight: 500;
    }

    #leave-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }

    #leave-table th, #leave-table td {
        border: 1px solid #ddd;
        padding: 8px;
        text-align: left;
    }

    #leave-table th {
        background-color: #f2f2f2;
    }

    #add-leave-form, #edit-leave-form {
        display: none;
        background-color: #f9f9f9;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 5px;
        margin-top: 20px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    #add-leave-form.active, #edit-leave-form.active {
        display: block;
    }

    .container {
        position: relative;
    }

    .autocomplete-container {
        position: relative;
        width: 100%;
    }

    .autocomplete-input {
        width: 100%;
        padding: 8px;
        font-size: 16px;
        border: 1px solid #ddd;
        border-radius: 4px;
    }

    .autocomplete-suggestions {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        border: 1px solid #ddd;
        border-top: none;
        background-color: white;
        max-height: 200px;
        overflow-y: auto;
        z-index: 1002;
        display: none;
    }

    .autocomplete-suggestion {
        padding: 8px;
        cursor: pointer;
    }

    .autocomplete-suggestion:hover {
        background-color: #f0f0f0;
    }

    .status-pending {
        background-color: #fff3cd;
        color: #856404;
        padding: 2px 6px;
        border-radius: 4px;
        display: inline-block;
    }

    .status-approved {
        background-color: #d4edda;
        color: #155724;
        padding: 2px 6px;
        border-radius: 4px;
        display: inline-block;
    }

    .status-rejected {
        background-color: #f8d7da;
        color: #721c24;
        padding: 2px 6px;
        border-radius: 4px;
        display: inline-block;
    }

    .search-form {
        background-color: #f9f9f9;
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 20px;
    }
</style>

<script>
    const employees = <?php echo json_encode($employees, JSON_UNESCAPED_UNICODE); ?>;
    const employeeList = Object.entries(employees).map(([id, name]) => ({ id, name }));

    window.updateSchedule = function() {
        const branchId = document.getElementById('branch_id')?.value || '';
        const selectedDate = document.getElementById('selected_date').value;
        const searchEmployee = document.getElementById('search_employee').value;
        const searchStatus = document.getElementById('search_status').value;
        
        const url = new URL(window.location.href);
        url.searchParams.set('branch_id', branchId);
        url.searchParams.set('selected_date', selectedDate);
        url.searchParams.set('search_employee', searchEmployee);
        url.searchParams.set('search_status', searchStatus);
        
        window.location.href = url.toString();
    };

    document.addEventListener('DOMContentLoaded', function() {
        const addLeaveBtn = document.getElementById('add-leave-btn');
        const addLeaveForm = document.getElementById('add-leave-form');
        const editLeaveForm = document.getElementById('edit-leave-form');

        if (addLeaveBtn) {
            addLeaveBtn.addEventListener('click', function() {
                if (editLeaveForm) editLeaveForm.classList.remove('active');
                if (addLeaveForm) {
                    addLeaveForm.classList.toggle('active');
                    if (addLeaveForm.classList.contains('active')) {
                        document.getElementById('leave-action').value = 'add_leave';
                        document.getElementById('leave-id').value = '';
                        document.getElementById('add_start_date').value = '';
                        document.getElementById('add_end_date').value = '';
                        document.getElementById('add_reason').value = '';
                        document.getElementById('add_status').value = 'pending';
                        document.getElementById('add_employee_search').value = '';
                        document.getElementById('add_employee_id').value = '';
                    }
                }
            });
        }

        const cancelAddLeaveBtn = document.getElementById('cancel-add-leave-btn');
        if (cancelAddLeaveBtn) {
            cancelAddLeaveBtn.addEventListener('click', function() {
                if (addLeaveForm) addLeaveForm.classList.remove('active');
            });
        }

        const addLeaveFormSubmit = document.getElementById('add-leave-form-submit');
        if (addLeaveFormSubmit) {
            addLeaveFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const employeeId = document.getElementById('add_employee_id').value;
                if (!employeeId) {
                    alert('Vui lòng chọn một nhân viên.');
                    return;
                }
                const formData = new FormData(document.getElementById('add-leave-form-submit'));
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

        document.querySelectorAll('.edit-leave-btn').forEach(button => {
            button.addEventListener('click', function() {
                if (addLeaveForm) addLeaveForm.classList.remove('active');
                if (editLeaveForm) {
                    editLeaveForm.classList.add('active');
                    const leaveId = this.getAttribute('data-leave-id');
                    const startDate = this.getAttribute('data-start-date');
                    const endDate = this.getAttribute('data-end-date');
                    const employeeId = this.getAttribute('data-employee-id');
                    const reason = this.getAttribute('data-reason');
                    const status = this.getAttribute('data-status');
                    document.getElementById('edit-leave-action').value = 'update_leave';
                    document.getElementById('edit-leave-id').value = leaveId;
                    document.getElementById('edit_start_date').value = startDate.slice(0, 10);
                    document.getElementById('edit_end_date').value = endDate.slice(0, 10);
                    document.getElementById('edit_reason').value = reason;
                    document.getElementById('edit_status').value = status;
                    document.getElementById('edit_employee_id').value = employeeId;
                    document.getElementById('edit_employee_search').value = employees[employeeId] || '';
                }
            });
        });

        const cancelEditLeaveBtn = document.getElementById('cancel-edit-leave-btn');
        if (cancelEditLeaveBtn) {
            cancelEditLeaveBtn.addEventListener('click', function() {
                if (editLeaveForm) editLeaveForm.classList.remove('active');
            });
        }

        const editLeaveFormSubmit = document.getElementById('edit-leave-form-submit');
        if (editLeaveFormSubmit) {
            editLeaveFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const employeeId = document.getElementById('edit_employee_id').value;
                if (!employeeId) {
                    alert('Vui lòng chọn một nhân viên.');
                    return;
                }
                const formData = new FormData(document.getElementById('edit-leave-form-submit'));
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

        document.querySelectorAll('.delete-leave-btn').forEach(button => {
            button.addEventListener('click', function() {
                const leaveId = this.getAttribute('data-leave-id');
                deleteLeave(leaveId);
            });
        });

        const addEmployeeSearch = document.getElementById('add_employee_search');
        const addSuggestionsContainer = document.getElementById('add_employee_suggestions');
        const addEmployeeIdInput = document.getElementById('add_employee_id');

        addEmployeeSearch.addEventListener('input', function() {
            const query = this.value.toLowerCase();
            addSuggestionsContainer.innerHTML = '';
            if (query.length === 0) {
                addSuggestionsContainer.style.display = 'none';
                return;
            }

            const filteredEmployees = employeeList.filter(employee => 
                employee.name.toLowerCase().includes(query)
            );

            if (filteredEmployees.length === 0) {
                addSuggestionsContainer.style.display = 'none';
                return;
            }

            filteredEmployees.forEach(employee => {
                const suggestion = document.createElement('div');
                suggestion.classList.add('autocomplete-suggestion');
                suggestion.textContent = employee.name;
                suggestion.addEventListener('click', function() {
                    addEmployeeSearch.value = employee.name;
                    addEmployeeIdInput.value = employee.id;
                    addSuggestionsContainer.style.display = 'none';
                });
                addSuggestionsContainer.appendChild(suggestion);
            });

            addSuggestionsContainer.style.display = 'block';
        });

        const editEmployeeSearch = document.getElementById('edit_employee_search');
        const editSuggestionsContainer = document.getElementById('edit_employee_suggestions');
        const editEmployeeIdInput = document.getElementById('edit_employee_id');

        editEmployeeSearch.addEventListener('input', function() {
            const query = this.value.toLowerCase();
            editSuggestionsContainer.innerHTML = '';
            if (query.length === 0) {
                editSuggestionsContainer.style.display = 'none';
                return;
            }

            const filteredEmployees = employeeList.filter(employee => 
                employee.name.toLowerCase().includes(query)
            );

            if (filteredEmployees.length === 0) {
                editSuggestionsContainer.style.display = 'none';
                return;
            }

            filteredEmployees.forEach(employee => {
                const suggestion = document.createElement('div');
                suggestion.classList.add('autocomplete-suggestion');
                suggestion.textContent = employee.name;
                suggestion.addEventListener('click', function() {
                    editEmployeeSearch.value = employee.name;
                    editEmployeeIdInput.value = employee.id;
                    editSuggestionsContainer.style.display = 'none';
                });
                editSuggestionsContainer.appendChild(suggestion);
            });

            editSuggestionsContainer.style.display = 'block';
        });

        document.addEventListener('click', function(e) {
            if (!addEmployeeSearch.contains(e.target) && !addSuggestionsContainer.contains(e.target)) {
                addSuggestionsContainer.style.display = 'none';
            }
            if (!editEmployeeSearch.contains(e.target) && !editSuggestionsContainer.contains(e.target)) {
                editSuggestionsContainer.style.display = 'none';
            }
        });
    });

    function deleteLeave(leaveId) {
        if (confirm('Bạn có chắc muốn xóa lịch nghỉ này?')) {
            const formData = new FormData();
            formData.append('action', 'delete_leave');
            formData.append('leave_id', leaveId);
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
</script>

<div class="container mt-4">
    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <h2><i class="fas fa-calendar-times me-2"></i> Quản lý Lịch Nghỉ</h2>

    <div class="search-form">
        <form id="search-form" method="GET">
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="selected_date">Chọn ngày/tháng:</label>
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
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="search_status">Trạng thái:</label>
                        <select class="form-control" id="search_status" name="search_status" onchange="updateSchedule()">
                            <option value="all" <?php echo $search_status === 'all' ? 'selected' : ''; ?>>Tất cả</option>
                            <option value="pending" <?php echo $search_status === 'pending' ? 'selected' : ''; ?>>Chờ duyệt</option>
                            <option value="approved" <?php echo $search_status === 'approved' ? 'selected' : ''; ?>>Đã duyệt</option>
                            <option value="rejected" <?php echo $search_status === 'rejected' ? 'selected' : ''; ?>>Bị từ chối</option>
                        </select>
                    </div>
                </div>
                <?php if ($_SESSION['role'] !== 'manager'): ?>
                <div class="col-md-3">
                    <div class="form-group">
                        <label for="branch_id">Chi nhánh:</label>
                        <select class="form-control" id="branch_id" name="branch_id" onchange="updateSchedule()">
                            <option value="">-- Tất cả chi nhánh --</option>
                            <?php foreach ($branches as $branch_id_option): ?>
                                <option value="<?php echo htmlspecialchars($branch_id_option); ?>" 
                                        <?php echo $branch_id_option == $branch_id ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($branch_id_option); ?>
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
        <button class="btn btn-primary" id="add-leave-btn"><i class="fas fa-plus"></i> Thêm Lịch Nghỉ</button>
    </div>

    <div id="add-leave-form">
        <h4>Thêm Lịch Nghỉ Mới</h4>
        <form id="add-leave-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="leave-action" value="add_leave">
            <input type="hidden" name="leave_id" id="leave-id">
            <input type="hidden" name="employee_id" id="add_employee_id">

            <div class="form-group">
                <label for="add_employee_search">Chọn nhân viên:</label>
                <div class="autocomplete-container">
                    <input type="text" class="autocomplete-input" id="add_employee_search" placeholder="Nhập tên nhân viên..." required>
                    <div id="add_employee_suggestions" class="autocomplete-suggestions"></div>
                </div>
            </div>
            <div class="form-group">
                <label for="add_start_date">Ngày bắt đầu:</label>
                <input type="date" class="form-control" id="add_start_date" name="start_date" required>
            </div>
            <div class="form-group">
                <label for="add_end_date">Ngày kết thúc:</label>
                <input type="date" class="form-control" id="add_end_date" name="end_date" required>
            </div>
            <div class="form-group">
                <label for="add_reason">Lý do:</label>
                <input type="text" class="form-control" id="add_reason" name="reason" required>
            </div>
            <div class="form-group">
                <label for="add_status">Trạng thái:</label>
                <select class="form-control" id="add_status" name="status" required>
                    <option value="pending">Chờ duyệt</option>
                    <option value="approved">Đã duyệt</option>
                    <option value="rejected">Bị từ chối</option>
                </select>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Lịch Nghỉ</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-leave-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="edit-leave-form">
        <h4>Sửa Lịch Nghỉ</h4>
        <form id="edit-leave-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="edit-leave-action" value="update_leave">
            <input type="hidden" name="leave_id" id="edit-leave-id">
            <input type="hidden" name="employee_id" id="edit_employee_id">

            <div class="form-group">
                <label for="edit_employee_search">Chọn nhân viên:</label>
                <div class="autocomplete-container">
                    <input type="text" class="autocomplete-input" id="edit_employee_search" placeholder="Nhập tên nhân viên..." required>
                    <div id="edit_employee_suggestions" class="autocomplete-suggestions"></div>
                </div>
            </div>
            <div class="form-group">
                <label for="edit_start_date">Ngày bắt đầu:</label>
                <input type="date" class="form-control" id="edit_start_date" name="start_date" required>
            </div>
            <div class="form-group">
                <label for="edit_end_date">Ngày kết thúc:</label>
                <input type="date" class="form-control" id="edit_end_date" name="end_date" required>
            </div>
            <div class="form-group">
                <label for="edit_reason">Lý do:</label>
                <input type="text" class="form-control" id="edit_reason" name="reason" required>
            </div>
            <div class="form-group">
                <label for="edit_status">Trạng thái:</label>
                <select class="form-control" id="edit_status" name="status" required>
                    <option value="pending">Chờ duyệt</option>
                    <option value="approved">Đã duyệt</option>
                    <option value="rejected">Bị từ chối</option>
                </select>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Lưu Thay Đổi</button>
                <button type="button" class="btn btn-secondary" id="cancel-edit-leave-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="leave-container">
        <table id="leave-table">
            <thead>
                <tr>
                    <th>Ngày bắt đầu</th>
                    <th>Ngày kết thúc</th>
                    <th>Nhân viên</th>
                    <th>Lý do</th>
                    <th>Trạng thái</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody id="leave-body">
                <?php if (!empty($leaves)): ?>
                    <?php foreach ($leaves as $leave): ?>
                        <tr>
                            <td><?php echo htmlspecialchars(date('d/m/Y', strtotime($leave['start_date']))); ?></td>
                            <td><?php echo htmlspecialchars(date('d/m/Y', strtotime($leave['end_date']))); ?></td>
                            <td><?php echo htmlspecialchars($employees[$leave['employee_id']] ?? $leave['employee_id']); ?></td>
                            <td><?php echo htmlspecialchars($leave['reason']); ?></td>
                            <td>
                                <span class="status-<?php echo htmlspecialchars($leave['status']); ?>">
                                    <?php
                                    $statusLabels = [
                                        'pending' => 'Chờ duyệt',
                                        'approved' => 'Đã duyệt',
                                        'rejected' => 'Bị từ chối'
                                    ];
                                    echo htmlspecialchars($statusLabels[$leave['status']] ?? $leave['status']);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn btn-warning btn-sm edit-leave-btn" 
                                        data-leave-id="<?php echo htmlspecialchars($leave['leave_id']); ?>" 
                                        data-start-date="<?php echo htmlspecialchars($leave['start_date']); ?>" 
                                        data-end-date="<?php echo htmlspecialchars($leave['end_date']); ?>" 
                                        data-employee-id="<?php echo htmlspecialchars($leave['employee_id']); ?>" 
                                        data-reason="<?php echo htmlspecialchars($leave['reason']); ?>" 
                                        data-status="<?php echo htmlspecialchars($leave['status']); ?>">Sửa</button>
                                <button class="btn btn-danger btn-sm delete-leave-btn" 
                                        data-leave-id="<?php echo htmlspecialchars($leave['leave_id']); ?>">Xóa</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6">Không có lịch nghỉ phù hợp với tiêu chí tìm kiếm.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
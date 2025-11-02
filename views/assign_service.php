<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập và vai trò
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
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
        echo json_encode(['error' => 'Không tìm thấy chi nhánh cho người quản lý.', 'csrf_token' => '']);
        exit();
    } else {
        error_log("Quản lý không có chi nhánh: " . $_SESSION['username']);
        header("Location: " . BASE_URL . "/views/error.php");
        exit();
    }
}

require_once __DIR__ . '/../controllers/AssignServiceController.php';

// Xử lý yêu cầu AJAX (thêm, xóa, sửa hoặc tìm kiếm autocomplete)
$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'assignments' => []];
if ($isAjax) {
    $controller = new AssignServiceController($conn);
    $action = $_POST['action'] ?? '';

    if ($action === 'search_service') {
        $term = $_POST['term'] ?? '';
        $branch_id = $_POST['branch_id'] ?? ($_SESSION['role'] === 'manager' ? $_SESSION['branch_id'] : '');
        $services = $controller->searchServices($term, $branch_id);
        header('Content-Type: application/json');
        echo json_encode($services);
        exit();
    } elseif ($action === 'search_employee') {
        $term = $_POST['term'] ?? '';
        $branch_id = $_POST['branch_id'] ?? ($_SESSION['role'] === 'manager' ? $_SESSION['branch_id'] : '');
        $employees = $controller->searchEmployees($term, $branch_id);
        header('Content-Type: application/json');
        echo json_encode($employees);
        exit();
    } elseif ($action === 'filter_assignments') {
        $branch_id = $_POST['branch_id'] ?? ($_SESSION['role'] === 'manager' ? $_SESSION['branch_id'] : '');
        $assignments = $controller->filterAssignments($branch_id);
        header('Content-Type: application/json');
        echo json_encode($assignments);
        exit();
    } else {
        $data = $controller->handleRequest();
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit();
    }
}

// Lấy danh sách chi nhánh (chỉ cho admin)
$branches = [];
if ($_SESSION['role'] === 'admin' && $conn) {
    $sql_branches = "SELECT branch_id, name FROM branch";
    $result_branches = $conn->query($sql_branches);
    if ($result_branches) {
        while ($row = $result_branches->fetch_assoc()) {
            $branches[$row['branch_id']] = $row['name'];
        }
    }
}

// Lấy danh sách dịch vụ
$services = [];
if ($conn) {
    $sql_services = "SELECT service_id, name, branch_id FROM service WHERE status = 'active'";
    if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
        $sql_services .= " AND branch_id = ?";
        $stmt = $conn->prepare($sql_services);
        $stmt->bind_param("s", $_SESSION['branch_id']);
        $stmt->execute();
        $result_services = $stmt->get_result();
    } else {
        $result_services = $conn->query($sql_services);
    }
    if ($result_services) {
        while ($row = $result_services->fetch_assoc()) {
            $services[$row['service_id']] = $row;
        }
    }
}

// Lấy danh sách nhân viên
$employees = [];
if ($conn) {
    $sql_employees = "SELECT employee_id, first_name, last_name, branch_id FROM employee";
    if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
        $sql_employees .= " WHERE branch_id = ?";
        $stmt = $conn->prepare($sql_employees);
        $stmt->bind_param("s", $_SESSION['branch_id']);
        $stmt->execute();
        $result_employees = $stmt->get_result();
    } else {
        $result_employees = $conn->query($sql_employees);
    }
    if ($result_employees) {
        while ($row = $result_employees->fetch_assoc()) {
            $employees[$row['employee_id']] = $row;
        }
    }
}

// Lấy tất cả phân công để hiển thị ban đầu
$assignments = [];
if ($conn) {
    $sql_assignments = "SELECT ea.assignment_id, ea.service_id, ea.employee_id, s.name AS service_name, 
                       CONCAT(e.first_name, ' ', e.last_name) AS employee_name
                       FROM employee_assignment ea
                       JOIN service s ON ea.service_id = s.service_id
                       JOIN employee e ON ea.employee_id = e.employee_id";
    if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
        $sql_assignments .= " WHERE s.branch_id = ?";
        $stmt = $conn->prepare($sql_assignments);
        $stmt->bind_param("s", $_SESSION['branch_id']);
        $stmt->execute();
        $result_assignments = $stmt->get_result();
    } else {
        $result_assignments = $conn->query($sql_assignments);
    }
    if ($result_assignments) {
        while ($row = $result_assignments->fetch_assoc()) {
            $assignments[] = $row;
        }
    }
}

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Phân công Dịch vụ và Nhân viên';
ob_start();
?>

<!-- Thêm jQuery và jQuery UI -->
<link rel="stylesheet" href="https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>

<style>
    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        font-weight: 500;
    }

    #assignment-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }

    #assignment-table th, #assignment-table td {
        border: 1px solid #ddd;
        padding: 8px;
        text-align: left;
    }

    #assignment-table th {
        background-color: #f2f2f2;
    }

    #add-assignment-form {
        display: none;
        background-color: #f9f9f9;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 8px;
        margin-top: 20px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    #add-assignment-form.active {
        display: block;
    }

    .ui-autocomplete {
        max-height: 200px;
        overflow-y: auto;
        overflow-x: hidden;
        z-index: 1000 !important;
    }

    .action-section {
        margin-bottom: 15px;
    }

    .btn i {
        margin-right: 5px;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const addAssignmentBtn = document.getElementById('add-assignment-btn');
        const addAssignmentForm = document.getElementById('add-assignment-form');
        const branchFilter = document.getElementById('branch_filter');

        // Hiển thị/Ẩn form thêm phân công
        if (addAssignmentBtn) {
            addAssignmentBtn.addEventListener('click', function() {
                addAssignmentForm.classList.toggle('active');
                if (addAssignmentForm.classList.contains('active')) {
                    document.getElementById('assignment-action').value = 'add_assignment';
                    document.getElementById('assignment-id').value = '';
                    document.getElementById('service_name').value = '';
                    document.getElementById('service_id').value = '';
                    document.getElementById('employee_name').value = '';
                    document.getElementById('employee_id').value = '';
                    document.querySelector('#add-assignment-form h4').textContent = 'Thêm Phân công Mới';
                    document.querySelector('#add-assignment-form button[type="submit"]').innerHTML = '<i class="fas fa-save"></i> Thêm Phân công';
                }
            });
        }

        const cancelAddAssignmentBtn = document.getElementById('cancel-add-assignment-btn');
        if (cancelAddAssignmentBtn) {
            cancelAddAssignmentBtn.addEventListener('click', function() {
                addAssignmentForm.classList.remove('active');
            });
        }

        // Lọc phân công theo chi nhánh (chỉ cho admin)
        <?php if ($_SESSION['role'] === 'admin'): ?>
        if (branchFilter) {
            branchFilter.addEventListener('change', function() {
                const branchId = this.value;
                fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: 'action=filter_assignments&branch_id=' + encodeURIComponent(branchId) + '&csrf_token=' + encodeURIComponent('<?php echo htmlspecialchars($csrf_token); ?>')
                })
                .then(response => response.json())
                .then(data => {
                    const tbody = document.getElementById('assignment-body');
                    tbody.innerHTML = '';
                    if (data.length > 0) {
                        data.forEach(assignment => {
                            const tr = document.createElement('tr');
                            tr.innerHTML = `
                                <td>${assignment.assignment_id}</td>
                                <td>${assignment.service_name}</td>
                                <td>${assignment.employee_name}</td>
                                <td>
                                    <button class="btn btn-warning btn-sm edit-assignment-btn me-1" 
                                            data-assignment-id="${assignment.assignment_id}"
                                            data-service-id="${assignment.service_id}"
                                            data-service-name="${assignment.service_name}"
                                            data-employee-id="${assignment.employee_id}"
                                            data-employee-name="${assignment.employee_name}">
                                        <i class="fas fa-edit"></i> Sửa
                                    </button>
                                    <button class="btn btn-danger btn-sm delete-assignment-btn" 
                                            data-assignment-id="${assignment.assignment_id}">
                                        <i class="fas fa-trash"></i> Xóa
                                    </button>
                                </td>
                            `;
                            tbody.appendChild(tr);
                        });
                        attachActionButtons();
                    } else {
                        tbody.innerHTML = '<tr><td colspan="4">Không có phân công nào.</td></tr>';
                    }
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            });
        }
        <?php endif; ?>

        // Autocomplete cho dịch vụ
        $("#service_name").autocomplete({
            source: function(request, response) {
                const branchId = '<?php echo $_SESSION['role'] === 'manager' ? $_SESSION['branch_id'] : ''; ?>';
                $.ajax({
                    url: window.location.href,
                    type: 'POST',
                    data: {
                        action: 'search_service',
                        term: request.term,
                        branch_id: branchId || ($("#branch_filter").val() || ''),
                        csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
                    },
                    dataType: 'json',
                    success: function(data) {
                        response($.map(data, function(item) {
                            return {
                                label: item.label,
                                value: item.label,
                                id: item.id
                            };
                        }));
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                $("#service_id").val(ui.item.id);
                $("#employee_name").val('');
                $("#employee_id").val('');
            }
        });

        // Autocomplete cho nhân viên
        $("#employee_name").autocomplete({
            source: function(request, response) {
                const branchId = '<?php echo $_SESSION['role'] === 'manager' ? $_SESSION['branch_id'] : ''; ?>';
                $.ajax({
                    url: window.location.href,
                    type: 'POST',
                    data: {
                        action: 'search_employee',
                        term: request.term,
                        branch_id: branchId || ($("#branch_filter").val() || ''),
                        csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
                    },
                    dataType: 'json',
                    success: function(data) {
                        response($.map(data, function(item) {
                            return {
                                label: item.label,
                                value: item.label,
                                id: item.id
                            };
                        }));
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                $("#employee_id").val(ui.item.id);
            }
        });

        const addAssignmentFormSubmit = document.getElementById('add-assignment-form-submit');
        if (addAssignmentFormSubmit) {
            addAssignmentFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(addAssignmentFormSubmit);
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

        // Gắn sự kiện cho các nút Xóa và Sửa ban đầu
        attachActionButtons();

        function attachActionButtons() {
            // Xử lý xóa
            document.querySelectorAll('.delete-assignment-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const assignmentId = this.getAttribute('data-assignment-id');
                    deleteAssignment(assignmentId);
                });
            });

            // Xử lý sửa
            document.querySelectorAll('.edit-assignment-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const assignmentId = this.getAttribute('data-assignment-id');
                    const serviceId = this.getAttribute('data-service-id');
                    const serviceName = this.getAttribute('data-service-name');
                    const employeeId = this.getAttribute('data-employee-id');
                    const employeeName = this.getAttribute('data-employee-name');

                    // Hiển thị form chỉnh sửa
                    addAssignmentForm.classList.add('active');
                    document.getElementById('assignment-action').value = 'edit_assignment';
                    document.getElementById('assignment-id').value = assignmentId;
                    document.getElementById('service_id').value = serviceId;
                    document.getElementById('service_name').value = serviceName;
                    document.getElementById('employee_id').value = employeeId;
                    document.getElementById('employee_name').value = employeeName;
                    document.querySelector('#add-assignment-form h4').textContent = 'Chỉnh sửa Phân công';
                    document.querySelector('#add-assignment-form button[type="submit"]').innerHTML = '<i class="fas fa-save"></i> Lưu Thay đổi';
                });
            });
        }

        function deleteAssignment(assignmentId) {
            if (confirm('Bạn có chắc muốn xóa phân công này?')) {
                const formData = new FormData();
                formData.append('action', 'delete_assignment');
                formData.append('assignment_id', assignmentId);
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

<div class="container mt-4">
    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <h2><i class="fas fa-user-tag me-2"></i> Phân công Dịch vụ và Nhân viên</h2>

    <div class="mb-4">
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <div class="form-group mb-3">
                <label for="branch_filter">Chọn Chi nhánh:</label>
                <select class="form-control" id="branch_filter">
                    <option value="">-- Tất cả chi nhánh --</option>
                    <?php foreach ($branches as $branch_id => $branch_name): ?>
                        <option value="<?php echo htmlspecialchars($branch_id); ?>">
                            <?php echo htmlspecialchars($branch_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="action-section">
            <button class="btn btn-primary" id="add-assignment-btn"><i class="fas fa-plus"></i> Thêm Phân công</button>
        </div>
    </div>

    <div id="add-assignment-form">
        <h4>Thêm Phân công Mới</h4>
        <form id="add-assignment-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="assignment-action" value="add_assignment">
            <input type="hidden" name="assignment_id" id="assignment-id">
            <input type="hidden" name="service_id" id="service_id">
            <input type="hidden" name="employee_id" id="employee_id">

            <div class="form-group">
                <label for="service_name">Tên Dịch vụ:</label>
                <input type="text" class="form-control" id="service_name" name="service_name" placeholder="Nhập tên dịch vụ..." required>
            </div>

            <div class="form-group">
                <label for="employee_name">Tên Nhân viên:</label>
                <input type="text" class="form-control" id="employee_name" name="employee_name" placeholder="Nhập tên nhân viên..." required>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Phân công</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-assignment-btn"><i class="fas fa-times"></i> Hủy</button>
            </div>
        </form>
    </div>

    <div id="assignment-container">
        <table id="assignment-table">
            <thead>
                <tr>
                    <th>Mã Phân công</th>
                    <th>Dịch vụ</th>
                    <th>Nhân viên</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody id="assignment-body">
                <?php if (!empty($assignments)): ?>
                    <?php foreach ($assignments as $assignment): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($assignment['assignment_id']); ?></td>
                            <td><?php echo htmlspecialchars($assignment['service_name']); ?></td>
                            <td><?php echo htmlspecialchars($assignment['employee_name']); ?></td>
                            <td>
                                <button class="btn btn-warning btn-sm edit-assignment-btn me-1" 
                                        data-assignment-id="<?php echo htmlspecialchars($assignment['assignment_id']); ?>"
                                        data-service-id="<?php echo htmlspecialchars($assignment['service_id']); ?>"
                                        data-service-name="<?php echo htmlspecialchars($assignment['service_name']); ?>"
                                        data-employee-id="<?php echo htmlspecialchars($assignment['employee_id']); ?>"
                                        data-employee-name="<?php echo htmlspecialchars($assignment['employee_name']); ?>">
                                    <i class="fas fa-edit"></i> Sửa
                                </button>
                                <button class="btn btn-danger btn-sm delete-assignment-btn" 
                                        data-assignment-id="<?php echo htmlspecialchars($assignment['assignment_id']); ?>">
                                    <i class="fas fa-trash"></i> Xóa
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4">Không có phân công nào.</td>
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
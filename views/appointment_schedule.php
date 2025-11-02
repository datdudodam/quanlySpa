<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập và vai trò
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager', 'receptionist'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit;
    } else {
        error_log("Truy cập không được phép bởi: " . ($_SESSION['username'] ?? 'khách') . " với vai trò: " . ($_SESSION['role'] ?? 'không xác định'));
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit;
    }
}

// Kiểm tra branch_id cho manager và receptionist
if (in_array($_SESSION['role'], ['manager', 'receptionist']) && !isset($_SESSION['branch_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Không tìm thấy chi nhánh cho tài khoản.', 'csrf_token' => '']);
        exit;
    } else {
        error_log("Không có chi nhánh: " . $_SESSION['username']);
        header("Location: " . BASE_URL . "/views/error.php");
        exit;
    }
}

require_once __DIR__ . '/../controllers/AppointmentScheduleController.php';

// Xử lý yêu cầu AJAX
$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'schedules' => []];
if ($isAjax) {
    $controller = new AppointmentScheduleController($conn);
    $action = $_POST['action'] ?? '';

    if ($action === 'search_appointment') {
        $term = $_POST['term'] ?? '';
        $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
        $appointments = $controller->searchAppointments($term, $branch_id);
        header('Content-Type: application/json');
        echo json_encode($appointments);
        exit;
    } elseif ($action === 'search_employee') {
        $term = $_POST['term'] ?? '';
        $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
        $service_id = $_POST['service_id'] ?? null;
        $appointment_date = $_POST['appointment_date'] ?? null;
        $employees = $controller->searchEmployees($term, $branch_id, $service_id, $appointment_date);
        header('Content-Type: application/json');
        echo json_encode($employees);
        exit;
    } elseif ($action === 'filter_schedules') {
        $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
        $schedules = $controller->filterSchedules($branch_id);
        header('Content-Type: application/json');
        echo json_encode($schedules);
        exit;
    } else {
        $data = $controller->handleRequest();
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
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

// Lấy tất cả phân công để hiển thị ban đầu
$schedules = [];
if ($conn) {
    $sql_schedules = "SELECT s.appointment_id, a.appointment_id AS appointment_code, c.full_name AS customer_name, 
                             GROUP_CONCAT(CONCAT(e.first_name, ' ', e.last_name)) AS employee_names,
                             GROUP_CONCAT(s.employee_id) AS employee_ids
                      FROM appointment_services s
                      JOIN appointment a ON s.appointment_id = a.appointment_id
                      JOIN customer c ON a.customer_id = c.customer_id
                      JOIN employee e ON s.employee_id = e.employee_id";
    if (in_array($_SESSION['role'], ['manager', 'receptionist']) && isset($_SESSION['branch_id'])) {
        $sql_schedules .= " WHERE a.branch_id = ?";
        $sql_schedules .= " GROUP BY s.appointment_id";
        $stmt = $conn->prepare($sql_schedules);
        $stmt->bind_param("i", $_SESSION['branch_id']);
        $stmt->execute();
        $result_schedules = $stmt->get_result();
    } else {
        $sql_schedules .= " GROUP BY s.appointment_id";
        $result_schedules = $conn->query($sql_schedules);
    }
    if ($result_schedules) {
        while ($row = $result_schedules->fetch_assoc()) {
            $schedules[] = $row;
        }
    }
}

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Phân công Lịch Hẹn';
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

    #schedule-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }

    #schedule-table th, #schedule-table td {
        border: 1px solid #ddd;
        padding: 8px;
        text-align: left;
    }

    #schedule-table th {
        background-color: #f2f2f2;
    }

    #add-schedule-form {
        display: none;
        background-color: #f9f9f9;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 8px;
        margin-top: 20px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    #add-schedule-form.active {
        display: block;
    }

    .ui-autocomplete {
        max-height: 200px;
        overflow-y: auto;
        overflow-x: hidden;
        z-index: 1000 !important;
    }

    #employee_ids {
        height: 100px;
    }

    .action-section {
        margin-bottom: 15px;
    }

    .btn i {
        margin-right: 5px;
    }

    .alert {
        margin-top: 10px;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const addScheduleBtn = document.getElementById('add-schedule-btn');
        const addScheduleForm = document.getElementById('add-schedule-form');
        const branchFilter = document.getElementById('branch_filter');
        let currentAppointmentDate = '';

        // Hiển thị/Ẩn form thêm phân công
        if (addScheduleBtn) {
            addScheduleBtn.addEventListener('click', function() {
                addScheduleForm.classList.toggle('active');
                if (addScheduleForm.classList.contains('active')) {
                    document.getElementById('schedule-action').value = 'add_schedule';
                    document.getElementById('schedule-id').value = '';
                    document.getElementById('appointment_code').value = '';
                    document.getElementById('appointment_id').value = '';
                    document.getElementById('service_id').value = '';
                    document.getElementById('employee_ids').innerHTML = '';
                    document.querySelector('#add-schedule-form h4').textContent = 'Thêm Phân công Lịch Hẹn';
                    document.querySelector('#add-schedule-form button[type="submit"]').innerHTML = '<i class="fas fa-save"></i> Thêm Phân công';
                    document.getElementById('employee_ids').innerHTML = '<option value="">Chọn lịch hẹn trước để hiển thị nhân viên</option>';
                }
            });
        }

        const cancelAddScheduleBtn = document.getElementById('cancel-add-schedule-btn');
        if (cancelAddScheduleBtn) {
            cancelAddScheduleBtn.addEventListener('click', function() {
                addScheduleForm.classList.remove('active');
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
                    body: 'action=filter_schedules&branch_id=' + encodeURIComponent(branchId) + '&csrf_token=' + encodeURIComponent('<?php echo htmlspecialchars($csrf_token); ?>')
                })
                .then(response => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.json();
                })
                .then(data => {
                    const tbody = document.getElementById('schedule-body');
                    tbody.innerHTML = '';
                    if (data.schedules && data.schedules.length > 0) {
                        data.schedules.forEach(schedule => {
                            const tr = document.createElement('tr');
                            tr.innerHTML = `
                                <td>${schedule.schedule_id}</td>
                                <td>${schedule.appointment_code} - ${schedule.customer_name}</td>
                                <td>${schedule.employee_names}</td>
                                <td>
                                    <button class="btn btn-warning btn-sm edit-schedule-btn me-1" 
                                            data-schedule-id="${schedule.schedule_id}"
                                            data-appointment-id="${schedule.appointment_id}"
                                            data-appointment-code="${schedule.appointment_code + ' - ' + schedule.customer_name}"
                                            data-employee-ids="${schedule.employee_ids}">
                                        <i class="fas fa-edit"></i> Sửa
                                    </button>
                                    <?php if ($_SESSION['role'] !== 'receptionist'): ?>
                                    <button class="btn btn-danger btn-sm delete-schedule-btn" 
                                            data-schedule-id="${schedule.schedule_id}">
                                        <i class="fas fa-trash"></i> Xóa
                                    </button>
                                    <?php endif; ?>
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

        // Autocomplete cho lịch hẹn
        $("#appointment_code").autocomplete({
            source: function(request, response) {
                const branchId = '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>' || $("#branch_filter").val();
                $.ajax({
                    url: window.location.href,
                    type: 'POST',
                    data: {
                        action: 'search_appointment',
                        term: request.term,
                        branch_id: branchId,
                        csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
                    },
                    dataType: 'json',
                    success: function(data) {
                        response($.map(data, function(item) {
                            return {
                                label: item.label,
                                value: item.label,
                                id: item.id,
                                service_id: item.service_id,
                                service_name: item.service_name,
                                appointment_date: item.appointment_date
                            };
                        }));
                    },
                    error: function(xhr, status, error) {
                        alert('Lỗi khi tìm kiếm lịch hẹn: ' + error);
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                $("#appointment_id").val(ui.item.id);
                $("#service_id").val(ui.item.service_id);
                currentAppointmentDate = ui.item.appointment_date;
                $("#employee_ids").empty();
                const branchId = '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>' || $("#branch_filter").val();
                fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: 'action=search_employee&term=&branch_id=' + encodeURIComponent(branchId) + 
                          '&service_id=' + encodeURIComponent(ui.item.service_id) + 
                          '&appointment_date=' + encodeURIComponent(currentAppointmentDate) + 
                          '&csrf_token=' + encodeURIComponent('<?php echo htmlspecialchars($csrf_token); ?>')
                })
                .then(response => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.json();
                })
                .then(data => {
                    const employeeSelect = $("#employee_ids");
                    employeeSelect.empty();
                    if (data.length > 0) {
                        data.forEach(employee => {
                            employeeSelect.append(`<option value="${employee.id}">${employee.label}</option>`);
                        });
                    } else {
                        employeeSelect.append('<option value="">Không có nhân viên phù hợp vào ngày này</option>');
                        alert('Không có nhân viên nào đi làm vào ngày ' + currentAppointmentDate + ' cho dịch vụ này.');
                    }
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            }
        });

        const addScheduleFormSubmit = document.getElementById('add-schedule-form-submit');
        if (addScheduleFormSubmit) {
            addScheduleFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(document.getElementById('add-schedule-form-submit'));
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.json();
                })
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
            document.querySelectorAll('.delete-schedule-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const scheduleId = this.getAttribute('data-schedule-id');
                    deleteSchedule(scheduleId);
                });
            });

            // Xử lý sửa
            document.querySelectorAll('.edit-schedule-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const scheduleId = this.getAttribute('data-schedule-id');
                    const appointmentId = this.getAttribute('data-appointment-id');
                    const appointmentCode = this.getAttribute('data-appointment-code');
                    const employeeIds = this.getAttribute('data-employee-ids').split(',');

                    // Hiển thị form chỉnh sửa
                    addScheduleForm.classList.add('active');
                    document.getElementById('schedule-action').value = 'edit_schedule';
                    document.getElementById('schedule-id').value = scheduleId;
                    document.getElementById('appointment_id').value = appointmentId;
                    document.getElementById('appointment_code').value = appointmentCode;

                    // Lấy service_id và appointment_date từ appointment_id
                    const branchId = '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>' || $("#branch_filter").val();
                    fetch(window.location.href, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: 'action=search_appointment&term=' + encodeURIComponent(appointmentId) + '&branch_id=' + encodeURIComponent(branchId) + '&csrf_token=' + encodeURIComponent('<?php echo htmlspecialchars($csrf_token); ?>')
                    })
                    .then(response => {
                        if (!response.ok) throw new Error('Network response was not ok');
                        return response.json();
                    })
                    .then(data => {
                        if (data.length > 0) {
                            const item = data[0];
                            document.getElementById('service_id').value = item.service_id;
                            currentAppointmentDate = item.appointment_date;

                            // Lấy danh sách nhân viên phù hợp
                            fetch(window.location.href, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded',
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: 'action=search_employee&term=&branch_id=' + encodeURIComponent(branchId) + 
                                      '&service_id=' + encodeURIComponent(item.service_id) + 
                                      '&appointment_date=' + encodeURIComponent(currentAppointmentDate) + 
                                      '&csrf_token=' + encodeURIComponent('<?php echo htmlspecialchars($csrf_token); ?>')
                            })
                            .then(response => {
                                if (!response.ok) throw new Error('Network response was not ok');
                                return response.json();
                            })
                            .then(employees => {
                                const employeeSelect = $("#employee_ids");
                                employeeSelect.empty();
                                if (employees.length > 0) {
                                    employees.forEach(employee => {
                                        const selected = employeeIds.includes(employee.id.toString()) ? 'selected' : '';
                                        employeeSelect.append(`<option value="${employee.id}" ${selected}>${employee.label}</option>`);
                                    });
                                } else {
                                    employeeSelect.append('<option value="">Không có nhân viên phù hợp vào ngày này</option>');
                                    alert('Không có nhân viên nào đi làm vào ngày ' + currentAppointmentDate + ' cho dịch vụ này.');
                                }
                            })
                            .catch(error => alert('Đã xảy ra lỗi khi tải nhân viên: ' + error.message));
                        }
                    })
                    .catch(error => alert('Đã xảy ra lỗi khi tải dịch vụ: ' + error.message));

                    document.querySelector('#add-schedule-form h4').textContent = 'Chỉnh sửa Phân công';
                    document.querySelector('#add-schedule-form button[type="submit"]').innerHTML = '<i class="fas fa-save"></i> Lưu';
                });
            });
        }

        function deleteSchedule(scheduleId) {
            if (confirm('Bạn có chắc muốn xóa phân công này?')) {
                const formData = new FormData();
                formData.append('action', 'delete_schedule');
                formData.append('csrf_token', '<?php echo htmlspecialchars($csrf_token); ?>');
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.json();
                })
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

    <h2><i class="fas fa-calendar-alt me-2"></i> Phân công Lịch Hẹn</h2>

    <div class="mb-4">
        <div class="action-section">
            <button class="btn btn-primary" id="add-schedule-btn"><i class="fas fa-plus"></i> Thêm Phân công</button>
        </div>
    </div>

    <div id="add-schedule-form">
        <h4>Thêm Phân công Lịch Hẹn</h4>
        <form id="add-schedule-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="schedule-action" value="add_schedule">
            <input type="hidden" name="appointment_id" id="appointment_id">
            <input type="hidden" name="service_id" id="service_id">

            <div class="form-group">
                <label for="appointment_code">Mã Lịch Hẹn, Email hoặc Số Điện Thoại:</label>
                <input type="text" class="form-control" id="appointment_code" name="appointment_code" placeholder="Nhập mã lịch hẹn, email hoặc số điện thoại..." required>
            </div>

            <div class="form-group">
                <label for="employee_ids">Chọn Nhân viên (Giữ Ctrl để chọn nhiều):</label>
                <select class="form-control" id="employee_ids" name="employee_ids[]" multiple required>
                    <option value="">Chọn lịch hẹn trước để hiển thị nhân viên</option>
                </select>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Phân công</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-schedule-btn"><i class="fas fa-times"></i> Hủy</button>
            </div>
        </form>
    </div>

    <div id="schedule-container">
        <table id="schedule-table">
            <thead>
                <tr>
                    <th>Lịch hẹn</th>
                    <th>Nhân viên</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody id="schedule-body">
                <?php if (!empty($schedules)): ?>
                    <?php foreach ($schedules as $schedule): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($schedule['appointment_code'] . ' - ' . $schedule['customer_name']); ?></td>
                            <td><?php echo htmlspecialchars($schedule['employee_names']); ?></td>
                            <td>
                                <button class="btn btn-warning btn-sm edit-schedule-btn me-1" 
                                        data-appointment-id="<?php echo htmlspecialchars($schedule['appointment_id']); ?>"
                                        data-appointment-code="<?php echo htmlspecialchars($schedule['appointment_code'] . ' - ' . $schedule['customer_name']); ?>"
                                        data-employee-ids="<?php echo htmlspecialchars($schedule['employee_ids']); ?>">
                                    <i class="fas fa-edit"></i> Sửa
                                </button>
                                <?php if ($_SESSION['role'] !== 'receptionist'): ?>
                                <button class="btn btn-danger btn-sm delete-schedule-btn">
                                    <i class="fas fa-trash"></i> Xóa
                                </button>
                                <?php endif; ?>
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
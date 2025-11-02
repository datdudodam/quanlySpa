<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

require_once __DIR__ . '/../controllers/ShiftController.php';

$controller = new ShiftController($conn);
$data = $controller->handleRequest();

$csrf_token = addslashes($_SESSION['csrf_token']);
$role = $_SESSION['role'] ?? '';
$branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;
$employee = $data['employee'];
$current_date = date('Y-m-d'); // Ngày hiện tại: 2025-06-23

$title = 'Quản lý Ca làm';
ob_start();
?>

<div class="container mt-4">
    <input type="hidden" id="global-csrf-token" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <h2><i class="fas fa-clock me-2"></i> Quản lý Ca làm
        <?php if (isset($_SESSION['branch_name']) && $role !== 'admin'): ?>
            - Chi nhánh: <?php echo htmlspecialchars($_SESSION['branch_name']); ?>
        <?php endif; ?>
    </h2>

    <div class="header-actions">
        <button class="btn btn-primary" id="add-shift-btn"><i class="fas fa-plus"></i> Thêm Ca làm</button>
    </div>

    <!-- Form thêm ca làm -->
    <div id="add-shift-form" style="display: none;" class="card shadow-sm p-4">
        <h4 class="card-title">Thêm Ca làm mới</h4>
        <form action="" method="POST" id="add-shift-form-submit">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="add_shift">

            <div class="form-group">
                <label for="name" class="form-label">Tên ca:</label>
                <select class="form-control" id="name" name="name" required>
                    <option value="Ca sáng">Ca sáng</option>
                    <option value="Ca chiều">Ca chiều</option>
                    <option value="Ca tối">Ca tối</option>
                    <option value="Tùy chỉnh">Tùy chỉnh</option>
                </select>
            </div>
            <div class="form-group">
                <label for="date" class="form-label">Ngày:</label>
                <input type="date" class="form-control" id="date" name="date" value="<?php echo htmlspecialchars($current_date); ?>" required>
            </div>
            <div class="form-group">
                <label for="start_time" class="form-label">Thời gian bắt đầu:</label>
                <input type="time" class="form-control" id="start_time" name="start_time" value="07:00" required>
            </div>
            <div class="form-group">
                <label for="end_time" class="form-label">Thời gian kết thúc:</label>
                <input type="time" class="form-control" id="end_time" name="end_time" value="12:00" required>
            </div>
            <div class="form-group">
                <label for="employee_name" class="form-label">Tên nhân viên:</label>
                <input type="text" class="form-control" id="employee_name" name="employee_name" autocomplete="off">
                <input type="hidden" id="employee_id" name="employee_id">
                <div id="employee_suggestions" class="suggestions"></div>
            </div>
            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Ca làm</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-btn">Hủy</button>
            </div>
        </form>
    </div>

    <!-- Form lọc ca làm -->
    <div class="card shadow-sm p-4 mt-4">
        <form action="" method="POST" id="filter-shifts-form">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="filter_shifts_by_time">

            <div class="row">
                <div class="col-md-6 form-group">
                    <label for="filter_date" class="form-label">Chọn Ngày:</label>
                    <input type="date" class="form-control" id="filter_date" name="filter_date" value="<?php echo htmlspecialchars($current_date); ?>" required>
                </div>
                <div class="col-md-6 form-group">
                    <label for="filter_shift" class="form-label">Chọn Ca:</label>
                    <select class="form-control" id="filter_shift" name="filter_shift" required>
                        <option value="all" selected>Tất cả</option>
                        <option value="Ca sáng">Ca sáng</option>
                        <option value="Ca chiều">Ca chiều</option>
                        <option value="Ca tối">Ca tối</option>
                        <option value="Tùy chỉnh">Tùy chỉnh</option>
                    </select>
                </div>
            </div>
        </form>
    </div>

    <!-- Danh sách ca làm -->
    <h4 class="mt-4">Danh sách Ca làm</h4>
    <div id="shift-list-container">
        <table class="table table-bordered table-hover">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nhân viên</th>
                    <?php if ($role === 'admin'): ?>
                        <th>ID Chi nhánh</th>
                    <?php endif; ?>
                    <th>Tên ca</th>
                    <th>Ngày</th>
                    <th>Thời gian bắt đầu</th>
                    <th>Thời gian kết thúc</th>
                    <th>Ghi chú</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody id="shift-body">
                <!-- Dữ liệu sẽ được load bằng AJAX -->
            </tbody>
        </table>
    </div>
</div>

<style>
.suggestions {
    border: 1px solid #ccc;
    max-height: 150px;
    overflow-y: auto;
    position: absolute;
    background: white;
    z-index: 1000;
    width: calc(100% - 30px);
}
.suggestion-item {
    padding: 5px;
    cursor: pointer;
}
.suggestion-item:hover {
    background-color: #f0f0f0;
}
.form-group {
    position: relative;
}
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const addButton = document.getElementById('add-shift-btn');
    const cancelButton = document.getElementById('cancel-add-btn');
    const shiftName = document.getElementById('name');
    const startTime = document.getElementById('start_time');
    const endTime = document.getElementById('end_time');
    const employeeName = document.getElementById('employee_name');
    const employeeId = document.getElementById('employee_id');
    const suggestions = document.getElementById('employee_suggestions');
    const addShiftForm = document.getElementById('add-shift-form-submit');
    const filterShift = document.getElementById('filter_shift');
    const filterDate = document.getElementById('filter_date');

    console.log('DOM loaded, initializing event listeners...');

    // Hàm chuẩn hóa thời gian
    function normalizeTimeInput(input) {
        let value = input.value.trim();
        if (value) {
            if (/^\d:\d{2}$/.test(value)) {
                value = '0' + value;
            }
            if (/^(\d{2}:\d{2}):\d{2}$/.test(value)) {
                value = value.substring(0, 5);
            }
            input.value = value;
        }
    }

    // Hàm cập nhật token CSRF
    function updateCsrfToken(token) {
        if (token) {
            console.log('Updating CSRF token:', token);
            document.getElementById('global-csrf-token').value = token;
            document.querySelectorAll('input[name="csrf_token"]').forEach(input => {
                input.value = token;
            });
        }
    }

    // Hàm load danh sách ca làm
    function loadShifts(shift, date) {
        if (!shift || !date || !/^\d{4}-\d{2}-\d{2}$/.test(date)) {
            console.error('Invalid shift or date:', { shift, date });
            alert('Vui lòng chọn ca và ngày hợp lệ.');
            return;
        }

        const formData = new FormData();
        formData.append('csrf_token', document.getElementById('global-csrf-token').value);
        formData.append('action', 'filter_shifts_by_time');
        formData.append('filter_shift', shift);
        formData.append('filter_date', date);

        console.log('Loading shifts with data:', { shift, date });

        const shiftListDiv = document.getElementById('shift-list-container');
        const tbody = document.querySelector('#shift-body');
        if (!tbody) {
            console.error('Shift list tbody not found');
            shiftListDiv.innerHTML = '<p>Lỗi: Không tìm thấy bảng ca làm.</p>';
            return;
        }
        tbody.innerHTML = '<tr><td colspan="<?php echo $role === 'admin' ? 9 : 8; ?>">Đang tải...</td></tr>';

        fetch(window.location.href, {
            method: 'POST',
            body: formData,
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        })
        .then(response => {
            console.log('Filter response status:', response.status);
            if (!response.ok) throw new Error(`HTTP error! Status: ${response.status}`);
            return response.json();
        })
        .then(data => {
            console.log('Filter response data:', data);
            console.log('Shifts data:', data.shifts);
            console.log('New CSRF token:', data.csrf_token);
            updateCsrfToken(data.csrf_token);
            tbody.innerHTML = '';

            if (data.error) {
                console.error('Server error:', data.error);
                alert(data.error);
                if (data.error.includes("Token CSRF không hợp lệ")) {
                    alert('Phiên làm việc hết hạn. Đang tải lại trang...');
                    window.location.reload();
                }
                tbody.innerHTML = `<tr><td colspan="<?php echo $role === 'admin' ? 9 : 8; ?>">${data.error}</td></tr>`;
                return;
            }

            if (data.shifts && Array.isArray(data.shifts) && data.shifts.length > 0) {
                shiftListDiv.style.display = 'block';
                data.shifts.forEach(shift => {
                    const row = document.createElement('tr');
                    row.innerHTML = `
                        <td>${shift.shift_id}</td>
                        <td>${shift.employee_name || 'Chưa gán'}</td>
                        ${<?php echo $role === 'admin' ? '`<td>${shift.branch_id}</td>`' : '""'; ?>}
                        <td>${shift.name}</td>
                        <td>${shift.date}</td>
                        <td>${shift.start_time}</td>
                        <td>${shift.end_time}</td>
                        <td>${shift.note || ''}</td>
                        <td>
                            <a href="<?php echo BASE_URL; ?>/views/edit_shift.php?shift_id=${shift.shift_id}" class="btn btn-warning btn-sm mt-1"><i class="fas fa-edit"></i> Sửa</a>
                            <form action="" method="POST" style="display: inline;" class="delete-form" data-shift-id="${shift.shift_id}">
                                <input type="hidden" name="csrf_token" value="${data.csrf_token || document.getElementById('global-csrf-token').value}">
                                <input type="hidden" name="action" value="delete_shift">
                                <input type="hidden" name="shift_id" value="${shift.shift_id}">
                                <button type="button" class="btn btn-danger btn-sm mt-1 delete-btn"><i class="fas fa-trash"></i> Xóa</button>
                            </form>
                        </td>
                    `;
                    tbody.appendChild(row);

                    row.querySelector('.delete-btn').addEventListener('click', function(e) {
                        const form = this.closest('.delete-form');
                        if (confirm('Bạn có chắc muốn xóa ca làm này?')) {
                            console.log('Delete form submitted');
                            const formData = new FormData(form);
                            fetch(window.location.href, {
                                method: 'POST',
                                body: formData,
                                headers: {'X-Requested-With': 'XMLHttpRequest'}
                            })
                            .then(response => response.json())
                            .then(data => {
                                console.log('Delete response:', data);
                                if (data.message) alert(data.message);
                                if (data.error) alert(data.error);
                                updateCsrfToken(data.csrf_token);
                                loadShifts(filterShift.value, filterDate.value);
                            })
                            .catch(error => {
                                console.error('Delete AJAX error:', error);
                                alert('Lỗi khi xóa ca làm: ' + error.message);
                            });
                        }
                    });
                });
            } else {
                console.log('No shifts or invalid shifts data:', data.shifts);
                tbody.innerHTML = `<tr><td colspan="<?php echo $role === 'admin' ? 9 : 8; ?>">Không có ca làm nào để hiển thị.</td></tr>`;
            }
        })
        .catch(error => {
            console.error('Filter AJAX error:', error);
            tbody.innerHTML = `<tr><td colspan="<?php echo $role === 'admin' ? 9 : 8; ?>">Lỗi khi tải danh sách ca làm: ${error.message}</td></tr>`;
        });
    }

    // Load danh sách ca làm hôm nay khi trang tải
    console.log('Initial loadShifts called with shift: all, date: <?php echo $current_date; ?>');
    loadShifts('all', '<?php echo $current_date; ?>');

    // Sự kiện change cho filter_shift
    if (filterShift) {
        filterShift.addEventListener('change', function() {
            const shift = this.value;
            const date = filterDate.value;
            console.log('Filter shift changed:', { shift, date });
            if (shift && date) {
                loadShifts(shift, date);
            } else {
                alert('Vui lòng chọn ca và ngày.');
            }
        });
    }

    // Sự kiện change cho filter_date
    if (filterDate) {
        filterDate.addEventListener('change', function() {
            const date = this.value;
            const shift = filterShift.value;
            console.log('Filter date changed:', { shift, date });
            if (shift && date) {
                loadShifts(shift, date);
            } else {
                alert('Vui lòng chọn ca và ngày.');
            }
        });
    }

    // Sự kiện thêm ca làm
    if (addButton) {
        addButton.addEventListener('click', function() {
            document.getElementById('add-shift-form').style.display = 'block';
            if (shiftName) shiftName.dispatchEvent(new Event('change'));
        });
    }
    if (cancelButton) {
        cancelButton.addEventListener('click', function() {
            document.getElementById('add-shift-form').style.display = 'none';
        });
    }

    if (shiftName) {
        shiftName.addEventListener('change', function() {
            if (this.value === 'Ca sáng') {
                startTime.value = '07:00';
                endTime.value = '12:00';
            } else if (this.value === 'Ca chiều') {
                startTime.value = '12:00';
                endTime.value = '17:00';
            } else if (this.value === 'Ca tối') {
                startTime.value = '17:00';
                endTime.value = '22:00';
            } else {
                startTime.value = '';
                endTime.value = '';
            }
        });
    }

    if (employeeName) {
        employeeName.addEventListener('input', function() {
            const query = this.value.toLowerCase();
            suggestions.innerHTML = '';
            suggestions.style.display = 'none';
            if (query.length < 1) return;

            const employee = <?php echo json_encode($employee); ?>;
            console.log('Employee data:', employee);

            if (!Array.isArray(employee)) {
                console.error('Employee data is not an array');
                suggestions.innerHTML = '<div class="suggestion-item">Không có dữ liệu nhân viên</div>';
                suggestions.style.display = 'block';
                return;
            }

            const filtered = employee.filter(emp => {
                if (!emp.name) return false;
                return emp.name.toLowerCase().includes(query);
            });

            if (filtered.length > 0) {
                suggestions.style.display = 'block';
                filtered.forEach(emp => {
                    const div = document.createElement('div');
                    div.textContent = emp.name;
                    div.className = 'suggestion-item';
                    div.dataset.id = emp.employee_id;
                    div.onclick = function() {
                        employeeName.value = this.textContent;
                        employeeId.value = this.dataset.id;
                        suggestions.innerHTML = '';
                        suggestions.style.display = 'none';
                    };
                    suggestions.appendChild(div);
                });
            }
        });
    }

    if (addShiftForm) {
        addShiftForm.addEventListener('submit', function(e) {
            e.preventDefault();
            console.log('Add shift form submitted');
            normalizeTimeInput(startTime);
            normalizeTimeInput(endTime);
            const formData = new FormData(this);
            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            })
            .then(response => response.json())
            .then(data => {
                console.log('Add shift response:', data);
                if (data.message) alert(data.message);
                if (data.error) alert(data.error);
                updateCsrfToken(data.csrf_token);
                if (data.message) {
                    document.getElementById('add-shift-form').style.display = 'none';
                    loadShifts('all', '<?php echo $current_date; ?>');
                }
            })
            .catch(error => {
                console.error('Add shift AJAX error:', error);
                alert('Lỗi khi thêm ca làm: ' + error.message);
            });
        });
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
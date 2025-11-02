<?php
require_once __DIR__ . '/../config/config.php';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

require_once __DIR__ . '/../controllers/ShiftController.php';

$controller = new ShiftController($conn);
$shift_id = isset($_GET['shift_id']) ? (int)$_GET['shift_id'] : 0;
$shift = $controller->getShift($shift_id);

if (!$shift) {
    header("Location: " . BASE_URL . "/views/shift_management.php?error=" . urlencode("Không tìm thấy ca làm."));
    exit();
}

if ($_SESSION['role'] === 'manager' && $shift['branch_id'] !== $_SESSION['branch_id']) {
    header("Location: " . BASE_URL . "/views/shift_management.php?error=" . urlencode("Bạn chỉ có thể chỉnh sửa ca làm thuộc chi nhánh của mình."));
    exit();
}

$role = $_SESSION['role'];
$branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;
$employee = $controller->getEmployees($role === 'manager' ? $branch_id : null);

$data = ['message' => '', 'error' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_shift') {
    $data = $controller->handleRequest();
}

$title = 'Chỉnh sửa Ca làm';
ob_start();
?>

<div class="container mt-4">
    <h2><i class="fas fa-edit me-2"></i> Chỉnh sửa Ca làm</h2>

    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <div class="card shadow-sm p-4">
        <form id="edit-shift-form" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="update_shift">
            <input type="hidden" name="shift_id" value="<?php echo htmlspecialchars($shift['shift_id']); ?>">

            <div class="form-group">
                <label for="name" class="form-label">Tên ca:</label>
                <select class="form-control" id="name" name="name" required>
                    <option value="Ca sáng" <?php echo $shift['name'] === 'Ca sáng' ? 'selected' : ''; ?>>Ca sáng</option>
                    <option value="Ca chiều" <?php echo $shift['name'] === 'Ca chiều' ? 'selected' : ''; ?>>Ca chiều</option>
                    <option value="Ca tối" <?php echo $shift['name'] === 'Ca tối' ? 'selected' : ''; ?>>Ca tối</option>
                    <option value="Tùy chỉnh" <?php echo $shift['name'] === 'Tùy chỉnh' ? 'selected' : ''; ?>>Tùy chỉnh</option>
                </select>
            </div>
            <div class="form-group">
                <label for="date" class="form-label">Ngày:</label>
                <input type="date" class="form-control" id="date" name="date" value="<?php echo htmlspecialchars($shift['date']); ?>" required>
            </div>
            <div class="form-group">
                <label for="start_time" class="form-label">Thời gian bắt đầu:</label>
                <input type="time" class="form-control" id="start_time" name="start_time" value="<?php echo htmlspecialchars($shift['start_time']); ?>" required>
            </div>
            <div class="form-group">
                <label for="end_time" class="form-label">Thời gian kết thúc:</label>
                <input type="time" class="form-control" id="end_time" name="end_time" value="<?php echo htmlspecialchars($shift['end_time']); ?>" required>
            </div>
            <div class="form-group">
                <label for="employee_name" class="form-label">Tên nhân viên:</label>
                <input type="text" class="form-control" id="employee_name" name="employee_name" value="<?php echo htmlspecialchars($shift['employee_name'] ?? ''); ?>" autocomplete="off">
                <input type="hidden" id="employee_id" name="employee_id" value="<?php echo htmlspecialchars($shift['employee_id'] ?? ''); ?>">
                <div id="employee_suggestions" class="suggestions"></div>
            </div>
            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Cập nhật</button>
                <a href="<?php echo BASE_URL; ?>/views/shift_management.php" class="btn btn-secondary">Quay lại</a>
            </div>
        </form>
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
}
.suggestion-item {
    padding: 5px;
    cursor: pointer;
}
.suggestion-item:hover {
    background-color: #f0f0f0;
}
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const shiftName = document.getElementById('name');
    const startTime = document.getElementById('start_time');
    const endTime = document.getElementById('end_time');
    const employeeName = document.getElementById('employee_name');
    const employeeId = document.getElementById('employee_id');
    const suggestions = document.getElementById('employee_suggestions');
    const form = document.getElementById('edit-shift-form');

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
                startTime.value = startTime.value || '';
                endTime.value = endTime.value || '';
            }
        });
    }

    if (employeeName) {
        employeeName.addEventListener('input', function() {
            const query = this.value.toLowerCase();
            suggestions.innerHTML = '';
            if (query.length < 1) return;

            const employee = <?php echo json_encode($employee); ?>;
            const filtered = employee.filter(emp => emp.name.toLowerCase().includes(query));
            filtered.forEach(emp => {
                const div = document.createElement('div');
                div.textContent = emp.name;
                div.className = 'suggestion-item';
                div.dataset.id = emp.employee_id;
                div.onclick = function() {
                    employeeName.value = this.textContent;
                    employeeId.value = this.dataset.id;
                    suggestions.innerHTML = '';
                };
                suggestions.appendChild(div);
            });
        });
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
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
                if (data.message) alert(data.message);
                if (data.error) alert(data.error);
                if (data.message === "Cập nhật ca làm thành công.") {
                    window.location.href = '<?php echo BASE_URL; ?>/views/shift_management.php';
                }
            })
            .catch(error => {
                console.error('Lỗi AJAX:', error);
            });
        });
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
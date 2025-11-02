<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra đăng nhập và quyền admin
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: " . BASE_URL . "/views/login_view.php");
    exit();
}

$title = 'Quản lý Phân Quyền';
ob_start();

// Lấy danh sách chi nhánh
$branches = [];
$result = $conn->query("SELECT branch_id, name FROM branch ORDER BY name");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $branches[] = $row;
    }
    $result->free();
}

// Các công việc có thể phân công, phân loại theo vai trò
$available_tasks = [
    'receptionist' => [
        'dashboard' => 'Trang chủ',
        'manage_customers' => 'Quản lý khách hàng',
        'manage_booking' => 'Quản lý đặt lịch',
        'feedback' => 'Quản lý phản hồi khách hàng',
        'treatment' => 'Quản lý liệu trình',
    ],
    'manager' => [
        'dashboard' => 'Trang chủ',
        'manage_customers' => 'Quản lý khách hàng',
        'manage_services' => 'Quản lý dịch vụ',
        'manage_packages' => 'Quản lý gói dịch vụ',
        'manage_employees' => 'Quản lý nhân viên',
        'manage_schedule' => 'Quản lý ca làm, lịch nghỉ, chấm công',
        'assign_services' => 'Phân công dịch vụ & lịch hẹn',
        'manage_booking' => 'Quản lý đặt lịch',
        'manage_inventory' => 'Quản lý kho (duyệt xuất)',
        'feedback' => 'Quản lý phản hồi khách hàng (của chi nhánh)',
        'report' => 'Báo cáo & thống kê (chi nhánh)',
        'treatment' => 'Quản lý liệu trình (khách của chi nhánh)',
    ],
    'storekeeper' => [
        'dashboard' => 'Trang chủ',
        'manage_inventory' => 'Quản lý kho',
        'report' => 'Báo cáo & thống kê (kho)',
    ],
];

// Hàm gửi email
function sendRegistrationEmail($email, $username, $role, $branch_name, $password) {
    $to = $email;
    $subject = "Đăng ký tài khoản thành công";
    $message = "Chào " . $username . ",\n\nTài khoản của bạn đã được đăng ký thành công.\n\nThông tin tài khoản:\n- Tên đăng nhập: " . $username . "\n- Mật khẩu: " . $password . "\n- Vai trò: " . $role . "\n- Chi nhánh: " . $branch_name . "\n\nVui lòng không chia sẻ thông tin này với người khác.\nTrân trọng,\nĐội ngũ quản lý";
    $headers = "From: no-reply@quanlyspa.com";
    return mail($to, $subject, $message, $headers);
}

// Xử lý thêm/sửa người dùng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? trim($_POST['password']) : '';
    $role = isset($_POST['role']) ? trim($_POST['role']) : 'receptionist';
    $branch_id = isset($_POST['branch_id']) && $_POST['branch_id'] !== '' ? (int)$_POST['branch_id'] : null;
    $tasks = isset($_POST['tasks']) && is_array($_POST['tasks']) ? json_encode($_POST['tasks']) : json_encode([]);
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

    // Lấy tên chi nhánh
    $branch_name = '';
    if ($branch_id) {
        $branch_result = $conn->query("SELECT name FROM branch WHERE branch_id = " . $conn->real_escape_string($branch_id));
        if ($branch_result && $branch_row = $branch_result->fetch_assoc()) {
            $branch_name = $branch_row['name'];
        }
        $branch_result->free();
    } else {
        $branch_name = 'Tất cả chi nhánh'; // Trường hợp admin, nhưng không hiển thị trong form
    }

    // Kiểm tra bắt buộc
    if ($role !== 'admin' && !$branch_id) {
        $message = "Vui lòng chọn chi nhánh cho vai trò này.";
    } elseif (empty($username) || empty($email) || empty($password)) {
        $message = "Vui lòng nhập đầy đủ tên đăng nhập, email và mật khẩu.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Email không hợp lệ!";
    } else {
        // Kiểm tra xem username đã tồn tại chưa (trừ chính nó nếu đang sửa)
        $checkSql = "SELECT username FROM admin WHERE username = ? AND id != ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("si", $username, $user_id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        if ($checkResult->num_rows > 0) {
            $message = "Tên đăng nhập đã tồn tại!";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT); // Luôn tạo mật khẩu mới
            if ($user_id > 0) {
                // Cập nhật người dùng
                $stmt = $conn->prepare("UPDATE admin SET username = ?, role = ?, branch_id = ?, tasks = ?, email = ?, password_hash = ? WHERE id = ?");
                $stmt->bind_param("ssissii", $username, $role, $branch_id, $tasks, $email, $hashed_password, $user_id);
            } else {
                // Thêm mới người dùng
                $stmt = $conn->prepare("INSERT INTO admin (username, password_hash, role, branch_id, tasks, email) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("sssiss", $username, $hashed_password, $role, $branch_id, $tasks, $email);
            }
            if ($stmt->execute()) {
                $message = "Thao tác thành công!";
                if ($user_id == 0 && !empty($email)) {
                    sendRegistrationEmail($email, $username, ($role === 'receptionist' ? 'Lễ tân' : ($role === 'manager' ? 'Quản lý' : 'Thủ kho')), $branch_name, $password);
                }
            } else {
                $message = "Thao tác thất bại: " . $conn->error;
            }
            $stmt->close();
        }
        $checkStmt->close();
    }
}

// Xử lý xóa người dùng
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    if ($user_id > 0) {
        $checkRoleStmt = $conn->prepare("SELECT role FROM admin WHERE id = ?");
        $checkRoleStmt->bind_param("i", $user_id);
        $checkRoleStmt->execute();
        $checkResult = $checkRoleStmt->get_result();
        $roleToDelete = $checkResult->fetch_assoc()['role'];
        $checkRoleStmt->close();

        if ($roleToDelete === 'admin') {
            echo json_encode(['error' => 'Không thể xóa tài khoản Admin!']);
        } else {
            $stmt = $conn->prepare("DELETE FROM admin WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            if ($stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['error' => 'Xóa thất bại: ' . $conn->error]);
            }
            $stmt->close();
        }
    } else {
        echo json_encode(['error' => 'ID người dùng không hợp lệ']);
    }
    exit();
}

// Lấy danh sách người dùng
$users = [];
$result = $conn->query("SELECT u.id, u.username, u.role, u.branch_id, u.tasks, u.email, u.password_hash, b.name AS branch_name FROM admin u LEFT JOIN branch b ON u.branch_id = b.branch_id ORDER BY u.role, u.username");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $row['tasks'] = json_decode($row['tasks'], true) ?: [];
        $users[] = $row;
    }
    $result->free();
}

// Tạo danh sách công việc dưới dạng JSON để JavaScript sử dụng
$tasks_json = json_encode($available_tasks);
?>

<div class="container mt-4">
    <h2><i class="fas fa-users-cog"></i> Quản lý Phân Quyền</h2>

    <?php if (isset($message)): ?>
        <div class="alert alert-<?php echo strpos($message, 'thành công') !== false ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Nút Thêm và Form -->
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Quản lý Người Dùng</span>
            <button type="button" class="btn btn-primary" id="add-user-btn">Thêm</button>
        </div>
        <div class="card-body">
            <form method="POST" action="" id="user-form" style="display: none;">
                <input type="hidden" name="user_id" id="user_id">
                <div class="mb-3">
                    <label for="branch_id" class="form-label">Chi nhánh</label>
                    <select class="form-select" id="branch_id" name="branch_id" required>
                        <option value="">-- Chọn chi nhánh --</option>
                        <?php foreach ($branches as $branch): ?>
                            <option value="<?php echo $branch['branch_id']; ?>"><?php echo htmlspecialchars($branch['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="role" class="form-label">Vai trò</label>
                    <select class="form-select" id="role" name="role" required>
                        <option value="receptionist">Lễ tân</option>
                        <option value="manager">Quản lý</option>
                        <option value="storekeeper">Thủ kho</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="username" class="form-label">Tên đăng nhập</label>
                    <input type="text" class="form-control" id="username" name="username" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Mật khẩu</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" required>
                        <span class="input-group-text" id="toggle-password" style="cursor: pointer;">
                            <i class="fas fa-eye" id="password-icon"></i>
                        </span>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Phân công công việc</label>
                    <button type="button" class="btn btn-sm btn-outline-primary ms-2" id="select-all-tasks">Chọn tất cả</button>
                    <div id="tasks-container">
                        <!-- Danh sách công việc sẽ được tạo động bằng JavaScript -->
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" name="action" value="save">Lưu</button>
                <button type="button" class="btn btn-secondary" id="cancel-edit">Hủy</button>
            </form>
        </div>
    </div>

    <!-- Danh sách người dùng -->
    <div class="card">
        <div class="card-header">Danh sách Người Dùng</div>
        <div class="card-body">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Tên đăng nhập</th>
                        <th>Vai trò</th>
                        <th>Chi nhánh</th>
                        <th>Email</th>
                        <th>Công việc</th>
                        <th>Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td><?php echo htmlspecialchars($user['role'] === 'receptionist' ? 'Lễ tân' : ($user['role'] === 'manager' ? 'Quản lý' : ($user['role'] === 'storekeeper' ? 'Thủ kho' : 'Quản trị'))); ?></td>
                            <td><?php echo htmlspecialchars($user['branch_name'] ?: 'Quản trị spa'); ?></td>
                            <td><?php echo htmlspecialchars($user['email'] ?: 'Chưa có email'); ?></td>
                            <td>
                                <?php
                                $task_labels = [];
                                $role_tasks = $available_tasks[$user['role']] ?? [];
                                foreach ($user['tasks'] as $task) {
                                    if (isset($role_tasks[$task])) {
                                        $task_labels[] = $role_tasks[$task];
                                    }
                                }
                                echo htmlspecialchars(implode(', ', $task_labels)) ?: 'Toàn quyền';
                                ?>
                            </td>
                            <td>
                                <button class="btn btn-warning btn-sm edit-btn"
                                        data-id="<?php echo $user['id']; ?>"
                                        data-username="<?php echo htmlspecialchars($user['username']); ?>"
                                        data-role="<?php echo $user['role']; ?>"
                                        data-branch="<?php echo $user['branch_id'] ?: ''; ?>"
                                        data-email="<?php echo htmlspecialchars($user['email'] ?: ''); ?>"
                                        data-tasks='<?php echo htmlspecialchars(json_encode($user['tasks'])); ?>'>Sửa</button>
                                <button class="btn btn-danger btn-sm delete-btn" data-id="<?php echo $user['id']; ?>">Xóa</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const addUserBtn = document.getElementById('add-user-btn');
    const form = document.getElementById('user-form');
    const userIdInput = document.getElementById('user_id');
    const usernameInput = document.getElementById('username');
    const passwordInput = document.getElementById('password');
    const roleSelect = document.getElementById('role');
    const branchSelect = document.getElementById('branch_id');
    const emailInput = document.getElementById('email');
    const cancelEditBtn = document.getElementById('cancel-edit');
    const tasksContainer = document.getElementById('tasks-container');
    const selectAllTasksBtn = document.getElementById('select-all-tasks');
    const togglePassword = document.getElementById('toggle-password');
    const passwordIcon = document.getElementById('password-icon');

    // Danh sách công việc theo vai trò
    const availableTasks = <?php echo $tasks_json; ?>;

    // Hàm cập nhật danh sách công việc dựa trên vai trò
    function updateTasks(role) {
        tasksContainer.innerHTML = '';
        const tasks = availableTasks[role] || {};
        for (const [taskKey, taskName] of Object.entries(tasks)) {
            const div = document.createElement('div');
            div.className = 'form-check form-check-inline';
            div.innerHTML = `
                <input class="form-check-input" type="checkbox" name="tasks[]" id="task_${taskKey}" value="${taskKey}">
                <label class="form-check-label" for="task_${taskKey}">${taskName}</label>
            `;
            tasksContainer.appendChild(div);
        }
    }

    // Cập nhật danh sách công việc khi thay đổi vai trò
    roleSelect.addEventListener('change', function() {
        updateTasks(this.value);
    });

    // Xử lý nút "Chọn tất cả"
    selectAllTasksBtn.addEventListener('click', function() {
        const taskCheckboxes = tasksContainer.querySelectorAll('input[name="tasks[]"]');
        taskCheckboxes.forEach(checkbox => {
            checkbox.checked = true;
        });
    });

    // Xử lý bật/tắt hiển thị mật khẩu
    togglePassword.addEventListener('click', function() {
        const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        passwordInput.setAttribute('type', type);
        passwordIcon.classList.toggle('fa-eye');
        passwordIcon.classList.toggle('fa-eye-slash');
    });

    // Hiển thị form khi nhấn Thêm
    addUserBtn.addEventListener('click', function() {
        form.style.display = 'block';
        userIdInput.value = '';
        usernameInput.value = '';
        passwordInput.value = '';
        roleSelect.value = 'receptionist';
        branchSelect.value = '';
        emailInput.value = '';
        updateTasks('receptionist');
    });

    // Xử lý nút Sửa
    document.querySelectorAll('.edit-btn').forEach(button => {
        button.addEventListener('click', function() {
            form.style.display = 'block';
            const id = this.getAttribute('data-id');
            const username = this.getAttribute('data-username');
            const role = this.getAttribute('data-role');
            const branch = this.getAttribute('data-branch');
            const email = this.getAttribute('data-email');
            const tasks = JSON.parse(this.getAttribute('data-tasks') || '[]');

            userIdInput.value = id;
            usernameInput.value = username;
            roleSelect.value = role;
            branchSelect.value = branch;
            emailInput.value = email;
            passwordInput.value = ''; // Yêu cầu nhập mật khẩu mới

            // Cập nhật danh sách công việc và trạng thái checkbox
            updateTasks(role);
            const taskCheckboxes = tasksContainer.querySelectorAll('input[name="tasks[]"]');
            taskCheckboxes.forEach(checkbox => {
                checkbox.checked = tasks.includes(checkbox.value);
            });
        });
    });

    // Xử lý nút Hủy
    cancelEditBtn.addEventListener('click', function() {
        form.style.display = 'none';
        userIdInput.value = '';
        usernameInput.value = '';
        passwordInput.value = '';
        roleSelect.value = 'receptionist';
        branchSelect.value = '';
        emailInput.value = '';
        updateTasks('receptionist');
    });

    // Xử lý xóa
    document.querySelectorAll('.delete-btn').forEach(button => {
        button.addEventListener('click', function() {
            if (confirm('Bạn có chắc muốn xóa người dùng này?')) {
                const id = this.getAttribute('data-id');
                fetch(window.location.href, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=delete&user_id=${id}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert(data.error);
                    }
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            }
        });
    });

    // Khởi tạo danh sách công việc mặc định
    updateTasks('receptionist');
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
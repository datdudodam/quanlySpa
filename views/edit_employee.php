<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit();
    }
}

// Khởi tạo token CSRF nếu chưa có
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../controllers/EmployeeController.php';

$controller = new EmployeeController($conn);
$employee_id = isset($_GET['employee_id']) ? (int)$_GET['employee_id'] : 0;
$employee = $controller->getEmployee($employee_id);

if (!$employee) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Không tìm thấy nhân viên.', 'csrf_token' => $_SESSION['csrf_token']]);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/employee_management.php?error=" . urlencode("Không tìm thấy nhân viên."));
        exit();
    }
}

// Kiểm tra quyền của quản lý
if ($_SESSION['role'] === 'manager' && $employee['branch_id'] !== $_SESSION['branch_id']) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn chỉ có thể chỉnh sửa nhân viên thuộc chi nhánh của mình.', 'csrf_token' => $_SESSION['csrf_token']]);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/employee_management.php?error=" . urlencode("Bạn chỉ có thể chỉnh sửa nhân viên thuộc chi nhánh của mình."));
        exit();
    }
}

// Xử lý yêu cầu cập nhật nếu có
$data = ['message' => '', 'error' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_employee') {
    $data = $controller->handleRequest();
}

// Lấy danh sách chi nhánh từ cơ sở dữ liệu
$branches = [];
if ($conn) {
    $result = $conn->query("SELECT branch_id FROM branch");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $branches[] = $row['branch_id'];
        }
    }
}

$title = 'Chỉnh sửa Nhân viên';
ob_start();
?>

<style>
.form-section {
    border-bottom: 1px solid #dee2e6;
    padding-bottom: 15px;
    margin-bottom: 20px;
}

.form-section h5 {
    color: #007bff;
    margin-bottom: 15px;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    font-weight: 500;
}

#image-preview {
    max-width: 100%;
    max-height: 200px;
    margin-top: 10px;
}

.current-image {
    max-width: 100%;
    max-height: 200px;
    margin-top: 10px;
}
</style>

<div class="container mt-4">
    <h2><i class="fas fa-user-edit me-2"></i> Chỉnh sửa Nhân viên</h2>

    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <div class="card shadow-sm p-4">
        <form id="edit-employee-form" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="update_employee">
            <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($employee['employee_id']); ?>">
            <input type="hidden" name="current_image" value="<?php echo htmlspecialchars($employee['image'] ?? ''); ?>">

            <!-- Thông tin cá nhân -->
            <div class="form-section">
                <h5>Thông tin cá nhân</h5>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="first_name" class="form-label">Họ:</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo htmlspecialchars($employee['first_name']); ?>" required>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="last_name" class="form-label">Tên:</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo htmlspecialchars($employee['last_name']); ?>" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="email" class="form-label">Email:</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($employee['email'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="phone" class="form-label">Số điện thoại:</label>
                        <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($employee['phone'] ?? ''); ?>">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="birth_date" class="form-label">Ngày sinh:</label>
                        <input type="date" class="form-control" id="birth_date" name="birth_date" value="<?php echo htmlspecialchars($employee['birth_date'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="address" class="form-label">Địa chỉ:</label>
                        <textarea class="form-control" id="address" name="address"><?php echo htmlspecialchars($employee['address'] ?? ''); ?></textarea>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="image" class="form-label">Ảnh nhân viên:</label>
                        <?php if (!empty($employee['image'])): ?>
                            <div>
                                <img src="<?php echo htmlspecialchars(BASE_URL . $employee['image']); ?>" alt="Ảnh hiện tại" class="current-image">
                            </div>
                        <?php endif; ?>
                        <input type="file" class="form-control mt-2" id="image" name="image" accept="image/*" onchange="previewImage(this)">
                        <img id="image-preview" src="#" alt="Ảnh xem trước" style="display: none;">
                    </div>
                </div>
            </div>

            <!-- Thông tin công việc -->
            <div class="form-section">
                <h5>Thông tin công việc</h5>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="branch_id" class="form-label">ID Chi nhánh:</label>
                        <select class="form-control" id="branch_id" name="branch_id" required>
                            <?php if ($_SESSION['role'] === 'manager'): ?>
                                <option value="<?php echo htmlspecialchars($_SESSION['branch_id']); ?>" selected><?php echo htmlspecialchars($_SESSION['branch_id']); ?></option>
                            <?php else: ?>
                                <?php foreach ($branches as $branch_id): ?>
                                    <option value="<?php echo htmlspecialchars($branch_id); ?>" <?php echo $employee['branch_id'] == $branch_id ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($branch_id); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="position" class="form-label">Vị trí:</label>
                        <input type="text" class="form-control" id="position" name="position" value="<?php echo htmlspecialchars($employee['position']); ?>" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="specialization" class="form-label">Chuyên môn:</label>
                        <input type="text" class="form-control" id="specialization" name="specialization" value="<?php echo htmlspecialchars($employee['specialization'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="role" class="form-label">Vai trò:</label>
                        <select class="form-control" id="role" name="role" required>
                            <option value="staff" <?php echo $employee['role'] === 'staff' ? 'selected' : ''; ?>>Nhân viên</option>
                            <option value="manager" <?php echo $employee['role'] === 'manager' ? 'selected' : ''; ?>>Quản lý</option>
                            <option value="receptionist" <?php echo $employee['role'] === 'receptionist' ? 'selected' : ''; ?>>Lễ tân</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Thông tin bổ sung -->
            <div class="form-section">
                <h5>Thông tin bổ sung</h5>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="salary" class="form-label">Lương:</label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="salary" name="salary" value="<?php echo htmlspecialchars($employee['salary']); ?>" required>
                            <span class="input-group-text">VNĐ</span>
                        </div>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="experience" class="form-label">Kinh nghiệm (năm):</label>
                        <input type="number" class="form-control" id="experience" name="experience" value="<?php echo htmlspecialchars($employee['experience']); ?>" required>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Cập nhật</button>
                <a href="<?php echo BASE_URL; ?>/views/employee_management.php" class="btn btn-secondary">Quay lại</a>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('edit-employee-form');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            })
            .then(response => {
                if (response.ok) {
                    return response.json();
                } else {
                    throw new Error('Phản hồi không phải JSON: ' + response.statusText);
                }
            })
            .then(data => {
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                if (data.message) alert(data.message);
                if (data.error) alert(data.error);
                if (data.csrf_token) document.querySelectorAll('input[name="csrf_token"]').forEach(input => input.value = data.csrf_token);
                // Chuyển hướng về trang danh sách nhân viên sau khi cập nhật thành công
                if (data.message === "Cập nhật nhân viên thành công.") {
                    window.location.href = '<?php echo BASE_URL; ?>/views/employee_management.php';
                }
            })
            .catch(error => {
                console.error('Lỗi AJAX:', error);
                alert('Đã xảy ra lỗi: ' + error.message);
            });
        });
    }
});

function previewImage(input) {
    const preview = document.getElementById('image-preview');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
            preview.style.display = 'block';
        };
        reader.readAsDataURL(input.files[0]);
    } else {
        preview.style.display = 'none';
    }
}
</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>
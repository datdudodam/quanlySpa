<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Khởi tạo token CSRF nếu chưa có
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Kiểm tra đăng nhập
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager', 'receptionist'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit();
    }
}

require_once __DIR__ . '/../controllers/EmployeeController.php';

$controller = new EmployeeController($conn);
$data = $controller->handleRequest();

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

$csrf_token = addslashes($_SESSION['csrf_token']);
$role = $_SESSION['role'] ?? '';
$branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;

// Định nghĩa BASE_URL cho JavaScript
$base_url = BASE_URL;

$title = 'Quản lý Nhân viên';
ob_start();
?>

<style>
.toggle-switch {
    position: relative;
    display: inline-block;
    width: 60px;
    height: 34px;
}

.toggle-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}

.slider {
    position: absolute;
    cursor: pointer;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ccc;
    transition: .4s;
    border-radius: 34px;
}

.slider:before {
    position: absolute;
    content: "";
    height: 26px;
    width: 26px;
    left: 4px;
    bottom: 4px;
    background-color: white;
    transition: .4s;
    border-radius: 50%;
}

input:checked + .slider {
    background-color: #28a745;
}

input:checked + .slider:before {
    transform: translateX(26px);
}

#image-preview {
    max-width: 100%;
    max-height: 200px;
    margin-top: 10px;
    display: none;
}

.header-actions {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
}
</style>

<div class="container mt-4">
    <!-- Thêm input ẩn chứa CSRF token -->
    <input type="hidden" id="global-csrf-token" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <h2><i class="fas fa-user-tie me-2"></i> Quản lý Nhân viên
        <?php if (isset($_SESSION['branch_name']) && $role !== 'admin'): ?>
            - Chi nhánh: <?php echo htmlspecialchars($_SESSION['branch_name']); ?>
        <?php endif; ?>
    </h2>

    <!-- Header với nút thêm và ô tìm kiếm -->
    <div class="header-actions">
        <?php if ($role === 'admin' || $role === 'manager'): ?>
            <button class="btn btn-primary" id="add-employee-btn"><i class="fas fa-plus"></i> Thêm Nhân viên</button>
        <?php endif; ?>
        <input type="text" class="form-control w-25" id="search-input" placeholder="Tìm kiếm theo tên, chuyên môn, số điện thoại">
    </div>

    <!-- Form thêm nhân viên -->
    <?php if ($role === 'admin' || $role === 'manager'): ?>
    <div id="add-employee-form" style="display: none;" class="card shadow-sm p-4">
        <h4 class="card-title">Thêm Nhân viên mới</h4>
        <?php if (!empty($data['error']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_employee'): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
        <?php endif; ?>
        <form action="" method="POST" enctype="multipart/form-data" id="add-employee-form-submit">
            <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="add_employee">

            <!-- Thông tin cá nhân -->
            <div class="form-section">
                <h5>Thông tin cá nhân</h5>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="first_name" class="form-label">Họ:</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" required>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="last_name" class="form-label">Tên:</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="email" class="form-label">Email:</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" pattern="[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$" title="Vui lòng nhập email hợp lệ (ví dụ: example@email.com)">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="phone" class="form-label">Số điện thoại:</label>
                        <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>" pattern="[0-9]{10}" title="Số điện thoại phải có đúng 10 chữ số">
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="birth_date" class="form-label">Ngày sinh:</label>
                        <input type="date" class="form-control" id="birth_date" name="birth_date" value="<?php echo htmlspecialchars($_POST['birth_date'] ?? ''); ?>" max="<?php echo date('Y-m-d', strtotime('-18 years')); ?>" title="Nhân viên phải từ 18 tuổi trở lên">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="address" class="form-label">Địa chỉ:</label>
                        <textarea class="form-control" id="address" name="address"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="image" class="form-label">Ảnh nhân viên:</label>
                        <input type="file" class="form-control" id="image" name="image" accept="image/*" onchange="previewImage(this)">
                        <img id="image-preview" src="#" alt="Ảnh xem trước">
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
                            <?php if ($role === 'manager'): ?>
                                <option value="<?php echo htmlspecialchars($branch_id); ?>" selected><?php echo htmlspecialchars($branch_id); ?></option>
                            <?php else: ?>
                                <?php foreach ($branches as $branch_id_option): ?>
                                    <option value="<?php echo htmlspecialchars($branch_id_option); ?>">
                                        <?php echo htmlspecialchars($branch_id_option); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="position" class="form-label">Vị trí:</label>
                        <input type="text" class="form-control" id="position" name="position" value="<?php echo htmlspecialchars($_POST['position'] ?? ''); ?>" required>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="specialization" class="form-label">Chuyên môn:</label>
                        <input type="text" class="form-control" id="specialization" name="specialization" value="<?php echo htmlspecialchars($_POST['specialization'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="role" class="form-label">Vai trò:</label>
                        <select class="form-control" id="role" name="role" required>
                            <option value="staff" <?php echo (isset($_POST['role']) && $_POST['role'] === 'staff') ? 'selected' : ''; ?>>Nhân viên</option>
                            <option value="manager" <?php echo (isset($_POST['role']) && $_POST['role'] === 'manager') ? 'selected' : ''; ?>>Quản lý</option>
                            <option value="receptionist" <?php echo (isset($_POST['role']) && $_POST['role'] === 'receptionist') ? 'selected' : ''; ?>>Lễ tân</option>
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
                            <input type="number" class="form-control" id="salary" name="salary" value="<?php echo htmlspecialchars($_POST['salary'] ?? '0'); ?>" required>
                            <span class="input-group-text">VNĐ</span>
                        </div>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="experience" class="form-label">Kinh nghiệm (năm):</label>
                        <input type="number" class="form-control" id="experience" name="experience" value="<?php echo htmlspecialchars($_POST['experience'] ?? '0'); ?>" required>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Nhân viên</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-btn">Hủy</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- Danh sách nhân viên -->
    <h4 class="mt-4">Danh sách Nhân viên</h4>
    <?php if (empty($data['employees'])): ?>
        <p>Không có nhân viên nào để hiển thị.</p>
    <?php else: ?>
        <table class="table table-bordered table-hover">
            <thead class="table-dark">
                <tr>
                    <?php if ($role === 'admin'): ?>
                        <th>ID</th>
                        <th>ID Chi nhánh</th>
                    <?php endif; ?>
                    <th>Họ và tên</th>
                    <th>Email</th>
                    <th>Điện thoại</th>
                    <th>Vị trí</th>
                    <th>Chuyên môn</th>
                    <th>Lương</th>
                    <th>Vai trò</th>
                    <th>Ảnh</th>
                    <th>Kinh nghiệm</th>
                    <?php if ($role === 'admin' || $role === 'manager'): ?>
                        <th>Hành động</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody id="employee-body">
                <?php foreach ($data['employees'] as $employee): ?>
                    <tr>
                        <?php if ($role === 'admin'): ?>
                            <td><?php echo htmlspecialchars($employee['employee_id']); ?></td>
                            <td><?php echo htmlspecialchars($employee['branch_id']); ?></td>
                        <?php endif; ?>
                        <td><?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?></td>
                        <td><?php echo htmlspecialchars($employee['email'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($employee['phone'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($employee['position']); ?></td>
                        <td><?php echo htmlspecialchars($employee['specialization'] ?? 'N/A'); ?></td>
                        <td><?php echo number_format($employee['salary'], 0, ',', '.'); ?> VNĐ</td>
                        <td><?php echo htmlspecialchars($employee['role']); ?></td>
                        <td>
                            <?php if (!empty($employee['image'])): ?>
                                <img src="<?php echo htmlspecialchars(BASE_URL . $employee['image']); ?>" alt="Ảnh nhân viên" style="max-width: 50px; max-height: 50px;">
                            <?php else: ?>
                                N/A
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($employee['experience']); ?> Năm</td>
                        <?php if ($role === 'admin' || $role === 'manager'): ?>
                        <td>
                            <a href="<?php echo BASE_URL; ?>/views/edit_employee.php?employee_id=<?php echo htmlspecialchars($employee['employee_id']); ?>" class="btn btn-warning btn-sm mt-1"><i class="fas fa-edit"></i> Sửa</a>
                            <form action="" method="POST" style="display: inline;" class="delete-form" data-employee-id="<?php echo htmlspecialchars($employee['employee_id']); ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="action" value="delete_employee">
                                <input type="hidden" name="employee_id" value="<?php echo htmlspecialchars($employee['employee_id']); ?>">
                                <button type="button" class="btn btn-danger btn-sm mt-1 delete-btn"><i class="fas fa-trash"></i> Xóa</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Định nghĩa BASE_URL từ PHP
    const BASE_URL = '<?php echo $base_url; ?>';

    // Hàm debounce để giới hạn tần suất gọi hàm
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    // Xử lý nút thêm nhân viên
    const addButton = document.getElementById('add-employee-btn');
    if (addButton) {
        addButton.addEventListener('click', function() {
            toggleForm('add-employee');
        });
    }

    const cancelButton = document.getElementById('cancel-add-btn');
    if (cancelButton) {
        cancelButton.addEventListener('click', function() {
            toggleForm('add-employee');
        });
    }

    // Xử lý form thêm nhân viên
    const addEmployeeForm = document.getElementById('add-employee-form-submit');
    if (addEmployeeForm) {
        addEmployeeForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            })
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => {
                        throw new Error('Phản hồi không thành công: ' + response.status + ' ' + text);
                    });
                }
                return response.json();
            })
            .then(data => {
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                if (data.message) alert(data.message);
                if (data.error) alert(data.error);
                if (data.csrf_token) {
                    document.getElementById('global-csrf-token').value = data.csrf_token;
                    document.querySelectorAll('input[name="csrf_token"]').forEach(input => input.value = data.csrf_token);
                }
                location.reload();
            })
            .catch(error => {
                console.error('Lỗi AJAX:', error);
                alert('Đã xảy ra lỗi: ' + error.message);
            });
        });
    }

    // Xử lý nút xóa
    document.querySelectorAll('.delete-btn').forEach(button => {
        button.addEventListener('click', function(e) {
            const form = this.closest('.delete-form');
            if (confirm('Bạn có chắc muốn xóa nhân viên này?')) {
                const formData = new FormData(form);
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => {
                    if (!response.ok) {
                        return response.text().then(text => {
                            throw new Error('Phản hồi không thành công: ' + response.status + ' ' + text);
                        });
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.redirect) {
                        window.location.href = data.redirect;
                        return;
                    }
                    if (data.message) alert(data.message);
                    if (data.error) alert(data.error);
                    if (data.csrf_token) {
                        document.getElementById('global-csrf-token').value = data.csrf_token;
                        document.querySelectorAll('input[name="csrf_token"]').forEach(input => input.value = data.csrf_token);
                    }
                    location.reload();
                })
                .catch(error => {
                    console.error('Lỗi AJAX:', error);
                    alert('Đã xảy ra lỗi: ' + error.message);
                });
            }
        });
    });

    // Xử lý tìm kiếm với debounce
    const searchInput = document.getElementById('search-input');
    if (searchInput) {
        const debouncedSearch = debounce(function(keyword) {
            const formData = new FormData();
            formData.append('action', 'search_employee');
            formData.append('keyword', keyword);
            const searchCsrfToken = document.getElementById('global-csrf-token').value;
            formData.append('csrf_token', searchCsrfToken);

            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: {'X-Requested-With': 'XMLHttpRequest'}
            })
            .then(response => {
                if (!response.ok) {
                    return response.text().then(text => {
                        throw new Error('Phản hồi không thành công: ' + response.status + ' ' + text);
                    });
                }
                return response.json();
            })
            .then(data => {
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                const employeeBody = document.getElementById('employee-body');
                employeeBody.innerHTML = '';
                if (data.employees && data.employees.length > 0) {
                    data.employees.forEach(employee => {
                        const fullName = (employee.first_name || '') + ' ' + (employee.last_name || '');
                        const imageSrc = employee.image ? `${BASE_URL}${employee.image}` : '';
                        const row = document.createElement('tr');
                        row.innerHTML = `
                            <?php if ($role === 'admin'): ?>
                                <td>${employee.employee_id}</td>
                                <td>${employee.branch_id}</td>
                            <?php endif; ?>
                            <td>${fullName || 'N/A'}</td>
                            <td>${employee.email || 'N/A'}</td>
                            <td>${employee.phone || 'N/A'}</td>
                            <td>${employee.position || 'N/A'}</td>
                            <td>${employee.specialization || 'N/A'}</td>
                            <td>${Number(employee.salary || 0).toLocaleString('vi-VN')} VNĐ</td>
                            <td>${employee.role || 'N/A'}</td>
                            <td>${imageSrc ? `<img src="${imageSrc}" alt="Ảnh nhân viên" style="max-width: 50px; max-height: 50px;">` : 'N/A'}</td>
                            <td>${employee.experience || 0} Năm</td>
                            <?php if ($role === 'admin' || $role === 'manager'): ?>
                            <td>
                                <a href="<?php echo BASE_URL; ?>/views/edit_employee.php?employee_id=${employee.employee_id}" class="btn btn-warning btn-sm mt-1"><i class="fas fa-edit"></i> Sửa</a>
                                <form action="" method="POST" style="display: inline;" class="delete-form" data-employee-id="${employee.employee_id}">
                                    <input type="hidden" name="csrf_token" value="${data.csrf_token || '<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>'}">
                                    <input type="hidden" name="action" value="delete_employee">
                                    <input type="hidden" name="employee_id" value="${employee.employee_id}">
                                    <button type="button" class="btn btn-danger btn-sm mt-1 delete-btn"><i class="fas fa-trash"></i> Xóa</button>
                                </form>
                            </td>
                            <?php endif; ?>
                        `;
                        employeeBody.appendChild(row);
                    });

                    // Gắn lại sự kiện cho các nút xóa
                    document.querySelectorAll('.delete-btn').forEach(button => {
                        button.addEventListener('click', function(e) {
                            const form = this.closest('.delete-form');
                            if (confirm('Bạn có chắc muốn xóa nhân viên này?')) {
                                const formData = new FormData(form);
                                fetch(window.location.href, {
                                    method: 'POST',
                                    body: formData,
                                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                                })
                                .then(response => {
                                    if (!response.ok) {
                                        return response.text().then(text => {
                                            throw new Error('Phản hồi không thành công: ' + response.status + ' ' + text);
                                        });
                                    }
                                    return response.json();
                                })
                                .then(data => {
                                    if (data.redirect) {
                                        window.location.href = data.redirect;
                                        return;
                                    }
                                    if (data.message) alert(data.message);
                                    if (data.error) alert(data.error);
                                    if (data.csrf_token) {
                                        document.getElementById('global-csrf-token').value = data.csrf_token;
                                        document.querySelectorAll('input[name="csrf_token"]').forEach(input => input.value = data.csrf_token);
                                    }
                                    location.reload();
                                })
                                .catch(error => {
                                    console.error('Lỗi AJAX:', error);
                                    alert('Đã xảy ra lỗi: ' + error.message);
                                });
                            }
                        });
                    });
                } else {
                    employeeBody.innerHTML = '<tr><td colspan="<?php echo ($role === "admin") ? "12" : (($role === "manager") ? "10" : "9"); ?>">Không tìm thấy nhân viên.</td></tr>';
                }

                if (data.message) alert(data.message);
                if (data.error) alert(data.error);
                if (data.csrf_token) {
                    document.getElementById('global-csrf-token').value = data.csrf_token;
                    document.querySelectorAll('input[name="csrf_token"]').forEach(input => input.value = data.csrf_token);
                }
            })
            .catch(error => {
                console.error('Lỗi AJAX:', error);
                alert('Đã xảy ra lỗi khi tìm kiếm: ' + error.message);
            });
        }, 300); // Debounce 300ms

        searchInput.addEventListener('input', function() {
            const keyword = this.value.trim();
            debouncedSearch(keyword);
        });
    }
});

function toggleForm(formId) {
    const form = document.getElementById(formId + '-form');
    if (form) form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'block' : 'none';
}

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
include __DIR__ . '/layout.php';
?>
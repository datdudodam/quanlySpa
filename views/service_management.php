<?php
require_once __DIR__ . '/../config/config.php';

// Đảm bảo encoding UTF-8
header('Content-Type: text/html; charset=UTF-8');

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập và phân quyền
if (!isset($_SESSION['username']) || !isset($_SESSION['role'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn chưa đăng nhập. Vui lòng đăng nhập.', 'csrf_token' => '']);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit();
    }
}

// Kiểm tra vai trò
$role = $_SESSION['role'];
if ($role === 'storekeeper') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập chức năng này.', 'csrf_token' => '']);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/storekeeper_dashboard.php");
        exit();
    }
}

require_once __DIR__ . '/../controllers/ServiceController.php';

$controller = new ServiceController($conn);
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

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Quản lý Dịch vụ';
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
</style>

<div class="container mt-4">
    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <h2><i class="fas fa-spa me-2"></i> Quản lý Dịch vụ
        <?php if (isset($_SESSION['branch_name']) && $_SESSION['role'] !== 'admin'): ?>
            - Chi nhánh: <?php echo htmlspecialchars($_SESSION['branch_name']); ?>
        <?php endif; ?>
    </h2>

    <!-- Nút Thêm Dịch vụ và ô tìm kiếm trên cùng hàng -->
    <div class="row mb-4 align-items-center">
        <div class="col-md-6">
            <?php if ($role === 'admin' || $role === 'manager'): ?>
                <button class="btn btn-primary" id="add-service-btn"><i class="fas fa-plus"></i> Thêm Dịch vụ</button>
            <?php endif; ?>
        </div>
        <div class="col-md-6">
            <input type="text" class="form-control" id="search-input" placeholder="Tìm kiếm theo tên hoặc mô tả">
        </div>
    </div>

    <!-- Form thêm dịch vụ -->
    <?php if ($role === 'admin' || $role === 'manager'): ?>
    <div id="add-service-form" style="display: none;">
        <h4>Thêm Dịch vụ mới</h4>
        <?php if (!empty($data['error']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_service'): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
        <?php endif; ?>
        <form action="" method="POST">
            <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
            <input type="hidden" name="action" value="add_service">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="branch_id" class="form-label">ID Chi nhánh:</label>
                    <?php if ($role === 'manager' && isset($_SESSION['branch_id'])): ?>
                        <input type="number" class="form-control" id="branch_id" name="branch_id" value="<?php echo htmlspecialchars($_SESSION['branch_id']); ?>" readonly>
                    <?php else: ?>
                        <select class="form-control" id="branch_id" name="branch_id" required>
                            <?php foreach ($branches as $branch_id): ?>
                                <option value="<?php echo htmlspecialchars($branch_id); ?>">
                                    <?php echo htmlspecialchars($branch_id); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="name" class="form-label">Tên dịch vụ:</label>
                    <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                </div>
            </div>
            <div class="row">
                <div class="col-md-12 mb-3">
                    <label for="description" class="form-label">Mô tả:</label>
                    <textarea class="form-control" id="description" name="description"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="price" class="form-label">Giá:</label>
                    <input type="number" class="form-control" id="price" name="price" step="0.01" value="<?php echo htmlspecialchars($_POST['price'] ?? '0'); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="duration" class="form-label">Thời gian (phút):</label>
                    <input type="number" class="form-control" id="duration" name="duration" value="<?php echo htmlspecialchars($_POST['duration'] ?? '0'); ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="quantity" class="form-label">Số lượng:</label>
                    <input type="number" class="form-control" id="quantity" name="quantity" value="<?php echo htmlspecialchars($_POST['quantity'] ?? '0'); ?>" required>
                </div>
            </div>
            <div class="mb-3">
                <label for="status" class="form-label">Trạng thái:</label>
                <select class="form-control" id="status" name="status" required>
                    <option value="active" <?php echo (isset($_POST['status']) && $_POST['status'] === 'active') ? 'selected' : ''; ?>>Hoạt động</option>
                    <option value="inactive" <?php echo (isset($_POST['status']) && $_POST['status'] === 'inactive') ? 'selected' : ''; ?>>Ngừng hoạt động</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Thêm Dịch vụ</button>
            <button type="button" class="btn btn-secondary" id="cancel-add-btn">Hủy</button>
        </form>
    </div>
    <?php endif; ?>

    <!-- Danh sách dịch vụ -->
    <h4 class="mt-4">Danh sách Dịch vụ</h4>
    <div id="service-table">
        <?php if (empty($data['services'])): ?>
            <p>Không có dịch vụ nào để hiển thị.</p>
        <?php else: ?>
            <table class="table table-bordered table-hover">
                <thead class="table-dark">
                    <tr>
                        <?php if ($role !== 'manager'): ?>
                            <th>ID</th>
                            <th>ID Chi nhánh</th>
                        <?php endif; ?>
                        <th>Tên dịch vụ</th>
                        <th>Mô tả</th>
                        <th>Giá</th>
                        <th>Thời gian (phút)</th>
                        <th>Số lượng</th>
                        <th>Trạng thái</th>
                        <th>Hành động</th>
                    </tr>
                </thead>
                <tbody id="service-table-body">
                    <?php foreach ($data['services'] as $service): ?>
                        <tr>
                            <?php if ($role !== 'manager'): ?>
                                <td><?php echo htmlspecialchars($service['service_id']); ?></td>
                                <td><?php echo htmlspecialchars($service['branch_id']); ?></td>
                            <?php endif; ?>
                            <td><?php echo htmlspecialchars($service['name']); ?></td>
                            <td><?php echo htmlspecialchars($service['description'] ?: 'N/A'); ?></td>
                            <td><?php echo number_format($service['price'], 0, ',', '.'); ?> VNĐ</td>
                            <td><?php echo htmlspecialchars($service['duration']); ?></td>
                            <td><?php echo htmlspecialchars($service['quantity']); ?></td>
                            <td>
                                <label class="toggle-switch">
                                    <input type="checkbox" class="status-toggle" data-service-id="<?php echo htmlspecialchars($service['service_id']); ?>" data-current-status="<?php echo htmlspecialchars($service['status']); ?>" <?php echo $service['status'] === 'active' ? 'checked' : ''; ?>>
                                    <span class="slider"></span>
                                </label>
                            </td>
                            <td>
                                <?php if ($role === 'admin' || $role === 'manager'): ?>
                                    <a href="<?php echo BASE_URL; ?>/views/edit_service.php?service_id=<?php echo htmlspecialchars($service['service_id']); ?>" class="btn btn-warning btn-sm"><i class="fas fa-edit"></i> Sửa</a>
                                    <form action="" method="POST" style="display: inline;" onsubmit="return confirm('Ban co chac muon xoa dich vu nay?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="delete_service">
                                        <input type="hidden" name="service_id" value="<?php echo htmlspecialchars($service['service_id']); ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Xóa</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/views/layout.php';
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Xử lý nút thêm dịch vụ
    const addButton = document.getElementById('add-service-btn');
    if (addButton) {
        console.log("Add button found");
        addButton.addEventListener('click', function() {
            console.log("Add button clicked");
            toggleServiceForm('add-service');
        });
    } else {
        console.error("Add button with ID 'add-service-btn' not found!");
    }

    const cancelButton = document.getElementById('cancel-add-btn');
    if (cancelButton) {
        console.log("Cancel button found");
        cancelButton.addEventListener('click', function() {
            console.log("Cancel button clicked");
            toggleServiceForm('add-service');
        });
    } else {
        console.error("Cancel button with ID 'cancel-add-btn' not found!");
    }

    // Xử lý tìm kiếm gợi ý với bộ lọc ký tự đặc biệt
    const searchInput = document.getElementById('search-input');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            // Lọc ký tự đặc biệt, chỉ cho phép chữ cái (a-z, A-Z), số (0-9), và khoảng trắng
            let keyword = this.value.replace(/[^a-zA-Z0-9\s]/g, '');
            if (this.value !== keyword) {
                this.value = keyword; // Cập nhật lại giá trị trong ô input
            }

            keyword = keyword.trim();
            const url = '<?php echo BASE_URL; ?>/views/service_management.php';
            const formData = new FormData();
            formData.append('action', 'search_service');
            formData.append('keyword', keyword);
            formData.append('csrf_token', '<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>');

            fetch(url, {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok: ' + response.statusText);
                }
                return response.json();
            })
            .then(data => {
                const tableBody = document.getElementById('service-table-body');
                const serviceTable = document.getElementById('service-table');
                tableBody.innerHTML = ''; // Xóa nội dung bảng hiện tại

                if (data.services && data.services.length > 0) {
                    data.services.forEach(service => {
                        const row = document.createElement('tr');
                        row.innerHTML = `
                            <?php if ($role !== 'manager'): ?>
                                <td>${service.service_id}</td>
                                <td>${service.branch_id}</td>
                            <?php endif; ?>
                            <td>${service.name}</td>
                            <td>${service.description || 'N/A'}</td>
                            <td>${Number(service.price).toLocaleString('vi-VN')} VNĐ</td>
                            <td>${service.duration}</td>
                            <td>${service.quantity}</td>
                            <td>
                                <label class="toggle-switch">
                                    <input type="checkbox" class="status-toggle" data-service-id="${service.service_id}" data-current-status="${service.status}" ${service.status === 'active' ? 'checked' : ''}>
                                    <span class="slider"></span>
                                </label>
                            </td>
                            <td>
                                <?php if ($role === 'admin' || $role === 'manager'): ?>
                                    <a href="<?php echo BASE_URL; ?>/views/edit_service.php?service_id=${service.service_id}" class="btn btn-warning btn-sm"><i class="fas fa-edit"></i> Sửa</a>
                                    <form action="" method="POST" style="display: inline;" onsubmit="return confirm('Ban co chac muon xoa dich vu nay?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="delete_service">
                                        <input type="hidden" name="service_id" value="${service.service_id}">
                                        <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Xóa</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        `;
                        tableBody.appendChild(row);
                    });
                } else {
                    serviceTable.innerHTML = '<p>Không có dịch vụ nào để hiển thị.</p>';
                }

                // Gắn lại sự kiện cho toggle trạng thái
                attachToggleEvents();
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('service-table').innerHTML = '<p>Có lỗi xảy ra khi tìm kiếm dịch vụ.</p>';
            });
        });
    }

    // Xử lý toggle trạng thái
    function attachToggleEvents() {
        const toggles = document.querySelectorAll('.status-toggle');
        toggles.forEach(toggle => {
            toggle.addEventListener('change', function() {
                const serviceId = this.getAttribute('data-service-id');
                const currentStatus = this.getAttribute('data-current-status');
                const newStatus = this.checked ? 'active' : 'inactive';

                const url = '<?php echo BASE_URL; ?>/views/service_management.php';
                const formData = new FormData();
                formData.append('action', 'toggle_status');
                formData.append('service_id', serviceId);
                formData.append('current_status', currentStatus);
                formData.append('csrf_token', '<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>');

                fetch(url, {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok: ' + response.status + ' ' + response.statusText);
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.message) {
                        this.setAttribute('data-current-status', newStatus);
                        alert(data.message);
                        if (data.csrf_token) {
                            document.querySelectorAll('form input[name="csrf_token"]').forEach(input => {
                                input.value = data.csrf_token;
                            });
                        }
                    } else if (data.error) {
                        alert(data.error);
                        this.checked = (currentStatus === 'active');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    if (error.message.includes('403')) {
                        alert('Bạn không có quyền thay đổi trạng thái dịch vụ');
                    } else {
                        alert('Đã xảy ra lỗi khi cập nhật trạng thái: ' + error.message);
                    }
                    this.checked = (currentStatus === 'active');
                });
            });
        });
    }

    attachToggleEvents();

    // Hàm toggle form riêng cho dịch vụ
    function toggleServiceForm(formId) {
        console.log("toggleServiceForm called with formId: " + formId);
        const form = document.getElementById(formId + '-form');
        if (form) {
            console.log("Form found, current display: " + (form.style.display || 'undefined'));
            form.style.display = (form.style.display === 'none' || form.style.display === '' || typeof form.style.display === 'undefined') ? 'block' : 'none';
            console.log("New display state: " + form.style.display);
        } else {
            console.error("Form with ID " + formId + '-form not found! Check layout.php or HTML structure.');
        }
    }
});
</script>
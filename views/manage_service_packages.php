<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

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

require_once __DIR__ . '/../controllers/ServicePackageController.php';

// Xử lý yêu cầu AJAX (thêm, sửa, xóa, tìm kiếm)
$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'packages' => []];
if ($isAjax) {
    $controller = new ServicePackageController($conn);
    $data = $controller->handleRequest();
    // Thêm package_services vào dữ liệu trả về
    $data['package_services'] = [];
    foreach ($data['packages'] as $package) {
        $sql_package_services = "SELECT service_id FROM service_package_details WHERE package_id = ?";
        $stmt = $conn->prepare($sql_package_services);
        if ($stmt) {
            $stmt->bind_param("i", $package['package_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            $data['package_services'][$package['package_id']] = [];
            while ($row = $result->fetch_assoc()) {
                $data['package_services'][$package['package_id']][] = $row['service_id'];
            }
            $stmt->close();
        }
    }
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit();
}

// Lấy danh sách gói dịch vụ, dịch vụ và chi nhánh
$packages = [];
$services = [];
$package_services = [];
$branches = [];
$current_date = date('Y-m-d');
$role = $_SESSION['role'] ?? '';
$branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;

if ($conn) {
    // Lấy danh sách chi nhánh
    $sql_branches = "SELECT branch_id, name, address FROM branch";
    $result_branches = $conn->query($sql_branches);
    if ($result_branches) {
        while ($row = $result_branches->fetch_assoc()) {
            $branches[$row['branch_id']] = [
                'name' => $row['name'],
                'address' => $row['address'] ?? ''
            ];
        }
    }

    // Lấy danh sách gói dịch vụ theo vai trò
    if ($role === 'manager' && $branch_id !== null) {
        $sql_packages = "SELECT sp.* FROM service_package sp 
                        JOIN service_package_details spd ON sp.package_id = spd.package_id 
                        JOIN service s ON spd.service_id = s.service_id 
                        WHERE s.branch_id = ? 
                        GROUP BY sp.package_id";
        $stmt = $conn->prepare($sql_packages);
        if ($stmt) {
            $stmt->bind_param("i", $branch_id);
            $stmt->execute();
            $result_packages = $stmt->get_result();
            while ($row = $result_packages->fetch_assoc()) {
                $packages[] = $row;
            }
            $stmt->close();
        }
    } else {
        $sql_packages = "SELECT * FROM service_package";
        $result_packages = $conn->query($sql_packages);
        if ($result_packages) {
            while ($row = $result_packages->fetch_assoc()) {
                $packages[] = $row;
            }
        }
    }

    // Xác định trạng thái tự động
    foreach ($packages as &$package) {
        $status = $package['status'];
        if ($status != 'maintenance') {
            $valid_from = strtotime($package['valid_from']);
            $valid_to = strtotime($package['valid_to']);
            $current_timestamp = strtotime($current_date);
            if ($current_timestamp >= $valid_from && $current_timestamp <= $valid_to) {
                $status = 'active';
            } else {
                $status = 'inactive';
            }
            // Cập nhật trạng thái vào cơ sở dữ liệu nếu cần
            if ($package['status'] != $status) {
                $sql_update = "UPDATE service_package SET status = ? WHERE package_id = ?";
                $stmt = $conn->prepare($sql_update);
                if ($stmt) {
                    $stmt->bind_param("si", $status, $package['package_id']);
                    $stmt->execute();
                    $stmt->close();
                }
            }
        }
        $package['status'] = $status;
    }
    unset($package);

    // Lấy danh sách dịch vụ kèm chi nhánh
    if ($role === 'manager' && $branch_id !== null) {
        // Lọc dịch vụ theo chi nhánh của quản lý
        $sql_services = "SELECT service_id, name, branch_id FROM service WHERE branch_id = ?";
        $stmt = $conn->prepare($sql_services);
        if ($stmt) {
            $stmt->bind_param("i", $branch_id);
            $stmt->execute();
            $result_services = $stmt->get_result();
            while ($row = $result_services->fetch_assoc()) {
                $services[$row['service_id']] = [
                    'name' => $row['name'],
                    'branch_id' => $row['branch_id']
                ];
            }
            $stmt->close();
        }
    } else {
        // Admin thấy tất cả dịch vụ
        $sql_services = "SELECT service_id, name, branch_id FROM service";
        $result_services = $conn->query($sql_services);
        if ($result_services) {
            while ($row = $result_services->fetch_assoc()) {
                $services[$row['service_id']] = [
                    'name' => $row['name'],
                    'branch_id' => $row['branch_id']
                ];
            }
        }
    }

    // Lấy chi tiết dịch vụ trong từng gói
    foreach ($packages as $package) {
        $sql_package_services = "SELECT service_id FROM service_package_details WHERE package_id = ?";
        $stmt = $conn->prepare($sql_package_services);
        if ($stmt) {
            $stmt->bind_param("i", $package['package_id']);
            $stmt->execute();
            $result = $stmt->get_result();
            $package_services[$package['package_id']] = [];
            while ($row = $result->fetch_assoc()) {
                $package_services[$package['package_id']][] = $row['service_id'];
            }
            $stmt->close();
        }
    }
}

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Quản lý Gói Dịch Vụ';
ob_start();
?>

<style>
    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        font-weight: 500;
    }

    #package-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }

    .action-buttons {
        display: flex;
        gap: 5px;
    }

    #package-table th, #package-table td {
        border: 1px solid #ddd;
        padding: 8px;
        text-align: left;
    }

    #package-table th {
        background-color: #f2f2f2;
    }

    #add-package-form, #edit-package-form {
        display: none;
        background-color: #f9f9f9;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 5px;
        margin-top: 20px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    #add-package-form.active, #edit-package-form.active {
        display: block;
    }

    .service-list {
        margin-top: 10px;
    }

    .container {
        position: relative;
    }

    .status-active { color: green; font-weight: bold; }
    .status-inactive { color: red; font-weight: bold; }
    .status-maintenance { color: orange; font-weight: bold; }

    .header-actions {
        display: flex;
        align-items: center;
        gap: 15px;
        margin-bottom: 20px;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const addPackageBtn = document.getElementById('add-package-btn');
        const addPackageForm = document.getElementById('add-package-form');
        const editPackageForm = document.getElementById('edit-package-form');
        const searchInput = document.getElementById('search-input');

        // Dữ liệu services và branches từ PHP
        const servicesData = <?php echo json_encode($services); ?>;
        const branchesData = <?php echo json_encode($branches); ?>;

        // Ẩn form sửa khi nhấn nút "Thêm Gói Dịch Vụ"
        if (addPackageBtn && (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>)) {
            addPackageBtn.addEventListener('click', function() {
                if (editPackageForm) editPackageForm.classList.remove('active');
                if (addPackageForm) {
                    addPackageForm.classList.toggle('active');
                    if (addPackageForm.classList.contains('active')) {
                        document.getElementById('package-action').value = 'add_package';
                        document.getElementById('package-id').value = '';
                        document.getElementById('name').value = '';
                        document.getElementById('description').value = '';
                        document.getElementById('price').value = '';
                        document.getElementById('duration').value = '';
                        document.getElementById('valid_from').value = '';
                        document.getElementById('valid_to').value = '';
                        document.getElementById('promotions').value = '';
                        const servicesSelect = document.getElementById('services');
                        for (let option of servicesSelect.options) {
                            option.selected = false;
                        }
                    }
                }
            });
        } else {
            if (addPackageBtn) addPackageBtn.style.display = 'none';
        }

        const cancelAddPackageBtn = document.getElementById('cancel-add-package-btn');
        if (cancelAddPackageBtn) {
            cancelAddPackageBtn.addEventListener('click', function() {
                if (addPackageForm) addPackageForm.classList.remove('active');
            });
        }

        const addPackageFormSubmit = document.getElementById('add-package-form-submit');
        if (addPackageFormSubmit && (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>)) {
            addPackageFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(document.getElementById('add-package-form-submit'));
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

        // Xử lý form sửa
        document.querySelectorAll('.edit-package-btn').forEach(button => {
            button.addEventListener('click', function() {
                if (addPackageForm) addPackageForm.classList.remove('active');
                if (editPackageForm && (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>)) {
                    editPackageForm.classList.add('active');
                    const packageId = this.getAttribute('data-package-id');
                    const name = this.getAttribute('data-name');
                    const description = this.getAttribute('data-description');
                    const price = this.getAttribute('data-price');
                    const duration = this.getAttribute('data-duration');
                    const validFrom = this.getAttribute('data-valid-from');
                    const validTo = this.getAttribute('data-valid-to');
                    const promotions = this.getAttribute('data-promotions');
                    const status = this.getAttribute('data-status');
                    const services = this.getAttribute('data-services').split(',').map(id => id.trim());
                    document.getElementById('edit-package-action').value = 'update_package';
                    document.getElementById('edit-package-id').value = packageId;
                    document.getElementById('edit_name').value = name;
                    document.getElementById('edit_description').value = description;
                    document.getElementById('edit_price').value = price;
                    document.getElementById('edit_duration').value = duration;
                    document.getElementById('edit_valid_from').value = validFrom;
                    document.getElementById('edit_valid_to').value = validTo;
                    document.getElementById('edit_promotions').value = promotions;
                    document.getElementById('edit_status').value = status;
                    const editServicesSelect = document.getElementById('edit_services');
                    for (let option of editServicesSelect.options) {
                        option.selected = services.includes(option.value);
                    }
                }
            });
        });

        const cancelEditPackageBtn = document.getElementById('cancel-edit-package-btn');
        if (cancelEditPackageBtn) {
            cancelEditPackageBtn.addEventListener('click', function() {
                if (editPackageForm) editPackageForm.classList.remove('active');
            });
        }

        const editPackageFormSubmit = document.getElementById('edit-package-form-submit');
        if (editPackageFormSubmit && (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>)) {
            editPackageFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(document.getElementById('edit-package-form-submit'));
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

        // Xử lý xóa
        document.querySelectorAll('.delete-package-btn').forEach(button => {
            button.addEventListener('click', function() {
                const packageId = this.getAttribute('data-package-id');
                if (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>) {
                    deletePackage(packageId);
                }
            });
        });

        function deletePackage(packageId) {
            if (confirm('Bạn có chắc muốn xóa gói dịch vụ này?')) {
                const formData = new FormData();
                formData.append('action', 'delete_package');
                formData.append('package_id', packageId);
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

        // Xử lý tìm kiếm
        if (searchInput && (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>)) {
            searchInput.addEventListener('input', function() {
                let keyword = this.value.trim();
                const formData = new FormData();
                formData.append('action', 'search_package');
                formData.append('keyword', keyword);
                formData.append('csrf_token', '<?php echo htmlspecialchars($csrf_token); ?>');

                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Lỗi mạng: ' + response.statusText);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Data from server:', data); // Debug log
                    const packageBody = document.getElementById('package-body');
                    packageBody.innerHTML = '';
                    if (data.packages && Array.isArray(data.packages) && data.packages.length > 0) {
                        data.packages.forEach(pkg => {
                            const services_in_package = [];
                            const branches_in_package = [];
                            if (data.package_services && data.package_services[pkg.package_id]) {
                                data.package_services[pkg.package_id].forEach(service_id => {
                                    if (servicesData[service_id]) {
                                        services_in_package.push(servicesData[service_id].name || '');
                                        const branch_id = servicesData[service_id].branch_id;
                                        if (branch_id && branchesData[branch_id]) {
                                            let branch_display = branchesData[branch_id].name || '';
                                            if (branchesData[branch_id].address) {
                                                branch_display += ' (' + branchesData[branch_id].address + ')';
                                            }
                                            if (!branches_in_package.includes(branch_display)) {
                                                branches_in_package.push(branch_display);
                                            }
                                        }
                                    }
                                });
                            }
                            const status_display = pkg.status == 'active' ? 'Đang hoạt động' : (pkg.status == 'inactive' ? 'Ngừng hoạt động' : 'Bảo trì');
                            const status_class = pkg.status == 'active' ? 'status-active' : (pkg.status == 'inactive' ? 'status-inactive' : 'status-maintenance');
                            const row = document.createElement('tr');
                            row.innerHTML = `
                                <td>${pkg.name || ''}</td>
                                <td>${pkg.description || ''}</td>
                                <td>${services_in_package.join(', ') || ''}</td>
                                <td>${branches_in_package.join(', ') || 'Không xác định'}</td>
                                <td>${Number(pkg.price || 0).toLocaleString('vi-VN')}</td>
                                <td>${pkg.duration || ''}</td>
                                <td>${new Date(pkg.valid_from || '').toLocaleDateString('vi-VN') || ''}</td>
                                <td>${new Date(pkg.valid_to || '').toLocaleDateString('vi-VN') || ''}</td>
                                <td>${pkg.promotions || ''}</td>
                                <td class="${status_class}">${status_display}</td>
                                <td>
                                    ${<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?> ? `
                                        <div class="action-buttons">
                                            <button class="btn btn-warning btn-sm edit-package-btn" 
                                                    data-package-id="${pkg.package_id || ''}" 
                                                    data-name="${pkg.name || ''}" 
                                                    data-description="${pkg.description || ''}" 
                                                    data-price="${pkg.price || ''}" 
                                                    data-duration="${pkg.duration || ''}" 
                                                    data-valid-from="${pkg.valid_from || ''}" 
                                                    data-valid-to="${pkg.valid_to || ''}" 
                                                    data-promotions="${pkg.promotions || ''}" 
                                                    data-status="${pkg.status || ''}" 
                                                    data-services="${data.package_services && data.package_services[pkg.package_id] ? data.package_services[pkg.package_id].join(',') : ''}">
                                                <i class="fas fa-edit"></i> Sửa
                                            </button>
                                            <button class="btn btn-danger btn-sm delete-package-btn" 
                                                    data-package-id="${pkg.package_id || ''}">
                                                <i class="fas fa-trash"></i> Xóa
                                            </button>
                                        </div>
                                    ` : ''}
                                </td>
                            `;
                            packageBody.appendChild(row);
                        });
                        attachEventListeners();
                    } else {
                        packageBody.innerHTML = '<tr><td colspan="11">Không có gói dịch vụ.</td></tr>';
                    }
                    if (data.message) alert(data.message);
                    if (data.error) alert(data.error);
                    if (data.csrf_token) document.querySelector('input[name="csrf_token"]').value = data.csrf_token;
                })
                .catch(error => {
                    console.error('Error during fetch:', error);
                    document.getElementById('package-body').innerHTML = '<tr><td colspan="11">Có lỗi xảy ra khi tìm kiếm: ' + error.message + '</td></tr>';
                });
            });
        }

        function attachEventListeners() {
            document.querySelectorAll('.edit-package-btn').forEach(button => {
                button.addEventListener('click', function() {
                    if (addPackageForm) addPackageForm.classList.remove('active');
                    if (editPackageForm && (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>)) {
                        editPackageForm.classList.add('active');
                        const packageId = this.getAttribute('data-package-id');
                        const name = this.getAttribute('data-name');
                        const description = this.getAttribute('data-description');
                        const price = this.getAttribute('data-price');
                        const duration = this.getAttribute('data-duration');
                        const validFrom = this.getAttribute('data-valid-from');
                        const validTo = this.getAttribute('data-valid-to');
                        const promotions = this.getAttribute('data-promotions');
                        const status = this.getAttribute('data-status');
                        const services = this.getAttribute('data-services').split(',').map(id => id.trim());
                        document.getElementById('edit-package-action').value = 'update_package';
                        document.getElementById('edit-package-id').value = packageId;
                        document.getElementById('edit_name').value = name;
                        document.getElementById('edit_description').value = description;
                        document.getElementById('edit_price').value = price;
                        document.getElementById('edit_duration').value = duration;
                        document.getElementById('edit_valid_from').value = validFrom;
                        document.getElementById('edit_valid_to').value = validTo;
                        document.getElementById('edit_promotions').value = promotions;
                        document.getElementById('edit_status').value = status;
                        const editServicesSelect = document.getElementById('edit_services');
                        for (let option of editServicesSelect.options) {
                            option.selected = services.includes(option.value);
                        }
                    }
                });
            });

            document.querySelectorAll('.delete-package-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const packageId = this.getAttribute('data-package-id');
                    if (<?php echo $role === 'admin' || $role === 'manager' ? 'true' : 'false'; ?>) {
                        deletePackage(packageId);
                    }
                });
            });
        }

        function deletePackage(packageId) {
            if (confirm('Bạn có chắc muốn xóa gói dịch vụ này?')) {
                const formData = new FormData();
                formData.append('action', 'delete_package');
                formData.append('package_id', packageId);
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

        attachEventListeners();
    });
</script>

<div class="container mt-4">
    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <h2><i class="fas fa-box me-2"></i> Quản lý Gói Dịch Vụ
        <?php if (isset($_SESSION['branch_name']) && $role !== 'admin'): ?>
            - Chi nhánh: <?php echo htmlspecialchars($_SESSION['branch_name']); ?>
        <?php endif; ?>
    </h2>

    <div class="header-actions">
        <?php if ($role === 'admin' || $role === 'manager'): ?>
            <button class="btn btn-primary" id="add-package-btn"><i class="fas fa-plus"></i> Thêm Gói Dịch Vụ</button>
            <input type="text" class="form-control w-25" id="search-input" placeholder="Tìm kiếm theo tên, mô tả, khuyến mãi">
        <?php endif; ?>
    </div>

    <div id="add-package-form">
        <h4>Thêm Gói Dịch Vụ Mới</h4>
        <?php if ($role === 'admin' || $role === 'manager'): ?>
        <form id="add-package-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="package-action" value="add_package">
            <input type="hidden" name="package_id" id="package-id">

            <div class="form-group">
                <label for="name">Tên gói dịch vụ:</label>
                <input type="text" class="form-control" id="name" name="name" required>
            </div>
            <div class="form-group">
                <label for="description">Mô tả:</label>
                <textarea class="form-control" id="description" name="description" rows="3"></textarea>
            </div>
            <div class="form-group">
                <label for="services">Chọn dịch vụ:</label>
                <select class="form-control" id="services" name="services[]" multiple required>
                    <?php foreach ($services as $service_id => $service_data): ?>
                        <option value="<?php echo htmlspecialchars($service_id); ?>">
                            <?php 
                            $branch_info = isset($branches[$service_data['branch_id']]) 
                                ? $branches[$service_data['branch_id']]['name'] . 
                                  (isset($branches[$service_data['branch_id']]['address']) && $branches[$service_data['branch_id']]['address'] 
                                      ? ' (' . $branches[$service_data['branch_id']]['address'] . ')' 
                                      : '') 
                                : 'Không xác định';
                            echo htmlspecialchars($service_data['name'] . ' (' . $branch_info . ')'); 
                            ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="service-list text-muted mt-2">Giữ phím Ctrl để chọn nhiều dịch vụ.</div>
            </div>
            <div class="form-group">
                <label for="price">Giá (VND):</label>
                <input type="number" class="form-control" id="price" name="price" step="0.01" required>
            </div>
            <div class="form-group">
                <label for="duration">Thời gian thực hiện (phút):</label>
                <input type="number" class="form-control" id="duration" name="duration" required>
            </div>
            <div class="form-group">
                <label for="valid_from">Hiệu lực từ:</label>
                <input type="date" class="form-control" id="valid_from" name="valid_from" required>
            </div>
            <div class="form-group">
                <label for="valid_to">Hiệu lực đến:</label>
                <input type="date" class="form-control" id="valid_to" name="valid_to" required>
            </div>
            <div class="form-group">
                <label for="promotions">Chính sách khuyến mãi:</label>
                <textarea class="form-control" id="promotions" name="promotions" rows="2"></textarea>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Gói Dịch Vụ</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-package-btn">Hủy</button>
            </div>
        </form>
        <?php endif; ?>
    </div>

    <div id="edit-package-form">
        <h4>Sửa Gói Dịch Vụ</h4>
        <?php if ($role === 'admin' || $role === 'manager'): ?>
        <form id="edit-package-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="edit-package-action" value="update_package">
            <input type="hidden" name="package_id" id="edit-package-id">

            <div class="form-group">
                <label for="edit_name">Tên gói dịch vụ:</label>
                <input type="text" class="form-control" id="edit_name" name="name" required>
            </div>
            <div class="form-group">
                <label for="edit_description">Mô tả:</label>
                <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
            </div>
            <div class="form-group">
                <label for="edit_services">Chọn dịch vụ:</label>
                <select class="form-control" id="edit_services" name="services[]" multiple required>
                    <?php foreach ($services as $service_id => $service_data): ?>
                        <option value="<?php echo htmlspecialchars($service_id); ?>">
                            <?php 
                            $branch_info = isset($branches[$service_data['branch_id']]) 
                                ? $branches[$service_data['branch_id']]['name'] . 
                                  (isset($branches[$service_data['branch_id']]['address']) && $branches[$service_data['branch_id']]['address'] 
                                      ? ' (' . $branches[$service_data['branch_id']]['address'] . ')' 
                                      : '') 
                                : 'Không xác định';
                            echo htmlspecialchars($service_data['name'] . ' (' . $branch_info . ')'); 
                            ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="service-list text-muted mt-2">Giữ phím Ctrl để chọn nhiều dịch vụ.</div>
            </div>
            <div class="form-group">
                <label for="edit_price">Giá (VND):</label>
                <input type="number" class="form-control" id="edit_price" name="price" step="0.01" required>
            </div>
            <div class="form-group">
                <label for="edit_duration">Thời gian thực hiện (phút):</label>
                <input type="number" class="form-control" id="edit_duration" name="duration" required>
            </div>
            <div class="form-group">
                <label for="edit_valid_from">Hiệu lực từ:</label>
                <input type="date" class="form-control" id="edit_valid_from" name="valid_from" required>
            </div>
            <div class="form-group">
                <label for="edit_valid_to">Hiệu lực đến:</label>
                <input type="date" class="form-control" id="edit_valid_to" name="valid_to" required>
            </div>
            <div class="form-group">
                <label for="edit_promotions">Chính sách khuyến mãi:</label>
                <textarea class="form-control" id="edit_promotions" name="promotions" rows="2"></textarea>
            </div>
            <div class="form-group">
                <label for="edit_status">Trạng thái:</label>
                <select class="form-control" id="edit_status" name="status" required>
                    <option value="active">Đang hoạt động</option>
                    <option value="inactive">Ngừng hoạt động</option>
                    <option value="maintenance">Bảo trì</option>
                </select>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Lưu Thay Đổi</button>
                <button type="button" class="btn btn-secondary" id="cancel-edit-package-btn">Hủy</button>
            </div>
        </form>
        <?php endif; ?>
    </div>

    <div id="package-container">
        <table id="package-table">
            <thead>
                <tr>
                    <th>Tên gói</th>
                    <th>Mô tả</th>
                    <th>Dịch vụ</th>
                    <th>Chi nhánh</th>
                    <th>Giá (VND)</th>
                    <th>Thời gian (phút)</th>
                    <th>Hiệu lực từ</th>
                    <th>Hiệu lực đến</th>
                    <th>Khuyến mãi</th>
                    <th>Trạng thái</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody id="package-body">
                <?php if (!empty($packages)): ?>
                    <?php foreach ($packages as $package): ?>
                        <?php
                        $services_in_package = [];
                        $branches_in_package = [];
                        if (isset($package_services[$package['package_id']])) {
                            foreach ($package_services[$package['package_id']] as $service_id) {
                                if (isset($services[$service_id])) {
                                    $services_in_package[] = $services[$service_id]['name'];
                                    $branch_id = $services[$service_id]['branch_id'];
                                    if ($branch_id && isset($branches[$branch_id])) {
                                        $branch_display = $branches[$branch_id]['name'];
                                        if (!empty($branches[$branch_id]['address'])) {
                                            $branch_display .= ' (' . $branches[$branch_id]['address'] . ')';
                                        }
                                        if (!in_array($branch_display, $branches_in_package)) {
                                            $branches_in_package[] = $branch_display;
                                        }
                                    }
                                }
                            }
                        }
                        $status_display = $package['status'] == 'active' ? 'Đang hoạt động' : ($package['status'] == 'inactive' ? 'Ngừng hoạt động' : 'Bảo trì');
                        $status_class = $package['status'] == 'active' ? 'status-active' : ($package['status'] == 'inactive' ? 'status-inactive' : 'status-maintenance');
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($package['name']); ?></td>
                            <td><?php echo htmlspecialchars($package['description']); ?></td>
                            <td><?php echo htmlspecialchars(implode(', ', $services_in_package)); ?></td>
                            <td><?php echo htmlspecialchars(implode(', ', $branches_in_package)) ?: 'Không xác định'; ?></td>
                            <td><?php echo htmlspecialchars(number_format($package['price'], 2)); ?></td>
                            <td><?php echo htmlspecialchars($package['duration']); ?></td>
                            <td><?php echo htmlspecialchars(date('d/m/Y', strtotime($package['valid_from']))); ?></td>
                            <td><?php echo htmlspecialchars(date('d/m/Y', strtotime($package['valid_to']))); ?></td>
                            <td><?php echo htmlspecialchars($package['promotions']); ?></td>
                            <td class="<?php echo $status_class; ?>"><?php echo $status_display; ?></td>
                            <td>
                                <?php if ($role === 'admin' || $role === 'manager'): ?>
                                    <div class="action-buttons">
                                        <button class="btn btn-warning btn-sm edit-package-btn" 
                                                data-package-id="<?php echo htmlspecialchars($package['package_id']); ?>" 
                                                data-name="<?php echo htmlspecialchars($package['name']); ?>" 
                                                data-description="<?php echo htmlspecialchars($package['description']); ?>" 
                                                data-price="<?php echo htmlspecialchars($package['price']); ?>" 
                                                data-duration="<?php echo htmlspecialchars($package['duration']); ?>" 
                                                data-valid-from="<?php echo htmlspecialchars($package['valid_from']); ?>" 
                                                data-valid-to="<?php echo htmlspecialchars($package['valid_to']); ?>" 
                                                data-promotions="<?php echo htmlspecialchars($package['promotions']); ?>" 
                                                data-status="<?php echo htmlspecialchars($package['status']); ?>" 
                                                data-services="<?php echo htmlspecialchars(implode(',', $package_services[$package['package_id']] ?? [])); ?>">
                                            <i class="fas fa-edit"></i> Sửa
                                        </button>
                                        <button class="btn btn-danger btn-sm delete-package-btn" 
                                                data-package-id="<?php echo htmlspecialchars($package['package_id']); ?>">
                                            <i class="fas fa-trash"></i> Xóa
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="11">Không có gói dịch vụ.</td>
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
<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit;
    } else {
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit;
    }
}

require_once __DIR__ . '/../controllers/TreatmentController.php';

// Xử lý yêu cầu AJAX
$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? ''];
if ($isAjax) {
    $controller = new TreatmentController($conn);
    $data = $controller->handleRequest();
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

// Lấy danh sách liệu trình, chi nhánh và khách hàng từ MySQL
$treatments = [];
$branches = [];
$customers = [];
$bookings = [];
if ($conn) {
    $controller = new TreatmentController($conn);
    $treatments = $controller->getTreatments();

    $sql_branches = "SELECT branch_id, name FROM branch";
    $result_branches = $conn->query($sql_branches);
    if ($result_branches) {
        while ($row = $result_branches->fetch_assoc()) {
            $branches[$row['branch_id']] = $row['name'];
        }
    }

    $sql_customers = "SELECT customer_id, full_name FROM customer";
    $result_customers = $conn->query($sql_customers);
    if ($result_customers) {
        while ($row = $result_customers->fetch_assoc()) {
            $customers[$row['customer_id']] = $row['full_name'];
        }
    }

    // Lấy danh sách lịch đặt liệu trình
    $selected_branch_id = $_GET['branch_id'] ?? null;
    $bookings = $controller->getBookingsByBranch($selected_branch_id);
}

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Quản lý Liệu trình Điều trị';
ob_start();
?>

<!-- Thêm jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<style>
    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        font-weight: 500;
    }

    #treatment-table, #booking-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }

    #treatment-table th, #treatment-table td, #booking-table th, #booking-table td {
        border: 1px solid #ddd;
        padding: 8px;
        text-align: left;
    }

    #treatment-table th, #booking-table th {
        background-color: #f2f2f2;
    }

    #add-treatment-form, #book-treatment-form {
        display: none;
        background-color: #f9f9f9;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 5px;
        margin-top: 20px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    #add-treatment-form.active, #book-treatment-form.active {
        display: block;
    }

    textarea {
        width: 100%;
        min-height: 100px;
    }

    .new-customer-section {
        display: none;
        margin-top: 10px;
    }

    #toggle-new-customer {
        margin-bottom: 10px;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const addTreatmentBtn = document.getElementById('add-treatment-btn');
        const addTreatmentForm = document.getElementById('add-treatment-form');
        const bookTreatmentForm = document.getElementById('book-treatment-form');
        const toggleNewCustomer = document.getElementById('toggle-new-customer');
        const newCustomerSection = document.querySelector('.new-customer-section');
        const customerSelect = document.getElementById('customer_id');
        const bookTreatmentBtn = document.getElementById('book-treatment-btn');

        if (addTreatmentBtn) {
            addTreatmentBtn.addEventListener('click', function() {
                addTreatmentForm.classList.toggle('active');
                if (addTreatmentForm.classList.contains('active')) {
                    document.getElementById('treatment-action').value = 'add_treatment';
                    document.getElementById('treatment-id').value = '';
                    document.getElementById('treatment-name').value = '';
                    document.getElementById('session-count').value = '';
                    document.getElementById('session-details').value = '';
                    document.getElementById('session-duration').value = '';
                    document.getElementById('requirements').value = '';
                    document.getElementById('price').value = '';
                    document.getElementById('expected-results').value = '';
                    document.getElementById('branch_id').value = '';
                    document.querySelector('#add-treatment-form h4').textContent = 'Thêm Liệu trình Điều trị';
                    document.querySelector('#add-treatment-form button[type="submit"]').textContent = 'Thêm Liệu trình';
                }
            });
        }

        const cancelAddTreatmentBtn = document.getElementById('cancel-add-treatment-btn');
        if (cancelAddTreatmentBtn) {
            cancelAddTreatmentBtn.addEventListener('click', function() {
                addTreatmentForm.classList.remove('active');
            });
        }

        const cancelBookTreatmentBtn = document.getElementById('cancel-book-treatment-btn');
        if (cancelBookTreatmentBtn) {
            cancelBookTreatmentBtn.addEventListener('click', function() {
                bookTreatmentForm.classList.remove('active');
                newCustomerSection.style.display = 'none';
                customerSelect.disabled = false;
                document.getElementById('new_customer_name').value = '';
                document.getElementById('new_customer_email').value = '';
                document.getElementById('new_customer_phone').value = '';
                document.getElementById('membership_level').value = 'regular';
                document.getElementById('customer_type').value = 'retail';
            });
        }

        const addTreatmentFormSubmit = document.getElementById('add-treatment-form-submit');
        if (addTreatmentFormSubmit) {
            addTreatmentFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(document.getElementById('add-treatment-form-submit'));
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

        const bookTreatmentFormSubmit = document.getElementById('book-treatment-form-submit');
        if (bookTreatmentFormSubmit) {
            bookTreatmentFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();

                // Validate thủ công cho các trường trong new-customer-section
                const toggleNewCustomerChecked = toggleNewCustomer.checked;
                if (toggleNewCustomerChecked) {
                    const newCustomerName = document.getElementById('new_customer_name').value.trim();
                    const newCustomerEmail = document.getElementById('new_customer_email').value.trim();
                    const newCustomerPhone = document.getElementById('new_customer_phone').value.trim();
                    const membershipLevel = document.getElementById('membership_level').value;
                    const customerType = document.getElementById('customer_type').value;

                    if (!newCustomerName) {
                        alert('Vui lòng nhập tên khách hàng mới.');
                        return;
                    }
                    if (!newCustomerEmail) {
                        alert('Vui lòng nhập email khách hàng mới.');
                        return;
                    }
                    if (!newCustomerPhone) {
                        alert('Vui lòng nhập số điện thoại khách hàng mới.');
                        return;
                    }
                    if (!membershipLevel) {
                        alert('Vui lòng chọn cấp độ thành viên.');
                        return;
                    }
                    if (!customerType) {
                        alert('Vui lòng chọn loại khách hàng.');
                        return;
                    }
                }

                const formData = new FormData(document.getElementById('book-treatment-form-submit'));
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

        document.querySelectorAll('.delete-treatment-btn').forEach(button => {
            button.addEventListener('click', function() {
                const treatmentId = this.getAttribute('data-treatment-id');
                if (confirm('Bạn có chắc muốn xóa liệu trình này?')) {
                    const formData = new FormData();
                    formData.append('action', 'delete_treatment');
                    formData.append('treatment_id', treatmentId);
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
            });
        });

        document.querySelectorAll('.edit-treatment-btn').forEach(button => {
            button.addEventListener('click', function() {
                const treatmentId = this.getAttribute('data-treatment-id');
                const name = this.getAttribute('data-name');
                const sessionCount = this.getAttribute('data-session-count');
                const sessionDetails = this.getAttribute('data-session-details');
                const sessionDuration = this.getAttribute('data-session-duration');
                const requirements = this.getAttribute('data-requirements');
                const price = this.getAttribute('data-price');
                const expectedResults = this.getAttribute('data-expected-results');
                const branchId = this.getAttribute('data-branch-id');

                addTreatmentForm.classList.add('active');
                document.getElementById('treatment-action').value = 'edit_treatment';
                document.getElementById('treatment-id').value = treatmentId;
                document.getElementById('treatment-name').value = name;
                document.getElementById('session-count').value = sessionCount;
                document.getElementById('session-details').value = sessionDetails;
                document.getElementById('session-duration').value = sessionDuration;
                document.getElementById('requirements').value = requirements;
                document.getElementById('price').value = price;
                document.getElementById('expected-results').value = expectedResults;
                document.getElementById('branch_id').value = branchId;
                document.querySelector('#add-treatment-form h4').textContent = 'Chỉnh sửa Liệu trình';
                document.querySelector('#add-treatment-form button[type="submit"]').textContent = 'Lưu Thay đổi';
            });
        });

        if (bookTreatmentBtn) {
            bookTreatmentBtn.addEventListener('click', function() {
                bookTreatmentForm.classList.add('active');
                const minDate = new Date().toISOString().slice(0, 16);
                document.getElementById('booking_date').min = minDate;
                document.getElementById('booking_date').value = '';
                newCustomerSection.style.display = 'none';
                customerSelect.disabled = false;
                document.getElementById('new_customer_name').value = '';
                document.getElementById('new_customer_email').value = '';
                document.getElementById('new_customer_phone').value = '';
                document.getElementById('membership_level').value = 'regular';
                document.getElementById('customer_type').value = 'retail';
            });
        }

        if (toggleNewCustomer) {
            toggleNewCustomer.addEventListener('change', function() {
                if (this.checked) {
                    newCustomerSection.style.display = 'block';
                    customerSelect.disabled = true;
                    customerSelect.value = '';
                } else {
                    newCustomerSection.style.display = 'none';
                    customerSelect.disabled = false;
                }
            });
        }

        const treatmentSelect = document.getElementById('book-treatment-id');
        const branchSelect = document.getElementById('book-branch-id');
        if (treatmentSelect && branchSelect) {
            treatmentSelect.addEventListener('change', function() {
                const selectedTreatmentId = this.value;
                const selectedTreatment = Array.from(this.options).find(option => option.value === selectedTreatmentId);
                if (selectedTreatment) {
                    const branchId = selectedTreatment.getAttribute('data-branch-id');
                    branchSelect.value = branchId;
                }
            });
        }

        // Xử lý nút Check-in
        document.querySelectorAll('.check-in-btn').forEach(button => {
            button.addEventListener('click', function() {
                const bookingId = this.getAttribute('data-booking-id');
                if (confirm('Xác nhận check-in cho buổi này?')) {
                    const formData = new FormData();
                    formData.append('action', 'check_in');
                    formData.append('booking_id', bookingId);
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
            });
        });

        // Xử lý lọc theo chi nhánh
        const branchFilter = document.getElementById('branch-filter');
        if (branchFilter) {
            branchFilter.addEventListener('change', function() {
                const branchId = this.value;
                const url = new URL(window.location.href);
                if (branchId) {
                    url.searchParams.set('branch_id', branchId);
                } else {
                    url.searchParams.delete('branch_id');
                }
                window.location.href = url.toString();
            });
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

    <h2><i class="fas fa-list-alt me-2"></i> Quản lý Liệu trình Điều trị</h2>

    <div class="mb-4">
        <button class="btn btn-primary me-2" id="add-treatment-btn"><i class="fas fa-plus"></i> Thêm Liệu trình</button>
        <button class="btn btn-success" id="book-treatment-btn"><i class="fas fa-calendar-alt"></i> Đặt Lịch</button>
    </div>

    <div id="add-treatment-form">
        <h4>Thêm Liệu trình Điều trị</h4>
        <form id="add-treatment-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" id="treatment-action" value="add_treatment">
            <input type="hidden" name="treatment_id" id="treatment-id">

            <div class="form-group">
                <label for="treatment-name">Tên Liệu trình:</label>
                <input type="text" class="form-control" id="treatment-name" name="name" placeholder="Nhập tên liệu trình (VD: Liệu trình trị mụn)" required>
            </div>

            <div class="form-group">
                <label for="session-count">Số buổi điều trị:</label>
                <input type="number" class="form-control" id="session-count" name="session_count" placeholder="Nhập số buổi (VD: 5)" min="1" required>
            </div>

            <div class="form-group">
                <label for="session-details">Chi tiết từng buổi:</label>
                <textarea class="form-control" id="session-details" name="session_details" placeholder="Nhập chi tiết từng buổi (VD: Buổi 1: Làm sạch da...)" required></textarea>
            </div>

            <div class="form-group">
                <label for="session-duration">Thời gian mỗi buổi (phút):</label>
                <input type="number" class="form-control" id="session-duration" name="session_duration" placeholder="Nhập thời gian (VD: 60)" min="15" required>
            </div>

            <div class="form-group">
                <label for="requirements">Yêu cầu và hướng dẫn:</label>
                <textarea class="form-control" id="requirements" name="requirements" placeholder="Nhập yêu cầu (VD: Không trang điểm trước khi đến...)"></textarea>
            </div>

            <div class="form-group">
                <label for="price">Giá liệu trình (VNĐ):</label>
                <input type="number" class="form-control" id="price" name="price" placeholder="Nhập giá (VD: 1500000)" min="0" step="1000" required>
            </div>

            <div class="form-group">
                <label for="expected-results">Hiệu quả mong đợi:</label>
                <textarea class="form-control" id="expected-results" name="expected_results" placeholder="Nhập hiệu quả (VD: Giảm mụn rõ rệt...)"></textarea>
            </div>

            <div class="form-group">
                <label for="branch_id">Chi nhánh:</label>
                <select class="form-control" id="branch_id" name="branch_id" required>
                    <?php foreach ($branches as $branch_id => $branch_name): ?>
                        <option value="<?php echo htmlspecialchars($branch_id); ?>">
                            <?php echo htmlspecialchars($branch_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Thêm Liệu trình</button>
                <button type="button" class="btn btn-secondary" id="cancel-add-treatment-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="book-treatment-form">
        <h4>Đặt Lịch Liệu trình</h4>
        <form id="book-treatment-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" value="book_treatment">

            <div class="form-group">
                <label for="book-treatment-id">Liệu trình:</label>
                <select class="form-control" id="book-treatment-id" name="treatment_id" required>
                    <option value="">Chọn liệu trình</option>
                    <?php foreach ($treatments as $treatment): ?>
                        <option value="<?php echo htmlspecialchars($treatment['treatment_id']); ?>" 
                                data-branch-id="<?php echo htmlspecialchars($treatment['branch_id']); ?>">
                            <?php echo htmlspecialchars($treatment['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="book-branch-id">Chi nhánh:</label>
                <select class="form-control" id="book-branch-id" name="branch_id" required>
                    <?php foreach ($branches as $branch_id => $branch_name): ?>
                        <option value="<?php echo htmlspecialchars($branch_id); ?>">
                            <?php echo htmlspecialchars($branch_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="customer_id">Khách hàng:</label>
                <select class="form-control" id="customer_id" name="customer_id">
                    <option value="">Chọn khách hàng hoặc thêm mới</option>
                    <?php foreach ($customers as $customer_id => $customer_name): ?>
                        <option value="<?php echo htmlspecialchars($customer_id); ?>">
                            <?php echo htmlspecialchars($customer_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>
                    <input type="checkbox" id="toggle-new-customer"> Thêm khách hàng mới
                </label>
            </div>

            <div class="new-customer-section">
                <div class="form-group">
                    <label for="new_customer_name">Tên khách hàng mới:</label>
                    <input type="text" class="form-control" id="new_customer_name" name="new_customer_name" placeholder="Nhập tên khách hàng">
                </div>
                <div class="form-group">
                    <label for="new_customer_email">Email khách hàng mới:</label>
                    <input type="email" class="form-control" id="new_customer_email" name="new_customer_email" placeholder="Nhập email khách hàng">
                </div>
                <div class="form-group">
                    <label for="new_customer_phone">Số điện thoại:</label>
                    <input type="tel" class="form-control" id="new_customer_phone" name="new_customer_phone" placeholder="Nhập số điện thoại (VD: 0905123456)">
                </div>
                <div class="form-group">
                    <label for="membership_level">Cấp độ thành viên:</label>
                    <select class="form-control" id="membership_level" name="membership_level">
                        <option value="regular">Regular</option>
                        <option value="silver">Silver</option>
                        <option value="gold">Gold</option>
                        <option value="diamond">Diamond</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="customer_type">Loại khách hàng:</label>
                    <select class="form-control" id="customer_type" name="customer_type">
                        <option value="retail">Retail</option>
                        <option value="vip">VIP</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="booking_date">Ngày đặt lịch (Buổi đầu tiên):</label>
                <input type="datetime-local" class="form-control" id="booking_date" name="booking_date" required>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-calendar-alt"></i> Đặt Lịch</button>
                <button type="button" class="btn btn-secondary" id="cancel-book-treatment-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="treatment-container">
        <h3>Danh sách Liệu trình</h3>
        <table id="treatment-table">
            <thead>
                <tr>
                    <th>Mã Liệu trình</th>
                    <th>Tên Liệu trình</th>
                    <th>Số buổi</th>
                    <th>Chi tiết từng buổi</th>
                    <th>Thời gian mỗi buổi</th>
                    <th>Yêu cầu</th>
                    <th>Giá (VNĐ)</th>
                    <th>Hiệu quả mong đợi</th>
                    <th>Chi nhánh</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($treatments)): ?>
                    <?php foreach ($treatments as $treatment): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($treatment['treatment_id']); ?></td>
                            <td><?php echo htmlspecialchars($treatment['name']); ?></td>
                            <td><?php echo htmlspecialchars($treatment['session_count']); ?></td>
                            <td><pre><?php echo htmlspecialchars($treatment['session_details']); ?></pre></td>
                            <td><?php echo htmlspecialchars($treatment['session_duration']); ?> phút</td>
                            <td><?php echo htmlspecialchars($treatment['requirements']); ?></td>
                            <td><?php echo number_format($treatment['price'], 0, ',', '.'); ?></td>
                            <td><?php echo htmlspecialchars($treatment['expected_results']); ?></td>
                            <td><?php echo htmlspecialchars($treatment['branch_name']); ?></td>
                            <td>
                                <button class="btn btn-warning btn-sm edit-treatment-btn me-1" 
                                        data-treatment-id="<?php echo htmlspecialchars($treatment['treatment_id']); ?>"
                                        data-name="<?php echo htmlspecialchars($treatment['name']); ?>"
                                        data-session-count="<?php echo htmlspecialchars($treatment['session_count']); ?>"
                                        data-session-details="<?php echo htmlspecialchars($treatment['session_details']); ?>"
                                        data-session-duration="<?php echo htmlspecialchars($treatment['session_duration']); ?>"
                                        data-requirements="<?php echo htmlspecialchars($treatment['requirements']); ?>"
                                        data-price="<?php echo htmlspecialchars($treatment['price']); ?>"
                                        data-expected-results="<?php echo htmlspecialchars($treatment['expected_results']); ?>"
                                        data-branch-id="<?php echo htmlspecialchars($treatment['branch_id']); ?>">Sửa</button>
                                <button class="btn btn-danger btn-sm delete-treatment-btn me-1" 
                                        data-treatment-id="<?php echo htmlspecialchars($treatment['treatment_id']); ?>">Xóa</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10">Không có liệu trình nào.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div id="booking-container" class="mt-5">
        <h3>Lịch Đặt Liệu trình</h3>
        <div class="form-group">
            <label for="branch-filter">Lọc theo Chi nhánh:</label>
            <select class="form-control" id="branch-filter">
                <option value="">Tất cả chi nhánh</option>
                <?php foreach ($branches as $branch_id => $branch_name): ?>
                    <option value="<?php echo htmlspecialchars($branch_id); ?>" <?php echo $selected_branch_id == $branch_id ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($branch_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <table id="booking-table">
            <thead>
                <tr>
                    <th>Mã Đặt Lịch</th>
                    <th>Tên Liệu trình</th>
                    <th>Khách hàng</th>
                    <th>Ngày Đặt (Buổi đầu tiên)</th>
                    <th>Chi nhánh</th>
                    <th>Trạng thái</th>
                    <th>Tiến độ (Hoàn thành/Tổng số buổi)</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($bookings)): ?>
                    <?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($booking['booking_id']); ?></td>
                            <td><?php echo htmlspecialchars($booking['treatment_name']); ?></td>
                            <td><?php echo htmlspecialchars($booking['customer_name']); ?></td>
                            <td><?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($booking['booking_date']))); ?></td>
                            <td><?php echo htmlspecialchars($booking['branch_name']); ?></td>
                            <td><?php echo htmlspecialchars($booking['status']); ?></td>
                            <td><?php echo htmlspecialchars($booking['completed_sessions'] . '/' . $booking['session_count']); ?></td>
                            <td>
                                <?php if ($booking['completed_sessions'] < $booking['session_count']): ?>
                                    <button class="btn btn-success btn-sm check-in-btn me-1" 
                                            data-booking-id="<?php echo htmlspecialchars($booking['booking_id']); ?>">Check-in</button>
                                <?php else: ?>
                                    <span class="text-success">Hoàn thành</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8">Không có lịch đặt nào.</td>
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
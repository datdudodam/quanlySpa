<?php
require_once __DIR__ . '/../config/config.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager', 'receptionist'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.',
            'csrf_token' => $_SESSION['csrf_token'],
            'redirect' => BASE_URL . '/views/login_view.php'
        ]);
        exit();
    } else {
        error_log("Truy cập không được phép bởi: " . ($_SESSION['username'] ?? 'khách') . " với vai trò: " . ($_SESSION['role'] ?? 'không xác định'));
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit();
    }
}

if ($_SESSION['role'] === 'storekeeper') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Thủ kho không có quyền truy cập.', 'csrf_token' => $_SESSION['csrf_token']]);
        exit();
    } else {
        error_log("Thủ kho truy cập không được phép: " . $_SESSION['username']);
        header("Location: " . BASE_URL . "/views/error.php");
        exit();
    }
}

if (in_array($_SESSION['role'], ['manager', 'receptionist']) && !isset($_SESSION['branch_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Không tìm thấy chi nhánh cho tài khoản.', 'csrf_token' => $_SESSION['csrf_token']]);
        exit();
    } else {
        error_log("Không có chi nhánh: " . $_SESSION['username']);
        header("Location: " . BASE_URL . "/views/error.php");
        exit();
    }
}

require_once __DIR__ . '/../controllers/AppointmentController.php';

$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'], 'appointments' => []];
if ($isAjax) {
    $controller = new AppointmentController($conn);
    $action = $_POST['action'] ?? '';

    header('Content-Type: application/json');
    try {
        switch ($action) {
            case 'search_customer':
                echo json_encode($controller->searchCustomers($_POST['term'] ?? ''));
                break;
            case 'search_service':
                $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
                echo json_encode($controller->searchServices($_POST['term'] ?? '', $branch_id));
                break;
            case 'search_package':
                $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
                echo json_encode($controller->searchPackages($_POST['term'] ?? '', $branch_id));
                break;
            case 'search_treatment':
                $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
                echo json_encode($controller->searchTreatments($_POST['term'] ?? '', $branch_id));
                break;
            case 'filter_appointments':
                $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
                $response = $controller->filterAppointments($branch_id, $_POST['status'] ?? '', $_POST['payment_status'] ?? '');
                echo json_encode($response);
                break;
            case 'search_appointments':
                $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
                echo json_encode([
                    'appointments' => $controller->searchAppointments($_POST['term'] ?? '', $branch_id),
                    'csrf_token' => $_SESSION['csrf_token']
                ]);
                break;
            case 'suggest_employees':
                $service_ids = $_POST['service_ids'] ?? [];
                $package_ids = $_POST['package_ids'] ?? [];
                $treatment_ids = $_POST['treatment_ids'] ?? [];
                $appointment_time = $_POST['appointment_time'] ?? '';
                $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
                echo json_encode($controller->suggestEmployees($service_ids, $package_ids, $treatment_ids, $appointment_time, $branch_id));
                break;
            case 'get_working_hours':
                $branch_id = $_POST['branch_id'] ?? (in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : '');
                echo json_encode($controller->getWorkingHours($branch_id, $_POST['date'] ?? ''));
                break;
            case 'get_history':
                echo json_encode($controller->getActionHistory($_POST['appointment_id'] ?? ''));
                break;
            case 'add_service_appointment':
            case 'add_package_appointment':
            case 'add_treatment_appointment':
            case 'edit_service_appointment':
            case 'edit_package_appointment':
            case 'edit_treatment_appointment':
            case 'delete_appointment':
            case 'process_payment':
            case 'get_appointment_details':
                echo json_encode($controller->handleRequest());
                break;
            default:
                echo json_encode(['error' => 'Hành động không hợp lệ: ' . htmlspecialchars($action), 'csrf_token' => $_SESSION['csrf_token']]);
        }
    } catch (Exception $e) {
        error_log("Lỗi AJAX: " . $e->getMessage());
        echo json_encode(['error' => 'Lỗi: ' . $e->getMessage(), 'csrf_token' => $_SESSION['csrf_token']]);
    }
    exit();
}

$branches = [];
if ($conn) {
    $sql_branches = "SELECT branch_id, name FROM branch";
    $result_branches = $conn->query($sql_branches);
    if ($result_branches) {
        while ($row = $result_branches->fetch_assoc()) {
            $branches[$row['branch_id']] = $row['name'];
        }
    } else {
        error_log("Lỗi truy vấn chi nhánh: " . $conn->error);
    }
}

$appointments = [];
$controller = new AppointmentController($conn);
if ($conn) {
    $sql_appointments = "SELECT a.appointment_id, a.customer_id, c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
               GROUP_CONCAT(DISTINCT s.name SEPARATOR ', ') AS service_name, SUM(s.price) AS service_price,
               GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS package_name, SUM(p.price) AS package_price,
               GROUP_CONCAT(DISTINCT t.name SEPARATOR ', ') AS treatment_name, SUM(t.price) AS treatment_price,
               a.branch_id, a.appointment_time, a.quantity, a.status, a.note,
               pay.payment_id, pay.amount, pay.payment_date, pay.payment_method, pay.status AS payment_status_raw, pay.note AS payment_note, pay.discount,
               b.name AS branch_name, b.address AS branch_address, b.phone AS branch_phone, b.email AS branch_email,
               GROUP_CONCAT(DISTINCT CONCAT(e.first_name, ' ', e.last_name) SEPARATOR ', ') AS employee_name
        FROM appointment a
        LEFT JOIN customer c ON a.customer_id = c.customer_id
        LEFT JOIN appointment_services asv ON a.appointment_id = asv.appointment_id
        LEFT JOIN service s ON asv.service_id = s.service_id
        LEFT JOIN appointment_packages ap ON a.appointment_id = ap.appointment_id
        LEFT JOIN service_package p ON ap.package_id = p.package_id
        LEFT JOIN appointment_treatment atp ON a.appointment_id = atp.appointment_id
        LEFT JOIN treatment t ON atp.treatment_id = t.treatment_id
        LEFT JOIN payment pay ON a.appointment_id = pay.appointment_id
        LEFT JOIN branch b ON a.branch_id = b.branch_id
        LEFT JOIN employee e ON e.employee_id IN (
            asv.employee_id,
            ap.employee_id,
            atp.employee_id
        )
        WHERE 1=1";
    $params = [];
    $types = '';
    if (!empty($_POST['start_date']) && !empty($_POST['end_date'])) {
        $sql_appointments .= " AND a.appointment_time BETWEEN ? AND ?";
        $params[] = $_POST['start_date'] . ' 00:00:00';
        $params[] = $_POST['end_date'] . ' 23:59:59';
        $types .= 'ss';
    }
    if (!empty($_POST['status'])) {
        $sql_appointments .= " AND a.status = ?";
        $params[] = $_POST['status'];
        $types .= 's';
    }
    if ($_SESSION['role'] !== 'admin' && isset($_SESSION['branch_id'])) {
        $sql_appointments .= " AND a.branch_id = ?";
        $params[] = $_SESSION['branch_id'];
        $types .= 'i';
    }
    if ($_SESSION['role'] === 'admin' && !empty($_POST['branch_id'])) {
        $sql_appointments .= " AND a.branch_id = ?";
        $params[] = $_POST['branch_id'];
        $types .= 'i';
    }
   $sql_appointments .= " GROUP BY a.appointment_id ORDER BY a.appointment_id DESC";

    $stmt = $conn->prepare($sql_appointments);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $appointments = [];
    while ($row = $result->fetch_assoc()) {
        $row['payment_status'] = $row['payment_status_raw'] ?: ($row['status'] === 'cancelled' ? 'Không xác định' : 'pending');
        $row['branch_name'] = $row['branch_name'] ?: 'N/A';
        $row['branch_address'] = $row['branch_address'] ?: 'N/A';
        $row['branch_phone'] = $row['branch_phone'] ?: 'N/A';
        $row['branch_email'] = $row['branch_email'] ?: 'support@spa.com';
        $row['employee_name'] = $row['employee_name'] ?: 'Không xác định';
        $appointments[] = $row;
    }
}

function determinePaymentStatus($paymentStatusRaw, $appointmentStatus) {
    if ($paymentStatusRaw) {
        return $paymentStatusRaw;
    }
    if ($appointmentStatus === 'cancelled') {
        return 'Không xác định';
    }
    return 'pending';
}

$csrf_token = $_SESSION['csrf_token'];

function mapStatusToVietnamese($status) {
    $statusMap = [
        'scheduled' => 'Đã đặt',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy',
        'rescheduled' => 'Đã dời',
        'pending' => 'Đang chờ',
        '' => 'Không xác định'
    ];
    return $statusMap[$status] ?? $status;
}

function mapPaymentStatusToVietnamese($payment_status) {
    $paymentStatusMap = [
        'completed' => 'Đã thanh toán',
        'pending' => 'Chưa thanh toán',
        'failed' => 'Thất bại',
        '' => 'Chưa xác định'
    ];
    return $paymentStatusMap[$payment_status] ?? $payment_status;
}

$title = 'Quản lý Đặt lịch';
ob_start();
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
<link rel="stylesheet" href="https://code.jquery.com/ui/1.12.1/themes/base/jquery-ui.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/toastify-js/src/toastify.min.css">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/luxon@3.4.4/build/global/luxon.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.12.1/jquery-ui.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/toastify-js"></script>

<style>
    .form-group { margin-bottom: 15px; }
    .form-group label { font-weight: 500; }
    #appointment-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    #appointment-table th, #appointment-table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    #appointment-table th { background-color: #f2f2f2; }
    #add-appointment-form, #payment-form { display: none; background-color: #f9f9f9; padding: 20px; border: 1px solid #ddd; border-radius: 5px; margin-top: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    #add-appointment-form.active, #payment-form.active { display: block; }
    .ui-autocomplete { max-height: 200px; overflow-y: auto; overflow-x: hidden; z-index: 1000 !important; }
    .status-scheduled { color: #007bff !important; font-weight: bold !important; }
    .status-completed { color: #28a745 !important; font-weight: bold !important; }
    .status-cancelled { color: #dc3545 !important; font-weight: bold !important; }
    .status-rescheduled { color: #ffc107 !important; font-weight: bold !important; }
    .status-pending { color: #6c757d !important; font-weight: bold !important; }
    .status-not_defined { color: #6c757d !important; font-weight: bold !important; }
    .payment-completed { color: #28a745 !important; font-weight: bold !important; }
    .payment-pending { color: #ffc107 !important; font-weight: bold !important; }
    .payment-failed { color: #dc3545 !important; font-weight: bold !important; }
    .payment-not_defined { color: #6c757d !important; font-weight: bold !important; }
    .modal-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        z-index: 1000;
    }
    .modal-overlay.active {
        display: block;
    }
    #payment-form {
        display: none;
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        background: #ffffff;
        padding: 25px;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
        max-width: 550px;
        width: 90%;
        z-index: 1001;
        font-family: Arial, sans-serif;
        max-height: 80vh;
        overflow-y: auto;
        opacity: 0;
        transition: opacity 0.3s, transform 0.3s;
    }
    #payment-form.active {
        display: block;
        opacity: 1;
        transform: translate(-50%, -50%) scale(1);
    }
    #payment-form h4 {
        font-size: 1.6rem;
        color: #2c3e50;
        margin-bottom: 20px;
        text-align: center;
        font-weight: 600;
    }
    #payment-form .close-btn {
        position: absolute;
        top: 10px;
        right: 15px;
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #7f8c8d;
        cursor: pointer;
        transition: color 0.2s;
    }
    #payment-form .close-btn:hover {
        color: #e74c3c;
    }
    #appointment-info {
        background: #f8fafc;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 25px;
        border: 1px solid #e2e8f0;
    }
    #appointment-info h5 {
        font-size: 1.2rem;
        color: #34495e;
        margin-bottom: 12px;
        font-weight: 500;
    }
    #appointment-info-content p {
        margin: 8px 0;
        font-size: 1rem;
        color: #475569;
        display: flex;
        align-items: center;
    }
    #appointment-info-content p strong {
        color: #2c3e50;
        width: 110px;
        font-weight: 500;
        display: inline-block;
    }
    #appointment-info-content p i {
        margin-right: 8px;
        color: #3498db;
    }
    #appointment-info-content p .price {
        color: #e67e22;
        margin-left: 10px;
        font-weight: 500;
    }
    .form-group {
        margin-bottom: 20px;
    }
    .form-group label {
        font-size: 1rem;
        color: #2c3e50;
        margin-bottom: 6px;
        display: block;
        font-weight: 500;
    }
    .form-group input,
    .form-group select,
    .form-group textarea {
        width: 100%;
        padding: 10px;
        border: 1px solid #d1d9e6;
        border-radius: 6px;
        font-size: 1rem;
        color: #333;
        background: #fff;
        transition: border-color 0.2s;
    }
    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
        border-color: #3498db;
        outline: none;
    }
    .form-group input[readonly] {
        background: #f1f5f9;
        cursor: not-allowed;
    }
    .form-group .text-danger {
        font-size: 0.9rem;
        margin-left: 5px;
    }
    .amount-group {
        display: none;
    }
    .amount-group.active {
        display: block;
    }
    .transfer-details,
    .credit-card-details {
        display: none;
        padding: 10px;
        background: #f8fafc;
        border-radius: 6px;
        border: 1px solid #e2e8f0;
        margin-bottom: 15px;
    }
    .transfer-details.active,
    .credit-card-details.active {
        display: block;
    }
    .qr-code img {
        max-width: 120px;
        margin-top: 10px;
        border-radius: 4px;
    }
    .form-group .btn {
        padding: 12px 24px;
        font-size: 1rem;
        border-radius: 6px;
        border: none;
        cursor: pointer;
        transition: background 0.2s;
    }
    .btn-primary {
        background: #3498db;
        color: #fff;
        margin-right: 10px;
    }
    .btn-primary:hover {
        background: #2980b9;
    }
    .btn-secondary {
        background: #95a5a6;
        color: #fff;
    }
    .btn-secondary:hover {
        background: #7f8c8d;
    }
    .currency-display::after {
        content: attr(data-display);
        color: #475569;
        margin-left: 10px;
        font-size: 0.9rem;
    }
    @media (max-width: 576px) {
        #payment-form {
            width: 95%;
            padding: 15px;
        }
        #appointment-info-content p strong {
            width: 100px;
        }
        #appointment-info-content p .price {
            display: block;
            margin-left: 118px; /* Align with text */
        }
        .form-group .btn {
            width: 100%;
            margin-bottom: 10px;
        }
        .btn-primary {
            margin-right: 0;
        }
    }
    .btn i { margin-right: 5px; }
    .transfer-details, .credit-card-details { display: none; }
    .transfer-details.active, .credit-card-details.active { display: block; }
    .qr-code { margin-top: 10px; text-align: center; }
    .qr-code img { max-width: 200px; max-height: 200px; }
    .search-group { display: flex; align-items: center; gap: 10px; margin-bottom: 15px; }
    .search-group input { flex: 1; }
    .appointment-type { margin-bottom: 15px; }
    .appointment-type label { margin-right: 15px; }
    .service-item, .package-item { margin-bottom: 10px; padding: 10px; border: 1px solid #ddd; border-radius: 5px; }
    .remove-item { color: #dc3545; cursor: pointer; margin-left: 10px; }
    #loading { display: none; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 9999; }
</style>

<div class="container mt-4">
    <h2 class="mb-4"><?php echo htmlspecialchars($title); ?></h2>

    <div class="row mb-4">
        <div class="col-md-12">
            <div class="search-group">
                <input type="text" id="search-input" class="form-control" placeholder="Tìm kiếm theo số điện thoại hoặc email khách hàng...">
                <button id="search-button" class="btn btn-primary"><i class="fas fa-search"></i> Tìm kiếm</button>
            </div>
            <div class="row">
                <?php if ($_SESSION['role'] === 'admin') { ?>
                    <div class="col-md-4">
                        <label for="branch_filter" class="form-label"><strong>Chọn chi nhánh:</strong></label>
                        <select id="branch_filter" class="form-control">
                            <option value="">Tất cả chi nhánh</option>
                            <?php foreach ($branches as $branch_id => $branch_name) { ?>
                                <option value="<?php echo htmlspecialchars($branch_id); ?>">
                                    <?php echo htmlspecialchars($branch_name); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                <?php } ?>
                <div class="col-md-4">
                    <label for="branch_filter" class="form-label"><strong>Trạng thái lịch hẹn:</strong></label>
                    <select id="status_filter" class="form-control">
                        <option value="">Tất cả trạng thái</option>
                        <option value="scheduled">Đã đặt</option>
                        <option value="completed">Hoàn thành</option>
                        <option value="cancelled">Đã hủy</option>
                        <option value="rescheduled">Đã dời</option>
                        <option value="pending">Đang chờ</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="branch_filter" class="form-label"><strong>Trạng thái thanh toán:</strong></label>
                    <select id="payment_status_filter" class="form-control">
                        <option value="">Tất cả trạng thái thanh toán</option>
                        <option value="completed">Đã thanh toán</option>
                        <option value="pending">Chưa thanh toán</option>
                        <option value="failed">Thất bại</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <button id="add-appointment-btn" class="btn btn-primary mb-3">
        <i class="fas fa-plus"></i> Thêm Lịch hẹn
    </button>

    <div id="add-appointment-form" class="form-container">
        <h4>Thêm Lịch hẹn Mới</h4>
        <form id="appointment-form">
            <input type="hidden" id="appointment-id" name="appointment_id" value="">
            <input type="hidden" id="appointment-action" name="action" value="add_service_appointment">
            <input type="hidden" id="csrf_token" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <?php if ($_SESSION['role'] === 'admin') { ?>
                <div class="form-group">
                    <label for="branch_id">Chi nhánh <span class="text-danger">*</span></label>
                    <select id="branch_id" name="branch_id" class="form-control" required>
                        <option value="">Chọn chi nhánh</option>
                        <?php foreach ($branches as $branch_id => $branch_name) { ?>
                            <option value="<?php echo htmlspecialchars($branch_id); ?>">
                                <?php echo htmlspecialchars($branch_name); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>
            <?php } ?>
            <div class="form-group appointment-type">
                <label><input type="radio" name="appointment_type" value="service" id="appointment-type-service" checked> Dịch vụ</label>
                <label><input type="radio" name="appointment_type" value="package" id="appointment-type-package"> Gói dịch vụ</label>
                <label><input type="radio" name="appointment_type" value="treatment" id="appointment-type-treatment"> Liệu trình</label>
            </div>
            <div class="form-group">
                <label for="customer_name">Tên khách hàng <span class="text-danger">*</span></label>
                <input type="text" id="customer_name" name="customer_name" class="form-control" required>
                <input type="hidden" id="customer_id" name="customer_id">
            </div>
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="customer_phone">Số điện thoại</label>
                        <input type="text" id="customer_phone" name="customer_phone" class="form-control">
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="customer_email">Email</label>
                        <input type="email" id="customer_email" name="customer_email" class="form-control">
                    </div>
                </div>
            </div>
            <div id="service-fields">
                <div id="service-items">
                    <div class="service-item">
                        <div class="form-group">
                            <label for="service_name_0">Dịch vụ <span class="text-danger">*</span></label>
                            <input type="text" id="service_name_0" class="form-control service-name" placeholder="Tìm kiếm dịch vụ...">
                            <input type="hidden" id="service_id_0" name="services[0][service_id]">
                        </div>
                        <div class="form-group">
                            <label for="service_employee_0">Nhân viên thực hiện</label>
                            <select id="service_employee_0" name="services[0][employee_id]" class="form-control">
                                <option value="">Chọn nhân viên</option>
                            </select>
                            <span class="remove-item" style="display: none;">Xóa</span>
                        </div>
                    </div>
                </div>
                <button type="button" id="add-service-btn" class="btn btn-secondary"><i class="fas fa-plus"></i> Thêm Dịch vụ</button>
            </div>
            <div id="package-fields" style="display: none;">
                <div id="package-items">
                    <div class="package-item">
                        <div class="form-group">
                            <label for="package_name_0">Gói dịch vụ <span class="text-danger">*</span></label>
                            <input type="text" id="package_name_0" class="form-control package-name" placeholder="Tìm kiếm gói dịch vụ...">
                            <input type="hidden" id="package_id_0" name="packages[0][package_id]">
                        </div>
                        <div class="form-group">
                            <label for="package_employee_0">Nhân viên thực hiện</label>
                            <select id="package_employee_0" name="packages[0][employee_id]" class="form-control">
                                <option value="">Chọn nhân viên</option>
                            </select>
                            <span class="remove-item" style="display: none;">Xóa</span>
                        </div>
                    </div>
                </div>
                <button type="button" id="add-package-btn" class="btn btn-secondary"><i class="fas fa-plus"></i> Thêm Gói dịch vụ</button>
            </div>
            <div id="treatment-fields" style="display: none;">
                <div id="treatment-items">
                    <div class="form-group">
                        <label for="treatment_name">Liệu trình <span class="text-danger">*</span></label>
                        <input type="text" id="treatment_name" class="form-control" placeholder="Tìm kiếm liệu trình...">
                        <input type="hidden" id="treatment_id" name="treatments[0][treatment_id]">
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="appointment_time">Thời gian <span class="text-danger">*</span></label>
                        <input type="datetime-local" id="appointment_time" name="appointment_time" class="form-control" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label for="quantity">Số lượng <span class="text-danger">*</span></label>
                        <input type="number" id="quantity" name="quantity" class="form-control" min="1" value="1" required>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label for="status">Trạng thái <span class="text-danger">*</span></label>
                <select id="status" name="status" class="form-control" required>
                    <option value="scheduled">Đã đặt</option>
                    <option value="completed">Hoàn thành</option>
                    <option value="cancelled">Đã hủy</option>
                    <option value="rescheduled">Đã dời</option>
                    <option value="pending">Đang chờ</option>
                </select>
            </div>
            <div class="form-group">
                <label for="note">Ghi chú</label>
                <textarea id="note" name="note" class="form-control" rows="4"></textarea>
            </div>
            <div class="form-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Thêm Lịch hẹn</button>
                <button type="button" id="cancel-add-appointment-btn" class="btn btn-secondary"><i class="fas fa-times"></i> Hủy</button>
            </div>
        </form>
    </div>

    <div class="modal-overlay"></div>
<div id="payment-form" class="form-container">
    <button type="button" class="close-btn">×</button>
    <h4>Hóa đơn thanh toán</h4>
    <div id="appointment-info" class="mb-3 p-3 bg-light border rounded">
        <h5>Thông tin lịch hẹn</h5>
        <div id="appointment-info-content"></div>
    </div>
    <form id="payment-form-element">
        <input type="hidden" id="payment-action" name="action" value="process_payment">
        <input type="hidden" id="payment-appointment-id" name="payment_appointment_id">
        <input type="hidden" id="payment-csrf-token" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
        <div class="form-group">
            <label for="currency">Loại tiền tệ <span class="text-danger">*</span></label>
            <select id="currency" name="currency" class="form-control" required>
                <option value="">Chọn tiền tệ</option>
                <option value="VND" selected>VND</option>
                <option value="USD">USD</option>
            </select>
        </div>
        <div class="form-group">
            <label for="vat">Thuế VAT (%)</label>
            <input type="number" id="vat" name="vat" class="form-control" min="0" value="10" required>
        </div>
        <div class="form-group">
            <label for="discount-percent">Giảm giá (%)</label>
            <input type="number" id="discount-percent" name="discount_percent" class="form-control" min="0" max="100" value="0">
        </div>
        <div class="form-group">
            <label for="total-amount">Tổng tiền</label>
            <input type="number" id="total-amount" name="total_amount" class="form-control currency-display" readonly>
        </div>
        <div class="form-group">
            <label for="payment-method">Phương thức thanh toán <span class="text-danger">*</span></label>
            <select id="payment-method" name="payment_method" class="form-control" required>
                <option value="">Chọn phương thức</option>
                <option value="cash">Tiền mặt</option>
                <option value="bank_transfer">Chuyển khoản</option>
                <option value="card">Thẻ tín dụng</option>
            </select>
        </div>
        <div class="form-group amount-group">
            <label for="amount">Số tiền thanh toán <span class="text-danger">*</span></label>
            <input type="number" id="amount" name="amount" class="form-control currency-display" min="0" required>
        </div>
        <div class="transfer-details">
            <div class="form-group">
                <label for="transfer-account">Tài khoản chuyển khoản</label>
                <input type="text" id="transfer-account" name="transfer_account" class="form-control">
            </div>
            <div class="form-group">
                <label for="transfer-code">Mã giao dịch</label>
                <input type="text" id="transfer-code" name="transfer_code" class="form-control">
            </div>
            <div class="qr-code">
                <img id="qr-code" src="" alt="QR Code" style="display: none;">
            </div>
        </div>
        <div class="credit-card-details">
            <div class="form-group">
                <label for="card-number">Số thẻ tín dụng</label>
                <input type="text" id="card-number" name="card_number" class="form-control" maxlength="16">
            </div>
        </div>
        <div class="form-group">
            <label for="payment-note">Ghi chú thanh toán</label>
            <textarea id="payment-note" name="note" class="form-control" rows="4"></textarea>
        </div>
        <div class="form-group">
            <button type="submit" class="btn btn-primary"><i class="fas fa-money-bill"></i> Thanh toán</button>
            <button type="button" id="cancel-payment-btn" class="btn btn-secondary"><i class="fas fa-times"></i> Hủy</button>
        </div>
    </form>
</div>

    <table id="appointment-table" class="table table-bordered">
        <thead>
            <tr>
                <th>ID</th>
                <th>Khách hàng</th>
                <th>Số điện thoại</th>
                <th>Dịch vụ</th>
                <th>Gói dịch vụ</th>
                <th>Liệu trình</th>
                <th>Thời gian</th>
                <th>Số lượng</th>
                <th>Trạng thái</th>
                <th>Ghi chú</th>
                <th>Thanh toán</th>
                <th>Hành động</th>
            </tr>
        </thead>
        <tbody id="appointment-body">
            <?php foreach ($appointments as $appointment) { ?>
                <tr>
                    <td><?php echo htmlspecialchars($appointment['appointment_id']); ?></td>
                    <td><?php echo htmlspecialchars($appointment['customer_name']); ?></td>
                    <td><?php echo htmlspecialchars($appointment['customer_phone'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($appointment['service_name'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($appointment['package_name'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($appointment['treatment_name'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($appointment['appointment_time']); ?></td>
                    <td><?php echo htmlspecialchars($appointment['quantity']); ?></td>
                    <td class="status-<?php echo htmlspecialchars($appointment['status'] ?? 'not_defined'); ?>">
                        <?php echo htmlspecialchars(mapStatusToVietnamese($appointment['status'] ?? '')); ?>
                    </td>
                    <td><?php echo htmlspecialchars($appointment['note'] ?? ''); ?></td>
                    <td>
                        <span class="payment-<?php echo htmlspecialchars($appointment['payment_status'] ?? 'not_defined'); ?>">
                            <?php echo htmlspecialchars(mapPaymentStatusToVietnamese($appointment['payment_status'] ?? '')); ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($appointment['status'] !== 'completed') { ?>
                            <button class="btn btn-warning btn-sm edit-appointment-btn me-1"
                                    data-appointment-id="<?php echo htmlspecialchars($appointment['appointment_id']); ?>"
                                    data-customer-id="<?php echo htmlspecialchars($appointment['customer_id']); ?>"
                                    data-customer-name="<?php echo htmlspecialchars($appointment['customer_name']); ?>"
                                    data-customer-phone="<?php echo htmlspecialchars($appointment['customer_phone'] ?? ''); ?>"
                                    data-customer-email="<?php echo htmlspecialchars($appointment['customer_email'] ?? ''); ?>"
                                    data-service-name="<?php echo htmlspecialchars($appointment['service_name'] ?? ''); ?>"
                                    data-package-name="<?php echo htmlspecialchars($appointment['package_name'] ?? ''); ?>"
                                    data-treatment-name="<?php echo htmlspecialchars($appointment['treatment_name'] ?? ''); ?>"
                                    data-appointment-time="<?php echo htmlspecialchars($appointment['appointment_time']); ?>"
                                    data-quantity="<?php echo htmlspecialchars($appointment['quantity']); ?>"
                                    data-status="<?php echo htmlspecialchars($appointment['status'] ?? ''); ?>"
                                    data-note="<?php echo htmlspecialchars($appointment['note'] ?? ''); ?>">
                                <i class="fas fa-edit"></i> Sửa
                            </button>
                        <?php } ?>
                        <?php if ($_SESSION['role'] !== 'receptionist' && $appointment['status'] !== 'completed') { ?>
                            <button class="btn btn-danger btn-sm delete-appointment-btn me-1"
                                    data-appointment-id="<?php echo htmlspecialchars($appointment['appointment_id']); ?>">
                                <i class="fas fa-trash-alt"></i> Xóa
                            </button>
                        <?php } ?>
                        <?php if ($appointment['status'] !== 'cancelled' && ($appointment['payment_status'] ?? 'pending') !== 'completed') { ?>
                            <button class="btn btn-success btn-sm pay-appointment-btn me-1"
                                    data-appointment-id="<?php echo htmlspecialchars($appointment['appointment_id']); ?>"
                                    data-amount="<?php echo htmlspecialchars(($appointment['service_price'] ?? 0) * $appointment['quantity'] + ($appointment['package_price'] ?? 0) * $appointment['quantity'] + ($appointment['treatment_price'] ?? 0) * $appointment['quantity']); ?>"
                                    data-customer-name="<?php echo htmlspecialchars($appointment['customer_name']); ?>"
                                    data-service-name="<?php echo htmlspecialchars($appointment['service_name'] ?? ''); ?>"
                                    data-package-name="<?php echo htmlspecialchars($appointment['package_name'] ?? ''); ?>"
                                    data-treatment-name="<?php echo htmlspecialchars($appointment['treatment_name'] ?? ''); ?>"
                                    data-appointment-time="<?php echo htmlspecialchars($appointment['appointment_time']); ?>"
                                    data-quantity="<?php echo htmlspecialchars($appointment['quantity']); ?>">
                                <i class="fas fa-money-bill"></i> Thanh toán
                            </button>
                        <?php } ?>
                        <button class="btn btn-info btn-sm history-btn ms-1"
                                data-appointment-id="<?php echo htmlspecialchars($appointment['appointment_id']); ?>">
                            <i class="fas fa-history"></i> Lịch sử
                        </button>
                        <?php if ($appointment['payment_status'] === 'completed') { ?>
                            <button class="btn btn-primary btn-sm print-invoice-btn"
                                data-appointment-id="<?php echo htmlspecialchars($appointment['appointment_id']); ?>"
                                data-customer-name="<?php echo htmlspecialchars($appointment['customer_name']); ?>"
                                data-service-name="<?php echo htmlspecialchars($appointment['service_name'] ?? ''); ?>"
                                data-package-name="<?php echo htmlspecialchars($appointment['package_name'] ?? ''); ?>"
                                data-treatment-name="<?php echo htmlspecialchars($appointment['treatment_name'] ?? ''); ?>"
                                data-appointment-time="<?php echo htmlspecialchars($appointment['appointment_time']); ?>"
                                data-quantity="<?php echo htmlspecialchars($appointment['quantity']); ?>"
                                data-amount="<?php echo htmlspecialchars(($appointment['service_price'] ?? 0) * $appointment['quantity'] + ($appointment['package_price'] ?? 0) * $appointment['quantity'] + ($appointment['treatment_price'] ?? 0) * $appointment['quantity']); ?>"
                                data-payment-amount="<?php echo htmlspecialchars($appointment['amount'] ?? 0); ?>"
                                data-excess-amount="<?php echo htmlspecialchars($appointment['payment_note'] && preg_match('/Số tiền dư: (\d+)/', $appointment['payment_note'], $m) ? $m[1] : 0); ?>"
                                data-payment-method="<?php echo htmlspecialchars($appointment['payment_method'] ?? ''); ?>"
                                data-payment-date="<?php echo htmlspecialchars($appointment['payment_date'] ?? ''); ?>"
                                data-branch-name="<?php echo htmlspecialchars($appointment['branch_name'] ?? 'N/A'); ?>"
                                data-branch-address="<?php echo htmlspecialchars($appointment['branch_address'] ?? 'N/A'); ?>"
                                data-branch-phone="<?php echo htmlspecialchars($appointment['branch_phone'] ?? 'N/A'); ?>"
                                data-branch-email="<?php echo htmlspecialchars($appointment['branch_email'] ?? 'support@spa.com'); ?>"
                                data-employee-name="<?php echo htmlspecialchars($appointment['employee_name'] ?? 'Không xác định'); ?>"
                                data-discount="<?php echo htmlspecialchars($appointment['discount'] ?? '0'); ?>"
                                data-issuer-name="<?php echo htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username']); ?>"
                                data-issuer-role="<?php echo htmlspecialchars($_SESSION['role']); ?>">
                            <i class="fas fa-print"></i> In
                        </button>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>

<div id="loading">
    <div class="spinner-border text-primary" role="status">
        <span class="visually-hidden">Đang tải...</span>
    </div>
</div>

<script>
$(document).ready(function() {
    const addAppointmentBtn = $('#add-appointment-btn');
    const addAppointmentForm = $('#add-appointment-form');
    const paymentForm = $('#payment-form');
    const branchFilter = $('#branch_filter');
    const statusFilter = $('#status_filter');
    const paymentStatusFilter = $('#payment_status_filter');
    const searchInput = $('#search-input');
    const searchButton = $('#search-button');
    const appointmentTypeRadios = $('input[name="appointment_type"]');
    const serviceFields = $('#service-fields');
    const packageFields = $('#package-fields');
    const treatmentFields = $('#treatment-fields');
    let serviceCount = 1;
    let packageCount = 1;

    function showToast(message, type = 'success') {
        Toastify({
            text: message,
            duration: 3000,
            gravity: 'top',
            position: 'right',
            backgroundColor: type === 'success' ? '#28a745' : '#dc3545',
            stopOnFocus: true
        }).showToast();
    }

    function showLoading() {
        $('#loading').show();
    }

    function hideLoading() {
        $('#loading').hide();
    }

    function validateForm(form) {
        const phone = form.find('#customer_phone').val();
        const email = form.find('#customer_email').val();
        const appointmentTime = form.find('#appointment_time').val();
        const phoneRegex = /^[0-9]{10}$/;
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (phone && !phoneRegex.test(phone)) {
            showToast('Số điện thoại phải là 10 chữ số.', 'error');
            return false;
        }

        if (email && !emailRegex.test(email)) {
            showToast('Email không hợp lệ.', 'error');
            return false;
        }

        if (!appointmentTime) {
            showToast('Vui lòng chọn thời gian lịch hẹn.', 'error');
            return false;
        }

        <?php if ($_SESSION['role'] === 'admin') { ?>
            if (!$('#branch_id').val()) {
                showToast('Vui lòng chọn chi nhánh.', 'error');
                $('#branch_id').addClass('is-invalid');
                return false;
            } else {
                $('#branch_id').removeClass('is-invalid');
            }
        <?php } ?>

        return true;
    }

    function resetServiceFields() {
        serviceCount = 1;
        $('#service-items').html(`
            <div class="service-item">
                <div class="form-group">
                    <label for="service_name_0">Dịch vụ <span class="text-danger">*</span></label>
                    <input type="text" id="service_name_0" class="form-control service-name" placeholder="Tìm kiếm dịch vụ...">
                    <input type="hidden" id="service_id_0" name="services[0][service_id]">
                </div>
                <div class="form-group">
                    <label for="service_employee_0">Nhân viên thực hiện</label>
                    <select id="service_employee_0" name="services[0][employee_id]" class="form-control">
                        <option value="">Chọn nhân viên</option>
                    </select>
                    <span class="remove-item" style="display: none;">Xóa</span>
                </div>
            </div>
        `);
    }

    function resetPackageFields() {
        packageCount = 1;
        $('#package-items').html(`
            <div class="package-item">
                <div class="form-group">
                    <label for="package_name_0">Gói dịch vụ <span class="text-danger">*</span></label>
                    <input type="text" id="package_name_0" class="form-control package-name" placeholder="Tìm kiếm gói dịch vụ...">
                    <input type="hidden" id="package_id_0" name="packages[0][package_id]">
                </div>
                <div class="form-group">
                    <label for="package_employee_0">Nhân viên thực hiện</label>
                    <select id="package_employee_0" name="packages[0][employee_id]" class="form-control">
                        <option value="">Chọn nhân viên</option>
                    </select>
                    <span class="remove-item" style="display: none;">Xóa</span>
                </div>
            </div>
        `);
    }

    function resetTreatmentFields() {
        $('#treatment_name').val('');
        $('#treatment_id').val('');
    }

    function formatDateTimeForInput(date) {
        return luxon.DateTime.fromJSDate(date).setZone('Asia/Ho_Chi_Minh').toFormat('yyyy-MM-dd\'T\'HH:mm');
    }

    function getWorkingHours(branchId, date, callback) {
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'get_working_hours',
                branch_id: branchId,
                date: date,
                csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
            },
            dataType: 'json',
            success: function(data) {
                if (data.redirect) {
                    showToast('Phiên hết hạn. Vui lòng đăng nhập lại.', 'error');
                    window.location.href = data.redirect;
                    return;
                }
                if (data.error) {
                    showToast('Lỗi: ' + data.error, 'error');
                    callback(null);
                    return;
                }
                callback(data);
            },
            error: function(xhr, status, error) {
                console.error('Lỗi AJAX get_working_hours:', { status, error });
                showToast('Lỗi khi lấy giờ làm việc.', 'error');
                callback(null);
            }
        });
    }

    function setAppointmentTime(branchId) {
        if (typeof luxon === 'undefined' || !luxon.DateTime) {
            console.error('Luxon chưa được tải.');
            showToast('Lỗi: Thư viện xử lý thời gian chưa được tải.', 'error');
            $('#appointment_time').val('');
            return;
        }

        const { DateTime } = luxon;
        const now = DateTime.now().setZone('Asia/Ho_Chi_Minh');
        const today = now.toISODate();

        showLoading();
        getWorkingHours(branchId, today, function(workingHours) {
            hideLoading();
            if (!workingHours || !workingHours.open_time || !workingHours.close_time) {
                showToast('Chi nhánh không hoạt động vào ngày này.', 'error');
                $('#appointment_time').val('');
                return;
            }

            const openTime = DateTime.fromISO(`${today}T${workingHours.open_time}`, { zone: 'Asia/Ho_Chi_Minh' });
            const closeTime = DateTime.fromISO(`${today}T${workingHours.close_time}`, { zone: 'Asia/Ho_Chi_Minh' });

            if (now >= openTime && now <= closeTime) {
                $('#appointment_time').val(now.toFormat('yyyy-MM-dd\'T\'HH:mm'));
            } else {
                $('#appointment_time').val(openTime.toFormat('yyyy-MM-dd\'T\'HH:mm'));
                showToast('Thời gian hiện tại ngoài giờ làm việc. Đặt lịch vào giờ mở cửa: ' + workingHours.open_time, 'warning');
            }
        });
    }

    function resetAppointmentForm() {
        $('#appointment-action').val('add_service_appointment');
        $('#appointment-id').val('');
        $('#customer_name').val('');
        $('#customer_id').val('');
        $('#customer_phone').val('');
        $('#customer_email').val('');
        $('#quantity').val(1);
        $('#status').val('scheduled');
        $('#note').val('');
        $('#add-appointment-form h4').text('Thêm Lịch hẹn Mới');
        $('#add-appointment-form button[type="submit"]').text('Thêm Lịch hẹn');
        $('#appointment-type-service').prop('checked', true);
        resetServiceFields();
        resetPackageFields();
        resetTreatmentFields();
        toggleAppointmentFields();
        const branchId = $('#branch_id').length ? $('#branch_id').val() : '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';
        if (branchId) {
            setAppointmentTime(branchId);
        }
        initializeAutocomplete(branchId);
    }

    function filterAppointments() {
        showLoading();
        const branchId = branchFilter.length ? branchFilter.val() : '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';
        const status = statusFilter.val();
        const paymentStatus = paymentStatusFilter.val();

        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'filter_appointments',
                branch_id: branchId,
                status: status,
                payment_status: paymentStatus,
                csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
            },
            dataType: 'json',
            success: function(data) {
                hideLoading();
                if (data.redirect) {
                    showToast('Phiên hết hạn. Vui lòng đăng nhập lại.', 'error');
                    window.location.href = data.redirect;
                    return;
                }
                if (data.error) {
                    console.error('Lỗi:', data.error);
                    showToast('Lỗi: ' + data.error, 'error');
                    return;
                }
                updateTable(data.appointments || []);
                $('#csrf_token').val(data.csrf_token);
            },
            error: function(xhr, status, error) {
                hideLoading();
                console.error('Lỗi AJAX filter:', { status, error, responseText: xhr.responseText });
                showToast('Lỗi khi lọc lịch hẹn: ' + error, 'error');
            }
        });
    }

    function searchAppointments() {
        const term = searchInput.val().trim();
        const branchId = branchFilter.length ? branchFilter.val() : '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';

        showLoading();
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'search_appointments',
                term: term,
                branch_id: branchId,
                csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
            },
            dataType: 'json',
            success: function(data) {
                hideLoading();
                if (data.redirect) {
                    showToast('Phiên hết hạn. Vui lòng đăng nhập lại.', 'error');
                    window.location.href = data.redirect;
                    return;
                }
                if (data.error) {
                    console.error('Lỗi:', data.error);
                    showToast('Lỗi: ' + data.error, 'error');
                    return;
                }
                updateTable(data.appointments || []);
                $('#csrf_token').val(data.csrf_token);
            },
            error: function(xhr, status, error) {
                hideLoading();
                console.error('Lỗi AJAX search:', { status, error, responseText: xhr.responseText });
                showToast('Lỗi khi tìm kiếm lịch hẹn: ' + error, 'error');
            }
        });
    }

    function updateTable(appointments) {
        const tbody = $('#appointment-body');
        tbody.empty();

        if (appointments.length > 0) {
            appointments.forEach(appointment => {
                const paymentStatus = appointment.payment_status || 'not_defined';
                const paymentClass = `payment-${paymentStatus}`;
                const paymentDisplay = `<span class="${paymentClass}">${mapPaymentStatusToVietnamese(paymentStatus)}</span>`;
                const paymentButton = (appointment.status !== 'cancelled' && paymentStatus !== 'completed') ?
                    `<button class="btn btn-success btn-sm pay-appointment-btn me-1" 
                            data-appointment-id="${appointment.appointment_id}"
                            data-amount="${((appointment.service_price || 0) + (appointment.package_price || 0) + (appointment.treatment_price || 0)) * appointment.quantity}"
                            data-customer-name="${appointment.customer_name || ''}"
                            data-service-name="${appointment.service_name || ''}"
                            data-package-name="${appointment.package_name || ''}"
                            data-treatment-name="${appointment.treatment_name || ''}"
                            data-appointment-time="${appointment.appointment_time || ''}"
                            data-quantity="${appointment.quantity || '1'}">
                            <i class="fas fa-money-bill"></i> Thanh toán
                    </button>` : '';
                const excessAmount = appointment.payment_note && appointment.payment_note.includes('Số tiền dư:') ?
                    parseFloat(appointment.payment_note.match(/Số tiền dư: (\d+)/)?.[1] || 0) : 0;
                const printButton = (paymentStatus === 'completed') ?
                    `<button class="btn btn-primary btn-sm print-invoice-btn ms-1" 
                            data-appointment-id="${appointment.appointment_id}"
                            data-customer-name="${appointment.customer_name}"
                            data-service-name="${appointment.service_name || ''}"
                            data-package-name="${appointment.package_name || ''}"
                            data-treatment-name="${appointment.treatment_name || ''}"
                            data-appointment-time="${appointment.appointment_time}"
                            data-quantity="${appointment.quantity}"
                            data-amount="${((appointment.service_price || 0) + (appointment.package_price || 0) + (appointment.treatment_price || 0)) * appointment.quantity}"
                            data-payment-amount="${appointment.amount || 0}"
                            data-excess-amount="${excessAmount}"
                            data-payment-method="${appointment.payment_method || ''}"
                            data-payment-date="${appointment.payment_date || ''}"
                            data-branch-name="${appointment.branch_name || 'N/A'}"
                            data-branch-address="${appointment.branch_address || 'N/A'}"
                            data-branch-phone="${appointment.branch_phone || 'N/A'}"
                            data-branch-email="${appointment.branch_email || 'support@spa.com'}"
                            data-employee-name="${appointment.employee_name || 'Không xác định'}"
                            data-discount="${appointment.discount || '0'}"
                            data-issuer-name="<?php echo htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username']); ?>"
                            data-issuer-role="<?php echo htmlspecialchars($_SESSION['role']); ?>">
                            <i class="fas fa-print"></i> In
                    </button>` : '';
                const statusDisplay = mapStatusToVietnamese(appointment.status || '');
                const deleteButton = ('<?php echo $_SESSION['role'] === 'receptionist' ? '' : '1'; ?>' === '1' && appointment.status !== 'completed') ?
                    `<button class="btn btn-danger btn-sm delete-appointment-btn me-1" 
                            data-appointment-id="${appointment.appointment_id}">
                            <i class="fas fa-trash-alt"></i> Xóa
                    </button>` : '';
                tbody.append(`
                    <tr>
                        <td>${appointment.appointment_id}</td>
                        <td>${appointment.customer_name}</td>
                        <td>${appointment.customer_phone || 'N/A'}</td>
                        <td>${appointment.service_name || ''}</td>
                        <td>${appointment.package_name || ''}</td>
                        <td>${appointment.treatment_name || ''}</td>
                        <td>${appointment.appointment_time}</td>
                        <td>${appointment.quantity}</td>
                        <td class="status-${appointment.status || 'not_defined'}">${statusDisplay}</td>
                        <td>${appointment.note || ''}</td>
                        <td>${paymentDisplay}</td>
                        <td>
                            ${appointment.status !== 'completed' ? `
                                <button class="btn btn-warning btn-sm edit-appointment-btn me-1" 
                                        data-appointment-id="${appointment.appointment_id}"
                                        data-customer-id="${appointment.customer_id}"
                                        data-customer-name="${appointment.customer_name}"
                                        data-customer-phone="${appointment.customer_phone || ''}"
                                        data-customer-email="${appointment.customer_email || ''}"
                                        data-service-name="${appointment.service_name || ''}"
                                        data-package-name="${appointment.package_name || ''}"
                                        data-treatment-name="${appointment.treatment_name || ''}"
                                        data-appointment-time="${appointment.appointment_time}"
                                        data-quantity="${appointment.quantity}"
                                        data-status="${appointment.status || ''}"
                                        data-note="${appointment.note || ''}">
                                        <i class="fas fa-edit"></i> Sửa
                                </button>
                            ` : ''}
                            ${deleteButton}
                            ${paymentButton}
                            <button class="btn btn-info btn-sm history-btn ms-1" 
                                    data-appointment-id="${appointment.appointment_id}">
                                    <i class="fas fa-history"></i> Lịch sử
                            </button>
                            ${printButton}
                        </td>
                    </tr>
                `);
            });
        } else {
            tbody.append('<tr><td colspan="12">Không có lịch hẹn nào.</td></tr>');
        }
    }

    function toggleAppointmentFields() {
        const type = $('input[name="appointment_type"]:checked').val();
        serviceFields.hide();
        packageFields.hide();
        treatmentFields.hide();
        if (type === 'service') {
            serviceFields.show();
        } else if (type === 'package') {
            packageFields.show();
        } else if (type === 'treatment') {
            treatmentFields.show();
        }
        const isEdit = $('#appointment-id').val() !== '';
        $('#appointment-action').val(`${isEdit ? 'edit' : 'add'}_${type}_appointment`);
    }

    function initializeAutocomplete(branchId) {
        branchId = branchId || '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';

        $(".service-name").autocomplete({
            source: function(request, response) {
                $.ajax({
                    url: window.location.href,
                    type: 'POST',
                    data: {
                        action: 'search_service',
                        term: request.term,
                        branch_id: branchId,
                        csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
                    },
                    dataType: 'json',
                    success: function(data) {
                        if (data.error) {
                            showToast('Không tìm thấy dịch vụ cho chi nhánh này.', 'error');
                            response([]);
                        } else {
                            response($.map(data, function(item) {
                                return { label: item.label, value: item.label, id: item.service_id };
                            }));
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Lỗi autocomplete dịch vụ:', { status, error });
                        showToast('Lỗi khi tìm kiếm dịch vụ.', 'error');
                        response([]);
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                const index = $(this).attr('id').split('_').pop();
                $(`#service_id_${index}`).val(ui.item.id);
                suggestEmployees([ui.item.id], [], [], 'service', index, branchId);
            }
        });

        $(".package-name").autocomplete({
            source: function(request, response) {
                $.ajax({
                    url: window.location.href,
                    type: 'POST',
                    data: {
                        action: 'search_package',
                        term: request.term,
                        branch_id: branchId,
                        csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
                    },
                    dataType: 'json',
                    success: function(data) {
                        if (data.error) {
                            showToast('Không tìm thấy gói dịch vụ cho chi nhánh này.', 'error');
                            response([]);
                        } else {
                            response($.map(data, function(item) {
                                return { label: item.label, value: item.label, id: item.package_id };
                            }));
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Lỗi autocomplete gói:', { status, error });
                        showToast('Lỗi khi tìm kiếm gói dịch vụ.', 'error');
                        response([]);
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                const index = $(this).attr('id').split('_').pop();
                $(`#package_id_${index}`).val(ui.item.id);
                suggestEmployees([], [ui.item.id], [], 'package', index, branchId);
            }
        });

        $("#treatment_name").autocomplete({
            source: function(request, response) {
                $.ajax({
                    url: window.location.href,
                    type: 'POST',
                    data: {
                        action: 'search_treatment',
                        term: request.term,
                        branch_id: branchId,
                        csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
                    },
                    dataType: 'json',
                    success: function(data) {
                        if (data.error) {
                            showToast('Không tìm thấy liệu trình cho chi nhánh này.', 'error');
                            response([]);
                        } else {
                            response($.map(data, function(item) {
                                return { label: item.label, value: item.label, id: item.treatment_id };
                            }));
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Lỗi autocomplete liệu trình:', { status, error });
                        showToast('Lỗi khi tìm kiếm liệu trình.', 'error');
                        response([]);
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                $("#treatment_id").val(ui.item.id);
                suggestEmployees([], [], [ui.item.id], 'treatment', 0, branchId);
            }
        });

        $("#customer_name").autocomplete({
            source: function(request, response) {
                $.ajax({
                    url: window.location.href,
                    type: 'POST',
                    data: {
                        action: 'search_customer',
                        term: request.term,
                        csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
                    },
                    dataType: 'json',
                    success: function(data) {
                        response($.map(data, function(item) {
                            return { label: item.label, value: item.label, id: item.id, phone: item.phone, email: item.email };
                        }));
                    },
                    error: function(xhr, status, error) {
                        console.error('Lỗi autocomplete khách hàng:', { status, error });
                        showToast('Lỗi khi tìm kiếm khách hàng.', 'error');
                        response([]);
                    }
                });
            },
            minLength: 2,
            select: function(event, ui) {
                $("#customer_id").val(ui.item.id);
                $("#customer_phone").val(ui.item.phone || '');
                $("#customer_email").val(ui.item.email || '');
            }
        });
    }

    function suggestEmployees(serviceIds, packageIds, treatmentIds, type, index, branchId) {
        const appointmentTime = $("#appointment_time").val();
        branchId = branchId || '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';

        if (!appointmentTime) {
            showToast('Vui lòng chọn thời gian lịch hẹn trước.', 'error');
            $(`#${type}_employee_${index}`).empty().append('<option value="">Chọn nhân viên</option>');
            return;
        }

        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'suggest_employees',
                service_ids: serviceIds,
                package_ids: packageIds,
                treatment_ids: treatmentIds,
                appointment_time: appointmentTime,
                branch_id: branchId,
                csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
            },
            dataType: 'json',
            success: function(data) {
                const select = $(`#${type}_employee_${index}`);
                select.empty().append('<option value="">Chọn nhân viên</option>');
                if (data.length === 0) {
                    showToast('Không có nhân viên nào làm việc vào thời gian này tại chi nhánh này.', 'error');
                } else {
                    $.each(data, function(index, employee) {
                        select.append('<option value="' + employee.employee_id + '">' + employee.label + '</option>');
                    });
                }
            },
            error: function(xhr, status, error) {
                console.error('Lỗi gợi ý nhân viên:', { status, error });
                showToast('Lỗi khi gợi ý nhân viên.', 'error');
            }
        });
    }

    $('#branch_id').on('change', function() {
        const branchId = $(this).val();
        if (branchId) {
            resetServiceFields();
            resetPackageFields();
            resetTreatmentFields();
            setAppointmentTime(branchId);
            initializeAutocomplete(branchId);
        } else {
            showToast('Vui lòng chọn một chi nhánh.', 'error');
            $('#appointment_time').val('');
        }
    });

    addAppointmentBtn.on('click', function() {
        addAppointmentForm.toggleClass('active');
        if (addAppointmentForm.hasClass('active')) {
            resetAppointmentForm();
        }
    });

    appointmentTypeRadios.on('change', function() {
        toggleAppointmentFields();
    });

    $("#appointment_time").on('change', function() {
        const appointmentTime = $(this).val();
        const branchId = $('#branch_id').length ? $('#branch_id').val() : '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';
        if (appointmentTime && branchId) {
            const date = appointmentTime.split('T')[0];
            showLoading();
            getWorkingHours(branchId, date, function(workingHours) {
                hideLoading();
                if (!workingHours || !workingHours.open_time || !workingHours.close_time) {
                    showToast('Chi nhánh không hoạt động vào ngày này.', 'error');
                    $('#appointment_time').val('');
                    return;
                }
                const selectedTime = new Date(appointmentTime);
                const openTime = new Date(`${date}T${workingHours.open_time}`);
                const closeTime = new Date(`${date}T${workingHours.close_time}`);
                if (selectedTime < openTime || selectedTime > closeTime) {
                    showToast(`Thời gian phải nằm trong khoảng ${workingHours.open_time} - ${workingHours.close_time}.`, 'error');
                    $('#appointment_time').val(formatDateTimeForInput(openTime));
                }
            });
            if (appointmentTime) {
                $(".service-name, .package-name").each(function() {
                    const index = $(this).attr('id').split('_').pop();
                    const id = $(`#${$(this).hasClass('service-name') ? 'service' : 'package'}_id_${index}`).val();
                    if (id) {
                        suggestEmployees(
                            $(this).hasClass('service-name') ? [id] : [],
                            $(this).hasClass('package-name') ? [id] : [],
                            [],
                            $(this).hasClass('service-name') ? 'service' : 'package',
                            index,
                            branchId
                        );
                    }
                });
                if ($('#treatment_id').val()) {
                    suggestEmployees([], [], [$('#treatment_id').val()], 'treatment', 0, branchId);
                }
            }
        }
    });

    $('#add-service-btn').on('click', function() {
        const newServiceItem = `
            <div class="service-item">
                <div class="form-group">
                    <label for="service_name_${serviceCount}">Dịch vụ <span class="text-danger">*</span></label>
                    <input type="text" id="service_name_${serviceCount}" class="form-control service-name" placeholder="Tìm kiếm dịch vụ...">
                    <input type="hidden" id="service_id_${serviceCount}" name="services[${serviceCount}][service_id]">
                </div>
                <div class="form-group">
                    <label for="service_employee_${serviceCount}">Nhân viên thực hiện</label>
                    <select id="service_employee_${serviceCount}" name="services[${serviceCount}][employee_id]" class="form-control">
                        <option value="">Chọn nhân viên</option>
                    </select>
                    <span class="remove-item" style="color: red; cursor: pointer;">Xóa</span>
                </div>
            </div>`;
        $('#service-items').append(newServiceItem);
        const branchId = $('#branch_id').length ? $('#branch_id').val() : '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';
        initializeAutocomplete(branchId);
        serviceCount++;
    });

    $('#add-package-btn').on('click', function() {
        const newPackageItem = `
            <div class="package-item">
                <div class="form-group">
                    <label for="package_name_${packageCount}">Gói dịch vụ <span class="text-danger">*</span></label>
                    <input type="text" id="package_name_${packageCount}" class="form-control package-name" placeholder="Tìm kiếm gói dịch vụ...">
                    <input type="hidden" id="package_id_${packageCount}" name="packages[${packageCount}][package_id]">
                </div>
                <div class="form-group">
                    <label for="package_employee_${packageCount}">Nhân viên thực hiện</label>
                    <select id="package_employee_${packageCount}" name="packages[${packageCount}][employee_id]" class="form-control">
                        <option value="">Chọn nhân viên</option>
                    </select>
                    <span class="remove-item" style="color: red; cursor: pointer;">Xóa</span>
                </div>
            </div>`;
        $('#package-items').append(newPackageItem);
        const branchId = $('#branch_id').length ? $('#branch_id').val() : '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';
        initializeAutocomplete(branchId);
        packageCount++;
    });

    $(document).on('click', '.remove-item', function() {
        $(this).closest('.service-item, .package-item').remove();
    });

    $('#appointment-form').on('submit', function(e) {
        e.preventDefault();
        if (!validateForm($(this))) {
            return;
        }

        const formData = $(this).serialize();
        const appointmentType = $('input[name="appointment_type"]:checked').val();
        const requiredFields = ['customer_name', 'appointment_time', 'quantity', 'status'];

        let hasError = false;
        requiredFields.forEach(field => {
            if (!$(`#${field}`).val()) {
                hasError = true;
                $(`#${field}`).addClass('is-invalid');
            } else {
                $(`#${field}`).removeClass('is-invalid');
            }
        });

        if (appointmentType === 'service') {
            let hasService = false;
            $('.service-name').each(function() {
                if ($(this).val()) hasService = true;
            });
            if (!hasService) {
                hasError = true;
                showToast('Vui lòng chọn ít nhất một dịch vụ.', 'error');
            }
        } else if (appointmentType === 'package') {
            let hasPackage = false;
            $('.package-name').each(function() {
                if ($(this).val()) hasPackage = true;
            });
            if (!hasPackage) {
                hasError = true;
                showToast('Vui lòng chọn ít nhất một gói dịch vụ.', 'error');
            }
        } else if (appointmentType === 'treatment') {
            if (!$('#treatment_name').val()) {
                hasError = true;
                $('#treatment_name').addClass('is-invalid');
                showToast('Vui lòng chọn một liệu trình.', 'error');
            } else {
                $('#treatment_name').removeClass('is-invalid');
            }
        }

        if (hasError) {
            return;
        }

        showLoading();
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(data) {
                hideLoading();
                if (data.redirect) {
                    showToast('Phiên hết hạn. Vui lòng đăng nhập lại.', 'error');
                    window.location.href = data.redirect;
                    return;
                }
                if (data.error) {
                    console.error('Lỗi:', data.error);
                    showToast('Lỗi: ' + data.error, 'error');
                    return;
                }
                showToast(data.message || 'Lịch hẹn đã được lưu.');
                $('#csrf_token').val(data.csrf_token);
                addAppointmentForm.removeClass('active');
                resetAppointmentForm();
                filterAppointments();
            },
            error: function(xhr, status, error) {
                hideLoading();
                console.error('Lỗi AJAX submit:', { status, error, responseText: xhr.responseText });
                showToast('Lỗi khi lưu lịch hẹn: ' + error, 'error');
            }
        });
    });

    $('#cancel-add-appointment-btn').on('click', function() {
        addAppointmentForm.removeClass('active');
        resetAppointmentForm();
    });

    $(document).on('click', '.edit-appointment-btn', function() {
        const appointmentId = $(this).data('appointment-id');
        showLoading();
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'get_appointment_details',
                appointment_id: appointmentId,
                csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
            },
            dataType: 'json',
            success: function(data) {
                hideLoading();
                if (data.error) {
                    showToast('Lỗi: ' + data.error, 'error');
                    return;
                }
                
                addAppointmentForm.addClass('active');
                $('#appointment-id').val(appointmentId);
                $('#customer_id').val(data.customer_id);
                $('#customer_name').val(data.customer_name || '');
                $('#customer_phone').val(data.customer_phone || '');
                $('#customer_email').val(data.customer_email || '');
                $('#appointment_time').val(data.appointment_time.replace(' ', 'T'));
                $('#quantity').val(data.quantity);
                $('#status').val(data.status || 'scheduled');
                $('#note').val(data.note || '');
                <?php if ($_SESSION['role'] === 'admin') { ?>
                    $('#branch_id').val(data.branch_id);
                <?php } ?>
                
                if (data.services && data.services.length > 0) {
                    $('#appointment-type-service').prop('checked', true);
                    toggleAppointmentFields();
                    $('#service-items').empty();
                    data.services.forEach((service, index) => {
                        $('#service-items').append(`
                            <div class="service-item">
                                <div class="form-group">
                                    <label for="service_name_${index}">Dịch vụ <span class="text-danger">*</span></label>
                                    <input type="text" id="service_name_${index}" class="form-control service-name" value="${service.service_name}">
                                    <input type="hidden" id="service_id_${index}" name="services[${index}][service_id]" value="${service.service_id}">
                                </div>
                                <div class="form-group">
                                    <label for="service_employee_${index}">Nhân viên thực hiện</label>
                                    <select id="service_employee_${index}" name="services[${index}][employee_id]" class="form-control">
                                        <option value="${service.employee_id || ''}">${service.employee_name || 'Chọn nhân viên'}</option>
                                    </select>
                                    <span class="remove-item" style="${index === 0 ? 'display:none;' : ''}">Xóa</span>
                                </div>
                            </div>
                        `);
                        serviceCount = index + 1;
                    });
                } else if (data.packages && data.packages.length > 0) {
                    $('#appointment-type-package').prop('checked', true);
                    toggleAppointmentFields();
                    $('#package-items').empty();
                    data.packages.forEach((pkg, index) => {
                        $('#package-items').append(`
                            <div class="package-item">
                                <div class="form-group">
                                    <label for="package_name_${index}">Gói dịch vụ <span class="text-danger">*</span></label>
                                    <input type="text" id="package_name_${index}" class="form-control package-name" value="${pkg.package_name}">
                                    <input type="hidden" id="package_id_${index}" name="packages[${index}][package_id]" value="${pkg.package_id}">
                                </div>
                                <div class="form-group">
                                    <label for="package_employee_${index}">Nhân viên thực hiện</label>
                                    <select id="package_employee_${index}" name="packages[${index}][employee_id]" class="form-control">
                                        <option value="${pkg.employee_id || ''}">${pkg.employee_name || 'Chọn nhân viên'}</option>
                                    </select>
                                    <span class="remove-item" style="${index === 0 ? 'display:none;' : ''}">Xóa</span>
                                </div>
                            </div>
                        `);
                        packageCount = index + 1;
                    });
                } else if (data.treatments && data.treatments.length > 0) {
                    $('#appointment-type-treatment').prop('checked', true);
                    toggleAppointmentFields();
                    $('#treatment_name').val(data.treatments[0].treatment_name);
                    $('#treatment_id').val(data.treatments[0].treatment_id);
                }
                
                const branchId = $('#branch_id').length ? $('#branch_id').val() : '<?php echo in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ''; ?>';
                initializeAutocomplete(branchId);
                $('#add-appointment-form h4').text('Sửa Lịch hẹn');
                $('#add-appointment-form button[type="submit"]').html('<i class="fas fa-save"></i> Cập nhật');
            },
            error: function(xhr, status, error) {
                hideLoading();
                console.error("Lỗi AJAX:", xhr.responseText);
                showToast('Lỗi khi tải thông tin lịch hẹn: ' + error, 'error');
            }
        });
    });

    $(document).on('click', '.delete-appointment-btn', function() {
        const appointmentId = $(this).data('appointment-id');
        if (!confirm('Bạn có chắc muốn xóa lịch hẹn này?')) {
            return;
        }

        showLoading();
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'delete_appointment',
                appointment_id: appointmentId,
                csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
            },
            dataType: 'json',
            success: function(data) {
                hideLoading();
                if (data.redirect) {
                    showToast('Phiên hết hạn. Vui lòng đăng nhập lại.', 'error');
                    window.location.href = data.redirect;
                    return;
                }
                if (data.error) {
                    console.error('Lỗi:', data.error);
                    showToast('Lỗi: ' + data.error, 'error');
                    return;
                }
                showToast(data.message || 'Lịch hẹn đã được xóa.');
                $('#csrf_token').val(data.csrf_token);
                filterAppointments();
            },
            error: function(xhr, status, error) {
                hideLoading();
                console.error('Lỗi AJAX delete:', { status, error, responseText: xhr.responseText });
                showToast('Lỗi khi xóa lịch hẹn: ' + error, 'error');
            }
        });
    });

    // Hàm tính tổng tiền
function calculateTotalAmount(originalAmount, vat, discountPercent) {
    const vatMultiplier = 1 + (parseFloat(vat) || 0) / 100;
    const discountMultiplier = 1 - (parseFloat(discountPercent) || 0) / 100;
    const total = (parseFloat(originalAmount) || 0) * vatMultiplier * discountMultiplier;
    return Math.max(0, parseFloat(total.toFixed(0))); // Làm tròn về số nguyên
}

function formatCurrency(amount, currency) {
    return parseFloat(amount).toLocaleString(currency === 'USD' ? 'en-US' : 'vi-VN', {
        style: 'currency',
        currency: currency,
        minimumFractionDigits: currency === 'VND' ? 0 : 2, // 0 cho VND, 2 cho USD
        maximumFractionDigits: currency === 'VND' ? 0 : 2
    });
}

$(document).on('click', '.pay-appointment-btn', function() {
    const appointmentId = $(this).data('appointment-id');
    const originalAmount = parseFloat($(this).data('amount')) || 0;
    const servicePrice = parseFloat($(this).data('service-price')) || 0;
    const packagePrice = parseFloat($(this).data('package-price')) || 0;
    const treatmentPrice = parseFloat($(this).data('treatment-price')) || 0;
    const customerName = $(this).data('customer-name') || 'N/A';
    const serviceName = $(this).data('service-name') || '';
    const packageName = $(this).data('package-name') || '';
    const treatmentName = $(this).data('treatment-name') || '';
    const appointmentTime = $(this).data('appointment-time') || 'N/A';
    const quantity = $(this).data('quantity') || '';
    const currency = $('#currency').val() || 'VND';

    // Điền dữ liệu vào form thanh toán
    $('#payment-appointment-id').val(appointmentId).data('original-amount', originalAmount);
    $('#currency').val('VND');
    $('#vat').val(10);
    $('#discount-percent').val(0);

    // Tính và làm tròn tổng tiền
    const totalAmount = calculateTotalAmount(originalAmount, $('#vat').val(), $('#discount-percent').val());
    $('#total-amount').val(totalAmount);
    $('#total-amount').attr('data-display', formatCurrency(totalAmount, currency));

    // Tạo nội dung cho phần hiển thị thông tin lịch hẹn
    let content = '';
    content += `<p><strong><i class="fas fa-id-card"></i> ID:</strong> ${appointmentId}</p>`;
    if (customerName !== 'N/A') {
        content += `<p><strong><i class="fas fa-user"></i> Khách hàng:</strong> ${customerName}</p>`;
    }
    if (serviceName && servicePrice > 0) {
        content += `<p><strong><i class="fas fa-spa"></i> Dịch vụ:</strong> ${serviceName} <span class="price" data-raw-price="${servicePrice}">${formatCurrency(servicePrice, currency)}</span></p>`;
    }
    if (packageName && packagePrice > 0) {
        content += `<p><strong><i class="fas fa-box"></i> Gói dịch vụ:</strong> ${packageName} <span class="price" data-raw-price="${packagePrice}">${formatCurrency(packagePrice, currency)}</span></p>`;
    }
    if (treatmentName && treatmentPrice > 0) {
        content += `<p><strong><i class="fas fa-medkit"></i> Liệu trình:</strong> ${treatmentName} <span class="price" data-raw-price="${treatmentPrice}">${formatCurrency(treatmentPrice, currency)}</span></p>`;
    }
    if (appointmentTime !== 'N/A') {
        const formattedTime = new Date(appointmentTime).toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        content += `<p><strong><i class="fas fa-clock"></i> Thời gian:</strong> ${formattedTime}</p>`;
    }
    if (quantity && quantity !== '1') {
        content += `<p><strong><i class="fas fa-sort-numeric-up"></i> Số lượng:</strong> ${quantity}</p>`;
    }

    $('#appointment-info-content').html(content);
    $('.modal-overlay, #payment-form').addClass('active');
});

$(document).on('input change', '#currency, #vat, #discount-percent', function() {
    const originalAmount = parseFloat($('#payment-appointment-id').data('original-amount')) || 0;
    const vat = $('#vat').val();
    const discountPercent = $('#discount-percent').val();
    const currency = $('#currency').val();
    const totalAmount = calculateTotalAmount(originalAmount, vat, discountPercent);
    $('#total-amount').val(totalAmount);
    $('#total-amount').attr('data-display', formatCurrency(totalAmount, currency));
    $('#amount').attr('data-display', formatCurrency(parseFloat($('#amount').val()) || 0, currency));

    // Cập nhật giá dịch vụ
    $('#appointment-info-content p .price').each(function() {
        const rawPrice = parseFloat($(this).data('raw-price')) || 0;
        $(this).text(formatCurrency(rawPrice, currency));
    });
});

// Lưu original-amount vào data để sử dụng lại
$(document).on('click', '.pay-appointment-btn', function() {
    $('#payment-appointment-id').data('original-amount', $(this).data('amount'));
});

// Hiển thị trường amount khi chọn payment-method
$(document).on('change', '#payment-method', function() {
    const method = $(this).val();
    $('.transfer-details, .credit-card-details, .amount-group').removeClass('active');
    if (method) {
        $('.amount-group').addClass('active');
        if (method === 'bank_transfer') {
            $('.transfer-details').addClass('active');
        } else if (method === 'card') {
            $('.credit-card-details').addClass('active');
        }
    }
});

// Ẩn modal khi nhấn nút đóng hoặc hủy
$(document).on('click', '.close-btn, #cancel-payment-btn', function() {
    $('.modal-overlay, #payment-form').removeClass('active');
    // Reset form
    $('#payment-form-element')[0].reset();
    $('.transfer-details, .credit-card-details, .amount-group').removeClass('active');
});

// Xử lý hiển thị transfer-details và credit-card-details
$('#payment-method').on('change', function() {
    const method = $(this).val();
    $('.transfer-details, .credit-card-details').removeClass('active');
    if (method === 'bank_transfer') {
        $('.transfer-details').addClass('active');
    } else if (method === 'card') {
        $('.credit-card-details').addClass('active');
    }
});

    $('#payment-form-element').on('submit', function(e) {
        e.preventDefault();
        const formData = $(this).serialize();

        if (!$('#amount').val() || !$('#payment-method').val()) {
            showToast('Vui lòng điền đầy đủ số tiền và phương thức thanh toán.', 'error');
            return;
        }

        showLoading();
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(data) {
                hideLoading();
                if (data.redirect) {
                    showToast('Phiên hết hạn. Vui lòng đăng nhập lại.', 'error');
                    window.location.href = data.redirect;
                    return;
                }
                if (data.error) {
                    console.error('Lỗi:', data.error);
                    showToast('Lỗi: ' + data.error, 'error');
                    return;
                }
                showToast(data.message || 'Thanh toán thành công!');
                $('#payment-csrf-token').val(data.csrf_token);
                $('#payment-form').removeClass('active');
                $('#payment-form-element')[0].reset();
                filterAppointments();
            },
            error: function(xhr, status, error) {
                hideLoading();
                console.error('Lỗi AJAX payment:', { status, error, responseText: xhr.responseText });
                showToast('Lỗi khi xử lý thanh toán: ' + error, 'error');
            }
        });
    });

    $('#cancel-payment-btn').on('click', function() {
        $('#payment-form').removeClass('active');
        $('#payment-form-element')[0].reset();
    });

    $(document).on('click', '.history-btn', function() {
        const appointmentId = $(this).data('appointment-id');
        showLoading();
        $.ajax({
            url: window.location.href,
            type: 'POST',
            data: {
                action: 'get_history',
                appointment_id: appointmentId,
                csrf_token: '<?php echo htmlspecialchars($csrf_token); ?>'
            },
            dataType: 'json',
            success: function(data) {
                hideLoading();
                if (data.redirect) {
                    showToast('Phiên hết hạn. Vui lòng đăng nhập lại.', 'error');
                    window.location.href = data.redirect;
                    return;
                }
                if (data.error) {
                    console.error('Lỗi:', data.error);
                    showToast('Lỗi: ' + data.error, 'error');
                    return;
                }
                let historyContent = '<ul>';
                data.forEach(item => {
                    historyContent += `<li>${item.action_time}: ${item.action_type} - ${item.description}</li>`;
                });
                historyContent += '</ul>';
                showToast('Lịch sử hành động:\n' + $(historyContent).text());
            },
            error: function(xhr, status, error) {
                hideLoading();
                console.error('Lỗi AJAX history:', { status, error, responseText: xhr.responseText });
                showToast('Lỗi khi lấy lịch sử: ' + error, 'error');
            }
        });
    });

    $(document).on('click', '.print-invoice-btn', function() {
        const data = $(this).data();
        const safeData = {
            appointmentId: String(data.appointmentId || 'N/A').replace(/</g, '&lt;'),
            customerName: String(data.customerName || 'Khách lẻ').replace(/</g, '&lt;'),
            appointmentTime: String(data.appointmentTime || 'N/A').replace(/</g, '&lt;'),
            serviceName: String(data.serviceName || '').replace(/</g, '&lt;'),
        packageName: String(data.packageName || '').replace(/</g, '&lt;'),
        treatmentName: String(data.treatmentName || '').replace(/</g, '&lt;'),
        quantity: parseInt(data.quantity || 1),
        amount: parseFloat(data.amount || 0),
        paymentAmount: parseFloat(data.paymentAmount || 0),
        discount: parseFloat(data.discount || 0),
        excessAmount: parseFloat(data.excessAmount || 0),
        paymentMethod: String(data.paymentMethod || 'Không xác định').replace(/</g, '&lt;'),
        paymentDate: String(data.paymentDate || 'N/A').replace(/</g, '&lt;'),
        employeeName: String(data.employeeName || 'Không xác định').replace(/</g, '&lt;'),
        issuerName: String(data.issuerName || 'Nhân viên').replace(/</g, '&lt;'),
        issuerRole: String(data.issuerRole || 'Không xác định').replace(/</g, '&lt;'),
        branchName: String(data.branchName || 'N/A').replace(/</g, '&lt;'),
        branchAddress: String(data.branchAddress || 'N/A').replace(/</g, '&lt;'),
        branchPhone: String(data.branchPhone || 'N/A').replace(/</g, '&lt;'),
        branchEmail: String(data.branchEmail || 'support@spa.com').replace(/</g, '&lt;')
    };

    const paymentMethodMap = {
        cash: 'Tiền mặt',
        bank_transfer: 'Chuyển khoản',
        card: 'Thẻ tín dụng'
    };
    safeData.paymentMethod = paymentMethodMap[safeData.paymentMethod.toLowerCase()] || safeData.paymentMethod;

    const roleMap = {
        admin: 'Quản trị viên',
        manager: 'Quản lý',
        receptionist: 'Lễ tân'
    };
    safeData.issuerRoleDisplay = roleMap[data.issuerRole.toLowerCase()] || safeData.issuerRole;

    const companyInfo = {
        name: safeData.branchName,
        address: safeData.branchAddress,
        phone: safeData.branchPhone,
        email: safeData.branchEmail
    };

    // Tính phần trăm khuyến mãi
    const discountPercentage = safeData.amount > 0 
        ? ((safeData.discount / safeData.amount) * 100).toFixed(2) 
        : 0;

    // Tạo danh sách các mục (dịch vụ, gói, liệu trình)
    const items = [];
    let itemCount = 0;
    if (safeData.serviceName) {
        items.push({
            index: ++itemCount,
            name: safeData.serviceName,
            quantity: safeData.quantity,
            unitPrice: safeData.amount / safeData.quantity, // Giả định đơn giá
            total: safeData.amount
        });
    }
    if (safeData.packageName) {
        items.push({
            index: ++itemCount,
            name: safeData.packageName,
            quantity: safeData.quantity,
            unitPrice: safeData.amount / safeData.quantity, // Giả định đơn giá
            total: safeData.amount
        });
    }
    if (safeData.treatmentName) {
        items.push({
            index: ++itemCount,
            name: safeData.treatmentName,
            quantity: safeData.quantity,
            unitPrice: safeData.amount / safeData.quantity, // Giả định đơn giá
            total: safeData.amount
        });
    }

    const invoiceContent = `
        <html>
        <head>
            <title>Hóa đơn thanh toán#${safeData.appointmentId}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .invoice-container { max-width: 800px; margin: auto; border: 1px solid #ddd; padding: 20px; }
                .header { text-align: center; margin-bottom: 20px; }
                .header h1 { margin: 0; font-size: 24px; }
                .company-info, .customer-info { margin-bottom: 20px; }
                .company-info p, .customer-info p { margin: 5px 0; }
                table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
                th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                th { background-color: #f2f2f2; }
                .total-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
                .total-table td { border: none; padding: 4px 8px; }
                .total-label { text-align: left; font-weight: bold; }
                .total-value { text-align: right; font-weight: bold; width: 20%; }
                .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #666; }
                .numeric { text-align: right; }
            </style>
        </head>
        <body>
            <div class="invoice-container">
                <div class="header">
                    <h1>HÓA ĐƠN</h1>
                    <p>Số hóa đơn: #${safeData.appointmentId}</p>
                    <p>Ngày xuất: ${new Date().toLocaleDateString('vi-VN')}</p>
                </div>
                <div class="company-info">
                    <h4>${companyInfo.name}</h4>
                    <p>Địa chỉ: ${companyInfo.address}</p>
                    <p>Điện thoại: ${companyInfo.phone}</p>
                    <p>Email: ${companyInfo.email}</p>
                </div>
                <div class="customer-info">
                    <h4>Khách hàng: ${safeData.customerName}</h4>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Tên dịch vụ</th>
                            <th class="numeric">Số lượng</th>
                            <th class="numeric">Đơn giá</th>
                            <th class="numeric">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${items.map(item => `
                            <tr>
                                <td>${item.index}</td>
                                <td>${item.name}</td>
                                <td class="numeric">${item.quantity}</td>
                                <td class="numeric">${item.unitPrice.toLocaleString('vi-VN', { style: 'currency', currency: 'VND' })}</td>
                                <td class="numeric">${(item.quantity * item.unitPrice).toLocaleString('vi-VN', { style: 'currency', currency: 'VND' })}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
                <table class="total-table">
                    <tr>
                        <td class="total-label">Tổng cộng:</td>
                        <td class="total-value">${safeData.amount.toLocaleString('vi-VN', { style: 'currency', currency: 'VND' })}</td>
                    </tr>
                    <tr>
                        <td class="total-label">Khuyến mãi (${discountPercentage}%):</td>
                        <td class="total-value">${safeData.discount.toLocaleString('vi-VN', { style: 'currency', currency: 'VND' })}</td>
                    </tr>
                    <tr>
                        <td class="total-label">Số tiền thanh toán:</td>
                        <td class="total-value">${safeData.paymentAmount.toLocaleString('vi-VN', { style: 'currency', currency: 'VND' })}</td>
                    </tr>
                    ${safeData.excessAmount !== 0 ? `
                        <tr>
                            <td class="total-label">Số tiền dư:</td>
                            <td class="total-value">${safeData.excessAmount.toLocaleString('vi-VN', { style: 'currency', currency: 'VND' })}</td>
                        </tr>
                    ` : ''}
                </table>
                <div>
                    <p>Phương thức thanh toán: ${safeData.paymentMethod}</p>
                    <p>Ngày thanh toán: ${safeData.paymentDate}</p>
                    <p>Nhân viên thực hiện: ${safeData.employeeName}</p>
                </div>
                <div>
                    <p>Người lập hóa đơn: ${safeData.issuerName} (${safeData.issuerRoleDisplay})</p>
                </div>
                <div class="footer">
                    <p>Cảm ơn quý khách đã sử dụng dịch vụ của chúng tôi!</p>
                </div>
            </div>
        </body>
        </html>
    `;

    const printWindow = window.open('', '_blank');
    if (!printWindow) {
        showToast('Vui lòng cho phép cửa sổ bật lên để in hóa đơn.', 'error');
        return;
    }
    printWindow.document.write(invoiceContent);
    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
    printWindow.close();
});

    branchFilter.on('change', filterAppointments);
    statusFilter.on('change', filterAppointments);
    paymentStatusFilter.on('change', filterAppointments);
    searchButton.on('click', searchAppointments);
    searchInput.on('keypress', function(e) {
        if (e.which === 13) {
            searchAppointments();
        }
    });

    initializeAutocomplete();
});
function mapStatusToVietnamese(status) {
    const statusMap = {
        'scheduled': 'Đã đặt',
        'completed': 'Hoàn thành',
        'cancelled': 'Đã hủy',
        'rescheduled': 'Đã dời',
        'pending': 'Đang chờ',
        '': 'Không xác định'
    };
    return statusMap[status] || status;
}

function mapPaymentStatusToVietnamese(payment_status) {
    const paymentStatusMap = {
        'completed': 'Đã thanh toán',
        'pending': 'Chưa thanh toán',
        'failed': 'Thất bại',
        '': 'Chưa xác định'
    };
    return paymentStatusMap[payment_status] || payment_status;
}
</script>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/layout.php';
?>
<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/AppointmentModel.php';

class AppointmentController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new AppointmentModel($conn);
    }

    public function handleRequest() {
        $data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? ''];

        if (!isset($_POST['action'])) {
            $data['error'] = 'Không có hành động được chỉ định.';
            return $data;
        }

        $action = $_POST['action'];
        try {
            switch ($action) {
                case 'add_service_appointment':
                    $data = $this->addServiceAppointment();
                    break;
                case 'add_package_appointment':
                    $data = $this->addPackageAppointment();
                    break;
                case 'add_treatment_appointment':
                    $data = $this->addTreatmentAppointment();
                    break;
                case 'edit_service_appointment':
                    $data = $this->editServiceAppointment();
                    break;
                case 'edit_package_appointment':
                    $data = $this->editPackageAppointment();
                    break;
                case 'edit_treatment_appointment':
                    $data = $this->editTreatmentAppointment();
                    break;
                case 'delete_appointment':
                    $data = $this->deleteAppointment();
                    break;
                case 'process_payment':
                    $data = $this->processPayment();
                    break;
                case 'get_appointment_details':
                    $data = $this->getAppointmentDetails();
                    break;
                default:
                    $data['error'] = 'Hành động không hợp lệ: ' . htmlspecialchars($action);
            }
        } catch (Exception $e) {
            error_log("Lỗi trong AppointmentController: " . $e->getMessage());
            $data['error'] = 'Đã xảy ra lỗi hệ thống: ' . $e->getMessage();
        }

        return $data;
    }
    private function getBranchDetails() {
        try {
            $branch_id = $_POST['branch_id'] ?? '';
            if (!$branch_id) {
                return ['error' => 'Thiếu mã chi nhánh.'];
            }

            $stmt = $this->conn->prepare("SELECT email, phone FROM branch WHERE branch_id = ?");
            $stmt->bind_param('i', $branch_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                return [
                    'branch_email' => $row['email'] ?: 'support@spa.com',
                    'branch_phone' => $row['phone'] ?: 'N/A'
                ];
            }
            return ['error' => 'Không tìm thấy chi nhánh.'];
        } catch (Exception $e) {
            return ['error' => 'Lỗi: ' . $e->getMessage()];
        }
    }
    private function validateCsrfToken() {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            throw new Exception('Mã CSRF không hợp lệ.');
        }
    }

    private function validateRole($allowedRoles) {
        if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowedRoles)) {
            throw new Exception('Bạn không có quyền thực hiện hành động này.');
        }
    }

    private function addServiceAppointment() {
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager', 'receptionist']);

        $customer_id = $_POST['customer_id'] ?? null;
        $customer_name = $_POST['customer_name'] ?? '';
        $customer_phone = $_POST['customer_phone'] ?? null;
        $customer_email = $_POST['customer_email'] ?? null;
        $services = $_POST['services'] ?? [];
        $appointment_time = $_POST['appointment_time'] ?? '';
        $quantity = $_POST['quantity'] ?? 1;
        $status = $_POST['status'] ?? 'scheduled';
        $note = $_POST['note'] ?? '';
        $branch_id = in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ($_POST['branch_id'] ?? null);

        if (!$customer_id || empty($services) || !$appointment_time || !$quantity || !$status || !$branch_id) {
            throw new Exception('Vui lòng điền đầy đủ các trường bắt buộc.');
        }

        // Kiểm tra nhân viên có hợp lệ
        foreach ($services as $service) {
            if (!isset($service['service_id']) || !isset($service['employee_id'])) {
                throw new Exception('Dịch vụ hoặc nhân viên không hợp lệ.');
            }
        }

        $this->conn->begin_transaction();
        try {
            // Tạo hoặc cập nhật khách hàng
            if (!$customer_id) {
                $customer_id = $this->model->createCustomer($customer_name, $customer_phone, $customer_email);
            } else {
                $this->model->updateCustomer($customer_id, $customer_name, $customer_phone, $customer_email);
            }

            // Tạo lịch hẹn
            $appointment_id = $this->model->createAppointment($customer_id, $branch_id, $appointment_time, $quantity, $status, $note);

            // Lưu dịch vụ vào appointment_services
            foreach ($services as $service) {
                $this->model->addServiceToAppointment($appointment_id, $service['service_id'], $service['employee_id']);
            }

            // Ghi log hành động
            $this->model->logAction($appointment_id, 'create', "Tạo lịch hẹn dịch vụ bởi {$_SESSION['username']}");

            $this->conn->commit();
            return ['message' => 'Thêm lịch hẹn dịch vụ thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi thêm lịch hẹn: ' . $e->getMessage());
        }
    }

    private function addPackageAppointment() {
        // Tương tự như addServiceAppointment, xử lý gói dịch vụ
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager', 'receptionist']);

        $customer_id = $_POST['customer_id'] ?? null;
        $customer_name = $_POST['customer_name'] ?? '';
        $customer_phone = $_POST['customer_phone'] ?? null;
        $customer_email = $_POST['customer_email'] ?? null;
        $packages = $_POST['packages'] ?? [];
        $appointment_time = $_POST['appointment_time'] ?? '';
        $quantity = $_POST['quantity'] ?? 1;
        $status = $_POST['status'] ?? 'scheduled';
        $note = $_POST['note'] ?? '';
        $branch_id = in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ($_POST['branch_id'] ?? null);

        if (!$customer_id || empty($packages) || !$appointment_time || !$quantity || !$status || !$branch_id) {
            throw new Exception('Vui lòng điền đầy đủ các trường bắt buộc.');
        }

        foreach ($packages as $package) {
            if (!isset($package['package_id']) || !isset($package['employee_id'])) {
                throw new Exception('Gói dịch vụ hoặc nhân viên không hợp lệ.');
            }
        }

        $this->conn->begin_transaction();
        try {
            if (!$customer_id) {
                $customer_id = $this->model->createCustomer($customer_name, $customer_phone, $customer_email);
            } else {
                $this->model->updateCustomer($customer_id, $customer_name, $customer_phone, $customer_email);
            }

            $appointment_id = $this->model->createAppointment($customer_id, $branch_id, $appointment_time, $quantity, $status, $note);

            foreach ($packages as $package) {
                $this->model->addPackageToAppointment($appointment_id, $package['package_id'], $package['employee_id']);
            }

            $this->model->logAction($appointment_id, 'create', "Tạo lịch hẹn gói dịch vụ bởi {$_SESSION['username']}");

            $this->conn->commit();
            return ['message' => 'Thêm lịch hẹn gói dịch vụ thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi thêm lịch hẹn: ' . $e->getMessage());
        }
    }

    private function addTreatmentAppointment() {
        // Tương tự như trên, xử lý liệu trình
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager', 'receptionist']);

        $customer_id = $_POST['customer_id'] ?? null;
        $customer_name = $_POST['customer_name'] ?? '';
        $customer_phone = $_POST['customer_phone'] ?? null;
        $customer_email = $_POST['customer_email'] ?? null;
        $treatments = $_POST['treatments'] ?? [];
        $appointment_time = $_POST['appointment_time'] ?? '';
        $quantity = $_POST['quantity'] ?? 1;
        $status = $_POST['status'] ?? 'scheduled';
        $note = $_POST['note'] ?? '';
        $branch_id = in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ($_POST['branch_id'] ?? null);

        if (!$customer_id || empty($treatments) || !$appointment_time || !$quantity || !$status || !$branch_id) {
            throw new Exception('Vui lòng điền đầy đủ các trường bắt buộc.');
        }

        foreach ($treatments as $treatment) {
            if (!isset($treatment['treatment_id'])) {
                throw new Exception('Liệu trình không hợp lệ.');
            }
        }

        $this->conn->begin_transaction();
        try {
            if (!$customer_id) {
                $customer_id = $this->model->createCustomer($customer_name, $customer_phone, $customer_email);
            } else {
                $this->model->updateCustomer($customer_id, $customer_name, $customer_phone, $customer_email);
            }

            $appointment_id = $this->model->createAppointment($customer_id, $branch_id, $appointment_time, $quantity, $status, $note);

            foreach ($treatments as $treatment) {
                $this->model->addTreatmentToAppointment($appointment_id, $treatment['treatment_id']);
            }

            $this->model->logAction($appointment_id, 'create', "Tạo lịch hẹn liệu trình bởi {$_SESSION['username']}");

            $this->conn->commit();
            return ['message' => 'Thêm lịch hẹn liệu trình thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi thêm lịch hẹn: ' . $e->getMessage());
        }
    }

    private function editServiceAppointment() {
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager', 'receptionist']);

        $appointment_id = $_POST['appointment_id'] ?? null;
        $customer_id = $_POST['customer_id'] ?? null;
        $customer_name = $_POST['customer_name'] ?? '';
        $customer_phone = $_POST['customer_phone'] ?? null;
        $customer_email = $_POST['customer_email'] ?? null;
        $services = $_POST['services'] ?? [];
        $appointment_time = $_POST['appointment_time'] ?? '';
        $quantity = $_POST['quantity'] ?? 1;
        $status = $_POST['status'] ?? 'scheduled';
        $note = $_POST['note'] ?? '';
        $branch_id = in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ($_POST['branch_id'] ?? null);

        if (!$appointment_id || !$customer_id || empty($services) || !$appointment_time || !$quantity || !$status || !$branch_id) {
            throw new Exception('Vui lòng điền đầy đủ các trường bắt buộc.');
        }

        foreach ($services as $service) {
            if (!isset($service['service_id']) || !isset($service['employee_id'])) {
                throw new Exception('Dịch vụ hoặc nhân viên không hợp lệ.');
            }
        }

        $this->conn->begin_transaction();
        try {
            $this->model->updateCustomer($customer_id, $customer_name, $customer_phone, $customer_email);
            $this->model->updateAppointment($appointment_id, $customer_id, $branch_id, $appointment_time, $quantity, $status, $note);
            $this->model->deleteServicesFromAppointment($appointment_id);

            foreach ($services as $service) {
                $this->model->addServiceToAppointment($appointment_id, $service['service_id'], $service['employee_id']);
            }

            $this->model->logAction($appointment_id, 'update', "Cập nhật lịch hẹn dịch vụ bởi {$_SESSION['username']}");

            $this->conn->commit();
            return ['message' => 'Cập nhật lịch hẹn dịch vụ thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi cập nhật lịch hẹn: ' . $e->getMessage());
        }
    }

    private function editPackageAppointment() {
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager', 'receptionist']);

        $appointment_id = $_POST['appointment_id'] ?? null;
        $customer_id = $_POST['customer_id'] ?? null;
        $customer_name = $_POST['customer_name'] ?? '';
        $customer_phone = $_POST['customer_phone'] ?? null;
        $customer_email = $_POST['customer_email'] ?? null;
        $packages = $_POST['packages'] ?? [];
        $appointment_time = $_POST['appointment_time'] ?? '';
        $quantity = $_POST['quantity'] ?? 1;
        $status = $_POST['status'] ?? 'scheduled';
        $note = $_POST['note'] ?? '';
        $branch_id = in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ($_POST['branch_id'] ?? null);

        if (!$appointment_id || !$customer_id || empty($packages) || !$appointment_time || !$quantity || !$status || !$branch_id) {
            throw new Exception('Vui lòng điền đầy đủ các trường bắt buộc.');
        }

        foreach ($packages as $package) {
            if (!isset($package['package_id']) || !isset($package['employee_id'])) {
                throw new Exception('Gói dịch vụ hoặc nhân viên không hợp lệ.');
            }
        }

        $this->conn->begin_transaction();
        try {
            $this->model->updateCustomer($customer_id, $customer_name, $customer_phone, $customer_email);
            $this->model->updateAppointment($appointment_id, $customer_id, $branch_id, $appointment_time, $quantity, $status, $note);
            $this->model->deletePackagesFromAppointment($appointment_id);

            foreach ($packages as $package) {
                $this->model->addPackageToAppointment($appointment_id, $package['package_id'], $package['employee_id']);
            }

            $this->model->logAction($appointment_id, 'update', "Cập nhật lịch hẹn gói dịch vụ bởi {$_SESSION['username']}");

            $this->conn->commit();
            return ['message' => 'Cập nhật lịch hẹn gói dịch vụ thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi cập nhật lịch hẹn: ' . $e->getMessage());
        }
    }

    private function editTreatmentAppointment() {
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager', 'receptionist']);

        $appointment_id = $_POST['appointment_id'] ?? null;
        $customer_id = $_POST['customer_id'] ?? null;
        $customer_name = $_POST['customer_name'] ?? '';
        $customer_phone = $_POST['customer_phone'] ?? null;
        $customer_email = $_POST['customer_email'] ?? null;
        $treatments = $_POST['treatments'] ?? [];
        $appointment_time = $_POST['appointment_time'] ?? '';
        $quantity = $_POST['quantity'] ?? 1;
        $status = $_POST['status'] ?? 'scheduled';
        $note = $_POST['note'] ?? '';
        $branch_id = in_array($_SESSION['role'], ['manager', 'receptionist']) ? $_SESSION['branch_id'] : ($_POST['branch_id'] ?? null);

        if (!$appointment_id || !$customer_id || empty($treatments) || !$appointment_time || !$quantity || !$status || !$branch_id) {
            throw new Exception('Vui lòng điền đầy đủ các trường bắt buộc.');
        }

        foreach ($treatments as $treatment) {
            if (!isset($treatment['treatment_id'])) {
                throw new Exception('Liệu trình không hợp lệ.');
            }
        }

        $this->conn->begin_transaction();
        try {
            $this->model->updateCustomer($customer_id, $customer_name, $customer_phone, $customer_email);
            $this->model->updateAppointment($appointment_id, $customer_id, $branch_id, $appointment_time, $quantity, $status, $note);
            $this->model->deleteTreatmentsFromAppointment($appointment_id);

            foreach ($treatments as $treatment) {
                $this->model->addTreatmentToAppointment($appointment_id, $treatment['treatment_id']);
            }

            $this->model->logAction($appointment_id, 'update', "Cập nhật lịch hẹn liệu trình bởi {$_SESSION['username']}");

            $this->conn->commit();
            return ['message' => 'Cập nhật lịch hẹn liệu trình thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi cập nhật lịch hẹn: ' . $e->getMessage());
        }
    }

    private function deleteAppointment() {
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager']);

        $appointment_id = $_POST['appointment_id'] ?? null;
        if (!$appointment_id) {
            throw new Exception('ID lịch hẹn không hợp lệ.');
        }

        $this->conn->begin_transaction();
        try {
            $appointment = $this->model->getAppointmentById($appointment_id);
            if ($appointment['status'] === 'completed') {
                throw new Exception('Không thể xóa lịch hẹn đã hoàn thành.');
            }

            $this->model->deleteServicesFromAppointment($appointment_id);
            $this->model->deletePackagesFromAppointment($appointment_id);
            $this->model->deleteTreatmentsFromAppointment($appointment_id);
            $this->model->deleteAppointment($appointment_id);

            $this->model->logAction($appointment_id, 'delete', "Xóa lịch hẹn bởi {$_SESSION['username']}");

            $this->conn->commit();
            return ['message' => 'Xóa lịch hẹn thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi xóa lịch hẹn: ' . $e->getMessage());
        }
    }

    private function processPayment() {
        $this->validateCsrfToken();
        $this->validateRole(['admin', 'manager', 'receptionist']);

        $appointment_id = $_POST['payment_appointment_id'] ?? null;
        $total_amount = $_POST['total_amount'] ?? 0;
        $discount = $_POST['discount'] ?? 0;
        $amount = $_POST['amount'] ?? 0;
        $payment_method = $_POST['payment_method'] ?? '';
        $transfer_account = $_POST['transfer_account'] ?? null;
        $transfer_code = $_POST['transfer_code'] ?? null;
        $card_number = $_POST['card_number'] ?? null;
        $note = $_POST['note'] ?? '';

        if (!$appointment_id || !$amount || !$payment_method) {
            throw new Exception('Vui lòng điền đầy đủ các trường bắt buộc.');
        }

        $this->conn->begin_transaction();
        try {
            $appointment = $this->model->getAppointmentById($appointment_id);
            if ($appointment['status'] === 'cancelled') {
                throw new Exception('Không thể thanh toán cho lịch hẹn đã hủy.');
            }

            $excess_amount = $amount - ($total_amount - $discount);
            if ($excess_amount < 0) {
                throw new Exception('Số tiền thanh toán không đủ.');
            }

            $payment_note = $note;
            if ($excess_amount > 0) {
                $payment_note .= " Số tiền dư: $excess_amount";
            }
            if ($payment_method === 'bank_transfer' && $transfer_code) {
                $payment_note .= " Mã giao dịch: $transfer_code";
            }

            $this->model->createPayment($appointment_id, $amount, $payment_method, 'completed', $payment_note);

            $this->model->updateAppointmentStatus($appointment_id, 'completed');

            $this->model->logAction($appointment_id, 'payment', "Thanh toán $amount bởi {$_SESSION['username']} với phương thức $payment_method");

            $this->conn->commit();
            return ['message' => 'Thanh toán thành công.', 'csrf_token' => $_SESSION['csrf_token']];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw new Exception('Lỗi khi xử lý thanh toán: ' . $e->getMessage());
        }
    }

    private function getAppointmentDetails() {
        $this->validateCsrfToken();
        $appointment_id = $_POST['appointment_id'] ?? null;
        if (!$appointment_id) {
            throw new Exception('ID lịch hẹn không hợp lệ.');
        }
        
        $appointment = $this->model->getAppointmentById($appointment_id);
        $details = $this->model->getAppointmentDetails($appointment_id);
        
        return array_merge($appointment, $details);
    }

    public function searchCustomers($term) {
        return $this->model->searchCustomers($term);
    }

    public function searchServices($term, $branch_id) {
        try {
            $services = $this->model->searchServices($term, $branch_id);
            return array_map(function($service) {
                return [
                    'label' => $service['name'],
                    'service_id' => $service['service_id']
                ];
            }, $services);
        } catch (Exception $e) {
            error_log("Lỗi tìm kiếm dịch vụ: " . $e->getMessage());
            return ['error' => 'Lỗi tìm kiếm dịch vụ'];
        }
    }

    public function searchPackages($term, $branch_id) {
        try {
            $packages = $this->model->searchPackages($term, $branch_id);
            return array_map(function($package) {
                return [
                    'label' => $package['name'],
                    'package_id' => $package['package_id']
                ];
            }, $packages);
        } catch (Exception $e) {
            error_log("Lỗi tìm kiếm gói dịch vụ: " . $e->getMessage());
            return ['error' => 'Lỗi tìm kiếm gói dịch vụ'];
        }
    }

    public function searchTreatments($term, $branch_id) {
        try {
            $treatments = $this->model->searchTreatments($term, $branch_id);
            return array_map(function($treatment) {
                return [
                    'label' => $treatment['name'],
                    'treatment_id' => $treatment['treatment_id']
                ];
            }, $treatments);
        } catch (Exception $e) {
            error_log("Lỗi tìm kiếm liệu trình: " . $e->getMessage());
            return ['error' => 'Lỗi tìm kiếm liệu trình'];
        }
    }
public function getWorkingHours($branch_id, $date) {
    // Thiết lập múi giờ Việt Nam
    date_default_timezone_set('Asia/Ho_Chi_Minh');

    // Kiểm tra quyền truy cập
    if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager', 'receptionist'])) {
        return ['error' => 'Bạn không có quyền truy cập.', 'redirect' => BASE_URL . '/views/login_view.php'];
    }

    // Nếu không phải admin, đảm bảo branch_id khớp với branch_id của người dùng
    if ($_SESSION['role'] !== 'admin' && $branch_id != $_SESSION['branch_id']) {
        return ['error' => 'Bạn không có quyền truy cập chi nhánh này.'];
    }

    // Lấy ngày trong tuần từ date (1 = Thứ Hai, 7 = Chủ Nhật)
    $weekday = date('N', strtotime($date));

    // Truy vấn bảng working_hours
    $sql = "SELECT open_time, close_time 
            FROM working_hours 
            WHERE branch_id = ? AND weekday = ?";
    $stmt = $this->conn->prepare($sql);
    if (!$stmt) {
        error_log("Lỗi chuẩn bị truy vấn working_hours: " . $this->conn->error);
        return ['error' => 'Lỗi hệ thống khi lấy giờ làm việc.'];
    }

    $stmt->bind_param('ii', $branch_id, $weekday);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        return ['error' => 'Chi nhánh không hoạt động vào ngày này.'];
    }

    $row = $result->fetch_assoc();
    return [
        'open_time' => $row['open_time'],
        'close_time' => $row['close_time'],
        'timezone' => 'Asia/Ho_Chi_Minh',
        'csrf_token' => $_SESSION['csrf_token']
    ];
}
    public function filterAppointments($branch_id, $status, $payment_status, $filter_date = '') {
    $sql = "SELECT a.appointment_id, a.customer_id, c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                   GROUP_CONCAT(DISTINCT s.name SEPARATOR ', ') AS service_name, SUM(s.price) AS service_price,
                   GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS package_name, SUM(p.price) AS package_price,
                   GROUP_CONCAT(DISTINCT t.name SEPARATOR ', ') AS treatment_name, SUM(t.price) AS treatment_price,
                   a.branch_id, a.appointment_time, a.quantity, a.status, a.note,
                   pay.payment_id, pay.amount, pay.payment_date, pay.payment_method, pay.status AS payment_status_raw, pay.note AS payment_note,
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

    if ($branch_id && ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'manager' || $_SESSION['role'] === 'receptionist')) {
        $sql .= " AND a.branch_id = ?";
        $params[] = $branch_id;
        $types .= 'i';
    }

    if ($status) {
        $sql .= " AND a.status = ?";
        $params[] = $status;
        $types .= 's';
    }
    if ($filter_date) {
        $sql .= " AND DATE(a.appointment_time) = ?";
        $params[] = $filter_date;
        $types .= 's';
    }
    if ($payment_status) {
        $sql .= " AND (pay.status = ? OR (pay.status IS NULL AND ? = 'pending'))";
        $params[] = $payment_status;
        $params[] = $payment_status;
        $types .= 'ss';
    }

    $sql .= " GROUP BY a.appointment_id ORDER BY a.appointment_id DESC";

    $stmt = $this->conn->prepare($sql);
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

    // Generate table HTML
    $output = '';
    foreach ($appointments as $appointment) {
        $output .= '<tr>';
        $output .= '<td>' . htmlspecialchars($appointment['appointment_id']) . '</td>';
        $output .= '<td>' . htmlspecialchars($appointment['customer_name']) . '</td>';
        $output .= '<td>' . htmlspecialchars($appointment['service_name'] ?? '') . '</td>';
        $output .= '<td>' . htmlspecialchars($appointment['package_name'] ?? '') . '</td>';
        $output .= '<td>' . htmlspecialchars($appointment['treatment_name'] ?? '') . '</td>';
        $output .= '<td>' . htmlspecialchars($appointment['appointment_time']) . '</td>';
        $output .= '<td>' . htmlspecialchars($appointment['quantity']) . '</td>';
        $output .= '<td>' . htmlspecialchars($this->mapStatusToVietnamese($appointment['status'])) . '</td>';
        $output .= '<td>' . htmlspecialchars($this->mapPaymentStatusToVietnamese($appointment['payment_status'])) . '</td>';
        $output .= '<td>';
        $output .= '<button class="btn btn-primary btn-sm print-invoice-btn" ';
        $output .= 'data-appointment-id="' . htmlspecialchars($appointment['appointment_id']) . '" ';
        $output .= 'data-customer-name="' . htmlspecialchars($appointment['customer_name']) . '" ';
        $output .= 'data-service-name="' . htmlspecialchars($appointment['service_name'] ?? '') . '" ';
        $output .= 'data-package-name="' . htmlspecialchars($appointment['package_name'] ?? '') . '" ';
        $output .= 'data-treatment-name="' . htmlspecialchars($appointment['treatment_name'] ?? '') . '" ';
        $output .= 'data-appointment-time="' . htmlspecialchars($appointment['appointment_time']) . '" ';
        $output .= 'data-quantity="' . htmlspecialchars($appointment['quantity']) . '" ';
        $output .= 'data-amount="' . htmlspecialchars(($appointment['service_price'] ?? 0) * $appointment['quantity'] + ($appointment['package_price'] ?? 0) * $appointment['quantity'] + ($appointment['treatment_price'] ?? 0) * $appointment['quantity']) . '" ';
        $output .= 'data-payment-amount="' . htmlspecialchars($appointment['amount'] ?? 0) . '" ';
        $output .= 'data-excess-amount="' . htmlspecialchars($appointment['payment_note'] && preg_match('/Số tiền dư: (\d+)/', $appointment['payment_note'], $m) ? $m[1] : 0) . '" ';
        $output .= 'data-payment-method="' . htmlspecialchars($appointment['payment_method'] ?? '') . '" ';
        $output .= 'data-payment-date="' . htmlspecialchars($appointment['payment_date'] ?? '') . '" ';
        $output .= 'data-branch-name="' . htmlspecialchars($appointment['branch_name'] ?? 'N/A') . '" ';
        $output .= 'data-branch-address="' . htmlspecialchars($appointment['branch_address'] ?? 'N/A') . '" ';
        $output .= 'data-branch-phone="' . htmlspecialchars($appointment['branch_phone'] ?? 'N/A') . '" ';
        $output .= 'data-branch-email="' . htmlspecialchars($appointment['branch_email'] ?? 'support@spa.com') . '" ';
        $output .= 'data-employee-name="' . htmlspecialchars($appointment['employee_name'] ?? 'Không xác định') . '" ';
        $output .= 'data-discount="' . htmlspecialchars($appointment['discount'] ?? '0') . '" ';
        $output .= 'data-issuer-name="' . htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username']) . '" ';
        $output .= 'data-issuer-role="' . htmlspecialchars($_SESSION['role']) . '">';
        $output .= '<i class="fas fa-print"></i> In';
        $output .= '</button>';
        $output .= '</td>';
        $output .= '</tr>';
    }

    return [
        'success' => true,
        'appointments' => $appointments,
        'data' => $output,
        'csrf_token' => $_SESSION['csrf_token']
    ];
}

private function mapStatusToVietnamese($status) {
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

private function mapPaymentStatusToVietnamese($payment_status) {
    $paymentStatusMap = [
        'completed' => 'Đã thanh toán',
        'pending' => 'Chưa thanh toán',
        'failed' => 'Thất bại',
        '' => 'Chưa xác định'
    ];
    return $paymentStatusMap[$payment_status] ?? $payment_status;
}

    public function searchAppointments($term, $branch_id) {
        return $this->model->searchAppointments($term, $branch_id);
    }

    public function suggestEmployees($service_ids, $package_ids, $treatment_ids, $appointment_time, $branch_id) {
        return $this->model->suggestEmployees($service_ids, $package_ids, $treatment_ids, $appointment_time, $branch_id);
    }

    public function getActionHistory($appointment_id) {
        return $this->model->getActionHistory($appointment_id);
    }
}
?>
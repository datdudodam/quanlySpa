<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/CustomerModel.php';

class CustomerController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new CustomerModel($conn);
    }

    public function handleRequest() {
        $data = [
            'customer' => [],
            'message' => '',
            'error' => ''
        ];

        if (isset($_GET['message'])) {
            $data['message'] = urldecode($_GET['message']);
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            $csrf_token = $_POST['csrf_token'] ?? '';
            if (!isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
                $data['error'] = "Token CSRF không hợp lệ.";
                error_log("CSRF Token không hợp lệ: $csrf_token (kỳ vọng: " . ($_SESSION['csrf_token'] ?? 'không có') . ")");
                return $data;
            }

            try {
                switch ($_POST['action']) {
                    case 'add_customer':
                        $full_name = trim($_POST['full_name'] ?? '');
                        $dob = trim($_POST['dob'] ?? '');
                        $phone = trim($_POST['phone'] ?? '');
                        $email = trim($_POST['email'] ?? '');
                        $membership_level = trim($_POST['membership_level'] ?? 'regular');
                        $points = (int)($_POST['points'] ?? 0);
                        $customer_type = trim($_POST['customer_type'] ?? 'retail');

                        if (empty($full_name) || empty($dob) || empty($phone)) {
                            $data['error'] = "Họ tên, ngày sinh và số điện thoại là bắt buộc.";
                            break;
                        }

                        if (!preg_match('/^[0-9]{10,11}$/', $phone)) {
                            $data['error'] = "Số điện thoại phải là dãy số từ 10 đến 11 chữ số.";
                            break;
                        }

                        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $data['error'] = "Email không hợp lệ.";
                            break;
                        }

                        $result = $this->model->addCustomer(
                            $full_name,
                            $dob,
                            $phone,
                            $email,
                            $membership_level,
                            $points,
                            $customer_type
                        );
                        if ($result === true) {
                            $data['message'] = "Thêm khách hàng thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        } else {
                            $data['error'] = "Lỗi khi thêm khách hàng: " . $this->conn->error;
                        }
                        break;

                    case 'update_customer':
                        $customer_id = $_POST['customer_id'];
                        $full_name = trim($_POST['full_name'] ?? '');
                        $dob = trim($_POST['dob'] ?? '');
                        $phone = trim($_POST['phone'] ?? '');
                        $email = trim($_POST['email'] ?? '');
                        $membership_level = trim($_POST['membership_level'] ?? 'regular');
                        $points = (int)($_POST['points'] ?? 0);
                        $customer_type = trim($_POST['customer_type'] ?? 'retail');

                        if (empty($full_name) || empty($dob) || empty($phone)) {
                            $data['error'] = "Họ tên, ngày sinh và số điện thoại là bắt buộc.";
                            break;
                        }

                        if (!preg_match('/^[0-9]{10,11}$/', $phone)) {
                            $data['error'] = "Số điện thoại phải là dãy số từ 10 đến 11 chữ số.";
                            break;
                        }

                        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $data['error'] = "Email không hợp lệ.";
                            break;
                        }

                        $result = $this->model->updateCustomer(
                            $customer_id,
                            $full_name,
                            $dob,
                            $phone,
                            $email,
                            $membership_level,
                            $points,
                            $customer_type
                        );
                        if ($result === true) {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            header("Location: " . BASE_URL . "/views/customer_management.php?message=" . urlencode("Cập nhật khách hàng thành công."));
                            exit;
                        } else {
                            $data['error'] = "Lỗi khi cập nhật khách hàng: " . $this->conn->error;
                        }
                        break;

                    case 'delete_customer':
                        $customer_id = $_POST['customer_id'];
                        $result = $this->model->deleteCustomer($customer_id);
                        if ($result === true) {
                            $data['message'] = "Xóa khách hàng thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        } else {
                            $data['error'] = "Lỗi khi xóa khách hàng: " . $this->conn->error;
                            error_log("Lỗi khi xóa khách hàng: " . $this->conn->error);
                        }
                        break;
                }
            } catch (Exception $e) {
                $data['error'] = "Lỗi hệ thống: " . $e->getMessage();
                error_log("Lỗi trong CustomerController: " . $e->getMessage());
            }
        }

        try {
            $data['customer'] = $this->model->getAllCustomersWithHistory();
        } catch (Exception $e) {
            $data['error'] = "Không thể tải dữ liệu: " . $e->getMessage();
            error_log("Lỗi khi tải dữ liệu: " . $e->getMessage());
        }

        return $data;
    }

    public function getCustomer($customer_id) {
        return $this->model->getCustomer($customer_id);
    }

    public function getCustomerHistory($customer_id) {
        $query = "SELECT appointment_id, customer_id, service_id, package_id, branch_id, appointment_time, quantity, status, note 
                  FROM appointment 
                  WHERE customer_id = ? AND customer_id IS NOT NULL";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $history = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $history;
    }

    public function getAppointmentCount($customer_id) {
        $query = "SELECT COUNT(*) as count FROM appointment WHERE customer_id = ? AND customer_id IS NOT NULL";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row['count'];
    }

    public function getPaymentHistory($customer_id) {
        $query = "SELECT a.customer_id, p.amount, p.payment_date, p.payment_method, p.status, p.note 
                  FROM payment p, appointment a 
                  WHERE p.appointment_id = a.appointment_id
                  AND customer_id = ? AND customer_id IS NOT NULL";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $history = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $history;
    }

    public function getTreatmentBookingHistory($customer_id) {
        $query = "SELECT booking_id, customer_id, treatment_id, branch_id, booking_date, status, completed_sessions 
                  FROM treatment_booking 
                  WHERE customer_id = ? AND customer_id IS NOT NULL";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $history = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $history;
    }
}
?>
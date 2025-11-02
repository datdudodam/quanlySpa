<?php
require_once __DIR__ . '/../models/AppointmentScheduleModel.php';

class AppointmentScheduleController {
    private $conn;
    private $model;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối CSDL không hợp lệ trong AppointmentScheduleController.");
            throw new Exception("Kết nối CSDL không hợp lệ.");
        }
        $this->conn = $db;
        $this->model = new AppointmentScheduleModel($db);
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public function handleRequest() {
        $response = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'schedules' => []];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $csrf_token = $_POST['csrf_token'] ?? '';

            if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
                $response['error'] = 'CSRF token không hợp lệ.';
                header('Content-Type: application/json');
                echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                exit;
            }

            try {
                switch ($action) {
                    case 'add_schedule':
                        $appointment_id = $_POST['appointment_id'] ?? '';
                        $employee_ids = isset($_POST['employee_ids']) ? (is_array($_POST['employee_ids']) ? $_POST['employee_ids'] : explode(',', $_POST['employee_ids'])) : [];
                        if (empty($employee_ids)) {
                            $response['error'] = 'Vui lòng chọn ít nhất một nhân viên.';
                            break;
                        }
                        if ($this->model->addAppointmentSchedule($appointment_id, $employee_ids)) {
                            $response['message'] = 'Phân công lịch hẹn thành công.';
                        } else {
                            $response['error'] = 'Phân công lịch hẹn thất bại. Vui lòng kiểm tra lại.';
                        }
                        break;

                    case 'edit_schedule':
                        $appointment_id = $_POST['appointment_id'] ?? '';
                        $employee_ids = isset($_POST['employee_ids']) ? (is_array($_POST['employee_ids']) ? $_POST['employee_ids'] : explode(',', $_POST['employee_ids'])) : [];
                        if (empty($employee_ids)) {
                            $response['error'] = 'Vui lòng chọn ít nhất một nhân viên.';
                            break;
                        }
                        if ($this->model->editAppointmentSchedule($appointment_id, $employee_ids)) {
                            $response['message'] = 'Chỉnh sửa phân công thành công.';
                        } else {
                            $response['error'] = 'Chỉnh sửa phân công thất bại.';
                        }
                        break;

                    case 'delete_schedule':
                        if ($_SESSION['role'] === 'receptionist') {
                            $response['error'] = 'Bạn không có quyền xóa phân công.';
                            break;
                        }
                        $schedule_id = $_POST['schedule_id'] ?? '';
                        if ($this->model->deleteAppointmentSchedule($schedule_id)) {
                            $response['message'] = 'Xóa phân công thành công.';
                        } else {
                            $response['error'] = 'Xóa phân công thất bại.';
                        }
                        break;

                    case 'filter_schedules':
                        $branch_id = $_POST['branch_id'] ?? '';
                        $response['schedules'] = $this->filterSchedules($branch_id);
                        break;

                    default:
                        $response['error'] = 'Hành động không hợp lệ.';
                }
            } catch (Exception $e) {
                $response['error'] = 'Lỗi server: ' . $e->getMessage();
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $response['csrf_token'] = $_SESSION['csrf_token'];
            header('Content-Type: application/json');
            echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            exit;
        }

        return $response;
    }

    public function searchAppointments($term, $branch_id) {
        $term = "%" . htmlspecialchars($term) . "%";
        $sql = "SELECT a.appointment_id, a.appointment_id AS appointment_code, c.full_name AS customer_name, c.email, c.phone, a.branch_id, a.service_id, s.name AS service_name, a.appointment_date 
                FROM appointment a
                JOIN customer c ON a.customer_id = c.customer_id
                JOIN service s ON a.service_id = s.service_id
                WHERE (CAST(a.appointment_id AS CHAR) LIKE ? OR c.email LIKE ? OR c.phone LIKE ?) AND a.status = 'scheduled'";
        $params = ["sss", $term, $term, $term];
        if ($branch_id) {
            $sql .= " AND a.branch_id = ?";
            $params[0] .= "i";
            $params[] = $branch_id;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param(...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $appointments = [];
        while ($row = $result->fetch_assoc()) {
            $appointments[] = [
                'id' => $row['appointment_id'],
                'label' => $row['appointment_code'] . ' - ' . $row['customer_name'] . ' (' . $row['email'] . ', ' . $row['phone'] . ') - Dịch vụ: ' . $row['service_name'],
                'service_id' => $row['service_id'],
                'service_name' => $row['service_name'],
                'appointment_date' => $row['appointment_date']
            ];
        }
        $stmt->close();
        return $appointments;
    }

    public function searchEmployees($term, $branch_id, $service_id = null, $appointment_date = null) {
        $term = "%" . htmlspecialchars($term) . "%";
        $sql = "SELECT DISTINCT e.employee_id, e.first_name, e.last_name, e.branch_id 
                FROM employee e
                JOIN employee_assignment ea ON e.employee_id = ea.employee_id";
        if ($appointment_date) {
            $sql .= " JOIN shifts sh ON e.employee_id = sh.employee_id";
        }
        $sql .= " WHERE (CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.first_name LIKE ? OR e.last_name LIKE ?)";
        $params = ["sss", $term, $term, $term];
        if ($service_id) {
            $sql .= " AND ea.service_id = ?";
            $params[0] .= "i";
            $params[] = $service_id;
        }
        if ($branch_id) {
            $sql .= " AND e.branch_id = ?";
            $params[0] .= "i";
            $params[] = $branch_id;
        }
        if ($appointment_date) {
            $sql .= " AND DATE(sh.date) = ?";
            $params[0] .= "s";
            $params[] = $appointment_date;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param(...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $full_name = trim($row['first_name'] . ' ' . $row['last_name']);
            $employees[] = [
                'id' => $row['employee_id'],
                'label' => $full_name
            ];
        }
        $stmt->close();
        return $employees;
    }

    public function filterSchedules($branch_id) {
        $sql = "SELECT s.schedule_id, s.appointment_id, a.appointment_id AS appointment_code, c.full_name AS customer_name, 
                       GROUP_CONCAT(CONCAT(e.first_name, ' ', e.last_name)) AS employee_names,
                       GROUP_CONCAT(s.employee_id) AS employee_ids
                FROM appointment_schedules s
                JOIN appointment a ON s.appointment_id = a.appointment_id
                JOIN customer c ON a.customer_id = c.customer_id
                JOIN employee e ON s.employee_id = e.employee_id";
        $params = [];
        if ($branch_id) {
            $sql .= " WHERE a.branch_id = ?";
            $params = ["i", $branch_id];
            $sql .= " GROUP BY s.appointment_id, s.schedule_id";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param(...$params);
        } else {
            $sql .= " GROUP BY s.appointment_id, s.schedule_id";
            $stmt = $this->conn->prepare($sql);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $schedules = [];
        while ($row = $result->fetch_assoc()) {
            $schedules[] = [
                'schedule_id' => $row['schedule_id'],
                'appointment_id' => $row['appointment_id'],
                'appointment_code' => $row['appointment_code'],
                'customer_name' => $row['customer_name'],
                'employee_names' => $row['employee_names'],
                'employee_ids' => $row['employee_ids']
            ];
        }
        $stmt->close();
        return $schedules;
    }

    public function getEmployeesByAppointment($appointment_id) {
        $sql = "SELECT employee_id FROM appointment_schedules WHERE appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $appointment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $employee_ids = [];
        while ($row = $result->fetch_assoc()) {
            $employee_ids[] = $row['employee_id'];
        }
        $stmt->close();
        return $employee_ids;
    }
}
?>
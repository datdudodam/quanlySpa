<?php
require_once __DIR__ . '/../models/AttendanceModel.php';

class AttendanceController {
    private $conn;
    private $model;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối CSDL không hợp lệ trong AttendanceController.");
            throw new Exception("Kết nối CSDL không hợp lệ.");
        }
        $this->conn = $db;
        $this->model = new AttendanceModel($db);
    }

    public function handleRequest() {
        $response = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'attendance' => []];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $csrf_token = $_POST['csrf_token'] ?? '';

            if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
                $response['error'] = 'CSRF token không hợp lệ.';
                return $this->sendResponse($response);
            }

            // Xử lý lấy danh sách nhân viên có lịch làm việc
            if ($action === 'get_employees_with_shift') {
                $date = $_POST['date'] ?? '';
                $query = $_POST['query'] ?? '';
                $employees = [];
                $sql = "SELECT DISTINCT e.employee_id, e.last_name, e.first_name 
                        FROM employee e 
                        JOIN shifts s ON e.employee_id = s.employee_id 
                        WHERE s.work_day = ? 
                        AND CONCAT(e.last_name, ' ', e.first_name) LIKE ?";
                if ($_SESSION['role'] === 'manager' && isset($_SESSION['branch_id'])) {
                    $sql .= " AND e.branch_id = ?";
                    $stmt = $this->conn->prepare($sql);
                    if ($stmt) {
                        $searchTerm = "%$query%";
                        $stmt->bind_param("sss", $date, $searchTerm, $_SESSION['branch_id']);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        while ($row = $result->fetch_assoc()) {
                            $employees[] = ['id' => $row['employee_id'], 'name' => $row['last_name'] . ' ' . $row['first_name']];
                        }
                        $stmt->close();
                    }
                } else {
                    $stmt = $this->conn->prepare($sql);
                    if ($stmt) {
                        $searchTerm = "%$query%";
                        $stmt->bind_param("ss", $date, $searchTerm);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        while ($row = $result->fetch_assoc()) {
                            $employees[] = ['id' => $row['employee_id'], 'name' => $row['last_name'] . ' ' . $row['first_name']];
                        }
                        $stmt->close();
                    }
                }
                $response['employees'] = $employees;
                return $this->sendResponse($response);
            }

            switch ($action) {
                case 'add_attendance':
                    $employeeId = $_POST['employee_id'] ?? '';
                    $date = $_POST['date'] ?? '';
                    $checkInTime = $_POST['check_in_time'] ?? '';
                    $checkOutTime = $_POST['check_out_time'] ?? '';
                    $status = $_POST['status'] ?? 'present';
                    if (!$this->model->hasShift($employeeId, $date)) {
                        $response['error'] = 'Nhân viên không có lịch làm việc trong ngày này.';
                    } elseif ($this->model->addAttendance($employeeId, $date, $checkInTime, $checkOutTime, $status)) {
                        $response['message'] = 'Thêm chấm công thành công.';
                    } else {
                        $response['error'] = 'Thêm chấm công thất bại.';
                    }
                    break;

                case 'update_attendance':
                    $attendanceId = $_POST['attendance_id'] ?? '';
                    $employeeId = $_POST['employee_id'] ?? '';
                    $date = $_POST['date'] ?? '';
                    $checkInTime = $_POST['check_in_time'] ?? '';
                    $checkOutTime = $_POST['check_out_time'] ?? '';
                    $status = $_POST['status'] ?? 'present';
                    if (!$this->model->hasShift($employeeId, $date)) {
                        $response['error'] = 'Nhân viên không có lịch làm việc trong ngày này.';
                    } elseif ($this->model->updateAttendance($attendanceId, $employeeId, $date, $checkInTime, $checkOutTime, $status)) {
                        $response['message'] = 'Cập nhật chấm công thành công.';
                    } else {
                        $response['error'] = 'Cập nhật chấm công thất bại.';
                    }
                    break;

                case 'delete_attendance':
                    $attendanceId = $_POST['attendance_id'] ?? '';
                    if ($this->model->deleteAttendance($attendanceId)) {
                        $response['message'] = 'Xóa chấm công thành công.';
                    } else {
                        $response['error'] = 'Xóa chấm công thất bại.';
                    }
                    break;

                default:
                    $response['error'] = 'Hành động không hợp lệ.';
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $response['csrf_token'] = $_SESSION['csrf_token'];
        }

        return $this->sendResponse($response);
    }

    private function sendResponse($response) {
        header('Content-Type: application/json');
        $jsonResponse = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($jsonResponse === false) {
            error_log("Lỗi json_encode: " . json_last_error_msg());
            echo json_encode(['error' => 'Lỗi server: Không thể tạo dữ liệu JSON.']);
        } else {
            echo $jsonResponse;
        }
        exit;
    }
}
?>
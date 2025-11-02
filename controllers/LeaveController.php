<?php
require_once __DIR__ . '/../models/LeaveModel.php';

class LeaveController {
    private $conn;
    private $model;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối CSDL không hợp lệ trong LeaveController.");
            throw new Exception("Kết nối CSDL không hợp lệ.");
        }
        $this->conn = $db;
        $this->model = new LeaveModel($db);
    }

    public function handleRequest() {
        $response = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'leaves' => []];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $csrf_token = $_POST['csrf_token'] ?? '';

            if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
                $response['error'] = 'CSRF token không hợp lệ.';
                return $this->sendResponse($response);
            }

            switch ($action) {
                case 'add_leave':
                    $employeeId = $_POST['employee_id'] ?? '';
                    $startDate = $_POST['start_date'] ?? '';
                    $endDate = $_POST['end_date'] ?? '';
                    $reason = $_POST['reason'] ?? '';
                    $status = $_POST['status'] ?? 'pending';
                    if ($this->model->addLeave($employeeId, $startDate, $endDate, $reason, $status)) {
                        $response['message'] = 'Thêm lịch nghỉ thành công.';
                    } else {
                        $response['error'] = 'Thêm lịch nghỉ thất bại.';
                    }
                    break;

                case 'update_leave':
                    $leaveId = $_POST['leave_id'] ?? '';
                    $employeeId = $_POST['employee_id'] ?? '';
                    $startDate = $_POST['start_date'] ?? '';
                    $endDate = $_POST['end_date'] ?? '';
                    $reason = $_POST['reason'] ?? '';
                    $status = $_POST['status'] ?? 'pending';
                    if ($this->model->updateLeave($leaveId, $employeeId, $startDate, $endDate, $reason, $status)) {
                        $response['message'] = 'Cập nhật lịch nghỉ thành công.';
                    } else {
                        $response['error'] = 'Cập nhật lịch nghỉ thất bại.';
                    }
                    break;

                case 'delete_leave':
                    $leaveId = $_POST['leave_id'] ?? '';
                    if ($this->model->deleteLeave($leaveId)) {
                        $response['message'] = 'Xóa lịch nghỉ thành công.';
                    } else {
                        $response['error'] = 'Xóa lịch nghỉ thất bại.';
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
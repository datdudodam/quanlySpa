<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/ShiftModel.php';

class ShiftController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new ShiftModel($conn);
    }

    public function handleRequest() {
        // Initialize $data with default values
        $data = [
            'shifts' => [],
            'employee' => [],
            'message' => '',
            'error' => '',
            'csrf_token' => '',
            'current_date' => date('Y-m-d') // Ensure current_date is always set
        ];

        // Check user authentication and role
        if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager'])) {
            $data['error'] = "Bạn không có quyền truy cập. Vui lòng đăng nhập.";
            $data['redirect'] = BASE_URL . '/views/login_view.php';
            error_log("[DEBUG] Unauthorized access attempt: " . print_r($_SESSION, true));
            return $this->returnResponse($data);
        }

        // Ensure CSRF token is set
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        $data['csrf_token'] = $_SESSION['csrf_token'];

        $role = $_SESSION['role'];
        $branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;
        error_log("[DEBUG] User role: $role, Branch ID: $branch_id");

        // Load employees
        $data['employee'] = $this->model->getEmployees($role === 'manager' ? $branch_id : null);
        error_log("[DEBUG] Employees loaded: " . print_r($data['employee'], true));

        // Handle success message from GET
        if (isset($_GET['message'])) {
            $data['message'] = urldecode($_GET['message']);
        }

        // Handle POST requests
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            $csrf_token = $_POST['csrf_token'] ?? '';
            if (!isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
                $data['error'] = "Token CSRF không hợp lệ.";
                error_log("[DEBUG] CSRF token mismatch. Sent: $csrf_token, Expected: {$_SESSION['csrf_token']}");
                return $this->returnResponse($data);
            }

            try {
                switch ($_POST['action']) {
                    case 'filter_shifts_by_time':
                        $shift = trim($_POST['filter_shift'] ?? '');
                        $date = trim($_POST['filter_date'] ?? '');
                        error_log("[DEBUG] filter_shifts_by_time - Input: shift=$shift, date=$date");

                        if (empty($shift)) {
                            $data['error'] = "Vui lòng chọn ca.";
                            break;
                        }
                        if (empty($date)) {
                            $data['error'] = "Vui lòng chọn ngày.";
                            break;
                        }

                        if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $date)) {
                            $data['error'] = "Định dạng ngày không hợp lệ.";
                            error_log("[DEBUG] Invalid date format: $date");
                            break;
                        }

                        $data['shifts'] = $this->model->getShiftsByNameAndDate(
                            $date,
                            $role === 'manager' ? $branch_id : null,
                            $shift === 'all' ? null : $shift
                        ) ?: [];
                        error_log("[DEBUG] filter_shifts_by_time - Shifts returned: " . print_r($data['shifts'], true));
                        break;

                    case 'add_shift':
                        if ($role !== 'admin' && $role !== 'manager') {
                            $data['error'] = "Bạn không có quyền thêm ca làm.";
                            break;
                        }

                        $name = trim($_POST['name'] ?? '');
                        $start_time = trim($_POST['start_time'] ?? '');
                        $end_time = trim($_POST['end_time'] ?? '');
                        $date = trim($_POST['date'] ?? '');
                        $employee_id = !empty($_POST['employee_id']) ? (int)$_POST['employee_id'] : null;

                        error_log("[DEBUG] add_shift - Input: name=$name, start_time=$start_time, end_time=$end_time, date=$date, employee_id=$employee_id");

                        if (empty($name) || empty($start_time) || empty($end_time) || empty($date)) {
                            $data['error'] = "Tên ca, thời gian bắt đầu, thời gian kết thúc và ngày là bắt buộc.";
                            break;
                        }

                        $start_time = $this->normalizeTimeFormat($start_time);
                        $end_time = $this->normalizeTimeFormat($end_time);

                        if (!preg_match("/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/", $start_time) || 
                            !preg_match("/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/", $end_time)) {
                            error_log("[DEBUG] Invalid time format - start_time: $start_time, end_time: $end_time");
                            $data['error'] = "Định dạng thời gian không hợp lệ.";
                            break;
                        }

                        if (strtotime($end_time) <= strtotime($start_time)) {
                            $data['error'] = "Thời gian kết thúc phải sau thời gian bắt đầu.";
                            break;
                        }

                        $branch_id = null;
                        if ($employee_id) {
                            $branch_id = $this->model->getBranchIdByEmployeeId($employee_id);
                            if (!$branch_id) {
                                $data['error'] = "Không tìm thấy chi nhánh của nhân viên.";
                                break;
                            }
                        } elseif ($role === 'manager') {
                            $branch_id = $_SESSION['branch_id'];
                        }

                        if ($employee_id && $this->model->checkDuplicateShift($employee_id, $date)) {
                            $data['error'] = "Nhân viên này đã được gán ca trong ngày $date.";
                            break;
                        }

                        try {
                            $start = new DateTime("1970-01-01 $start_time");
                            $end = new DateTime("1970-01-01 $end_time");
                            if ($end <= $start) {
                                $end->modify('+1 day');
                            }
                            $interval = $start->diff($end);
                            $hours = $interval->h + ($interval->days * 24);
                        } catch (Exception $e) {
                            $data['error'] = "Lỗi tính toán thời gian: " . $e->getMessage();
                            error_log("[DEBUG] DateTime error: " . $e->getMessage());
                            break;
                        }

                        $note = '';
                        $start_hour = (int)$start->format('H');
                        $end_hour = (int)$end->format('H');
                        if (($start_hour >= 22 || $start_hour < 6) || ($end_hour >= 22 || $end_hour < 6)) {
                            $note = 'Ca đêm';
                        } else {
                            if ($hours >= 8) {
                                $extra_hours = $hours - 8;
                                $note = "Tăng ca {$extra_hours}h";
                            } else {
                                $note = 'Bình thường';
                            }
                        }

                        $result = $this->model->addShift($name, $start_time, $end_time, $date, $branch_id, $employee_id, $note);
                        if ($result) {
                            $data['message'] = "Thêm ca làm thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                            $data['shifts'] = $this->model->getAllShifts($role === 'manager' ? $branch_id : null) ?: [];
                            error_log("[DEBUG] Shift added successfully, new CSRF token: {$_SESSION['csrf_token']}");
                        } else {
                            $data['error'] = "Lỗi khi thêm ca làm: " . $this->conn->error;
                            error_log("[DEBUG] SQL Error (add_shift): " . $this->conn->error);
                        }
                        break;

                    case 'update_shift':
                        if ($role !== 'admin' && $role !== 'manager') {
                            $data['error'] = "Bạn không có quyền sửa ca làm.";
                            break;
                        }

                        $shift_id = (int)($_POST['shift_id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $start_time = trim($_POST['start_time'] ?? '');
                        $end_time = trim($_POST['end_time'] ?? '');
                        $date = trim($_POST['date'] ?? '');
                        $employee_id = !empty($_POST['employee_id']) ? (int)$_POST['employee_id'] : null;

                        error_log("[DEBUG] update_shift - Input: shift_id=$shift_id, name=$name, start_time=$start_time, end_time=$end_time, date=$date, employee_id=$employee_id");

                        if (empty($name) || empty($start_time) || empty($end_time) || empty($date) || !$shift_id) {
                            $data['error'] = "Tên ca, thời gian bắt đầu, thời gian kết thúc, ngày và ID ca là bắt buộc.";
                            break;
                        }

                        $start_time = $this->normalizeTimeFormat($start_time);
                        $end_time = $this->normalizeTimeFormat($end_time);

                        if (!preg_match("/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/", $start_time) || 
                            !preg_match("/^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/", $end_time)) {
                            error_log("[DEBUG] Invalid time format - start_time: $start_time, end_time: $end_time");
                            $data['error'] = "Định dạng thời gian không hợp lệ.";
                            break;
                        }

                        if (strtotime($end_time) <= strtotime($start_time)) {
                            $data['error'] = "Thời gian kết thúc phải sau thời gian bắt đầu.";
                            break;
                        }

                        $shift = $this->model->getShift($shift_id);
                        if (!$shift) {
                            $data['error'] = "Ca làm không tồn tại.";
                            break;
                        }

                        if ($role === 'manager' && $shift['branch_id'] !== $_SESSION['branch_id']) {
                            $data['error'] = "Bạn chỉ có thể sửa ca làm thuộc chi nhánh của mình.";
                            break;
                        }

                        $branch_id = null;
                        if ($employee_id) {
                            $branch_id = $this->model->getBranchIdByEmployeeId($employee_id);
                            if (!$branch_id) {
                                $data['error'] = "Không tìm thấy chi nhánh của nhân viên.";
                                break;
                            }
                        } elseif ($role === 'manager') {
                            $branch_id = $_SESSION['branch_id'];
                        }

                        if ($employee_id && $this->model->checkDuplicateShift($employee_id, $date) && 
                            $shift['employee_id'] != $employee_id) {
                            $data['error'] = "Nhân viên này đã được gán ca trong ngày $date.";
                            break;
                        }

                        try {
                            $start = new DateTime("1970-01-01 $start_time");
                            $end = new DateTime("1970-01-01 $end_time");
                            if ($end <= $start) {
                                $end->modify('+1 day');
                            }
                            $interval = $start->diff($end);
                            $hours = $interval->h + ($interval->days * 24);
                        } catch (Exception $e) {
                            $data['error'] = "Lỗi tính toán thời gian: " . $e->getMessage();
                            error_log("[DEBUG] DateTime error: " . $e->getMessage());
                            break;
                        }

                        $note = '';
                        $start_hour = (int)$start->format('H');
                        $end_hour = (int)$end->format('H');
                        if (($start_hour >= 22 || $start_hour < 6) || ($end_hour >= 22 || $end_hour < 6)) {
                            $note = 'Ca đêm';
                        } else {
                            if ($hours >= 8) {
                                $extra_hours = $hours - 8;
                                $note = "Tăng ca {$extra_hours}h";
                            } else {
                                $note = 'Bình thường';
                            }
                        }

                        $result = $this->model->updateShift($shift_id, $name, $start_time, $end_time, $date, $branch_id, $employee_id, $note);
                        if ($result) {
                            $data['message'] = "Cập nhật ca làm thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                            $data['shifts'] = $this->model->getAllShifts($role === 'manager' ? $branch_id : null) ?: [];
                            error_log("[DEBUG] Shift updated successfully, new CSRF token: {$_SESSION['csrf_token']}");
                        } else {
                            $data['error'] = "Lỗi khi cập nhật ca làm: " . $this->conn->error;
                            error_log("[DEBUG] SQL Error (update_shift): " . $this->conn->error);
                        }
                        break;

                    case 'delete_shift':
                        if ($role !== 'admin' && $role !== 'manager') {
                            $data['error'] = "Bạn không có quyền xóa ca làm.";
                            break;
                        }

                        $shift_id = (int)($_POST['shift_id'] ?? 0);
                        $shift = $this->model->getShift($shift_id);
                        if ($role === 'manager' && $shift['branch_id'] !== $_SESSION['branch_id']) {
                            $data['error'] = "Bạn chỉ có thể xóa ca làm thuộc chi nhánh của mình.";
                            break;
                        }

                        $result = $this->model->deleteShift($shift_id);
                        if ($result) {
                            $data['message'] = "Xóa ca làm thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                            $data['shifts'] = $this->model->getAllShifts($role === 'manager' ? $branch_id : null) ?: [];
                            error_log("[DEBUG] Shift deleted successfully, new CSRF token: {$_SESSION['csrf_token']}");
                        } else {
                            $data['error'] = "Lỗi khi xóa ca làm: " . $this->conn->error;
                            error_log("[DEBUG] SQL Error (delete_shift): " . $this->conn->error);
                        }
                        break;

                    default:
                        $data['error'] = "Hành động không hợp lệ.";
                        break;
                }
            } catch (Exception $e) {
                $data['error'] = "Lỗi hệ thống: " . $e->getMessage();
                error_log("[DEBUG] Error in ShiftController: " . $e->getMessage());
            }

            return $this->returnResponse($data);
        }

        // Load initial shifts with fallback for current_date
        try {
            $date = $data['current_date'] ?? date('Y-m-d'); // Fallback to current date
            error_log("[DEBUG] Loading initial shifts for date: $date");
            $data['shifts'] = $this->model->getShiftsByNameAndDate(
                $date,
                $role === 'manager' ? $branch_id : null,
                null
            ) ?: [];
            error_log("[DEBUG] Initial shifts loaded: " . print_r($data['shifts'], true));
        } catch (Exception $e) {
            $data['error'] = "Không thể tải dữ liệu: " . $e->getMessage();
            error_log("[DEBUG] Error loading shifts: " . $e->getMessage());
        }

        return $data;
    }

    public function getShift($shift_id) {
        return $this->model->getShift($shift_id);
    }

    public function getEmployees($branch_id = null) {
        return $this->model->getEmployees($branch_id);
    }

    public function updateSalary($emp_id, $total_salary, $notes = '') {
        $query = "INSERT INTO salary_history (employee_id, salary_amount, updated_at, notes) VALUES (?, ?, NOW(), ?) 
                ON DUPLICATE KEY UPDATE salary_amount = ?, updated_at = NOW(), notes = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param('iissi', $emp_id, $total_salary, $notes, $total_salary, $notes);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    private function normalizeTimeFormat($time) {
        $time = trim($time);
        if (preg_match("/^(\d{1,2}:\d{2}):\d{2}$/", $time, $matches)) {
            $time = $matches[1];
        }
        if (preg_match("/^(\d):(\d{2})$/", $time, $matches)) {
            $time = sprintf("%02d:%s", $matches[1], $matches[2]);
        }
        return $time;
    }

    private function returnResponse($data) {
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
            $data['csrf_token'] = $_SESSION['csrf_token'];
            echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            exit;
        }
        return $data;
    }
}
?>
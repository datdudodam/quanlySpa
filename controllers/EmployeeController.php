<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/EmployeeModel.php';

class EmployeeController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new EmployeeModel($conn);
    }

    public function handleRequest() {
        $data = [
            'employees' => [],
            'message' => '',
            'error' => '',
            'csrf_token' => ''
        ];

        // Kiểm tra đăng nhập và quyền ngay từ đầu
        if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'manager', 'receptionist'])) {
            $data['error'] = "Bạn không có quyền truy cập. Vui lòng đăng nhập.";
            $data['redirect'] = BASE_URL . '/views/login_view.php';
            return $this->returnResponse($data);
        }

        $role = $_SESSION['role'];
        $branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;

        if (isset($_GET['message'])) {
            $data['message'] = urldecode($_GET['message']);
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            $csrf_token = $_POST['csrf_token'] ?? '';
            if (!isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
                $data['error'] = "Token CSRF không hợp lệ.";
                return $this->returnResponse($data);
            }

            try {
                switch ($_POST['action']) {
                    case 'add_employee':
                        if ($role !== 'admin' && $role !== 'manager') {
                            $data['error'] = "Bạn không có quyền thêm nhân viên.";
                            break;
                        }

                        $branch_id = (int)($_POST['branch_id'] ?? 0);
                        if ($role === 'manager' && $branch_id !== $_SESSION['branch_id']) {
                            $data['error'] = "Bạn chỉ có thể thêm nhân viên cho chi nhánh của mình.";
                            break;
                        }

                        $first_name = trim($_POST['first_name'] ?? '');
                        $last_name = trim($_POST['last_name'] ?? '');
                        $email = trim($_POST['email'] ?? '');
                        $phone = trim($_POST['phone'] ?? '');
                        $birth_date = trim($_POST['birth_date'] ?? '');
                        $address = trim($_POST['address'] ?? '');
                        $position = trim($_POST['position'] ?? '');
                        $specialization = trim($_POST['specialization'] ?? '');
                        $salary = (float)($_POST['salary'] ?? 0);
                        $role_input = trim($_POST['role'] ?? 'staff');
                        $image_path = '';
                        $experience = (int)($_POST['experience'] ?? 0);

                        // Ràng buộc dữ liệu chỉ cho email, số điện thoại, và ngày sinh
                        // Email: nếu có thì phải đúng định dạng
                        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $data['error'] = "Email không đúng định dạng.";
                            break;
                        }

                        // Số điện thoại: nếu có thì phải là số và đúng 10 chữ số
                        if (!empty($phone)) {
                            if (!preg_match("/^[0-9]{10}$/", $phone)) {
                                $data['error'] = "Số điện thoại phải là số và có đúng 10 chữ số.";
                                break;
                            }
                        }

                        // Ngày sinh: nếu có thì nhân viên phải từ 18 tuổi trở lên
                        if (!empty($birth_date)) {
                            $birth = new DateTime($birth_date);
                            $today = new DateTime('2025-05-25'); // Ngày hiện tại
                            $age = $today->diff($birth)->y;
                            if ($age < 18) {
                                $data['error'] = "Nhân viên phải từ 18 tuổi trở lên.";
                                break;
                            }
                        }

                        if (empty($first_name) || empty($last_name) || empty($position)) {
                            $data['error'] = "Tên, họ và vị trí là bắt buộc.";
                            break;
                        }

                        if ($salary < 0) {
                            $data['error'] = "Lương không được âm.";
                            break;
                        }

                        if ($experience < 0) {
                            $data['error'] = "Kinh nghiệm không được âm.";
                            break;
                        }

                        if (!in_array($role_input, ['staff', 'manager', 'receptionist'])) {
                            $data['error'] = "Vai trò không hợp lệ.";
                            break;
                        }

                        // Xử lý upload ảnh
                        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                            $upload_dir = BASE_PATH . '/assets/img/employees/';
                            $file_name = uniqid() . '_' . basename($_FILES['image']['name']);
                            $target_file = $upload_dir . $file_name;

                            $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
                            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
                            if (!in_array($imageFileType, $allowed_types)) {
                                $data['error'] = "Chỉ hỗ trợ các định dạng ảnh: JPG, JPEG, PNG, GIF.";
                                break;
                            }

                            if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                                $data['error'] = "Kích thước ảnh không được vượt quá 5MB.";
                                break;
                            }

                            if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                                $image_path = '/assets/img/employees/' . $file_name;
                            } else {
                                $data['error'] = "Lỗi khi tải ảnh lên server.";
                                break;
                            }
                        }

                        $result = $this->model->addEmployee($branch_id, $first_name, $last_name, $email, $phone, $birth_date, $address, $position, $specialization, $salary, $role_input, $image_path, $experience);
                        if ($result === true) {
                            $data['message'] = "Thêm nhân viên thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                            if ($role === 'manager' || $role === 'receptionist') {
                                $data['employees'] = $this->model->getEmployeesByBranch($branch_id) ?: [];
                            } else {
                                $data['employees'] = $this->model->getAllEmployees() ?: [];
                            }
                        } else {
                            $data['error'] = "Lỗi khi thêm nhân viên: " . $this->conn->error;
                        }
                        break;

                    case 'update_employee':
                        if ($role !== 'admin' && $role !== 'manager') {
                            $data['error'] = "Bạn không có quyền cập nhật nhân viên.";
                            break;
                        }

                        $employee_id = (int)($_POST['employee_id'] ?? 0);
                        $employee = $this->model->getEmployee($employee_id);
                        if ($role === 'manager' && $employee['branch_id'] !== $_SESSION['branch_id']) {
                            $data['error'] = "Bạn chỉ có thể cập nhật nhân viên thuộc chi nhánh của mình.";
                            break;
                        }

                        $branch_id = (int)($_POST['branch_id'] ?? 0);
                        if ($role === 'manager' && $branch_id !== $_SESSION['branch_id']) {
                            $data['error'] = "Bạn chỉ có thể cập nhật nhân viên trong chi nhánh của mình.";
                            break;
                        }

                        $first_name = trim($_POST['first_name'] ?? '');
                        $last_name = trim($_POST['last_name'] ?? '');
                        $email = trim($_POST['email'] ?? '');
                        $phone = trim($_POST['phone'] ?? '');
                        $birth_date = trim($_POST['birth_date'] ?? '');
                        $address = trim($_POST['address'] ?? '');
                        $position = trim($_POST['position'] ?? '');
                        $specialization = trim($_POST['specialization'] ?? '');
                        $salary = (float)($_POST['salary'] ?? 0);
                        $role_input = trim($_POST['role'] ?? 'staff');
                        $experience = (int)($_POST['experience'] ?? 0);
                        $image_path = $_POST['current_image'] ?? '';

                        if (empty($first_name) || empty($last_name) || empty($position)) {
                            $data['error'] = "Tên, họ và vị trí là bắt buộc.";
                            break;
                        }

                        if ($salary < 0) {
                            $data['error'] = "Lương không được âm.";
                            break;
                        }

                        if ($experience < 0) {
                            $data['error'] = "Kinh nghiệm không được âm.";
                            break;
                        }

                        if (!in_array($role_input, ['staff', 'manager', 'receptionist'])) {
                            $data['error'] = "Vai trò không hợp lệ.";
                            break;
                        }

                        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                            $upload_dir = BASE_PATH . '/assets/img/employees/';
                            $file_name = uniqid() . '_' . basename($_FILES['image']['name']);
                            $target_file = $upload_dir . $file_name;

                            $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
                            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
                            if (!in_array($imageFileType, $allowed_types)) {
                                $data['error'] = "Chỉ hỗ trợ các định dạng ảnh: JPG, JPEG, PNG, GIF.";
                                break;
                            }

                            if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                                $data['error'] = "Kích thước ảnh không được vượt quá 5MB.";
                                break;
                            }

                            if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                                $image_path = '/assets/img/employees/' . $file_name;
                                if (!empty($_POST['current_image']) && file_exists(BASE_PATH . $_POST['current_image'])) {
                                    unlink(BASE_PATH . $_POST['current_image']);
                                }
                            } else {
                                $data['error'] = "Lỗi khi tải ảnh lên server.";
                                break;
                            }
                        }

                        $result = $this->model->updateEmployee($employee_id, $branch_id, $first_name, $last_name, $email, $phone, $birth_date, $address, $position, $specialization, $salary, $role_input, $image_path, $experience);
                        if ($result === true) {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['message'] = "Cập nhật nhân viên thành công.";
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                            if ($role === 'manager' || $role === 'receptionist') {
                                $data['employees'] = $this->model->getEmployeesByBranch($branch_id) ?: [];
                            } else {
                                $data['employees'] = $this->model->getAllEmployees() ?: [];
                            }
                        } else {
                            $data['error'] = "Lỗi khi cập nhật nhân viên: " . $this->conn->error;
                        }
                        break;

                    case 'delete_employee':
                        if ($role !== 'admin' && $role !== 'manager') {
                            $data['error'] = "Bạn không có quyền xóa nhân viên.";
                            break;
                        }

                        $employee_id = (int)($_POST['employee_id'] ?? 0);
                        $employee = $this->model->getEmployee($employee_id);
                        if ($role === 'manager' && $employee['branch_id'] !== $_SESSION['branch_id']) {
                            $data['error'] = "Bạn chỉ có thể xóa nhân viên thuộc chi nhánh của mình.";
                            break;
                        }

                        if ($employee && !empty($employee['image']) && file_exists(BASE_PATH . $employee['image'])) {
                            unlink(BASE_PATH . $employee['image']);
                        }
                        $result = $this->model->deleteEmployee($employee_id);
                        if ($result === true) {
                            $data['message'] = "Xóa nhân viên thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                            if ($role === 'manager' || $role === 'receptionist') {
                                $data['employees'] = $this->model->getEmployeesByBranch($branch_id) ?: [];
                            } else {
                                $data['employees'] = $this->model->getAllEmployees() ?: [];
                            }
                        } else {
                            $data['error'] = "Lỗi khi xóa nhân viên: " . $this->conn->error;
                        }
                        break;

                    case 'search_employee':
                        $keyword = trim($_POST['keyword'] ?? '');
                        if ($role === 'manager' || $role === 'receptionist') {
                            $data['employees'] = $this->model->searchEmployees($keyword, $branch_id);
                        } else {
                            $data['employees'] = $this->model->searchEmployees($keyword);
                        }
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $data['csrf_token'] = $_SESSION['csrf_token'];
                        break;

                    case 'check_attendance':
                        $employee_id = (int)($_POST['employee_id'] ?? 0);
                        $date = $_POST['date'] ?? '';
                        $check_in = $_POST['check_in'] ?? '';
                        $check_out = $_POST['check_out'] ?? '';
                        $status = trim($_POST['status'] ?? 'present');

                        $check_in = $date . ' ' . $check_in . ':00';
                        $check_out = $date . ' ' . $check_out . ':00';

                        if (strtotime($check_out) <= strtotime($check_in)) {
                            $data['error'] = "Giờ ra phải lớn hơn giờ vào.";
                            break;
                        }

                        if (!in_array($status, ['present', 'absent', 'late'])) {
                            $data['error'] = "Trạng thái không hợp lệ.";
                            break;
                        }

                        $result = $this->model->addAttendance($employee_id, $date, $check_in, $check_out, $status);
                        if ($result === true) {
                            $data['message'] = "Chấm công thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi chấm công: " . $this->conn->error;
                        }
                        break;

                    case 'manage_leave':
                        $employee_id = (int)($_POST['employee_id'] ?? 0);
                        $start_date = $_POST['start_date'] ?? '';
                        $end_date = $_POST['end_date'] ?? '';
                        $reason = trim($_POST['reason'] ?? '');

                        if (strtotime($end_date) < strtotime($start_date)) {
                            $data['error'] = "Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.";
                            break;
                        }

                        $result = $this->model->addLeave($employee_id, $start_date, $end_date, $reason);
                        if ($result === true) {
                            $data['message'] = "Yêu cầu lịch nghỉ đã được gửi.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi gửi yêu cầu lịch nghỉ: " . $this->conn->error;
                        }
                        break;

                    case 'add_work_shift':
                        $employee_id = (int)($_POST['employee_id'] ?? 0);
                        $start_time = $_POST['start_time'] ?? '';
                        $end_time = $_POST['end_time'] ?? '';

                        if (strtotime($end_time) <= strtotime($start_time)) {
                            $data['error'] = "Thời gian kết thúc phải lớn hơn thời gian bắt đầu.";
                            break;
                        }

                        $result = $this->model->addWorkShift($employee_id, $start_time, $end_time);
                        if ($result === true) {
                            $data['message'] = "Thêm ca làm việc thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi thêm ca làm việc: " . $this->conn->error;
                        }
                        break;

                    case 'update_work_shift':
                        $shift_id = (int)($_POST['shift_id'] ?? 0);
                        $start_time = $_POST['start_time'] ?? '';
                        $end_time = $_POST['end_time'] ?? '';

                        if (strtotime($end_time) <= strtotime($start_time)) {
                            $data['error'] = "Thời gian kết thúc phải lớn hơn thời gian bắt đầu.";
                            break;
                        }

                        $result = $this->model->updateWorkShift($shift_id, $start_time, $end_time);
                        if ($result === true) {
                            $data['message'] = "Cập nhật ca làm việc thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi cập nhật ca làm việc: " . $this->conn->error;
                        }
                        break;

                    case 'delete_work_shift':
                        $shift_id = (int)($_POST['shift_id'] ?? 0);
                        $result = $this->model->deleteWorkShift($shift_id);
                        if ($result === true) {
                            $data['message'] = "Xóa ca làm việc thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi xóa ca làm việc: " . $this->conn->error;
                        }
                        break;

                    default:
                        $data['error'] = "Hành động không hợp lệ.";
                        break;
                }
            } catch (Exception $e) {
                $data['error'] = "Lỗi hệ thống: " . $e->getMessage();
                error_log("Lỗi trong EmployeeController: " . $e->getMessage());
            }

            return $this->returnResponse($data);
        }

        try {
            if ($role === 'manager' || $role === 'receptionist') {
                $data['employees'] = $this->model->getEmployeesByBranch($branch_id) ?: [];
            } else {
                $data['employees'] = $this->model->getAllEmployees() ?: [];
            }
        } catch (Exception $e) {
            $data['error'] = "Không thể tải dữ liệu: " . $e->getMessage();
            error_log("Lỗi khi tải dữ liệu: " . $e->getMessage());
        }

        return $data;
    }

    public function getEmployeeName($employeeId) {
        $data = ['name' => '', 'error' => ''];
        try {
            if (empty($employeeId)) {
                throw new Exception("ID nhân viên không hợp lệ.");
            }
            $employee = $this->model->getEmployee($employeeId);
            if ($employee && isset($employee['first_name']) && isset($employee['last_name'])) {
                $data['name'] = trim($employee['first_name'] . ' ' . $employee['last_name']);
            } else {
                $data['error'] = "Không tìm thấy nhân viên.";
            }
        } catch (Exception $e) {
            $data['error'] = "Lỗi khi lấy tên nhân viên: " . $e->getMessage();
            error_log("Lỗi getEmployeeName: " . $e->getMessage());
        }
        $this->returnResponse($data);
    }

    public function getEmployee($employee_id) {
        return $this->model->getEmployee($employee_id);
    }

    public function getLeaves($employee_id) {
        return $this->model->getLeaves($employee_id);
    }

    public function getAttendance($employee_id) {
        return $this->model->getAttendance($employee_id);
    }

    public function getWorkShifts($employee_id) {
        return $this->model->getWorkShifts($employee_id);
    }

    public function getWorkShiftForDate($employee_id, $date) {
        return $this->model->getWorkShiftForDate($employee_id, $date);
    }

    private function returnResponse($data) {
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
}

// Xử lý yêu cầu trực tiếp
if (isset($_GET['action']) && $_GET['action'] === 'get_employee_name' && isset($_GET['employee_id'])) {
    $controller = new EmployeeController($conn);
    $controller->getEmployeeName($_GET['employee_id']);
}
?>
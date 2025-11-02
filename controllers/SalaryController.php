<?php
ob_start();
require_once __DIR__ . '/../config/config.php';

class SalaryController {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function getEmployeesWithSalary($month, $year, $branch_id = null) {
        $sql = "SELECT e.employee_id, CONCAT(e.last_name, ' ', e.first_name) AS full_name, 
                       COALESCE(s.billing_salary, e.salary) AS salary,
                       COALESCE(s.insurance_bhtn, 0) + COALESCE(s.insurance_bhyt, 0) + COALESCE(s.insurance_bhxh, 0) + COALESCE(s.advance_salary, 0) AS deduction,
                       COALESCE(s.overtime_salary, 0) + COALESCE(s.bonus, 0) AS bonus,
                       COALESCE(s.total_salary, e.salary) AS total_salary,
                       e.branch_id
                FROM employee e 
                LEFT JOIN salaries s ON e.employee_id = s.employee_id AND s.month = ? AND s.year = ?
                WHERE e.salary > 0";
        if ($branch_id) {
            $sql .= " AND e.branch_id = ?";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                error_log("ERROR: Prepare failed in getEmployeesWithSalary: " . $this->conn->error);
                return [];
            }
            $stmt->bind_param('iii', $month, $year, $branch_id);
        } else {
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                error_log("ERROR: Prepare failed in getEmployeesWithSalary: " . $this->conn->error);
                return [];
            }
            $stmt->bind_param('ii', $month, $year);
        }
        if (!$stmt->execute()) {
            error_log("ERROR: Execute failed in getEmployeesWithSalary: " . $stmt->error);
            $stmt->close();
            return [];
        }
        $result = $stmt->get_result();
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
        error_log("DEBUG: getEmployeesWithSalary - month=$month, year=$year, branch_id=" . ($branch_id ?? 'null') . ", employees count=" . count($employees));
        $stmt->close();
        return $employees;
    }

    public function getEmployeeDetails($employee_id, $month, $year) {
        header('Content-Type: application/json');
        ob_clean();

        if (!is_numeric($employee_id) || !is_numeric($month) || !is_numeric($year)) {
            error_log("ERROR: Invalid input in getEmployeeDetails - employee_id=$employee_id, month=$month, year=$year");
            echo json_encode(['error' => 'Dữ liệu đầu vào không hợp lệ']);
            exit;
        }

        $sql = "SELECT e.employee_id, CONCAT(e.last_name, ' ', e.first_name) AS full_name, e.phone, e.email, e.salary, 
                       COALESCE(s.bonus, 0) AS commission_bonus 
                FROM employee e 
                LEFT JOIN salaries s ON e.employee_id = s.employee_id AND s.month = ? AND s.year = ?
                WHERE e.employee_id = ? AND e.salary > 0";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("ERROR: Prepare failed in getEmployeeDetails: " . $this->conn->error);
            echo json_encode(['error' => 'Lỗi cơ sở dữ liệu']);
            exit;
        }
        $stmt->bind_param('iii', $month, $year, $employee_id);
        if (!$stmt->execute()) {
            error_log("ERROR: Execute failed in getEmployeeDetails: " . $stmt->error);
            $stmt->close();
            echo json_encode(['error' => 'Lỗi thực thi truy vấn']);
            exit;
        }
        $result = $stmt->get_result();
        $employee = $result->fetch_assoc();
        $stmt->close();

        if (!$employee) {
            error_log("ERROR: No employee found in getEmployeeDetails - employee_id=$employee_id, month=$month, year=$year");
            echo json_encode(['error' => 'Nhân viên không tồn tại hoặc lương không hợp lệ']);
            exit;
        }

        error_log("DEBUG: getEmployeeDetails - employee_id=$employee_id, month=$month, year=$year, full_name=" . $employee['full_name']);
        echo json_encode($employee);
        exit;
    }

public function calculate() {
    // Bật báo lỗi chi tiết
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    
    // 1. Kiểm tra request và CSRF token
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        error_log("Error: Invalid request method");
        $this->redirectWithError("Yêu cầu không hợp lệ");
    }

    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        error_log("Error: CSRF token validation failed");
        $this->redirectWithError("Token bảo mật không hợp lệ");
    }

    // 2. Validate dữ liệu bắt buộc
    $required_fields = [
        'employee_id' => 'ID nhân viên',
        'month' => 'Tháng',
        'year' => 'Năm',
        'basic_salary' => 'Lương cơ bản'
    ];

    foreach ($required_fields as $field => $name) {
        if (empty($_POST[$field])) {
            error_log("Error: Missing required field - $field");
            $this->redirectWithError("Vui lòng nhập $name");
        }
    }

    // 3. Chuẩn bị dữ liệu
    try {
        $employee_id = (int)$_POST['employee_id'];
        $month = (int)$_POST['month'];
        $year = (int)$_POST['year'];
        $basic_salary = (float)$_POST['basic_salary'];
        
        // Các trường không bắt buộc
        $insurance_bhtn = (float)($_POST['insurance_bhtn'] ?? 0);
        $insurance_bhyt = (float)($_POST['insurance_bhyt'] ?? 0);
        $insurance_bhxh = (float)($_POST['insurance_bhxh'] ?? 0);
        $advance_salary = (float)($_POST['advance_salary'] ?? 0);
        $overtime_bonus = (float)($_POST['overtime_bonus'] ?? 0);
        $commission_bonus = (float)($_POST['commission_bonus'] ?? 0);
        $notes = $this->conn->real_escape_string($_POST['notes'] ?? '');

        // 4. Tính toán lương
        $total_salary = $basic_salary 
                       - $insurance_bhtn 
                       - $insurance_bhyt 
                       - $insurance_bhxh 
                       - $advance_salary 
                       + $overtime_bonus 
                       + $commission_bonus;

        // 5. Thực thi query
        $sql = "INSERT INTO salaries (
                    employee_id, month, year, 
                    billing_salary, insurance_bhtn, insurance_bhyt, insurance_bhxh,
                    advance_salary, overtime_salary, bonus, total_salary, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    billing_salary = VALUES(billing_salary),
                    insurance_bhtn = VALUES(insurance_bhtn),
                    insurance_bhyt = VALUES(insurance_bhyt),
                    insurance_bhxh = VALUES(insurance_bhxh),
                    advance_salary = VALUES(advance_salary),
                    overtime_salary = VALUES(overtime_salary),
                    bonus = VALUES(bonus),
                    total_salary = VALUES(total_salary),
                    notes = VALUES(notes)";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $this->conn->error);
        }

        // Bind parameters
        $stmt->bind_param(
            'iiiddddddddds',
            $employee_id, $month, $year,
            $basic_salary, $insurance_bhtn, $insurance_bhyt, $insurance_bhxh,
            $advance_salary, $overtime_bonus, $commission_bonus, $total_salary, $notes
        );

        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }

        // Thành công
        $_SESSION['message'] = [
            'type' => 'success',
            'text' => 'Lưu lương thành công cho nhân viên ID: ' . $employee_id
        ];
        
    } catch (Exception $e) {
        error_log("Error in calculate(): " . $e->getMessage());
        $_SESSION['message'] = [
            'type' => 'danger',
            'text' => 'Lỗi: ' . $e->getMessage()
        ];
    } finally {
        if (isset($stmt)) {
            $stmt->close();
        }
        
        // 6. Redirect về trang trước
        $redirect_url = BASE_URL . '/views/salary_management.php?month=' . $month . '&year=' . $year;
        header("Location: $redirect_url");
        exit;
    }
}

// Hàm hỗ trợ redirect với thông báo lỗi
private function redirectWithError($message) {
    $_SESSION['message'] = [
        'type' => 'danger',
        'text' => $message
    ];
    header('Location: ' . BASE_URL . '/views/salary_management.php');
    exit;
}
    public function updateAllSalaries() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            $_SESSION['message'] = 'Yêu cầu không hợp lệ';
            header('Location: ' . BASE_URL . '/views/salary_management.php');
            exit;
        }

        $month = (int)$_POST['month'];
        $year = (int)$_POST['year'];
        $branch_id = isset($_POST['branch_id']) && $_POST['branch_id'] !== '' ? (int)$_POST['branch_id'] : null;

        $sql = "SELECT e.employee_id, e.salary 
                FROM employee e 
                WHERE e.salary > 0";
        if ($branch_id) {
            $sql .= " AND e.branch_id = ?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param('i', $branch_id);
        } else {
            $stmt = $this->conn->prepare($sql);
        }
        if (!$stmt->execute()) {
            error_log("ERROR: Failed to fetch employees in updateAllSalaries: " . $stmt->error);
            $_SESSION['message'] = 'Lỗi khi lấy danh sách nhân viên';
            header('Location: ' . BASE_URL . '/views/salary_management.php?month=' . $month . '&year=' . $year . '&branch_id=' . ($branch_id ?? ''));
            exit;
        }
        $result = $stmt->get_result();
        $employees = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $updated_count = 0;
        $sql = "INSERT INTO salaries (employee_id, month, year, billing_salary, insurance_bhtn, insurance_bhyt, insurance_bhxh, advance_salary, overtime_salary, bonus, total_salary, notes) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE employee_id = employee_id";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("ERROR: Prepare failed in updateAllSalaries: " . $this->conn->error);
            $_SESSION['message'] = 'Lỗi khi chuẩn bị lưu lương';
            header('Location: ' . BASE_URL . '/views/salary_management.php?month=' . $month . '&year=' . $year . '&branch_id=' . ($branch_id ?? ''));
            exit;
        }

        foreach ($employees as $employee) {
            $employee_id = (int)$employee['employee_id'];
            $basic_salary = (float)$employee['salary'];
            $insurance_bhtn = $basic_salary * 0.01;
            $insurance_bhyt = $basic_salary * 0.015;
            $insurance_bhxh = $basic_salary * 0.08;
            $advance_salary = 0.0;
            $overtime_salary = 0.0;
            $commission_bonus = 0.0;
            $total_salary = $basic_salary - $insurance_bhtn - $insurance_bhyt - $insurance_bhxh;
            $notes = '';

            $stmt->bind_param('iiiddddddddds', 
                $employee_id, $month, $year, $basic_salary, $insurance_bhtn, $insurance_bhyt, $insurance_bhxh, 
                $advance_salary, $overtime_salary, $commission_bonus, $total_salary, $notes
            );
            if ($stmt->execute()) {
                $updated_count++;
            } else {
                error_log("ERROR: Failed to save salary for employee_id=$employee_id: " . $stmt->error);
            }
        }
        $stmt->close();

        $_SESSION['message'] = "Cập nhật lương thành công cho $updated_count nhân viên";
        header('Location: ' . BASE_URL . '/views/salary_management.php?month=' . $month . '&year=' . $year . '&branch_id=' . ($branch_id ?? ''));
        exit;
    }

    public function edit() {
        $_SESSION['message'] = 'Chức năng chỉnh sửa lương chưa được triển khai';
        header('Location: ' . BASE_URL . '/views/salary_management.php');
        exit;
    }
}

// Handle AJAX requests
if (isset($_GET['action']) && $_GET['action'] === 'getEmployeeDetails') {
    $controller = new SalaryController($conn);
    $controller->getEmployeeDetails((int)$_GET['employee_id'], (int)$_GET['month'], (int)$_GET['year']);
} elseif (isset($_POST['action']) && $_POST['action'] === 'calculate') {
    $controller = new SalaryController($conn);
    $controller->calculate();
} elseif (isset($_POST['action']) && $_POST['action'] === 'updateAll') {
    $controller = new SalaryController($conn);
    $controller->updateAllSalaries();
}
ob_end_flush();
?>
<?php
class SalaryModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function getEmployees() {
        $query = "
            SELECT employee_id, CONCAT(first_name, ' ', last_name) AS full_name, salary
            FROM employee
        ";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            error_log("ERROR: Prepare failed for getEmployees: " . $this->conn->error);
            return [];
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
        $stmt->close();
        return $employees;
    }

    public function getBranches() {
        $query = "SELECT branch_id, branch_name FROM branch";
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            error_log("ERROR: Prepare failed for getBranches: " . $this->conn->error);
            return [];
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $branches = [];
        while ($row = $result->fetch_assoc()) {
            $branches[] = $row;
        }
        $stmt->close();
        return $branches;
    }

    public function getEmployeesWithoutSalary($month, $year, $branch_id = null) {
        $query = "
            SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS full_name, e.salary
            FROM employee e
            LEFT JOIN salaries s ON e.employee_id = s.employee_id 
                AND s.month = ? AND s.year = ?
            WHERE s.employee_id IS NULL
        ";
        $params = [$month, $year];
        $types = 'ii';

        if ($branch_id !== null) {
            $query .= " AND e.branch_id = ?";
            $params[] = $branch_id;
            $types .= 'i';
        }

        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            error_log("ERROR: Prepare failed for getEmployeesWithoutSalary: " . $this->conn->error);
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
        $stmt->close();
        return $employees;
    }

    public function getEmployeeById($employee_id) {
        $stmt = $this->conn->prepare("
            SELECT employee_id, CONCAT(first_name, ' ', last_name) AS full_name, salary as basic_salary
            FROM employee
            WHERE employee_id = ?
        ");
        if (!$stmt) {
            error_log("ERROR: Prepare failed for getEmployeeById: " . $this->conn->error);
            return null;
        }
        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function calculateSalary($employee_id, $month, $year, $basic_salary, $bonus, $deduction, $notes) {
        $total_salary = $basic_salary + $bonus - $deduction;
        $stmt = $this->conn->prepare("
            INSERT INTO salaries (employee_id, month, year, basic_salary, bonus, deduction, total_salary, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                basic_salary = VALUES(basic_salary),
                bonus = VALUES(bonus),
                deduction = VALUES(deduction),
                total_salary = VALUES(total_salary),
                notes = VALUES(notes)
        ");
        if (!$stmt) {
            error_log("ERROR: Prepare failed for calculateSalary: " . $this->conn->error);
            return false;
        }
        $stmt->bind_param("iiidddds", $employee_id, $month, $year, $basic_salary, $bonus, $deduction, $total_salary, $notes);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getCurrentMonthSalary($employee_id, $month, $year) {
        $stmt = $this->conn->prepare("
            SELECT s.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name, e.salary as basic_salary
            FROM salaries s
            JOIN employee e ON s.employee_id = e.employee_id
            WHERE s.employee_id = ? AND s.month = ? AND s.year = ?
        ");
        if (!$stmt) {
            error_log("ERROR: Prepare failed for getCurrentMonthSalary: " . $this->conn->error);
            return null;
        }
        $stmt->bind_param("iii", $employee_id, $month, $year);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result;
    }

    public function calculateBonus($employee_id, $month, $year) {
        $stmt = $this->conn->prepare("
            SELECT SUM(t.amount * t.commission_rate / 100) as total_bonus
            FROM transactions t
            WHERE t.employee_id = ? 
                AND MONTH(t.payment_date) = ? 
                AND YEAR(t.payment_date) = ?
                AND t.status = 'completed'
        ");
        if (!$stmt) {
            error_log("ERROR: Prepare failed for calculateBonus: " . $this->conn->error);
            return 0;
        }
        $stmt->bind_param("iii", $employee_id, $month, $year);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result['total_bonus'] ?? 0;
    }

    public function calculateDeduction($employee_id, $month, $year) {
        // Phạt nghỉ không phép
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as rejected_count
            FROM leaves
            WHERE employee_id = ? 
                AND MONTH(leave_date) = ? 
                AND YEAR(leave_date) = ?
                AND status = 'rejected'
        ");
        if (!$stmt) {
            error_log("ERROR: Prepare failed for calculateDeduction (leaves): " . $this->conn->error);
            return 0;
        }
        $stmt->bind_param("iii", $employee_id, $month, $year);
        $stmt->execute();
        $rejected_count = $stmt->get_result()->fetch_assoc()['rejected_count'];
        $stmt->close();

        // Phạt đi trễ
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) as late_count
            FROM attendance
            WHERE employee_id = ? 
                AND MONTH(date) = ? 
                AND YEAR(date) = ?
                AND status = 'late'
        ");
        if (!$stmt) {
            error_log("ERROR: Prepare failed for calculateDeduction (attendance): " . $this->conn->error);
            return 0;
        }
        $stmt->bind_param("iii", $employee_id, $month, $year);
        $stmt->execute();
        $late_count = $stmt->get_result()->fetch_assoc()['late_count'];
        $stmt->close();

        // Lấy mức phạt từ bảng penalties
        $rejected_penalty = $this->getPenaltyAmount('rejected_leave');
        $late_penalty = $this->getPenaltyAmount('late_attendance');

        // Tổng phạt
        return ($rejected_count * $rejected_penalty) + ($late_count * $late_penalty);
    }

    private function getPenaltyAmount($penalty_type) {
        $stmt = $this->conn->prepare("
            SELECT amount
            FROM penalties
            WHERE penalty_type = ?
        ");
        if (!$stmt) {
            error_log("ERROR: Prepare failed for getPenaltyAmount: " . $this->conn->error);
            return 0;
        }
        $stmt->bind_param("s", $penalty_type);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result['amount'] ?? 0;
    }
}
?>
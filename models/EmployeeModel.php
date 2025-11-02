<?php
class EmployeeModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function getAllEmployees() {
        $sql = "SELECT * FROM employee";
        $result = $this->conn->query($sql);
        $employees = [];

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $employees[] = $row;
            }
        }

        return $employees;
    }

    public function getEmployeesByBranch($branch_id) {
        $branch_id = (int)$branch_id;
        $sql = "SELECT * FROM employee WHERE branch_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $branch_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $employees = [];

        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $employees[] = $row;
            }
        }

        return $employees;
    }

    public function searchEmployees($keyword, $branch_id = null) {
    $keyword = "%" . $this->conn->real_escape_string($keyword) . "%";
    if ($branch_id !== null) {
        $branch_id = (int)$branch_id;
        $sql = "SELECT * FROM employee 
                WHERE branch_id = ? AND (
                    CONCAT(last_name, ' ', first_name) LIKE ? OR 
                    first_name LIKE ? OR 
                    last_name LIKE ? OR 
                    specialization LIKE ? OR 
                    phone LIKE ?
                )";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("isssss", $branch_id, $keyword, $keyword, $keyword, $keyword, $keyword);
    } else {
        $sql = "SELECT * FROM employee 
                WHERE CONCAT(last_name, ' ', first_name) LIKE ? OR 
                      first_name LIKE ? OR 
                      last_name LIKE ? OR 
                      specialization LIKE ? OR 
                      phone LIKE ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("sssss", $keyword, $keyword, $keyword, $keyword, $keyword);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $employees = [];

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
    }

    return $employees;
}

    public function getEmployee($employee_id) {
        $employee_id = (int)$employee_id;
        $sql = "SELECT * FROM employee WHERE employee_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows > 0) {
            return $result->fetch_assoc();
        }

        return null;
    }

    public function addEmployee($branch_id, $first_name, $last_name, $email, $phone, $birth_date, $address, $position, $specialization, $salary, $role, $image_path, $experience) {
        $sql = "INSERT INTO employee (branch_id, first_name, last_name, email, phone, birth_date, address, position, specialization, salary, role, image, experience) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("issssssssdssi", $branch_id, $first_name, $last_name, $email, $phone, $birth_date, $address, $position, $specialization, $salary, $role, $image_path, $experience);
        return $stmt->execute();
    }

    public function updateEmployee($employee_id, $branch_id, $first_name, $last_name, $email, $phone, $birth_date, $address, $position, $specialization, $salary, $role, $image_path, $experience) {
        $sql = "UPDATE employee SET branch_id = ?, first_name = ?, last_name = ?, email = ?, phone = ?, birth_date = ?, address = ?, position = ?, specialization = ?, salary = ?, role = ?, image = ?, experience = ? WHERE employee_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("issssssssdssii", $branch_id, $first_name, $last_name, $email, $phone, $birth_date, $address, $position, $specialization, $salary, $role, $image_path, $experience, $employee_id);
        return $stmt->execute();
    }

    public function deleteEmployee($employee_id) {
        $sql = "DELETE FROM employee WHERE employee_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $employee_id);
        return $stmt->execute();
    }

    public function addAttendance($employee_id, $date, $check_in, $check_out, $status) {
        $sql = "INSERT INTO attendance (employee_id, date, check_in, check_out, status) VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("issss", $employee_id, $date, $check_in, $check_out, $status);
        return $stmt->execute();
    }

    public function addLeave($employee_id, $start_date, $end_date, $reason) {
        $sql = "INSERT INTO leaves (employee_id, start_date, end_date, reason, status) VALUES (?, ?, ?, ?, 'pending')";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("isss", $employee_id, $start_date, $end_date, $reason);
        return $stmt->execute();
    }

    public function getLeaves($employee_id) {
        $sql = "SELECT * FROM leaves WHERE employee_id = ? ORDER BY start_date DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $leaves = [];
        while ($row = $result->fetch_assoc()) {
            $leaves[] = $row;
        }
        return $leaves;
    }

    public function getAttendance($employee_id) {
        $sql = "SELECT * FROM attendance WHERE employee_id = ? ORDER BY date DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $attendance = [];
        while ($row = $result->fetch_assoc()) {
            $attendance[] = $row;
        }
        return $attendance;
    }

    public function addWorkShift($employee_id, $start_time, $end_time) {
        $sql = "INSERT INTO work_shifts (employee_id, start_time, end_time) VALUES (?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("iss", $employee_id, $start_time, $end_time);
        return $stmt->execute();
    }

    public function updateWorkShift($shift_id, $start_time, $end_time) {
        $sql = "UPDATE work_shifts SET start_time = ?, end_time = ? WHERE shift_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("ssi", $start_time, $end_time, $shift_id);
        return $stmt->execute();
    }

    public function deleteWorkShift($shift_id) {
        $sql = "DELETE FROM work_shifts WHERE shift_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $shift_id);
        return $stmt->execute();
    }

    public function getWorkShifts($employee_id) {
        $sql = "SELECT * FROM work_shifts WHERE employee_id = ? ORDER BY start_time DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $shifts = [];
        while ($row = $result->fetch_assoc()) {
            $shifts[] = $row;
        }
        return $shifts;
    }

    public function getWorkShiftForDate($employee_id, $date) {
        $sql = "SELECT * FROM work_shifts WHERE employee_id = ? AND DATE(start_time) = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("is", $employee_id, $date);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            return $result->fetch_assoc();
        }
        return null;
    }
}
?>
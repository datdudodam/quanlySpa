<?php
class ShiftModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function addShift($name, $start_time, $end_time, $date, $branch_id, $employee_id, $note) {
        $stmt = $this->conn->prepare(
            "INSERT INTO shifts (name, start_time, end_time, date, branch_id, employee_id, note) 
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (addShift): " . $this->conn->error);
            return false;
        }

        $start_time = $this->ensureTimeFormat($start_time);
        $end_time = $this->ensureTimeFormat($end_time);

        error_log("[DEBUG] addShift - Input Values: name=$name, start_time=$start_time, end_time=$end_time, date=$date, branch_id=$branch_id, employee_id=$employee_id, note=$note");

        $stmt->bind_param(
            "ssssiss",
            $name,
            $start_time,
            $end_time,
            $date,
            $branch_id,
            $employee_id,
            $note
        );

        $result = $stmt->execute();
        if (!$result) {
            error_log("[DEBUG] Execute failed (addShift): " . $stmt->error);
        } else {
            $last_insert_id = $this->conn->insert_id;
            error_log("[DEBUG] addShift - Successfully executed, Last Insert ID: " . $last_insert_id);
        }
        $stmt->close();
        return $result ? $last_insert_id : false;
    }

    public function updateShift($shift_id, $name, $start_time, $end_time, $date, $branch_id, $employee_id, $note) {
        $stmt = $this->conn->prepare(
            "UPDATE shifts 
             SET name = ?, start_time = ?, end_time = ?, date = ?, branch_id = ?, employee_id = ?, note = ? 
             WHERE shift_id = ?"
        );
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (updateShift): " . $this->conn->error);
            return false;
        }

        $start_time = $this->ensureTimeFormat($start_time);
        $end_time = $this->ensureTimeFormat($end_time);

        error_log("[DEBUG] updateShift - Input Values: shift_id=$shift_id, name=$name, start_time=$start_time, end_time=$end_time, date=$date, branch_id=$branch_id, employee_id=$employee_id, note=$note");

        $stmt->bind_param(
            "ssssissi",
            $name,
            $start_time,
            $end_time,
            $date,
            $branch_id,
            $employee_id,
            $note,
            $shift_id
        );

        $result = $stmt->execute();
        if (!$result) {
            error_log("[DEBUG] Execute failed (updateShift): " . $stmt->error);
        } else {
            error_log("[DEBUG] updateShift - Successfully executed, Affected Rows: " . $stmt->affected_rows);
        }
        $stmt->close();
        return $result;
    }

    public function deleteShift($shift_id) {
        $stmt = $this->conn->prepare("DELETE FROM shifts WHERE shift_id = ?");
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (deleteShift): " . $this->conn->error);
            return false;
        }

        $stmt->bind_param("i", $shift_id);
        $result = $stmt->execute();
        if (!$result) {
            error_log("[DEBUG] Execute failed (deleteShift): " . $stmt->error);
        }
        $stmt->close();
        return $result;
    }

    public function getAllShifts($branch_id = null) {
        $query = "SELECT s.shift_id, s.name, s.start_time, s.end_time, s.date, s.branch_id, s.employee_id, s.note, 
                         CONCAT(e.first_name, ' ', e.last_name) AS employee_name 
                  FROM shifts s 
                  LEFT JOIN employee e ON s.employee_id = e.employee_id";
        if ($branch_id !== null) {
            $query .= " WHERE s.branch_id = ?";
            $stmt = $this->conn->prepare($query);
            if (!$stmt) {
                error_log("[DEBUG] Prepare failed (getAllShifts): " . $this->conn->error);
                return [];
            }
            $stmt->bind_param("i", $branch_id);
        } else {
            $stmt = $this->conn->prepare($query);
            if (!$stmt) {
                error_log("[DEBUG] Prepare failed (getAllShifts): " . $this->conn->error);
                return [];
            }
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $shifts = [];
        while ($row = $result->fetch_assoc()) {
            $shifts[] = $row;
        }
        error_log("[DEBUG] getAllShifts - Returned Data: " . print_r($shifts, true));
        $stmt->close();
        return $shifts;
    }

    public function getShift($shift_id) {
        $stmt = $this->conn->prepare(
            "SELECT s.shift_id, s.name, s.start_time, s.end_time, s.date, s.branch_id, s.employee_id, s.note, 
                    CONCAT(e.first_name, ' ', e.last_name) AS employee_name 
             FROM shifts s 
             LEFT JOIN employee e ON s.employee_id = e.employee_id 
             WHERE s.shift_id = ?"
        );
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (getShift): " . $this->conn->error);
            return null;
        }

        $stmt->bind_param("i", $shift_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $shift = $result->fetch_assoc();
        error_log("[DEBUG] getShift - Returned Data for shift_id $shift_id: " . print_r($shift, true));
        $stmt->close();
        return $shift;
    }

    public function getLastShift() {
        $stmt = $this->conn->prepare(
            "SELECT s.shift_id, s.name, s.start_time, s.end_time, s.date, s.branch_id, s.employee_id, s.note, 
                    CONCAT(e.first_name, ' ', e.last_name) AS employee_name 
             FROM shifts s 
             LEFT JOIN employee e ON s.employee_id = e.employee_id 
             ORDER BY s.shift_id DESC LIMIT 1"
        );
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (getLastShift): " . $this->conn->error);
            return null;
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $shift = $result->fetch_assoc();
        error_log("[DEBUG] getLastShift - Returned Data: " . print_r($shift, true));
        $stmt->close();
        return $shift;
    }

    public function getEmployees($branch_id = null) {
        $query = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employee";
        if ($branch_id !== null) {
            $query .= " WHERE branch_id = ?";
            $stmt = $this->conn->prepare($query);
            if (!$stmt) {
                error_log("[DEBUG] Prepare failed (getEmployees): " . $this->conn->error);
                return [];
            }
            $stmt->bind_param("i", $branch_id);
        } else {
            $stmt = $this->conn->prepare($query);
            if (!$stmt) {
                error_log("[DEBUG] Prepare failed (getEmployees): " . $this->conn->error);
                return [];
            }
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

    public function getBranchIdByEmployeeId($employee_id) {
        $stmt = $this->conn->prepare("SELECT branch_id FROM employee WHERE employee_id = ?");
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (getBranchIdByEmployeeId): " . $this->conn->error);
            return null;
        }

        $stmt->bind_param("i", $employee_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row ? $row['branch_id'] : null;
    }

    public function checkDuplicateShift($employee_id, $date) {
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) as count FROM shifts WHERE employee_id = ? AND date = ?"
        );
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (checkDuplicateShift): " . $this->conn->error);
            return true;
        }

        $stmt->bind_param("is", $employee_id, $date);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row['count'] > 0;
    }

    public function getShiftsByNameAndDate($date, $branch_id = null, $shift_name = null) {
        $query = "SELECT s.shift_id, s.name, s.start_time, s.end_time, s.date, s.branch_id, s.employee_id, s.note, 
                         CONCAT(e.first_name, ' ', e.last_name) AS employee_name 
                  FROM shifts s 
                  LEFT JOIN employee e ON s.employee_id = e.employee_id 
                  WHERE s.date = ?";
        $params = [$date];
        $types = "s";

        if ($branch_id !== null) {
            $query .= " AND s.branch_id = ?";
            $params[] = $branch_id;
            $types .= "i";
        }

        if ($shift_name !== null) {
            $query .= " AND s.name = ?";
            $params[] = $shift_name;
            $types .= "s";
        }

        error_log("[DEBUG] getShiftsByNameAndDate - Query: $query, Params: " . print_r($params, true));

        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            error_log("[DEBUG] Prepare failed (getShiftsByNameAndDate): " . $this->conn->error);
            return [];
        }

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $shifts = [];
        while ($row = $result->fetch_assoc()) {
            $shifts[] = $row;
        }
        error_log("[DEBUG] getShiftsByNameAndDate - Date: $date, Shift Name: " . ($shift_name ?? 'all') . ", Branch ID: " . ($branch_id ?? 'all') . ", Returned Data: " . print_r($shifts, true));
        $stmt->close();
        return $shifts;
    }

    private function ensureTimeFormat($time) {
        if (empty($time)) return '';
        if (strlen($time) == 5) {
            return $time . ':00';
        }
        return $time;
    }
}
?>
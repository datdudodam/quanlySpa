<?php
class LeaveModel {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function addLeave($employeeId, $startDate, $endDate, $reason, $status) {
        $sql = "INSERT INTO leaves (employee_id, start_date, end_date, reason, status) VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("issss", $employeeId, $startDate, $endDate, $reason, $status);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function updateLeave($leaveId, $employeeId, $startDate, $endDate, $reason, $status) {
        $sql = "UPDATE leaves SET employee_id = ?, start_date = ?, end_date = ?, reason = ?, status = ? WHERE leave_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("issssi", $employeeId, $startDate, $endDate, $reason, $status, $leaveId);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function deleteLeave($leaveId) {
        $sql = "DELETE FROM leaves WHERE leave_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $leaveId);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }
}
?>
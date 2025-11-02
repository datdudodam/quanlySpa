<?php
class AttendanceModel {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function hasShift($employeeId, $date) {
        $sql = "SELECT COUNT(*) as count FROM shifts WHERE employee_id = ? AND work_day = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("is", $employeeId, $date);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();
            return $row['count'] > 0;
        }
        return false;
    }

    public function addAttendance($employeeId, $date, $checkInTime, $checkOutTime, $status) {
        if (!$this->hasShift($employeeId, $date)) {
            return false; // Nhân viên không có lịch làm việc trong ngày này
        }
        $sql = "INSERT INTO attendance (employee_id, date, check_in_time, check_out_time, status) VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("issss", $employeeId, $date, $checkInTime, $checkOutTime, $status);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function updateAttendance($attendanceId, $employeeId, $date, $checkInTime, $checkOutTime, $status) {
        if (!$this->hasShift($employeeId, $date)) {
            return false; // Nhân viên không có lịch làm việc trong ngày này
        }
        $sql = "UPDATE attendance SET employee_id = ?, date = ?, check_in_time = ?, check_out_time = ?, status = ? WHERE attendance_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("issssi", $employeeId, $date, $checkInTime, $checkOutTime, $status, $attendanceId);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function deleteAttendance($attendanceId) {
        $sql = "DELETE FROM attendance WHERE attendance_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $attendanceId);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }
}
?>
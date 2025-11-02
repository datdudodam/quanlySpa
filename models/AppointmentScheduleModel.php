<?php
class AppointmentScheduleModel {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function addAppointmentSchedule($appointment_id, $employee_ids) {
        $sql = "INSERT INTO appointment_schedules (appointment_id, employee_id) VALUES (?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return false;
        }

        $success = true;
        foreach ($employee_ids as $employee_id) {
            $stmt->bind_param("ii", $appointment_id, $employee_id);
            if (!$stmt->execute()) {
                $success = false;
            }
        }
        $stmt->close();
        return $success;
    }

    public function editAppointmentSchedule($appointment_id, $employee_ids) {
        // Xóa các phân công cũ cho lịch hẹn này
        $sql_delete = "DELETE FROM appointment_schedules WHERE appointment_id = ?";
        $stmt_delete = $this->conn->prepare($sql_delete);
        $stmt_delete->bind_param("i", $appointment_id);
        $stmt_delete->execute();
        $stmt_delete->close();

        // Thêm lại các phân công mới
        return $this->addAppointmentSchedule($appointment_id, $employee_ids);
    }

    public function deleteAppointmentSchedule($schedule_id) {
        $sql = "DELETE FROM appointment_schedules WHERE schedule_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $schedule_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function getAllSchedules() {
        $schedules = [];
        $sql = "SELECT s.schedule_id, s.appointment_id, s.employee_id, a.appointment_id AS appointment_code, c.full_name AS customer_name, 
                       GROUP_CONCAT(CONCAT(e.first_name, ' ', e.last_name)) AS employee_names
                FROM appointment_schedules s
                JOIN appointment a ON s.appointment_id = a.appointment_id
                JOIN customer c ON a.customer_id = c.customer_id
                JOIN employee e ON s.employee_id = e.employee_id
                GROUP BY s.appointment_id, s.schedule_id";
        $result = $this->conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $schedules[$row['schedule_id']] = $row;
            }
        }
        return $schedules;
    }
}
?>
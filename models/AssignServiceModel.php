<?php
class AssignServiceModel {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function addAssignment($service_id, $employee_id) {
        $sql = "INSERT INTO employee_assignment (service_id, employee_id) VALUES (?, ?)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ii", $service_id, $employee_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function editAssignment($assignment_id, $service_id, $employee_id) {
        $sql = "UPDATE employee_assignment SET service_id = ?, employee_id = ? WHERE assignment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iii", $service_id, $employee_id, $assignment_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function deleteAssignment($assignment_id) {
        $sql = "DELETE FROM employee_assignment WHERE assignment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $assignment_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function getAllAssignments() {
        $assignments = [];
        $sql = "SELECT assignment_id, service_id, employee_id FROM employee_assignment";
        $result = $this->conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $assignments[$row['assignment_id']] = $row;
            }
        }
        return $assignments;
    }
}
?>
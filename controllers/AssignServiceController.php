<?php
require_once __DIR__ . '/../models/AssignServiceModel.php';

class AssignServiceController {
    private $conn;
    private $model;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối CSDL không hợp lệ trong AssignServiceController.");
            throw new Exception("Kết nối CSDL không hợp lệ.");
        }
        $this->conn = $db;
        $this->model = new AssignServiceModel($db);
    }

    public function handleRequest() {
        $response = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'assignments' => []];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $csrf_token = $_POST['csrf_token'] ?? '';

            if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
                $response['error'] = 'CSRF token không hợp lệ.';
                return $response;
            }

            switch ($action) {
                case 'add_assignment':
                    $service_id = $_POST['service_id'] ?? '';
                    $employee_id = $_POST['employee_id'] ?? '';
                    if ($this->model->addAssignment($service_id, $employee_id)) {
                        $response['message'] = 'Phân công thành công.';
                    } else {
                        $response['error'] = 'Phân công thất bại. Vui lòng kiểm tra lại.';
                    }
                    break;

                case 'edit_assignment':
                    $assignment_id = $_POST['assignment_id'] ?? '';
                    $service_id = $_POST['service_id'] ?? '';
                    $employee_id = $_POST['employee_id'] ?? '';
                    if ($this->model->editAssignment($assignment_id, $service_id, $employee_id)) {
                        $response['message'] = 'Chỉnh sửa phân công thành công.';
                    } else {
                        $response['error'] = 'Chỉnh sửa phân công thất bại. Vui lòng kiểm tra lại.';
                    }
                    break;

                case 'delete_assignment':
                    $assignment_id = $_POST['assignment_id'] ?? '';
                    if ($this->model->deleteAssignment($assignment_id)) {
                        $response['message'] = 'Xóa phân công thành công.';
                    } else {
                        $response['error'] = 'Xóa phân công thất bại.';
                    }
                    break;

                default:
                    $response['error'] = 'Hành động không hợp lệ.';
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $response['csrf_token'] = $_SESSION['csrf_token'];
        }

        return $response;
    }

    public function searchServices($term, $branch_id) {
        $term = "%" . $term . "%";
        $sql = "SELECT service_id, name, branch_id FROM service WHERE name LIKE ? AND status = 'active'";
        $params = ["s", $term];
        if ($branch_id) {
            $sql .= " AND branch_id = ?";
            $params[0] .= "i";
            $params[] = $branch_id;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param(...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $services = [];
        while ($row = $result->fetch_assoc()) {
            $services[] = [
                'id' => $row['service_id'],
                'label' => $row['name']
            ];
        }
        $stmt->close();
        return $services;
    }

    public function searchEmployees($term, $branch_id) {
        $term = "%" . $term . "%";
        $sql = "SELECT employee_id, first_name, last_name, branch_id 
                FROM employee 
                WHERE (CONCAT(first_name, ' ', last_name) LIKE ? OR first_name LIKE ? OR last_name LIKE ?)";
        $params = ["sss", $term, $term, $term];
        if ($branch_id) {
            $sql .= " AND branch_id = ?";
            $params[0] .= "i";
            $params[] = $branch_id;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param(...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $full_name = trim($row['first_name'] . ' ' . $row['last_name']);
            $employees[] = [
                'id' => $row['employee_id'],
                'label' => $full_name
            ];
        }
        $stmt->close();
        return $employees;
    }

    public function filterAssignments($branch_id) {
        $sql = "SELECT ea.assignment_id, ea.service_id, ea.employee_id, s.name AS service_name, 
                       CONCAT(e.first_name, ' ', e.last_name) AS employee_name
                FROM employee_assignment ea
                JOIN service s ON ea.service_id = s.service_id
                JOIN employee e ON ea.employee_id = e.employee_id";
        if ($branch_id) {
            $sql .= " WHERE s.branch_id = ?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("i", $branch_id);
        } else {
            $stmt = $this->conn->prepare($sql);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $assignments = [];
        while ($row = $result->fetch_assoc()) {
            $assignments[] = [
                'assignment_id' => $row['assignment_id'],
                'service_id' => $row['service_id'],
                'service_name' => $row['service_name'],
                'employee_id' => $row['employee_id'],
                'employee_name' => trim($row['employee_name'])
            ];
        }
        $stmt->close();
        return $assignments;
    }
}
?>
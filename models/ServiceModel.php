<?php
require_once __DIR__ . '/../config/config.php';

class ServiceModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function getAllServices() {
        $role = $_SESSION['role'] ?? '';
        $branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;

        // Nếu là manager, chỉ lấy dịch vụ của chi nhánh hiện tại
        if ($role === 'manager' && $branch_id !== null) {
            return $this->getServicesByBranch($branch_id);
        } else {
            // Nếu không phải manager (admin hoặc receptionist), lấy tất cả dịch vụ
            $query = "SELECT * FROM service";
            $result = $this->conn->query($query);
            $services = [];
            while ($row = $result->fetch_assoc()) {
                $services[] = $row;
            }
            return $services;
        }
    }

    public function getServicesByBranch($branch_id) {
        $query = "SELECT * FROM service WHERE branch_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $branch_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $services = [];
        while ($row = $result->fetch_assoc()) {
            $services[] = $row;
        }
        $stmt->close();
        return $services;
    }

    // Sửa phương thức tìm kiếm dịch vụ: bỏ tìm kiếm theo branch_id
    public function searchServices($keyword, $branch_id = null) {
        $keyword = "%$keyword%";
        if ($branch_id !== null) {
            // Tìm kiếm với lọc chi nhánh (cho manager)
            $query = "SELECT * FROM service WHERE branch_id = ? AND (name LIKE ? OR description LIKE ?)";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("iss", $branch_id, $keyword, $keyword);
        } else {
            // Tìm kiếm không lọc chi nhánh (cho admin, receptionist)
            $query = "SELECT * FROM service WHERE name LIKE ? OR description LIKE ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("ss", $keyword, $keyword);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $services = [];
        while ($row = $result->fetch_assoc()) {
            $services[] = $row;
        }
        $stmt->close();
        return $services;
    }

    public function getService($service_id) {
        $query = "SELECT * FROM service WHERE service_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $service_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $service = $result->fetch_assoc();
        $stmt->close();
        return $service;
    }

    public function addService($branch_id, $name, $description, $price, $duration, $quantity, $status) {
        $query = "INSERT INTO service (branch_id, name, description, price, duration, quantity, status) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("issdiis", $branch_id, $name, $description, $price, $duration, $quantity, $status);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function updateService($service_id, $branch_id, $name, $description, $price, $duration, $quantity, $status) {
        $query = "UPDATE service SET branch_id = ?, name = ?, description = ?, price = ?, duration = ?, quantity = ?, status = ? WHERE service_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("issdiisi", $branch_id, $name, $description, $price, $duration, $quantity, $status, $service_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function updateServiceStatus($service_id, $status) {
        $query = "UPDATE service SET status = ? WHERE service_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("si", $status, $service_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function deleteService($service_id) {
        $query = "DELETE FROM service WHERE service_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $service_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }
}
?>
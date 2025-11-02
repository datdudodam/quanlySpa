<?php
class ServicePackageModel {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function addPackage($name, $description, $price, $duration, $valid_from, $valid_to, $promotions, $status) {
        $sql = "INSERT INTO service_package (name, description, price, duration, valid_from, valid_to, promotions, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ssdissss", $name, $description, $price, $duration, $valid_from, $valid_to, $promotions, $status);
            $stmt->execute();
            $packageId = $this->conn->insert_id;
            $stmt->close();
            return $packageId;
        }
        return false;
    }

    public function updatePackage($packageId, $name, $description, $price, $duration, $valid_from, $valid_to, $promotions, $status) {
        $sql = "UPDATE service_package SET name = ?, description = ?, price = ?, duration = ?, valid_from = ?, valid_to = ?, promotions = ?, status = ? WHERE package_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ssdissssi", $name, $description, $price, $duration, $valid_from, $valid_to, $promotions, $status, $packageId);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function deletePackage($packageId) {
        $sql = "DELETE FROM service_package WHERE package_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $packageId);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function addPackageServices($packageId, $serviceIds) {
        $this->conn->begin_transaction();
        try {
            $sql = "INSERT INTO service_package_details (package_id, service_id) VALUES (?, ?)";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                foreach ($serviceIds as $serviceId) {
                    $stmt->bind_param("ii", $packageId, $serviceId);
                    $stmt->execute();
                }
                $stmt->close();
                $this->conn->commit();
                return true;
            }
        } catch (Exception $e) {
            $this->conn->rollback();
            error_log("Lỗi khi thêm dịch vụ vào gói: " . $e->getMessage());
        }
        return false;
    }

    public function updatePackageServices($packageId, $serviceIds) {
        $this->conn->begin_transaction();
        try {
            // Xóa các dịch vụ cũ
            $sql_delete = "DELETE FROM service_package_details WHERE package_id = ?";
            $stmt_delete = $this->conn->prepare($sql_delete);
            if ($stmt_delete) {
                $stmt_delete->bind_param("i", $packageId);
                $stmt_delete->execute();
                $stmt_delete->close();
            }

            // Thêm các dịch vụ mới
            $sql_insert = "INSERT INTO service_package_details (package_id, service_id) VALUES (?, ?)";
            $stmt_insert = $this->conn->prepare($sql_insert);
            if ($stmt_insert) {
                foreach ($serviceIds as $serviceId) {
                    $stmt_insert->bind_param("ii", $packageId, $serviceId);
                    $stmt_insert->execute();
                }
                $stmt_insert->close();
                $this->conn->commit();
                return true;
            }
        } catch (Exception $e) {
            $this->conn->rollback();
            error_log("Lỗi khi cập nhật dịch vụ trong gói: " . $e->getMessage());
        }
        return false;
    }

    public function getAllPackages() {
        $packages = [];
        $sql = "SELECT * FROM service_package";
        $result = $this->conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $packages[] = $row;
            }
        }
        return $packages;
    }

    public function getPackagesByBranch($branch_id) {
        $packages = [];
        $sql = "SELECT sp.* FROM service_package sp 
                JOIN service_package_details spd ON sp.package_id = spd.package_id 
                JOIN service s ON spd.service_id = s.service_id 
                WHERE s.branch_id = ? 
                GROUP BY sp.package_id";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $branch_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $packages[] = $row;
            }
            $stmt->close();
        }
        return $packages;
    }

    public function searchPackagesByBranch($keyword, $branch_id) {
        $packages = [];
        $sql = "SELECT sp.* FROM service_package sp 
                JOIN service_package_details spd ON sp.package_id = spd.package_id 
                JOIN service s ON spd.service_id = s.service_id 
                WHERE s.branch_id = ? 
                AND (sp.name LIKE ? OR sp.description LIKE ? OR sp.promotions LIKE ?) 
                GROUP BY sp.package_id";
        $searchTerm = "%" . $this->conn->real_escape_string($keyword) . "%";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("isss", $branch_id, $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $packages[] = $row;
            }
            $stmt->close();
        }
        return $packages;
    }

    public function searchPackages($keyword) {
        $packages = [];
        $sql = "SELECT * FROM service_package 
                WHERE name LIKE ? OR description LIKE ? OR promotions LIKE ?";
        $searchTerm = "%" . $this->conn->real_escape_string($keyword) . "%";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("sss", $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $packages[] = $row;
            }
            $stmt->close();
        }
        return $packages;
    }
}
?>
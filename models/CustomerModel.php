<?php
require_once __DIR__ . '/../config/config.php';

class CustomerModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function getAllCustomersWithHistory() {
        $query = "SELECT c.*, COUNT(a.appointment_id) as appointment_count 
                  FROM customer c 
                  LEFT JOIN appointment a ON c.customer_id = a.customer_id 
                  GROUP BY c.customer_id, c.full_name, c.dob, c.phone, c.email, c.membership_level, c.points, c.customer_type";
        $result = $this->conn->query($query);
        $customers = [];
        while ($row = $result->fetch_assoc()) {
            $customers[] = $row;
        }
        return $customers;
    }

    public function getCustomer($customer_id) {
        $query = "SELECT * FROM customer WHERE customer_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $customer = $result->fetch_assoc();
        $stmt->close();
        return $customer;
    }

    public function addCustomer($full_name, $dob, $phone, $email, $membership_level, $points, $customer_type) {
        $query = "INSERT INTO customer (full_name, dob, phone, email, membership_level, points, customer_type) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("sssssii", $full_name, $dob, $phone, $email, $membership_level, $points, $customer_type);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function updateCustomer($customer_id, $full_name, $dob, $phone, $email, $membership_level, $points, $customer_type) {
        $query = "UPDATE customer SET full_name = ?, dob = ?, phone = ?, email = ?, membership_level = ?, points = ?, customer_type = ? WHERE customer_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("sssssiii", $full_name, $dob, $phone, $email, $membership_level, $points, $customer_type, $customer_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }

    public function deleteCustomer($customer_id) {
        $query = "DELETE FROM customer WHERE customer_id = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("i", $customer_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }
}
?>
<?php
class PaymentModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function getAllPayments() {
        $sql = "SELECT p.*, a.appointment_id, c.full_name FROM payment p
                JOIN appointment a ON p.appointment_id = a.appointment_id
                JOIN customer c ON a.customer_id = c.customer_id";
        $result = $this->conn->query($sql);
        if ($result === false) {
            error_log("Error in getAllPayments: " . $this->conn->error);
            return [];
        }
        return $result->fetch_all(MYSQLI_ASSOC) ?? [];
    }

    public function getUnpaidAppointments() {
        $sql = "SELECT a.appointment_id, c.full_name, a.appointment_time, a.quantity, a.note
                FROM appointment a
                JOIN customer c ON a.customer_id = c.customer_id
                LEFT JOIN payment p ON a.appointment_id = p.appointment_id
                WHERE p.payment_id IS NULL";
        $result = $this->conn->query($sql);
        if ($result === false) {
            error_log("Error in getUnpaidAppointments: " . $this->conn->error);
            return [];
        }
        return $result->fetch_all(MYSQLI_ASSOC) ?? [];
    }

    public function getPaymentById($id) {
        $sql = "SELECT p.*, a.appointment_id, c.full_name FROM payment p
                JOIN appointment a ON p.appointment_id = a.appointment_id
                JOIN customer c ON a.customer_id = c.customer_id
                WHERE p.payment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $id);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc() ?? [];
    }

    public function addPayment($data) {
        $sql = "INSERT INTO payment (appointment_id, amount, payment_method, status, notes, payment_date) VALUES (?, ?, ?, ?, ?, NOW())";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $status = 'paid'; // Chỉ thêm thanh toán với trạng thái 'paid'
        $stmt->bind_param("idsss", $data['appointment_id'], $data['amount'], $data['payment_method'], $status, $data['notes']);
        return $stmt->execute();
    }

    public function updatePayment($id, $data) {
        $sql = "UPDATE payment SET amount = ?, payment_method = ?, notes = ? WHERE payment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("dssi", $data['amount'], $data['payment_method'], $data['notes'], $id);
        return $stmt->execute();
    }

    public function deletePayment($id) {
        $sql = "DELETE FROM payment WHERE payment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }

    public function logAction($appointment_id, $action_type, $action_details) {
        $sql = "INSERT INTO action_history (appointment_id, action_type, user_id, action_details) VALUES (?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $user_id = $_SESSION['username'] ?? 'unknown';
        $stmt->bind_param("isss", $appointment_id, $action_type, $user_id, $action_details);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi ghi log hành động: " . $stmt->error);
        }
    }
}
?>
<?php
class TreatmentModel {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function addTreatment($name, $session_count, $session_details, $session_duration, $requirements, $price, $expected_results, $branch_id) {
        $sql = "INSERT INTO treatment (name, session_count, session_details, session_duration, requirements, price, expected_results, branch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("sisisdsi", $name, $session_count, $session_details, $session_duration, $requirements, $price, $expected_results, $branch_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function editTreatment($treatment_id, $name, $session_count, $session_details, $session_duration, $requirements, $price, $expected_results, $branch_id) {
        $sql = "UPDATE treatment SET name = ?, session_count = ?, session_details = ?, session_duration = ?, requirements = ?, price = ?, expected_results = ?, branch_id = ? WHERE treatment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("sisisdsii", $name, $session_count, $session_details, $session_duration, $requirements, $price, $expected_results, $branch_id, $treatment_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function deleteTreatment($treatment_id) {
        $sql = "DELETE FROM treatment WHERE treatment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $treatment_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function getAllTreatments() {
        $treatments = [];
        $sql = "SELECT t.treatment_id, t.name, t.session_count, t.session_details, t.session_duration, t.requirements, t.price, t.expected_results, t.branch_id, b.name AS branch_name 
                FROM treatment t 
                JOIN branch b ON t.branch_id = b.branch_id";
        $result = $this->conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $treatments[] = $row;
            }
        }
        return $treatments;
    }

    public function bookTreatment($treatment_id, $customer_id, $booking_date, $branch_id, $new_customer_name = null, $new_customer_email = null, $new_customer_phone = null, $membership_level = 'regular', $customer_type = 'retail') {
        $current_date = date('Y-m-d H:i:s');
        if (strtotime($booking_date) <= strtotime($current_date)) {
            return false;
        }

        if ($new_customer_name && $new_customer_email) {
            $sql = "INSERT INTO customer (full_name, email, phone, membership_level, customer_type) VALUES (?, ?, ?, ?, ?)";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("sssss", $new_customer_name, $new_customer_email, $new_customer_phone, $membership_level, $customer_type);
                if ($stmt->execute()) {
                    $customer_id = $this->conn->insert_id;
                } else {
                    $stmt->close();
                    return false;
                }
                $stmt->close();
            } else {
                return false;
            }
        } else if ($customer_id) {
            // Kiểm tra tồn tại của customer_id
            $sql = "SELECT customer_id FROM customer WHERE customer_id = ?";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $customer_id);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($result->num_rows == 0) {
                    error_log("Customer ID $customer_id không tồn tại trong bảng customer.");
                    $stmt->close();
                    return false;
                }
                $stmt->close();
            } else {
                return false;
            }
        } else {
            return false;
        }

        $sql = "INSERT INTO treatment_booking (treatment_id, customer_id, booking_date, branch_id, completed_sessions) VALUES (?, ?, ?, ?, 0)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iisi", $treatment_id, $customer_id, $booking_date, $branch_id);
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        }
        return false;
    }

    public function getUpcomingBookings($days_before = 1) {
        $sql = "SELECT tb.booking_id, tb.treatment_id, tb.customer_id, tb.booking_date, tb.branch_id, t.name AS treatment_name, c.full_name AS customer_name, c.email, c.phone, b.name AS branch_name 
                FROM treatment_booking tb
                JOIN treatment t ON tb.treatment_id = t.treatment_id
                JOIN customer c ON tb.customer_id = c.customer_id
                JOIN branch b ON tb.branch_id = b.branch_id
                WHERE tb.status = 'pending' 
                AND tb.booking_date >= NOW() 
                AND tb.booking_date <= DATE_ADD(NOW(), INTERVAL ? DAY)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $days_before);
        $stmt->execute();
        $result = $stmt->get_result();
        $bookings = [];
        while ($row = $result->fetch_assoc()) {
            $bookings[] = $row;
        }
        $stmt->close();
        return $bookings;
    }

    public function checkIn($booking_id) {
        // Lấy thông tin booking và session_count của liệu trình
        $sql = "SELECT tb.completed_sessions, t.session_count 
                FROM treatment_booking tb
                JOIN treatment t ON tb.treatment_id = t.treatment_id
                WHERE tb.booking_id = ?";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $booking_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $completed_sessions = $row['completed_sessions'];
                $session_count = $row['session_count'];

                // Kiểm tra điều kiện: completed_sessions < session_count
                if ($completed_sessions >= $session_count) {
                    $stmt->close();
                    return false; // Đã hoàn thành đủ hoặc vượt quá số buổi
                }

                // Tăng completed_sessions lên 1
                $new_completed_sessions = $completed_sessions + 1;
                $update_sql = "UPDATE treatment_booking SET completed_sessions = ? WHERE booking_id = ?";
                $update_stmt = $this->conn->prepare($update_sql);
                if ($update_stmt) {
                    $update_stmt->bind_param("ii", $new_completed_sessions, $booking_id);
                    $result = $update_stmt->execute();
                    $update_stmt->close();
                    $stmt->close();
                    return $result;
                }
            }
            $stmt->close();
        }
        return false;
    }

    public function getBookingsByBranch($branch_id = null) {
        $bookings = [];
        $sql = "SELECT tb.booking_id, tb.treatment_id, tb.customer_id, tb.booking_date, tb.branch_id, tb.completed_sessions, tb.status, 
                       t.name AS treatment_name, t.session_count, c.full_name AS customer_name, b.name AS branch_name 
                FROM treatment_booking tb
                JOIN treatment t ON tb.treatment_id = t.treatment_id
                JOIN customer c ON tb.customer_id = c.customer_id
                JOIN branch b ON tb.branch_id = b.branch_id";
        
        if ($branch_id) {
            $sql .= " WHERE tb.branch_id = ?";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("i", $branch_id);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $bookings[] = $row;
                }
                $stmt->close();
            }
        } else {
            $result = $this->conn->query($sql);
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $bookings[] = $row;
                }
            }
        }
        return $bookings;
    }
}
?>
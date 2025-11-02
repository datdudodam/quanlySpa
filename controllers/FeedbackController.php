<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class FeedbackController {
    private $conn;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối CSDL không hợp lệ trong FeedbackController.");
            throw new Exception("Kết nối CSDL không hợp lệ.");
        }
        $this->conn = $db;
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public function handleRequest() {
        $response = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? ''];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $csrf_token = $_POST['csrf_token'] ?? '';

            if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
                $response['error'] = 'CSRF token không hợp lệ.';
                header('Content-Type: application/json');
                echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                exit;
            }

            try {
                switch ($action) {
                    case 'submit_feedback':
                        $appointment_id = $_POST['appointment_id'] ?? '';
                        $service_rating = $_POST['service_rating'] ?? '';
                        $staff_rating = $_POST['staff_rating'] ?? '';
                        $ambiance_rating = $_POST['ambiance_rating'] ?? '';
                        $comments = $_POST['comments'] ?? '';

                        if (!$appointment_id || !$service_rating || !$staff_rating || !$ambiance_rating) {
                            $response['error'] = 'Vui lòng điền đầy đủ thông tin bắt buộc.';
                            break;
                        }

                        // Lấy customer_id từ appointment
                        $sql = "SELECT customer_id FROM appointment WHERE appointment_id = ?";
                        $stmt = $this->conn->prepare($sql);
                        $stmt->bind_param("i", $appointment_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();
                        $stmt->close();

                        if (!$row) {
                            $response['error'] = 'Lịch hẹn không hợp lệ.';
                            break;
                        }
                        $customer_id = $row['customer_id'];

                        // Kiểm tra xem khách hàng có hợp lệ để gửi phản hồi không
                        if (!$this->isEligibleForFeedback($appointment_id)) {
                            $response['error'] = 'Lịch hẹn này không đủ điều kiện để gửi phản hồi. Chỉ lịch hẹn đã hoàn thành thanh toán mới được phép.';
                            break;
                        }

                        // Kiểm tra xem lịch hẹn đã có phản hồi chưa
                        $sql = "SELECT COUNT(*) as count FROM feedback WHERE appointment_id = ?";
                        $stmt = $this->conn->prepare($sql);
                        $stmt->bind_param("i", $appointment_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();
                        $stmt->close();

                        if ($row['count'] > 0) {
                            $response['error'] = 'Lịch hẹn này đã có phản hồi. Mỗi lịch hẹn chỉ được gửi phản hồi một lần.';
                            break;
                        }

                        $sql = "INSERT INTO feedback (appointment_id, customer_id, service_rating, staff_rating, ambiance_rating, comments) VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt = $this->conn->prepare($sql);
                        if ($stmt) {
                            $stmt->bind_param("iiiiis", $appointment_id, $customer_id, $service_rating, $staff_rating, $ambiance_rating, $comments);
                            if ($stmt->execute()) {
                                $feedback_id = $this->conn->insert_id;
                                $response['message'] = 'Phản hồi đã được ghi nhận.';
                            } else {
                                $response['error'] = 'Ghi nhận phản hồi thất bại.';
                            }
                            $stmt->close();
                        } else {
                            $response['error'] = 'Lỗi hệ thống. Vui lòng thử lại sau.';
                        }
                        break;

                    case 'send_offer':
                        $feedback_id = $_POST['feedback_id'] ?? '';
                        $customer_id = $_POST['customer_id'] ?? '';

                        if (!$feedback_id || !$customer_id) {
                            $response['error'] = 'Thiếu thông tin để gửi quà.';
                            break;
                        }

                        // Kiểm tra xem đã gửi ưu đãi cho phản hồi này chưa
                        $sql = "SELECT COUNT(*) as count FROM offers WHERE feedback_id = ?";
                        $stmt = $this->conn->prepare($sql);
                        $stmt->bind_param("i", $feedback_id);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();
                        $stmt->close();

                        if ($row['count'] > 0) {
                            $response['error'] = 'Ưu đãi đã được gửi cho phản hồi này trước đó.';
                            break;
                        }

                        if ($this->sendOffer($feedback_id, $customer_id)) {
                            $response['message'] = 'Ưu đãi đã được gửi thành công đến email khách hàng.';
                        } else {
                            $response['error'] = 'Gửi ưu đãi thất bại. Vui lòng kiểm tra email khách hàng.';
                        }
                        break;

                    default:
                        $response['error'] = 'Hành động không hợp lệ.';
                }
            } catch (Exception $e) {
                $response['error'] = 'Lỗi server: ' . $e->getMessage();
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $response['csrf_token'] = $_SESSION['csrf_token'];
            header('Content-Type: application/json');
            echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            exit;
        }

        return $response;
    }

    public function getFeedbacks() {
        $feedbacks = [];
        $sql = "SELECT 
                    f.feedback_id, 
                    f.appointment_id,
                    f.customer_id, 
                    f.service_rating, 
                    f.staff_rating, 
                    f.ambiance_rating, 
                    f.comments, 
                    f.created_at, 
                    c.full_name AS customer_name,
                    CONCAT(e.first_name, ' ', e.last_name) AS employee_name
                FROM feedback f 
                JOIN customer c ON f.customer_id = c.customer_id
                JOIN appointment a ON f.appointment_id = a.appointment_id
                LEFT JOIN appointment_services asch ON a.appointment_id = asch.appointment_id
                LEFT JOIN employee e ON asch.employee_id = e.employee_id";
        $result = $this->conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $feedbacks[] = $row;
            }
        }
        return $feedbacks;
    }

    public function getEligibleAppointments() {
        $appointments = [];
        $sql = "SELECT 
                    a.appointment_id, 
                    c.full_name AS customer_name,
                    a.appointment_time
                FROM appointment a 
                JOIN customer c ON a.customer_id = c.customer_id
                JOIN payment p ON a.appointment_id = p.appointment_id 
                WHERE p.status = 'completed'
                AND a.appointment_id NOT IN (SELECT appointment_id FROM feedback WHERE appointment_id IS NOT NULL)";
        $result = $this->conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $appointments[$row['appointment_id']] = $row['customer_name'] . ' - ' . date('d/m/Y', strtotime($row['appointment_time']));
            }
        }
        return $appointments;
    }

    private function isEligibleForFeedback($appointment_id) {
        $sql = "SELECT COUNT(*) as count 
                FROM appointment a 
                JOIN payment p ON a.appointment_id = p.appointment_id 
                WHERE a.appointment_id = ? AND p.status = 'completed'";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $appointment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return $row['count'] > 0;
    }

    public function sendOffer($feedback_id, $customer_id) {
        $sql = "SELECT email FROM customer WHERE customer_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $customer_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $customer = $result->fetch_assoc();
        $stmt->close();

        if (!$customer) {
            return false;
        }

        $offer_type = "discount_code";
        $offer_value = "SPA" . strtoupper(substr(md5(uniqid()), 0, 8));
        $discount_percentage = 10;

        $sql = "INSERT INTO offers (feedback_id, customer_id, offer_type, offer_value) VALUES (?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iiss", $feedback_id, $customer_id, $offer_type, $offer_value);
            $stmt->execute();
            $stmt->close();
        }

        $mailer = new PHPMailer(true);
        try {
            $mailer->isSMTP();
            $mailer->Host = 'smtp.gmail.com';
            $mailer->SMTPAuth = true;
            $mailer->Username = 'spahoanggia75@gmail.com';
            $mailer->Password = 'japt cnpp jtor bycz';
            $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mailer->Port = 587;

            $mailer->setFrom('spahoanggia75@gmail.com', 'Spa Management');
            $mailer->addAddress($customer['email']);
            $mailer->isHTML(true);
            $mailer->Subject = 'Cảm ơn phản hồi của bạn - Ưu đãi từ Spa';
            $mailer->Body = "
                <h2>Cảm ơn bạn đã gửi phản hồi!</h2>
                <p>Chúng tôi rất vui khi nhận được ý kiến từ bạn. Để cảm ơn, chúng tôi gửi bạn một mã giảm giá:</p>
                <p><strong>Mã giảm giá:</strong> {$offer_value}</p>
                <p><strong>Giảm giá:</strong> {$discount_percentage}%</p>
                <p>Vui lòng sử dụng mã này trong lần ghé thăm tiếp theo. Mã có giá trị trong 30 ngày.</p>
                <p>Trân trọng,<br>Spa Management</p>
            ";
            $mailer->send();
            return true;
        } catch (Exception $e) {
            error_log("Lỗi gửi email ưu đãi: {$mailer->ErrorInfo}");
            return false;
        }
    }
}
?>
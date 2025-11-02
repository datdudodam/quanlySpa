<?php
require_once __DIR__ . '/../models/TreatmentModel.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class TreatmentController {
    private $conn;
    private $model;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối CSDL không hợp lệ trong TreatmentController.");
            throw new Exception("Kết nối CSDL không hợp lệ.");
        }
        $this->conn = $db;
        $this->model = new TreatmentModel($db);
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
                    case 'add_treatment':
                        $name = $_POST['name'] ?? '';
                        $session_count = $_POST['session_count'] ?? '';
                        $session_details = $_POST['session_details'] ?? '';
                        $session_duration = $_POST['session_duration'] ?? '';
                        $requirements = $_POST['requirements'] ?? '';
                        $price = $_POST['price'] ?? '';
                        $expected_results = $_POST['expected_results'] ?? '';
                        $branch_id = $_POST['branch_id'] ?? '';
                        if ($this->model->addTreatment($name, $session_count, $session_details, $session_duration, $requirements, $price, $expected_results, $branch_id)) {
                            $response['message'] = 'Thêm liệu trình thành công.';
                        } else {
                            $response['error'] = 'Thêm liệu trình thất bại. Vui lòng kiểm tra lại dữ liệu.';
                        }
                        break;

                    case 'edit_treatment':
                        $treatment_id = $_POST['treatment_id'] ?? '';
                        $name = $_POST['name'] ?? '';
                        $session_count = $_POST['session_count'] ?? '';
                        $session_details = $_POST['session_details'] ?? '';
                        $session_duration = $_POST['session_duration'] ?? '';
                        $requirements = $_POST['requirements'] ?? '';
                        $price = $_POST['price'] ?? '';
                        $expected_results = $_POST['expected_results'] ?? '';
                        $branch_id = $_POST['branch_id'] ?? '';
                        if ($this->model->editTreatment($treatment_id, $name, $session_count, $session_details, $session_duration, $requirements, $price, $expected_results, $branch_id)) {
                            $response['message'] = 'Cập nhật liệu trình thành công.';
                        } else {
                            $response['error'] = 'Cập nhật liệu trình thất bại. Vui lòng kiểm tra lại dữ liệu.';
                        }
                        break;

                    case 'delete_treatment':
                        $treatment_id = $_POST['treatment_id'] ?? '';
                        if ($this->model->deleteTreatment($treatment_id)) {
                            $response['message'] = 'Xóa liệu trình thành công.';
                        } else {
                            $response['error'] = 'Xóa liệu trình thất bại.';
                        }
                        break;

                    case 'book_treatment':
                        $treatment_id = $_POST['treatment_id'] ?? '';
                        $customer_id = $_POST['customer_id'] ?? '';
                        $booking_date = $_POST['booking_date'] ?? '';
                        $branch_id = $_POST['branch_id'] ?? '';
                        $new_customer_name = $_POST['new_customer_name'] ?? null;
                        $new_customer_email = $_POST['new_customer_email'] ?? null;
                        $new_customer_phone = $_POST['new_customer_phone'] ?? null;
                        $membership_level = $_POST['membership_level'] ?? 'regular';
                        $customer_type = $_POST['customer_type'] ?? 'retail';

                        if (empty($booking_date) || strtotime($booking_date) <= strtotime(date('Y-m-d H:i:s'))) {
                            $response['error'] = 'Ngày đặt lịch phải sau thời gian hiện tại.';
                        } else {
                            if ($new_customer_name && $new_customer_email) {
                                if ($this->model->bookTreatment($treatment_id, 0, $booking_date, $branch_id, $new_customer_name, $new_customer_email, $new_customer_phone, $membership_level, $customer_type)) {
                                    $response['message'] = 'Đặt lịch thành công cho khách hàng mới.';
                                } else {
                                    $response['error'] = 'Đặt lịch thất bại. Vui lòng kiểm tra lại thông tin.';
                                }
                            } else if ($customer_id) {
                                if ($this->model->bookTreatment($treatment_id, $customer_id, $booking_date, $branch_id)) {
                                    $response['message'] = 'Đặt lịch thành công.';
                                } else {
                                    $response['error'] = 'Đặt lịch thất bại. Vui lòng kiểm tra lại thông tin.';
                                }
                            } else {
                                $response['error'] = 'Vui lòng chọn khách hàng hoặc nhập thông tin khách hàng mới.';
                            }
                        }
                        break;

                    case 'check_in':
                        $booking_id = $_POST['booking_id'] ?? '';
                        if ($this->model->checkIn($booking_id)) {
                            $response['message'] = 'Check-in thành công.';
                        } else {
                            $response['error'] = 'Check-in thất bại. Có thể đã hoàn thành đủ số buổi hoặc lịch đặt không hợp lệ.';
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

    public function getTreatments() {
        return $this->model->getAllTreatments();
    }

    public function getBookingsByBranch($branch_id = null) {
        return $this->model->getBookingsByBranch($branch_id);
    }

    public function sendReminderEmails() {
        $bookings = $this->model->getUpcomingBookings(1);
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
            $mailer->isHTML(true);

            foreach ($bookings as $booking) {
                $mailer->addAddress($booking['email'], $booking['customer_name']);
                $mailer->Subject = 'Nhắc nhở: Lịch hẹn liệu trình của bạn';
                $mailer->Body = "
                    <h2>Nhắc nhở lịch hẹn liệu trình</h2>
                    <p>Kính chào <strong>{$booking['customer_name']}</strong>,</p>
                    <p>Chúng tôi xin nhắc nhở bạn về lịch hẹn liệu trình <strong>{$booking['treatment_name']}</strong> tại chi nhánh <strong>{$booking['branch_name']}</strong> vào lúc:</p>
                    <p><strong>Ngày:</strong> " . date('d/m/Y H:i', strtotime($booking['booking_date'])) . "</p>
                    <p>Vui lòng đến đúng giờ. Nếu có thay đổi, xin vui lòng liên hệ với chúng tôi.</p>
                    <p>Trân trọng,<br>Spa Management</p>
                ";
                $mailer->send();
                $mailer->clearAddresses();
            }
            return true;
        } catch (Exception $e) {
            error_log("Lỗi gửi email: {$mailer->ErrorInfo}");
            return false;
        }
    }
}
?>
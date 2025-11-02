<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/PaymentModel.php';

class PaymentController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new PaymentModel($conn);
    }

    private function validateCsrfToken() {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            throw new Exception('Mã CSRF không hợp lệ.');
        }
    }

    private function validateRole($allowedRoles) {
        if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowedRoles)) {
            throw new Exception('Bạn không có quyền thực hiện hành động này.');
        }
    }

    public function index() {
        try {
            $this->validateRole(['admin', 'manager', 'receptionist']);
            $unpaidAppointments = $this->model->getUnpaidAppointments();
            ob_start();
            require_once __DIR__ . '/../views/payment_management.php';
            $content = ob_get_clean();
            include __DIR__ . '/../views/layout.php';
        } catch (Exception $e) {
            error_log("Error in PaymentController::index: " . $e->getMessage());
            $error = $e->getMessage();
            ob_start();
            require_once __DIR__ . '/../views/payment_management.php';
            $content = ob_get_clean();
            include __DIR__ . '/../views/layout.php';
        }
    }

    public function add() {
        $this->validateRole(['admin', 'manager', 'receptionist']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->validateCsrfToken();
            $data = [
                'appointment_id' => $_POST['appointment_id'],
                'amount' => $_POST['amount'],
                'payment_method' => $_POST['payment_method'],
                'notes' => $_POST['notes']
            ];
            $this->conn->begin_transaction();
            try {
                if ($this->model->addPayment($data)) {
                    $this->model->logAction($data['appointment_id'], 'payment_add', "Thêm thanh toán bởi {$_SESSION['username']}");
                    $this->conn->commit();
                    echo json_encode(['success' => true]);
                } else {
                    throw new Exception("Lỗi khi thêm thanh toán.");
                }
            } catch (Exception $e) {
                $this->conn->rollback();
                echo json_encode(['error' => $e->getMessage()]);
            }
        }
    }

    public function edit($id) {
        $this->validateRole(['admin', 'manager', 'receptionist']);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->validateCsrfToken();
            $data = [
                'amount' => $_POST['amount'],
                'payment_method' => $_POST['payment_method'],
                'notes' => $_POST['notes']
            ];
            $this->conn->begin_transaction();
            try {
                if ($this->model->updatePayment($id, $data)) {
                    $payment = $this->model->getPaymentById($id);
                    $this->model->logAction($payment['appointment_id'], 'payment_edit', "Cập nhật thanh toán bởi {$_SESSION['username']}");
                    $this->conn->commit();
                    echo json_encode(['success' => true]);
                } else {
                    throw new Exception("Lỗi khi cập nhật thanh toán.");
                }
            } catch (Exception $e) {
                $this->conn->rollback();
                echo json_encode(['error' => $e->getMessage()]);
            }
        } else {
            $payment = $this->model->getPaymentById($id);
            echo json_encode($payment);
        }
    }

    public function delete($id) {
        $this->validateRole(['admin', 'manager', 'receptionist']);
        $this->validateCsrfToken();
        $this->conn->begin_transaction();
        try {
            $payment = $this->model->getPaymentById($id);
            if ($this->model->deletePayment($id)) {
                $this->model->logAction($payment['appointment_id'], 'payment_delete', "Xóa thanh toán bởi {$_SESSION['username']}");
                $this->conn->commit();
                echo json_encode(['success' => true]);
            } else {
                throw new Exception("Lỗi khi xóa thanh toán.");
            }
        } catch (Exception $e) {
            $this->conn->rollback();
            echo json_encode(['error' => $e->getMessage()]);
        }
    }
}
?>
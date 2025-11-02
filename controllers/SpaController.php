<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/SpaModel.php';

class SpaController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new SpaModel($conn);
    }

    public function handleRequest() {
        $data = [
            'spas' => [],
            'branches' => [],
            'message' => '',
            'error' => ''
        ];

        // Xử lý thông báo từ URL (nếu có)
        if (isset($_GET['message'])) {
            $data['message'] = urldecode($_GET['message']);
        }

        // Chỉ xử lý POST nếu có action
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            $csrf_token = $_POST['csrf_token'] ?? '';
            error_log("CSRF Token gửi lên: $csrf_token, Token session: " . ($_SESSION['csrf_token'] ?? 'không có'));
            if (!isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
                $data['error'] = "Token CSRF không hợp lệ.";
                error_log("CSRF Token không hợp lệ: $csrf_token (kỳ vọng: " . ($_SESSION['csrf_token'] ?? 'không có') . ")");
                return $data;
            }

            try {
                switch ($_POST['action']) {
                    case 'add_spa':
                        $result = $this->model->addSpa(
                            $_POST['spa_name'],
                            $_POST['spa_address'],
                            $_POST['spa_phone'],
                            $_POST['spa_email']
                        );
                        if ($result === true) {
                            $data['message'] = "Thêm SPA thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                        } else {
                            $data['error'] = "Lỗi khi thêm SPA: " . $result;
                        }
                        break;

                    case 'add_branch':
                        $result = $this->model->addBranch(
                            $_POST['spa_id'],
                            $_POST['branch_name'],
                            $_POST['branch_address'],
                            $_POST['branch_phone'],
                            $_POST['branch_email']
                        );
                        if ($result === true) {
                            $data['message'] = "Thêm chi nhánh thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                        } else {
                            $data['error'] = "Lỗi khi thêm chi nhánh: " . $result;
                        }
                        break;

                    case 'update_spa':
                        $result = $this->updateSpa(
                            $_POST['spa_id'],
                            $_POST['spa_name'],
                            $_POST['spa_address'],
                            $_POST['spa_phone'],
                            $_POST['spa_email']
                        );
                        if ($result === true) {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                            header("Location: " . BASE_URL . "/views/spa_management.php?message=" . urlencode("Cập nhật SPA thành công."));
                            exit;
                        } else {
                            $data['error'] = "Lỗi khi cập nhật SPA: " . $result;
                        }
                        break;

                    case 'update_branch':
                        $result = $this->updateBranch(
                            $_POST['branch_id'],
                            $_POST['spa_id'],
                            $_POST['branch_name'],
                            $_POST['branch_address'],
                            $_POST['branch_phone'],
                            $_POST['branch_email']
                        );
                        if ($result === true) {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                            header("Location: " . BASE_URL . "/views/spa_management.php?message=" . urlencode("Cập nhật chi nhánh thành công."));
                            exit;
                        } else {
                            $data['error'] = "Lỗi khi cập nhật chi nhánh: " . $result;
                        }
                        break;

                    case 'delete_spa':
                        $result = $this->model->deleteSpa($_POST['spa_id']);
                        if ($result === true) {
                            $data['message'] = "Xóa SPA thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                        } else {
                            $data['error'] = "Lỗi khi xóa SPA: " . $result;
                        }
                        break;

                    case 'delete_branch':
                        $result = $this->model->deleteBranch($_POST['branch_id']);
                        if ($result === true) {
                            $data['message'] = "Xóa chi nhánh thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                        } else {
                            $data['error'] = "Lỗi khi xóa chi nhánh: " . $result;
                        }
                        break;

                    case 'toggle_spa_lock':
                        $result = $this->model->toggleSpaLock($_POST['spa_id'], $_POST['is_locked']);
                        if ($result === true) {
                            $data['message'] = "Cập nhật trạng thái SPA thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                        } else {
                            $data['error'] = "Lỗi khi cập nhật trạng thái SPA: " . $result;
                        }
                        break;

                    case 'toggle_branch_lock':
                        $result = $this->model->toggleBranchLock($_POST['branch_id'], $_POST['is_locked']);
                        if ($result === true) {
                            $data['message'] = "Cập nhật trạng thái chi nhánh thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // Tạo token mới
                        } else {
                            $data['error'] = "Lỗi khi cập nhật trạng thái chi nhánh: " . $result;
                        }
                        break;
                }
            } catch (Exception $e) {
                $data['error'] = "Lỗi hệ thống: " . $e->getMessage();
                error_log("Lỗi trong SpaController: " . $e->getMessage());
            }
        }

        // Lấy dữ liệu nếu không có hành động chuyển hướng
        try {
            $data['spas'] = $this->model->getAllSpas();
            $data['branches'] = $this->model->getAllBranches();
        } catch (Exception $e) {
            $data['error'] = "Không thể tải dữ liệu: " . $e->getMessage();
            error_log("Lỗi khi tải dữ liệu: " . $e->getMessage());
        }

        return $data;
    }

    public function updateSpa($spa_id, $name, $address, $phone, $email) {
        return $this->model->updateSpa($spa_id, $name, $address, $phone, $email);
    }

    public function updateBranch($branch_id, $spa_id, $name, $address, $phone, $email) {
        return $this->model->updateBranch($branch_id, $spa_id, $name, $address, $phone, $email);
    }
}

// Xử lý yêu cầu trực tiếp đến SpaController.php
if (basename($_SERVER['PHP_SELF']) === 'SpaController.php') {
    require_once __DIR__ . '/../config/config.php';
    $controller = new SpaController($conn);
    $controller->handleRequest();
    header("Location: " . BASE_URL . "/views/spa_management.php");
    exit;
}
?>
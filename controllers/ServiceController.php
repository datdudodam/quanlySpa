<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/ServiceModel.php';

class ServiceController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new ServiceModel($conn);
    }

    public function handleRequest() {
        $data = [
            'services' => [],
            'message' => '',
            'error' => '',
            'csrf_token' => '' // Thêm trường để trả về token mới
        ];

        if (isset($_GET['message'])) {
            $data['message'] = urldecode($_GET['message']);
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            $role = $_SESSION['role'] ?? '';
        
            // Chỉ admin và manager được thêm, sửa, xóa
            if (in_array($_POST['action'], ['add_service', 'update_service', 'delete_service', 'toggle_status']) 
                && !in_array($role, ['admin', 'manager'])) {
                $data['error'] = "Bạn không có quyền thực hiện hành động này.";
                return $this->returnResponse($data);
            }
            $csrf_token = $_POST['csrf_token'] ?? '';
            if (!isset($_SESSION['csrf_token']) || $csrf_token !== $_SESSION['csrf_token']) {
                $data['error'] = "Token CSRF không hợp lệ.";
                error_log("CSRF Token không hợp lệ: $csrf_token (kỳ vọng: " . ($_SESSION['csrf_token'] ?? 'không có') . ")");
                return $this->returnResponse($data);
            }

            try {
                switch ($_POST['action']) {
                    case 'add_service':
                        $branch_id = (int)($_POST['branch_id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $description = trim($_POST['description'] ?? '');
                        $price = (float)($_POST['price'] ?? 0);
                        $duration = (int)($_POST['duration'] ?? 0);
                        $quantity = (int)($_POST['quantity'] ?? 0);
                        $status = trim($_POST['status'] ?? 'active');

                        if (empty($name)) {
                            $data['error'] = "Tên dịch vụ là bắt buộc.";
                            break;
                        }

                        if ($price < 0 || $duration < 0 || $quantity < 0) {
                            $data['error'] = "Giá, thời gian và số lượng không được âm.";
                            break;
                        }

                        if (!in_array($status, ['active', 'inactive'])) {
                            $data['error'] = "Trạng thái không hợp lệ. Chỉ được chọn 'Hoạt động' hoặc 'Ngừng hoạt động'.";
                            break;
                        }

                        $result = $this->model->addService($branch_id, $name, $description, $price, $duration, $quantity, $status);
                        if ($result === true) {
                            $data['message'] = "Thêm dịch vụ thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi thêm dịch vụ: " . $this->conn->error;
                        }
                        break;

                    case 'update_service':
                        $service_id = (int)($_POST['service_id'] ?? 0);
                        $branch_id = (int)($_POST['branch_id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $description = trim($_POST['description'] ?? '');
                        $price = (float)($_POST['price'] ?? 0);
                        $duration = (int)($_POST['duration'] ?? 0);
                        $quantity = (int)($_POST['quantity'] ?? 0);
                        $status = trim($_POST['status'] ?? 'active');

                        if (empty($name)) {
                            $data['error'] = "Tên dịch vụ là bắt buộc.";
                            break;
                        }

                        if ($price < 0 || $duration < 0 || $quantity < 0) {
                            $data['error'] = "Giá, thời gian và số lượng không được âm.";
                            break;
                        }

                        if (!in_array($status, ['active', 'inactive'])) {
                            $data['error'] = "Trạng thái không hợp lệ. Chỉ được chọn 'Hoạt động' hoặc 'Ngừng hoạt động'.";
                            break;
                        }

                        $result = $this->model->updateService($service_id, $branch_id, $name, $description, $price, $duration, $quantity, $status);
                        if ($result === true) {
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            header("Location: " . BASE_URL . "/views/service_management.php?message=" . urlencode("Cập nhật dịch vụ thành công."));
                            exit;
                        } else {
                            $data['error'] = "Lỗi khi cập nhật dịch vụ: " . $this->conn->error;
                        }
                        break;

                    case 'delete_service':
                        $service_id = (int)($_POST['service_id'] ?? 0);
                        $result = $this->model->deleteService($service_id);
                        if ($result === true) {
                            $data['message'] = "Xóa dịch vụ thành công.";
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi xóa dịch vụ: " . $this->conn->error;
                            error_log("Lỗi khi xóa dịch vụ: " . $this->conn->error);
                        }
                        break;

                    case 'toggle_status':
                        $service_id = (int)($_POST['service_id'] ?? 0);
                        $current_status = trim($_POST['current_status'] ?? '');
                        $new_status = ($current_status === 'active') ? 'inactive' : 'active';

                        $result = $this->model->updateServiceStatus($service_id, $new_status);
                        if ($result === true) {
                            $data['message'] = "Cập nhật trạng thái thành công. Trạng thái mới: " . $new_status;
                            $data['new_status'] = $new_status;
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                            $data['csrf_token'] = $_SESSION['csrf_token'];
                        } else {
                            $data['error'] = "Lỗi khi cập nhật trạng thái: " . $this->conn->error;
                        }
                        return $this->returnResponse($data);

                    case 'search_service':
                        $keyword = trim($_POST['keyword'] ?? '');
                        $role = $_SESSION['role'] ?? '';
                        $branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;

                        // Nếu từ khóa rỗng, trả về toàn bộ danh sách dịch vụ
                        if ($keyword === '') {
                            if ($role === 'manager' && $branch_id !== null) {
                                $data['services'] = $this->model->getServicesByBranch($branch_id);
                            } else {
                                $data['services'] = $this->model->getAllServices();
                            }
                        } else {
                            if ($role === 'manager' && $branch_id !== null) {
                                $data['services'] = $this->model->searchServices($keyword, $branch_id);
                            } else {
                                $data['services'] = $this->model->searchServices($keyword);
                            }
                        }

                        if (empty($data['services'])) {
                            $data['message'] = "Không tìm thấy dịch vụ nào phù hợp.";
                        }
                        return $this->returnResponse($data);
                }
            } catch (Exception $e) {
                $data['error'] = "Lỗi hệ thống: " . $e->getMessage();
                error_log("Lỗi trong ServiceController: " . $e->getMessage());
                return $this->returnResponse($data);
            }
        }

        try {
            $role = $_SESSION['role'] ?? '';
            $branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;

            if ($role === 'manager' && $branch_id !== null) {
                $data['services'] = $this->model->getServicesByBranch($branch_id);
            } else {
                $data['services'] = $this->model->getAllServices();
            }
        } catch (Exception $e) {
            $data['error'] = "Không thể tải dữ liệu: " . $e->getMessage();
            error_log("Lỗi khi tải dữ liệu: " . $e->getMessage());
        }

        return $data;
    }

    public function getService($service_id) {
        return $this->model->getService($service_id);
    }

    private function returnResponse($data) {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}
?>
<?php
require_once __DIR__ . '/../models/ServicePackageModel.php';

class ServicePackageController {
    private $conn;
    private $model;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối CSDL không hợp lệ trong ServicePackageController.");
            throw new Exception("Kết nối CSDL không hợp lệ.");
        }
        $this->conn = $db;
        $this->model = new ServicePackageModel($db);
    }

    public function handleRequest() {
        $response = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? '', 'packages' => []];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $csrf_token = $_POST['csrf_token'] ?? '';

            if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
                $response['error'] = 'CSRF token không hợp lệ.';
                return $response;
            }

            // Kiểm tra vai trò
            $role = $_SESSION['role'] ?? '';
            $branch_id = isset($_SESSION['branch_id']) ? (int)$_SESSION['branch_id'] : null;
            if (!in_array($role, ['admin', 'manager', 'receptionist'])) {
                $response['error'] = 'Bạn không có quyền truy cập.';
                return $response;
            }

            // Xử lý tìm kiếm
            if ($action === 'search_package') {
                $keyword = trim($_POST['keyword'] ?? '');
                if ($role === 'manager' && $branch_id !== null) {
                    $response['packages'] = $this->model->searchPackagesByBranch($keyword, $branch_id);
                } elseif ($role === 'receptionist') {
                    $response['packages'] = $this->model->getAllPackages(); // Chỉ xem, không tìm kiếm
                } else {
                    $response['packages'] = $this->model->searchPackages($keyword);
                }
                if (empty($response['packages'])) {
                    $response['message'] = 'Không tìm thấy gói dịch vụ nào phù hợp.';
                }
                return $response;
            }

            // Chỉ admin và manager được thêm/sửa/xóa
            if (!in_array($action, ['add_package', 'update_package', 'delete_package']) || $role === 'receptionist') {
                $response['error'] = 'Bạn không có quyền thực hiện hành động này.';
                return $response;
            }

            switch ($action) {
                case 'add_package':
                    $name = $_POST['name'] ?? '';
                    $description = $_POST['description'] ?? '';
                    $price = $_POST['price'] ?? 0;
                    $duration = $_POST['duration'] ?? 0;
                    $valid_from = $_POST['valid_from'] ?? '';
                    $valid_to = $_POST['valid_to'] ?? '';
                    $promotions = $_POST['promotions'] ?? '';
                    $services = $_POST['services'] ?? [];
                    $status = 'active'; // Mặc định là active khi thêm mới
                    $packageId = $this->model->addPackage($name, $description, $price, $duration, $valid_from, $valid_to, $promotions, $status);
                    if ($packageId && $this->model->addPackageServices($packageId, $services)) {
                        $response['message'] = 'Thêm gói dịch vụ thành công.';
                    } else {
                        $response['error'] = 'Thêm gói dịch vụ thất bại.';
                    }
                    break;

                case 'update_package':
                    $packageId = $_POST['package_id'] ?? '';
                    $name = $_POST['name'] ?? '';
                    $description = $_POST['description'] ?? '';
                    $price = $_POST['price'] ?? 0;
                    $duration = $_POST['duration'] ?? 0;
                    $valid_from = $_POST['valid_from'] ?? '';
                    $valid_to = $_POST['valid_to'] ?? '';
                    $promotions = $_POST['promotions'] ?? '';
                    $services = $_POST['services'] ?? [];
                    $status = $_POST['status'] ?? 'active';
                    if ($this->model->updatePackage($packageId, $name, $description, $price, $duration, $valid_from, $valid_to, $promotions, $status) && 
                        $this->model->updatePackageServices($packageId, $services)) {
                        $response['message'] = 'Cập nhật gói dịch vụ thành công.';
                    } else {
                        $response['error'] = 'Cập nhật gói dịch vụ thất bại.';
                    }
                    break;

                case 'delete_package':
                    $packageId = $_POST['package_id'] ?? '';
                    if ($this->model->deletePackage($packageId)) {
                        $response['message'] = 'Xóa gói dịch vụ thành công.';
                    } else {
                        $response['error'] = 'Xóa gói dịch vụ thất bại.';
                    }
                    break;

                default:
                    $response['error'] = 'Hành động không hợp lệ.';
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $response['csrf_token'] = $_SESSION['csrf_token'];
        }

        return $response;
    }
}
?>
<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/ReportModel.php';

class ReportController {
    private $model;
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->model = new ReportModel($this->conn);
    }

    public function getOverviewReport($type = 'daily', $date = null) {
        try {
            if (!$this->conn) {
                throw new Exception("Kết nối cơ sở dữ liệu không tồn tại.");
            }
            return $this->model->getOverviewReport($type, $date);
        } catch (Exception $e) {
            error_log("Lỗi getOverviewReport: " . $e->getMessage());
            return [];
        }
    }

    public function getServiceStatistics($type = 'daily', $date = null, $branch_id = null) {
        try {
            if (!$this->conn) {
                throw new Exception("Kết nối cơ sở dữ liệu không tồn tại.");
            }
            return $this->model->getServiceStatistics($type, $date, $branch_id);
        } catch (Exception $e) {
            error_log("Lỗi getServiceStatistics: " . $e->getMessage());
            return [];
        }
    }

    public function getPackageStatistics($type = 'daily', $date = null, $branch_id = null) {
        try {
            if (!$this->conn) {
                throw new Exception("Kết nối cơ sở dữ liệu không tồn tại.");
            }
            return $this->model->getPackageStatistics($type, $date, $branch_id);
        } catch (Exception $e) {
            error_log("Lỗi getPackageStatistics: " . $e->getMessage());
            return [];
        }
    }
    
    public function getFinancialReport($type = 'monthly', $date = null) {
        if (!$date) {
            $date = date('Y-m');
        }

        $branch_id = isset($_SESSION['branch_id']) ? $_SESSION['branch_id'] : null;
        if (!$branch_id) {
            return [];
        }

        $year = substr($date, 0, 4);
        $month = substr($date, 5, 2);

        $sql = "SELECT 
                    a.branch_id,
                    SUM(p.amount) AS total_revenue
                FROM payment p
                JOIN appointment a ON a.appointment_id = p.appointment_id
                WHERE a.branch_id = ? 
                AND YEAR(p.payment_date) = ? 
                AND MONTH(p.payment_date) = ?
                AND p.amount IS NOT NULL
                GROUP BY a.branch_id";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("Lỗi chuẩn bị câu lệnh SQL: " . $this->conn->error);
            return [];
        }

        $stmt->bind_param("iii", $branch_id, $year, $month);
        $stmt->execute();
        $result = $stmt->get_result();
        $reports = [];
        while ($row = $result->fetch_assoc()) {
            $reports[] = $row;
        }
        $stmt->close();
        return $reports;
    }
    
    public function getTreatmentStatistics($type = 'daily', $date = null, $branch_id = null) {
        try {
            if (!$this->conn) {
                throw new Exception("Kết nối cơ sở dữ liệu không tồn tại.");
            }
            return $this->model->getTreatmentStatistics($type, $date, $branch_id);
        } catch (Exception $e) {
            error_log("Lỗi getTreatmentStatistics: " . $e->getMessage());
            return [];
        }
    }

    public function getEmployeePerformance($type = 'daily', $date = null, $branch_id = null) {
        try {
            if (!$this->conn) {
                throw new Exception("Kết nối cơ sở dữ liệu không tồn tại.");
            }
            return $this->model->getEmployeePerformance($type, $date, $branch_id);
        } catch (Exception $e) {
            error_log("Lỗi getEmployeePerformance: " . $e->getMessage());
            return [];
        }
    }

    public function index($reportType = 'overview') {
        if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'receptionist'])) {
            header("Location: " . BASE_URL . "/views/login.php");
            exit;
        }

        $type = isset($_POST['type']) ? $_POST['type'] : 'daily';
        $date = isset($_POST['date']) ? trim($_POST['date']) : date('Y-m-d', strtotime('yesterday'));
        $branchId = null;

        if ($_SESSION['role'] === 'receptionist') {
            $branchId = $_SESSION['branch_id'] ?? null;
        } else if (isset($_POST['branch_id']) && $_POST['branch_id'] != 0) {
            $branchId = $_POST['branch_id'];
        }

        if ($date) {
            if ($type === 'monthly') $date = substr($date, 0, 7);
            elseif ($type === 'yearly') $date = substr($date, 0, 4);
        }

        $data = [];
        switch ($reportType) {
            case 'overview':
                $data = $this->getOverviewReport($type, $date);
                break;
            case 'service':
                $data = $this->getServiceStatistics($type, $date, $branchId);
                break;
            case 'package':
                $data = $this->getPackageStatistics($type, $date, $branchId);
                break;
            case 'treatment':
                $data = $this->getTreatmentStatistics($type, $date, $branchId);
                break;
            case 'employee':
                $data = $this->getEmployeePerformance($type, $date, $branchId);
                break;
            default:
                $data = $this->getOverviewReport($type, $date);
                break;
        }

        $branches = [];
        $sql = "SELECT branch_id, name FROM branch ORDER BY branch_id";
        $result = $this->conn->query($sql);
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $branches[$row['branch_id']] = $row['name'];
            }
            $result->free();
        }

        $groupedData = $data;
        $csrf_token = isset($_SESSION['csrf_token']) ? htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') : bin2hex(random_bytes(16));
        $_SESSION['csrf_token'] = $csrf_token;

        $title = "Báo cáo & Thống kê - " . ucfirst($reportType);
        ob_start();
        include __DIR__ . '/../views/report_management.php';
        $content = ob_get_clean();

        $layoutTitle = $title;
        include __DIR__ . '/../views/layout.php';
    }
}
?>
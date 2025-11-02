<?php
class ReportModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function getOverviewReport($type = 'daily', $date = null) {
        $sql = "SELECT 
                    b.branch_id,
                    b.name AS branch_name,
                    COALESCE(ep.revenue_export, 0) + COALESCE(pay.revenue_payment, 0) AS revenue,
                    COALESCE(im.total_cost, 0) AS cost
                FROM branch b
                LEFT JOIN (
                    SELECT i.branch_id, SUM(ih.amount) AS revenue_export
                    FROM inventory_history ih
                    JOIN items i ON ih.item_id = i.item_id
                    WHERE ih.action_type = 'export'";
        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(ih.created_at, '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(ih.created_at, '%Y') = ?";
            else $sql .= " AND ih.created_at = ?";
        }
        $sql .= " GROUP BY i.branch_id
                ) ep ON b.branch_id = ep.branch_id
                LEFT JOIN (
                    SELECT i.branch_id, SUM(ih.amount) AS total_cost
                    FROM inventory_history ih
                    JOIN items i ON ih.item_id = i.item_id
                    WHERE ih.action_type = 'import'";
        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(ih.created_at, '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(ih.created_at, '%Y') = ?";
            else $sql .= " AND ih.created_at = ?";
        }
        $sql .= " GROUP BY i.branch_id
                ) im ON b.branch_id = im.branch_id
                LEFT JOIN (
                    SELECT a.branch_id, SUM(p.amount) AS revenue_payment
                    FROM payment p
                    JOIN appointment a ON p.appointment_id = a.appointment_id";
        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(p.payment_date, '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(p.payment_date, '%Y') = ?";
            else $sql .= " AND p.payment_date = ?";
        }
        $sql .= " GROUP BY a.branch_id
                ) pay ON b.branch_id = pay.branch_id
                ORDER BY b.branch_id";

        $stmt = $this->conn->prepare($sql);
        if ($date) {
            if ($type === 'daily') $stmt->bind_param('sss', $date, $date, $date);
            elseif ($type === 'monthly') $stmt->bind_param('sss', $date, $date, $date);
            elseif ($type === 'yearly') $stmt->bind_param('sss', $date, $date, $date);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) {
            if ($row['branch_id']) {
                $monthly_data = $this->getMonthlyData($row['branch_id'], $type, $date);
                $revenue = [];
                $cost = [];
                foreach ($monthly_data as $month => $values) {
                    $revenue[$month] = $values['revenue'] ?? 0;
                    $cost[$month] = $values['cost'] ?? 0;
                }
                $data[] = [
                    'branch_id' => $row['branch_id'],
                    'branch_name' => $row['branch_name'],
                    'revenue_per_period' => $revenue,
                    'cost_per_period' => $cost
                ];
            }
        }
        $stmt->close();
        return $data;
    }
    
    private function getMonthlyData($branchId, $type, $date) {
        $sql = "SELECT 
                    DATE_FORMAT(COALESCE(ih.created_at, p.payment_date), '%Y-%m') AS month,
                    COALESCE(SUM(CASE WHEN ih.action_type = 'export' THEN ih.amount ELSE 0 END), 0) AS export_revenue,
                    COALESCE(SUM(p.amount), 0) AS payment_revenue,
                    SUM(CASE WHEN ih.action_type = 'import' THEN ih.amount ELSE 0 END) AS import_cost
                FROM branch b
                LEFT JOIN inventory_history ih ON b.branch_id = ih.branch_id
                LEFT JOIN items i ON ih.item_id = i.item_id
                LEFT JOIN appointment a ON b.branch_id = a.branch_id
                LEFT JOIN payment p ON a.appointment_id = p.appointment_id
                WHERE b.branch_id = ? AND (ih.created_at IS NOT NULL OR p.payment_date IS NOT NULL)";
        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(COALESCE(ih.created_at, p.payment_date), '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(COALESCE(ih.created_at, p.payment_date), '%Y') = ?";
            else $sql .= " AND COALESCE(ih.created_at, p.payment_date) = ?";
        }
        $sql .= " GROUP BY DATE_FORMAT(COALESCE(ih.created_at, p.payment_date), '%Y-%m')";
        $stmt = $this->conn->prepare($sql);
        if ($date) $stmt->bind_param('is', $branchId, $date);
        else $stmt->bind_param('i', $branchId);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[$row['month']] = [
                'revenue' => ($row['export_revenue'] ?? 0) + ($row['payment_revenue'] ?? 0),
                'cost' => $row['import_cost'] ?? 0
            ];
        }
        $stmt->close();
        return $data;
    }

    public function getServiceStatistics($type = 'daily', $date = null, $branch_id = null) {
        $sql = "SELECT branch_id, service_name, SUM(usage_count) as usage_count, SUM(total_revenue) as total_revenue FROM service_stats WHERE 1=1";
        $params = [];
        $paramTypes = '';

        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(date, '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(date, '%Y') = ?";
            else $sql .= " AND date = ?";
            $params[] = $date;
            $paramTypes .= 's';
        }

        if ($branch_id !== null) {
            $sql .= " AND branch_id = ?";
            $params[] = $branch_id;
            $paramTypes .= 'i';
        }

        $sql .= " GROUP BY branch_id, service_name";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("Lỗi chuẩn bị câu lệnh: " . $this->conn->error);
            return [];
        }

        if (!empty($params)) {
            $stmt->bind_param($paramTypes, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        $stmt->close();
        return $data;
    }

    public function getPackageStatistics($type = 'daily', $date = null, $branch_id = null) {
        $sql = "SELECT branch_id, package_name, SUM(usage_count) as usage_count, SUM(total_revenue) as total_revenue FROM package_stats WHERE 1=1";
        $params = [];
        $paramTypes = '';

        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(date, '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(date, '%Y') = ?";
            else $sql .= " AND date = ?";
            $params[] = $date;
            $paramTypes .= 's';
        }

        if ($branch_id !== null) {
            $sql .= " AND branch_id = ?";
            $params[] = $branch_id;
            $paramTypes .= 'i';
        }

        $sql .= " GROUP BY branch_id, package_name";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("Lỗi chuẩn bị câu lệnh: " . $this->conn->error);
            return [];
        }

        if (!empty($params)) {
            $stmt->bind_param($paramTypes, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        $stmt->close();
        return $data;
    }

    public function getTreatmentStatistics($type = 'daily', $date = null, $branch_id = null) {
        $sql = "SELECT branch_id, treatment_name, SUM(usage_count) as usage_count, SUM(total_revenue) as total_revenue FROM treatment_stats WHERE 1=1";
        $params = [];
        $paramTypes = '';

        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(date, '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(date, '%Y') = ?";
            else $sql .= " AND date = ?";
            $params[] = $date;
            $paramTypes .= 's';
        }

        if ($branch_id !== null) {
            $sql .= " AND branch_id = ?";
            $params[] = $branch_id;
            $paramTypes .= 'i';
        }

        $sql .= " GROUP BY branch_id, treatment_name";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("Lỗi chuẩn bị câu lệnh: " . $this->conn->error);
            return [];
        }

        if (!empty($params)) {
            $stmt->bind_param($paramTypes, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        $stmt->close();
        return $data;
    }

    public function getEmployeePerformance($type = 'daily', $date = null, $branch_id = null) {
        $sql = "SELECT branch_id, employee_name, SUM(appointment_count) as appointment_count, SUM(total_revenue) as total_revenue FROM employee_performance WHERE 1=1";
        $params = [];
        $paramTypes = '';

        if ($date) {
            if ($type === 'monthly') $sql .= " AND DATE_FORMAT(date, '%Y-%m') = ?";
            elseif ($type === 'yearly') $sql .= " AND DATE_FORMAT(date, '%Y') = ?";
            else $sql .= " AND date = ?";
            $params[] = $date;
            $paramTypes .= 's';
        }

        if ($branch_id !== null) {
            $sql .= " AND branch_id = ?";
            $params[] = $branch_id;
            $paramTypes .= 'i';
        }

        $sql .= " GROUP BY branch_id, employee_name";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("Lỗi chuẩn bị câu lệnh: " . $this->conn->error);
            return [];
        }

        if (!empty($params)) {
            $stmt->bind_param($paramTypes, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $data = [];
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
        $stmt->close();
        return $data;
    }
}
?>
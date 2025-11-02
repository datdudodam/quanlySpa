<?php
class AppointmentModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function createCustomer($name, $phone, $email) {
        $sql = "INSERT INTO customer (full_name, phone, email) VALUES (?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("sss", $name, $phone, $email);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi tạo khách hàng: " . $stmt->error);
        }
        return $this->conn->insert_id;
    }

    public function updateCustomer($customer_id, $name, $phone, $email) {
        $sql = "UPDATE customer SET full_name = ?, phone = ?, email = ? WHERE customer_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("sssi", $name, $phone, $email, $customer_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi cập nhật khách hàng: " . $stmt->error);
        }
    }

    public function createAppointment($customer_id, $branch_id, $appointment_time, $quantity, $status, $note) {
        $sql = "INSERT INTO appointment (customer_id, branch_id, appointment_time, quantity, status, note) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("iisiss", $customer_id, $branch_id, $appointment_time, $quantity, $status, $note);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi tạo lịch hẹn: " . $stmt->error);
        }
        return $this->conn->insert_id;
    }

    public function updateAppointment($appointment_id, $customer_id, $branch_id, $appointment_time, $quantity, $status, $note) {
        $sql = "UPDATE appointment SET customer_id = ?, branch_id = ?, appointment_time = ?, quantity = ?, status = ?, note = ? WHERE appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("iisissi", $customer_id, $branch_id, $appointment_time, $quantity, $status, $note, $appointment_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi cập nhật lịch hẹn: " . $stmt->error);
        }
    }

    public function updateAppointmentStatus($appointment_id, $status) {
        $sql = "UPDATE appointment SET status = ? WHERE appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("si", $status, $appointment_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi cập nhật trạng thái lịch hẹn: " . $stmt->error);
        }
    }

    public function addServiceToAppointment($appointment_id, $service_id, $employee_id) {
        $sql = "INSERT INTO appointment_services (appointment_id, service_id, employee_id) VALUES (?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("iii", $appointment_id, $service_id, $employee_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi thêm dịch vụ vào lịch hẹn: " . $stmt->error);
        }
    }

    public function addPackageToAppointment($appointment_id, $package_id, $employee_id) {
        $sql = "INSERT INTO appointment_packages (appointment_id, package_id, employee_id) VALUES (?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("iii", $appointment_id, $package_id, $employee_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi thêm gói dịch vụ vào lịch hẹn: " . $stmt->error);
        }
    }

    public function addTreatmentToAppointment($appointment_id, $treatment_id) {
        $sql = "INSERT INTO appointment_treatment (appointment_id, treatment_id) VALUES (?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("ii", $appointment_id, $treatment_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi thêm liệu trình vào lịch hẹn: " . $stmt->error);
        }
    }

    public function deleteServicesFromAppointment($appointment_id) {
        $sql = "DELETE FROM appointment_services WHERE appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $appointment_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi xóa dịch vụ khỏi lịch hẹn: " . $stmt->error);
        }
    }

    public function deletePackagesFromAppointment($appointment_id) {
        $sql = "DELETE FROM appointment_packages WHERE appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $appointment_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi xóa gói dịch vụ khỏi lịch hẹn: " . $stmt->error);
        }
    }

    public function deleteTreatmentsFromAppointment($appointment_id) {
        $sql = "DELETE FROM appointment_treatment WHERE appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $appointment_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi xóa liệu trình khỏi lịch hẹn: " . $stmt->error);
        }
    }

    public function deleteAppointment($appointment_id) {
        $sql = "DELETE FROM appointment WHERE appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $appointment_id);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi xóa lịch hẹn: " . $stmt->error);
        }
    }

    public function createPayment($appointment_id, $amount, $payment_method, $status, $note) {
        $sql = "INSERT INTO payment (appointment_id, amount, payment_date, payment_method, status, note) VALUES (?, ?, NOW(), ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("idsss", $appointment_id, $amount, $payment_method, $status, $note);
        if (!$stmt->execute()) {
            throw new Exception("Lỗi khi tạo thanh toán: " . $stmt->error);
        }
    }

    public function getAppointmentById($appointment_id) {
        $sql = "SELECT a.*, c.full_name, c.phone, c.email
                FROM appointment a
                LEFT JOIN customer c ON a.customer_id = c.customer_id
                WHERE a.appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $appointment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            throw new Exception("Không tìm thấy lịch hẹn.");
        }
        return $result->fetch_assoc();
    }

    public function searchCustomers($term) {
        $term = "%{$term}%";
        $sql = "SELECT customer_id AS id, full_name AS label, phone, email
                FROM customer
                WHERE full_name LIKE ? OR phone LIKE ? OR email LIKE ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("sss", $term, $term, $term);
        $stmt->execute();
        $result = $stmt->get_result();
        $customers = [];
        while ($row = $result->fetch_assoc()) {
            $customers[] = $row;
        }
        return $customers;
    }

    public function searchServices($term, $branch_id) {
        $term = '%' . $this->conn->real_escape_string($term) . '%';
        $sql = "SELECT service_id, name FROM service WHERE name LIKE ? AND branch_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("Lỗi chuẩn bị truy vấn dịch vụ: " . $this->conn->error);
            return [];
        }
        $stmt->bind_param('si', $term, $branch_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $services = [];
        while ($row = $result->fetch_assoc()) {
            $services[] = $row;
        }
        error_log("Tìm kiếm dịch vụ: term=$term, branch_id=$branch_id, kết quả=" . count($services));
        return $services;
    }

    public function searchPackages($term, $branch_id) {
        return $this->searchPackagesByBranch($term, $branch_id);
    }

    public function searchPackagesByBranch($keyword, $branch_id) {
        $packages = [];
        $sql = "SELECT sp.* FROM service_package sp 
                JOIN service_package_details spd ON sp.package_id = spd.package_id 
                JOIN service s ON spd.service_id = s.service_id 
                WHERE s.branch_id = ? 
                AND (sp.name LIKE ? OR sp.description LIKE ? OR sp.promotions LIKE ?) 
                GROUP BY sp.package_id";
        $searchTerm = "%" . $this->conn->real_escape_string($keyword) . "%";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("isss", $branch_id, $searchTerm, $searchTerm, $searchTerm);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $packages[] = $row;
            }
            $stmt->close();
            error_log("Tìm kiếm gói dịch vụ: keyword=$keyword, branch_id=$branch_id, kết quả=" . count($packages));
        } else {
            error_log("Lỗi chuẩn bị truy vấn gói dịch vụ: " . $this->conn->error);
        }
        return $packages;
    }

    public function searchTreatments($term, $branch_id) {
        $term = '%' . $this->conn->real_escape_string($term) . '%';
        $sql = "SELECT treatment_id, name FROM treatment WHERE name LIKE ? AND branch_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log("Lỗi chuẩn bị truy vấn liệu trình: " . $this->conn->error);
            return [];
        }
        $stmt->bind_param('si', $term, $branch_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $treatments = [];
        while ($row = $result->fetch_assoc()) {
            $treatments[] = $row;
        }
        error_log("Tìm kiếm liệu trình: term=$term, branch_id=$branch_id, kết quả=" . count($treatments));
        return $treatments;
    }

    public function filterAppointments($branch_id, $status, $payment_status) {
        $sql = "SELECT a.appointment_id, a.customer_id, c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                       GROUP_CONCAT(DISTINCT s.name SEPARATOR ', ') AS service_name,
                       SUM(s.price) AS service_price,
                       GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS package_name,
                       SUM(p.price) AS package_price,
                       GROUP_CONCAT(DISTINCT t.name SEPARATOR ', ') AS treatment_name,
                       SUM(t.price) AS treatment_price,
                       a.branch_id, a.appointment_time, a.quantity, a.status, a.note,
                       pay.payment_id, pay.amount, pay.payment_date, pay.payment_method, pay.status AS payment_status, pay.note AS payment_note
                FROM appointment a
                LEFT JOIN customer c ON a.customer_id = c.customer_id
                LEFT JOIN appointment_services asv ON a.appointment_id = asv.appointment_id
                LEFT JOIN service s ON asv.service_id = s.service_id
                LEFT JOIN appointment_packages ap ON a.appointment_id = ap.appointment_id
                LEFT JOIN service_package p ON ap.package_id = p.package_id
                LEFT JOIN appointment_treatment at ON a.appointment_id = at.appointment_id
                LEFT JOIN treatment t ON at.treatment_id = t.treatment_id
                LEFT JOIN payment pay ON a.appointment_id = pay.appointment_id
                WHERE 1=1";
        $params = [];
        $types = '';

        if ($branch_id) {
            $sql .= " AND a.branch_id = ?";
            $params[] = $branch_id;
            $types .= 'i';
        }
        if ($status) {
            $sql .= " AND a.status = ?";
            $params[] = $status;
            $types .= 's';
        }
        if ($payment_status) {
            $sql .= " AND pay.status = ?";
            $params[] = $payment_status;
            $types .= 's';
        }

        $sql .= " GROUP BY a.appointment_id";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $appointments = [];
        while ($row = $result->fetch_assoc()) {
            $appointments[] = $row;
        }
        return $appointments;
    }

    public function searchAppointments($term, $branch_id) {
        $term = "%{$term}%";
        $sql = "SELECT a.appointment_id, a.customer_id, c.full_name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                       GROUP_CONCAT(DISTINCT s.name SEPARATOR ', ') AS service_name,
                       SUM(s.price) AS service_price,
                       GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS package_name,
                       SUM(p.price) AS package_price,
                       GROUP_CONCAT(DISTINCT t.name SEPARATOR ', ') AS treatment_name,
                       SUM(t.price) AS treatment_price,
                       a.branch_id, a.appointment_time, a.quantity, a.status, a.note,
                       pay.payment_id, pay.amount, pay.payment_date, pay.payment_method, pay.status AS payment_status, pay.note AS payment_note
                FROM appointment a
                LEFT JOIN customer c ON a.customer_id = c.customer_id
                LEFT JOIN appointment_services asv ON a.appointment_id = asv.appointment_id
                LEFT JOIN service s ON asv.service_id = s.service_id
                LEFT JOIN appointment_packages ap ON a.appointment_id = ap.appointment_id
                LEFT JOIN service_package p ON ap.package_id = p.package_id
                LEFT JOIN appointment_treatment at ON a.appointment_id = at.appointment_id
                LEFT JOIN treatment t ON at.treatment_id = t.treatment_id
                LEFT JOIN payment pay ON a.appointment_id = pay.appointment_id
                WHERE (c.full_name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)";
        $params = [$term, $term, $term];
        $types = 'sss';

        if ($branch_id) {
            $sql .= " AND a.branch_id = ?";
            $params[] = $branch_id;
            $types .= 'i';
        }

        $sql .= " GROUP BY a.appointment_id";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $appointments = [];
        while ($row = $result->fetch_assoc()) {
            $appointments[] = $row;
        }
        return $appointments;
    }

    public function suggestEmployees($service_ids, $package_ids, $treatment_ids, $appointment_time, $branch_id) {
    
        $appointment_date = date('Y-m-d', strtotime($appointment_time));
        $appointment_time_only = date('H:i:s', strtotime($appointment_time));

        // Lấy service_id từ package_ids
        $all_service_ids = $service_ids;
        if (!empty($package_ids)) {
            $placeholders = implode(',', array_fill(0, count($package_ids), '?'));
            $sql = "SELECT DISTINCT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS label
                    FROM employee e
                    INNER JOIN employee_package ep ON e.employee_id = ep.employee_id
                    INNER JOIN service_package sp ON ep.package_id = sp.package_id
                    WHERE sp.package_id IN ($placeholders) AND e.branch_id = ?";
            
            $params = array_merge($package_ids, [$branch_id]);
            $types = str_repeat('i', count($package_ids)) . 'i';
            
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $response[] = $row;
            }
        }

        // Không xử lý treatment_ids vì liệu trình không cần gợi ý nhân viên
        $all_service_ids = array_unique($all_service_ids);

        // Gợi ý nhân viên
        $sql = "SELECT DISTINCT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS label
                FROM employee e
                JOIN employee_assignment ea ON e.employee_id = ea.employee_id
                JOIN service s ON ea.service_id = s.service_id
                JOIN shifts sh ON e.employee_id = sh.employee_id
                WHERE e.branch_id = ? 
                AND sh.date = ?
                AND ? BETWEEN sh.start_time AND sh.end_time
                AND e.employee_id NOT IN (
                    SELECT asv.employee_id
                    FROM appointment_services asv
                    JOIN appointment a ON asv.appointment_id = a.appointment_id
                    WHERE a.appointment_time = ?
                    UNION
                    SELECT ap.employee_id
                    FROM appointment_packages ap
                    JOIN appointment a ON ap.appointment_id = a.appointment_id
                    WHERE a.appointment_time = ?
                )";
        $params = [$branch_id, $appointment_date, $appointment_time_only, $appointment_time, $appointment_time];
        $types = 'issss';

        if (!empty($all_service_ids)) {
            $placeholders = implode(',', array_fill(0, count($all_service_ids), '?'));
            $sql .= " AND ea.service_id IN ($placeholders)
                    GROUP BY e.employee_id
                    HAVING COUNT(DISTINCT ea.service_id) = ?";
            $params = array_merge($params, $all_service_ids, [count($all_service_ids)]);
            $types .= str_repeat('i', count($all_service_ids)) . 'i';
        }

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn gợi ý nhân viên: " . $this->conn->error);
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
        error_log("Gợi ý nhân viên: branch_id=$branch_id, date=$appointment_date, time=$appointment_time_only, services=" . implode(',', $all_service_ids) . ", kết quả=" . count($employees));
        return $employees;
    }

    public function getActionHistory($appointment_id) {
        $sql = "SELECT action_time, action_type, user_id, action_details
                FROM action_history
                WHERE appointment_id = ?
                ORDER BY action_time DESC";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Lỗi chuẩn bị truy vấn: " . $this->conn->error);
        }
        $stmt->bind_param("i", $appointment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $history = [];
        while ($row = $result->fetch_assoc()) {
            $history[] = $row;
        }
        return $history;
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
    public function getAppointmentDetails($appointment_id) {
        $data = [];
        
        $sql = "SELECT a.*, c.customer_id, c.full_name AS customer_name, 
                   c.phone AS customer_phone, c.email AS customer_email
                FROM appointment a
                JOIN customer c ON a.customer_id = c.customer_id
                WHERE a.appointment_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $appointment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_assoc();
        
        if (!$data) {
            throw new Exception("Không tìm thấy lịch hẹn.");
        }

        // Lấy dịch vụ
        $sql_services = "SELECT asv.service_id, s.name AS service_name, 
                        asv.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name
                        FROM appointment_services asv
                        JOIN service s ON asv.service_id = s.service_id
                        LEFT JOIN employee e ON asv.employee_id = e.employee_id
                        WHERE asv.appointment_id = ?";
        $stmt_services = $this->conn->prepare($sql_services);
        $stmt_services->bind_param("i", $appointment_id);
        $stmt_services->execute();
        $result_services = $stmt_services->get_result();
        $data['services'] = $result_services->fetch_all(MYSQLI_ASSOC);
        
        // Lấy gói dịch vụ
        $sql_packages = "SELECT ap.package_id, p.name AS package_name, 
                        ap.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name
                        FROM appointment_packages ap
                        JOIN service_package p ON ap.package_id = p.package_id
                        LEFT JOIN employee e ON ap.employee_id = e.employee_id
                        WHERE ap.appointment_id = ?";
        $stmt_packages = $this->conn->prepare($sql_packages);
        $stmt_packages->bind_param("i", $appointment_id);
        $stmt_packages->execute();
        $result_packages = $stmt_packages->get_result();
        $data['packages'] = $result_packages->fetch_all(MYSQLI_ASSOC);
        
        // Lấy liệu trình
        $sql_treatments = "SELECT at.treatment_id, t.name AS treatment_name
                        FROM appointment_treatment at
                        JOIN treatment t ON at.treatment_id = t.treatment_id
                        WHERE at.appointment_id = ?";
        $stmt_treatments = $this->conn->prepare($sql_treatments);
        $stmt_treatments->bind_param("i", $appointment_id);
        $stmt_treatments->execute();
        $result_treatments = $stmt_treatments->get_result();
        $data['treatments'] = $result_treatments->fetch_all(MYSQLI_ASSOC);
        
        return $data;
    }
    public function addAppointment($appointment_time, $branch_id, $customer_id, $services, $packages, $treatments, $employee_ids, $quantity, $status, $note) {
    try {
        // Bắt đầu transaction
        $this->conn->begin_transaction();

        // Trích xuất ngày và giờ để kiểm tra ca làm việc
        $appointment_date = date('Y-m-d', strtotime($appointment_time));
        $appointment_time_only = date('H:i:s', strtotime($appointment_time));

        // Kiểm tra ca làm việc của nhân viên
        if (!empty($employee_ids)) {
            $employee_ids = array_unique($employee_ids);
            $placeholders = implode(',', array_fill(0, count($employee_ids), '?'));
            $sql_check_shifts = "SELECT employee_id FROM shifts 
                                 WHERE employee_id IN ($placeholders) 
                                 AND date = ? 
                                 AND ? BETWEEN start_time AND end_time";
            $stmt_check = $this->conn->prepare($sql_check_shifts);
            $params_check = array_merge($employee_ids, [$appointment_date, $appointment_time_only]);
            $stmt_check->bind_param(str_repeat('i', count($employee_ids)) . 'ss', ...$params_check);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();
            $valid_employees = [];
            while ($row = $result_check->fetch_assoc()) {
                $valid_employees[] = $row['employee_id'];
            }
            if (count($valid_employees) !== count($employee_ids)) {
                throw new Exception('Một số nhân viên không có ca làm việc vào thời gian này');
            }
        }

        // Thêm lịch hẹn vào bảng appointment
        $sql = "INSERT INTO appointment (appointment_time, branch_id, customer_id, quantity, status, note) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('siisss', $appointment_time, $branch_id, $customer_id, $quantity, $status, $note);
        $stmt->execute();
        $appointment_id = $this->conn->insert_id;

        // Thêm dịch vụ vào appointment_services
        foreach ($services as $index => $service) {
            if (!empty($service['service_id']) && !empty($service['employee_id'])) {
                $sql_service = "INSERT INTO appointment_services (appointment_id, service_id, employee_id) 
                                VALUES (?, ?, ?)";
                $stmt_service = $this->conn->prepare($sql_service);
                $stmt_service->bind_param('iii', $appointment_id, $service['service_id'], $service['employee_id']);
                $stmt_service->execute();
            }
        }

        // Thêm gói dịch vụ vào appointment_packages
        foreach ($packages as $index => $package) {
            if (!empty($package['package_id']) && !empty($package['employee_id'])) {
                $sql_package = "INSERT INTO appointment_packages (appointment_id, package_id, employee_id) 
                                VALUES (?, ?, ?)";
                $stmt_package = $this->conn->prepare($sql_package);
                $stmt_package->bind_param('iii', $appointment_id, $package['package_id'], $package['employee_id']);
                $stmt_package->execute();
            }
        }

        // Thêm liệu trình vào appointment_treatment
        foreach ($treatments as $index => $treatment) {
            if (!empty($treatment['treatment_id'])) {
                $sql_treatment = "INSERT INTO appointment_treatment (appointment_id, treatment_id) 
                                  VALUES (?, ?)";
                $stmt_treatment = $this->conn->prepare($sql_treatment);
                $stmt_treatment->bind_param('ii', $appointment_id, $treatment['treatment_id']);
                $stmt_treatment->execute();
            }
        }

        // Commit transaction
        $this->conn->commit();
        return $appointment_id;
    } catch (Exception $e) {
        $this->conn->rollback();
        error_log('Lỗi thêm lịch hẹn: ' . $e->getMessage());
        throw $e;
    }
}
}
?>
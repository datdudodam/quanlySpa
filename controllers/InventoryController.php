<?php
require_once __DIR__ . '/../config/config.php';

class InventoryController {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    public function handleRequest($data) {
        if (!isset($data['csrf_token']) || $data['csrf_token'] !== $_SESSION['csrf_token']) {
            return ['error' => 'CSRF token không hợp lệ.'];
        }

        if ($data['action'] === 'import_inventory') {
            return $this->handleImport($data);
        } elseif ($data['action'] === 'export_inventory') {
            return $this->handleExport($data);
        }

        return ['error' => 'Hành động không hợp lệ.'];
    }

    private function handleImport($data) {
        $user_id = $data['user_id'] ?? null;
        $import_by = $data['user_id'] ?? null;
        $import_date = $data['import_date'] ?? date('Y-m-d');
        $additional_fee = floatval($data['additional_fee'] ?? 0);
        $note = $data['note'] ?? '';
        $branch_id = (int)($data['branch_id'] ?? 0);
        $items = $data['items'] ?? [];

        if (!$user_id || !$branch_id || empty($items)) {
            return ['error' => 'Dữ liệu không hợp lệ. Vui lòng kiểm tra lại.'];
        }

        // Bắt đầu transaction
        $this->conn->begin_transaction();

        try {
            // Thêm bản ghi nhập kho
            $sql = "INSERT INTO imports (user_id, import_by, import_date, additional_fee, note, branch_id)
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                throw new Exception('Lỗi chuẩn bị câu lệnh: ' . $this->conn->error);
            }
            $stmt->bind_param('sssssi', $user_id, $import_by, $import_date, $additional_fee, $note, $branch_id);
            if (!$stmt->execute()) {
                throw new Exception('Lỗi khi nhập kho: ' . $stmt->error);
            }
            $import_id = $this->conn->insert_id;

            // Xử lý các mục vật tư
            foreach ($items as $item) {
                $item_id = isset($item['item_id']) ? (int)$item['item_id'] : null;
                $new_name = $item['new_name'] ?? null;
                $quantity = (int)($item['quantity'] ?? 0);
                $price = floatval($item['price'] ?? 0);
                $unit = $item['unit'] ?? '';
                $category = $item['category'] ?? 'material';

                if ($quantity <= 0) {
                    throw new Exception('Số lượng vật tư phải lớn hơn 0.');
                }

                if ($new_name && !$item_id) {
                    // Thêm vật tư mới
                    $sql = "INSERT INTO items (name, unit, price, branch_id, quantity, min_quantity, category)
                            VALUES (?, ?, ?, ?, ?, 0, ?)";
                    $stmt = $this->conn->prepare($sql);
                    $stmt->bind_param('ssdisi', $new_name, $unit, $price, $branch_id, $quantity, $category);
                    if (!$stmt->execute()) {
                        throw new Exception('Lỗi khi thêm vật tư mới: ' . $stmt->error);
                    }
                    $item_id = $this->conn->insert_id;
                } else {
                    // Cập nhật số lượng vật tư hiện có
                    $sql = "UPDATE items SET quantity = quantity + ? WHERE item_id = ? AND branch_id = ?";
                    $stmt = $this->conn->prepare($sql);
                    $stmt->bind_param('iii', $quantity, $item_id, $branch_id);
                    if (!$stmt->execute()) {
                        throw new Exception('Lỗi khi cập nhật vật tư: ' . $stmt->error);
                    }
                    if ($stmt->affected_rows === 0) {
                        throw new Exception('Không tìm thấy vật tư để cập nhật: item_id=' . $item_id . ', branch_id=' . $branch_id);
                    }
                }

                // Lưu lịch sử nhập kho
                $amount = $quantity * $price;
                $sql = "INSERT INTO inventory_history (item_id, quantity, action_type, price, amount, import_id, branch_id, user_id, created_at)
                        VALUES (?, ?, 'import', ?, ?, ?, ?, ?, NOW())";
                $stmt = $this->conn->prepare($sql);
                $stmt->bind_param('iiddsis', $item_id, $quantity, $price, $amount, $import_id, $branch_id, $user_id);
                if (!$stmt->execute()) {
                    throw new Exception('Lỗi khi lưu lịch sử nhập kho: ' . $stmt->error);
                }
            }

            $this->conn->commit();
            $stmt->close();
            return ['success' => true, 'message' => 'Nhập kho thành công!', 'import_id' => $import_id];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['error' => 'Lỗi khi nhập kho: ' . $e->getMessage()];
        }
    }

    private function handleExport($data) {
        $user_id = $data['user_id'] ?? null;
        $export_date = $data['export_date'] ?? date('Y-m-d');
        $export_purpose = $data['export_purpose'] ?? null;
        $service_id = $data['service_id'] ?? null;
        $target_branch_id = (int)($data['target_branch_id'] ?? 0);
        $note = $data['note'] ?? '';
        $branch_id = (int)($data['branch_id'] ?? 0);
        $items = $data['items'] ?? [];

        if (!$user_id || !$branch_id || !$export_purpose || empty($items)) {
            return ['error' => 'Dữ liệu không hợp lệ. Vui lòng kiểm tra lại.'];
        }

        if ($export_purpose === 'service' && !$service_id) {
            return ['error' => 'Vui lòng chọn dịch vụ khi xuất kho cho mục đích sử dụng dịch vụ.'];
        }

        if ($export_purpose === 'transfer' && !$target_branch_id) {
            return ['error' => 'Vui lòng chọn chi nhánh đích khi xuất kho để chuyển chi nhánh.'];
        }

        // Kiểm tra chi nhánh đích
        if ($export_purpose === 'transfer') {
            $sql = "SELECT branch_id FROM branch WHERE branch_id = ?";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                return ['error' => 'Lỗi chuẩn bị câu lệnh kiểm tra chi nhánh: ' . $this->conn->error];
            }
            $stmt->bind_param('i', $target_branch_id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows === 0) {
                return ['error' => 'Chi nhánh đích không tồn tại: branch_id=' . $target_branch_id];
            }
        }

        // Kiểm tra dịch vụ
        if ($export_purpose === 'service') {
            $sql = "SELECT service_id FROM service WHERE service_id = ?";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                return ['error' => 'Lỗi chuẩn bị câu lệnh kiểm tra dịch vụ: ' . $this->conn->error];
            }
            $stmt->bind_param('i', $service_id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows === 0) {
                return ['error' => 'Dịch vụ không tồn tại: service_id=' . $service_id];
            }
        }

        // Bắt đầu transaction
        $this->conn->begin_transaction();

        try {
            // Kiểm tra số lượng tồn kho
            foreach ($items as $item) {
                $item_id = (int)($item['item_id'] ?? 0);
                $quantity = (int)($item['quantity'] ?? 0);

                if ($quantity <= 0) {
                    throw new Exception('Số lượng vật tư phải lớn hơn 0.');
                }

                $sql = "SELECT quantity FROM items WHERE item_id = ? AND branch_id = ?";
                $stmt = $this->conn->prepare($sql);
                if (!$stmt) {
                    throw new Exception('Lỗi chuẩn bị câu lệnh kiểm tra tồn kho: ' . $this->conn->error);
                }
                $stmt->bind_param('ii', $item_id, $branch_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();

                if (!$row || $row['quantity'] < $quantity) {
                    throw new Exception('Số lượng tồn kho không đủ để xuất cho vật tư ID=' . $item_id);
                }
            }

            // Lưu lịch sử xuất kho
            $history_ids = [];
            foreach ($items as $item) {
                $item_id = (int)($item['item_id'] ?? 0);
                $quantity = (int)($item['quantity'] ?? 0);
                $price = floatval($item['price'] ?? 0);
                $amount = $quantity * $price;

                // Cập nhật số lượng trong bảng items
                $sql = "UPDATE items SET quantity = quantity - ? WHERE item_id = ? AND branch_id = ?";
                $stmt = $this->conn->prepare($sql);
                if (!$stmt) {
                    throw new Exception('Lỗi chuẩn bị câu lệnh cập nhật vật tư: ' . $this->conn->error);
                }
                $stmt->bind_param('iii', $quantity, $item_id, $branch_id);
                if (!$stmt->execute()) {
                    throw new Exception('Lỗi khi cập nhật số lượng vật tư: ' . $stmt->error);
                }
                if ($stmt->affected_rows === 0) {
                    throw new Exception('Không tìm thấy vật tư để cập nhật: item_id=' . $item_id . ', branch_id=' . $branch_id);
                }

                // Nếu chuyển chi nhánh, thêm số lượng vào chi nhánh đích
                if ($export_purpose === 'transfer') {
                    $sql = "INSERT INTO items (item_id, name, unit, price, branch_id, quantity, min_quantity, category)
                            SELECT item_id, name, unit, price, ?, ?, min_quantity, category
                            FROM items WHERE item_id = ? AND branch_id = ?
                            ON DUPLICATE KEY UPDATE quantity = quantity + ?";
                    $stmt = $this->conn->prepare($sql);
                    if (!$stmt) {
                        throw new Exception('Lỗi chuẩn bị câu lệnh chuyển chi nhánh: ' . $this->conn->error);
                    }
                    $stmt->bind_param('iiiii', $target_branch_id, $quantity, $item_id, $branch_id, $quantity);
                    if (!$stmt->execute()) {
                        throw new Exception('Lỗi khi chuyển vật tư sang chi nhánh đích: ' . $stmt->error);
                    }
                }

                // Lưu lịch sử xuất kho
                $sql = "INSERT INTO inventory_history (item_id, quantity, action_type, price, amount, branch_id, user_id, service_id, target_branch_id, note, created_at)
                        VALUES (?, ?, 'export', ?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $this->conn->prepare($sql);
                if (!$stmt) {
                    throw new Exception('Lỗi chuẩn bị câu lệnh lịch sử xuất kho: ' . $this->conn->error);
                }
                $null = null;
                $stmt->bind_param('iiddsisiss', $item_id, $quantity, $price, $amount, $branch_id, $user_id, 
                    $export_purpose === 'service' ? $service_id : $null, 
                    $export_purpose === 'transfer' ? $target_branch_id : $null, 
                    $note);
                if (!$stmt->execute()) {
                    throw new Exception('Lỗi khi lưu lịch sử xuất kho: ' . $stmt->error);
                }
                $history_ids[] = $this->conn->insert_id;
            }

            $this->conn->commit();
            $stmt->close();
            return ['success' => true, 'message' => 'Xuất kho thành công!', 'history_ids' => $history_ids];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['error' => 'Lỗi khi xuất kho: ' . $e->getMessage()];
        }
    }
}
?>
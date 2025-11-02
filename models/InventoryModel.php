<?php
class InventoryModel {
    private $conn;

    public function __construct($db) {
        if (!$db) {
            error_log("Kết nối cơ sở dữ liệu không hợp lệ trong InventoryModel.");
            throw new Exception("Kết nối cơ sở dữ liệu không hợp lệ.");
        }
        $this->conn = $db;
    }

    // Lấy danh sách vật tư/mỹ phẩm theo chi nhánh
    public function getInventoryItems($branch_id = null) {
        try {
            $sql = "SELECT i.item_id, i.name, i.category, i.quantity, i.min_quantity, i.unit, i.branch_id
                    FROM items i
                    WHERE (:branch_id IS NULL OR i.branch_id = :branch_id)";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':branch_id' => $branch_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Lỗi lấy danh sách vật tư: " . $e->getMessage());
            return [];
        }
    }

    // Tạo một đợt nhập kho mới
    public function createImport($user_id, $import_date, $additional_fee, $note, $branch_id) {
        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO imports (user_id, import_by, import_date, additional_fee, note, branch_id) 
                VALUES (:user_id, :import_by, :import_date, :additional_fee, :note, :branch_id)"
            );
            $stmt->execute([
                ':user_id' => $user_id,
                ':import_date' => $import_date,
                ':additional_fee' => $additional_fee,
                ':note' => $note,
                ':branch_id' => $branch_id
            ]);
            return $this->conn->lastInsertId();
        } catch (PDOException $e) {
            error_log("Lỗi tạo đợt nhập kho: " . $e->getMessage());
            return false;
        }
    }

    // Nhập kho
    public function importItem($item_id, $quantity, $amount, $import_id, $branch_id) {
        if (!$item_id || $quantity <= 0) {
            error_log("Tham số không hợp lệ: item_id=$item_id, quantity=$quantity");
            return false;
        }

        try {
            // Kiểm tra chi nhánh của vật tư
            $stmt = $this->conn->prepare("SELECT branch_id FROM items WHERE item_id = :item_id");
            $stmt->execute([':item_id' => $item_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                error_log("Không tìm thấy vật tư với item_id: $item_id");
                return false;
            }

            if ($row['branch_id'] && $branch_id && $row['branch_id'] != $branch_id) {
                error_log("Chi nhánh không khớp: item_branch_id=" . $row['branch_id'] . ", branch_id=$branch_id");
                return false;
            }

            // Cập nhật số lượng trong bảng items
            $stmt = $this->conn->prepare(
                "UPDATE items SET quantity = quantity + :quantity WHERE item_id = :item_id"
            );
            return $stmt->execute([
                ':item_id' => $item_id,
                ':quantity' => $quantity
            ]);
        } catch (PDOException $e) {
            error_log("Lỗi nhập kho: " . $e->getMessage());
            return false;
        }
    }

    // Xuất kho
    public function exportItem($item_id, $quantity, $appointment_id = null, $branch_id = null) {
        if (!$item_id || $quantity <= 0) {
            error_log("Tham số không hợp lệ: item_id=$item_id, quantity=$quantity");
            return false;
        }

        try {
            // Kiểm tra số lượng tồn kho và chi nhánh
            $stmt = $this->conn->prepare(
                "SELECT quantity, branch_id FROM items WHERE item_id = :item_id"
            );
            $stmt->execute([':item_id' => $item_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                error_log("Không tìm thấy vật tư với item_id: $item_id");
                return false;
            }

            $current_quantity = $row['quantity'];
            $item_branch_id = $row['branch_id'];

            if ($current_quantity < $quantity) {
                error_log("Không đủ tồn kho: current_quantity=$current_quantity, requested_quantity=$quantity");
                return false;
            }

            if ($branch_id && $item_branch_id && $item_branch_id != $branch_id) {
                error_log("Chi nhánh không khớp: item_branch_id=$item_branch_id, branch_id=$branch_id");
                return false;
            }

            // Cập nhật số lượng
            $stmt = $this->conn->prepare(
                "UPDATE items SET quantity = quantity - :quantity WHERE item_id = :item_id"
            );
            return $stmt->execute([
                ':item_id' => $item_id,
                ':quantity' => $quantity
            ]);
        } catch (PDOException $e) {
            error_log("Lỗi xuất kho: " . $e->getMessage());
            return false;
        }
    }

    // Lấy lịch sử nhập/xuất kho
    public function getInventoryHistory($branch_id = null) {
        try {
            $sql = "SELECT ih.history_id, ih.item_id, i.name AS item_name, i.unit, ih.action_type, ih.quantity, 
                           ih.amount, ih.import_id, im.import_date, im.user_id AS import_user, im.additional_fee, 
                           ih.appointment_id, ih.user_id, ih.note, ih.action_time, ih.branch_id
                    FROM inventory_history ih
                    LEFT JOIN items i ON ih.item_id = i.item_id
                    LEFT JOIN imports im ON ih.import_id = im.import_id
                    WHERE (:branch_id IS NULL OR ih.branch_id = :branch_id)
                    ORDER BY ih.action_time DESC";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':branch_id' => $branch_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Lỗi lấy lịch sử: " . $e->getMessage());
            return [];
        }
    }

    // Lấy chi tiết hóa đơn nhập kho
    public function getImportDetails($import_id) {
        if (!$import_id) {
            error_log("Import ID không hợp lệ: $import_id");
            return [];
        }

        try {
            $sql = "SELECT im.import_id, im.user_id, im.import_date, im.additional_fee, im.note, im.created_at,
                           ih.item_id, i.name AS item_name, i.unit, ih.quantity, ih.amount, im.branch_id
                    FROM imports im
                    LEFT JOIN inventory_history ih ON im.import_id = ih.import_id
                    LEFT JOIN items i ON ih.item_id = i.item_id
                    WHERE im.import_id = :import_id AND ih.action_type = 'import'";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':import_id' => $import_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Lỗi lấy chi tiết hóa đơn: " . $e->getMessage());
            return [];
        }
    }
}
?>
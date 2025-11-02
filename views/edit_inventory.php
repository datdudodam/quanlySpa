<?php
header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../vendor/autoload.php'; // Tải PHPSpreadsheet

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập
if (!isset($_SESSION['username']) || !isset($_SESSION['role'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn chưa đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login.php']);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/login.php");
        exit();
    }
}

// Kiểm tra vai trò hợp lệ
$valid_roles = ['admin', 'manager', 'storekeeper', 'receptionist'];
if (!in_array($_SESSION['role'], $valid_roles)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Vai trò không hợp lệ.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login.php']);
        exit();
    }
    header("Location: " . BASE_URL . "/views/login.php");
    exit();
}

// Kiểm tra chi nhánh
if (in_array($_SESSION['role'], ['manager', 'storekeeper', 'receptionist']) && !isset($_SESSION['branch_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Không tìm thấy chi nhánh cho tài khoản.', 'csrf_token' => $_SESSION['csrf_token'] ?? '']);
        exit();
    } else {
        error_log("Không có chi nhánh: " . $_SESSION['username']);
        header("Location: " . BASE_URL . "/views/error.php");
        exit();
    }
}

$user_id = $_SESSION['username'] ?? null;
$user_role = $_SESSION['role'];
$user_branch_id = (int)$_SESSION['branch_id'];

// Xử lý các hành động
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($user_role, ['admin', 'manager', 'storekeeper', 'receptionist'])) {
    $action = $_POST['action'];
    $branch_id = $user_branch_id;

    if ($isAjax) {
        header('Content-Type: application/json');
    }

    if (empty($branch_id)) {
        $error = 'Không tìm thấy chi nhánh.';
        if ($isAjax) {
            echo json_encode(['message' => '', 'error' => $error]);
            exit();
        }
    }

    // Thêm vật tư từ form
    if ($action === 'add_item' && in_array($user_role, ['admin', 'manager', 'receptionist'])) {
        $names = $_POST['name'] ?? [];
        $categories = $_POST['category'] ?? [];
        $min_quantities = $_POST['min_quantity'] ?? [];
        $units = $_POST['unit'] ?? [];
        $prices = $_POST['price'] ?? [];

        error_log("Add item: " . json_encode($_POST));

        $success_count = 0;
        $errors = [];

        for ($i = 0; $i < count($names); $i++) {
            $name = trim($names[$i] ?? '');
            $category = trim($categories[$i] ?? 'cosmetic');
            $min_quantity = (int)($min_quantities[$i] ?? 10);
            $unit = trim($units[$i] ?? '');
            $price = (float)($prices[$i] ?? 0.00);
            $quantity = 0;

            if (empty($name) || empty($unit) || $min_quantity < 0 || $price < 0) {
                $errors[] = "Vật phẩm " . ($i + 1) . ": Thông tin không hợp lệ.";
                continue;
            }

            try {
                $stmt = $conn->prepare("INSERT INTO items (name, category, quantity, min_quantity, unit, price, branch_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param("ssisdis", $name, $category, $quantity, $min_quantity, $unit, $price, $branch_id);
                $stmt->execute();
                $stmt->close();
                $success_count++;
            } catch (Exception $e) {
                $errors[] = "Vật phẩm " . ($i + 1) . ": Lỗi khi thêm - " . $e->getMessage();
                error_log($errors[count($errors) - 1]);
            }
        }

        if ($success_count > 0) {
            $message = "Thêm $success_count vật phẩm thành công.";
        }
        if (!empty($errors)) {
            $error = implode("<br>", $errors);
        }

        if ($isAjax) {
            echo json_encode(['message' => $message, 'error' => $error]);
            exit();
        }
    } elseif ($action === 'edit_item') {
        $item_id = (int)($_POST['item_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'cosmetic');
        $min_quantity = (int)($_POST['min_quantity'] ?? 10);
        $unit = trim($_POST['unit'] ?? '');
        $price = (float)($_POST['price'] ?? 0.00);

        error_log("Edit item: item_id=$item_id, name=$name, min_quantity=$min_quantity, unit=$unit, price=$price, branch_id=$branch_id");

        if ($item_id <= 0 || empty($name) || empty($unit) || $min_quantity < 0 || $price < 0) {
            $error = 'Thông tin vật tư không hợp lệ.';
            if ($isAjax) {
                echo json_encode(['message' => '', 'error' => $error]);
                exit();
            }
        } else {
            try {
                // Cập nhật vật tư, không kiểm tra trùng tên
                $stmt = $conn->prepare("UPDATE items SET name = ?, category = ?, min_quantity = ?, unit = ?, price = ?, branch_id = ? WHERE item_id = ?");
                $stmt->bind_param("ssdsiii", $name, $category, $min_quantity, $unit, $price, $branch_id, $item_id);
                $stmt->execute();
                $stmt->close();
                $message = 'Cập nhật vật tư thành công.';
                if ($isAjax) {
                    echo json_encode(['message' => $message, 'error' => '']);
                    exit();
                }
            } catch (Exception $e) {
                $error = 'Lỗi khi cập nhật vật tư: ' . $e->getMessage();
                error_log($error);
                if ($isAjax) {
                    echo json_encode(['message' => '', 'error' => $error]);
                    exit();
                }
            }
        }
    } elseif ($action === 'import_excel' && in_array($user_role, ['admin', 'manager', 'receptionist'])) {
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Vui lòng chọn file Excel hợp lệ.';
            if ($isAjax) {
                echo json_encode(['message' => '', 'error' => $error]);
                exit();
            }
        }

        $file = $_FILES['excel_file']['tmp_name'];
        try {
            \PhpOffice\PhpSpreadsheet\Shared\StringHelper::setDecimalSeparator('.');
            \PhpOffice\PhpSpreadsheet\Shared\StringHelper::setThousandsSeparator(',');
            $spreadsheet = IOFactory::load($file);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);
            $success_count = 0;
            $errors = [];
            $header = array_shift($rows); // Bỏ hàng tiêu đề

            $expected_headers = ['Tên vật tư', 'Loại vật tư', 'Số lượng', 'Đơn vị tính', 'Đơn giá', 'Mức tối thiểu'];
            if ($header !== null && array_intersect_key($header, array_flip(['A', 'B', 'C', 'D', 'E', 'F'])) !== $header) {
                $errors[] = "File Excel có định dạng không đúng. Các cột phải là: " . implode(', ', $expected_headers);
                if ($isAjax) {
                    echo json_encode(['message' => '', 'error' => implode("<br>", $errors)]);
                    exit();
                }
            }

            foreach ($rows as $row_num => $row) {
                $name = trim($row['A'] ?? '');
                $category = trim($row['B'] ?? 'cosmetic');
                $unit = trim($row['D'] ?? '');
                $price = (float)($row['E'] ?? 0.00);
                $min_quantity = (int)($row['F'] ?? 10);
                $quantity = 0;

                error_log("Import excel row " . ($row_num + 1) . ": name=$name, category=$category, unit=$unit, price=$price, min_quantity=$min_quantity, branch_id=$branch_id");

                if (empty($name) || empty($unit) || !in_array(strtolower($category), ['mỹ phẩm', 'vật tư']) || $min_quantity < 0 || $price < 0) {
                    $errors[] = "Hàng " . ($row_num + 1) . ": Dữ liệu không hợp lệ.";
                    continue;
                }

                $category = (strtolower($category) === 'mỹ phẩm') ? 'cosmetic' : 'material';

                try {
                    $stmt = $conn->prepare("INSERT INTO items (name, category, quantity, min_quantity, unit, price, branch_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                    $stmt->bind_param("ssisdis", $name, $category, $quantity, $min_quantity, $unit, $price, $branch_id);
                    $stmt->execute();
                    $stmt->close();
                    $success_count++;
                } catch (Exception $e) {
                    $errors[] = "Hàng " . ($row_num + 1) . ": Lỗi khi thêm - " . $e->getMessage();
                    error_log($errors[count($errors) - 1]);
                }
            }

            if ($success_count > 0) {
                $message = "Thêm $success_count vật phẩm thành công.";
            }
            if (!empty($errors)) {
                $error = implode("<br>", $errors);
            }

            if ($isAjax) {
                echo json_encode(['message' => $message, 'error' => $error]);
                exit();
            }
        } catch (Exception $e) {
            $error = 'Lỗi khi đọc file Excel: ' . $e->getMessage();
            if ($isAjax) {
                echo json_encode(['message' => '', 'error' => $error]);
                exit();
            }
        }
    }
}

// Xử lý xuất Excel qua AJAX
if ($isAjax && isset($_POST['action']) && $_POST['action'] === 'export_excel' && in_array($user_role, ['admin', 'manager'])) {
    error_log("Export excel: filename=" . ($_POST['filename'] ?? 'DanhSachVatTu') . ", branch_id=" . ($_POST['branch_id'] ?? $user_branch_id));

    $filename = trim($_POST['filename'] ?? 'DanhSachVatTu') . '.xlsx';
    $branch_id = isset($_POST['branch_id']) ? (int)$_POST['branch_id'] : $user_branch_id;

    $query = "SELECT name, category, quantity, unit, price, min_quantity FROM items";
    $params = [];
    $types = '';

    if ($user_role === 'manager' && $user_branch_id) {
        $query .= " WHERE branch_id = ?";
        $params[] = $user_branch_id;
        $types .= 'i';
    } elseif ($user_role === 'admin' && $branch_id) {
        $query .= " WHERE branch_id = ?";
        $params[] = $branch_id;
        $types .= 'i';
    }

    $stmt = $conn->prepare($query);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'Tên vật tư')
          ->setCellValue('B1', 'Loại vật tư')
          ->setCellValue('C1', 'Số lượng')
          ->setCellValue('D1', 'Đơn vị tính')
          ->setCellValue('E1', 'Đơn giá')
          ->setCellValue('F1', 'Mức tối thiểu');

    $row_num = 2;
    while ($row = $result->fetch_assoc()) {
        $sheet->setCellValue("A$row_num", $row['name'])
              ->setCellValue("B$row_num", $row['category'] === 'cosmetic' ? 'Mỹ phẩm' : 'Vật tư')
              ->setCellValue("C$row_num", $row['quantity'])
              ->setCellValue("D$row_num", $row['unit'])
              ->setCellValue("E$row_num", $row['price'])
              ->setCellValue("F$row_num", $row['min_quantity']);
        $row_num++;
    }

    $stmt->close();

    ob_start();
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    $file_content = ob_get_clean();

    header('Content-Type: application/json');
    echo json_encode([
        'message' => 'Xuất Excel thành công.',
        'filename' => $filename,
        'content' => base64_encode($file_content)
    ]);
    exit();
}

// Xử lý xóa vật tư
if ($isAjax && isset($_GET['action']) && $_GET['action'] === 'delete_item' && in_array($user_role, ['admin', 'manager'])) {
    $item_id = (int)($_GET['item_id'] ?? 0);
    error_log("Delete item: item_id=$item_id");

    if ($item_id <= 0) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'ID vật tư không hợp lệ.']);
        exit();
    }

    try {
        $stmt = $conn->prepare("DELETE FROM items WHERE item_id = ?");
        $stmt->bind_param("i", $item_id);
        $stmt->execute();
        $stmt->close();
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Xóa vật tư thành công.', 'error' => '']);
        exit();
    } catch (Exception $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Lỗi khi xóa vật tư: ' . $e->getMessage()]);
        exit();
    }
}

// Lấy danh sách chi nhánh
$branches = [];
if ($result = $conn->query("SELECT branch_id, name FROM branch")) {
    while ($row = $result->fetch_assoc()) {
        $branches[$row['branch_id']] = ['name' => $row['name']];
    }
    $result->free();
} else {
    error_log("Lỗi truy vấn chi nhánh: " . $conn->error);
}

// Lấy danh sách vật tư theo chi nhánh
$selected_branch_id = ($user_role === 'admin' && isset($_GET['branch_id'])) ? (int)$_GET['branch_id'] : $user_branch_id;
$items = [];
$query = "SELECT item_id, name, category, quantity, min_quantity, unit, price, branch_id FROM items";
$params = [];
$types = '';

if (in_array($user_role, ['manager', 'storekeeper', 'receptionist']) && $user_branch_id) {
    $query .= " WHERE branch_id = ?";
    $params[] = $user_branch_id;
    $types .= 'i';
} elseif ($user_role === 'admin' && $selected_branch_id) {
    $query .= " WHERE branch_id = ?";
    $params[] = $selected_branch_id;
    $types .= 'i';
}

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $items[] = $row;
}
$stmt->close();

// Lấy danh sách vật tư có trạng thái "Thấp" và đếm thông báo
$notification_count = 0;
$low_stock_items = array_filter($items, function($item) use (&$notification_count) {
    if ($item['quantity'] <= $item['min_quantity']) {
        $notification_count += 1;
        return true;
    }
    return false;
});

// Sắp xếp vật tư thấp: ưu tiên quantity = 0, sau đó theo chênh lệch quantity - min_quantity
usort($low_stock_items, function($a, $b) {
    if ($a['quantity'] == 0 && $b['quantity'] != 0) return -1;
    if ($b['quantity'] == 0 && $a['quantity'] != 0) return 1;
    return ($a['quantity'] - $a['min_quantity']) - ($b['quantity'] - $b['min_quantity']);
});

// Đánh dấu vật tư ưu tiên (đầu danh sách)
if (!empty($low_stock_items)) {
    $low_stock_items[0]['is_priority'] = true;
}

error_log("Notification count: $notification_count, Low stock items: " . json_encode($low_stock_items));

$csrf_token = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $csrf_token;

$title = 'Quản lý vật tư';
ob_start();
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<style>
    .container { max-width: 1400px; }
    .card { border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
    .card-header { background-color: #007bff; color: white; font-weight: bold; border-radius: 10px 10px 0 0; }
    .form-group { margin-bottom: 1rem; }
    .form-label { font-weight: 600; color: #333; margin-bottom: 0.3rem; font-size: 0.85rem; }
    .table { margin-top: 20px; border-radius: 8px; overflow: hidden; }
    .table th { background-color: #f1f3f5; color: #333; font-weight: 600; position: sticky; top: 0; z-index: 1; }
    .table td { vertical-align: middle; }
    .low-stock { color: #dc3545; font-weight: bold; }
    .btn-primary { background-color: #007bff; border: none; }
    .btn-primary:hover { background-color: #0056b3; }
    .btn-danger { background-color: #dc3545; border: none; }
    .btn-danger:hover { background-color: #c82333; }
    .btn-secondary { background-color: #6c757d; border: none; }
    .btn-secondary:hover { background-color: #5a6268; }
    .btn-success { background-color: #28a745; border: none; }
    .btn-success:hover { background-color: #218838; }
    .btn-info { background-color: #17a2b8; border: none; }
    .btn-info:hover { background-color: #138496; }
    .form-container { display: none; }
    .form-container.active { display: block; }
    .item-row { border-bottom: 1px solid #dee2e6; padding: 10px 0; }
    .item-row:last-child { border-bottom: none; }
    .form-control, .form-select { font-size: 0.9rem; }
    .notification-dropdown { 
        min-width: 300px; 
        max-height: 400px; 
        overflow-y: auto; 
        background-color: #fff;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    .notification-item { 
        padding: 12px 16px; 
        border-bottom: 1px solid #dee2e6; 
        display: flex; 
        justify-content: space-between; 
        align-items: center;
    }
    .notification-item:last-child { border-bottom: none; }
    .no-notifications { 
        padding: 12px 16px; 
        color: #888; 
        text-align: center;
        font-style: italic;
    }
    .priority-item { 
        background-color: #fff3cd; 
        font-weight: bold; 
    }
    .priority-icon { 
        margin-right: 8px; 
        color: #ffc107; 
    }
    .notification-header {
        padding: 12px 16px;
        background-color: #f8f9fa;
        font-weight: bold;
        border-bottom: 1px solid #dee2e6;
    }
    .notification-footer {
        padding: 8px 16px;
        background-color: #f8f9fa;
        border-top: 1px solid #dee2e6;
        text-align: center;
    }
    .btn-import {
        background-color: #28a745;
        border: none;
        padding: 6px 12px;
        font-size: 0.9rem;
    }
    .btn-import:hover {
        background-color: #218838;
    }
</style>

<script>
const csrfToken = '<?php echo htmlspecialchars($csrf_token); ?>';
const userRole = '<?php echo htmlspecialchars($user_role); ?>';
const notificationCount = <?php echo $notification_count; ?>;
const lowStockItems = <?php echo json_encode(array_map(function($item) {
    return [
        'name' => $item['name'],
        'is_priority' => isset($item['is_priority']) && $item['is_priority']
    ];
}, $low_stock_items)); ?>;

$(document).ready(function() {
    console.log('Document ready, CSRF token:', csrfToken, 'Notification count:', notificationCount, 'Low stock items:', lowStockItems);

    const addFormContainer = $('#add-form-container');
    const addBtn = $('#add-btn');
    const branchFilter = $('#branch-filter');
    const inventoryTable = $('#inventory-body');
    const editModal = new bootstrap.Modal(document.getElementById('editModal'));
    const itemsContainer = $('#items-container');
    const exportExcelBtn = $('#export-excel-btn');
    const importExcelForm = $('#import-excel-form');
    const notificationBell = $('#notification-bell');

    // Kiểm tra inventoryTable tồn tại
    if (!inventoryTable.length) {
        console.error('Inventory table not found');
    }

    // Kiểm tra notificationBell tồn tại
    if (!notificationBell.length) {
        console.error('Notification bell not found');
    }

    // Toggle form thêm vật tư
    if (addBtn.length && ['admin', 'manager', 'receptionist'].includes(userRole)) {
        addBtn.on('click', function() {
            console.log('Add button clicked');
            addFormContainer.toggleClass('active');
            if (addFormContainer.hasClass('active')) {
                resetAddForm();
            }
        });
    }

    // Thêm hàng vật phẩm mới
    $('#add-item-btn').on('click', function() {
        console.log('Add item button clicked');
        const row = $(`
            <div class="item-row row mb-3">
                <div class="col-md-3 form-group">
                    <label class="form-label">Tên vật tư:</label>
                    <input type="text" class="form-control" name="name[]" placeholder="VD: Kem dưỡng da" required>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Loại:</label>
                    <select class="form-control" name="category[]" required>
                        <option value="cosmetic">Mỹ phẩm</option>
                        <option value="material">Vật tư</option>
                    </select>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Mức tối thiểu:</label>
                    <input type="number" class="form-control" name="min_quantity[]" min="0" value="10" required>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Đơn vị tính:</label>
                    <input type="text" class="form-control" name="unit[]" placeholder="Chai, hộp..." required>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Giá (VND):</label>
                    <input type="number" class="form-control" name="price[]" min="0" step="0.01" value="0.00" required>
                </div>
                <div class="col-md-1 form-group d-flex align-items-end">
                    <button type="button" class="btn btn-danger btn-sm remove-item-btn"><i class="fas fa-trash"></i></button>
                </div>
            </div>
        `);
        itemsContainer.append(row);
    });

    // Xóa hàng vật phẩm
    itemsContainer.on('click', '.remove-item-btn', function() {
        console.log('Remove item button clicked');
        const row = $(this).closest('.item-row');
        if (itemsContainer.find('.item-row').length > 1) {
            row.remove();
        } else {
            alert('Phải có ít nhất một vật phẩm.');
        }
    });

    // Reset form thêm vật tư
    function resetAddForm() {
        console.log('Resetting add form');
        itemsContainer.empty();
        const row = $(`
            <div class="item-row row mb-3">
                <div class="col-md-3 form-group">
                    <label class="form-label">Tên vật tư:</label>
                    <input type="text" class="form-control" name="name[]" placeholder="VD: Kem dưỡng da" required>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Loại:</label>
                    <select class="form-control" name="category[]" required>
                        <option value="cosmetic">Mỹ phẩm</option>
                        <option value="material">Vật tư</option>
                    </select>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Mức tối thiểu:</label>
                    <input type="number" class="form-control" name="min_quantity[]" min="0" value="10" required>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Đơn vị tính:</label>
                    <input type="text" class="form-control" name="unit[]" placeholder="Chai, hộp..." required>
                </div>
                <div class="col-md-2 form-group">
                    <label class="form-label">Giá (VND):</label>
                    <input type="number" class="form-control" name="price[]" min="0" step="0.01" value="0.00" required>
                </div>
                <div class="col-md-1 form-group d-flex align-items-end">
                    <button type="button" class="btn btn-danger btn-sm remove-item-btn"><i class="fas fa-trash"></i></button>
                </div>
            </div>
        `);
        itemsContainer.append(row);
    }

    // Gửi form thêm vật tư
    $('#add-form').on('submit', function(e) {
        e.preventDefault();
        console.log('Add form submitted');
        const formData = new FormData(this);
        formData.append('csrf_token', csrfToken);
        formData.append('action', 'add_item');

        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(function(data) {
            console.log('Add form response:', data);
            if (data.message) {
                alert(data.message);
                if (!data.error) {
                    window.location.reload();
                }
            }
            if (data.error) {
                alert(data.error);
            }
        }).fail(function(jqXHR, textStatus, errorThrown) {
            console.error('Add form AJAX error:', textStatus, errorThrown);
            alert('Lỗi khi thêm vật tư: ' + textStatus);
        });
    });

    // Gửi form nhập Excel
    $('#import-excel-form').on('submit', function(e) {
        e.preventDefault();
        console.log('Import excel form submitted');
        const formData = new FormData(this);
        formData.append('csrf_token', csrfToken);
        formData.append('action', 'import_excel');

        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(function(data) {
            console.log('Import excel response:', data);
            if (data.message) {
                alert(data.message);
                if (!data.error) {
                    window.location.reload();
                }
            }
            if (data.error) {
                alert(data.error);
            }
        }).fail(function(jqXHR, textStatus, errorThrown) {
            console.error('Import excel AJAX error:', textStatus, errorThrown);
            alert('Lỗi khi nhập Excel: ' + textStatus);
        });
    });

    // Xuất Excel
    exportExcelBtn.on('click', function() {
        console.log('Export excel button clicked');
        const filename = prompt('Nhập tên file Excel (không cần .xlsx):', 'DanhSachVatTu');
        if (!filename) return;

        const branchId = branchFilter.length ? branchFilter.val() : '<?php echo htmlspecialchars($user_branch_id); ?>';
        const formData = new FormData();
        formData.append('csrf_token', csrfToken);
        formData.append('action', 'export_excel');
        formData.append('filename', filename);
        if (branchId) formData.append('branch_id', branchId);

        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(function(data) {
            console.log('Export excel response:', data);
            if (data.message && data.content) {
                const byteCharacters = atob(data.content);
                const byteNumbers = new Array(byteCharacters.length);
                for (let i = 0; i < byteCharacters.length; i++) {
                    byteNumbers[i] = byteCharacters.charCodeAt(i);
                }
                const byteArray = new Uint8Array(byteNumbers);
                const blob = new Blob([byteArray], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = data.filename;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                window.URL.revokeObjectURL(url);
                alert(data.message);
            }
            if (data.error) {
                alert(data.error);
            }
        }).fail(function(jqXHR, textStatus, errorThrown) {
            console.error('Export excel AJAX error:', textStatus, errorThrown);
            alert('Lỗi khi xuất Excel: ' + textStatus);
        });
    });

    // Xử lý nút Sửa
    inventoryTable.on('click', '.edit-btn', function() {
        console.log('Edit button clicked');
        if (['admin', 'manager', 'storekeeper'].includes(userRole)) {
            try {
                const item = JSON.parse($(this).attr('data-item'));
                console.log('Item data:', item);
                $('#edit-item-id').val(item.item_id);
                $('#edit-name').val(item.name);
                $('#edit-category').val(item.category);
                $('#edit-quantity').val(item.quantity);
                $('#edit-min-quantity').val(item.min_quantity);
                $('#edit-unit').val(item.unit);
                $('#edit-price').val(parseFloat(item.price).toFixed(2));
                $('#edit-branch-id').val(item.branch_id || '');
                if (userRole !== 'admin') {
                    $('#edit-branch-id').prop('disabled', true);
                }
                console.log('Opening edit modal');
                editModal.show();
            } catch (e) {
                console.error('Error parsing item data:', e);
                alert('Lỗi khi tải dữ liệu vật tư: ' + e.message);
            }
        }
    });

    // Xử lý nút Xóa
    inventoryTable.on('click', '.delete-btn', function() {
        console.log('Delete button clicked');
        if (['admin', 'manager'].includes(userRole)) {
            const itemId = $(this).data('item-id');
            if (confirm('Bạn có chắc chắn muốn xóa vật tư này?')) {
                $.ajax({
                    url: `?action=delete_item&item_id=${itemId}`,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).done(function(data) {
                    console.log('Delete response:', data);
                    if (data.message) {
                        alert(data.message);
                        window.location.reload();
                    }
                    if (data.error) {
                        alert(data.error);
                    }
                }).fail(function(jqXHR, textStatus, errorThrown) {
                    console.error('Delete AJAX error:', textStatus, errorThrown);
                    alert('Lỗi khi xóa vật tư: ' + textStatus);
                });
            }
        }
    });

    // Gửi form chỉnh sửa vật tư
    $('#edit-form').on('submit', function(e) {
        e.preventDefault();
        console.log('Edit form submitted');
        const formData = new FormData(this);
        formData.append('csrf_token', csrfToken);
        formData.append('action', 'edit_item');

        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).done(function(data) {
            console.log('Edit form response:', data);
            if (data.message) {
                alert(data.message);
                window.location.reload();
            }
            if (data.error) {
                alert(data.error);
            }
        }).fail(function(jqXHR, textStatus, errorThrown) {
            console.error('Edit form AJAX error:', textStatus, errorThrown);
            alert('Lỗi khi chỉnh sửa vật tư: ' + textStatus);
        });
    });

    // Xử lý chuông thông báo
    if (notificationBell.length) {
        notificationBell.on('click', function() {
            console.log('Notification bell clicked');
            // Fallback để mở dropdown nếu Bootstrap không hoạt động
            const dropdownMenu = $(this).next('.dropdown-menu');
            if (dropdownMenu.length) {
                dropdownMenu.toggleClass('show');
            }
        });
        const notificationBadge = $('#notification-badge');
        if (notificationBadge.length) {
            notificationBadge.text(notificationCount);
            if (notificationCount === 0) {
                notificationBadge.hide();
            }
        }
    }

    // Xử lý nút nhập kho trong dropdown
    $('.btn-import').on('click', function() {
        console.log('Import button clicked');
        window.location.href = '<?php echo BASE_URL; ?>/views/inventory_management.php';
    });
});
</script>

<div class="container mt-4 bg-light p-4">
    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (in_array($user_role, ['admin', 'manager', 'receptionist'])): ?>
        <div class="mb-3 d-flex gap-2 flex-wrap justify-content-between align-items-center">
            <div class="d-flex gap-2 flex-wrap">
                <button class="btn btn-primary" id="add-btn"><i class="fas fa-plus me-1"></i> Thêm Vật Tư</button>
                <?php if (in_array($user_role, ['admin', 'manager'])): ?>
                    <button class="btn btn-success" id="export-excel-btn"><i class="fas fa-file-export me-1"></i> Xuất Excel</button>
                <?php endif; ?>
            </div>
            <div class="dropdown">
                <button class="btn btn-info position-relative dropdown-toggle" id="notification-bell" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="fas fa-bell"></i>
                    <span id="notification-badge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"></span>
                </button>
                <ul class="dropdown-menu notification-dropdown" aria-labelledby="notification-bell">
                    <li class="notification-header">Vật tư cần nhập thêm (<?php echo $notification_count; ?>)</li>
                    <?php if (empty($low_stock_items)): ?>
                        <li class="no-notifications">Không có vật tư nào cần nhập thêm.</li>
                    <?php else: ?>
                        <?php foreach ($low_stock_items as $item): ?>
                            <li class="notification-item <?= isset($item['is_priority']) && $item['is_priority'] ? 'priority-item' : ''; ?>">
                                <span>
                                    <?php if (isset($item['is_priority']) && $item['is_priority']): ?>
                                        <i class="fas fa-star priority-icon"></i>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($item['name']); ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <li class="notification-footer">
                        <button type="button" class="btn btn-import"><i class="fas fa-box-open me-1"></i> Nhập Kho</button>
                    </li>
                </ul>
            </div>
        </div>

        <div id="add-form-container" class="form-container card mb-4">
            <div class="card-header">Thêm Vật Tư</div>
            <div class="card-body">
                <!-- Form nhập thủ công -->
                <h5 class="mb-3">Thêm Vật Tư</h5>
                <form id="add-form" class="mb-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="branch_id" value="<?= htmlspecialchars($user_branch_id); ?>">
                    <div id="items-container">
                        <div class="item-row row mb-3">
                            <div class="col-md-3 form-group">
                                <label class="form-label">Tên vật tư:</label>
                                <input type="text" class="form-control" name="name[]" placeholder="VD: Kem dưỡng da" required>
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="form-label">Loại:</label>
                                <select class="form-control" name="category[]" required>
                                    <option value="cosmetic">Mỹ phẩm</option>
                                    <option value="material">Vật tư</option>
                                </select>
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="form-label">Mức tối thiểu:</label>
                                <input type="number" class="form-control" name="min_quantity[]" min="0" value="10" required>
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="form-label">Đơn vị tính:</label>
                                <input type="text" class="form-control" name="unit[]" placeholder="Chai, hộp..." required>
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="form-label">Giá (VND):</label>
                                <input type="number" class="form-control" name="price[]" min="0" step="0.01" value="0.00" required>
                            </div>
                            <div class="col-md-1 form-group d-flex align-items-end">
                                <button type="button" class="btn btn-danger btn-sm remove-item-btn"><i class="fas fa-trash"></i></button>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <button type="button" class="btn btn-secondary" id="add-item-btn"><i class="fas fa-plus me-1"></i> Thêm Vật Phẩm</button>
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Lưu</button>
                    </div>
                </form>

                <!-- Form nhập Excel -->
                <h5 class="mb-3">Nhập Excel</h5>
                <form id="import-excel-form" enctype="multipart-form-data">
                    <div class="mb-3">
                        <label for="excel-file" class="form-label">Chọn file Excel:</label>
                        <input type="file" class="form-control" id="excel-file" name="excel_file" accept=".xlsx" required>
                        <small class="form-text text-muted">File phải có định dạng: Tên vật tư, Loại vật tư (Mỹ phẩm/Vật tư), Số lượng (bỏ qua), Đơn vị tính, Đơn giá, Mức tối thiểu.</small>
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-success"><i class="fas fa-file-import me-1"></i> Nhập Excel</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header">
            <h2><i class="fas fa-warehouse me-2"></i>Chỉnh sửa Kho</h2>
        </div>
        <div class="card-body">
            <div class="row mb-3">
                <?php if ($user_role === 'admin'): ?>
                    <div class="col-md-4">
                        <label for="branch-filter" class="form-label">Chi nhánh:</label>
                        <select class="form-select" id="branch-filter" name="branch_id">
                            <option value="">Tất cả</option>
                            <?php foreach ($branches as $id => $data): ?>
                                <option value="<?= htmlspecialchars($id); ?>" <?= $selected_branch_id == $id ? 'selected' : ''; ?>
                                    <?= htmlspecialchars($data['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Tên</th>
                            <th>Loại</th>
                            <th>Số lượng</th>
                            <th>Đơn vị</th>
                            <th>Giá (VND)</th>
                            <th>Mức tối thiểu</th>
                            <th>Chi nhánh</th>
                            <th>Trạng thái</th>
                            <th>Hành động</th>
                        </tr>
                    </thead>
                    <tbody id="inventory-body">
                        <?php if (!empty($items)): ?>
                            <?php foreach ($items as $item): ?>
                                <tr>
                                    <td><?= htmlspecialchars($item['item_id']); ?></td>
                                    <td><?= htmlspecialchars($item['name']); ?></td>
                                    <td><?= htmlspecialchars($item['category'] === 'cosmetic' ? 'Mỹ phẩm' : 'Vật tư'); ?></td>
                                    <td><?= htmlspecialchars($item['quantity']); ?></td>
                                    <td><?= htmlspecialchars($item['unit']); ?></td>
                                    <td><?= number_format($item['price'], 2); ?></td>
                                    <td><?= htmlspecialchars($item['min_quantity']); ?></td>
                                    <td><?= htmlspecialchars($branches[$item['branch_id']]['name'] ?? 'Tất cả'); ?></td>
                                    <td><?= $item['quantity'] <= $item['min_quantity'] ? '<span class="low-stock">Thấp</span>' : 'Bình thường'; ?></td>
                                    <td>
                                        <?php if (in_array($user_role, ['admin', 'manager', 'storekeeper'])): ?>
                                            <button class="btn btn-primary btn-sm edit-btn" data-item='<?= htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>'><i class="fas fa-edit me-1"></i> Sửa</button>
                                        <?php endif; ?>
                                        <?php if (in_array($user_role, ['admin', 'manager'])): ?>
                                            <button class="btn btn-danger btn-sm delete-btn" data-item-id="<?= htmlspecialchars($item['item_id']); ?>"><i class="fas fa-trash me-1"></i> Xóa</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="10" class="text-center">Không có dữ liệu</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal chỉnh sửa vật tư -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editModalLabel">Chỉnh sửa Vật Tư</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="edit-form">
                        <input type="hidden" id="edit-item-id" name="item_id">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                        <div class="mb-3">
                            <label class="form-label">Tên vật tư:</label>
                            <input type="text" class="form-control" id="edit-name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Loại:</label>
                            <select class="form-control" id="edit-category" name="category" required>
                                <option value="cosmetic">Mỹ phẩm</option>
                                <option value="material">Vật tư</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Chi nhánh:</label>
                            <?php if ($user_role === 'admin'): ?>
                                <select class="form-control" id="edit-branch-id" name="branch_id" required>
                                    <option value="">Chọn chi nhánh</option>
                                    <?php foreach ($branches as $id => $data): ?>
                                        <option value="<?= htmlspecialchars($id); ?>">
                                            <?= htmlspecialchars($data['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="hidden" id="edit-branch-id" name="branch_id" value="<?= htmlspecialchars($user_branch_id); ?>">
                                <input type="text" class="form-control" value="<?= htmlspecialchars($branches[$user_branch_id]['name'] ?? 'N/A'); ?>" readonly>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Số lượng:</label>
                            <input type="number" class="form-control" id="edit-quantity" name="quantity" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Mức tối thiểu:</label>
                            <input type="number" class="form-control" id="edit-min-quantity" name="min_quantity" min="0" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Đơn vị tính:</label>
                            <input type="text" class="form-control" id="edit-unit" name="unit" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Giá (VND):</label>
                            <input type="number" class="form-control" id="edit-price" name="price" min="0" step="0.01" required>
                        </div>
                        <div class="text-end">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Lưu</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
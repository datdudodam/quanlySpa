<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/InventoryController.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập
if (!isset($_SESSION['username']) || !isset($_SESSION['role'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit();
    }
}

// Kiểm tra vai trò hợp lệ
$valid_roles = ['admin', 'manager', 'storekeeper', 'receptionist'];
if (!in_array($_SESSION['role'], $valid_roles)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Vai trò không hợp lệ.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit();
    } else {
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit();
    }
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
$user_branch_id = $_SESSION['branch_id'] ?? null;

// Khởi tạo InventoryController
$inventoryController = new InventoryController($conn);

// Xử lý yêu cầu AJAX để lấy chi tiết xuất/nhập kho
if ($isAjax && isset($_GET['action']) && $_GET['action'] === 'get_history') {
    $item_id = (int)($_GET['item_id'] ?? 0);
    $history = [];

    if ($item_id > 0) {
        $query = "SELECT ih.history_id, ih.item_id, ih.quantity, ih.action_type, ih.price, ih.amount, ih.created_at, ih.import_id, 
                         ih.branch_id, b.name AS branch_name, b.address, b.phone, b.email, i.import_date, i.note, i.user_id, i.additional_fee
                  FROM inventory_history ih
                  LEFT JOIN imports i ON ih.import_id = i.import_id
                  LEFT JOIN branch b ON ih.branch_id = b.branch_id
                  WHERE ih.item_id = ?";
        if (in_array($user_role, ['manager', 'storekeeper', 'receptionist'])) {
            $query .= " AND ih.branch_id = ?";
        }
        $query .= " ORDER BY ih.created_at DESC";
        
        $stmt = $conn->prepare($query);
        if ($stmt) {
            if (in_array($user_role, ['manager', 'storekeeper', 'receptionist'])) {
                $stmt->bind_param("ii", $item_id, $user_branch_id);
            } else {
                $stmt->bind_param("i", $item_id);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $history[] = $row;
            }
            $stmt->close();
        } else {
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Lỗi truy vấn: ' . $conn->error]);
            exit();
        }
    }

    header('Content-Type: application/json');
    echo json_encode(['history' => $history]);
    exit();
}

// Xử lý nhập kho
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_inventory' && in_array($user_role, ['admin', 'manager', 'storekeeper'])) {
    $response = $inventoryController->handleRequest($_POST);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit();
    } else {
        $message = $response['message'] ?? '';
        $error = $response['error'] ?? '';
    }
}

// Xử lý xuất kho
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'export_inventory' && in_array($user_role, ['admin', 'manager', 'storekeeper'])) {
    $response = $inventoryController->handleRequest($_POST);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit();
    } else {
        $message = $response['message'] ?? '';
        $error = $response['error'] ?? '';
    }
}

// Lấy danh sách chi nhánh
$branches = [];
if ($result = $conn->query("SELECT branch_id, name, address, phone, email FROM branch")) {
    while ($row = $result->fetch_assoc()) {
        $branches[$row['branch_id']] = [
            'name' => $row['name'],
            'address' => $row['address'] ?? 'Chưa cung cấp địa chỉ',
            'phone' => $row['phone'] ?? 'Chưa cung cấp số điện thoại',
            'email' => $row['email'] ?? 'Chưa cung cấp email'
        ];
    }
    $result->free();
} else {
    error_log("Lỗi truy vấn danh sách chi nhánh: " . $conn->error);
}

// Lấy danh sách dịch vụ
$services = [];
if ($result = $conn->query("SELECT service_id, name FROM service")) {
    while ($row = $result->fetch_assoc()) {
        $services[$row['service_id']] = $row['name'];
    }
    $result->free();
} else {
    error_log("Lỗi truy vấn danh sách dịch vụ: " . $conn->error);
}

// Lấy danh sách vật tư/mỹ phẩm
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

$csrf_token = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
$_SESSION['csrf_token'] = $csrf_token;

$title = 'Quản lý Kho';
ob_start();
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<style>
    body {
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        margin: 0;
        font-family: Arial, sans-serif;
    }
    main {
        flex: 1 0 auto;
    }
    footer {
        flex-shrink: 0;
        margin-top: auto;
    }
    .container {
        max-width: 1200px;
        padding: 1rem;
    }
    .card {
        border-radius: 8px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.1);
        margin-bottom: 1rem;
    }
    .card-header {
        background-color: #007bff;
        color: white;
        font-weight: bold;
        border-radius: 8px 8px 0 0;
        padding: 0.75rem;
        font-size: 1.1rem;
    }
    .card-header.export {
        background-color: #dc3545;
    }
    .card-body {
        padding: 1rem;
    }
    .form-group {
        margin-bottom: 0.75rem;
    }
    .form-label {
        font-weight: 500;
        color: #333;
        font-size: 0.85rem;
        margin-bottom: 0.25rem;
    }
    .table {
        margin-top: 0.5rem;
        font-size: 0.9rem;
        border-collapse: collapse;
    }
    .table th, .table td {
        vertical-align: middle;
        padding: 0.5rem;
        border: 1px solid #dee2e6;
    }
    .table th {
        background-color: #f1f3f5;
        font-weight: 500;
        text-align: center;
    }
    .table-items {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .table-items th, .table-items td {
        vertical-align: middle;
        padding: 0.5rem;
        border: 1px solid #dee2e6;
        text-align: left;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .table-items th:nth-child(1), .table-items td:nth-child(1) { width: 30%; }
    .table-items th:nth-child(2), .table-items td:nth-child(2) { width: 15%; }
    .table-items th:nth-child(3), .table-items td:nth-child(3) { width: 15%; }
    .table-items th:nth-child(4), .table-items td:nth-child(4) { width: 20%; }
    .table-items th:nth-child(5), .table-items td:nth-child(5) { width: 15%; }
    .table-items th:nth-child(6), .table-items td:nth-child(6) { width: 5%; }
    .table-items input, .table-items select {
        width: 100%;
        padding: 0.25rem;
        font-size: 0.85rem;
        border: 1px solid #ced4da;
        border-radius: 4px;
        box-sizing: border-box;
    }
    .remove-btn {
        color: #dc3545;
        cursor: pointer;
        font-size: 1.1rem;
        text-align: center;
        display: block;
        transition: color 0.2s;
    }
    .remove-btn:hover {
        color: #c82333;
    }
    .btn-sm {
        padding: 0.25rem 0.5rem;
        font-size: 0.85rem;
    }
    .btn-md {
        padding: 0.375rem 0.75rem;
        font-size: 0.9rem;
    }
    .btn-primary {
        background-color: #007bff;
        border: none;
        transition: background-color 0.2s;
    }
    .btn-primary:hover {
        background-color: #0056b3;
    }
    .btn-danger {
        background-color: #dc3545;
        border: none;
        transition: background-color 0.2s;
    }
    .btn-danger:hover {
        background-color: #c82333;
    }
    .btn-secondary {
        background-color: #6c757d;
        border: none;
        transition: background-color 0.2s;
    }
    .btn-secondary:hover {
        background-color: #5a6268;
    }
    .low-stock {
        color: #dc3545;
        font-weight: bold;
    }
    .form-container {
        display: none;
    }
    .form-container.active {
        display: block;
    }
    .table-responsive {
        overflow-x: auto;
    }
    #historyModal .modal-body {
        max-height: 60vh;
        overflow-y: auto;
        font-size: 0.9rem;
    }
    #invoice-content {
        font-size: 0.9rem;
    }
    .filter-group {
        display: flex;
        align-items: flex-end;
        gap: 0.5rem;
    }
    @media (max-width: 768px) {
        .table-items {
            font-size: 0.8rem;
        }
        .table-items th, .table-items td {
            padding: 0.3rem;
        }
        .table-items input, .table-items select {
            font-size: 0.8rem;
            padding: 0.2rem;
        }
    }
    /* CSS cho in hóa đơn */
    @media print {
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            font-size: 10pt;
        }
        .invoice-container {
            width: 100%;
            max-width: 21cm;
            margin: 0 auto;
            padding: 1cm;
        }
        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 1cm;
        }
        .invoice-branch-info {
            width: 30%;
            text-align: left;
        }
        .invoice-logo {
            width: 30%;
            text-align: center;
        }
        .invoice-logo img {
            max-width: 150px;
            height: auto;
        }
        .invoice-date {
            width: 30%;
            text-align: right;
        }
        .invoice-title {
            text-align: center;
            font-size: 16pt;
            font-weight: bold;
            margin: 0.5cm 0;
            text-transform: uppercase;
        }
        .invoice-details {
            margin-bottom: 0.5cm;
        }
        .invoice-details p {
            margin: 0.2cm 0;
        }
        .invoice-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 1cm;
        }
        .invoice-table th, .invoice-table td {
            border: 1px solid #000;
            padding: 0.3cm;
            text-align: left;
        }
        .invoice-table th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        .invoice-table .text-end {
            text-align: right;
        }
        .invoice-signature {
            display: flex;
            justify-content: space-between;
            margin-top: 1cm;
        }
        .invoice-signature div {
            width: 30%;
            text-align: center;
        }
        .invoice-signature p {
            margin: 1cm 0;
        }
        .no-print, .modal-header, .modal-footer {
            display: none;
        }
    }
</style>

<script>
(function() {
    const csrfToken = '<?php echo htmlspecialchars($csrf_token); ?>';
    const itemsData = <?php echo json_encode($items); ?>;
    const branchesData = <?php echo json_encode($branches); ?>;
    const servicesData = <?php echo json_encode($services); ?>;
    const currentUser = '<?php echo htmlspecialchars($user_id); ?>';
    const userRole = '<?php echo htmlspecialchars($user_role); ?>';

    document.addEventListener('DOMContentLoaded', () => {
        const importFormContainer = document.getElementById('import-form-container');
        const exportFormContainer = document.getElementById('export-form-container');
        const importBtn = document.getElementById('import-btn');
        const exportBtn = document.getElementById('export-btn');
        const importItemsTable = document.getElementById('import-items-table')?.querySelector('tbody');
        const exportItemsTable = document.getElementById('export-items-table')?.querySelector('tbody');
        const importAddBtn = document.getElementById('import-add-btn');
        const importAddNewBtn = document.getElementById('import-add-new-btn');
        const exportAddBtn = document.getElementById('export-add-btn');
        const branchFilter = document.getElementById('branch-filter');
        const inventoryTable = document.getElementById('inventory-body');
        const historyModal = new bootstrap.Modal(document.getElementById('historyModal'));
        const historyModalBody = document.getElementById('historyModalBody');
        const invoiceModal = new bootstrap.Modal(document.getElementById('invoiceModal'));
        const invoiceContent = document.getElementById('invoice-content');

        // Toggle forms
        if (importBtn && exportBtn) {
            importBtn.addEventListener('click', () => {
                importFormContainer.classList.toggle('active');
                exportFormContainer.classList.remove('active');
                if (importFormContainer.classList.contains('active')) resetImportForm();
            });
            exportBtn.addEventListener('click', () => {
                exportFormContainer.classList.toggle('active');
                importFormContainer.classList.remove('active');
                if (exportFormContainer.classList.contains('active')) resetExportForm();
            });
        }

        // Thêm vật tư
        if (importAddBtn && exportAddBtn) {
            importAddBtn.addEventListener('click', () => addRow('import'));
            if (importAddNewBtn && ['admin', 'manager'].includes(userRole)) {
                importAddNewBtn.addEventListener('click', () => addRow('import', true));
            }
            exportAddBtn.addEventListener('click', () => addRow('export'));
        }

        // Reset form nhập kho
        function resetImportForm() {
            const importForm = document.getElementById('import-form');
            if (importForm) {
                importForm.reset();
                document.getElementById('import-date').value = new Date().toISOString().split('T')[0];
                if (importItemsTable) importItemsTable.innerHTML = '';
                generateTransactionCode('import');
                addRow('import');
                updateTotalAmount('import');
            }
        }

        // Reset form xuất kho
        function resetExportForm() {
            const exportForm = document.getElementById('export-form');
            if (exportForm) {
                exportForm.reset();
                document.getElementById('export-date').value = new Date().toISOString().split('T')[0];
                document.getElementById('export-purpose').value = '';
                document.getElementById('export-service-id-group').style.display = 'none';
                document.getElementById('export-target-branch-id-group').style.display = 'none';
                if (exportItemsTable) exportItemsTable.innerHTML = '';
                generateTransactionCode('export');
                addRow('export');
                updateTotalAmount('export');
            }
        }

        // Gửi form
        if (['admin', 'manager', 'storekeeper'].includes(userRole)) {
            document.getElementById('import-form')?.addEventListener('submit', (e) => handleSubmit(e, 'import_inventory'));
            document.getElementById('export-form')?.addEventListener('submit', (e) => handleSubmit(e, 'export_inventory'));
        }

        function handleSubmit(e, action) {
            e.preventDefault();
            const form = e.target;
            const formData = new FormData(form);
            formData.delete('import_code');
            formData.delete('export_code');
            formData.append('csrf_token', csrfToken);
            formData.append('action', action);

            fetch(window.location.href, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(response => {
                if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
                return response.json();
            })
            .then(data => {
                if (data.message) alert(data.message);
                if (data.error) alert(data.error);
                if (data.success) {
                    generateInvoice(action === 'import_inventory' ? 'import' : 'export', data.history_ids[0] || data.import_id);
                    invoiceModal.show();
                    form.reset();
                    const table = document.getElementById(`${action === 'import_inventory' ? 'import' : 'export'}-items-table`)?.querySelector('tbody');
                    if (table) table.innerHTML = '';
                    generateTransactionCode(action === 'import_inventory' ? 'import' : 'export');
                    addRow(action === 'import_inventory' ? 'import' : 'export');
                    document.getElementById(`${action === 'import_inventory' ? 'import' : 'export'}-form-container`).classList.remove('active');
                    if (action === 'export_inventory') {
                        // Cập nhật lại danh sách vật tư sau khi xuất kho
                        location.reload();
                    }
                }
            })
            .catch(error => {
                alert('Lỗi khi xử lý yêu cầu: ' + error.message);
            });
        }

        // Tạo mã giao dịch
        function generateTransactionCode(type) {
            const prefix = type === 'import' ? 'PN' : 'PX';
            const randomNum = Math.floor(1000 + Math.random() * 9000);
            const codeInput = document.getElementById(`${type}-code`);
            if (codeInput) codeInput.value = `${prefix}-${randomNum}`;
        }

        // Thêm dòng vật tư
        let itemIndex = { import: 0, export: 0 };
        function addRow(type, isNew = false) {
            if (type === 'export' && isNew) return;
            const table = document.getElementById(`${type}-items-table`)?.querySelector('tbody');
            if (!table) return;

            const row = document.createElement('tr');
            const options = itemsData.map(item => {
                const isLowStock = type === 'export' && parseInt(item.quantity) <= parseInt(item.min_quantity);
                return `<option value="${item.item_id}" data-unit="${item.unit}" data-price="${item.price}" data-quantity="${item.quantity}" ${isLowStock ? 'class="low-stock-option"' : ''}>${item.name} (${item.category === 'cosmetic' ? 'Mỹ phẩm' : 'Vật tư'})</option>`;
            }).join('');

            const materialInput = isNew
                ? `<input type="text" class="form-control" name="items[${itemIndex[type]}][new_name]" placeholder="Tên vật tư" required>`
                : `<select class="form-select material-select" name="items[${itemIndex[type]}][item_id]" required><option value="">Chọn vật tư</option>${options}</select>`;

            const unitInput = isNew
                ? `<input type="text" class="form-control unit-input" name="items[${itemIndex[type]}][unit]" placeholder="ĐVT" required>`
                : `<input type="text" class="form-control unit-input" name="items[${itemIndex[type]}][unit]" readonly>`;

            const priceInputHtml = isNew
                ? `<input type="number" class="form-control price-input" name="items[${itemIndex[type]}][price]" min="0" step="0.01" required>`
                : `<input type="number" class="form-control price-input" name="items[${itemIndex[type]}][price]" readonly>`;

            const qtyInputAttributes = type === 'export' ? 'max="0"' : '';

            row.innerHTML = `
                <td>${materialInput}</td>
                <td>${unitInput}</td>
                <td><input type="number" class="form-control qty-input" name="items[${itemIndex[type]}][quantity]" min="1" value="1" ${qtyInputAttributes} required></td>
                <td>${priceInputHtml}</td>
                <td><input type="text" class="form-control total-output" disabled></td>
                <td><span class="remove-btn" onclick="this.closest('tr').remove(); updateAllTotals('${type}')">×</span></td>
            `;

            table.appendChild(row);

            const qtyInput = row.querySelector('.qty-input');
            const priceInput = row.querySelector('.price-input');
            
            if (qtyInput) {
                qtyInput.addEventListener('input', () => {
                    updateTotal(qtyInput);
                    updateTotalAmount(type);
                });
            }
            
            if (isNew && priceInput) {
                priceInput.addEventListener('input', () => {
                    updateTotal(qtyInput);
                    updateTotalAmount(type);
                });
            }

            if (!isNew) {
                const select = row.querySelector('.material-select');
                if (select) {
                    select.addEventListener('change', () => {
                        updateUnitAndQuantity(select);
                        updateTotalAmount(type);
                    });
                    if (select.options.length > 1) {
                        select.selectedIndex = 1;
                        updateUnitAndQuantity(select);
                    }
                }
            }
            
            if (qtyInput) updateTotal(qtyInput);
            updateTotalAmount(type);
            itemIndex[type]++;
        }

        // Cập nhật đơn vị và số lượng
        function updateUnitAndQuantity(select) {
            if (!select) return;
            const selectedOption = select.options[select.selectedIndex];
            const unit = selectedOption.getAttribute('data-unit') || '';
            const price = parseFloat(selectedOption.getAttribute('data-price')) || 0;
            const quantity = parseInt(selectedOption.getAttribute('data-quantity')) || 0;
            const row = select.closest('tr');
            if (!row) return;

            const qtyInput = row.querySelector('.qty-input');
            const unitInput = row.querySelector('.unit-input');
            const priceInput = row.querySelector('.price-input');

            if (unitInput) unitInput.value = unit;
            if (priceInput) priceInput.value = parseFloat(price).toFixed(2);
            
            if (qtyInput && qtyInput.closest('#export-items-table')) {
                qtyInput.setAttribute('max', quantity);
                if (parseInt(qtyInput.value) > quantity) {
                    qtyInput.value = quantity || 1;
                    alert(`Số lượng xuất không được vượt quá số lượng tồn kho (${quantity})`);
                }
            }
            
            if (qtyInput) updateTotal(qtyInput);
        }

        // Cập nhật tổng tiền cho một hàng
        function updateTotal(qtyInput) {
            if (!qtyInput) return;
            const row = qtyInput.closest('tr');
            if (!row) return;

            const priceInput = row.querySelector('.price-input');
            const totalOutput = row.querySelector('.total-output');
            
            let qty = parseInt(qtyInput.value) || 1;
            const maxQty = parseInt(qtyInput.getAttribute('max')) || Infinity;
            
            if (qty < 1) {
                qty = 1;
                qtyInput.value = 1;
            } else if (qty > maxQty && maxQty !== Infinity) {
                qty = maxQty;
                qtyInput.value = maxQty;
                alert(`Số lượng xuất không được vượt quá số lượng tồn kho (${maxQty})`);
            }
            
            const price = parseFloat(priceInput?.value) || 0;
            const total = qty * price;
            if (totalOutput) totalOutput.value = total.toLocaleString('vi-VN') + ' ₫';
        }

        // Cập nhật tất cả tổng và tổng thành tiền
        function updateAllTotals(type) {
            const rows = document.querySelectorAll(`#${type}-items-table tbody tr`);
            rows.forEach(row => {
                const qtyInput = row.querySelector('.qty-input');
                if (qtyInput) updateTotal(qtyInput);
            });
            updateTotalAmount(type);
        }

        // Cập nhật tổng thành tiền
        function updateTotalAmount(type) {
            const rows = document.querySelectorAll(`#${type}-items-table tbody tr`);
            let total = 0;
            rows.forEach(row => {
                const qty = parseInt(row.querySelector('.qty-input')?.value) || 0;
                const price = parseFloat(row.querySelector('.price-input')?.value) || 0;
                total += qty * price;
            });
            if (type === 'import') {
                const extraFee = parseFloat(document.getElementById('import-extra-fee')?.value || 0);
                total += extraFee;
            }
            const totalElement = document.getElementById(`${type}-total-amount`);
            if (totalElement) {
                totalElement.textContent = `Tổng thành tiền: ${total.toLocaleString('vi-VN')} ₫`;
            }
        }

        // Tạo hóa đơn
        function generateInvoice(type, transactionId) {
            const code = document.getElementById(`${type}-code`)?.value || '';
            const date = document.getElementById(`${type}-date`)?.value || '';
            const extraFee = type === 'import' ? parseFloat(document.getElementById('import-extra-fee')?.value || 0) : 0;
            const note = document.getElementById(`${type}-note`)?.value || '';
            const branchId = document.getElementById(`${type}-branch-id`)?.value || '';
            const purpose = type === 'export' ? document.getElementById('export-purpose')?.value || '' : '';
            const serviceId = purpose === 'service' ? document.getElementById('export-service-id')?.value || '' : '';
            const targetBranchId = purpose === 'transfer' ? document.getElementById('export-target-branch-id')?.value || '' : '';

            const branchInfo = branchesData[branchId] || { name: 'N/A', address: 'N/A', phone: 'N/A', email: 'N/A' };

            const rows = document.querySelectorAll(`#${type}-items-table tbody tr`);
            let total = 0;
            let tableRows = '';

            rows.forEach((row, index) => {
                const select = row.querySelector('select');
                const name = select ? select.options[select.selectedIndex]?.text : row.querySelector('input[type="text"]')?.value || '';
                const unit = row.querySelector('.unit-input')?.value || '';
                const qty = parseInt(row.querySelector('.qty-input')?.value) || 0;
                const price = parseFloat(row.querySelector('.price-input')?.value) || 0;
                const rowTotal = qty * price;
                total += rowTotal;
                tableRows += `<tr><td>${index + 1}</td><td>${name}</td><td>${unit}</td><td>${qty}</td><td>${price.toLocaleString('vi-VN')}</td><td>${rowTotal.toLocaleString('vi-VN')}</td></tr>`;
            });

            const finalTotal = total + extraFee;

            const html = `
                <div class="invoice-container">
                    <div class="invoice-header">
                        <div class="invoice-branch-info">
                            <p><strong>${branchInfo.name}</strong></p>
                            <p>Địa chỉ: ${branchInfo.address}</p>
                            <p>Số điện thoại: ${branchInfo.phone}</p>
                            <p>Email: ${branchInfo.email}</p>
                        </div>
                        <div class="invoice-logo">
                            <img src="https://via.placeholder.com/150x50" alt="Logo">
                        </div>
                        <div class="invoice-date">
                            <p><strong>Ngày:</strong> ${date}</p>
                            <p><strong>Mã phiếu:</strong> ${code}</p>
                        </div>
                    </div>
                    <h2 class="invoice-title">Phiếu ${type === 'import' ? 'Nhập' : 'Xuất'}</h2>
                    <div class="invoice-details">
                        ${type === 'export' ? `<p><strong>Mục đích:</strong> ${purpose === 'service' ? 'Dùng cho dịch vụ' : purpose === 'transfer' ? 'Chuyển chi nhánh' : 'Tặng khuyến mãi'}</p>` : ''}
                        ${type === 'export' && purpose === 'service' ? `<p><strong>Dịch vụ:</strong> ${servicesData[serviceId] || 'N/A'}</p>` : ''}
                        ${type === 'export' && purpose === 'transfer' ? `<p><strong>Chi nhánh đích:</strong> ${branchesData[targetBranchId] ? branchesData[targetBranchId].name : 'N/A'}</p>` : ''}
                        <p><strong>Người lập phiếu:</strong> ${currentUser}</p>
                    </div>
                    <table class="invoice-table">
                        <thead>
                            <tr>
                                <th>STT</th>
                                <th>Tên vật tư</th>
                                <th>ĐVT</th>
                                <th>Số lượng</th>
                                <th>Đơn giá</th>
                                <th>Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody>${tableRows}</tbody>
                        <tfoot>
                            ${extraFee ? `<tr><td colspan="5" class="text-end"><strong>Phí phát sinh:</strong></td><td>${extraFee.toLocaleString('vi-VN')} ₫</td></tr>` : ''}
                            <tr><td colspan="5" class="text-end"><strong>Tổng cộng:</strong></td><td><strong>${finalTotal.toLocaleString('vi-VN')} ₫</strong></td></tr>
                        </tfoot>
                    </table>
                    ${note ? `<p><strong>Ghi chú:</strong> ${note}</p>` : ''}
                    <div class="invoice-signature">
                        <div>
                            <p>Người lập phiếu</p>
                            <p>(${currentUser})</p>
                        </div>
                        <div>
                            <p>Kế toán</p>
                            <p>(Ký tên)</p>
                        </div>
                        <div>
                            <p>Thủ kho</p>
                            <p>(Ký tên)</p>
                        </div>
                    </div>
                </div>
            `;

            if (invoiceContent) invoiceContent.innerHTML = html;
        }

        // In hóa đơn
        document.getElementById('print-btn')?.addEventListener('click', () => {
            const printContent = invoiceContent?.innerHTML || '';
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                <head>
                    <title>In Phiếu</title>
                    <style>
                        body {
                            margin: 0;
                            font-family: Arial, sans-serif;
                            font-size: 10pt;
                        }
                        .invoice-container {
                            width: 100%;
                            max-width: 21cm;
                            margin: 0 auto;
                            padding: 1cm;
                        }
                        .invoice-header {
                            display: flex;
                            justify-content: space-between;
                            align-items: flex-start;
                            margin-bottom: 1cm;
                        }
                        .invoice-branch-info {
                            width: 30%;
                            text-align: left;
                        }
                        .invoice-logo {
                            width: 30%;
                            text-align: center;
                        }
                        .invoice-logo img {
                            max-width: 150px;
                            height: auto;
                        }
                        .invoice-date {
                            width: 30%;
                            text-align: right;
                        }
                        .invoice-title {
                            text-align: center;
                            font-size: 16pt;
                            font-weight: bold;
                            margin: 0.5cm 0;
                            text-transform: uppercase;
                        }
                        .invoice-details p {
                            margin: 0.2cm 0;
                        }
                        .invoice-table {
                            width: 100%;
                            border-collapse: collapse;
                            margin-bottom: 1cm;
                        }
                        .invoice-table th, .invoice-table td {
                            border: 1px solid #000;
                            padding: 0.3cm;
                            text-align: left;
                        }
                        .invoice-table th {
                            background-color: #f2f2f2;
                            font-weight: bold;
                        }
                        .invoice-table .text-end {
                            text-align: right;
                        }
                        .invoice-signature {
                            display: flex;
                            justify-content: space-between;
                            margin-top: 1cm;
                        }
                        .invoice-signature div {
                            width: 30%;
                            text-align: center;
                        }
                        .invoice-signature p {
                            margin: 1cm 0;
                        }
                    </style>
                </head>
                <body>
                    ${printContent}
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
            printWindow.close();
        });

        // Xử lý thay đổi mục đích xuất kho
        document.getElementById('export-purpose')?.addEventListener('change', (e) => {
            const purpose = e.target.value;
            const serviceGroup = document.getElementById('export-service-id-group');
            const targetBranchGroup = document.getElementById('export-target-branch-id-group');
            if (serviceGroup) serviceGroup.style.display = purpose === 'service' ? 'block' : 'none';
            if (targetBranchGroup) targetBranchGroup.style.display = purpose === 'transfer' ? 'block' : 'none';
        });

        // Modal lịch sử
        inventoryTable?.addEventListener('click', (e) => {
            const btn = e.target.closest('button');
            if (!btn || !btn.classList.contains('history-btn')) return;

            const itemId = btn.dataset.itemId;
            fetch(`?action=get_history&item_id=${itemId}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(response => {
                if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
                return response.json();
            })
            .then(data => {
                if (data.error) {
                    historyModalBody.innerHTML = `<p class="text-danger">${data.error}</p>`;
                } else if (data.history && data.history.length > 0) {
                    let html = `
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Loại</th>
                                    <th>Ngày</th>
                                    <th>Số lượng</th>
                                    <th>Giá (VND)</th>
                                    <th>Tổng tiền (VND)</th>
                                    <th>Người thực hiện</th>
                                    <th>Phí phát sinh (VND)</th>
                                    <th>Mã nhập/xuất</th>
                                    <th>Chi nhánh</th>
                                    <th>Ghi chú</th>
                                </tr>
                            </thead>
                            <tbody>
                    `;
                    data.history.forEach(row => {
                        const date = row.import_date ? row.import_date : row.created_at;
                        const actionType = row.action_type === 'import' ? 'Nhập kho' : 'Xuất kho';
                        const user = row.user_id || 'N/A';
                        const additionalFee = row?.additional_fee || 0;
                        const transactionId = row.import_id || row.history_id;
                        const branch = row.branch_name || 'Tất cả';
                        const note = row.note ? (row.note.length > 50 ? row.note.substring(0, 47) + '...' : row.note) : '';
                        html += `
                            <tr>
                                <td>${actionType}</td>
                                <td>${date}</td>
                                <td>${row.quantity}</td>
                                <td>${parseFloat(row.price || 0).toFixed(2)}</td>
                                <td>${parseFloat(row.amount || 0).toFixed(2)}</td>
                                <td>${user}</td>
                                <td>${parseFloat(additionalFee).toFixed(2)}</td>
                                <td>${transactionId}</td>
                                <td>${branch}</td>
                                <td><span class="note-tooltip" title="${row.note || ''}">${note}</span></td>
                            </tr>
                        `;
                    });
                    html += `
                            </tbody>
                        </table>
                    `;
                    historyModalBody.innerHTML = html;
                    document.querySelectorAll('.note-tooltip').forEach(tooltip => new bootstrap.Tooltip(tooltip));
                } else {
                    historyModalBody.innerHTML = '<p>Không có chi tiết xuất/nhập kho nào.</p>';
                }
                historyModal.show();
            })
            .catch(error => {
                historyModalBody.innerHTML = `<p class="text-danger">Lỗi: ${error.message}</p>`;
                historyModal.show();
            });
        });

        // Lọc chi nhánh
        branchFilter?.addEventListener('change', () => {
            window.location.href = `?branch_id=${encodeURIComponent(branchFilter.value)}`;
        });
    });
})();
</script>

<div class="container mt-3 bg-light p-3">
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

    <?php if (in_array($user_role, ['admin', 'manager', 'storekeeper'])): ?>
        <div class="mb-2">
            <button class="btn btn-primary btn-md me-2" id="import-btn"><i class="fas fa-plus me-1"></i> Nhập Kho</button>
            <button class="btn btn-danger btn-md" id="export-btn"><i class="fas fa-minus me-1"></i> Xuất Kho</button>
        </div>

        <div id="import-form-container" class="form-container card mb-3">
            <div class="card-header">Nhập Kho</div>
            <div class="card-body">
                <form id="import-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                    <div class="row mb-2">
                        <div class="col-md-3 form-group">
                            <label class="form-label">Ngày nhập</label>
                            <input type="date" class="form-control" id="import-date" name="import_date" value="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-3 form-group">
                            <label class="form-label">Mã phiếu</label>
                            <input type="text" class="form-control" id="import-code" readonly>
                        </div>
                        <div class="col-md-3 form-group">
                            <label class="form-label">Thủ kho</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($user_id); ?>" readonly>
                            <input type="hidden" name="user_id" value="<?= htmlspecialchars($user_id); ?>">
                        </div>
                        <div class="col-md-3 form-group">
                            <label class="form-label">Chi nhánh</label>
                            <?php if ($user_role === 'admin'): ?>
                                <select class="form-control" id="import-branch-id" name="branch_id" required>
                                    <option value="">Chọn chi nhánh</option>
                                    <?php foreach ($branches as $id => $info): ?>
                                        <option value="<?= htmlspecialchars($id); ?>"><?= htmlspecialchars($info['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($branches[$user_branch_id]['name'] ?? 'N/A'); ?>" readonly>
                                <input type="hidden" id="import-branch-id" name="branch_id" value="<?= htmlspecialchars($user_branch_id); ?>">
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Danh sách vật tư</label>
                        <table class="table table-items" id="import-items-table">
                            <thead>
                                <tr>
                                    <th>Tên vật tư</th>
                                    <th>ĐVT</th>
                                    <th>Số lượng</th>
                                    <th>Đơn giá</th>
                                    <th>Thành tiền</th>
                                    <th>Xóa</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <button type="button" class="btn btn-secondary btn-sm me-1" id="import-add-btn"><i class="fas fa-plus me-1"></i> Thêm vật tư</button>
                                <?php if (in_array($user_role, ['admin', 'manager'])): ?>
                                    <button type="button" class="btn btn-secondary btn-sm" id="import-add-new-btn"><i class="fas fa-plus-circle me-1"></i> Thêm vật tư mới</button>
                                <?php endif; ?>
                            </div>
                            <div class="total-amount" id="import-total-amount">Tổng thành tiền: 0 ₫</div>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-3 form-group">
                            <label class="form-label">Phí phát sinh (VND)</label>
                            <input type="number" class="form-control" id="import-extra-fee" name="additional_fee" value="0" min="0" step="0.01" oninput="updateTotalAmount('import')">
                        </div>
                        <div class="col-md-9 form-group">
                            <label class="form-label">Ghi chú</label>
                            <textarea class="form-control" rows="2" id="import-note" name="note"></textarea>
                        </div>
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save me-1"></i> Nhập Kho</button>
                        <button type="button" class="btn btn-secondary btn-sm ms-1" onclick="generateInvoice('import')"><i class="fas fa-file-invoice me-1"></i> Xuất hóa đơn</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="export-form-container" class="form-container card mb-3">
            <div class="card-header export">Xuất Kho</div>
            <div class="card-body">
                <form id="export-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                    <div class="row mb-2">
                        <div class="col-md-3 form-group">
                            <label class="form-label">Ngày xuất</label>
                            <input type="date" class="form-control" id="export-date" name="export_date" value="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-3 form-group">
                            <label class="form-label">Mã phiếu</label>
                            <input type="text" class="form-control" id="export-code" readonly>
                        </div>
                        <div class="col-md-3 form-group">
                            <label class="form-label">Người xuất</label>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($user_id); ?>" readonly>
                            <input type="hidden" name="user_id" value="<?= htmlspecialchars($user_id); ?>">
                        </div>
                        <div class="col-md-3 form-group">
                            <label class="form-label">Chi nhánh</label>
                            <?php if ($user_role === 'admin'): ?>
                                <select class="form-control" id="export-branch-id" name="branch_id" required>
                                    <option value="">Chọn chi nhánh</option>
                                    <?php foreach ($branches as $id => $info): ?>
                                        <option value="<?= htmlspecialchars($id); ?>"><?= htmlspecialchars($info['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($branches[$user_branch_id]['name'] ?? 'N/A'); ?>" readonly>
                                <input type="hidden" id="export-branch-id" name="branch_id" value="<?= htmlspecialchars($user_branch_id); ?>">
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-3 form-group">
                            <label class="form-label">Mục đích xuất kho</label>
                            <select class="form-control" id="export-purpose" name="export_purpose" required>
                                <option value="">Chọn mục đích</option>
                                <option value="service">Dùng cho dịch vụ</option>
                                <option value="promotion">Tặng khuyến mãi</option>
                                <option value="transfer">Chuyển chi nhánh</option>
                            </select>
                        </div>
                        <div class="col-md-3 form-group" id="export-service-id-group" style="display: none;">
                            <label class="form-label">Dịch vụ</label>
                            <select class="form-control" id="export-service-id" name="service_id">
                                <option value="">Chọn dịch vụ</option>
                                <?php foreach ($services as $id => $name): ?>
                                    <option value="<?= htmlspecialchars($id); ?>"><?= htmlspecialchars($name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3 form-group" id="export-target-branch-id-group" style="display: none;">
                            <label class="form-label">Chi nhánh đích</label>
                            <select class="form-control" id="export-target-branch-id" name="target_branch_id">
                                <option value="">Chọn chi nhánh</option>
                                <?php foreach ($branches as $id => $info): ?>
                                    <option value="<?= htmlspecialchars($id); ?>"><?= htmlspecialchars($info['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Danh sách vật tư</label>
                        <table class="table table-items" id="export-items-table">
                            <thead>
                                <tr>
                                    <th>Tên vật tư</th>
                                    <th>ĐVT</th>
                                    <th>Số lượng</th>
                                    <th>Đơn giá</th>
                                    <th>Thành tiền</th>
                                    <th>Xóa</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                        <div class="d-flex justify-content-between align-items-center">
                            <button type="button" class="btn btn-secondary btn-sm" id="export-add-btn"><i class="fas fa-plus me-1"></i> Thêm vật tư</button>
                            <div class="total-amount export" id="export-total-amount">Tổng thành tiền: 0 ₫</div>
                        </div>
                    </div>
                    <div class="mb-2 form-group">
                        <label class="form-label">Ghi chú</label>
                        <textarea class="form-control" rows="2" id="export-note" name="note"></textarea>
                    </div>
                    <div class="text-end">
                        <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-minus me-1"></i> Xuất Kho</button>
                        <button type="button" class="btn btn-secondary btn-sm ms-1" onclick="generateInvoice('export')"><i class="fas fa-file-invoice me-1"></i> Xuất hóa đơn</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="card mb-3">
        <div class="card-header">
            <h2 class="mb-0"><i class="fas fa-warehouse me-2"></i>Quản lý Kho</h2>
        </div>
        <div class="card-body">
            <div class="row mb-2">
                <?php if (in_array($user_role, ['admin', 'manager'])): ?>
                    <div class="col-md-12">
                        <div class="filter-group">
                            <?php if ($user_role === 'admin'): ?>
                                <div class="form-group flex-grow-1">
                                    <label class="form-label">Chi nhánh</label>
                                    <select class="form-select" id="branch-filter" name="branch_id">
                                        <option value="">Tất cả</option>
                                        <?php foreach ($branches as $id => $info): ?>
                                            <option value="<?= htmlspecialchars($id); ?>" <?= $selected_branch_id == $id ? 'selected' : ''; ?>><?= htmlspecialchars($info['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <div class="form-group">
                                <label class="form-label invisible">Nút chỉnh sửa</label>
                                <a href="<?= BASE_URL; ?>/views/edit_inventory.php" class="btn btn-primary btn-md"><i class="fas fa-edit me-1"></i> Quản lý vật tư</a>
                            </div>
                        </div>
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
                                        <button class="btn btn-primary btn-sm history-btn" data-item-id="<?= htmlspecialchars($item['item_id']); ?>"><i class="fas fa-history me-1"></i> Chi tiết</button>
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

    <!-- Modal chi tiết xuất/nhập kho -->
    <div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="historyModalLabel">Chi tiết xuất/nhập kho</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="historyModalBody"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal hóa đơn -->
    <div class="modal fade" id="invoiceModal" tabindex="-1" aria-labelledby="invoiceModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="invoiceModalLabel">HÓA ĐƠN</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="invoice-content"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary btn-sm" id="print-btn"><i class="fas fa-print me-1"></i> In</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
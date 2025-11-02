<?php
$branches = []; // Lấy danh sách chi nhánh nếu cần
if ($_SESSION['role'] === 'admin') {
    $sql_branches = "SELECT branch_id, name FROM branch";
    $result_branches = $this->conn->query($sql_branches);
    while ($row = $result_branches->fetch_assoc()) {
        $branches[$row['branch_id']] = $row['name'];
    }
}
?>

<form id="edit-appointment-form">
    <input type="hidden" name="action" value="edit_appointment">
    <input type="hidden" name="appointment_id" value="<?= htmlspecialchars($data['appointment_id']) ?>">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
    
    <div class="row mb-3">
        <div class="col-md-6">
            <label class="form-label">Tên khách hàng</label>
            <input type="text" class="form-control" name="customer_name" 
                   value="<?= htmlspecialchars($data['customer_name'] ?? '') ?>" required>
            <input type="hidden" name="customer_id" value="<?= htmlspecialchars($data['customer_id']) ?>">
        </div>
        <div class="col-md-6">
            <label class="form-label">Số điện thoại</label>
            <input type="text" class="form-control" name="customer_phone" 
                   value="<?= htmlspecialchars($data['customer_phone'] ?? '') ?>">
        </div>
    </div>
    
    <div class="row mb-3">
        <div class="col-md-6">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" name="customer_email" 
                   value="<?= htmlspecialchars($data['customer_email'] ?? '') ?>">
        </div>
        <div class="col-md-6">
            <label class="form-label">Thời gian</label>
            <input type="datetime-local" class="form-control" name="appointment_time" 
                   value="<?= htmlspecialchars($data['appointment_time']) ?>" required>
        </div>
    </div>
    
    <?php if (!empty($data['services'])): ?>
    <div class="mb-3">
        <h5>Dịch vụ</h5>
        <?php foreach ($data['services'] as $index => $service): ?>
        <div class="service-item mb-3 p-3 border rounded">
            <div class="row">
                <div class="col-md-6">
                    <label class="form-label">Dịch vụ</label>
                    <input type="text" class="form-control" 
                           value="<?= htmlspecialchars($service['service_name']) ?>" readonly>
                    <input type="hidden" name="services[<?= $index ?>][service_id]" 
                           value="<?= htmlspecialchars($service['service_id']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Nhân viên</label>
                    <select class="form-control" name="services[<?= $index ?>][employee_id]">
                        <option value="">Chọn nhân viên</option>
                        <?php 
                        // Lấy danh sách nhân viên cho dịch vụ này
                        $employees = $this->model->suggestEmployees(
                            [$service['service_id']], [], [], 
                            $data['appointment_time'], 
                            $data['branch_id']
                        );
                        foreach ($employees as $emp): ?>
                        <option value="<?= $emp['employee_id'] ?>" 
                            <?= $emp['employee_id'] == $service['employee_id'] ? 'selected' : '' ?>>
                            <?= $emp['label'] ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    
    <!-- Thêm các trường khác tương tự cho package và treatment -->
    
    <div class="row mb-3">
        <div class="col-md-4">
            <label class="form-label">Số lượng</label>
            <input type="number" class="form-control" name="quantity" 
                   value="<?= htmlspecialchars($data['quantity']) ?>" min="1" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Trạng thái</label>
            <select class="form-control" name="status" required>
                <option value="scheduled" <?= $data['status'] == 'scheduled' ? 'selected' : '' ?>>Đã đặt</option>
                <option value="completed" <?= $data['status'] == 'completed' ? 'selected' : '' ?>>Hoàn thành</option>
                <option value="cancelled" <?= $data['status'] == 'cancelled' ? 'selected' : '' ?>>Đã hủy</option>
            </select>
        </div>
        <?php if ($_SESSION['role'] === 'admin'): ?>
        <div class="col-md-4">
            <label class="form-label">Chi nhánh</label>
            <select class="form-control" name="branch_id" required>
                <?php foreach ($branches as $id => $name): ?>
                <option value="<?= $id ?>" <?= $id == $data['branch_id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($name) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="mb-3">
        <label class="form-label">Ghi chú</label>
        <textarea class="form-control" name="note" rows="3"><?= htmlspecialchars($data['note'] ?? '') ?></textarea>
    </div>
</form>
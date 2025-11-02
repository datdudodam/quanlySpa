<?php
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/PaymentController.php';
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản Lý Thanh Toán</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
    <style>
        body { padding: 20px; }
        .filter-section { margin-bottom: 20px; }
        .table th, .table td { vertical-align: middle; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); }
        .modal.show { display: block; }
        .modal-dialog { margin: 100px auto; max-width: 500px; }
        .error-message { color: red; text-align: center; }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="text-center mb-4">Thanh Toán Lịch Hẹn Chưa Thanh Toán</h1>

        <!-- Hiển thị thông báo lỗi nếu có -->
        <?php if (isset($error)): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Bộ lọc và tìm kiếm -->
        <div class="filter-section">
            <div class="row">
                <div class="col-md-3">
                    <label>Từ ngày:</label>
                    <input type="date" class="form-control" id="fromDate">
                </div>
                <div class="col-md-3">
                    <label>Đến ngày:</label>
                    <input type="date" class="form-control" id="toDate">
                </div>
                <div class="col-md-3">
                    <label>Tìm kiếm:</label>
                    <input type="text" class="form-control" id="searchInput" placeholder="Mã LH / Tên KH">
                </div>
            </div>
            <button class="btn btn-primary mt-3" onclick="filterAppointments()">Lọc</button>
        </div>

        <!-- Bảng danh sách lịch hẹn chưa thanh toán -->
        <table class="table table-striped">
            <thead class="thead-dark">
                <tr>
                    <th>Mã LH</th>
                    <th>Khách hàng</th>
                    <th>Thời gian</th>
                    <th>Số lượng</th>
                    <th>Ghi chú</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody id="appointmentTable">
                <?php if (!empty($unpaidAppointments) && is_array($unpaidAppointments)): ?>
                    <?php foreach ($unpaidAppointments as $appointment): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($appointment['appointment_id']); ?></td>
                            <td><?php echo htmlspecialchars($appointment['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($appointment['appointment_time']); ?></td>
                            <td><?php echo htmlspecialchars($appointment['quantity']); ?></td>
                            <td><?php echo htmlspecialchars($appointment['note']); ?></td>
                            <td>
                                <button class="btn btn-success btn-sm" onclick="showPaymentForm(<?php echo $appointment['appointment_id']; ?>, '<?php echo addslashes($appointment['full_name']); ?>')">Thanh toán</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center">Không có lịch hẹn chưa thanh toán.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Modal thanh toán -->
        <div class="modal" id="paymentModal">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalTitle">Thanh Toán Lịch Hẹn</h5>
                        <button type="button" class="close" onclick="closeModal()">×</button>
                    </div>
                    <div class="modal-body">
                        <form id="paymentForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <div class="form-group">
                                <label for="appointment_id">Mã Lịch Hẹn:</label>
                                <input type="text" class="form-control" id="appointment_id" name="appointment_id" readonly>
                            </div>
                            <div class="form-group">
                                <label for="customer_name">Khách Hàng:</label>
                                <input type="text" class="form-control" id="customer_name" readonly>
                            </div>
                            <div class="form-group">
                                <label for="amount">Số Tiền:</label>
                                <input type="number" class="form-control" id="amount" name="amount" required>
                            </div>
                            <div class="form-group">
                                <label for="payment_method">Phương Thức Thanh Toán:</label>
                                <select class="form-control" id="payment_method" name="payment_method" required>
                                    <option value="cash">Tiền mặt</option>
                                    <option value="bank">Chuyển khoản</option>
                                    <option value="card">Thẻ</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="notes">Ghi Chú:</label>
                                <textarea class="form-control" id="notes" name="notes"></textarea>
                            </div>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="closeModal()">Hủy</button>
                        <button type="button" class="btn btn-primary" onclick="savePayment()">Lưu</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.5.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.5.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function filterAppointments() {
            const fromDate = document.getElementById('fromDate').value;
            const toDate = document.getElementById('toDate').value;
            const search = document.getElementById('searchInput').value;

            $.ajax({
                url: 'filter_unpaid_appointments.php',
                method: 'POST',
                data: { fromDate, toDate, search },
                success: function(response) {
                    $('#appointmentTable').html(response);
                },
                error: function() {
                    alert('Lỗi khi lọc dữ liệu.');
                }
            });
        }

        function showPaymentForm(appointmentId, customerName) {
            document.getElementById('modalTitle').innerText = 'Thanh Toán Lịch Hẹn';
            document.getElementById('paymentForm').reset();
            document.getElementById('appointment_id').value = appointmentId;
            document.getElementById('customer_name').value = customerName;
            document.getElementById('paymentModal').classList.add('show');
        }

        function savePayment() {
            const formData = $('#paymentForm').serialize();
            $.ajax({
                url: 'payment_add.php',
                method: 'POST',
                data: formData,
                success: function(response) {
                    const result = JSON.parse(response);
                    if (result.success) {
                        alert('Thanh toán thành công.');
                        closeModal();
                        location.reload();
                    } else {
                        alert('Lỗi: ' + result.error);
                    }
                },
                error: function() {
                    alert('Lỗi khi lưu thanh toán.');
                }
            });
        }

        function closeModal() {
            document.getElementById('paymentModal').classList.remove('show');
        }
    </script>
</body>
</html>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
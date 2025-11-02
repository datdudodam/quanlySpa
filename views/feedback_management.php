<?php
require_once __DIR__ . '/../config/config.php';

// Kiểm tra nếu là yêu cầu AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

// Kiểm tra đăng nhập
if (!isset($_SESSION['username']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Bạn không có quyền truy cập. Vui lòng đăng nhập.', 'csrf_token' => '', 'redirect' => BASE_URL . '/views/login_view.php']);
        exit;
    } else {
        header("Location: " . BASE_URL . "/views/login_view.php");
        exit;
    }
}

require_once __DIR__ . '/../controllers/FeedbackController.php';

// Xử lý yêu cầu AJAX
$data = ['message' => '', 'error' => '', 'csrf_token' => $_SESSION['csrf_token'] ?? ''];
if ($isAjax) {
    $controller = new FeedbackController($conn);
    $data = $controller->handleRequest();
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

// Lấy danh sách lịch hẹn hợp lệ và phản hồi từ MySQL
$appointments = [];
$feedbacks = [];
if ($conn) {
    $controller = new FeedbackController($conn);
    $feedbacks = $controller->getFeedbacks();
    $appointments = $controller->getEligibleAppointments();
}

$csrf_token = isset($_SESSION['csrf_token']) ? addslashes($_SESSION['csrf_token']) : '';

$title = 'Quản lý Phản hồi và Đánh giá';
ob_start();
?>

<!-- Thêm jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<style>
    .form-group {
        margin-bottom: 15px;
    }

    .form-group label {
        font-weight: 500;
    }

    #feedback-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }

    #feedback-table th, #feedback-table td {
        border: 1px solid #ddd;
        padding: 8px;
        text-align: left;
    }

    #feedback-table th {
        background-color: #f2f2f2;
    }

    #submit-feedback-form {
        display: none;
        background-color: #f9f9f9;
        padding: 20px;
        border: 1px solid #ddd;
        border-radius: 5px;
        margin-top: 20px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    #submit-feedback-form.active {
        display: block;
    }

    textarea {
        width: 100%;
        min-height: 100px;
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const submitFeedbackBtn = document.getElementById('submit-feedback-btn');
        const submitFeedbackForm = document.getElementById('submit-feedback-form');

        if (submitFeedbackBtn) {
            submitFeedbackBtn.addEventListener('click', function() {
                submitFeedbackForm.classList.toggle('active');
                document.getElementById('appointment_id').value = '';
                document.getElementById('service_rating').value = '';
                document.getElementById('staff_rating').value = '';
                document.getElementById('ambiance_rating').value = '';
                document.getElementById('comments').value = '';
            });
        }

        const cancelSubmitFeedbackBtn = document.getElementById('cancel-submit-feedback-btn');
        if (cancelSubmitFeedbackBtn) {
            cancelSubmitFeedbackBtn.addEventListener('click', function() {
                submitFeedbackForm.classList.remove('active');
            });
        }

        const submitFeedbackFormSubmit = document.getElementById('submit-feedback-form-submit');
        if (submitFeedbackFormSubmit) {
            submitFeedbackFormSubmit.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(document.getElementById('submit-feedback-form-submit'));
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                })
                .then(response => {
                    if (!response.ok) throw new Error('Network response was not ok');
                    return response.json();
                })
                .then(data => {
                    if (data.message) alert(data.message);
                    if (data.error) alert(data.error);
                    if (data.csrf_token) document.querySelector('input[name="csrf_token"]').value = data.csrf_token;
                    window.location.reload();
                })
                .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
            });
        }

        document.querySelectorAll('.send-offer-btn').forEach(button => {
            button.addEventListener('click', function() {
                const feedbackId = this.getAttribute('data-feedback-id');
                const customerId = this.getAttribute('data-customer-id');
                if (confirm('Bạn có chắc muốn gửi quà cho khách hàng này?')) {
                    const formData = new FormData();
                    formData.append('action', 'send_offer');
                    formData.append('feedback_id', feedbackId);
                    formData.append('customer_id', customerId);
                    formData.append('csrf_token', '<?php echo htmlspecialchars($csrf_token); ?>');
                    fetch(window.location.href, {
                        method: 'POST',
                        body: formData,
                        headers: {'X-Requested-With': 'XMLHttpRequest'}
                    })
                    .then(response => {
                        if (!response.ok) throw new Error('Network response was not ok');
                        return response.json();
                    })
                    .then(data => {
                        if (data.message) alert(data.message);
                        if (data.error) alert(data.error);
                        if (data.csrf_token) document.querySelector('input[name="csrf_token"]').value = data.csrf_token;
                        window.location.reload();
                    })
                    .catch(error => alert('Đã xảy ra lỗi: ' + error.message));
                }
            });
        });
    });
</script>

<div class="container mt-4">
    <?php if (!empty($data['message'])): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($data['message']); ?></div>
    <?php endif; ?>
    <?php if (!empty($data['error'])): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($data['error']); ?></div>
    <?php endif; ?>

    <h2><i class="fas fa-comments me-2"></i> Quản lý Phản hồi và Đánh giá</h2>

    <div class="mb-4">
        <button class="btn btn-primary" id="submit-feedback-btn"><i class="fas fa-comment-dots"></i> Gửi Phản hồi</button>
    </div>

    <div id="submit-feedback-form">
        <h4>Gửi Phản hồi Khách hàng</h4>
        <form id="submit-feedback-form-submit" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="action" value="submit_feedback">

            <div class="form-group">
                <label for="appointment_id">Lịch hẹn:</label>
                <select class="form-control" id="appointment_id" name="appointment_id" required>
                    <option value="">Chọn lịch hẹn</option>
                    <?php foreach ($appointments as $appointment_id => $appointment_info): ?>
                        <option value="<?php echo htmlspecialchars($appointment_id); ?>">
                            <?php echo htmlspecialchars($appointment_info); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="service_rating">Chất lượng dịch vụ (1-5 sao):</label>
                <select class="form-control" id="service_rating" name="service_rating" required>
                    <option value="">Chọn số sao</option>
                    <option value="1">1 sao</option>
                    <option value="2">2 sao</option>
                    <option value="3">3 sao</option>
                    <option value="4">4 sao</option>
                    <option value="5">5 sao</option>
                </select>
            </div>

            <div class="form-group">
                <label for="staff_rating">Nhân viên (1-5 sao):</label>
                <select class="form-control" id="staff_rating" name="staff_rating" required>
                    <option value="">Chọn số sao</option>
                    <option value="1">1 sao</option>
                    <option value="2">2 sao</option>
                    <option value="3">3 sao</option>
                    <option value="4">4 sao</option>
                    <option value="5">5 sao</option>
                </select>
            </div>

            <div class="form-group">
                <label for="ambiance_rating">Không gian SPA (1-5 sao):</label>
                <select class="form-control" id="ambiance_rating" name="ambiance_rating" required>
                    <option value="">Chọn số sao</option>
                    <option value="1">1 sao</option>
                    <option value="2">2 sao</option>
                    <option value="3">3 sao</option>
                    <option value="4">4 sao</option>
                    <option value="5">5 sao</option>
                </select>
            </div>

            <div class="form-group">
                <label for="comments">Nhận xét:</label>
                <textarea class="form-control" id="comments" name="comments" placeholder="Nhập nhận xét của bạn..."></textarea>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-save"></i> Gửi Phản hồi</button>
                <button type="button" class="btn btn-secondary" id="cancel-submit-feedback-btn">Hủy</button>
            </div>
        </form>
    </div>

    <div id="feedback-container">
        <table id="feedback-table">
            <thead>
                <tr>
                    <th>Mã Phản hồi</th>
                    <th>Lịch hẹn</th>
                    <th>Khách hàng</th>
                    <th>Nhân viên</th>
                    <th>Chất lượng dịch vụ</th>
                    <th>Nhân viên</th>
                    <th>Không gian SPA</th>
                    <th>Nhận xét</th>
                    <th>Ngày gửi</th>
                    <th>Hành động</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($feedbacks)): ?>
                    <?php foreach ($feedbacks as $feedback): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($feedback['feedback_id']); ?></td>
                            <td><?php echo htmlspecialchars($feedback['appointment_id']); ?></td>
                            <td><?php echo htmlspecialchars($feedback['customer_name']); ?></td>
                            <td><?php echo htmlspecialchars($feedback['employee_name'] ?? 'Chưa xác định'); ?></td>
                            <td><?php echo htmlspecialchars($feedback['service_rating']); ?> sao</td>
                            <td><?php echo htmlspecialchars($feedback['staff_rating']); ?> sao</td>
                            <td><?php echo htmlspecialchars($feedback['ambiance_rating']); ?> sao</td>
                            <td><?php echo htmlspecialchars($feedback['comments']); ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($feedback['created_at'])); ?></td>
                            <td>
                                <button class="btn btn-success btn-sm send-offer-btn" 
                                        data-feedback-id="<?php echo htmlspecialchars($feedback['feedback_id']); ?>"
                                        data-customer-id="<?php echo htmlspecialchars($feedback['customer_id']); ?>">
                                    <i class="fas fa-gift"></i> Gửi Quà
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10">Không có phản hồi nào.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>
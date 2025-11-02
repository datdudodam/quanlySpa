<?php
// Đảm bảo BASE_URL được định nghĩa bằng cách include config.php
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../../config/config.php';
}
if (!isset($_SESSION)) {
    session_start();
}

// Hàm render menu theo vai trò
function renderSidebarMenu($role) {
    $menu = [];
    // Menu cho từng vai trò
    if ($role === 'admin') {
        $menu[] = ['url' => BASE_URL . '/index.php', 'icon' => 'fas fa-home', 'text' => 'Trang chủ Admin', 'active' => basename($_SERVER['PHP_SELF']) == 'index.php'];
        $menu[] = ['url' => BASE_URL . '/views/spa_management.php', 'icon' => 'fas fa-store', 'text' => 'Quản lý SPA', 'active' => basename($_SERVER['PHP_SELF']) == 'spa_management.php'];
    } elseif ($role === 'manager') {
        $menu[] = ['url' => BASE_URL . '/views/branch_manager_dashboard.php', 'icon' => 'fas fa-home', 'text' => 'Trang chủ', 'active' => basename($_SERVER['PHP_SELF']) == 'branch_manager_dashboard.php'];
    } elseif ($role === 'receptionist') {
        $menu[] = ['url' => BASE_URL . '/views/receptionist_dashboard.php', 'icon' => 'fas fa-home', 'text' => 'Trang chủ Lễ tân', 'active' => basename($_SERVER['PHP_SELF']) == 'receptionist_dashboard.php'];
    } elseif ($role === 'storekeeper') {
        $menu[] = ['url' => BASE_URL . '/views/storekeeper_dashboard.php', 'icon' => 'fas fa-home', 'text' => 'Trang chủ Thủ kho', 'active' => basename($_SERVER['PHP_SELF']) == 'storekeeper_dashboard.php'];
    }

    // Menu chung hoặc tùy chỉnh theo vai trò
    if ($role === 'admin' || $role === 'manager') {
        $menu[] = ['url' => BASE_URL . '/views/customer_management.php', 'icon' => 'fas fa-users', 'text' => 'Quản lý khách hàng', 'active' => basename($_SERVER['PHP_SELF']) == 'customer_management.php'];
        $menu[] = ['url' => BASE_URL . '/views/service_management.php', 'icon' => 'fas fa-spa', 'text' => 'Quản lý dịch vụ', 'active' => basename($_SERVER['PHP_SELF']) == 'service_management.php'];
        $menu[] = ['url' => BASE_URL . '/views/manage_service_packages.php', 'icon' => 'fas fa-box-open', 'text' => 'Quản lý gói dịch vụ', 'active' => basename($_SERVER['PHP_SELF']) == 'manage_service_packages.php'];
    }

    if ($role === 'admin' || $role === 'manager') {
        $menu[] = [
            'url' => BASE_URL . '/views/employee_management.php',
            'icon' => 'fas fa-user-tie',
            'text' => 'Quản lý Nhân viên',
            'active' => basename($_SERVER['PHP_SELF']) == 'employee_management.php',
            'submenu' => [
                ['url' => BASE_URL . '/views/employee_management.php', 'icon' => 'fas fa-list', 'text' => 'Danh sách Nhân viên', 'active' => basename($_SERVER['PHP_SELF']) == 'employee_management.php' && !in_array(basename($_SERVER['PHP_SELF']), ['shift_management.php', 'manage_leaves.php', 'manage_attendance.php'])],
                ['url' => BASE_URL . '/views/shift_management.php', 'icon' => 'fas fa-clock', 'text' => 'Quản lý ca làm', 'active' => basename($_SERVER['PHP_SELF']) == 'shift_management.php'],
                ['url' => BASE_URL . '/views/manage_leaves.php', 'icon' => 'fas fa-bed', 'text' => 'Quản lý lịch nghỉ', 'active' => basename($_SERVER['PHP_SELF']) == 'manage_leaves.php'],
                ['url' => BASE_URL . '/views/manage_attendance.php', 'icon' => 'fas fa-check', 'text' => 'Chấm công', 'active' => basename($_SERVER['PHP_SELF']) == 'manage_attendance.php'],
                ['url' => BASE_URL . '/views/assign_service.php', 'icon' => 'fas fa-list', 'text' => 'Phân công dịch vụ', 'active' => basename($_SERVER['PHP_SELF']) == 'assign_service.php' && isset($_GET['action']) && $_GET['action'] == 'assign-service'],
                ['url' => BASE_URL . '/views/appointment_schedule.php', 'icon' => 'fas fa-calendar', 'text' => 'Phân công lịch hẹn', 'active' => basename($_SERVER['PHP_SELF']) == 'appointment_schedule.php' && isset($_GET['action']) && $_GET['action'] == 'appointment-schedule'],
                ['url' => BASE_URL . '/views/salary_management.php', 'icon' => 'fas fa-money', 'text' => 'Quản lý lương', 'active' => basename($_SERVER['PHP_SELF']) == 'salary_management.php' && isset($_GET['action']) && $_GET['action'] == 'salary_management']
            ]
        ];
    }

    if ($role === 'admin' || $role === 'manager' || $role === 'receptionist') {
        $menu[] = ['url' => BASE_URL . '/views/appointment_management.php', 'icon' => 'fas fa-calendar-alt', 'text' => 'Quản lý đặt lịch', 'active' => basename($_SERVER['PHP_SELF']) == 'appointment_management.php'];
    }

    if ($role === 'admin' || $role === 'manager' || $role === 'storekeeper') {
        $menu[] = ['url' => BASE_URL . '/views/inventory_management.php', 'icon' => 'fas fa-warehouse', 'text' => 'Quản lý kho', 'active' => basename($_SERVER['PHP_SELF']) == 'inventory_management.php'];
    }

    if ($role === 'admin' || $role === 'manager') {
        $menu[] = ['url' => BASE_URL . '/views/feedback_management.php', 'icon' => 'fas fa-comment-dots', 'text' => 'Quản lý phản hồi', 'active' => basename($_SERVER['PHP_SELF']) == 'feedback_management.php'];
        $menu[] = ['url' => BASE_URL . '/views/treatment_management.php', 'icon' => 'fas fa-procedures', 'text' => 'Quản lý liệu trình', 'active' => basename($_SERVER['PHP_SELF']) == 'treatment_management.php'];
        $menu[] = ['url' => BASE_URL . '/views/report_management.php', 'icon' => 'fas fa-chart-bar', 'text' => 'Báo cáo & Thống kê', 'active' => basename($_SERVER['PHP_SELF']) == 'report_management.php'];
    }

    $menu[] = ['url' => BASE_URL . '/controllers/logout_controller.php', 'icon' => 'fas fa-sign-out-alt', 'text' => 'Đăng xuất', 'active' => basename($_SERVER['PHP_SELF']) == 'logout_controller.php', 'class' => 'mt-5'];

    return $menu;
}

$menuItems = renderSidebarMenu($_SESSION['role']);
?>

<div class="sidebar">
    <h4 class="text-white text-center mb-4">Quản lý <?php echo $_SESSION['role'] === 'admin' ? 'SPA' : ($_SESSION['role'] === 'manager' ? 'Chi nhánh' : ($_SESSION['role'] === 'receptionist' ? 'Lễ tân' : 'Thủ kho')); ?></h4>
    <?php foreach ($menuItems as $index => $item): ?>
        <?php if (isset($item['submenu'])): ?>
            <a href="<?php echo $item['url']; ?>" class="nav-link <?php echo $item['active'] ? 'active' : ''; ?>" id="employeeManagementLink_<?php echo $index; ?>" data-bs-toggle="collapse" data-bs-target="#employeeSubMenu_<?php echo $index; ?>" aria-expanded="<?php echo $item['active'] ? 'true' : 'false'; ?>" aria-controls="employeeSubMenu_<?php echo $index; ?>">
                <i class="<?php echo $item['icon']; ?> me-2"></i> <?php echo $item['text']; ?>
            </a>
            <div class="collapse <?php echo $item['active'] ? 'show' : ''; ?>" id="employeeSubMenu_<?php echo $index; ?>">
                <?php foreach ($item['submenu'] as $subItem): ?>
                    <a href="<?php echo $subItem['url']; ?>" class="dropdown-item <?php echo $subItem['active'] ? 'active' : ''; ?>" data-action="<?php echo isset($subItem['action']) ? $subItem['action'] : ''; ?>">
                        <i class="<?php echo $subItem['icon']; ?> me-2"></i> <?php echo $subItem['text']; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <a href="<?php echo $item['url']; ?>" class="<?php echo $item['active'] ? 'active' : ''; ?> <?php echo isset($item['class']) ? $item['class'] : ''; ?>">
                <i class="<?php echo $item['icon']; ?> me-2"></i> <?php echo $item['text']; ?>
            </a>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
<button class="btn btn-dark d-md-none position-absolute top-0 start-240 m-2" type="button" id="sidebarToggle">
    <i class="fas fa-bars"></i>
</button>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Xử lý nút toggle sidebar
    document.getElementById('sidebarToggle').addEventListener('click', function() {
        document.querySelector('.sidebar').classList.toggle('collapsed');
        document.querySelector('.content').classList.toggle('collapsed');
    });

    // Xử lý click cho các menu có submenu
    <?php foreach ($menuItems as $index => $item): ?>
        <?php if (isset($item['submenu'])): ?>
            const employeeLink_<?php echo $index; ?> = document.getElementById('employeeManagementLink_<?php echo $index; ?>');
            if (employeeLink_<?php echo $index; ?>) {
                employeeLink_<?php echo $index; ?>.addEventListener('click', function(e) {
                    const subMenu = document.getElementById('employeeSubMenu_<?php echo $index; ?>');
                    if (subMenu.classList.contains('show')) {
                        window.location.href = '<?php echo $item['url']; ?>';
                    }
                });
            }
        <?php endif; ?>
    <?php endforeach; ?>
});
</script>

<style>
.collapse {
    transition: all 0.3s ease;
}
.sidebar a {
    transition: background-color 0.2s ease;
}
.sidebar {
    height: 100vh;
    width: 250px;
    position: fixed;
    top: 0;
    left: 0;
    background-color: #2c3e50;
    padding-top: 20px;
    color: white;
    transition: all 0.3s;
    overflow-y: auto;
    max-height: 100vh;
    z-index: 1000;
}
.sidebar::-webkit-scrollbar {
    width: 8px;
}
.sidebar::-webkit-scrollbar-track {
    background: #34495e;
}
.sidebar::-webkit-scrollbar-thumb {
    background: #3498db;
    border-radius: 4px;
}
.sidebar a {
    color: #ecf0f1;
    padding: 15px 20px;
    text-decoration: none;
    display: block;
    font-size: 1rem;
}
.sidebar a:hover {
    background-color: #34495e;
    color: #fff;
}
.sidebar .active {
    background-color: #3498db;
    color: #fff;
}
@media (max-width: 768px) {
    .sidebar {
        width: 100%;
        height: auto;
        position: relative;
        max-height: none;
        overflow-y: visible;
    }
    .sidebar.collapsed {
        display: none;
    }
    .content.collapsed {
        margin-left: 0;
    }
}
</style>
<?php
/**
 * SmartAttend - Dynamic Navigation Header
 * Generates responsive navbar items tailored to user roles (Admin, Lecturer, Student).
 */
include_once __DIR__ . '/auth.php';

$baseUrl = get_base_url();
$current_page = basename($_SERVER['PHP_SELF']);
$user_role = $_SESSION['role'] ?? '';
$user_name = $_SESSION['user_name'] ?? 'User';
?>
<nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom shadow-sm py-3 no-print">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="<?php echo $baseUrl; ?>/index.php">
            <i class="bi bi-shield-check text-primary fs-3 me-2"></i>
            <span>SmartAttend</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <?php if ($user_role === 'admin'): ?>
                    <!-- Admin Items -->
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'dashboard.php' && strpos($_SERVER['PHP_SELF'], '/admin/') !== false ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/admin/dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'students.php' ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/admin/students.php">
                            <i class="bi bi-people me-1"></i> Students
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'lecturers.php' ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/admin/lecturers.php">
                            <i class="bi bi-person-workspace me-1"></i> Lecturers
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'courses.php' ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/admin/courses.php">
                            <i class="bi bi-book me-1"></i> Courses
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'attendance.php' && strpos($_SERVER['PHP_SELF'], '/admin/') !== false ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/admin/attendance.php">
                            <i class="bi bi-calendar-check me-1"></i> Attendance
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'settings.php' ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/admin/settings.php">
                            <i class="bi bi-sliders me-1"></i> Settings
                        </a>
                    </li>

                <?php elseif ($user_role === 'lecturer'): ?>
                    <!-- Lecturer Items -->
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'dashboard.php' && strpos($_SERVER['PHP_SELF'], '/lecturer/') !== false ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/lecturer/dashboard.php">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'session.php' ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/lecturer/session.php">
                            <i class="bi bi-camera me-1"></i> Scan Attendance
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'attendance.php' && strpos($_SERVER['PHP_SELF'], '/lecturer/') !== false ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/lecturer/attendance.php">
                            <i class="bi bi-calendar-check me-1"></i> Correction Logs
                        </a>
                    </li>

                <?php elseif ($user_role === 'student'): ?>
                    <!-- Student Items -->
                    <li class="nav-item">
                        <a class="nav-link <?php echo $current_page === 'dashboard.php' && strpos($_SERVER['PHP_SELF'], '/student/') !== false ? 'active' : ''; ?>" href="<?php echo $baseUrl; ?>/student/dashboard.php">
                            <i class="bi bi-person-badge me-1"></i> My Portal
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
            
            <div class="d-flex align-items-center">
                <div class="dropdown">
                    <button class="btn btn-outline-primary dropdown-toggle d-flex align-items-center" type="button" id="userMenuButton" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle me-1"></i>
                        <span><?php echo htmlspecialchars($user_name); ?></span>
                        <span class="badge bg-secondary ms-2 text-uppercase" style="font-size: 0.65rem;"><?php echo htmlspecialchars($user_role); ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" aria-labelledby="userMenuButton">
                        <li>
                            <a class="dropdown-item text-danger d-flex align-items-center" href="<?php echo $baseUrl; ?>/index.php?logout=1">
                                <i class="bi bi-box-arrow-right me-2"></i> Sign Out
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>

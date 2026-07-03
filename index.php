<?php
/**
 * SmartAttend - Login & Gateway Router
 * Authenticates users (Administrators, Lecturers, Students) and directs 
 * them to their respective panels.
 */

// If database configuration does not exist, redirect to installer
$configFile = __DIR__ . '/includes/db.php';
if (!file_exists($configFile)) {
    header("Location: install.php");
    exit;
}

include_once __DIR__ . '/includes/auth.php';

if (!defined('DB_INSTALLED') || DB_INSTALLED !== true) {
    header("Location: install.php");
    exit;
}

// 1. LOGOUT PROCESSOR
if (isset($_GET['logout']) && $_GET['logout'] == 1) {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    
    // Restart session to store logout notification
    session_start();
    set_flash_message('success', 'You have been signed out successfully.');
    header("Location: index.php");
    exit;
}

// 2. LOGGED IN USER REDIRECTOR
if (is_logged_in()) {
    $role = $_SESSION['role'];
    if ($role === 'admin') {
        header("Location: admin/dashboard.php");
    } elseif ($role === 'lecturer') {
        header("Location: lecturer/dashboard.php");
    } elseif ($role === 'student') {
        header("Location: student/dashboard.php");
    }
    exit;
}

// 3. LOGIN REQUEST PROCESSOR
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {
    // Validate CSRF
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrfToken)) {
        $loginError = 'Security validation failed (CSRF). Please reload and try again.';
    } else {
        $role = sanitize($_POST['role']);
        $username = sanitize($_POST['username']);
        $password = $_POST['password'];

        if (empty($role) || empty($username) || empty($password)) {
            $loginError = 'Please fill out all login fields.';
        } else {
            try {
                // Fetch user dynamically (support both username and Staff/Matric ID inputs)
                if ($role === 'lecturer') {
                    $stmt = $pdo->prepare("
                        SELECT u.* FROM `users` u
                        LEFT JOIN `lecturers` l ON u.reference_id = l.id
                        WHERE (u.username = ? OR l.staff_id = ?) AND u.role = 'lecturer' LIMIT 1
                    ");
                    $stmt->execute([$username, $username]);
                } elseif ($role === 'student') {
                    $stmt = $pdo->prepare("
                        SELECT u.* FROM `users` u
                        LEFT JOIN `students` s ON u.reference_id = s.id
                        WHERE (u.username = ? OR s.matric_number = ?) AND u.role = 'student' LIMIT 1
                    ");
                    $stmt->execute([$username, $username]);
                } else {
                    $stmt = $pdo->prepare("SELECT * FROM `users` WHERE `username` = ? AND `role` = ? LIMIT 1");
                    $stmt->execute([$username, $role]);
                }
                
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    // Match found! Load session parameters
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['reference_id'] = $user['reference_id'];

                    // Fetch profile name depending on role
                    if ($role === 'admin') {
                        $_SESSION['user_name'] = 'System Administrator';
                    } elseif ($role === 'lecturer') {
                        $profileStmt = $pdo->prepare("SELECT `name` FROM `lecturers` WHERE `id` = ? LIMIT 1");
                        $profileStmt->execute([$user['reference_id']]);
                        $profile = $profileStmt->fetch();
                        $_SESSION['user_name'] = $profile['name'] ?? 'Lecturer';
                    } elseif ($role === 'student') {
                        $profileStmt = $pdo->prepare("SELECT `name` FROM `students` WHERE `id` = ? LIMIT 1");
                        $profileStmt->execute([$user['reference_id']]);
                        $profile = $profileStmt->fetch();
                        $_SESSION['user_name'] = $profile['name'] ?? 'Student';
                    }

                    // Redirect to appropriate dashboard
                    if ($role === 'admin') {
                        header("Location: admin/dashboard.php");
                    } elseif ($role === 'lecturer') {
                        header("Location: lecturer/dashboard.php");
                    } elseif ($role === 'student') {
                        header("Location: student/dashboard.php");
                    }
                    exit;
                } else {
                    $loginError = 'Invalid credentials or matching role not found.';
                }
            } catch (PDOException $e) {
                $loginError = 'Server authentication error: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'SmartAttend - Sign In';
include_once __DIR__ . '/includes/header.php';
?>

<div class="row">
    <div class="col-md-6 offset-md-3">
        <!-- Install PWA Button Prompt (Appears if supported and not installed) -->
        <div id="pwaInstallBtn" class="alert alert-info shadow-sm align-items-center justify-content-between" style="display: none; margin-bottom: 20px;">
            <div class="d-flex align-items-center">
                <i class="bi bi-download fs-4 me-2"></i>
                <div>
                    <strong>Install SmartAttend</strong>
                    <div style="font-size: 0.85rem;">Install this web portal on your mobile or desktop home screen.</div>
                </div>
            </div>
            <button class="btn btn-primary btn-sm px-3 mt-2 mt-sm-0 w-auto">Install</button>
        </div>

        <!-- Login Card -->
        <div class="card border border-light shadow py-2" style="border-radius: 12px;">
            <div class="card-body p-4">
                <div class="text-center mb-4">
                    <i class="bi bi-shield-check text-primary" style="font-size: 3rem;"></i>
                    <h2 class="mt-2 font-weight-bold">SmartAttend Access</h2>
                    <p class="text-muted">Federal Polytechnic Nekede, Owerri Portal</p>
                </div>

                <?php if (!empty($loginError)): ?>
                    <div class="alert alert-danger shadow-sm">
                        <i class="bi bi-exclamation-octagon-fill me-2"></i>
                        <?php echo htmlspecialchars($loginError); ?>
                    </div>
                <?php endif; ?>

                <!-- Role Selector Tabs -->
                <ul class="nav nav-pills nav-fill mb-4 p-1 bg-light rounded" id="roleTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active font-weight-semibold" id="student-tab" data-role="student" type="button" role="tab">
                            <i class="bi bi-people me-1"></i> Student
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link font-weight-semibold" id="lecturer-tab" data-role="lecturer" type="button" role="tab">
                            <i class="bi bi-person-workspace me-1"></i> Lecturer
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link font-weight-semibold" id="admin-tab" data-role="admin" type="button" role="tab">
                            <i class="bi bi-shield-lock me-1"></i> Admin
                        </button>
                    </li>
                </ul>

                <!-- Login Form -->
                <form action="index.php" method="POST" id="loginForm">
                    <?php echo csrf_input(); ?>
                    <input type="hidden" name="role" id="userRoleInput" value="student">
                    
                    <div class="form-group mb-3">
                        <label for="usernameInput" class="form-label" id="usernameLabel">Matric Number</label>
                        <input type="text" class="form-control form-control-lg border-light shadow-sm" style="background-color:#f8fafc;" id="usernameInput" name="username" placeholder="FPN/ND/..." required>
                    </div>
                    
                    <div class="form-group mb-4">
                        <label for="passwordInput" class="form-label">Password</label>
                        <input type="password" class="form-control form-control-lg border-light shadow-sm" style="background-color:#f8fafc;" id="passwordInput" name="password" placeholder="••••••••" required>
                    </div>

                    <button type="submit" name="login_submit" class="btn btn-primary btn-lg w-100 py-3 shadow-sm">
                        Sign In <i class="bi bi-arrow-right-short ms-1"></i>
                    </button>
                </form>
            </div>
        </div>


    </div>
</div>

<script>
    // Manage dynamic tab selection inputs
    document.querySelectorAll('#roleTabs button').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            // Switch active tab design
            document.querySelectorAll('#roleTabs button').forEach(btn => btn.classList.remove('active'));
            this.classList.add('active');

            const selectedRole = this.getAttribute('data-role');
            document.getElementById('userRoleInput').value = selectedRole;

            // Adjust placeholders based on active roles
            const usernameLabel = document.getElementById('usernameLabel');
            const usernameInput = document.getElementById('usernameInput');
            
            if (selectedRole === 'student') {
                usernameLabel.textContent = 'Matric Number / Username';
                usernameInput.placeholder = 'e.g. FPN/ND/... or username';
            } else if (selectedRole === 'lecturer') {
                usernameLabel.textContent = 'Staff ID / Username';
                usernameInput.placeholder = 'e.g. STF/... or username';
            } else if (selectedRole === 'admin') {
                usernameLabel.textContent = 'Administrator Username';
                usernameInput.placeholder = 'admin';
            }
        });
    });
</script>

<?php include_once __DIR__ . '/includes/footer.php'; ?>

<?php
/**
 * SmartAttend - System Configuration Settings
 * Allows the administrator to dynamically customize the School Name, 
 * Department, Academic Session, and Semester configurations.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$errors = [];
$successMsg = '';

// Load current settings
$settings = get_system_settings();

// ---------------------------------------------------------
// 1. SAVE SETTINGS SUBMIT HANDLER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token validation failed (CSRF).';
    } else {
        $school_name = trim(sanitize($_POST['school_name'] ?? ''));
        $department = trim(sanitize($_POST['department'] ?? ''));
        $session = trim(sanitize($_POST['session'] ?? ''));
        $semester = trim(sanitize($_POST['semester'] ?? ''));

        if (empty($school_name) || empty($department) || empty($session) || empty($semester)) {
            $errors[] = 'All configuration fields are required.';
        }

        if (empty($errors)) {
            $settingsData = [
                'school_name' => $school_name,
                'department' => $department,
                'session' => $session,
                'semester' => $semester
            ];

            $settingsFile = __DIR__ . '/../includes/settings.json';
            if (file_put_contents($settingsFile, json_encode($settingsData, JSON_PRETTY_PRINT)) !== false) {
                set_flash_message('success', 'System configurations updated successfully.');
                header("Location: settings.php");
                exit;
            } else {
                $errors[] = 'Failed to write configurations to disk. Verify folder permissions.';
            }
        }
    }
}

$pageTitle = 'SmartAttend - Configuration Settings';
include_once __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Configuration Settings</li>
        </ol>
    </nav>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm col-md-8 offset-md-2 mb-4">
        <ul class="mb-0">
            <?php foreach ($errors as $err): ?>
                <li><?php echo htmlspecialchars($err); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- Settings Edit Panel -->
<div class="row">
    <div class="col-md-8 offset-md-2">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3">
                <h5 class="card-title mb-0"><i class="bi bi-sliders text-primary me-2"></i>Configure Portal Parameters</h5>
            </div>
            <div class="card-body p-4">
                <form action="settings.php" method="POST">
                    <?php echo csrf_input(); ?>

                    <div class="mb-3">
                        <label for="school_name" class="form-label fw-semibold">Institution / School Name</label>
                        <input type="text" class="form-control" id="school_name" name="school_name" value="<?php echo htmlspecialchars($settings['school_name']); ?>" required>
                        <small class="text-muted">E.g., Federal Polytechnic Nekede, Owerri</small>
                    </div>

                    <div class="mb-3">
                        <label for="department" class="form-label fw-semibold">Academic Department</label>
                        <input type="text" class="form-control" id="department" name="department" value="<?php echo htmlspecialchars($settings['department']); ?>" required>
                        <small class="text-muted">E.g., Department of Computer Science</small>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label for="session" class="form-label fw-semibold">Academic Session</label>
                            <input type="text" class="form-control" id="session" name="session" placeholder="e.g. 2025/2026" value="<?php echo htmlspecialchars($settings['session']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="semester" class="form-label fw-semibold">Current Semester</label>
                            <select class="form-select" id="semester" name="semester" required>
                                <option value="First Semester" <?php echo $settings['semester'] === 'First Semester' ? 'selected' : ''; ?>>First Semester</option>
                                <option value="Second Semester" <?php echo $settings['semester'] === 'Second Semester' ? 'selected' : ''; ?>>Second Semester</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" name="save_settings" class="btn btn-primary w-100 py-3 fw-semibold shadow-sm">
                        <i class="bi bi-save me-1"></i> Save Configurations
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

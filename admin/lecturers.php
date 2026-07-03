<?php
/**
 * SmartAttend - Lecturer Management (CRUD)
 * Handles lecturer profiling, linking staff IDs to credential tables, 
 * editing profile scopes, and deleting accounts.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$action = isset($_GET['action']) ? sanitize($_GET['action']) : 'list';
$lecturerId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$errors = [];
$successMsg = '';

// ---------------------------------------------------------
// 1. ADD / EDIT PROCESSOR
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['add', 'edit'])) {
    // Validate CSRF
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token validation failed (CSRF).';
    } else {
        $staff_id = trim(sanitize($_POST['staff_id']));
        $name = trim(sanitize($_POST['name']));
        $department = trim(sanitize($_POST['department']));
        $email = trim(sanitize($_POST['email']));
        $phone = trim(sanitize($_POST['phone']));
        $username = trim(sanitize($_POST['username']));
        $password = $_POST['password'];

        if (empty($staff_id) || empty($name) || empty($department) || empty($email) || empty($phone) || empty($username)) {
            $errors[] = 'All fields except password are required.';
        }

        if ($action === 'add' && empty($password)) {
            $errors[] = 'Password is required for new accounts.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                if ($action === 'add') {
                    // Check duplicate Staff ID or Username
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `lecturers` WHERE `staff_id` = ?");
                    $stmt->execute([$staff_id]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception("Staff ID '$staff_id' is already registered.");
                    }

                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `users` WHERE `username` = ?");
                    $stmt->execute([$username]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception("Username '$username' is already taken.");
                    }

                    // 1. Insert Profile
                    $stmt = $pdo->prepare("INSERT INTO `lecturers` (`staff_id`, `name`, `department`, `email`, `phone`) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$staff_id, $name, $department, $email, $phone]);
                    $newLecturerId = $pdo->lastInsertId();

                    // 2. Insert Login Credentials
                    $hashedPass = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("INSERT INTO `users` (`username`, `password`, `role`, `reference_id`) VALUES (?, ?, 'lecturer', ?)");
                    $stmt->execute([$username, $hashedPass, $newLecturerId]);

                    $successMsg = 'Lecturer account successfully created.';
                } else {
                    // Edit action
                    // Verify lecturer exists
                    $stmt = $pdo->prepare("SELECT * FROM `lecturers` WHERE `id` = ?");
                    $stmt->execute([$lecturerId]);
                    $lecturer = $stmt->fetch();
                    if (!$lecturer) {
                        throw new Exception("Target Lecturer profile not found.");
                    }

                    // Check duplicate Staff ID in other records
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `lecturers` WHERE `staff_id` = ? AND `id` != ?");
                    $stmt->execute([$staff_id, $lecturerId]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception("Staff ID '$staff_id' is already registered on another account.");
                    }

                    // 1. Update Profile
                    $stmt = $pdo->prepare("UPDATE `lecturers` SET `staff_id` = ?, `name` = ?, `department` = ?, `email` = ?, `phone` = ? WHERE `id` = ?");
                    $stmt->execute([$staff_id, $name, $department, $email, $phone, $lecturerId]);

                    // 2. Update User credentials (username update)
                    $stmt = $pdo->prepare("SELECT `id` FROM `users` WHERE `role` = 'lecturer' AND `reference_id` = ? LIMIT 1");
                    $stmt->execute([$lecturerId]);
                    $userId = $stmt->fetchColumn();

                    if ($userId) {
                        // Check duplicate username in other accounts
                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `users` WHERE `username` = ? AND `id` != ?");
                        $stmt->execute([$username, $userId]);
                        if ($stmt->fetchColumn() > 0) {
                            throw new Exception("Username '$username' is already taken.");
                        }

                        if (!empty($password)) {
                            // Update both username and password
                            $hashedPass = password_hash($password, PASSWORD_BCRYPT);
                            $stmt = $pdo->prepare("UPDATE `users` SET `username` = ?, `password` = ? WHERE `id` = ?");
                            $stmt->execute([$username, $hashedPass, $userId]);
                        } else {
                            // Update username only
                            $stmt = $pdo->prepare("UPDATE `users` SET `username` = ? WHERE `id` = ?");
                            $stmt->execute([$username, $userId]);
                        }
                    }

                    $successMsg = 'Lecturer profile successfully updated.';
                }

                $pdo->commit();
                set_flash_message('success', $successMsg);
                header("Location: lecturers.php");
                exit;

            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = $e->getMessage();
            }
        }
    }
}

// ---------------------------------------------------------
// 2. DELETE PROCESSOR
// ---------------------------------------------------------
if ($action === 'delete' && $lecturerId > 0) {
    try {
        $pdo->beginTransaction();

        // Remove from users login details
        $stmt = $pdo->prepare("DELETE FROM `users` WHERE `role` = 'lecturer' AND `reference_id` = ?");
        $stmt->execute([$lecturerId]);

        // Remove profile details
        $stmt = $pdo->prepare("DELETE FROM `lecturers` WHERE `id` = ?");
        $stmt->execute([$lecturerId]);

        $pdo->commit();
        set_flash_message('success', 'Lecturer account deleted successfully.');
    } catch (PDOException $e) {
        $pdo->rollBack();
        set_flash_message('danger', 'Failed to delete lecturer: ' . $e->getMessage());
    }
    header("Location: lecturers.php");
    exit;
}

$pageTitle = 'SmartAttend - Manage Lecturers';
include_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Lecturers</li>
        </ol>
    </nav>
    <?php if ($action === 'list'): ?>
        <a href="lecturers.php?action=add" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
            <i class="bi bi-plus-lg me-1"></i> Add Lecturer
        </a>
    <?php else: ?>
        <a href="lecturers.php" class="btn btn-outline-secondary btn-sm px-3 fw-semibold">
            <i class="bi bi-arrow-left me-1"></i> Back to List
        </a>
    <?php endif; ?>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger shadow-sm">
        <ul class="mb-0">
            <?php foreach ($errors as $err): ?>
                <li><?php echo htmlspecialchars($err); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- ---------------------------------------------------------
     SUB-VIEW: ADD / EDIT FORM
     --------------------------------------------------------- -->
<?php if (in_array($action, ['add', 'edit'])): 
    $formTitle = 'Register New Lecturer';
    $formData = [
        'staff_id' => '', 'name' => '', 'department' => '', 
        'email' => '', 'phone' => '', 'username' => ''
    ];

    if ($action === 'edit' && $lecturerId > 0) {
        $formTitle = 'Edit Lecturer Profile';
        try {
            $stmt = $pdo->prepare("
                SELECT l.*, u.username 
                FROM `lecturers` l 
                LEFT JOIN `users` u ON u.role = 'lecturer' AND u.reference_id = l.id 
                WHERE l.id = ? LIMIT 1
            ");
            $stmt->execute([$lecturerId]);
            $res = $stmt->fetch();
            if ($res) {
                $formData = $res;
            }
        } catch (PDOException $e) {
            echo '<div class="alert alert-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    }
?>
    <div class="row">
        <div class="col-md-8 offset-md-2">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="card-title mb-0"><?php echo htmlspecialchars($formTitle); ?></h5>
                </div>
                <div class="card-body p-4">
                    <form action="lecturers.php?action=<?php echo $action; ?>&id=<?php echo $lecturerId; ?>" method="POST">
                        <?php echo csrf_input(); ?>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="staff_id" class="form-label">Staff ID</label>
                                <input type="text" class="form-control" id="staff_id" name="staff_id" value="<?php echo htmlspecialchars($formData['staff_id']); ?>" placeholder="STF/..." required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="name" class="form-label">Full Name</label>
                                <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($formData['name']); ?>" placeholder="e.g. Dr. Arthur Uzoma" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="department" class="form-label">Department</label>
                                <input type="text" class="form-control" id="department" name="department" value="<?php echo htmlspecialchars($formData['department']); ?>" placeholder="e.g. Computer Science" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($formData['phone']); ?>" placeholder="e.g. 08012345678" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($formData['email']); ?>" placeholder="lecturer@poly.edu.ng" required>
                        </div>

                        <hr class="my-4">
                        <h6 class="text-primary mb-3">System Access Details</h6>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="username" class="form-label">Username</label>
                                <input type="text" class="form-control" id="username" name="username" value="<?php echo htmlspecialchars($formData['username']); ?>" placeholder="e.g. arthur_uzoma" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="password" class="form-label">Password <?php echo $action === 'edit' ? '<small class="text-muted">(Leave blank to keep current)</small>' : ''; ?></label>
                                <input type="password" class="form-control" id="password" name="password" placeholder="••••••••" <?php echo $action === 'add' ? 'required' : ''; ?>>
                            </div>
                        </div>

                        <div class="mt-4 text-end">
                            <button type="submit" class="btn btn-primary px-4 fw-semibold w-auto">Save Account Details</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

<!-- ---------------------------------------------------------
     SUB-VIEW: LIST VIEW
     --------------------------------------------------------- -->
<?php else: ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom py-3">
            <h5 class="card-title mb-0">Lecturers Registry</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive border-0 shadow-none m-0">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Staff ID</th>
                            <th>Full Name</th>
                            <th>Department</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        try {
                            $q = $pdo->query("SELECT * FROM `lecturers` ORDER BY `name` ASC");
                            $lecturers = $q->fetchAll();

                            if (empty($lecturers)) {
                                echo '<tr>
                                        <td colspan="6" class="text-center text-muted py-5">
                                            <i class="bi bi-people fs-2 d-block mb-2"></i>
                                            No lecturer profiles registered in the system.
                                        </td>
                                      </tr>';
                            } else {
                                foreach ($lecturers as $row) {
                                    echo '<tr>
                                            <td class="fw-semibold">' . htmlspecialchars($row['staff_id']) . '</td>
                                            <td>' . htmlspecialchars($row['name']) . '</td>
                                            <td>' . htmlspecialchars($row['department']) . '</td>
                                            <td>' . htmlspecialchars($row['email']) . '</td>
                                            <td>' . htmlspecialchars($row['phone']) . '</td>
                                            <td class="text-end">
                                                <a href="lecturers.php?action=edit&id=' . $row['id'] . '" class="btn btn-outline-primary btn-sm me-1" title="Edit Profile">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <a href="lecturers.php?action=delete&id=' . $row['id'] . '" class="btn btn-outline-danger btn-sm" onclick="return confirm(\'Warning: Deleting this account will permanently clear this lecturer\\\'s profile, log data, and courses relation. Continue?\')" title="Delete Account">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </td>
                                          </tr>';
                                }
                            }
                        } catch (PDOException $e) {
                            echo '<tr><td colspan="6" class="text-center text-danger py-4">Error loading records: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

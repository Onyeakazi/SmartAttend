<?php
/**
 * SmartAttend - Course Registry Management (CRUD)
 * Handles course definitions, assigning courses to multiple lecturers via 
 * relational mapping tables, editing details, and handling deletions.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$action = isset($_GET['action']) ? sanitize($_GET['action']) : 'list';
$courseId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$errors = [];
$successMsg = '';

// ---------------------------------------------------------
// 1. ADD / EDIT PROCESSOR
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['add', 'edit'])) {
    // Validate CSRF
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security validation failed (CSRF).';
    } else {
        $course_code = strtoupper(trim(sanitize($_POST['course_code'])));
        $course_title = trim(sanitize($_POST['course_title']));
        $course_unit = (int)($_POST['course_unit'] ?? 0);
        $assigned_lecturers = $_POST['lecturers'] ?? []; // Array of lecturer IDs

        if (empty($course_code) || empty($course_title) || $course_unit <= 0) {
            $errors[] = 'All course registry fields are required. Course unit must be greater than 0.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                if ($action === 'add') {
                    // Check duplicate Code
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `courses` WHERE `course_code` = ?");
                    $stmt->execute([$course_code]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception("Course Code '$course_code' is already registered.");
                    }

                    // 1. Insert Course
                    $stmt = $pdo->prepare("INSERT INTO `courses` (`course_code`, `course_title`, `course_unit`) VALUES (?, ?, ?)");
                    $stmt->execute([$course_code, $course_title, $course_unit]);
                    $newCourseId = $pdo->lastInsertId();

                    // 2. Map Lecturer assignments
                    if (!empty($assigned_lecturers)) {
                        $mapStmt = $pdo->prepare("INSERT INTO `lecturer_courses` (`lecturer_id`, `course_id`) VALUES (?, ?)");
                        foreach ($assigned_lecturers as $lId) {
                            $mapStmt->execute([(int)$lId, $newCourseId]);
                        }
                    }

                    $successMsg = "Course '$course_code' successfully added to the registry.";
                } else {
                    // Edit Course
                    $stmt = $pdo->prepare("SELECT * FROM `courses` WHERE `id` = ?");
                    $stmt->execute([$courseId]);
                    $course = $stmt->fetch();
                    if (!$course) {
                        throw new Exception("Target Course not found.");
                    }

                    // Check duplicate Code in other records
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `courses` WHERE `course_code` = ? AND `id` != ?");
                    $stmt->execute([$course_code, $courseId]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception("Course Code '$course_code' is already registered on another course.");
                    }

                    // 1. Update Course details
                    $stmt = $pdo->prepare("UPDATE `courses` SET `course_code` = ?, `course_title` = ?, `course_unit` = ? WHERE `id` = ?");
                    $stmt->execute([$course_code, $course_title, $course_unit, $courseId]);

                    // 2. Refresh mappings
                    $stmt = $pdo->prepare("DELETE FROM `lecturer_courses` WHERE `course_id` = ?");
                    $stmt->execute([$courseId]);

                    if (!empty($assigned_lecturers)) {
                        $mapStmt = $pdo->prepare("INSERT INTO `lecturer_courses` (`lecturer_id`, `course_id`) VALUES (?, ?)");
                        foreach ($assigned_lecturers as $lId) {
                            $mapStmt->execute([(int)$lId, $courseId]);
                        }
                    }

                    $successMsg = "Course details updated successfully.";
                }

                $pdo->commit();
                set_flash_message('success', $successMsg);
                header("Location: courses.php");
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
if ($action === 'delete' && $courseId > 0) {
    try {
        // Mappings in lecturer_courses and sessions will be deleted via ON DELETE CASCADE
        $stmt = $pdo->prepare("DELETE FROM `courses` WHERE `id` = ?");
        $stmt->execute([$courseId]);

        set_flash_message('success', 'Course successfully removed from registry.');
    } catch (PDOException $e) {
        set_flash_message('danger', 'Failed to delete course: ' . $e->getMessage());
    }
    header("Location: courses.php");
    exit;
}

$pageTitle = 'SmartAttend - Manage Courses';
include_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Courses</li>
        </ol>
    </nav>
    <?php if ($action === 'list'): ?>
        <a href="courses.php?action=add" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
            <i class="bi bi-plus-lg me-1"></i> Add Course
        </a>
    <?php else: ?>
        <a href="courses.php" class="btn btn-outline-secondary btn-sm px-3 fw-semibold">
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
    $formTitle = 'Register New Course';
    $formData = ['course_code' => '', 'course_title' => '', 'course_unit' => ''];
    $assignedIds = [];

    if ($action === 'edit' && $courseId > 0) {
        $formTitle = 'Edit Course Details';
        try {
            $stmt = $pdo->prepare("SELECT * FROM `courses` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$courseId]);
            $res = $stmt->fetch();
            if ($res) {
                $formData = $res;
                
                // Fetch assigned lecturers list
                $stmt = $pdo->prepare("SELECT `lecturer_id` FROM `lecturer_courses` WHERE `course_id` = ?");
                $stmt->execute([$courseId]);
                $assignedIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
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
                    <form action="courses.php?action=<?php echo $action; ?>&id=<?php echo $courseId; ?>" method="POST">
                        <?php echo csrf_input(); ?>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="course_code" class="form-label">Course Code</label>
                                <input type="text" class="form-control text-uppercase" id="course_code" name="course_code" value="<?php echo htmlspecialchars($formData['course_code']); ?>" placeholder="COM 211" required>
                            </div>
                            <div class="col-md-8 mb-3">
                                <label for="course_title" class="form-label">Course Title</label>
                                <input type="text" class="form-control" id="course_title" name="course_title" value="<?php echo htmlspecialchars($formData['course_title']); ?>" placeholder="e.g. Java Programming II" required>
                            </div>
                        </div>

                        <div class="mb-3 col-md-4">
                            <label for="course_unit" class="form-label">Course Units</label>
                            <input type="number" class="form-control" id="course_unit" name="course_unit" min="1" max="6" value="<?php echo htmlspecialchars($formData['course_unit']); ?>" required>
                        </div>

                        <hr class="my-4">
                        <h6 class="text-primary mb-3"><i class="bi bi-person-check-fill me-1"></i>Assign Lecturers</h6>
                        
                        <div class="mb-4">
                            <label class="form-label text-muted d-block small mb-3">Select the lecturers authorized to run and mark attendance for this course.</label>
                            <div class="row g-3">
                                <?php
                                try {
                                    $lQuery = $pdo->query("SELECT `id`, `name`, `staff_id`, `department` FROM `lecturers` ORDER BY `name` ASC");
                                    $lecturers = $lQuery->fetchAll();

                                    if (empty($lecturers)) {
                                        echo '<div class="col-12"><div class="alert alert-warning py-2 mb-0">No lecturers registered in the system. <a href="lecturers.php?action=add">Register one first</a>.</div></div>';
                                    } else {
                                        foreach ($lecturers as $lect) {
                                            $checked = in_array($lect['id'], $assignedIds) ? 'checked' : '';
                                            echo '<div class="col-md-6">
                                                    <div class="form-check p-3 rounded border" style="background-color: #f8fafc;">
                                                        <input class="form-check-input ms-0 me-2" type="checkbox" name="lecturers[]" value="' . $lect['id'] . '" id="lect_' . $lect['id'] . '" ' . $checked . '>
                                                        <label class="form-check-label fw-semibold text-dark" for="lect_' . $lect['id'] . '">
                                                            ' . htmlspecialchars($lect['name']) . '
                                                            <small class="text-muted d-block" style="font-size:0.75rem; font-weight:normal;">' . htmlspecialchars($lect['staff_id']) . ' | ' . htmlspecialchars($lect['department']) . '</small>
                                                        </label>
                                                    </div>
                                                  </div>';
                                        }
                                    }
                                } catch (PDOException $e) {
                                    echo '<div class="col-12 text-danger">Error fetching lecturers list: ' . htmlspecialchars($e->getMessage()) . '</div>';
                                }
                                ?>
                            </div>
                        </div>

                        <div class="mt-4 text-end">
                            <button type="submit" class="btn btn-primary px-4 fw-semibold w-auto">Save Course Registry</button>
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
            <h5 class="card-title mb-0">Course Registry Catalog</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive border-0 shadow-none m-0">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Course Code</th>
                            <th>Course Title</th>
                            <th>Units</th>
                            <th>Assigned Lecturers</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        try {
                            $q = $pdo->query("
                                SELECT c.*, GROUP_CONCAT(l.name SEPARATOR ', ') as lecturers_names
                                FROM `courses` c
                                LEFT JOIN `lecturer_courses` lc ON c.id = lc.course_id
                                LEFT JOIN `lecturers` l ON lc.lecturer_id = l.id
                                GROUP BY c.id
                                ORDER BY c.course_code ASC
                            ");
                            $courses = $q->fetchAll();

                            if (empty($courses)) {
                                echo '<tr>
                                        <td colspan="5" class="text-center text-muted py-5">
                                            <i class="bi bi-book fs-2 d-block mb-2"></i>
                                            No courses registered in the system registry.
                                        </td>
                                      </tr>';
                            } else {
                                foreach ($courses as $row) {
                                    $assigned = $row['lecturers_names'] ? htmlspecialchars($row['lecturers_names']) : '<span class="text-danger small"><i class="bi bi-exclamation-circle me-1"></i>Unassigned</span>';
                                    echo '<tr>
                                            <td class="fw-semibold">' . htmlspecialchars($row['course_code']) . '</td>
                                            <td>' . htmlspecialchars($row['course_title']) . '</td>
                                            <td>' . htmlspecialchars($row['course_unit']) . ' Unit(s)</td>
                                            <td>' . $assigned . '</td>
                                            <td class="text-end">
                                                <a href="courses.php?action=edit&id=' . $row['id'] . '" class="btn btn-outline-primary btn-sm me-1" title="Edit details">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <a href="courses.php?action=delete&id=' . $row['id'] . '" class="btn btn-outline-danger btn-sm" onclick="return confirm(\'Warning: Deleting this course will permanently clear its registry logs and relations. Continue?\')" title="Delete Course">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </td>
                                          </tr>';
                                }
                            }
                        } catch (PDOException $e) {
                            echo '<tr><td colspan="5" class="text-center text-danger py-4">Error loading records: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

<?php
/**
 * SmartAttend - Lecturer Control Dashboard
 * Displays course listings assigned to the logged-in lecturer, shows recent 
 * scanning session summaries, and hosts start triggers for camera attendance.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('lecturer');

$lecturerId = $_SESSION['reference_id'] ?? 0;
$lecturerName = $_SESSION['user_name'] ?? 'Lecturer';

// ---------------------------------------------------------
// 0. DELETE SESSION PROCESSOR
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_session'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('danger', 'Security validation failed (CSRF).');
        header("Location: dashboard.php");
        exit;
    }

    $session_id = (int)($_POST['session_id'] ?? 0);
    if ($session_id <= 0) {
        set_flash_message('danger', 'Invalid session deletion parameters.');
        header("Location: dashboard.php");
        exit;
    }

    try {
        // Verify ownership
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `attendance_sessions` WHERE `id` = ? AND `lecturer_id` = ?");
        $stmt->execute([$session_id, $lecturerId]);
        
        if ($stmt->fetchColumn() == 0) {
            throw new Exception("Unauthorized session manipulation.");
        }

        // Delete from database (Cascades automatically to attendance_records)
        $stmt = $pdo->prepare("DELETE FROM `attendance_sessions` WHERE `id` = ?");
        $stmt->execute([$session_id]);

        set_flash_message('success', 'Attendance session and all associated student logs deleted successfully.');
    } catch (Exception $e) {
        set_flash_message('danger', 'Deletion failed: ' . $e->getMessage());
    }
    header("Location: dashboard.php");
    exit;
}

// 1. Fetch profile details of lecturer
$profile = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM `lecturers` WHERE `id` = ? LIMIT 1");
    $stmt->execute([$lecturerId]);
    $profile = $stmt->fetch();
} catch (PDOException $e) {
    set_flash_message('danger', 'Error loading profile: ' . $e->getMessage());
}

$pageTitle = 'SmartAttend - Lecturer Dashboard';
include_once __DIR__ . '/../includes/header.php';
?>

<!-- Welcoming Header -->
<div class="row">
    <div class="col-12">
        <div class="dashboard-header d-flex flex-column flex-md-row justify-content-between align-items-md-center shadow-sm">
            <div>
                <h1>Lecturer Workspace</h1>
                <p class="mb-0 text-white-50">Logged in as: <strong><?php echo htmlspecialchars($profile['name'] ?? $lecturerName); ?></strong> (<?php echo htmlspecialchars($profile['staff_id'] ?? 'STF'); ?>)</p>
            </div>
            <div class="mt-3 mt-md-0 d-flex gap-2">
                <a href="session.php" class="btn btn-light text-primary btn-sm px-3 border-0 shadow-sm fw-semibold">
                    <i class="bi bi-camera-fill me-1"></i> Start Scan Session
                </a>
                <a href="attendance.php" class="btn btn-outline-light btn-sm px-3 shadow-sm fw-semibold">
                    <i class="bi bi-list-check me-1"></i> Review Logs
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Left Column: Assigned Courses Registry -->
    <div class="col-md-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h5 class="card-title mb-0"><i class="bi bi-journal-bookmark-fill text-primary me-2"></i>Assigned Courses</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive border-0 shadow-none m-0">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Course Code</th>
                                <th>Title</th>
                                <th>Units</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $stmt = $pdo->prepare("
                                    SELECT c.* 
                                    FROM `courses` c
                                    JOIN `lecturer_courses` lc ON c.id = lc.course_id
                                    WHERE lc.lecturer_id = ?
                                    ORDER BY c.course_code ASC
                                ");
                                $stmt->execute([$lecturerId]);
                                $courses = $stmt->fetchAll();

                                if (empty($courses)) {
                                    echo '<tr>
                                            <td colspan="4" class="text-center text-muted py-5">
                                                <i class="bi bi-journal-x fs-2 d-block mb-2"></i>
                                                No course assignments detected. Please contact the administrator.
                                            </td>
                                          </tr>';
                                } else {
                                    foreach ($courses as $c) {
                                        echo '<tr>
                                                <td class="fw-semibold">' . htmlspecialchars($c['course_code']) . '</td>
                                                <td>' . htmlspecialchars($c['course_title']) . '</td>
                                                <td>' . htmlspecialchars($c['course_unit']) . ' Unit(s)</td>
                                                <td class="text-end">
                                                    <a href="session.php?course_id=' . $c['id'] . '" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
                                                        <i class="bi bi-camera me-1"></i> Scan
                                                    </a>
                                                </td>
                                              </tr>';
                                    }
                                }
                            } catch (PDOException $e) {
                                echo '<tr><td colspan="4" class="text-center text-danger py-4">Error loading courses: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Recent Sessions Stats -->
    <div class="col-md-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h5 class="card-title mb-0"><i class="bi bi-activity text-primary me-2"></i>Recent Check-in Sessions</h5>
            </div>
            <div class="card-body p-0">
                <div class="list-group list-group-flush">
                    <?php
                    try {
                        // Fetch last 4 sessions started by this lecturer
                        $stmt = $pdo->prepare("
                            SELECT s.*, c.course_code, c.course_title,
                                   (SELECT COUNT(*) FROM `attendance_records` WHERE `session_id` = s.id) as checked_count
                            FROM `attendance_sessions` s
                            JOIN `courses` c ON s.course_id = c.id
                            WHERE s.lecturer_id = ?
                            ORDER BY s.session_date DESC, s.session_time DESC 
                            LIMIT 4
                        ");
                        $stmt->execute([$lecturerId]);
                        $sessions = $stmt->fetchAll();

                        if (empty($sessions)) {
                            echo '<div class="text-center text-muted py-5 px-3">
                                    <i class="bi bi-clock-history fs-3 d-block mb-2"></i>
                                    No scanning sessions launched yet. Select an assigned course to begin check-ins.
                                  </div>';
                        } else {
                                foreach ($sessions as $s) {
                                    $badgeClass = $s['status'] === 'active' ? 'bg-success' : 'bg-secondary';
                                    echo '<div class="list-group-item border-0 border-bottom p-3">
                                            <div class="d-flex w-100 justify-content-between align-items-center mb-1">
                                                <h6 class="mb-0 fw-semibold text-primary">' . htmlspecialchars($s['course_code']) . '</h6>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="badge ' . $badgeClass . ' text-uppercase" style="font-size:0.65rem;">' . htmlspecialchars($s['status']) . '</span>
                                                    
                                                    <!-- Delete Session Button Form -->
                                                    <form action="dashboard.php" method="POST" onsubmit="return confirm(\'Warning: Deleting this session will permanently clear all its checked-in student logs. Continue?\');" style="display:inline;">
                                                        ' . csrf_input() . '
                                                        <input type="hidden" name="session_id" value="' . $s['id'] . '">
                                                        <button type="submit" name="delete_session" class="btn btn-outline-danger btn-xs p-1" style="line-height:0.8; font-size:0.65rem;" title="Delete Session">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                            <p class="mb-1 text-muted small">' . htmlspecialchars($s['course_title']) . '</p>
                                            <div class="d-flex justify-content-between align-items-center mt-2">
                                                <small class="text-muted"><i class="bi bi-calendar-event me-1"></i>' . htmlspecialchars($s['session_date']) . ' (' . htmlspecialchars($s['session_time']) . ')</small>
                                                <span class="badge bg-light text-dark fw-semibold border"><i class="bi bi-people-fill text-muted me-1"></i>' . htmlspecialchars($s['checked_count']) . ' Present</span>
                                            </div>
                                          </div>';
                                }
                        }
                    } catch (PDOException $e) {
                        echo '<div class="p-3 text-center text-danger">Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

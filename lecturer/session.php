<?php
/**
 * SmartAttend - Lecturer Attendance Session Cockpit
 * Renders the selective start form for assigned courses, initializes the PWA 
 * camera verification frame, displays live logs, and closes sessions.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('lecturer');

$lecturerId = $_SESSION['reference_id'] ?? 0;
$sessionId = isset($_GET['session_id']) ? (int)$_GET['session_id'] : 0;

$activeSession = null;
$selectedCourse = null;

// 1. FORM SUBMISSION: START SESSION (POST Redirect)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_session'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('danger', 'Security validation failed (CSRF).');
        header("Location: session.php");
        exit;
    }

    $course_id = (int)($_POST['course_id'] ?? 0);
    if ($course_id <= 0) {
        set_flash_message('danger', 'Please select a valid course from your assigned list.');
        header("Location: session.php");
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Close any other active sessions for this lecturer
        $stmt = $pdo->prepare("UPDATE `attendance_sessions` SET `status` = 'closed' WHERE `lecturer_id` = ? AND `status` = 'active'");
        $stmt->execute([$lecturerId]);

        // Start new session
        $stmt = $pdo->prepare("
            INSERT INTO `attendance_sessions` (`course_id`, `lecturer_id`, `session_date`, `session_time`, `status`) 
            VALUES (?, ?, CURDATE(), CURTIME(), 'active')
        ");
        $stmt->execute([$course_id, $lecturerId]);
        $newSessionId = $pdo->lastInsertId();

        $pdo->commit();
        header("Location: session.php?session_id=" . $newSessionId);
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash_message('danger', 'Failed to start session: ' . $e->getMessage());
        header("Location: session.php");
        exit;
    }
}

// 2. FORM SUBMISSION: END SESSION (POST Redirect)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['end_session'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash_message('danger', 'Security validation failed (CSRF).');
        header("Location: session.php?session_id=" . $sessionId);
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE `attendance_sessions` SET `status` = 'closed' WHERE `id` = ? AND `lecturer_id` = ?");
        $stmt->execute([$sessionId, $lecturerId]);
        
        set_flash_message('success', 'Attendance session closed successfully.');
    } catch (PDOException $e) {
        set_flash_message('danger', 'Failed to close session: ' . $e->getMessage());
    }
    header("Location: dashboard.php");
    exit;
}

// 3. LOAD DATA FOR CURRENT VIEW STATE
if ($sessionId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, c.course_code, c.course_title 
            FROM `attendance_sessions` s
            JOIN `courses` c ON s.course_id = c.id
            WHERE s.id = ? AND s.lecturer_id = ? LIMIT 1
        ");
        $stmt->execute([$sessionId, $lecturerId]);
        $activeSession = $stmt->fetch();

        if (!$activeSession) {
            set_flash_message('danger', 'Requested attendance session not found or access denied.');
            header("Location: session.php");
            exit;
        }

        if ($activeSession['status'] === 'closed') {
            set_flash_message('warning', 'This scanning session has already been closed.');
            header("Location: dashboard.php");
            exit;
        }
    } catch (PDOException $e) {
        set_flash_message('danger', 'Database error: ' . $e->getMessage());
    }
}

$pageTitle = 'SmartAttend - Scanning Workspace';
include_once __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Scanning Session</li>
        </ol>
    </nav>
</div>

<!-- ---------------------------------------------------------
     VIEW 1: START SESSION SELECTOR VIEW
     --------------------------------------------------------- -->
<?php if (!$activeSession): ?>
    <div class="row">
        <div class="col-md-6 offset-md-3">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="card-title mb-0"><i class="bi bi-play-circle text-primary me-2"></i>Launch Attendance Scanner</h5>
                </div>
                <div class="card-body p-4">
                    <form action="session.php" method="POST">
                        <?php echo csrf_input(); ?>
                        
                        <div class="mb-4">
                            <label for="course_id" class="form-label fw-semibold">Select Course</label>
                            <select class="form-select form-select-lg border-light shadow-sm" style="background-color: #f8fafc;" id="course_id" name="course_id" required>
                                <option value="" disabled selected>Choose assigned course...</option>
                                <?php
                                try {
                                    $stmt = $pdo->prepare("
                                        SELECT c.id, c.course_code, c.course_title 
                                        FROM `courses` c
                                        JOIN `lecturer_courses` lc ON c.id = lc.course_id
                                        WHERE lc.lecturer_id = ?
                                        ORDER BY c.course_code ASC
                                    ");
                                    $stmt->execute([$lecturerId]);
                                    $courses = $stmt->fetchAll();

                                    foreach ($courses as $c) {
                                        $selected = (isset($_GET['course_id']) && (int)$_GET['course_id'] === $c['id']) ? 'selected' : '';
                                        echo '<option value="' . $c['id'] . '" ' . $selected . '>' . htmlspecialchars($c['course_code']) . ' - ' . htmlspecialchars($c['course_title']) . '</option>';
                                    }
                                } catch (PDOException $e) {
                                    echo '<option disabled>Error fetching courses</option>';
                                }
                                ?>
                            </select>
                        </div>

                        <button type="submit" name="start_session" class="btn btn-primary w-100 py-3 fw-semibold shadow-sm">
                            Initialize Camera Scanner <i class="bi bi-arrow-right-short ms-1"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

<!-- ---------------------------------------------------------
     VIEW 2: COCKPIT SCANNER FRAME WORKSPACE
     --------------------------------------------------------- -->
<?php else: ?>
    <div class="row g-4">
        <!-- Left: Camera Scanner Box -->
        <div class="col-md-7 text-center">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0 fw-bold text-primary">
                        <i class="bi bi-camera-video-fill me-2"></i><?php echo htmlspecialchars($activeSession['course_code']); ?>
                    </h5>
                    <span class="badge bg-success bg-opacity-10 text-success text-uppercase" style="font-size:0.7rem;">Active Session</span>
                </div>
                <div class="card-body p-4">
                    <div id="scanAlertBadge" class="alert alert-warning py-2 mb-3 border-0 small">
                        <i class="bi bi-hourglass-split me-1"></i> Loading biometric validation frameworks...
                    </div>
                    
                    <div class="camera-wrapper mx-auto mb-4" style="border-radius: 8px;">
                        <video id="scannerVideo" class="camera-stream" autoplay muted playsinline></video>
                        <canvas id="scannerCanvas" class="camera-overlay"></canvas>
                        <!-- Scanner outline guide -->
                        <div class="scanner-outline"></div>
                    </div>

                    <form action="session.php?session_id=<?php echo $sessionId; ?>" method="POST" onsubmit="stopScannerEngine()">
                        <?php echo csrf_input(); ?>
                        <button type="submit" name="end_session" class="btn btn-danger w-100 py-3 fw-semibold shadow-sm">
                            <i class="bi bi-stop-circle-fill me-1"></i> Terminate Scanner & Close Session
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right: Scanned students list -->
        <div class="col-md-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0"><i class="bi bi-people-fill text-primary me-2"></i>Checked In</h5>
                    <span class="badge bg-primary fs-6 px-3" id="checkedCountBadge">0</span>
                </div>
                <div class="card-body p-0" style="max-height: 480px; overflow-y: auto;">
                    <div class="list-group list-group-flush" id="presentListView">
                        <div class="text-center text-muted py-5 placeholder-item">
                            <i class="bi bi-qr-code-scan fs-2 d-block mb-2 text-primary opacity-50"></i>
                            No students checked in yet.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Script triggers -->
    <script src="<?php echo get_base_url(); ?>/assets/js/face-api.js"></script>
    <script src="<?php echo get_base_url(); ?>/assets/js/camera.js?v=<?php echo time(); ?>"></script>
    <script>
        let scanner = null;

        document.addEventListener('DOMContentLoaded', async () => {
            const videoElement = document.getElementById('scannerVideo');
            const canvasElement = document.getElementById('scannerCanvas');
            const statusAlertElement = document.getElementById('scanAlertBadge');
            const presentListElement = document.getElementById('presentListView');
            const presentCountElement = document.getElementById('checkedCountBadge');

            scanner = new SmartAttendScanner({
                videoElement: videoElement,
                canvasElement: canvasElement,
                sessionId: <?php echo $sessionId; ?>,
                statusAlertElement: statusAlertElement,
                presentListElement: presentListElement,
                presentCountElement: presentCountElement,
                baseUrl: '<?php echo get_base_url(); ?>'
            });

            // Initialize scanner
            await scanner.start();
        });

        function stopScannerEngine() {
            if (scanner) {
                scanner.stop();
            }
        }
    </script>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

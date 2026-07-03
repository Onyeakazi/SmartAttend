<?php
/**
 * SmartAttend - Student Portal Dashboard
 * Renders personal profile details, circular progress gauges indicating 
 * overall attendance rates, and logs detailed checking logs.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('student');

$studentId = $_SESSION['reference_id'] ?? 0;

$student = [];
$stats = [
    'total' => 0,
    'present' => 0,
    'absent' => 0,
    'excused' => 0,
    'percent' => 100 // default if no logs
];

try {
    // 1. Fetch Student Profile
    $stmt = $pdo->prepare("SELECT * FROM `students` WHERE `id` = ? LIMIT 1");
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    if ($student) {
        // 2. Fetch Attendance Log Summary
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN `status` = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN `status` = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN `status` = 'excused' THEN 1 ELSE 0 END) as excused
            FROM `attendance_records` 
            WHERE `student_id` = ?
        ");
        $stmt->execute([$studentId]);
        $dbStats = $stmt->fetch();
        
        if ($dbStats && $dbStats['total'] > 0) {
            $stats['total'] = (int)$dbStats['total'];
            $stats['present'] = (int)$dbStats['present'];
            $stats['absent'] = (int)$dbStats['absent'];
            $stats['excused'] = (int)$dbStats['excused'];
            
            // Attendance percentage counts presents + excused as attendance index or presents only
            // Let's count presents / total for standard percentage
            $stats['percent'] = round(($stats['present'] / $stats['total']) * 100);
        }
    }
} catch (PDOException $e) {
    set_flash_message('danger', 'Error loading student portal data: ' . $e->getMessage());
}

$pageTitle = 'SmartAttend - Student Portal';
include_once __DIR__ . '/../includes/header.php';
?>

<!-- Header -->
<div class="row">
    <div class="col-12">
        <div class="dashboard-header d-flex justify-content-between align-items-center shadow-sm">
            <div>
                <h1>Student Portal</h1>
                <p class="mb-0 text-white-50">View your attendance records and system profile details.</p>
            </div>
            <div>
                <span class="badge bg-light text-primary fw-semibold border py-2 px-3">
                    <i class="bi bi-calendar3 me-1"></i> Academic Term: 2026
                </span>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Left Column: Student Bio details & verification photos -->
    <div class="col-md-8">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white border-bottom py-3">
                <h5 class="card-title mb-0"><i class="bi bi-person-badge text-primary me-2"></i>My Profile</h5>
            </div>
            <div class="card-body p-4">
                <div class="row">
                    <!-- Bio Details Table -->
                    <div class="col-md-7 border-end">
                        <div class="detail-item">
                            <div class="detail-label">Full Name</div>
                            <div class="detail-value fw-semibold"><?php echo htmlspecialchars($student['name'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Matric Number</div>
                            <div class="detail-value text-monospace"><?php echo htmlspecialchars($student['matric_number'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Department</div>
                            <div class="detail-value"><?php echo htmlspecialchars($student['department'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="row">
                            <div class="col-6 detail-item">
                                <div class="detail-label">Level</div>
                                <div class="detail-value"><?php echo htmlspecialchars($student['level'] ?? 'N/A'); ?></div>
                            </div>
                            <div class="col-6 detail-item">
                                <div class="detail-label">Gender</div>
                                <div class="detail-value text-capitalize"><?php echo htmlspecialchars($student['gender'] ?? 'N/A'); ?></div>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Email Address</div>
                            <div class="detail-value"><?php echo htmlspecialchars($student['email'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Phone Number</div>
                            <div class="detail-value"><?php echo htmlspecialchars($student['phone'] ?? 'N/A'); ?></div>
                        </div>
                    </div>

                    <!-- Enrollment & Verification Images -->
                    <div class="col-md-5 ps-md-4 mt-3 mt-md-0 d-flex flex-column align-items-center justify-content-center">
                        <div class="mb-3 text-center">
                            <label class="form-label d-block text-muted small fw-semibold mb-2">Registered Passport</label>
                            <?php if (!empty($student['passport_photo']) && file_exists(__DIR__ . '/../' . $student['passport_photo'])): ?>
                                <img src="<?php echo get_base_url() . '/' . htmlspecialchars($student['passport_photo']); ?>" alt="Passport" class="rounded border shadow-sm" style="width: 110px; height: 110px; object-fit: cover;">
                            <?php else: ?>
                                <div class="rounded border bg-light d-flex align-items-center justify-content-center" style="width: 110px; height: 110px;">
                                    <i class="bi bi-person text-muted fs-1"></i>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="text-center">
                            <label class="form-label d-block text-muted small fw-semibold mb-2">Verification Face Crop</label>
                            <?php if (!empty($student['captured_face']) && file_exists(__DIR__ . '/../' . $student['captured_face'])): ?>
                                <img src="<?php echo get_base_url() . '/' . htmlspecialchars($student['captured_face']); ?>" alt="Face Crop" class="rounded border shadow-sm" style="width: 110px; height: 110px; object-fit: cover;">
                            <?php else: ?>
                                <div class="rounded border bg-light d-flex flex-column align-items-center justify-content-center text-muted" style="width: 110px; height: 110px; font-size: 0.7rem;">
                                    <i class="bi bi-camera-video fs-2 mb-1"></i>
                                    <span>Not Scanned Yet</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Visual circular progress gauge -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom py-3">
                <h5 class="card-title mb-0"><i class="bi bi-percent text-primary me-2"></i>Attendance Score</h5>
            </div>
            <div class="card-body d-flex flex-column justify-content-center align-items-center p-4">
                <?php
                // Radial gauge dashoffset logic: radius=50, circumference=314.16
                $percent = $stats['percent'];
                $dashoffset = 314.16 - ($percent / 100) * 314.16;
                
                $gaugeClass = 'success';
                if ($percent < 75) $gaugeClass = 'warning';
                if ($percent < 50) $gaugeClass = 'danger';
                ?>
                <div class="gauge-container mb-4">
                    <svg width="150" height="150" class="gauge-svg">
                        <circle cx="75" cy="75" r="50" class="gauge-bg"></circle>
                        <circle cx="75" cy="75" r="50" class="gauge-fill <?php echo $gaugeClass; ?>" 
                                stroke-dasharray="314.16" stroke-dashoffset="<?php echo $dashoffset; ?>"></circle>
                    </svg>
                    <div class="gauge-text">
                        <div class="gauge-value"><?php echo $percent; ?>%</div>
                        <div class="gauge-label">Score</div>
                    </div>
                </div>

                <div class="w-100 border-top pt-3">
                    <div class="row text-center">
                        <div class="col-4 border-end">
                            <span class="d-block fw-bold text-dark"><?php echo $stats['total']; ?></span>
                            <small class="text-muted text-uppercase" style="font-size: 0.65rem;">Total Sessions</small>
                        </div>
                        <div class="col-4 border-end">
                            <span class="d-block fw-bold text-success"><?php echo $stats['present']; ?></span>
                            <small class="text-muted text-uppercase" style="font-size: 0.65rem;">Present</small>
                        </div>
                        <div class="col-4">
                            <span class="d-block fw-bold text-danger"><?php echo $stats['absent']; ?></span>
                            <small class="text-muted text-uppercase" style="font-size: 0.65rem;">Absent</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Attendance History Log -->
<div class="row">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0"><i class="bi bi-clock-history text-primary me-2"></i>My Attendance Logs</h5>
                <button onclick="window.print()" class="btn btn-outline-secondary btn-sm px-3 fw-semibold no-print">
                    <i class="bi bi-printer me-1"></i> Print Log Sheet
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive border-0 shadow-none m-0">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Course Code</th>
                                <th>Course Title</th>
                                <th>Date Checked</th>
                                <th>Time Checked</th>
                                <th>Verified Method</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $stmt = $pdo->prepare("
                                    SELECT ar.*, asess.session_date, c.course_code, c.course_title 
                                    FROM `attendance_records` ar
                                    JOIN `attendance_sessions` asess ON ar.session_id = asess.id
                                    JOIN `courses` c ON asess.course_id = c.id
                                    WHERE ar.student_id = ?
                                    ORDER BY asess.session_date DESC, ar.marked_time DESC
                                ");
                                $stmt->execute([$studentId]);
                                $logs = $stmt->fetchAll();

                                if (empty($logs)) {
                                    echo '<tr>
                                            <td colspan="6" class="text-center text-muted py-5">
                                                <i class="bi bi-calendar-x fs-2 d-block mb-2"></i>
                                                No attendance logs recorded for this account.
                                            </td>
                                          </tr>';
                                } else {
                                    foreach ($logs as $row) {
                                        $statusClass = 'bg-success bg-opacity-10 text-success';
                                        if ($row['status'] === 'absent') $statusClass = 'bg-danger bg-opacity-10 text-danger';
                                        if ($row['status'] === 'excused') $statusClass = 'bg-warning bg-opacity-10 text-warning';

                                        $methodBadge = $row['marked_by'] === 'facial' ? 'bg-info bg-opacity-10 text-info' : 'bg-secondary bg-opacity-10 text-secondary';
                                        $checkedTime = $row['marked_time'] ? $row['marked_time'] : '-';

                                        echo '<tr>
                                                <td class="fw-semibold">' . htmlspecialchars($row['course_code']) . '</td>
                                                <td>' . htmlspecialchars($row['course_title']) . '</td>
                                                <td>' . htmlspecialchars($row['session_date']) . '</td>
                                                <td>' . htmlspecialchars($checkedTime) . '</td>
                                                <td><span class="badge ' . $methodBadge . ' text-uppercase" style="font-size:0.7rem;">' . htmlspecialchars($row['marked_by']) . '</span></td>
                                                <td><span class="badge ' . $statusClass . ' text-uppercase" style="font-size:0.7rem;">' . htmlspecialchars($row['status']) . '</span></td>
                                              </tr>';
                                    }
                                }
                            } catch (PDOException $e) {
                                echo '<tr><td colspan="6" class="text-center text-danger py-4">Error loading logs: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

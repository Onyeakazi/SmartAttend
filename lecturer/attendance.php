<?php
/**
 * SmartAttend - Lecturer Attendance Logs & Correction
 * Displays logs and manages manual corrections for sessions launched by 
 * the authenticated lecturer.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('lecturer');

$lecturerId = $_SESSION['reference_id'] ?? 0;
$errors = [];
$successMsg = '';

// ---------------------------------------------------------
// 1. CORRECTION ADJUSTMENT SUBMIT HANDLER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_submit'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token validation failed (CSRF).';
    } else {
        $record_id = (int)($_POST['record_id'] ?? 0);
        $status = sanitize($_POST['status'] ?? '');
        $reason = trim(sanitize($_POST['reason'] ?? ''));

        if ($record_id <= 0 || !in_array($status, ['present', 'absent', 'excused'])) {
            $errors[] = 'Invalid adjustment parameters.';
        }
        if (empty($reason)) {
            $errors[] = 'A correction justification reason is required for audits.';
        }

        if (empty($errors)) {
            try {
                // Verify the record belongs to a session started by this lecturer
                $checkStmt = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM `attendance_records` ar
                    JOIN `attendance_sessions` asess ON ar.session_id = asess.id
                    WHERE ar.id = ? AND asess.lecturer_id = ?
                ");
                $checkStmt->execute([$record_id, $lecturerId]);
                
                if ($checkStmt->fetchColumn() == 0) {
                    throw new Exception("Record access denied or not authorized.");
                }

                // Update record, logging marked_by as lecturer ID
                $stmt = $pdo->prepare("
                    UPDATE `attendance_records` 
                    SET `status` = ?, `marked_by` = 'staff (manual)', `correction_reason` = ? 
                    WHERE `id` = ?
                ");
                $stmt->execute([$status, $reason, $record_id]);
                
                set_flash_message('success', 'Attendance record corrected successfully.');
                header("Location: attendance.php");
                exit;
            } catch (Exception $e) {
                $errors[] = 'Database modification failed: ' . $e->getMessage();
            }
        }
    }
}

// ---------------------------------------------------------
// 2. DELETE RECORD HANDLER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_submit'])) {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token validation failed (CSRF).';
    } else {
        $record_id = (int)($_POST['record_id'] ?? 0);

        if ($record_id <= 0) {
            $errors[] = 'Invalid record parameters.';
        }

        if (empty($errors)) {
            try {
                // Verify the record belongs to a session started by this lecturer
                $checkStmt = $pdo->prepare("
                    SELECT COUNT(*) 
                    FROM `attendance_records` ar
                    JOIN `attendance_sessions` asess ON ar.session_id = asess.id
                    WHERE ar.id = ? AND asess.lecturer_id = ?
                ");
                $checkStmt->execute([$record_id, $lecturerId]);
                
                if ($checkStmt->fetchColumn() == 0) {
                    throw new Exception("Record access denied or not authorized.");
                }

                // Delete the record
                $stmt = $pdo->prepare("DELETE FROM `attendance_records` WHERE `id` = ?");
                $stmt->execute([$record_id]);
                
                set_flash_message('success', 'Attendance record deleted successfully.');
                header("Location: attendance.php");
                exit;
            } catch (Exception $e) {
                $errors[] = 'Database modification failed: ' . $e->getMessage();
            }
        }
    }
}

// ---------------------------------------------------------
// 2. SEARCH & FILTER CALCULATIONS
// ---------------------------------------------------------
$searchQuery = sanitize($_GET['query'] ?? '');
$filterCourse = sanitize($_GET['course'] ?? '');

$pageTitle = 'SmartAttend - Correction Logs';
include_once __DIR__ . '/../includes/header.php';
?>

<!-- Breadcrumbs & Heading -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Manage Logs</li>
        </ol>
    </nav>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm px-3 fw-semibold no-print">
        <i class="bi bi-printer me-1"></i> Print Log Sheet
    </button>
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

<!-- Search Filter Form panel -->
<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-body p-3">
        <form action="attendance.php" method="GET" class="row g-2">
            <div class="col-md-5">
                <input type="text" class="form-control" name="query" value="<?php echo htmlspecialchars($searchQuery); ?>" placeholder="Search student name or matric number...">
            </div>
            <div class="col-md-4">
                <select class="form-select" name="course">
                    <option value="">All Assigned Courses</option>
                    <?php
                    try {
                        $cQuery = $pdo->prepare("
                            SELECT c.id, c.course_code 
                            FROM `courses` c 
                            JOIN `lecturer_courses` lc ON c.id = lc.course_id 
                            WHERE lc.lecturer_id = ?
                            ORDER BY c.course_code ASC
                        ");
                        $cQuery->execute([$lecturerId]);
                        while ($cRow = $cQuery->fetch()) {
                            $sel = $filterCourse == $cRow['course_code'] ? 'selected' : '';
                            echo '<option value="' . htmlspecialchars($cRow['course_code']) . '" ' . $sel . '>' . htmlspecialchars($cRow['course_code']) . '</option>';
                        }
                    } catch (PDOException $e) {}
                    ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100 fw-semibold"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="attendance.php" class="btn btn-light w-50 fw-semibold" title="Reset Filters"><i class="bi bi-arrow-counterclockwise"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Logs Registry table -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white border-bottom py-3">
        <h5 class="card-title mb-0">Logs Table (My Sessions)</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive border-0 shadow-none m-0">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Matric Number</th>
                        <th>Student Name</th>
                        <th>Course Code</th>
                        <th>Session Date</th>
                        <th>Checked Time</th>
                        <th>Method</th>
                        <th>Correction Reason / Audit</th>
                        <th>Status</th>
                        <th class="text-end no-print">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    try {
                        // Query dynamically, filtered by current lecturer
                        $sql = "
                            SELECT ar.*, s.name as student_name, s.matric_number, c.course_code, asess.session_date 
                            FROM `attendance_records` ar
                            JOIN `students` s ON ar.student_id = s.id
                            JOIN `attendance_sessions` asess ON ar.session_id = asess.id
                            JOIN `courses` c ON asess.course_id = c.id
                            WHERE asess.lecturer_id = ?
                        ";
                        $params = [$lecturerId];

                        if (!empty($searchQuery)) {
                            $sql .= " AND (s.name LIKE ? OR s.matric_number LIKE ?)";
                            $params[] = '%' . $searchQuery . '%';
                            $params[] = '%' . $searchQuery . '%';
                        }

                        if (!empty($filterCourse)) {
                            $sql .= " AND c.course_code = ?";
                            $params[] = $filterCourse;
                        }

                        $sql .= " ORDER BY asess.session_date DESC, ar.marked_time DESC";

                        $stmt = $pdo->prepare($sql);
                        $stmt->execute($params);
                        $records = $stmt->fetchAll();

                        if (empty($records)) {
                            echo '<tr>
                                    <td colspan="9" class="text-center text-muted py-5">
                                        <i class="bi bi-calendar-x fs-2 d-block mb-2"></i>
                                        No attendance logs registered in your sessions.
                                    </td>
                                  </tr>';
                        } else {
                            foreach ($records as $row) {
                                $statusClass = 'bg-success bg-opacity-10 text-success';
                                if ($row['status'] === 'absent') $statusClass = 'bg-danger bg-opacity-10 text-danger';
                                if ($row['status'] === 'excused') $statusClass = 'bg-warning bg-opacity-10 text-warning';

                                $methodBadge = strpos($row['marked_by'], 'manual') !== false ? 'bg-secondary bg-opacity-10 text-secondary' : 'bg-info bg-opacity-10 text-info';
                                $audit = $row['correction_reason'] ? htmlspecialchars($row['correction_reason']) : '-';
                                $markedTime = $row['marked_time'] ? htmlspecialchars($row['marked_time']) : '-';

                                echo '<tr>
                                        <td class="text-monospace">' . htmlspecialchars($row['matric_number']) . '</td>
                                        <td class="fw-semibold">' . htmlspecialchars($row['student_name']) . '</td>
                                        <td>' . htmlspecialchars($row['course_code']) . '</td>
                                        <td>' . htmlspecialchars($row['session_date']) . '</td>
                                        <td>' . $markedTime . '</td>
                                        <td><span class="badge ' . $methodBadge . ' text-uppercase" style="font-size:0.65rem;">' . htmlspecialchars($row['marked_by']) . '</span></td>
                                        <td class="text-muted small">' . $audit . '</td>
                                        <td><span class="badge ' . $statusClass . ' text-uppercase" style="font-size:0.65rem;">' . htmlspecialchars($row['status']) . '</span></td>
                                        <td class="text-end no-print">
                                            <div class="d-flex justify-content-end gap-1">
                                                <button class="btn btn-outline-primary btn-sm btn-correct" 
                                                        data-id="' . $row['id'] . '" 
                                                        data-name="' . htmlspecialchars($row['student_name']) . '" 
                                                        data-matric="' . htmlspecialchars($row['matric_number']) . '"
                                                        data-course="' . htmlspecialchars($row['course_code']) . '"
                                                        data-status="' . $row['status'] . '"
                                                        data-reason="' . htmlspecialchars($row['correction_reason'] ?? '') . '"
                                                        title="Correct log" data-bs-toggle="modal" data-bs-target="#correctModal">
                                                    <i class="bi bi-pencil-square"></i> Adjust
                                                </button>
                                                <button class="btn btn-outline-danger btn-sm btn-delete" 
                                                        data-id="' . $row['id'] . '" 
                                                        data-name="' . htmlspecialchars($row['student_name']) . '"
                                                        data-matric="' . htmlspecialchars($row['matric_number']) . '"
                                                        title="Delete log" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                                    <i class="bi bi-trash"></i> Delete
                                                </button>
                                            </div>
                                        </td>
                                      </tr>';
                            }
                        }
                    } catch (PDOException $e) {
                        echo '<tr><td colspan="9" class="text-center text-danger py-4">Error loading records: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- ---------------------------------------------------------
     CORRECTION MODAL OVERLAY
     --------------------------------------------------------- -->
<div class="modal fade" id="correctModal" tabindex="-1" aria-labelledby="correctModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title" id="correctModalLabel"><i class="bi bi-pencil-square me-2"></i>Adjust Attendance Log</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form action="attendance.php" method="POST" id="correctForm">
                    <?php echo csrf_input(); ?>
                    <input type="hidden" name="record_id" id="modal_record_id" value="">

                    <div class="mb-3">
                        <label class="form-label d-block text-muted small fw-semibold">Target Student</label>
                        <div class="p-2 rounded bg-light border fw-semibold text-dark" id="modalStudentName">John Doe (FPN/ND/...)</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label d-block text-muted small fw-semibold">Class Target</label>
                        <div class="p-2 rounded bg-light border fw-semibold text-dark" id="modalCourseTarget">COM 211</div>
                    </div>

                    <div class="mb-3">
                        <label for="modal_status" class="form-label fw-semibold">Adjustment Status</label>
                        <select class="form-select" id="modal_status" name="status" required>
                            <option value="present">Present</option>
                            <option value="absent">Absent</option>
                            <option value="excused">Excused</option>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="modal_reason" class="form-label fw-semibold">Correction Justification (Auditable)</label>
                        <textarea class="form-control" id="modal_reason" name="reason" rows="3" placeholder="Explain why the record was modified (e.g. sick leave, scan failure, etc.)" required></textarea>
                    </div>

                    <div class="d-flex justify-content-between gap-2">
                        <button type="button" class="btn btn-outline-secondary w-50" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="adjust_submit" class="btn btn-primary w-50 fw-semibold">Save Corrections</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- ---------------------------------------------------------
     DELETE CONFIRMATION MODAL
     --------------------------------------------------------- -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title" id="deleteModalLabel"><i class="bi bi-exclamation-triangle me-2"></i>Delete Attendance Record</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <form action="attendance.php" method="POST">
                    <?php echo csrf_input(); ?>
                    <input type="hidden" name="record_id" id="delete_record_id" value="">
                    
                    <p class="mb-4">Are you sure you want to permanently delete the attendance record for <strong id="deleteStudentName">Student</strong>? This action cannot be undone.</p>
                    
                    <div class="d-flex justify-content-between gap-2">
                        <button type="button" class="btn btn-outline-secondary w-50" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="delete_submit" class="btn btn-danger w-50 fw-semibold">Delete Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        // Adjust modal listener
        document.querySelectorAll('.btn-correct').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                const matric = this.getAttribute('data-matric');
                const course = this.getAttribute('data-course');
                const status = this.getAttribute('data-status');
                const reason = this.getAttribute('data-reason');

                document.getElementById('modal_record_id').value = id;
                document.getElementById('modalStudentName').textContent = `${name} (${matric})`;
                document.getElementById('modalCourseTarget').textContent = course;
                document.getElementById('modal_status').value = status;
                document.getElementById('modal_reason').value = reason;
            });
        });

        // Delete modal listener
        document.querySelectorAll('.btn-delete').forEach(btn => {
            btn.addEventListener('click', function() {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                const matric = this.getAttribute('data-matric');

                document.getElementById('delete_record_id').value = id;
                document.getElementById('deleteStudentName').textContent = `${name} (${matric})`;
            });
        });
    });
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

<?php
/**
 * SmartAttend - Attendance AJAX Controller
 * Manages scan session creation/termination and processes incoming student 
 * face matches, logging attendance records securely with duplicate preventions.
 */

header('Content-Type: application/json');

include_once __DIR__ . '/../includes/auth.php';

// Access restrictions
if (!is_logged_in() || !in_array($_SESSION['role'], ['admin', 'lecturer'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit;
}

$action = sanitize($_POST['action'] ?? $_GET['action'] ?? '');

try {
    // ---------------------------------------------------------
    // ACTION: START SESSION
    // ---------------------------------------------------------
    if ($action === 'start_session') {
        $course_id = (int)($_POST['course_id'] ?? 0);
        $lecturer_id = $_SESSION['reference_id'] ?? 0;

        if ($course_id <= 0 || $lecturer_id <= 0) {
            throw new Exception("Invalid Course ID or missing Lecturer parameters.");
        }

        // Close any other active sessions for this course/lecturer first
        $stmt = $pdo->prepare("UPDATE `attendance_sessions` SET `status` = 'closed' WHERE `lecturer_id` = ? AND `status` = 'active'");
        $stmt->execute([$lecturer_id]);

        // Start new session
        $stmt = $pdo->prepare("
            INSERT INTO `attendance_sessions` (`course_id`, `lecturer_id`, `session_date`, `session_time`, `status`) 
            VALUES (?, ?, CURDATE(), CURTIME(), 'active')
        ");
        $stmt->execute([$course_id, $lecturer_id]);
        $sessionId = $pdo->lastInsertId();

        echo json_encode([
            'status' => 'success',
            'session_id' => $sessionId,
            'message' => 'Attendance session launched successfully.'
        ]);
        exit;
    }

    // ---------------------------------------------------------
    // ACTION: END SESSION
    // ---------------------------------------------------------
    if ($action === 'end_session') {
        $session_id = (int)($_POST['session_id'] ?? 0);
        $lecturer_id = $_SESSION['reference_id'] ?? 0;

        if ($session_id <= 0) {
            throw new Exception("Invalid session ID parameter.");
        }

        // Close session
        $stmt = $pdo->prepare("UPDATE `attendance_sessions` SET `status` = 'closed' WHERE `id` = ? AND `lecturer_id` = ?");
        $stmt->execute([$session_id, $lecturer_id]);

        echo json_encode([
            'status' => 'success',
            'message' => 'Attendance session closed.'
        ]);
        exit;
    }

    // ---------------------------------------------------------
    // ACTION: MARK PRESENT (BIOMETRIC CHECK-IN)
    // ---------------------------------------------------------
    if ($action === 'mark_present') {
        $session_id = (int)($_POST['session_id'] ?? 0);
        $student_id = (int)($_POST['student_id'] ?? 0);

        if ($session_id <= 0 || $student_id <= 0) {
            throw new Exception("Invalid Session or Student registry parameters.");
        }

        // 1. Verify session is active
        $stmt = $pdo->prepare("SELECT `status` FROM `attendance_sessions` WHERE `id` = ? LIMIT 1");
        $stmt->execute([$session_id]);
        $sessionStatus = $stmt->fetchColumn();

        if ($sessionStatus !== 'active') {
            throw new Exception("This attendance session has been closed.");
        }

        // 2. Prevent duplicate check-in
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `attendance_records` WHERE `session_id` = ? AND `student_id` = ?");
        $stmt->execute([$session_id, $student_id]);
        if ($stmt->fetchColumn() > 0) {
            // Already marked, output a soft message
            echo json_encode([
                'status' => 'info',
                'message' => 'Attendance already logged for this student.'
            ]);
            exit;
        }

        // 3. Mark attendance
        $stmt = $pdo->prepare("
            INSERT INTO `attendance_records` (`session_id`, `student_id`, `status`, `marked_time`, `marked_by`) 
            VALUES (?, ?, 'present', CURTIME(), 'facial')
        ");
        $stmt->execute([$session_id, $student_id]);

        // Fetch student details for client confirmation toast
        $stmt = $pdo->prepare("SELECT `name`, `matric_number` FROM `students` WHERE `id` = ? LIMIT 1");
        $stmt->execute([$student_id]);
        $studentInfo = $stmt->fetch();

        echo json_encode([
            'status' => 'success',
            'message' => 'Attendance recorded successfully.',
            'student' => $studentInfo
        ]);
        exit;
    }

    throw new Exception("Invalid API action specified.");

} catch (Exception $e) {
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
}

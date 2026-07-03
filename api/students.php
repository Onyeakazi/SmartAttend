<?php
/**
 * SmartAttend - Students AJAX Descriptor Feed
 * Feeds registered student descriptors (128-float JSON string) to the browser 
 * client-side face matcher. Only accessible by Admins and Lecturers.
 */

header('Content-Type: application/json');

include_once __DIR__ . '/../includes/auth.php';

// Access restrictions check
if (!is_logged_in() || !in_array($_SESSION['role'], ['admin', 'lecturer'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit;
}

try {
    // Fetch all students who have valid facial descriptors enrolled
    $stmt = $pdo->query("
        SELECT `id`, `name`, `matric_number`, `facial_descriptor` 
        FROM `students` 
        WHERE `facial_descriptor` IS NOT NULL AND `facial_descriptor` != ''
    ");
    $students = $stmt->fetchAll();

    echo json_encode([
        'status' => 'success',
        'data' => $students
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}

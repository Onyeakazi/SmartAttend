<?php
/**
 * SmartAttend - Student Management (CRUD & Face Enrollment)
 * Handles student biographical registrations, file uploads for passports, 
 * base64 cropping for face biometrics, and 128-float coordinate array storage.
 */

include_once __DIR__ . '/../includes/auth.php';
require_role('admin');

$action = isset($_GET['action']) ? sanitize($_GET['action']) : 'list';
$studentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$errors = [];
$successMsg = '';

// ---------------------------------------------------------
// 1. ADD / EDIT SUBMISSION PROCESSOR
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['add', 'edit'])) {
    // Validate CSRF
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security verification failed (CSRF).';
    } else {
        $matric_number = strtoupper(trim(sanitize($_POST['matric_number'])));
        $name = trim(sanitize($_POST['name']));
        $department = trim(sanitize($_POST['department']));
        $level = trim(sanitize($_POST['level']));
        $gender = trim(sanitize($_POST['gender']));
        $email = trim(sanitize($_POST['email']));
        $phone = trim(sanitize($_POST['phone']));
        
        $password = $_POST['password'];
        $facial_descriptor = $_POST['facial_descriptor'] ?? '';
        $captured_face_data = $_POST['captured_face_data'] ?? '';

        // Basic inputs check
        if (empty($matric_number) || empty($name) || empty($department) || empty($level) || empty($gender) || empty($email) || empty($phone)) {
            $errors[] = 'All profile details fields are required.';
        }

        // Biometrics check on additions
        if ($action === 'add') {
            if (empty($facial_descriptor) || empty($captured_face_data)) {
                $errors[] = 'Facial biometric enrollment is required for new students.';
            }
            if (!isset($_FILES['passport_photo']) || $_FILES['passport_photo']['error'] !== UPLOAD_ERR_OK) {
                $errors[] = 'Passport photograph upload is required.';
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // 1. File Upload: Passport Photo
                $passportPath = '';
                if (isset($_FILES['passport_photo']) && $_FILES['passport_photo']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['passport_photo']['name'], PATHINFO_EXTENSION));
                    $allowedExts = ['jpg', 'jpeg', 'png'];
                    
                    if (!in_array($ext, $allowedExts)) {
                        throw new Exception("Invalid passport image format. Only JPG, JPEG, and PNG are allowed.");
                    }
                    
                    $safeMatric = str_replace('/', '_', $matric_number);
                    $passportName = $safeMatric . '_passport_' . time() . '.' . $ext;
                    $passportDest = __DIR__ . '/../uploads/students/passport/' . $passportName;
                    
                    if (move_uploaded_file($_FILES['passport_photo']['tmp_name'], $passportDest)) {
                        $passportPath = 'uploads/students/passport/' . $passportName;
                    } else {
                        throw new Exception("Failed to write passport photo file on disk.");
                    }
                }

                // 2. Base64 Crop: Captured Face Image
                $facePath = '';
                if (!empty($captured_face_data)) {
                    $data = explode(',', $captured_face_data);
                    if (count($data) > 1) {
                        $decoded = base64_decode($data[1]);
                        $safeMatric = str_replace('/', '_', $matric_number);
                        $faceName = $safeMatric . '_face_' . time() . '.jpg';
                        $faceDest = __DIR__ . '/../uploads/students/face/' . $faceName;
                        
                        if (file_put_contents($faceDest, $decoded) !== false) {
                            $facePath = 'uploads/students/face/' . $faceName;
                        } else {
                            throw new Exception("Failed to save captured crop image on disk.");
                        }
                    }
                }

                if ($action === 'add') {
                    // Check duplicate Matric or Username
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `students` WHERE `matric_number` = ?");
                    $stmt->execute([$matric_number]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception("Matric Number '$matric_number' is already registered.");
                    }

                    // 1. Write Student Record
                    $stmt = $pdo->prepare("
                        INSERT INTO `students` (`matric_number`, `name`, `department`, `level`, `gender`, `email`, `phone`, `passport_photo`, `captured_face`, `facial_descriptor`) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$matric_number, $name, $department, $level, $gender, $email, $phone, $passportPath, $facePath, $facial_descriptor]);
                    $newStudentId = $pdo->lastInsertId();

                    // 2. Write User login
                    $studentPass = !empty($password) ? $password : $matric_number; // fallback is Matric No
                    $hashedPass = password_hash($studentPass, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("INSERT INTO `users` (`username`, `password`, `role`, `reference_id`) VALUES (?, ?, 'student', ?)");
                    $stmt->execute([$matric_number, $hashedPass, $newStudentId]);

                    $successMsg = 'Student profile and biometrics enrolled successfully.';
                } else {
                    // Edit Student
                    $stmt = $pdo->prepare("SELECT * FROM `students` WHERE `id` = ?");
                    $stmt->execute([$studentId]);
                    $student = $stmt->fetch();
                    if (!$student) {
                        throw new Exception("Target Student profile not found.");
                    }

                    // Duplicate Matric check
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `students` WHERE `matric_number` = ? AND `id` != ?");
                    $stmt->execute([$matric_number, $studentId]);
                    if ($stmt->fetchColumn() > 0) {
                        throw new Exception("Matric Number '$matric_number' is already registered on another profile.");
                    }

                    // Keep old paths if no overrides uploaded
                    $finalPassport = !empty($passportPath) ? $passportPath : $student['passport_photo'];
                    $finalFace = !empty($facePath) ? $facePath : $student['captured_face'];
                    $finalDescriptor = !empty($facial_descriptor) ? $facial_descriptor : $student['facial_descriptor'];

                    // 1. Update Profile
                    $stmt = $pdo->prepare("
                        UPDATE `students` 
                        SET `matric_number` = ?, `name` = ?, `department` = ?, `level` = ?, `gender` = ?, `email` = ?, `phone` = ?, `passport_photo` = ?, `captured_face` = ?, `facial_descriptor` = ? 
                        WHERE `id` = ?
                    ");
                    $stmt->execute([$matric_number, $name, $department, $level, $gender, $email, $phone, $finalPassport, $finalFace, $finalDescriptor, $studentId]);

                    // 2. Update user login username/password
                    $stmt = $pdo->prepare("SELECT `id` FROM `users` WHERE `role` = 'student' AND `reference_id` = ? LIMIT 1");
                    $stmt->execute([$studentId]);
                    $userId = $stmt->fetchColumn();

                    if ($userId) {
                        if (!empty($password)) {
                            $hashedPass = password_hash($password, PASSWORD_BCRYPT);
                            $stmt = $pdo->prepare("UPDATE `users` SET `username` = ?, `password` = ? WHERE `id` = ?");
                            $stmt->execute([$matric_number, $hashedPass, $userId]);
                        } else {
                            $stmt = $pdo->prepare("UPDATE `users` SET `username` = ? WHERE `id` = ?");
                            $stmt->execute([$matric_number, $userId]);
                        }
                    }

                    $successMsg = 'Student profile updated successfully.';
                }

                $pdo->commit();
                set_flash_message('success', $successMsg);
                header("Location: students.php");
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
if ($action === 'delete' && $studentId > 0) {
    try {
        $pdo->beginTransaction();

        // Fetch filenames to clear disk files
        $stmt = $pdo->prepare("SELECT `passport_photo`, `captured_face` FROM `students` WHERE `id` = ?");
        $stmt->execute([$studentId]);
        $row = $stmt->fetch();
        
        if ($row) {
            if (!empty($row['passport_photo']) && file_exists(__DIR__ . '/../' . $row['passport_photo'])) {
                @unlink(__DIR__ . '/../' . $row['passport_photo']);
            }
            if (!empty($row['captured_face']) && file_exists(__DIR__ . '/../' . $row['captured_face'])) {
                @unlink(__DIR__ . '/../' . $row['captured_face']);
            }
        }

        // Delete from users login
        $stmt = $pdo->prepare("DELETE FROM `users` WHERE `role` = 'student' AND `reference_id` = ?");
        $stmt->execute([$studentId]);

        // Delete profile
        $stmt = $pdo->prepare("DELETE FROM `students` WHERE `id` = ?");
        $stmt->execute([$studentId]);

        $pdo->commit();
        set_flash_message('success', 'Student record deleted successfully.');
    } catch (PDOException $e) {
        $pdo->rollBack();
        set_flash_message('danger', 'Failed to delete student record: ' . $e->getMessage());
    }
    header("Location: students.php");
    exit;
}

$pageTitle = 'SmartAttend - Manage Students';
include_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Students</li>
        </ol>
    </nav>
    <?php if ($action === 'list'): ?>
        <a href="students.php?action=add" class="btn btn-primary btn-sm px-3 shadow-sm fw-semibold">
            <i class="bi bi-person-plus-fill me-1"></i> Enroll Student
        </a>
    <?php else: ?>
        <a href="students.php" class="btn btn-outline-secondary btn-sm px-3 fw-semibold">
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
     SUB-VIEW: ADD / EDIT ENROLLMENT FORM
     --------------------------------------------------------- -->
<?php if (in_array($action, ['add', 'edit'])):
    $formTitle = 'Enroll New Student';
    $formData = [
        'matric_number' => '', 'name' => '', 'department' => '', 
        'level' => 'ND I', 'gender' => 'male', 'email' => '', 'phone' => '',
        'passport_photo' => '', 'captured_face' => '', 'facial_descriptor' => ''
    ];

    if ($action === 'edit' && $studentId > 0) {
        $formTitle = 'Edit Student Profile';
        try {
            $stmt = $pdo->prepare("SELECT * FROM `students` WHERE `id` = ? LIMIT 1");
            $stmt->execute([$studentId]);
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
        <div class="col-md-10 offset-md-1">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white border-bottom py-3">
                    <h5 class="card-title mb-0"><?php echo htmlspecialchars($formTitle); ?></h5>
                </div>
                <div class="card-body p-4">
                    <form action="students.php?action=<?php echo $action; ?>&id=<?php echo $studentId; ?>" method="POST" enctype="multipart/form-data">
                        <?php echo csrf_input(); ?>
                        
                        <!-- Hidden inputs for face captures -->
                        <input type="hidden" name="facial_descriptor" id="facial_descriptor" value="<?php echo htmlspecialchars($formData['facial_descriptor']); ?>">
                        <input type="hidden" name="captured_face_data" id="captured_face_data" value="">

                        <div class="row">
                            <!-- Left: Bio Inputs -->
                            <div class="col-md-7 border-end">
                                <h6 class="text-primary mb-3"><i class="bi bi-person-fill me-1"></i>Personal Details</h6>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="matric_number" class="form-label">Matric Number</label>
                                        <input type="text" class="form-control" id="matric_number" name="matric_number" value="<?php echo htmlspecialchars($formData['matric_number']); ?>" placeholder="FPN/ND/CS/..." required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="name" class="form-label">Full Name</label>
                                        <input type="text" class="form-control" id="name" name="name" value="<?php echo htmlspecialchars($formData['name']); ?>" placeholder="e.g. John Doe" required>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="department" class="form-label">Department</label>
                                        <input type="text" class="form-control" id="department" name="department" value="<?php echo htmlspecialchars($formData['department']); ?>" placeholder="e.g. Computer Science" required>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="level" class="form-label">Level</label>
                                        <select class="form-select" id="level" name="level" required>
                                            <option value="ND I" <?php echo $formData['level'] === 'ND I' ? 'selected' : ''; ?>>ND I</option>
                                            <option value="ND II" <?php echo $formData['level'] === 'ND II' ? 'selected' : ''; ?>>ND II</option>
                                            <option value="HND I" <?php echo $formData['level'] === 'HND I' ? 'selected' : ''; ?>>HND I</option>
                                            <option value="HND II" <?php echo $formData['level'] === 'HND II' ? 'selected' : ''; ?>>HND II</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label for="gender" class="form-label">Gender</label>
                                        <select class="form-select" id="gender" name="gender" required>
                                            <option value="male" <?php echo $formData['gender'] === 'male' ? 'selected' : ''; ?>>Male</option>
                                            <option value="female" <?php echo $formData['gender'] === 'female' ? 'selected' : ''; ?>>Female</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="phone" class="form-label">Phone Number</label>
                                        <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($formData['phone']); ?>" placeholder="e.g. 080..." required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="email" class="form-label">Email Address</label>
                                        <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($formData['email']); ?>" placeholder="student@gmail.com" required>
                                    </div>
                                </div>

                                <div class="mb-3 col-md-8">
                                    <label for="password" class="form-label">Portal Password <?php echo $action === 'edit' ? '<small class="text-muted">(Leave blank to keep current)</small>' : ''; ?></label>
                                    <input type="password" class="form-control" id="password" name="password" placeholder="Defaults to Matric Number if blank">
                                </div>

                                <div class="mb-3 col-md-8">
                                    <label for="passport_photo" class="form-label">Passport Photograph</label>
                                    <input type="file" class="form-control" id="passport_photo" name="passport_photo" accept="image/*" <?php echo $action === 'add' ? 'required' : ''; ?>>
                                    <?php if ($action === 'edit' && !empty($formData['passport_photo'])): ?>
                                        <small class="text-muted d-block mt-1">Current file: <a href="<?php echo get_base_url() . '/' . $formData['passport_photo']; ?>" target="_blank"><?php echo basename($formData['passport_photo']); ?></a></small>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Right: Webcam Enrollment & Display thumbnails -->
                            <div class="col-md-5 ps-md-4 mt-4 mt-md-0 d-flex flex-column align-items-center text-center">
                                <h6 class="text-primary mb-3 w-100 text-start"><i class="bi bi-camera-video-fill me-1"></i>Biometric Biometrics</h6>
                                
                                <div class="mb-4">
                                    <div class="rounded bg-light border d-flex flex-column align-items-center justify-content-center p-3" style="width: 140px; height: 140px; position: relative;">
                                        <span class="text-muted small fw-semibold mb-2">Captured Crop</span>
                                        <div id="croppedFaceContainer">
                                            <?php if ($action === 'edit' && !empty($formData['captured_face']) && file_exists(__DIR__ . '/../' . $formData['captured_face'])): ?>
                                                <img src="<?php echo get_base_url() . '/' . htmlspecialchars($formData['captured_face']); ?>" alt="Face Crop" class="rounded border" style="width: 80px; height: 80px; object-fit: cover;">
                                            <?php else: ?>
                                                <i class="bi bi-camera-video text-muted fs-1"></i>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <button type="button" class="btn btn-outline-primary px-4 fw-semibold w-auto mb-3" data-bs-toggle="modal" data-bs-target="#cameraModal">
                                    <i class="bi bi-camera me-1"></i> Open Scanner & Capture
                                </button>
                                
                                <div id="enrollmentStatusBadge">
                                    <?php if ($action === 'edit' && !empty($formData['facial_descriptor'])): ?>
                                        <span class="badge bg-success bg-opacity-10 text-success"><i class="bi bi-check-circle-fill me-1"></i>Facial Registry Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger bg-opacity-10 text-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i>Face Unenrolled</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="mt-5 text-end">
                            <button type="submit" class="btn btn-primary px-5 fw-semibold w-auto">Save Student Account</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- ---------------------------------------------------------
         WEBCAM CAPTURE MODAL
         --------------------------------------------------------- -->
    <div class="modal fade" id="cameraModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="cameraModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0">
                <div class="modal-header bg-primary text-white py-3">
                    <h5 class="modal-title" id="cameraModalLabel"><i class="bi bi-camera-video-fill me-2"></i>Biometric Scanner Enrollment</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close" onclick="stopWebcam()"></button>
                </div>
                <div class="modal-body p-4 text-center">
                    <div class="alert alert-info text-start mb-3 border-0 py-2 small" id="scanAlert">
                        <i class="bi bi-info-circle-fill me-1"></i> Initializing camera and face-api model files. Please stand in front of the lens.
                    </div>
                    
                    <div class="camera-wrapper mx-auto mb-4" style="max-width: 320px; border-radius: 8px;">
                        <video id="webcamVideo" class="camera-stream" autoplay muted playsinline width="320" height="240"></video>
                        <canvas id="overlayCanvas" class="camera-overlay" width="320" height="240"></canvas>
                    </div>

                    <div class="d-flex justify-content-between gap-2">
                        <button type="button" class="btn btn-outline-secondary w-50" data-bs-dismiss="modal" onclick="stopWebcam()">Cancel</button>
                        <button type="button" class="btn btn-success w-50 fw-semibold" id="captureBtn" onclick="enrollFace()" disabled>Scan Face</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Load Local face-api.js scripts -->
    <script src="<?php echo get_base_url(); ?>/assets/js/face-api.js"></script>
    <script>
        let webcamStream = null;
        let detectionInterval = null;
        let isModelLoaded = false;
        let lastDescriptor = null;
        let lastFaceCrop = null;

        const video = document.getElementById('webcamVideo');
        const canvas = document.getElementById('overlayCanvas');
        const scanAlert = document.getElementById('scanAlert');
        const captureBtn = document.getElementById('captureBtn');

        // Modal triggers camera open
        const cameraModal = document.getElementById('cameraModal');
        cameraModal.addEventListener('shown.bs.modal', async () => {
            await startWebcam();
        });

        async function startWebcam() {
            scanAlert.className = "alert alert-warning py-2 mb-3 border-0 small";
            scanAlert.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Loading local AI model weights...';
            captureBtn.disabled = true;

            try {
                // 1. Load face-api models locally
                if (!isModelLoaded) {
                    const modelPath = '<?php echo get_base_url(); ?>/assets/models';
                    await faceapi.nets.tinyFaceDetector.loadFromUri(modelPath);
                    await faceapi.nets.faceLandmark68Net.loadFromUri(modelPath);
                    await faceapi.nets.faceRecognitionNet.loadFromUri(modelPath);
                    isModelLoaded = true;
                }

                scanAlert.innerHTML = '<i class="bi bi-camera me-1"></i> Opening camera feed...';

                // 2. Open Stream
                webcamStream = await navigator.mediaDevices.getUserMedia({
                    video: { width: 320, height: 240, facingMode: "user" }
                });
                video.srcObject = webcamStream;
                
                video.onplay = () => {
                    scanAlert.className = "alert alert-info py-2 mb-3 border-0 small";
                    scanAlert.innerHTML = '<i class="bi bi-person-fill me-1"></i> Face scanner ready. Looking for face coordinates...';
                    
                    // Start detection loops
                    runDetectionLoop();
                };

            } catch (err) {
                scanAlert.className = "alert alert-danger py-2 mb-3 border-0 small";
                scanAlert.innerHTML = '<i class="bi bi-exclamation-octagon-fill me-1"></i> Access Denied: Webcam is blocked or missing.';
                console.error(err);
            }
        }

        function runDetectionLoop() {
            const displaySize = { width: 320, height: 240 };
            faceapi.matchDimensions(canvas, displaySize);

            detectionInterval = setInterval(async () => {
                if (video.paused || video.ended) return;

                const detection = await faceapi.detectSingleFace(
                    video, 
                    new faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.5 })
                ).withFaceLandmarks().withFaceDescriptor();

                // Clear canvas
                const ctx = canvas.getContext('2d');
                ctx.clearRect(0, 0, canvas.width, canvas.height);

                if (detection) {
                    // Draw detected face box
                    const resized = faceapi.resizeResults(detection, displaySize);
                    faceapi.draw.drawDetections(canvas, resized);

                    // Save descriptor coordinates
                    lastDescriptor = Array.from(detection.descriptor);
                    
                    // Crop face to base64
                    const box = detection.detection.box;
                    const cropCanvas = document.createElement('canvas');
                    cropCanvas.width = 150;
                    cropCanvas.height = 150;
                    const cropCtx = cropCanvas.getContext('2d');
                    
                    // Draw cropped face (padding slightly)
                    cropCtx.drawImage(
                        video, 
                        box.x - 10, box.y - 15, box.width + 20, box.height + 30, 
                        0, 0, 150, 150
                    );
                    lastFaceCrop = cropCanvas.toDataURL('image/jpeg');

                    // Allow captures
                    captureBtn.disabled = false;
                    scanAlert.className = "alert alert-success py-2 mb-3 border-0 small";
                    scanAlert.innerHTML = '<i class="bi bi-shield-check me-1"></i> Face detected! Click "Scan Face" to enroll.';
                } else {
                    captureBtn.disabled = true;
                    scanAlert.className = "alert alert-info py-2 mb-3 border-0 small";
                    scanAlert.innerHTML = '<i class="bi bi-person-fill me-1"></i> Face scanner ready. Looking for face coordinates...';
                }
            }, 300);
        }

        function enrollFace() {
            if (lastDescriptor && lastFaceCrop) {
                // Populate inputs
                document.getElementById('facial_descriptor').value = JSON.stringify(lastDescriptor);
                document.getElementById('captured_face_data').value = lastFaceCrop;

                // Update Form UI preview
                const faceContainer = document.getElementById('croppedFaceContainer');
                faceContainer.innerHTML = `<img src="${lastFaceCrop}" alt="Crop" class="rounded border animate-pulse" style="width: 80px; height: 80px; object-fit: cover;">`;

                const badge = document.getElementById('enrollmentStatusBadge');
                badge.innerHTML = '<span class="badge bg-success bg-opacity-10 text-success"><i class="bi bi-check-circle-fill me-1"></i>Biometrics Scanned (Save to confirm)</span>';

                // Close and Stop
                stopWebcam();
                
                // Trigger Bootstrap Close
                const modal = bootstrap.Modal.getInstance(cameraModal);
                modal.hide();
            }
        }

        function stopWebcam() {
            if (detectionInterval) {
                clearInterval(detectionInterval);
                detectionInterval = null;
            }
            if (webcamStream) {
                webcamStream.getTracks().forEach(track => track.stop());
                webcamStream = null;
            }
            video.srcObject = null;
            const ctx = canvas.getContext('2d');
            ctx.clearRect(0, 0, canvas.width, canvas.height);
        }
    </script>

<!-- ---------------------------------------------------------
     SUB-VIEW: LIST VIEW
     --------------------------------------------------------- -->
<?php else: ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom py-3">
            <h5 class="card-title mb-0">Students Registry Catalog</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive border-0 shadow-none m-0">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Photo</th>
                            <th>Matric Number</th>
                            <th>Full Name</th>
                            <th>Department</th>
                            <th>Level</th>
                            <th>Gender</th>
                            <th>Biometrics</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        try {
                            $q = $pdo->query("SELECT * FROM `students` ORDER BY `name` ASC");
                            $students = $q->fetchAll();

                            if (empty($students)) {
                                echo '<tr>
                                        <td colspan="8" class="text-center text-muted py-5">
                                            <i class="bi bi-people fs-2 d-block mb-2"></i>
                                            No student records enrolled in the system.
                                        </td>
                                      </tr>';
                            } else {
                                foreach ($students as $row) {
                                    $passport = !empty($row['passport_photo']) && file_exists(__DIR__ . '/../' . $row['passport_photo']) 
                                        ? get_base_url() . '/' . $row['passport_photo'] 
                                        : get_base_url() . '/assets/images/placeholder.png'; // placeholder defaults or blank
                                    
                                    $hasBiometrics = !empty($row['facial_descriptor']) 
                                        ? '<span class="badge bg-success bg-opacity-10 text-success text-uppercase small" style="font-size:0.65rem;">Active</span>' 
                                        : '<span class="badge bg-danger bg-opacity-10 text-danger text-uppercase small" style="font-size:0.65rem;">Missing</span>';

                                    echo '<tr>
                                            <td>
                                                <img src="' . htmlspecialchars($passport) . '" alt="Passport" class="rounded-circle border" style="width: 38px; height: 38px; object-fit: cover;">
                                            </td>
                                            <td class="fw-semibold">' . htmlspecialchars($row['matric_number']) . '</td>
                                            <td>' . htmlspecialchars($row['name']) . '</td>
                                            <td>' . htmlspecialchars($row['department']) . '</td>
                                            <td>' . htmlspecialchars($row['level']) . '</td>
                                            <td class="text-capitalize">' . htmlspecialchars($row['gender']) . '</td>
                                            <td>' . $hasBiometrics . '</td>
                                            <td class="text-end">
                                                <a href="students.php?action=edit&id=' . $row['id'] . '" class="btn btn-outline-primary btn-sm me-1" title="Edit Profile">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <a href="students.php?action=delete&id=' . $row['id'] . '" class="btn btn-outline-danger btn-sm" onclick="return confirm(\'Warning: Deleting this student will permanently erase their biometrics, check-in logs, and system account. Continue?\')" title="Delete Record">
                                                    <i class="bi bi-trash"></i>
                                                </a>
                                            </td>
                                          </tr>';
                                }
                            }
                        } catch (PDOException $e) {
                            echo '<tr><td colspan="8" class="text-center text-danger py-4">Error loading records: ' . htmlspecialchars($e->getMessage()) . '</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>

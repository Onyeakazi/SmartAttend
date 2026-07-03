/**
 * SmartAttend - AI Camera Scanning Engine
 * Wraps face-api.js detection, maps live coordinates, initializes descriptor 
 * matches, and communicates with AJAX loggers.
 */

class SmartAttendScanner {
    constructor(config) {
        this.video = config.videoElement;
        this.canvas = config.canvasElement;
        this.sessionId = config.sessionId;
        this.statusAlert = config.statusAlertElement;
        this.presentList = config.presentListElement;
        this.presentCount = config.presentCountElement;
        this.baseUrl = config.baseUrl || '..';
        
        this.stream = null;
        this.intervalId = null;
        this.faceMatcher = null;
        this.scannedIds = new Set();
        this.isProcessing = false;
        
        // Threshold: Lower is stricter (0.45 - 0.6 is typical)
        this.matchThreshold = 0.55; 
        this.lastUnrecognizedToastTime = 0;
    }

    /**
     * Set visual notification alerts on the UI
     */
    updateStatus(message, type = 'info') {
        if (!this.statusAlert) return;
        this.statusAlert.className = `alert alert-${type} py-2 mb-3 border-0 small`;
        
        let icon = 'bi-info-circle-fill';
        if (type === 'success') icon = 'bi-check-circle-fill';
        if (type === 'danger') icon = 'bi-exclamation-octagon-fill';
        if (type === 'warning') icon = 'bi-hourglass-split';
        
        this.statusAlert.innerHTML = `<i class="bi ${icon} me-1"></i> ${message}`;
    }

    /**
     * Load AI weights, fetch reference profiles and create the LabeledFaceMatcher
     */
    async loadModelsAndProfiles() {
        try {
            this.updateStatus('Loading local face-api.js neural weights...', 'warning');
            
            const modelPath = `${this.baseUrl}/assets/models`;
            await faceapi.nets.tinyFaceDetector.loadFromUri(modelPath);
            await faceapi.nets.faceLandmark68Net.loadFromUri(modelPath);
            await faceapi.nets.faceRecognitionNet.loadFromUri(modelPath);
            
            this.updateStatus('Fetching student profiles for verification...', 'warning');
            
            const response = await fetch(`${this.baseUrl}/api/students.php`);
            const result = await response.json();
            
            if (result.status !== 'success') {
                throw new Error(result.message || 'Failed to download student parameters.');
            }

            const labeledDescriptors = [];
            result.data.forEach(student => {
                try {
                    const descArray = JSON.parse(student.facial_descriptor);
                    const floatArray = new Float32Array(descArray);
                    labeledDescriptors.push(new faceapi.LabeledFaceDescriptors(
                        student.id.toString(), // label is the student database ID
                        [floatArray]
                    ));
                } catch (err) {
                    console.warn(`Unable to parse descriptor for Student ID ${student.id}: `, err);
                }
            });

            if (labeledDescriptors.length === 0) {
                console.warn('Registry check: No students have registered biometrics.');
                this.faceMatcher = null;
            } else {
                this.faceMatcher = new faceapi.FaceMatcher(labeledDescriptors, this.matchThreshold);
            }
            this.updateStatus('AI validation engine initialized. Starting camera...', 'warning');
            return true;
        } catch (err) {
            this.updateStatus(`Initialization error: ${err.message}`, 'danger');
            console.error(err);
            return false;
        }
    }

    /**
     * Connect webcam stream to video element
     */
    async start() {
        const loaded = await this.loadModelsAndProfiles();
        if (!loaded) return;

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: { width: 480, height: 360, facingMode: "user" }
            });
            this.video.srcObject = this.stream;
            
            this.video.onplay = () => {
                this.updateStatus('Scanner active. Stand in front of the camera.', 'success');
                this.beginScanningLoop();
            };
        } catch (err) {
            this.updateStatus('Camera block: Please grant permission to access the webcam.', 'danger');
            console.error(err);
        }
    }

    /**
     * Continuous frame processing loop
     */
    beginScanningLoop() {
        const displaySize = { width: this.video.videoWidth || 480, height: this.video.videoHeight || 360 };
        faceapi.matchDimensions(this.canvas, displaySize);

        this.intervalId = setInterval(async () => {
            if (this.video.paused || this.video.ended || this.isProcessing) return;

            const detection = await faceapi.detectSingleFace(
                this.video, 
                new faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.5 })
            ).withFaceLandmarks().withFaceDescriptor();

            // Clear coordinate drawings
            const ctx = this.canvas.getContext('2d');
            ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);

            if (detection) {
                // Draw coordinate border bounding box
                const resized = faceapi.resizeResults(detection, displaySize);
                faceapi.draw.drawDetections(this.canvas, resized);

                 if (this.faceMatcher) {
                     const match = this.faceMatcher.findBestMatch(detection.descriptor);
                     const matchedStudentId = match.label;
                     const distance = match.distance;

                     if (matchedStudentId !== 'unknown') {
                         // Match Found! Process check-in
                         this.triggerCheckIn(parseInt(matchedStudentId));
                     } else {
                         const now = Date.now();
                         if (now - this.lastUnrecognizedToastTime > 3000) {
                             this.showVisualToast('Student Not Recognized', 'danger');
                             this.lastUnrecognizedToastTime = now;
                         }
                     }
                 } else {
                     const now = Date.now();
                     if (now - this.lastUnrecognizedToastTime > 3000) {
                         this.showVisualToast('Student Not Recognized', 'danger');
                         this.lastUnrecognizedToastTime = now;
                     }
                 }
            }
        }, 400); // 2.5 frames per second is optimal for local detection
    }

    /**
     * Triggers check-in verification AJAX posts
     */
    async triggerCheckIn(studentId) {
        if (this.scannedIds.has(studentId) || this.isProcessing) {
            return; // prevent repeated triggers
        }

        this.isProcessing = true;
        this.updateStatus('Verifying face biometrics...', 'warning');

        try {
            const formData = new FormData();
            formData.append('action', 'mark_present');
            formData.append('session_id', this.sessionId);
            formData.append('student_id', studentId);

            const res = await fetch(`${this.baseUrl}/api/attendance.php`, {
                method: 'POST',
                body: formData
            });
            const result = await res.json();

            if (result.status === 'success' || result.status === 'info') {
                this.scannedIds.add(studentId);
                
                if (result.status === 'success') {
                    // Visual confirmation
                    this.showVisualToast(`Match Found: ${result.student.name}`, 'success');
                    this.appendPresentStudent(result.student);
                } else {
                    this.showVisualToast(result.message, 'info');
                }
                
                this.updateStatus('Scanner active. Stand in front of the camera.', 'success');
            } else {
                this.updateStatus(`Log error: ${result.message}`, 'danger');
            }
        } catch (err) {
            this.updateStatus(`Connection breakdown: ${err.message}`, 'danger');
        } finally {
            this.isProcessing = false;
        }
    }

    /**
     * Appends present student to list
     */
    appendPresentStudent(student) {
        if (!this.presentList) return;

        // Remove placeholder card if first student
        const placeholder = this.presentList.querySelector('.placeholder-item');
        if (placeholder) {
            placeholder.remove();
        }

        const now = new Date();
        const timeString = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });

        const li = document.createElement('div');
        li.className = 'list-group-item border-0 border-bottom d-flex justify-content-between align-items-center py-3';
        li.innerHTML = `
            <div>
                <h6 class="mb-0 fw-semibold text-dark">${student.name}</h6>
                <small class="text-muted text-monospace">${student.matric_number}</small>
            </div>
            <span class="badge bg-success bg-opacity-10 text-success">${timeString}</span>
        `;
        
        this.presentList.insertBefore(li, this.presentList.firstChild);

        // Update count badge
        if (this.presentCount) {
            this.presentCount.textContent = this.scannedIds.size;
        }
    }

    /**
     * Displays a temporary overlay notification message in the camera container
     */
    showVisualToast(message, type) {
        // Clear any existing toasts to prevent stacking issues inside the stream container
        const existingToast = document.querySelector('.checkin-toast');
        if (existingToast) {
            existingToast.remove();
        }

        const toast = document.createElement('div');
        toast.className = `checkin-toast d-flex align-items-center justify-content-center`;
        
        let borderClass = 'border-success text-success';
        let bgStyle = 'background-color: rgba(20, 83, 45, 0.95);';
        let icon = 'bi-check-circle-fill';

        if (type === 'danger') {
            borderClass = 'border-danger text-danger';
            bgStyle = 'background-color: rgba(127, 29, 29, 0.95);';
            icon = 'bi-x-circle-fill';
        } else if (type === 'info') {
            borderClass = 'border-info text-info';
            bgStyle = 'background-color: rgba(30, 41, 59, 0.95);';
            icon = 'bi-info-circle-fill';
        }

        toast.style = bgStyle;
        toast.innerHTML = `<i class="bi ${icon} fs-4 me-2"></i> <span class="fw-semibold">${message}</span>`;
        
        // Append to camera parent container
        const parent = this.video.parentNode;
        parent.appendChild(toast);

        // Auto dismiss after 2.5 seconds
        setTimeout(() => {
            toast.remove();
        }, 2500);
    }

    /**
     * Terminate stream and clear intervals
     */
    stop() {
        if (this.intervalId) {
            clearInterval(this.intervalId);
            this.intervalId = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach(track => track.stop());
            this.stream = null;
        }
        this.video.srcObject = null;
        const ctx = this.canvas.getContext('2d');
        ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
    }
}

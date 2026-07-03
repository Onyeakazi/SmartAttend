<?php
/**
 * SmartAttend - Authentication & Security Middleware
 * Manages secure sessions, multi-role access controls, input sanitization, 
 * CSRF validations, and dynamic URL resolution.
 */

if (session_status() === PHP_SESSION_NONE) {
    // Enable secure session cookie settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

// 1. DYNAMIC URL RESOLUTION HELPER
if (!function_style_exists('get_base_url')) {
    function get_base_url() {
        $project_dir = str_replace('\\', '/', dirname(__DIR__));
        $document_root = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']);
        $base_path = str_replace($document_root, '', $project_dir);
        
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        
        return rtrim($protocol . $host . $base_path, '/');
    }
}

// Helper to check function existence without duplicates in multi-includes
function function_style_exists($name) {
    return function_exists($name);
}

// 2. AUTHENTICATION & ROLE CHECKS
if (!function_exists('is_logged_in')) {
    function is_logged_in() {
        return isset($_SESSION['user_id']) && isset($_SESSION['role']);
    }
}

if (!function_exists('require_login')) {
    function require_login() {
        if (!is_logged_in()) {
            header("Location: " . get_base_url() . "/index.php?error=session_expired");
            exit;
        }
    }
}

if (!function_exists('require_role')) {
    function require_role($roles) {
        require_login();
        $user_role = $_SESSION['role'];
        
        $allowed = is_array($roles) ? $roles : [$roles];
        if (!in_array($user_role, $allowed)) {
            header("Location: " . get_base_url() . "/index.php?error=unauthorized");
            exit;
        }
    }
}

// 3. CSRF PROTECTION
if (!function_exists('generate_csrf_token')) {
    function generate_csrf_token() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('validate_csrf_token')) {
    function validate_csrf_token($token) {
        if (!isset($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('csrf_input')) {
    function csrf_input() {
        $token = generate_csrf_token();
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
    }
}

// 4. INPUT SANITIZATION
if (!function_exists('sanitize')) {
    function sanitize($data) {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = sanitize($value);
            }
        } else {
            $data = trim($data);
            $data = stripslashes($data);
            $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
        }
        return $data;
    }
}

// 5. FLASH MESSAGES (Bootstrap Alert System)
if (!function_exists('set_flash_message')) {
    function set_flash_message($type, $message) {
        $_SESSION['flash_message'] = [
            'type' => $type, // success, danger, warning, info
            'message' => $message
        ];
    }
}

if (!function_exists('display_flash_messages')) {
    function display_flash_messages() {
        if (isset($_SESSION['flash_message'])) {
            $type = $_SESSION['flash_message']['type'];
            $msg = $_SESSION['flash_message']['message'];
            unset($_SESSION['flash_message']);
            
            $icon = 'bi-info-circle-fill';
            if ($type === 'success') $icon = 'bi-check-circle-fill';
            if ($type === 'danger') $icon = 'bi-exclamation-triangle-fill';
            if ($type === 'warning') $icon = 'bi-exclamation-circle-fill';

            echo '<div class="alert alert-' . htmlspecialchars($type) . ' alert-dismissible fade show shadow-sm" role="alert">
                    <i class="bi ' . htmlspecialchars($icon) . ' me-2"></i>
                    ' . htmlspecialchars($msg) . '
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                  </div>';
        }
    }
}

// Include Database if configured
if (file_exists(__DIR__ . '/db.php')) {
    include_once __DIR__ . '/db.php';
}

// 6. SYSTEM SETTINGS MANAGER
if (!function_exists('get_system_settings')) {
    function get_system_settings() {
        $settingsFile = __DIR__ . '/settings.json';
        $defaults = [
            'school_name' => 'Federal Polytechnic Nekede, Owerri',
            'department' => 'Department of Computer Science',
            'session' => '2025/2026',
            'semester' => 'First Semester'
        ];

        if (file_exists($settingsFile)) {
            $data = json_decode(@file_get_contents($settingsFile), true);
            if (is_array($data)) {
                return array_merge($defaults, $data);
            }
        }
        return $defaults;
    }
}

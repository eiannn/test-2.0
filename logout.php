<?php
require_once 'config.php';
require_once 'includes/security-headers.php';
require_once 'includes/input-sanitizer.php';
require_once 'includes/database.php';

try {
    $pdo = Database::getInstance();
    
    // Validate CSRF token for POST requests
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!Sanitizer::validateCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('Invalid security token');
        }
    }
    
    // Log security event
    if (isset($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("INSERT INTO security_logs (user_id, event_type, description, ip_address, user_agent) 
                              VALUES (?, 'logout', 'User logged out', ?, ?)");
        $stmt->execute([
            $_SESSION['user_id'],
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    }
    
    // Clear all session data
    $_SESSION = [];
    
    // Delete session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Destroy session
    session_destroy();
    
    // Redirect to login page
    header('Location: index.php?logout=1');
    exit;
    
} catch (Exception $e) {
    error_log("Logout error: " . $e->getMessage());
    // Still destroy session on error
    session_destroy();
    header('Location: index.php');
    exit;
}
?>
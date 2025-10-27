<?php
require_once '../config.php';
require_once '../includes/security-headers.php';
require_once '../includes/input-sanitizer.php';
require_once '../includes/auth-system.php';
require_once '../includes/database.php';

header('Content-Type: application/json');

try {
    $pdo = Database::getInstance();
    $auth = new AuthSystem($pdo);
    
    // Validate CSRF token
    if (!Sanitizer::validateCSRFToken($_POST['csrf_token'] ?? '')) {
        throw new Exception('Invalid security token');
    }
    
    // Sanitize inputs
    $email = Sanitizer::validateEmail($_POST['email'] ?? '');
    $password = Sanitizer::cleanInput($_POST['password'] ?? '');
    
    if (!$email) {
        throw new Exception('Invalid email address');
    }
    
    // Check rate limiting
    if (!$auth->checkLoginAttempts($email)) {
        throw new Exception('Too many login attempts. Please try again later.');
    }
    
    // Find user
    $stmt = $pdo->prepare("SELECT id, username, email, password_hash, role, is_active FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if (!$user || !$user['is_active']) {
        $auth->recordFailedAttempt($email);
        throw new Exception('Invalid credentials');
    }
    
    // Verify password
    if (!$auth->verifyPassword($password, $user['password_hash'])) {
        $auth->recordFailedAttempt($email);
        throw new Exception('Invalid credentials');
    }
    
    // Login successful
    $auth->resetLoginAttempts($email);
    $auth->createUserSession($user['id'], $user['username'], $user['role']);
    
    // Update last login
    $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
    $stmt->execute([$user['id']]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Login successful',
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'role' => $user['role']
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Login error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
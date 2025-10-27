<?php
class AuthSystem {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    // Secure Password Hashing
    public function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
    }
    
    // Verify Password
    public function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    // Check Password Strength
    public function checkPasswordStrength($password) {
        $errors = [];
        
        if (strlen($password) < SecurityConfig::PASSWORD_MIN_LENGTH) {
            $errors[] = "Password must be at least " . SecurityConfig::PASSWORD_MIN_LENGTH . " characters";
        }
        
        if (SecurityConfig::PASSWORD_REQUIRE_UPPERCASE && !preg_match('/[A-Z]/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter";
        }
        
        if (SecurityConfig::PASSWORD_REQUIRE_LOWERCASE && !preg_match('/[a-z]/', $password)) {
            $errors[] = "Password must contain at least one lowercase letter";
        }
        
        if (SecurityConfig::PASSWORD_REQUIRE_NUMBERS && !preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number";
        }
        
        if (SecurityConfig::PASSWORD_REQUIRE_SYMBOLS && !preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = "Password must contain at least one special character";
        }
        
        return $errors;
    }
    
    // Check Rate Limiting
    public function checkLoginAttempts($username) {
        try {
            $stmt = $this->pdo->prepare("SELECT attempts, last_attempt FROM login_attempts WHERE username = ? AND last_attempt > DATE_SUB(NOW(), INTERVAL ? SECOND)");
            $stmt->execute([$username, SecurityConfig::LOGIN_TIMEOUT]);
            $result = $stmt->fetch();
            
            if ($result && $result['attempts'] >= SecurityConfig::MAX_LOGIN_ATTEMPTS) {
                return false; // Too many attempts
            }
            
            return true;
        } catch (Exception $e) {
            error_log("Error checking login attempts: " . $e->getMessage());
            return true; // Allow login if there's an error
        }
    }
    
    // Record Failed Login Attempt
    public function recordFailedAttempt($username) {
        try {
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            
            $stmt = $this->pdo->prepare("INSERT INTO login_attempts (username, attempts, last_attempt, ip_address) 
                                       VALUES (?, 1, NOW(), ?) 
                                       ON DUPLICATE KEY UPDATE 
                                       attempts = attempts + 1, last_attempt = NOW(), ip_address = ?");
            $stmt->execute([$username, $ip_address, $ip_address]);
        } catch (Exception $e) {
            error_log("Error recording failed attempt: " . $e->getMessage());
        }
    }
    
    // Reset Login Attempts
    public function resetLoginAttempts($username) {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM login_attempts WHERE username = ?");
            $stmt->execute([$username]);
        } catch (Exception $e) {
            error_log("Error resetting login attempts: " . $e->getMessage());
        }
    }
    
    // Create user session
    public function createUserSession($user_id, $username, $role = 'user') {
        $_SESSION['user_id'] = $user_id;
        $_SESSION['username'] = $username;
        $_SESSION['role'] = $role;
        $_SESSION['login_time'] = time();
        $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? '';
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
    }
    
    // Validate current session
    public function validateSession() {
        if (!isset($_SESSION['user_id']) || 
            !isset($_SESSION['ip_address']) || 
            !isset($_SESSION['user_agent'])) {
            return false;
        }
        
        // Check if IP changed
        if ($_SESSION['ip_address'] !== ($_SERVER['REMOTE_ADDR'] ?? '')) {
            return false;
        }
        
        // Check if user agent changed
        if ($_SESSION['user_agent'] !== ($_SERVER['HTTP_USER_AGENT'] ?? '')) {
            return false;
        }
        
        return true;
    }
}
?>
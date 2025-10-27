<?php
class Sanitizer {
    
    // Sanitize String Input
    public static function cleanInput($data) {
        if (is_array($data)) {
            return array_map([self::class, 'cleanInput'], $data);
        }
        
        if ($data === null) {
            return '';
        }
        
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return $data;
    }
    
    // Validate Email
    public static function validateEmail($email) {
        $email = self::cleanInput($email);
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : false;
    }
    
    // Validate URL
    public static function validateURL($url) {
        $url = self::cleanInput($url);
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : false;
    }
    
    // Sanitize for SQL (use with prepared statements)
    public static function escapeSQL($data) {
        // This is basic - always use prepared statements!
        return addslashes($data);
    }
    
    // Sanitize File Name
    public static function sanitizeFileName($filename) {
        $filename = preg_replace('/[^a-zA-Z0-9\._-]/', '', $filename);
        return basename($filename);
    }
    
    // CSRF Token Generation
    public static function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    // Validate CSRF Token
    public static function validateCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
    
    // Validate and sanitize numeric input
    public static function validateNumber($number, $min = null, $max = null) {
        if (!is_numeric($number)) {
            return false;
        }
        
        $number = floatval($number);
        
        if ($min !== null && $number < $min) {
            return false;
        }
        
        if ($max !== null && $number > $max) {
            return false;
        }
        
        return $number;
    }
    
    // Sanitize HTML content (allow some basic tags)
    public static function sanitizeHTML($html) {
        $allowed_tags = '<p><br><strong><em><ul><ol><li><a>';
        return strip_tags($html, $allowed_tags);
    }
}
?>
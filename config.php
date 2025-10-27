<?php
// Security Configuration File
class SecurityConfig {
    // Database Security - UPDATE THESE WITH YOUR DATABASE CREDENTIALS
    const DB_HOST = 'localhost';
    const DB_NAME = 'pinball_finder';
    const DB_USER = 'root';  // Change to your MySQL username
    const DB_PASS = '';      // Change to your MySQL password
    
    // Session Security
    const SESSION_TIMEOUT = 1800; // 30 minutes
    const SESSION_REGENERATE = 300; // 5 minutes
    
    // Password Security
    const PASSWORD_MIN_LENGTH = 8;  // Reduced for testing
    const PASSWORD_REQUIRE_UPPERCASE = true;
    const PASSWORD_REQUIRE_LOWERCASE = true;
    const PASSWORD_REQUIRE_NUMBERS = true;
    const PASSWORD_REQUIRE_SYMBOLS = false;  // Simplified for testing
    
    // Rate Limiting
    const MAX_LOGIN_ATTEMPTS = 5;
    const LOGIN_TIMEOUT = 900; // 15 minutes
    
    // File Upload Security
    const ALLOWED_FILE_TYPES = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];
    const MAX_FILE_SIZE = 5242880; // 5MB
    
    // Application settings
    const APP_NAME = 'Pinball Finder';
    const APP_VERSION = '1.0.0';
}

// Enable error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1); // Set to 0 in production
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/php_errors.log');

// Set timezone
date_default_timezone_set('UTC');

// Create logs directory if it doesn't exist
if (!is_dir(__DIR__ . '/logs')) {
    mkdir(__DIR__ . '/logs', 0755, true);
}

// NOTE: Session start removed from here - it will be handled in security-headers.php
?>
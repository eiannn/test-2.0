<?php
// Set session security settings BEFORE starting session
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
ini_set('session.use_strict_mode', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Strict');

// Other PHP Security Settings
ini_set('expose_php', 'off');
ini_set('allow_url_fopen', '0');
ini_set('allow_url_include', '0');

// Start Secure Session with proper settings
$session_params = [
    'cookie_lifetime' => SecurityConfig::SESSION_TIMEOUT,
    'cookie_httponly' => true,
    'cookie_secure' => false, // Set to true if using HTTPS
    'use_strict_mode' => true,
    'use_only_cookies' => true,
    'cookie_samesite' => 'Strict'
];

// Only start session if not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start($session_params);
}

// Security Headers - set these after session start
header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("X-XSS-Protection: 1; mode=block");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://unpkg.com https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: https:; connect-src 'self' https://nominatim.openstreetmap.org;");

// Remove server information
header_remove('X-Powered-By');
header_remove('Server');

// Regenerate Session ID periodically
if (!isset($_SESSION['last_regeneration'])) {
    session_regenerate_id(true);
    $_SESSION['last_regeneration'] = time();
} elseif (time() - $_SESSION['last_regeneration'] > SecurityConfig::SESSION_REGENERATE) {
    session_regenerate_id(true);
    $_SESSION['last_regeneration'] = time();
}

// Check session timeout
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SecurityConfig::SESSION_TIMEOUT)) {
    session_unset();
    session_destroy();
    
    // Restart session with same parameters
    session_start($session_params);
    $_SESSION['timeout'] = true;
    
    if (isset($_SERVER['REQUEST_URI']) && !str_contains($_SERVER['REQUEST_URI'], 'login')) {
        header('Location: index.php?timeout=1');
        exit;
    }
}
$_SESSION['last_activity'] = time();
?>
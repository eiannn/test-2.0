<?php
// Include security files
require_once 'config.php';
require_once 'includes/security-headers.php';
require_once 'includes/input-sanitizer.php';
require_once 'includes/auth-system.php';
require_once 'includes/database.php';

// Initialize database connection with error handling
try {
    $pdo = Database::getInstance();
    $auth = new AuthSystem($pdo);
    
    // Test connection
    if (!Database::testConnection()) {
        throw new Exception("Database connection test failed");
    }
    
} catch (Exception $e) {
    // Show detailed error for debugging
    error_log("Application initialization failed: " . $e->getMessage());
    
    // Check if it's a database connection error
    if (strpos($e->getMessage(), 'Database') !== false) {
        $dbError = $e->getMessage();
    } else {
        $dbError = "System maintenance in progress. Please try again later.";
    }
}

// Sanitize all inputs
$_POST = Sanitizer::cleanInput($_POST);
$_GET = Sanitizer::cleanInput($_GET);

// Check if user is logged in and session is valid
$isLoggedIn = isset($_SESSION['user_id']) && isset($auth) && $auth->validateSession();

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

// Handle login form submission
$loginError = '';
$loginSuccess = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!isset($auth)) {
        $loginError = "System temporarily unavailable";
    } else {
        $email = Sanitizer::validateEmail($_POST['email'] ?? '');
        $password = Sanitizer::cleanInput($_POST['password'] ?? '');
        
        if ($email && $password) {
            // Check rate limiting
            if ($auth->checkLoginAttempts($email)) {
                try {
                    // Find user
                    $stmt = $pdo->prepare("SELECT id, username, email, password_hash, role, is_active FROM users WHERE email = ?");
                    $stmt->execute([$email]);
                    $user = $stmt->fetch();
                    
                    if ($user && $user['is_active'] && $auth->verifyPassword($password, $user['password_hash'])) {
                        // Login successful
                        $auth->resetLoginAttempts($email);
                        $auth->createUserSession($user['id'], $user['username'], $user['role']);
                        
                        // Update last login
                        $stmt = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                        $stmt->execute([$user['id']]);
                        
                        $loginSuccess = true;
                        $isLoggedIn = true;
                    } else {
                        // Login failed
                        $auth->recordFailedAttempt($email);
                        $loginError = "Invalid email or password";
                    }
                } catch (Exception $e) {
                    error_log("Login error: " . $e->getMessage());
                    $loginError = "Login temporarily unavailable";
                }
            } else {
                $loginError = "Too many login attempts. Please try again later.";
            }
        } else {
            $loginError = "Please enter valid email and password";
        }
    }
}

// Get user data if logged in
$userData = [];
if ($isLoggedIn && isset($pdo)) {
    try {
        $stmt = $pdo->prepare("SELECT username, email, role, created_at, last_login FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $userData = $stmt->fetch();
    } catch (Exception $e) {
        error_log("Error loading user data: " . $e->getMessage());
    }
}

// Get locations data
$locations = [];
$locationsError = '';
if (isset($pdo)) {
    try {
        $sql = "SELECT l.*, 
                       GROUP_CONCAT(DISTINCT m.name) as machine_names,
                       COUNT(DISTINCT lm.machine_id) as machine_count
                FROM locations l
                LEFT JOIN location_machines lm ON l.id = lm.location_id AND lm.is_working = 1
                LEFT JOIN machines m ON lm.machine_id = m.id
                WHERE l.is_active = 1
                GROUP BY l.id 
                ORDER BY l.name";
        
        $stmt = Database::executeQuery($sql);
        $locations = $stmt->fetchAll();
        
        // Format locations data
        $formattedLocations = [];
        foreach ($locations as $location) {
            $formattedLocations[] = [
                'id' => (int)$location['id'],
                'name' => $location['name'],
                'lat' => (float)$location['lat'],
                'lng' => (float)$location['lng'],
                'address' => $location['address'],
                'hours' => $location['hours'],
                'phone' => $location['phone'],
                'website' => $location['website'],
                'machine_count' => (int)$location['machine_count'],
                'machine_names' => $location['machine_names'] ? explode(',', $location['machine_names']) : [],
                'distance' => 'N/A'
            ];
        }
        
        $locations = $formattedLocations;
    } catch (Exception $e) {
        error_log("Error loading locations: " . $e->getMessage());
        $locationsError = "Unable to load locations data";
    }
}

// Get user favorites if logged in
$userFavorites = [];
if ($isLoggedIn && isset($pdo)) {
    try {
        $stmt = $pdo->prepare("SELECT l.id FROM locations l 
                              JOIN user_favorites uf ON l.id = uf.location_id 
                              WHERE uf.user_id = ? AND l.is_active = 1");
        $stmt->execute([$_SESSION['user_id']]);
        $userFavorites = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        error_log("Error loading user favorites: " . $e->getMessage());
    }
}

// Handle favorite actions
$actionMessage = '';
$actionError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['favorite_action']) && isset($pdo)) {
    if (!$isLoggedIn) {
        $actionError = "Please log in to manage favorites";
    } else {
        $locationId = Sanitizer::validateNumber($_POST['location_id'] ?? 0, 1);
        $action = $_POST['favorite_action'];
        
        if ($locationId) {
            try {
                if ($action === 'add') {
                    $stmt = $pdo->prepare("INSERT IGNORE INTO user_favorites (user_id, location_id) VALUES (?, ?)");
                    $stmt->execute([$_SESSION['user_id'], $locationId]);
                    $actionMessage = "Location added to favorites";
                } elseif ($action === 'remove') {
                    $stmt = $pdo->prepare("DELETE FROM user_favorites WHERE user_id = ? AND location_id = ?");
                    $stmt->execute([$_SESSION['user_id'], $locationId]);
                    $actionMessage = "Location removed from favorites";
                }
                
                // Refresh favorites
                $stmt = $pdo->prepare("SELECT l.id FROM locations l 
                                      JOIN user_favorites uf ON l.id = uf.location_id 
                                      WHERE uf.user_id = ? AND l.is_active = 1");
                $stmt->execute([$_SESSION['user_id']]);
                $userFavorites = $stmt->fetchAll(PDO::FETCH_COLUMN);
                
            } catch (Exception $e) {
                error_log("Favorite action error: " . $e->getMessage());
                $actionError = "Error updating favorites";
            }
        }
    }
}

// Generate CSRF token
$csrfToken = Sanitizer::generateCSRFToken();

// Set page title based on current view
$currentView = $_GET['view'] ?? 'home';
$pageTitles = [
    'home' => 'Pinball Locations',
    'search' => 'Search Locations',
    'locations' => 'All Locations',
    'machines' => 'Pinball Machines',
    'favorites' => 'Favorite Locations'
];
$pageTitle = $pageTitles[$currentView] ?? 'Pinball Finder';

// Get all machines for machines view
$allMachines = [];
if ($currentView === 'machines' && isset($pdo)) {
    try {
        $stmt = $pdo->prepare("SELECT m.*, COUNT(lm.location_id) as location_count 
                              FROM machines m 
                              LEFT JOIN location_machines lm ON m.id = lm.machine_id AND lm.is_working = 1
                              GROUP BY m.id 
                              ORDER BY m.name");
        $stmt->execute();
        $allMachines = $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("Error loading machines: " . $e->getMessage());
    }
}

// Handle search
$searchResults = [];
$searchError = '';
if (isset($_GET['search']) && !empty($_GET['search_query']) && isset($pdo)) {
    $searchQuery = Sanitizer::cleanInput($_GET['search_query']);
    try {
        $sql = "SELECT l.*, 
                       GROUP_CONCAT(DISTINCT m.name) as machine_names,
                       COUNT(DISTINCT lm.machine_id) as machine_count
                FROM locations l
                LEFT JOIN location_machines lm ON l.id = lm.location_id AND lm.is_working = 1
                LEFT JOIN machines m ON lm.machine_id = m.id
                WHERE l.is_active = 1 
                AND (l.name LIKE ? OR l.address LIKE ? OR m.name LIKE ?)
                GROUP BY l.id 
                ORDER BY l.name";
        
        $searchParam = "%$searchQuery%";
        $stmt = Database::executeQuery($sql, [$searchParam, $searchParam, $searchParam]);
        $searchResults = $stmt->fetchAll();
        
        // Format search results
        $formattedResults = [];
        foreach ($searchResults as $result) {
            $formattedResults[] = [
                'id' => (int)$result['id'],
                'name' => $result['name'],
                'lat' => (float)$result['lat'],
                'lng' => (float)$result['lng'],
                'address' => $result['address'],
                'hours' => $result['hours'],
                'phone' => $result['phone'],
                'website' => $result['website'],
                'machine_count' => (int)$result['machine_count'],
                'machine_names' => $result['machine_names'] ? explode(',', $result['machine_names']) : []
            ];
        }
        
        $searchResults = $formattedResults;
    } catch (Exception $e) {
        error_log("Search error: " . $e->getMessage());
        $searchError = "Error performing search";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> - Pinball Finder</title>
    
    <!-- Security Meta Tags -->
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken); ?>">
    <meta name="description" content="Find pinball machines worldwide with Pinball Finder - the ultimate pinball location database">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" crossorigin="anonymous">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <style>
        <?php include 'css/style.css'; ?>
        <?php include 'css/security.css'; ?>
    </style>
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#fd5800',
                        'primary-light': '#ff8c42',
                        'primary-dark': '#c44600',
                    },
                    fontFamily: {
                        'inter': ['Inter', 'sans-serif'],
                        'space-grotesk': ['Space Grotesk', 'sans-serif'],
                    }
                }
            }
        }
        
        // Application state for JavaScript
        const APP_STATE = {
            isLoggedIn: <?php echo $isLoggedIn ? 'true' : 'false'; ?>,
            currentView: '<?php echo $currentView; ?>',
            userId: <?php echo $isLoggedIn ? $_SESSION['user_id'] : 'null'; ?>,
            userRole: '<?php echo $isLoggedIn ? $_SESSION['role'] : ''; ?>',
            csrfToken: '<?php echo $csrfToken; ?>',
            locations: <?php echo json_encode($locations); ?>,
            userFavorites: <?php echo json_encode($userFavorites); ?>,
            allMachines: <?php echo json_encode($allMachines); ?>,
            searchResults: <?php echo json_encode($searchResults); ?>
        };
    </script>
</head>
<body class="bg-gray-50 font-inter">
    <!-- Database Error Display -->
    <?php if (isset($dbError)): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative m-4" role="alert">
            <strong class="font-bold">Database Error!</strong>
            <span class="block sm:inline"><?php echo htmlspecialchars($dbError); ?></span>
            <p class="text-sm mt-2">Please check your database configuration in config.php</p>
        </div>
    <?php endif; ?>

    <!-- Security Indicator -->
    <div class="security-indicator">
        <i class="fas fa-shield-alt"></i> Secure Connection Active | 
        <?php if ($isLoggedIn): ?>
            Welcome, <?php echo htmlspecialchars($userData['username'] ?? 'User'); ?>!
        <?php else: ?>
            Guest Mode - <a href="#login" class="underline">Login for full access</a>
        <?php endif; ?>
    </div>
    
    <!-- Display messages -->
    <?php if (isset($loginSuccess) && $loginSuccess): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative m-4" role="alert">
            <strong class="font-bold">Success!</strong>
            <span class="block sm:inline">Login successful. Welcome back!</span>
        </div>
    <?php endif; ?>
    
    <?php if (!empty($loginError)): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative m-4" role="alert">
            <strong class="font-bold">Error!</strong>
            <span class="block sm:inline"><?php echo htmlspecialchars($loginError); ?></span>
        </div>
    <?php endif; ?>
    
    <?php if (!empty($actionMessage)): ?>
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative m-4" role="alert">
            <span class="block sm:inline"><?php echo htmlspecialchars($actionMessage); ?></span>
        </div>
    <?php endif; ?>
    
    <?php if (!empty($actionError)): ?>
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative m-4" role="alert">
            <span class="block sm:inline"><?php echo htmlspecialchars($actionError); ?></span>
        </div>
    <?php endif; ?>

    <?php if (!isset($dbError)): ?>
    <div class="app-container flex h-screen w-screen p-4">
        <!-- Sidebar Navigation -->
        <div class="sidebar">
            <div class="logo">
                <img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzIiIGhlaWdodD0iMzIiIHZpZXdCb3g9IjAgMCAzMiAzMiIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHBhdGggZD0iTTE2IDJMMjAgMTBIMTJMMTYgMloiIGZpbGw9IiNGRDU4MDAiLz4KPHBhdGggZD0iTTE2IDMwTDEyIDIySDIwTDE2IDMwWiIgZmlsbD0iI0ZENTgwMCIvPgo8cGF0aCBkPSJNMiAxNkwxMCAyMFYxMkwyIDE2WiIgZmlsbD0iI0ZENTgwMCIvPgo8cGF0aCBkPSJNMzAgMTZMMjIgMTJWMjBMMzAgMTZaIiBmaWxsPSIjRkQ1ODAwIi8+Cjwvc3ZnPgo=" alt="Pinball Finder Logo">
                <span class="nav-text" style="margin-left: 15px;">Pinball Finder</span>
            </div>
            
            <a href="?view=home" class="nav-item <?php echo $currentView === 'home' ? 'active' : ''; ?>" data-view="home">
                <i class="fas fa-home"></i>
                <span class="nav-text">Home</span>
            </a>
            
            <a href="?view=search" class="nav-item <?php echo $currentView === 'search' ? 'active' : ''; ?>" data-view="search">
                <i class="fas fa-search"></i>
                <span class="nav-text">Search</span>
            </a>
            
            <a href="?view=locations" class="nav-item <?php echo $currentView === 'locations' ? 'active' : ''; ?>" data-view="locations">
                <i class="fas fa-map-marker-alt"></i>
                <span class="nav-text">Locations</span>
            </a>
            
            <a href="?view=machines" class="nav-item <?php echo $currentView === 'machines' ? 'active' : ''; ?>" data-view="machines">
                <i class="fas fa-gamepad"></i>
                <span class="nav-text">Machines</span>
            </a>
            
            <?php if ($isLoggedIn): ?>
                <a href="?view=favorites" class="nav-item <?php echo $currentView === 'favorites' ? 'active' : ''; ?>" data-view="favorites">
                    <i class="fas fa-star"></i>
                    <span class="nav-text">Favorites</span>
                </a>
            <?php endif; ?>
            
            <?php if ($isLoggedIn): ?>
                <a href="?logout=1" class="nav-item" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt"></i>
                    <span class="nav-text">Logout</span>
                </a>
            <?php else: ?>
                <a href="#login" class="nav-item" id="login-nav-btn">
                    <i class="fas fa-sign-in-alt"></i>
                    <span class="nav-text">Login</span>
                </a>
            <?php endif; ?>
            
            <a href="#about" class="nav-item" id="about-nav-btn">
                <i class="fas fa-info-circle"></i>
                <span class="nav-text">About</span>
            </a>
        </div>
        
        <!-- Main Content -->
        <div class="main-content flex-1 flex flex-col overflow-hidden bg-white rounded-2xl shadow-lg">
            <!-- Header -->
            <div class="header">
                <div class="header-left">
                    <div class="header-icon">
                        <i class="fas fa-map-pin"></i>
                    </div>
                    <h1 id="page-title"><?php echo htmlspecialchars($pageTitle); ?></h1>
                </div>
                <div class="header-controls">
                    <button class="theme-toggle" id="theme-toggle" title="Toggle Dark Mode">
                        <i class="fas fa-moon"></i>
                    </button>
                    <button class="refresh-btn" id="refresh-btn" title="Refresh Data">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                    <?php if ($isLoggedIn): ?>
                        <span class="text-sm text-gray-600 mx-2">
                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($userData['username'] ?? 'User'); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Content Area -->
            <div class="content-area flex-1 flex overflow-hidden p-4 gap-4">
                <!-- Details Panel -->
                <div class="details-panel">
                    <!-- Home View -->
                    <div class="view <?php echo $currentView === 'home' ? 'active' : ''; ?>" id="home-view">
                        <?php if ($currentView === 'home'): ?>
                            <div class="no-location">
                                <i class="fas fa-map-marker-alt"></i>
                                <h3>Select a Location</h3>
                                <p>Click on a pinball location marker to see details</p>
                                
                                <?php if (!$isLoggedIn): ?>
                                    <div class="mt-4 p-4 bg-yellow-50 rounded-lg">
                                        <h4 class="font-semibold mb-2">Want more features?</h4>
                                        <p class="text-sm mb-3">Login to save favorites and access advanced features!</p>
                                        <a href="#login" class="bg-primary text-white px-4 py-2 rounded-md text-sm hover:bg-primary-dark transition duration-200">
                                            <i class="fas fa-sign-in-alt mr-1"></i>Login Now
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Search View -->
                    <div class="view <?php echo $currentView === 'search' ? 'active' : ''; ?>" id="search-view">
                        <?php if ($currentView === 'search'): ?>
                            <h3 class="mb-4">Advanced Search</h3>
                            
                            <form method="GET" class="mb-4">
                                <input type="hidden" name="view" value="search">
                                <div class="flex gap-2">
                                    <input type="text" name="search_query" value="<?php echo htmlspecialchars($_GET['search_query'] ?? ''); ?>" 
                                           placeholder="Search locations, machines, addresses..." 
                                           class="flex-1 px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
                                    <button type="submit" name="search" class="bg-primary text-white px-4 py-2 rounded-md hover:bg-primary-dark transition duration-200">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </form>
                            
                            <?php if (!empty($searchError)): ?>
                                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                                    <?php echo htmlspecialchars($searchError); ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="location-list-items" id="search-results">
                                <?php if (!empty($searchResults)): ?>
                                    <?php foreach ($searchResults as $location): ?>
                                        <div class="location-list-item" data-id="<?php echo $location['id']; ?>">
                                            <div class="location-list-icon">
                                                <i class="fas fa-map-pin"></i>
                                            </div>
                                            <div class="location-list-info">
                                                <div class="location-list-name"><?php echo htmlspecialchars($location['name']); ?></div>
                                                <div class="location-list-address"><?php echo htmlspecialchars($location['address']); ?></div>
                                            </div>
                                            <div class="location-list-distance"><?php echo htmlspecialchars($location['machine_count']); ?> machines</div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php elseif (isset($_GET['search'])): ?>
                                    <div class="text-center py-8 text-gray-500">
                                        <i class="fas fa-search fa-3x mb-4"></i>
                                        <p>No locations found matching your search.</p>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-8 text-gray-500">
                                        <i class="fas fa-search fa-3x mb-4"></i>
                                        <p>Enter a search term to find pinball locations.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Locations View -->
                    <div class="view <?php echo $currentView === 'locations' ? 'active' : ''; ?>" id="locations-view">
                        <?php if ($currentView === 'locations'): ?>
                            <h3 class="mb-4">All Locations</h3>
                            
                            <?php if (!empty($locationsError)): ?>
                                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                                    <?php echo htmlspecialchars($locationsError); ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="location-list-items" id="all-locations">
                                <?php if (!empty($locations)): ?>
                                    <?php foreach ($locations as $location): ?>
                                        <div class="location-list-item" data-id="<?php echo $location['id']; ?>">
                                            <div class="location-list-icon">
                                                <i class="fas fa-map-pin"></i>
                                            </div>
                                            <div class="location-list-info">
                                                <div class="location-list-name"><?php echo htmlspecialchars($location['name']); ?></div>
                                                <div class="location-list-address"><?php echo htmlspecialchars($location['address']); ?></div>
                                            </div>
                                            <div class="location-list-distance"><?php echo htmlspecialchars($location['machine_count']); ?> machines</div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-8 text-gray-500">
                                        <i class="fas fa-map-marker-alt fa-3x mb-4"></i>
                                        <p>No locations available.</p>
                                        <?php if (!empty($locationsError)): ?>
                                            <p class="text-sm text-red-500"><?php echo htmlspecialchars($locationsError); ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Machines View -->
                    <div class="view <?php echo $currentView === 'machines' ? 'active' : ''; ?>" id="machines-view">
                        <?php if ($currentView === 'machines'): ?>
                            <h3 class="mb-4">Pinball Machines</h3>
                            
                            <div class="machine-cards" id="machine-cards">
                                <?php if (!empty($allMachines)): ?>
                                    <?php foreach ($allMachines as $machine): ?>
                                        <div class="machine-card">
                                            <div class="machine-card-header">
                                                <div class="machine-card-name"><?php echo htmlspecialchars($machine['name']); ?></div>
                                                <div class="machine-card-year"><?php echo htmlspecialchars($machine['year'] ?? 'N/A'); ?></div>
                                            </div>
                                            <div class="machine-card-locations">
                                                Available at <?php echo htmlspecialchars($machine['location_count']); ?> location<?php echo $machine['location_count'] != 1 ? 's' : ''; ?>
                                            </div>
                                            <?php if (!empty($machine['manufacturer'])): ?>
                                                <div class="machine-card-manufacturer text-sm text-gray-600 mt-2">
                                                    Manufacturer: <?php echo htmlspecialchars($machine['manufacturer']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-8 text-gray-500">
                                        <i class="fas fa-gamepad fa-3x mb-4"></i>
                                        <p>No machines available.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Favorites View -->
                    <div class="view <?php echo $currentView === 'favorites' ? 'active' : ''; ?>" id="favorites-view">
                        <?php if ($currentView === 'favorites'): ?>
                            <h3 class="mb-4">Favorite Locations</h3>
                            
                            <div class="favorites-grid" id="favorites-grid">
                                <?php if (!empty($userFavorites) && !empty($locations)): ?>
                                    <?php 
                                    $favoriteLocations = array_filter($locations, function($location) use ($userFavorites) {
                                        return in_array($location['id'], $userFavorites);
                                    });
                                    ?>
                                    
                                    <?php foreach ($favoriteLocations as $location): ?>
                                        <div class="favorite-card">
                                            <form method="POST" class="absolute top-2 right-2">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                                <input type="hidden" name="location_id" value="<?php echo $location['id']; ?>">
                                                <input type="hidden" name="favorite_action" value="remove">
                                                <button type="submit" class="favorite-remove" title="Remove from favorites">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </form>
                                            <div class="location-name"><?php echo htmlspecialchars($location['name']); ?></div>
                                            <div class="location-address"><?php echo htmlspecialchars($location['address']); ?></div>
                                            <div class="location-distance"><?php echo htmlspecialchars($location['machine_count']); ?> machines</div>
                                            <div class="flex mt-2">
                                                <span class="badge bg-primary me-2"><?php echo htmlspecialchars($location['machine_count']); ?> Machines</span>
                                                <span class="badge bg-success">Open Now</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="no-location w-100">
                                        <i class="fas fa-star"></i>
                                        <h3>No Favorites Yet</h3>
                                        <p>Add locations to your favorites to see them here</p>
                                        <?php if (!$isLoggedIn): ?>
                                            <div class="mt-4">
                                                <a href="#login" class="bg-primary text-white px-4 py-2 rounded-md text-sm hover:bg-primary-dark transition duration-200">
                                                    <i class="fas fa-sign-in-alt mr-1"></i>Login to Save Favorites
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Map Container -->
                <div class="map-container">
                    <div id="map"></div>
                    
                    <!-- Search Box -->
                    <div class="map-search-container">
                        <div class="map-search-box" id="map-search-box">
                            <div class="map-search-input-container">
                                <i class="fas fa-search map-search-icon"></i>
                                <input type="text" class="map-search-input" id="map-search-input" placeholder="Search for pinball locations or any address...">
                                <button class="map-search-action" id="clear-search">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <div class="search-suggestions" id="search-suggestions">
                            <!-- Search suggestions will appear here -->
                        </div>
                    </div>
                    
                    <!-- Map Controls -->
                    <div class="map-controls">
                        <div class="map-control-group">
                            <button class="map-control-btn" id="zoom-in">
                                <i class="fas fa-plus"></i>
                            </button>
                            <button class="map-control-btn" id="zoom-out">
                                <i class="fas fa-minus"></i>
                            </button>
                        </div>
                        <button class="map-control-btn" id="reset-view">
                            <i class="fas fa-crosshairs"></i>
                        </button>
                        <button class="map-control-btn" id="toggle-location-list">
                            <i class="fas fa-list"></i>
                        </button>
                    </div>
                    
                    <!-- Map Type Selector -->
                    <div class="map-type-selector">
                        <button class="map-type-btn active" id="map-type-street" data-type="street">
                            <i class="fas fa-road"></i>
                            <div class="map-type-tooltip">Default Map</div>
                        </button>
                        <button class="map-type-btn" id="map-type-satellite" data-type="satellite">
                            <i class="fas fa-globe-americas"></i>
                            <div class="map-type-tooltip">Satellite View</div>
                        </button>
                        <button class="map-type-btn" id="map-type-dark" data-type="dark">
                            <i class="fas fa-moon"></i>
                            <div class="map-type-tooltip">Dark Mode</div>
                        </button>
                    </div>
                    
                    <!-- Quick Search Buttons -->
                    <div class="quick-search">
                        <button class="quick-search-btn" id="search-newyork">
                            <i class="fas fa-city"></i> New York
                        </button>
                        <button class="quick-search-btn" id="search-london">
                            <i class="fas fa-landmark"></i> London
                        </button>
                        <button class="quick-search-btn" id="search-tokyo">
                            <i class="fas fa-torii-gate"></i> Tokyo
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Login Modal -->
    <?php if (!$isLoggedIn): ?>
        <div id="login-modal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50" style="display: none;">
            <div class="bg-white rounded-lg p-8 max-w-md w-full mx-4">
                <div class="security-indicator mb-4">
                    <i class="fas fa-shield-alt"></i> Secure Login Required
                </div>
                
                <h2 class="text-2xl font-bold mb-6 text-center">Access Pinball Finder</h2>
                
                <form method="POST" class="secure-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                    <input type="hidden" name="login" value="1">
                    
                    <div class="mb-4">
                        <label for="login-email" class="block text-sm font-medium text-gray-700 mb-2">
                            Email Address
                        </label>
                        <input type="email" id="login-email" name="email" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                               value="admin@pinballfinder.com">
                    </div>
                    
                    <div class="mb-6">
                        <label for="login-password" class="block text-sm font-medium text-gray-700 mb-2">
                            Password
                        </label>
                        <input type="password" id="login-password" name="password" required
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent"
                               value="admin123">
                        <div class="text-xs text-gray-500 mt-1">Default password: admin123</div>
                    </div>
                    
                    <button type="submit" 
                            class="w-full bg-primary text-white py-2 px-4 rounded-md hover:bg-primary-dark transition duration-200 focus:outline-none focus:ring-2 focus:ring-primary focus:ring-opacity-50">
                        <i class="fas fa-lock mr-2"></i>Secure Login
                    </button>
                </form>
                
                <div class="mt-6 p-4 bg-gray-50 rounded-md">
                    <h3 class="font-semibold text-sm mb-2">Demo Credentials:</h3>
                    <ul class="text-xs text-gray-600 space-y-1">
                        <li><strong>Email:</strong> admin@pinballfinder.com</li>
                        <li><strong>Password:</strong> admin123</li>
                    </ul>
                </div>
                
                <button type="button" onclick="document.getElementById('login-modal').style.display='none'" 
                        class="mt-4 w-full bg-gray-500 text-white py-2 px-4 rounded-md hover:bg-gray-600 transition duration-200">
                    Cancel
                </button>
            </div>
        </div>
    <?php endif; ?>

    <!-- About Modal -->
    <div class="about-modal" id="about-modal">
        <div class="about-content">
            <div class="about-header">
                <h2>About Pinball Finder</h2>
                <button class="about-close" id="about-close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="about-body">
                <p class="mb-4">Pinball Finder is your ultimate companion for discovering pinball machine locations worldwide. Whether you're a casual player or a serious collector, our app helps you find the perfect spot to play your favorite machines anywhere in the world.</p>
                
                <div class="about-feature">
                    <div class="feature-icon">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <div class="feature-content">
                        <div class="feature-title">Security First</div>
                        <div class="feature-description">Your data is protected with enterprise-grade security measures including encryption, CSRF protection, and secure sessions.</div>
                    </div>
                </div>
                
                <div class="mt-4 p-3 rounded" style="background: rgba(253, 88, 0, 0.05);">
                    <small><strong>Security Information:</strong> This application uses comprehensive security measures to protect your data. All connections are encrypted, inputs are sanitized, and sessions are securely managed.</small>
                </div>
                
                <div class="about-footer">
                    <p class="mb-2"><strong>Application Version: <?php echo htmlspecialchars(SecurityConfig::APP_VERSION); ?></strong></p>
                    <p class="text-sm">Built with security in mind</p>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Leaflet JS -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    
    <!-- Custom JS -->
    <script>
        // Basic JavaScript functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Login modal triggers
            const loginTriggers = document.querySelectorAll('#login-nav-btn, a[href="#login"]');
            loginTriggers.forEach(trigger => {
                trigger.addEventListener('click', function(e) {
                    e.preventDefault();
                    const loginModal = document.getElementById('login-modal');
                    if (loginModal) {
                        loginModal.style.display = 'flex';
                    }
                });
            });
            
            // About modal
            const aboutTrigger = document.getElementById('about-nav-btn');
            const aboutModal = document.getElementById('about-modal');
            const aboutClose = document.getElementById('about-close');
            
            if (aboutTrigger && aboutModal) {
                aboutTrigger.addEventListener('click', function(e) {
                    e.preventDefault();
                    aboutModal.classList.add('active');
                });
                
                aboutClose.addEventListener('click', function() {
                    aboutModal.classList.remove('active');
                });
                
                aboutModal.addEventListener('click', function(e) {
                    if (e.target === aboutModal) {
                        aboutModal.classList.remove('active');
                    }
                });
            }
            
            // Close login modal
            const loginModal = document.getElementById('login-modal');
            if (loginModal) {
                loginModal.addEventListener('click', function(e) {
                    if (e.target === loginModal) {
                        loginModal.style.display = 'none';
                    }
                });
            }
            
            // Theme toggle
            const themeToggle = document.getElementById('theme-toggle');
            if (themeToggle) {
                themeToggle.addEventListener('click', function() {
                    document.body.classList.toggle('dark');
                    const icon = this.querySelector('i');
                    if (document.body.classList.contains('dark')) {
                        icon.className = 'fas fa-sun';
                    } else {
                        icon.className = 'fas fa-moon';
                    }
                });
            }
            
            // Initialize map if locations are available
            if (APP_STATE.locations && APP_STATE.locations.length > 0) {
                initMap();
            }
        });

        // Simple map initialization
        function initMap() {
            // Check if Leaflet is available
            if (typeof L === 'undefined') {
                console.error('Leaflet library not loaded');
                return;
            }

            try {
                // Create map centered on first location or default to world view
                const defaultLat = APP_STATE.locations[0]?.lat || 20;
                const defaultLng = APP_STATE.locations[0]?.lng || 0;
                
                const map = L.map('map').setView([defaultLat, defaultLng], 2);
                
                // Add tile layer
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }).addTo(map);
                
                // Add markers for each location
                APP_STATE.locations.forEach(location => {
                    const marker = L.marker([location.lat, location.lng])
                        .addTo(map)
                        .bindPopup(`
                            <div class="popup-title">${location.name}</div>
                            <div class="popup-address">${location.address}</div>
                            <div class="popup-machines">${location.machine_count} machines available</div>
                        `);
                });
                
                console.log('Map initialized with', APP_STATE.locations.length, 'locations');
            } catch (error) {
                console.error('Error initializing map:', error);
            }
        }
    </script>
</body>
</html>
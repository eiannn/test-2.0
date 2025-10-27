<?php
require_once '../config.php';
require_once '../includes/security-headers.php';
require_once '../includes/input-sanitizer.php';
require_once '../includes/database.php';

header('Content-Type: application/json');

try {
    $pdo = Database::getInstance();
    
    // Validate user session
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Authentication required');
    }
    
    // Get all locations
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $lat = Sanitizer::validateNumber($_GET['lat'] ?? null, -90, 90);
        $lng = Sanitizer::validateNumber($_GET['lng'] ?? null, -180, 180);
        $radius = Sanitizer::validateNumber($_GET['radius'] ?? null, 0, 1000);
        
        $sql = "SELECT l.*, 
                       GROUP_CONCAT(DISTINCT m.name) as machine_names,
                       COUNT(DISTINCT lm.machine_id) as machine_count
                FROM locations l
                LEFT JOIN location_machines lm ON l.id = lm.location_id AND lm.is_working = 1
                LEFT JOIN machines m ON lm.machine_id = m.id
                WHERE l.is_active = 1";
        
        $params = [];
        
        // Filter by distance if coordinates provided
        if ($lat && $lng && $radius) {
            $sql .= " AND (6371 * acos(cos(radians(?)) * cos(radians(l.lat)) * 
                    cos(radians(l.lng) - radians(?)) + sin(radians(?)) * 
                    sin(radians(l.lat)))) <= ?";
            $params = array_merge($params, [$lat, $lng, $lat, $radius]);
        }
        
        $sql .= " GROUP BY l.id ORDER BY l.name";
        
        $stmt = Database::executeQuery($sql, $params);
        $locations = $stmt->fetchAll();
        
        // Format response
        $formatted_locations = [];
        foreach ($locations as $location) {
            $formatted_locations[] = [
                'id' => (int)$location['id'],
                'name' => $location['name'],
                'lat' => (float)$location['lat'],
                'lng' => (float)$location['lng'],
                'address' => $location['address'],
                'hours' => $location['hours'],
                'phone' => $location['phone'],
                'website' => $location['website'],
                'machine_count' => (int)$location['machine_count'],
                'machine_names' => $location['machine_names'] ? explode(',', $location['machine_names']) : []
            ];
        }
        
        echo json_encode($formatted_locations);
    }
    
    // Add new location (admin only)
    elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_SESSION['role'] !== 'admin') {
            throw new Exception('Insufficient permissions');
        }
        
        // Validate CSRF token
        if (!Sanitizer::validateCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('Invalid security token');
        }
        
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        $required = ['name', 'lat', 'lng', 'address'];
        foreach ($required as $field) {
            if (empty($input[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }
        
        // Sanitize inputs
        $name = Sanitizer::cleanInput($input['name']);
        $lat = Sanitizer::validateNumber($input['lat'], -90, 90);
        $lng = Sanitizer::validateNumber($input['lng'], -180, 180);
        $address = Sanitizer::cleanInput($input['address']);
        $hours = Sanitizer::cleanInput($input['hours'] ?? '');
        $phone = Sanitizer::cleanInput($input['phone'] ?? '');
        $website = Sanitizer::validateURL($input['website'] ?? '');
        
        if (!$lat || !$lng) {
            throw new Exception('Invalid coordinates');
        }
        
        // Insert location
        $sql = "INSERT INTO locations (name, lat, lng, address, hours, phone, website, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $params = [$name, $lat, $lng, $address, $hours, $phone, $website, $_SESSION['user_id']];
        
        Database::executeQuery($sql, $params);
        $location_id = $pdo->lastInsertId();
        
        echo json_encode([
            'success' => true,
            'message' => 'Location added successfully',
            'location_id' => $location_id
        ]);
        
    } else {
        throw new Exception('Method not allowed');
    }
    
} catch (Exception $e) {
    error_log("Locations API error: " . $e->getMessage());
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>
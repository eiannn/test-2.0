<?php
header('Content-Type: application/json');
require_once '../config.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['q'])) {
    $query = $_GET['q'];
    $data = file_get_contents('../data/locations.json');
    $locations = json_decode($data, true);
    
    $results = [];
    
    foreach ($locations as $location) {
        // Search in name, address, and machine names
        if (stripos($location['name'], $query) !== false ||
            stripos($location['address'], $query) !== false ||
            searchInMachines($location['machines'], $query)) {
            $results[] = $location;
        }
    }
    
    echo json_encode($results);
}

function searchInMachines($machines, $query) {
    foreach ($machines as $machine) {
        if (stripos($machine['name'], $query) !== false) {
            return true;
        }
    }
    return false;
}
?>
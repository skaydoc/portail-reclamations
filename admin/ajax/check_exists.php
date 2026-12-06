<?php
require_once __DIR__ . '/../../database-config.php';
// Start session
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '1') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit();
}

// Database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Erreur de connexion à la base de données']);
    exit();
}

// Get parameters
$field = isset($_GET['field']) ? $_GET['field'] : '';
$value = isset($_GET['value']) ? $_GET['value'] : '';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Validate field
if (!in_array($field, ['email', 'cin'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Champ non valide']);
    exit();
}

// Check if value exists
$query = "SELECT id_utilisateur FROM utilisateur WHERE $field = ?";
$params = [$value];
$types = 's';

// Exclude current user if ID is provided
if ($id > 0) {
    $query .= " AND id_utilisateur != ?";
    $params[] = $id;
    $types .= 'i';
}

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'exists' => $result->num_rows > 0
]);

$conn->close();
?>
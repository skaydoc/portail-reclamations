<?php
require_once __DIR__ . '/../database-config.php';
// Démarrer la session
session_start();

// Vérifier si l'utilisateur est connecté et est un administrateur
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '1') {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Récupérer les informations de l'administrateur
$admin_id = $_SESSION['user_id'];

// Connexion à la base de données
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

// Récupérer les réclamations assignées à cet administrateur
$assigned_query = $conn->prepare("
    SELECT r.*, u.nom, u.prenom, u.image_url, 
    (SELECT MAX(date) FROM message WHERE id_reclamation = r.id_reclamation) as last_message_date,
    (SELECT MAX(temps) FROM message WHERE id_reclamation = r.id_reclamation) as last_message_time
    FROM reclamation r 
    JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
    WHERE r.id_admin = ? 
    ORDER BY last_message_date DESC, last_message_time DESC
");
$assigned_query->bind_param("i", $admin_id);
$assigned_query->execute();
$assigned_result = $assigned_query->get_result();

$assigned_reclamations = [];
while ($reclamation = $assigned_result->fetch_assoc()) {
    $assigned_reclamations[] = $reclamation;
}

// Récupérer les réclamations non attribuées
$unassigned_query = $conn->prepare("
    SELECT r.*, u.nom, u.prenom, u.image_url
    FROM reclamation r 
    JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
    WHERE r.satus = 'non attribuer' 
    ORDER BY r.date DESC, r.temps DESC
");
$unassigned_query->execute();
$unassigned_result = $unassigned_query->get_result();

$unassigned_reclamations = [];
while ($reclamation = $unassigned_result->fetch_assoc()) {
    $unassigned_reclamations[] = $reclamation;
}

// Fermer la connexion
$conn->close();

// Envoyer la réponse
header('Content-Type: application/json');
echo json_encode([
    'assigned' => $assigned_reclamations,
    'unassigned' => $unassigned_reclamations
]);
?>

<?php
require_once __DIR__ . '/../database-config.php';
// Démarrer la session
session_start();

// Vérifier si l'utilisateur est connecté et est un client
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '2') {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Récupérer les informations de l'utilisateur
$user_id = $_SESSION['user_id'];

// Connexion à la base de données
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

// Récupérer les réclamations de l'utilisateur
$reclamations_query = $conn->prepare("
    SELECT r.*, 
    (SELECT COUNT(*) FROM message WHERE id_reclamation = r.id_reclamation) as message_count,
    (SELECT MAX(date) FROM message WHERE id_reclamation = r.id_reclamation) as last_message_date,
    (SELECT MAX(temps) FROM message WHERE id_reclamation = r.id_reclamation) as last_message_time
    FROM reclamation r 
    WHERE r.id_utilisateur = ? 
    ORDER BY last_message_date DESC, last_message_time DESC, r.date DESC, r.temps DESC
");
$reclamations_query->bind_param("i", $user_id);
$reclamations_query->execute();
$reclamations_result = $reclamations_query->get_result();

$reclamations = [];
while ($reclamation = $reclamations_result->fetch_assoc()) {
    $reclamations[] = $reclamation;
}

// Fermer la connexion
$conn->close();

// Envoyer la réponse
header('Content-Type: application/json');
echo json_encode($reclamations);
?>

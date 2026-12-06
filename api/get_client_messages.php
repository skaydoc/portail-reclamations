<?php
require_once __DIR__ . '/../database-config.php';
// Vérifier si l'utilisateur est connecté
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit();
}

// Vérifier si l'ID de la réclamation est fourni
if (!isset($_GET['id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'ID de réclamation manquant']);
    exit();
}

$reclamationId = $_GET['id'];
$userId = $_SESSION['user_id'];

// Connexion à la base de données
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Erreur de connexion à la base de données']);
    exit();
}

// Récupérer les informations de la réclamation
$reclamation_query = $conn->prepare("SELECT * FROM reclamation WHERE id_reclamation = ?");
$reclamation_query->bind_param("i", $reclamationId);
$reclamation_query->execute();
$reclamation_result = $reclamation_query->get_result();

if ($reclamation_result->num_rows === 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Réclamation non trouvée']);
    exit();
}

$reclamation = $reclamation_result->fetch_assoc();

// Vérifier si l'utilisateur a le droit d'accéder à cette réclamation
if ($reclamation['id_utilisateur'] != $userId && $_SESSION['role'] != '1') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Accès non autorisé à cette réclamation']);
    exit();
}

// Récupérer les informations de l'admin assigné
$admin = null;
if ($reclamation['id_admin']) {
    $admin_query = $conn->prepare("SELECT id_utilisateur, nom, prenom, email, image_url FROM utilisateur WHERE id_utilisateur = ?");
    $admin_query->bind_param("i", $reclamation['id_admin']);
    $admin_query->execute();
    $admin_result = $admin_query->get_result();
    
    if ($admin_result->num_rows > 0) {
        $admin = $admin_result->fetch_assoc();
    }
}

// Récupérer les messages de la réclamation
$messages_query = $conn->prepare("
    SELECT m.*, f.type as file_type, f.url as file_url 
    FROM message m 
    LEFT JOIN file f ON m.id_file = f.id_file 
    WHERE m.id_reclamation = ? 
    ORDER BY m.date ASC, m.temps ASC
");
$messages_query->bind_param("i", $reclamationId);
$messages_query->execute();
$messages_result = $messages_query->get_result();

$messages = [];
while ($message = $messages_result->fetch_assoc()) {
    // Ajouter les informations du fichier si présent
    if ($message['id_file']) {
        $message['file'] = [
            'id' => $message['id_file'],
            'type' => $message['file_type'],
            'url' => $message['file_url']
        ];
    }
    
    // Supprimer les colonnes redondantes
    unset($message['file_type']);
    unset($message['file_url']);
    
    $messages[] = $message;
}

// Préparer la réponse
$response = [
    'success' => true,
    'reclamation' => $reclamation,
    'admin' => $admin,
    'messages' => $messages
];

// Envoyer la réponse
header('Content-Type: application/json');
echo json_encode($response);

// Fermer les connexions
$reclamation_query->close();
if (isset($admin_query)) $admin_query->close();
$messages_query->close();
$conn->close();
?>
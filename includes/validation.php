<?php
// Inclure la configuration de la base de données et les fonctions
require_once 'db.php';
require_once 'functions.php';

// Initialiser la réponse
$response = [
    'exists' => false,
    'message' => ''
];

// Vérifier si la requête est AJAX
if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    // Récupérer le type et la valeur
    $type = sanitize($_GET['type'] ?? '');
    $value = sanitize($_GET['value'] ?? '');
    
    // Vérifier le type
    if ($type === 'email') {
        // Vérifier si l'email est valide
        if (!empty($value) && filter_var($value, FILTER_VALIDATE_EMAIL)) {
            // Vérifier si l'email existe dans la base de données
            $response['exists'] = emailExists($pdo, $value);
            if ($response['exists']) {
                $response['message'] = 'Cette adresse email est déjà utilisée';
            }
        }
    } elseif ($type === 'cin') {
        // Vérifier si le CIN est valide
        if (!empty($value) && preg_match('/^[A-Z0-9]{7}$/', $value)) {
            // Vérifier si le CIN existe dans la base de données
            $response['exists'] = cinExists($pdo, $value);
            if ($response['exists']) {
                $response['message'] = 'Ce CIN est déjà utilisé';
            }
        }
    }
    
    // Retourner la réponse JSON
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// Pour les requêtes non-AJAX, rediriger vers la page d'accueil
header('Location: ../index.php');
exit;
?>
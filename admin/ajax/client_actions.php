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

// Handle different actions
$action = isset($_POST['action']) ? $_POST['action'] : (isset($_GET['action']) ? $_GET['action'] : '');

switch ($action) {
    case 'add':
        addClient($conn);
        break;
    case 'edit':
        editClient($conn);
        break;
    case 'delete':
        deleteClient($conn);
        break;
    case 'get':
        getClient($conn);
        break;
    default:
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Action non valide']);
        break;
}

// Function to add a new client
function addClient($conn) {
    // Validate required fields
    $required_fields = ['nom', 'prenom', 'email', 'telephone', 'cin', 'ddn', 'sexe', 'mdp'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field]) || empty($_POST[$field])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Tous les champs obligatoires doivent être remplis']);
            exit();
        }
    }
    
    // Validate email format
    if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Format d\'email invalide']);
        exit();
    }
    
    // Validate phone number - must start with 06 or 07 and contain 10 digits
    if (!preg_match('/^(06|07)[0-9]{8}$/', $_POST['telephone'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Le numéro de téléphone doit commencer par 06 ou 07 et contenir 10 chiffres']);
        exit();
    }
    
    // Validate CIN - must start with a letter followed by 6 digits
    if (!preg_match('/^[A-Za-z][0-9]{6}$/', $_POST['cin'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Le CIN doit commencer par une lettre suivie de 6 chiffres']);
        exit();
    }
    
    // Validate date of birth - must be at least 18 years old
    $dob = new DateTime($_POST['ddn']);
    $today = new DateTime();
    $age = $today->diff($dob)->y;
    
    if ($age < 18) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'L\'utilisateur doit avoir au moins 18 ans']);
        exit();
    }
    
    // Validate password complexity
    if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z\d]).{8,}$/', $_POST['mdp'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Le mot de passe doit contenir au moins 8 caractères, une lettre majuscule, une lettre minuscule, un chiffre et un caractère spécial']);
        exit();
    }
    
    // Check if email already exists
    $check_email = $conn->prepare("SELECT id_utilisateur FROM utilisateur WHERE email = ?");
    $check_email->bind_param("s", $_POST['email']);
    $check_email->execute();
    $email_result = $check_email->get_result();
    
    if ($email_result->num_rows > 0) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Cette adresse email est déjà utilisée']);
        exit();
    }
    
    // Check if CIN already exists
    $check_cin = $conn->prepare("SELECT id_utilisateur FROM utilisateur WHERE cin = ?");
    $check_cin->bind_param("s", $_POST['cin']);
    $check_cin->execute();
    $cin_result = $check_cin->get_result();
    
    if ($cin_result->num_rows > 0) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Ce numéro CIN est déjà utilisé']);
        exit();
    }
    
    // Always use default image
    $image_url = 'image_utilisateur/profil.png';
    
    // Hash password
    $hashed_password = password_hash($_POST['mdp'], PASSWORD_DEFAULT);
    
    // Insert new client
    $insert = $conn->prepare("
        INSERT INTO utilisateur (nom, prenom, email, telephone, cin, ddn, sexe, mdp, role, image_url) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, '2', ?)
    ");
    
    $insert->bind_param(
        "sssssssss",
        $_POST['nom'],
        $_POST['prenom'],
        $_POST['email'],
        $_POST['telephone'],
        $_POST['cin'],
        $_POST['ddn'],
        $_POST['sexe'],
        $hashed_password,
        $image_url
    );
    
    if ($insert->execute()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Client ajouté avec succès']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'ajout du client: ' . $conn->error]);
    }
}

// Function to edit a client
function editClient($conn) {
    // Validate client ID
    if (!isset($_POST['id_utilisateur']) || empty($_POST['id_utilisateur'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'ID client non valide']);
        exit();
    }
    
    $client_id = $_POST['id_utilisateur'];
    
    // Validate required fields
    $required_fields = ['nom', 'prenom', 'email', 'telephone', 'cin', 'ddn', 'sexe'];
    foreach ($required_fields as $field) {
        if (!isset($_POST[$field]) || empty($_POST[$field])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Tous les champs obligatoires doivent être remplis']);
            exit();
        }
    }
    
    // Validate email format
    if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Format d\'email invalide']);
        exit();
    }
    
    // Validate phone number - must start with 06 or 07 and contain 10 digits
    if (!preg_match('/^(06|07)[0-9]{8}$/', $_POST['telephone'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Le numéro de téléphone doit commencer par 06 ou 07 et contenir 10 chiffres']);
        exit();
    }
    
    // Validate CIN - must start with a letter followed by 6 digits
    if (!preg_match('/^[A-Za-z][0-9]{6}$/', $_POST['cin'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Le CIN doit commencer par une lettre suivie de 6 chiffres']);
        exit();
    }
    
    // Validate date of birth - must be at least 18 years old
    $dob = new DateTime($_POST['ddn']);
    $today = new DateTime();
    $age = $today->diff($dob)->y;
    
    if ($age < 18) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'L\'utilisateur doit avoir au moins 18 ans']);
        exit();
    }
    
    // Check if email already exists (excluding current client)
    $check_email = $conn->prepare("SELECT id_utilisateur FROM utilisateur WHERE email = ? AND id_utilisateur != ?");
    $check_email->bind_param("si", $_POST['email'], $client_id);
    $check_email->execute();
    $email_result = $check_email->get_result();
    
    if ($email_result->num_rows > 0) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Cette adresse email est déjà utilisée']);
        exit();
    }
    
    // Check if CIN already exists (excluding current client)
    $check_cin = $conn->prepare("SELECT id_utilisateur FROM utilisateur WHERE cin = ? AND id_utilisateur != ?");
    $check_cin->bind_param("si", $_POST['cin'], $client_id);
    $check_cin->execute();
    $cin_result = $check_cin->get_result();
    
    if ($cin_result->num_rows > 0) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Ce numéro CIN est déjà utilisé']);
        exit();
    }
    
    // Always use default image
    $image_url = 'image_utilisateur/profil.png';
    
    // Check if password should be updated
    if (isset($_POST['mdp']) && !empty($_POST['mdp'])) {
        // Validate password complexity
        if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z\d]).{8,}$/', $_POST['mdp'])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Le mot de passe doit contenir au moins 8 caractères, une lettre majuscule, une lettre minuscule, un chiffre et un caractère spécial']);
            exit();
        }
        
        // Hash new password
        $hashed_password = password_hash($_POST['mdp'], PASSWORD_DEFAULT);
        
        // Update client with new password
        $update = $conn->prepare("
            UPDATE utilisateur 
            SET nom = ?, prenom = ?, email = ?, telephone = ?, cin = ?, ddn = ?, sexe = ?, mdp = ?, image_url = ? 
            WHERE id_utilisateur = ?
        ");
        
        $update->bind_param(
            "sssssssssi",
            $_POST['nom'],
            $_POST['prenom'],
            $_POST['email'],
            $_POST['telephone'],
            $_POST['cin'],
            $_POST['ddn'],
            $_POST['sexe'],
            $hashed_password,
            $image_url,
            $client_id
        );
    } else {
        // Update client without changing password
        $update = $conn->prepare("
            UPDATE utilisateur 
            SET nom = ?, prenom = ?, email = ?, telephone = ?, cin = ?, ddn = ?, sexe = ?, image_url = ? 
            WHERE id_utilisateur = ?
        ");
        
        $update->bind_param(
            "ssssssssi",
            $_POST['nom'],
            $_POST['prenom'],
            $_POST['email'],
            $_POST['telephone'],
            $_POST['cin'],
            $_POST['ddn'],
            $_POST['sexe'],
            $image_url,
            $client_id
        );
    }
    
    if ($update->execute()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Client modifié avec succès']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Erreur lors de la modification du client: ' . $conn->error]);
    }
}

// Function to delete a client
function deleteClient($conn) {
    // Validate client ID
    if (!isset($_POST['id_utilisateur']) || empty($_POST['id_utilisateur'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'ID client non valide']);
        exit();
    }
    
    $client_id = $_POST['id_utilisateur'];
    
    // Check if client has any complaints
    $check_complaints = $conn->prepare("SELECT id_reclamation FROM reclamation WHERE id_utilisateur = ?");
    $check_complaints->bind_param("i", $client_id);
    $check_complaints->execute();
    $complaints_result = $check_complaints->get_result();
    
    if ($complaints_result->num_rows > 0) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Ce client a des réclamations associées. Supprimez d\'abord les réclamations.']);
        exit();
    }
    
    // Delete client
    $delete = $conn->prepare("DELETE FROM utilisateur WHERE id_utilisateur = ?");
    $delete->bind_param("i", $client_id);
    
    if ($delete->execute()) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Client supprimé avec succès']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Erreur lors de la suppression du client: ' . $conn->error]);
    }
}

// Function to get client data
function getClient($conn) {
    // Validate client ID
    if (!isset($_GET['id']) || empty($_GET['id'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'ID client non valide']);
        exit();
    }
    
    $client_id = $_GET['id'];
    
    // Get client data
    $get_client = $conn->prepare("
        SELECT id_utilisateur, nom, prenom, email, telephone, cin, ddn, sexe, image_url 
        FROM utilisateur 
        WHERE id_utilisateur = ?
    ");
    
    $get_client->bind_param("i", $client_id);
    $get_client->execute();
    $client_result = $get_client->get_result();
    
    if ($client_result->num_rows > 0) {
        $client_data = $client_result->fetch_assoc();
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'client' => $client_data]);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Client non trouvé']);
    }
}

$conn->close();
?>
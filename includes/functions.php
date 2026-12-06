<?php
// Fonction pour nettoyer les entrées utilisateur
function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Fonction pour vérifier si un email existe déjà dans la base de données
function emailExists($pdo, $email) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateur WHERE email = :email");
    $stmt->bindParam(':email', $email);
    $stmt->execute();
    return $stmt->fetchColumn() > 0;
}

// Fonction pour vérifier si un CIN existe déjà dans la base de données
function cinExists($pdo, $cin) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateur WHERE cin = :cin");
    $stmt->bindParam(':cin', $cin);
    $stmt->execute();
    return $stmt->fetchColumn() > 0;
}

// Fonction pour hacher un mot de passe de manière sécurisée
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

// Fonction pour vérifier un mot de passe
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Fonction pour générer un jeton aléatoire sécurisé
function generateToken($length = 32) {
    return bin2hex(random_bytes($length));
}

// Fonction pour prévenir l'injection SQL
function prepareAndExecute($pdo, $sql, $params = []) {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    } catch(PDOException $e) {
        // Journaliser l'erreur
        error_log("Échec de la requête: " . $e->getMessage());
        
        // Retourner false en cas d'échec
        return false;
    }
}

// Fonction pour vérifier si l'utilisateur est connecté
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Fonction pour vérifier si l'utilisateur est un administrateur
function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === '1';
}

// Fonction pour rediriger vers une page
function redirect($url) {
    header("Location: $url");
    exit;
}

// Fonction pour afficher un message d'alerte
function setAlert($type, $message) {
    $_SESSION['alert_type'] = $type;
    $_SESSION['alert_message'] = $message;
}

// Fonction pour afficher un message d'alerte et le supprimer

if (!function_exists('displayAlert')) {
    function displayAlert($message, $type = 'success') {
        if (isset($_SESSION['alert_type']) && isset($_SESSION['alert_message'])) {
            $type = $_SESSION['alert_type'];
            $message = $_SESSION['alert_message'];
            
            echo "<div class='alert alert-$type'>$message</div>";
            
            unset($_SESSION['alert_type']);
            unset($_SESSION['alert_message']);
        }
    }
}

// Fonction pour vérifier les données d'un formulaire en AJAX
function checkFormData($pdo, $type, $value) {
    switch ($type) {
        case 'email':
            return emailExists($pdo, $value);
        case 'cin':
            return cinExists($pdo, $value);
        default:
            return false;
    }
}
?>
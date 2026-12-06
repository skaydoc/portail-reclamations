<?php
require_once __DIR__ . '/../database-config.php';
// Configuration de la base de données
$host = DB_HOST;
$dbname = DB_NAME;
$username = DB_USER;
$password = DB_PASSWORD;

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    // ... (le reste de votre configuration)
    
   
} catch(PDOException $e) {
    die("ERREUR: Impossible de se connecter. " . $e->getMessage());
}
?>
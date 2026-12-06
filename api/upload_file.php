<?php
require_once __DIR__ . '/../database-config.php';
// Activer l'affichage des erreurs pour le débogage
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Vérifier si l'utilisateur est connecté
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit();
}

// Connexion à la base de données
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Erreur de connexion à la base de données: ' . $conn->connect_error]);
    exit();
}

// Vérifier si un fichier a été envoyé
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errorMessage = 'Erreur lors de l\'upload: ';
    
    if (isset($_FILES['file'])) {
        switch ($_FILES['file']['error']) {
            case UPLOAD_ERR_INI_SIZE:
                $errorMessage .= 'La taille du fichier dépasse la limite définie dans php.ini';
                break;
            case UPLOAD_ERR_FORM_SIZE:
                $errorMessage .= 'La taille du fichier dépasse la limite définie dans le formulaire';
                break;
            case UPLOAD_ERR_PARTIAL:
                $errorMessage .= 'Le fichier n\'a été que partiellement uploadé';
                break;
            case UPLOAD_ERR_NO_FILE:
                $errorMessage .= 'Aucun fichier n\'a été uploadé';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $errorMessage .= 'Dossier temporaire manquant';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $errorMessage .= 'Échec de l\'écriture du fichier sur le disque';
                break;
            case UPLOAD_ERR_EXTENSION:
                $errorMessage .= 'Une extension PHP a arrêté l\'upload';
                break;
            default:
                $errorMessage .= 'Erreur inconnue';
        }
    } else {
        $errorMessage .= 'Aucun fichier envoyé';
    }
    
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $errorMessage]);
    exit();
}

// Vérifier la taille du fichier (max 10 Mo)
if ($_FILES['file']['size'] > 10 * 1024 * 1024) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Le fichier est trop volumineux (max 10 Mo)']);
    exit();
}

// Récupérer les informations du fichier
$file = $_FILES['file'];
$fileName = $file['name'];
$fileType = $file['type'];
$fileTmpName = $file['tmp_name'];
$fileError = $file['error'];
$fileSize = $file['size'];

// Déterminer le type de fichier
$fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

// Définir le dossier de destination en fonction du type de fichier
$uploadDir = '../data/';
$subDir = '';
$type = '';

// Liste étendue des extensions vidéo
$videoExtensions = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', 'flv', 'wmv', '3gp', 'mpg', 'mpeg'];

if (in_array($fileExtension, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
    $subDir = 'images/';
    $type = 'image';
} elseif (in_array($fileExtension, ['mp3', 'wav', 'ogg', 'aac', 'flac'])) {
    $subDir = 'audio/';
    $type = 'audio';
} elseif (in_array($fileExtension, $videoExtensions)) {
    $subDir = 'video/';
    $type = 'video';
} else {
    $subDir = 'document/';
    $type = 'document';
}

// Vérifier également le type MIME pour les vidéos
$isVideoMime = false;
if (strpos($fileType, 'video/') === 0) {
    $subDir = 'video/';
    $type = 'video';
    $isVideoMime = true;
}

// Créer le dossier s'il n'existe pas
if (!is_dir($uploadDir . $subDir)) {
    if (!mkdir($uploadDir . $subDir, 0777, true)) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false, 
            'message' => 'Impossible de créer le dossier de destination',
            'debug' => [
                'dir' => $uploadDir . $subDir,
                'is_writable' => is_writable($uploadDir)
            ]
        ]);
        exit();
    }
}

// Générer un nom de fichier unique
$uniqueFileName = uniqid() . '_' . $fileName;
$uploadPath = $uploadDir . $subDir . $uniqueFileName;

// Informations de débogage pour les vidéos
$debugInfo = [];
if ($type === 'video' || $isVideoMime) {
    $debugInfo = [
        'file_name' => $fileName,
        'file_type' => $fileType,
        'file_size' => $fileSize,
        'file_extension' => $fileExtension,
        'is_video_extension' => in_array($fileExtension, $videoExtensions),
        'is_video_mime' => $isVideoMime,
        'upload_dir' => $uploadDir . $subDir,
        'dir_exists' => is_dir($uploadDir . $subDir),
        'dir_writable' => is_writable($uploadDir . $subDir),
        'tmp_file_exists' => file_exists($fileTmpName),
        'tmp_file_readable' => is_readable($fileTmpName)
    ];
}

// Déplacer le fichier
if (move_uploaded_file($fileTmpName, $uploadPath)) {
    // Vérifier que le fichier a bien été déplacé
    if (!file_exists($uploadPath)) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false, 
            'message' => 'Le fichier a été déplacé mais n\'existe pas à la destination',
            'debug' => $debugInfo
        ]);
        exit();
    }
    
    // Enregistrer le fichier dans la base de données
    $fileUrl = 'data/' . $subDir . $uniqueFileName;
    $stmt = $conn->prepare("INSERT INTO file (type, url) VALUES (?, ?)");
    $stmt->bind_param("ss", $type, $fileUrl);
    
    if ($stmt->execute()) {
        $fileId = $conn->insert_id;
        
        // Retourner les informations du fichier
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'file' => [
                'id' => $fileId,
                'type' => $type,
                'url' => $fileUrl,
                'name' => $fileName,
                'size' => $fileSize
            ]
        ]);
    } else {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false, 
            'message' => 'Erreur lors de l\'enregistrement du fichier dans la base de données: ' . $stmt->error,
            'debug' => $debugInfo
        ]);
    }
    
    $stmt->close();
} else {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false, 
        'message' => 'Erreur lors du déplacement du fichier',
        'debug' => $debugInfo
    ]);
}

$conn->close();
?>
<?php
require_once __DIR__ . '/../database-config.php';
// Démarrer la session
session_start();

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

// Récupérer les informations de l'utilisateur
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Si l'utilisateur n'est pas un client, on vérifie s'il est admin
$is_admin = ($user_role == '1');
$is_client = ($user_role == '2');

// Si l'utilisateur n'est ni client ni admin, rediriger
if (!$is_client && !$is_admin) {
    header('Location: ../login.php');
    exit();
}

// Connexion à la base de données
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Récupérer les informations du client ou de l'admin
$user_query = $conn->prepare("SELECT nom, prenom, email, image_url FROM utilisateur WHERE id_utilisateur = ?");
$user_query->bind_param("i", $user_id);
$user_query->execute();
$user_result = $user_query->get_result();
$user_data = $user_result->fetch_assoc();

// Récupérer les réclamations
// Si c'est un client, on récupère ses réclamations
// Si c'est un admin, on récupère toutes les réclamations
if ($is_client) {
    $reclamations_query = $conn->prepare("SELECT r.id_reclamation, r.objet, r.satus, r.id_admin, 
                                        (SELECT COUNT(*) FROM message WHERE id_reclamation = r.id_reclamation) as message_count
                                        FROM reclamation r 
                                        WHERE r.id_utilisateur = ? 
                                        ORDER BY r.date DESC, r.temps DESC");
    $reclamations_query->bind_param("i", $user_id);
} else {
    // Pour un admin, on récupère toutes les réclamations
    $reclamations_query = $conn->prepare("SELECT r.id_reclamation, r.objet, r.satus, r.id_admin, r.id_utilisateur,
                                        (SELECT COUNT(*) FROM message WHERE id_reclamation = r.id_reclamation) as message_count
                                        FROM reclamation r 
                                        ORDER BY r.date DESC, r.temps DESC");
}
$reclamations_query->execute();
$reclamations_result = $reclamations_query->get_result();

// Fermer la connexion
$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Support Chat - Système de Réclamation</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- AOS Animation Library -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.css">
    
    <link rel="stylesheet" href="../css/chat.css">
    <link rel="stylesheet" href="../css/websocket-styles.css">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --secondary: #06b6d4;
            --accent: #f97316;
            --background: #f8fafc;
            --text-dark: #1e293b;
            --text-medium: #64748b;
            --text-light: #94a3b8;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --white: #ffffff;
            --border: #e2e8f0;
            --shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-sm: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --header-height: 70px; /* Variable pour la hauteur du header */
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--background);
            color: var(--text-dark);
            line-height: 1.6;
            overflow-x: hidden;
            padding-top: var(--header-height); /* Utilisation de la variable */
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        ul {
            list-style: none;
        }

        /* Header Styles */
        .header {
            background-color: var(--white);
            box-shadow: var(--shadow-sm);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            transition: all 0.3s ease;
            height: var(--header-height); /* Hauteur fixe */
        }

        .header.scrolled {
            padding: 10px 0;
            box-shadow: var(--shadow);
        }

        .container {
            width: 100%;
            max-width: 100%;
            margin: 0 auto;
            padding: 0;
        }

        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 20px;
            height: 100%;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
           
        }

        .logo img {
            height: 40px;
            width: auto;
            margin-bottom: 0.5rem;
        }

        .logo-text {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--primary);
        }

        .nav-menu {
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .nav-link {
            font-weight: 500;
            position: relative;
            padding: 5px 0;
            transition: all 0.3s ease;
        }

        .nav-link:hover {
            color: var(--primary);
        }

        .nav-link::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 2px;
            background-color: var(--primary);
            transition: width 0.3s ease;
        }

        .nav-link:hover::after,
        .nav-link.active::after {
            width: 100%;
        }

        .nav-link.active {
            color: var(--primary);
        }

        .user-menu {
            position: relative;
        }

        .user-button {
            display: flex;
            align-items: center;
            gap: 10px;
            background: none;
            border: none;
            cursor: pointer;
            padding: 5px 10px;
            border-radius: 50px;
            transition: all 0.3s ease;
        }

        .user-button:hover {
            background-color: var(--background);
        }

        .user-avatar {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--primary);
        }

        .user-info {
            display: flex;
            flex-direction: column;
            margin-right: 5px;
        }

        .user-name {
            font-weight: 500;
        }

        .user-role {
            font-size: 0.8rem;
            color: var(--text-medium);
        }

        .dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background-color: var(--white);
            border-radius: 10px;
            box-shadow: var(--shadow);
            width: 200px;
            padding: 10px 0;
            margin-top: 10px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(10px);
            transition: all 0.3s ease;
            z-index: 100;
        }

        .dropdown-menu.active {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 20px;
            transition: all 0.3s ease;
        }

        .dropdown-item:hover {
            background-color: var(--background);
            color: var(--primary);
        }

        .mobile-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--text-dark);
            cursor: pointer;
        }

        /* Ajout du bouton pour afficher/masquer la sidebar sur mobile */
        .sidebar-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--text-dark);
            cursor: pointer;
            padding: 5px;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            padding: 0;
            display: flex;
            flex-direction: column;
            max-height: calc(100vh - var(--header-height));
        }

        /* Chat Container */
        .chat-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 0;
            background-color: var(--white);
            border-radius: 0;
            box-shadow: var(--shadow);
            overflow: auto;
            /* Calcul de hauteur pour prendre tout l'espace disponible */
            height: calc(100vh - var(--header-height));
            
            margin: 0;
            position: relative; /* Pour le positionnement absolu du sidebar sur mobile */
        }

        /* Chat Sidebar */
        .chat-sidebar {
            background-color: var(--background);
            border-right: 1px solid var(--border);
            padding: 20px;
            overflow-y: auto;
            height: 100%;
            transition: transform 0.3s ease; /* Animation pour le slide-in/out */
        }

        .sidebar-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 15px;
            color: var(--text-dark);
        }

        .reclamation-select {
            width: 100%;
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            margin-bottom: 20px;
        }

        .reclamation-status {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
            padding: 0 5px;
        }

        .status-label {
            font-weight: 600;
            margin-right: 10px;
        }

        .status-value {
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 13px;
        }

        .status-value.non-attribuer {
            background-color: #ffebee;
            color: #d32f2f;
        }

        .status-value.en-cours {
            background-color: #e3f2fd;
            color: #1976d2;
        }

        .status-value.resolue {
            background-color: #e8f5e9;
            color: #388e3c;
        }

        /* Chat Main */
        .chat-main {
            display: flex;
            flex-direction: column;
            max-height: calc(100vh - var(--header-height));
        }

        .chat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px 20px;
            border-bottom: 1px solid var(--border);
            background-color: var(--white);
        }

        .chat-with {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .chat-with-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }

        .chat-with-info {
            display: flex;
            flex-direction: column;
            min-width: 0; /* Permet aux enfants de rétrécir */
        }

        .chat-with-name {
            font-weight: 500;
            color: var(--text-dark);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .chat-with-status {
            font-size: 0.8rem;
            color: var(--success);
        }

        /* Modifier les styles CSS pour la zone de messages du chat */
        .chat-messages {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
            background-color: var(--white);
            height: calc(100vh - var(--header-height) - 130px); /* Hauteur fixe pour permettre le défilement */
            max-height: calc(100vh - var(--header-height) - 130px);
        }

        .chat-placeholder {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: var(--text-medium);
            text-align: center;
            padding: 20px;
        }

        .chat-placeholder-icon {
            font-size: 60px;
            color: var(--text-light);
            margin-bottom: 20px;
        }

        .chat-placeholder-text {
            font-size: 16px;
            max-width: 400px;
            line-height: 1.5;
        }

        .message {
            display: flex;
            gap: 10px;
            max-width: 70%;
        }

        .message.received {
            align-self: flex-start;
        }

        .message.sent {
            align-self: flex-end;
            flex-direction: row-reverse;
        }

        .message-avatar {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0; /* Empêche l'avatar de rétrécir */
        }

        .message-content {
            display: flex;
            flex-direction: column;
            min-width: 0; /* Permet aux enfants de rétrécir */
        }

        .message-bubble {
            padding: 12px 15px;
            border-radius: 15px;
            position: relative;
            word-break: break-word; /* Amélioration pour les longs mots */
            overflow-wrap: break-word; /* Amélioration pour les longs mots */
        }

        .message.received .message-bubble {
            background-color: var(--background);
            border-bottom-left-radius: 5px;
        }

        .message.sent .message-bubble {
            background-color: var(--background);
            color: black;
            border-bottom-right-radius: 5px;
        }

        .message-text {
            margin-bottom: 5px;
            white-space: pre-wrap;
            word-break: break-word; /* Amélioration pour les longs mots */
            overflow-wrap: break-word; /* Amélioration pour les longs mots */
        }

        .message-time {
            font-size: 0.7rem;
            align-self: flex-end;
        }

        .message.received .message-time {
            color: var(--text-light);
        }

        .message.sent .message-time {
            color: rgba(0, 0, 0, 0.8);
        }

        /* Styles pour les fichiers dans les messages */
        .message-file {
            margin-top: 5px;
            max-width: 100%;
            border-radius: 8px;
            overflow: hidden;
        }

        .message-file-image {
            max-width: 200px;
            max-height: 200px;
            border-radius: 8px;
            cursor: pointer;
        }

        .message-file-audio {
            width: 100%;
            max-width: 250px;
        }

        .message-file-video {
            max-width: 250px;
            max-height: 200px;
            border-radius: 8px;
        }

        .message-file-document {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px;
            background-color: rgba(0, 0, 0, 0.05);
            border-radius: 8px;
            margin-top: 5px;
        }

        .message-file-document i {
            font-size: 24px;
            color: black;
        }

        .message-file-document-info {
            display: flex;
            flex-direction: column;
        }

        .message-file-document-name {
            font-size: 14px;
            font-weight: 500;
        }

        .message-file-document-size {
            font-size: 12px;
            color: black;
        }

        .message-file-document-download {
            margin-left: auto;
            color: black;
            cursor: pointer;
        }

        /* Styles pour la zone d'envoi de message */
        .chat-input-container {
            padding: 15px 20px;
            border-top: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 10px;
            background-color: var(--white);
        }

        .chat-input {
            flex: 1;
            padding: 12px 15px;
            border: 1px solid var(--border);
            border-radius: 25px;
            font-family: 'Poppins', sans-serif;
            resize: none;
            max-height: 100px;
            min-height: 40px; /* Hauteur minimale réduite */
            overflow-y: auto;
        }

        .chat-input:focus {
            outline: none;
            border-color: var(--primary);
        }

        .chat-actions {
            display: flex;
            gap: 10px;
        }

        .chat-action-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: var(--background);
            border: 1px solid var(--border);
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1.2rem;
            color: var(--text-medium);
        }

        .chat-action-btn:hover {
            background-color: var(--primary);
            color: var(--white);
            border-color: var(--primary);
        }

        .chat-send-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: var(--primary);
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1.2rem;
            color: var(--white);
        }

        .chat-send-btn:hover {
            background-color: var(--primary-dark);
            transform: translateY(-3px);
            box-shadow: 0 5px 10px rgba(79, 70, 229, 0.3);
        }

        .chat-send-btn:disabled {
            background-color: var(--text-light);
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Système de messages */
        .system-message {
            text-align: center;
            padding: 10px;
            margin: 10px 0;
            background-color: rgba(0, 0, 0, 0.05);
            border-radius: 10px;
            color: var(--text-medium);
            font-size: 0.9rem;
        }

        /* Modal pour l'aperçu des fichiers */
        .file-preview-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
            z-index: 2000;
            justify-content: center;
            align-items: center;
        }

        .file-preview-content {
            position: relative;
            max-width: 90%;
            max-height: 90%;
        }

        .file-preview-close {
            position: absolute;
            top: -40px;
            right: 0;
            color: white;
            font-size: 30px;
            cursor: pointer;
        }

        .file-preview-image {
            max-width: 100%;
            max-height: 80vh;
            border-radius: 8px;
        }

        /* Styles pour l'enregistrement audio */
        .audio-recorder {
            display: none;
            padding: 10px;
            background-color: var(--background);
            border-radius: 25px;
            margin-top: 10px;
            align-items: center;
            gap: 10px;
        }

        .audio-recorder-timer {
            font-size: 14px;
            color: var(--text-medium);
            min-width: 60px;
        }

        .audio-recorder-visualizer {
            flex: 1;
            height: 30px;
            background-color: var(--white);
            border-radius: 15px;
            overflow: hidden;
            position: relative;
        }

        .audio-recorder-visualizer-bar {
            height: 100%;
            width: 100%;
            background: linear-gradient(90deg, var(--primary) 0%, var(--secondary) 100%);
            transform-origin: left;
            transform: scaleX(0);
            transition: transform 0.1s ease;
        }

        .audio-recorder-actions {
            display: flex;
            gap: 10px;
        }

        .audio-recorder-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1rem;
        }

        .audio-recorder-btn.stop {
            background-color: var(--danger);
            color: var(--white);
        }

        .audio-recorder-btn.cancel {
            background-color: var(--text-light);
            color: var(--white);
        }

        /* File upload progress */
        .file-upload-progress {
            display: none;
            width: 100%;
            height: 4px;
            background-color: var(--background);
            border-radius: 2px;
            margin-top: 5px;
            overflow: hidden;
        }

        .file-upload-progress-bar {
            height: 100%;
            background-color: var(--primary);
            width: 0%;
            transition: width 0.3s ease;
        }

        footer {
      background: linear-gradient(135deg, #6c63ff 0%, #a18cd1 100%);
      color: #fff;
      text-align: center;
      padding: 30px 20px;
      position: relative;
    }

    footer::before {
      content: '';
      position: absolute;
      top: -50px;
      left: 0;
      width: 100%;
      height: 50px;
      background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 100"><path fill="%236c63ff" d="M0,64L80,69.3C160,75,320,85,480,80C640,75,800,53,960,48C1120,43,1280,53,1360,58.7L1440,64L1440,100L1360,100C1280,100,1120,100,960,100C800,100,640,100,480,100C320,100,160,100,80,100L0,100Z"></path></svg>') no-repeat;
      background-size: cover;
    }

    footer p {
      font-size: 0.9rem;
      margin: 0;
    }


        .copyright {
            color: var(--text-light);
        }

        /* Responsive Styles */
        @media (max-width: 768px) {
            :root {
                --header-height: 60px; /* Hauteur réduite pour mobile */
            }
            
            .header-container {
                padding: 10px 20px;
            }
            
            .nav-menu {
                position: fixed;
                top: var(--header-height);
                left: -100%;
                width: 100%;
                height: calc(100vh - var(--header-height));
                background-color: var(--white);
                flex-direction: column;
                align-items: center;
                justify-content: flex-start;
                padding-top: 50px;
                transition: all 0.3s ease;
                z-index: 999;
            }
            
            .nav-menu.active {
                left: 0;
            }
            
            .mobile-toggle {
                display: block;
            }
            
            .chat-container {
                grid-template-columns: 1fr;
                height: calc(100vh - var(--header-height));
                margin: 0;
            }
            
            /* Modification pour le sidebar sur mobile */
            .chat-sidebar {
                position: absolute;
                top: 0;
                left: 0;
                width: 80%;
                max-width: 300px;
                z-index: 10;
                transform: translateX(-100%);
                height: 100%;
            }
            
            .chat-sidebar.active {
                transform: translateX(0);
            }
            
            /* Afficher le bouton de sidebar sur mobile */
            .sidebar-toggle {
                display: block;
                position: absolute;
                top: 10px;
                left: 10px;
                z-index: 20;
            }
            
            .message {
                max-width: 85%;
            }

            .message-file-image,
            .message-file-video {
                max-width: 150px;
                max-height: 150px;
            }
        }

        /* Ajout de media queries pour les très petits écrans */
        @media (max-width: 480px) {
            .chat-container {
                margin: 0;
                height: calc(100vh - var(--header-height));
            }
            
            .message {
                max-width: 90%;
            }

            .chat-actions {
                gap: 5px;
            }

            .chat-action-btn,
            .chat-send-btn {
                width: 36px;
                height: 36px;
                font-size: 1rem;
            }
        }

        /* Overlay pour le sidebar sur mobile */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 5;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.3s ease, visibility 0.3s ease;
        }

        .sidebar-overlay.active {
            display: block;
            opacity: 1;
            visibility: visible;
        }

        /* Ajout d'une classe pour le corps quand le sidebar est ouvert */
        body.sidebar-open {
            overflow: hidden;
        }

        /* Amélioration de l'accessibilité */
        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border-width: 0;
        }

        /* File input hidden */
        .file-input {
            display: none;
        }
    </style>
</head>
<body>
    <!-- Loading Spinner -->
    <div class="loading-spinner" id="loading-spinner">
        <div class="spinner"></div>
    </div>

    <!-- Notification -->
    <div class="notification" id="notification"></div>
    
    <!-- File Preview Modal -->
    <div class="file-preview-modal" id="file-preview-modal">
        <div class="file-preview-content">
            <span class="file-preview-close" id="file-preview-close">&times;</span>
            <img src="/placeholder.svg" alt="Aperçu" class="file-preview-image" id="file-preview-image">
        </div>
    </div>
    
    <!-- Header -->
    <header class="header" id="header">
        <div class="container header-container">
            <div class="logo">
            <a href="index.php"><img src="../image/logo.png" alt="Logo"></a> 
            </div>
            
            <button class="mobile-toggle" id="mobile-toggle">
                <i class="fas fa-bars"></i>
            </button>
            
            <nav class="nav-menu" id="nav-menu">
                <a href="index.php" class="nav-link">Accueil</a>
                <a href="reclamations.php" class="nav-link">Réclamations</a>
                <a href="chat.php" class="nav-link active">Support Chat</a>
            </nav>
            
            <div class="user-menu">
                <button class="user-button" id="user-button">
                    <img src="../<?php echo $user_data['image_url']; ?>" alt="Avatar" class="user-avatar">
                    <div class="user-info">
                        <div class="user-name"><?php echo $user_data['prenom'] . ' ' . $user_data['nom']; ?></div>
                        <div class="user-role"><?php echo $is_admin ? 'Administrateur' : 'Client'; ?></div>
                    </div>
                    <i class="fas fa-chevron-down"></i>
                </button>
                
                <div class="dropdown-menu" id="user-dropdown">
                    <a href="profil.php" class="dropdown-item">
                        <i class="fas fa-user"></i>
                        <span>Mon profil</span>
                    </a>
                    <a href="logout.php" class="dropdown-item">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Déconnexion</span>
                    </a>
                </div>
            </div>
        </div>
    </header>
    
    <!-- Main Content -->
    <main class="main-content">
        <div class="container">
            <div class="chat-container" data-aos="fade-up">
                <!-- Bouton pour afficher la sidebar sur mobile -->
                <button class="sidebar-toggle" id="sidebar-toggle">
                    <i class="fas fa-bars"></i>
                </button>
                
                <!-- Overlay pour la sidebar sur mobile -->
                <div class="sidebar-overlay" id="sidebar-overlay"></div>
                
                <!-- Chat Sidebar -->
                <div class="chat-sidebar" id="chat-sidebar">
                    <h3 class="sidebar-title">Mes réclamations</h3>
                    
                    <select class="reclamation-select" id="reclamation-select">
                        <option value="">Sélectionner une réclamation</option>
                        <?php while ($reclamation = $reclamations_result->fetch_assoc()): ?>
                            <option value="<?php echo $reclamation['id_reclamation']; ?>" data-admin="<?php echo $reclamation['id_admin']; ?>" data-status="<?php echo $reclamation['satus']; ?>">
                                <?php echo "Réclamation #" . $reclamation['id_reclamation'] . " - " . substr($reclamation['objet'], 0, 30) . (strlen($reclamation['objet']) > 30 ? '...' : ''); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                    
                    <div class="reclamation-status" id="reclamation-status">
                        <div class="status-label">Statut:</div>
                        <div class="status-value" id="status-value">-</div>
                    </div>
                </div>
                
                <!-- Chat Main -->
                <div class="chat-main">
                    <div class="chat-header">
                        <div class="chat-with">
                            <img src="../image/admin.png" alt="Admin" class="chat-with-avatar" id="admin-avatar">
                            <div class="chat-with-info">
                                <div class="chat-with-name" id="admin-name">Support Technique</div>
                                <div class="chat-with-status" id="admin-status">En ligne</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="chat-messages" id="chat-messages">
                        <div class="chat-placeholder" id="chat-placeholder">
                            <div class="chat-placeholder-icon">
                                <i class="fas fa-comments"></i>
                            </div>
                            <div class="chat-placeholder-text">
                                Sélectionnez une réclamation pour afficher la conversation
                            </div>
                        </div>
                    </div>
                    
                    <div class="chat-input-container" id="chat-input-container">
                        <div class="chat-actions">
                            <button class="chat-action-btn" id="file-btn" title="Joindre un fichier">
                                <i class="fas fa-paperclip"></i>
                            </button>
                            <input type="file" id="file-input" class="file-input" accept="image/*,audio/*,video/*,.pdf,.doc,.docx,.xls,.xlsx,.txt">
                            
                            <button class="chat-action-btn" id="audio-btn" title="Enregistrer un audio">
                                <i class="fas fa-microphone"></i>
                            </button>
                        </div>
                        
                        <textarea class="chat-input" id="chat-input" placeholder="Tapez votre message..." disabled></textarea>
                        
                        <button class="chat-send-btn" id="chat-send-btn" disabled>
                            <i class="fas fa-paper-plane"></i>
                        </button>
                        
                        <div class="audio-recorder" id="audio-recorder">
                            <div class="audio-recorder-timer" id="audio-recorder-timer">00:00</div>
                            <div class="audio-recorder-visualizer">
                                <div class="audio-recorder-visualizer-bar" id="audio-recorder-visualizer-bar"></div>
                            </div>
                            <div class="audio-recorder-actions">
                                <button class="audio-recorder-btn stop" id="audio-recorder-stop">
                                    <i class="fas fa-stop"></i>
                                </button>
                                <button class="audio-recorder-btn cancel" id="audio-recorder-cancel">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="file-upload-progress" id="file-upload-progress">
                            <div class="file-upload-progress-bar" id="file-upload-progress-bar"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    
    <footer>
    <p>&copy; 2025 SRM Oriental. Tous droits réservés.</p>
  </footer>
    
    <!-- AOS Animation Library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.js"></script>
    
    <script>
        // Variables globales
        let currentReclamationId = null;
        let currentAdminId = null;
        let userId = <?php echo $user_id; ?>;
        let userName = "<?php echo $user_data['prenom'] . ' ' . $user_data['nom']; ?>";
        let socket = null;
        let isConnected = false;
        let currentFile = null;
        let mediaRecorder = null;
        let audioChunks = [];
        let recordingTimer = null;
        let recordingDuration = 0;
        
        // Éléments DOM
        const loadingSpinner = document.getElementById('loading-spinner');
        const notification = document.getElementById('notification');
        const reclamationSelect = document.getElementById('reclamation-select');
        const reclamationStatus = document.getElementById('reclamation-status');
        const statusValue = document.getElementById('status-value');
        const adminAvatar = document.getElementById('admin-avatar');
        const adminName = document.getElementById('admin-name');
        const adminStatus = document.getElementById('admin-status');
        const chatMessages = document.getElementById('chat-messages');
        const chatPlaceholder = document.getElementById('chat-placeholder');
        const chatInput = document.getElementById('chat-input');
        const chatSendBtn = document.getElementById('chat-send-btn');
        const chatSidebar = document.getElementById('chat-sidebar');
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebarOverlay = document.getElementById('sidebar-overlay');
        const fileBtn = document.getElementById('file-btn');
        const fileInput = document.getElementById('file-input');
        const audioBtn = document.getElementById('audio-btn');
        const audioRecorder = document.getElementById('audio-recorder');
        const audioRecorderTimer = document.getElementById('audio-recorder-timer');
        const audioRecorderVisualizerBar = document.getElementById('audio-recorder-visualizer-bar');
        const audioRecorderStop = document.getElementById('audio-recorder-stop');
        const audioRecorderCancel = document.getElementById('audio-recorder-cancel');
        const fileUploadProgress = document.getElementById('file-upload-progress');
        const fileUploadProgressBar = document.getElementById('file-upload-progress-bar');
        const filePreviewModal = document.getElementById('file-preview-modal');
        const filePreviewImage = document.getElementById('file-preview-image');
        const filePreviewClose = document.getElementById('file-preview-close');
        
        // Initialisation
        document.addEventListener('DOMContentLoaded', function() {
            // Initialiser AOS
            AOS.init({
                once: true,
                duration: 800,
                easing: 'ease-in-out'
            });
            
            // Effet de défilement pour le header
            const header = document.getElementById('header');
            window.addEventListener('scroll', () => {
                if (window.scrollY > 50) {
                    header.classList.add('scrolled');
                } else {
                    header.classList.remove('scrolled');
                }
            });
            
            // Toggle menu mobile
            const mobileToggle = document.getElementById('mobile-toggle');
            const navMenu = document.getElementById('nav-menu');
            
            if (mobileToggle) {
                mobileToggle.addEventListener('click', () => {
                    navMenu.classList.toggle('active');
                    mobileToggle.innerHTML = navMenu.classList.contains('active') 
                        ? '<i class="fas fa-times"></i>' 
                        : '<i class="fas fa-bars"></i>';
                });
            }
            
            // Toggle dropdown utilisateur
            const userButton = document.getElementById('user-button');
            const userDropdown = document.getElementById('user-dropdown');
            
            if (userButton) {
                userButton.addEventListener('click', () => {
                    userDropdown.classList.toggle('active');
                });
                
                // Fermer le dropdown en cliquant ailleurs
                document.addEventListener('click', (e) => {
                    if (userButton && !userButton.contains(e.target) && !userDropdown.contains(e.target)) {
                        userDropdown.classList.remove('active');
                    }
                });
            }
            
            // Toggle sidebar sur mobile
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', () => {
                    chatSidebar.classList.toggle('active');
                    sidebarOverlay.classList.toggle('active');
                    document.body.classList.toggle('sidebar-open');
                });
            }
            
            // Fermer la sidebar en cliquant sur l'overlay
            if (sidebarOverlay) {
                sidebarOverlay.addEventListener('click', () => {
                    chatSidebar.classList.remove('active');
                    sidebarOverlay.classList.remove('active');
                    document.body.classList.remove('sidebar-open');
                });
            }
            
            // Connexion WebSocket
            connectWebSocket();
            
            // Événements UI
            initUIEvents();
            
            // Événements pour les fichiers et l'audio
            initFileAndAudioEvents();
            
            // Événements pour la prévisualisation des fichiers
            initFilePreviewEvents();
        });
        
        // Fonction pour se connecter au serveur WebSocket
        function connectWebSocket() {
            showLoading();
            
            // Créer une nouvelle connexion WebSocket
            socket = new WebSocket('ws://localhost:8080');
            
            // Événement d'ouverture de connexion
            socket.onopen = function() {
                console.log('Connexion WebSocket établie');
                isConnected = true;
                
                // Enregistrer le client
                registerClient();
                
                hideLoading();
                showNotification('Connexion établie avec le serveur', 'success');
            };
            
            // Événement de réception de message
            socket.onmessage = function(event) {
                const message = JSON.parse(event.data);
                handleWebSocketMessage(message);
            };
            
            // Événement de fermeture de connexion
            socket.onclose = function() {
                console.log('Connexion WebSocket fermée');
                isConnected = false;
                
                // Tenter de se reconnecter après un délai
                setTimeout(connectWebSocket, 5000);
                
                showNotification('Connexion perdue avec le serveur. Tentative de reconnexion...', 'error');
            };
            
            // Événement d'erreur
            socket.onerror = function(error) {
                console.error('Erreur WebSocket:', error);
                showNotification('Erreur de connexion au serveur', 'error');
                hideLoading();
            };
        }
        
        // Fonction pour enregistrer le client auprès du serveur WebSocket
        function registerClient() {
            if (!isConnected) return;
            
            const message = {
                type: 'register',
                userId: userId,
                role: <?php echo $is_admin ? '1' : '2'; ?> // 1 = admin, 2 = client
            };
            
            socket.send(JSON.stringify(message));
        }
        
        // Fonction pour initialiser les événements UI
        function initUIEvents() {
            // Sélection d'une réclamation
            reclamationSelect.addEventListener('change', function() {
                const reclamationId = this.value;
                
                if (!reclamationId) {
                    // Réinitialiser l'interface
                    resetChatInterface();
                    return;
                }
                
                const selectedOption = this.options[this.selectedIndex];
                const adminId = selectedOption.dataset.admin;
                const status = selectedOption.dataset.status;
                
                // Mettre à jour les variables globales
                currentReclamationId = reclamationId;
                currentAdminId = adminId;
                
                // Mettre à jour le statut
                updateStatusDisplay(status);
                
                // Charger la conversation
                loadConversation(reclamationId);
                
                // Fermer la sidebar sur mobile après sélection
                if (window.innerWidth <= 768) {
                    chatSidebar.classList.remove('active');
                    sidebarOverlay.classList.remove('active');
                    document.body.classList.remove('sidebar-open');
                }
            });
            
            // Envoyer un message
            chatSendBtn.addEventListener('click', sendMessage);
            chatInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    sendMessage();
                }
            });
        }
        
        // Fonction pour initialiser les événements de fichiers et d'audio
        function initFileAndAudioEvents() {
            // Sélection de fichier
            fileBtn.addEventListener('click', function() {
                fileInput.click();
            });
            
            fileInput.addEventListener('change', function(e) {
                if (this.files.length > 0) {
                    const file = this.files[0];
                    
                    // Vérifier la taille du fichier (max 10 Mo)
                    if (file.size > 10 * 1024 * 1024) {
                        showNotification('Le fichier est trop volumineux (max 10 Mo)', 'error');
                        this.value = '';
                        return;
                    }
                    
                    // Stocker le fichier sélectionné
                    currentFile = file;
                    
                    // Afficher le nom du fichier dans la zone de saisie
                    chatInput.value = `Fichier joint: ${file.name}`;
                    
                    // Activer le bouton d'envoi
                    chatSendBtn.disabled = false;
                }
            });
            
            // Enregistrement audio
            audioBtn.addEventListener('click', startAudioRecording);
            audioRecorderStop.addEventListener('click', stopAudioRecording);
            audioRecorderCancel.addEventListener('click', cancelAudioRecording);
        }
        
        // Fonction pour initialiser les événements de prévisualisation des fichiers
        function initFilePreviewEvents() {
            // Fermer la modal de prévisualisation
            filePreviewClose.addEventListener('click', function() {
                filePreviewModal.style.display = 'none';
            });
            
            // Fermer la modal en cliquant en dehors de l'image
            filePreviewModal.addEventListener('click', function(e) {
                if (e.target === filePreviewModal) {
                    filePreviewModal.style.display = 'none';
                }
            });
            
            // Fermer la modal avec la touche Echap
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && filePreviewModal.style.display === 'flex') {
                    filePreviewModal.style.display = 'none';
                }
            });
        }
        
        // Fonction pour gérer les messages WebSocket
        function handleWebSocketMessage(message) {
            console.log('Message reçu:', message);
            
            switch (message.type) {
                case 'register_confirm':
                    console.log('Enregistrement confirmé, ID:', message.userId);
                    break;
                    
                case 'message':
                    // Si le message concerne la conversation actuelle, l'ajouter
                    if (message.reclamationId == currentReclamationId) {
                        // Vérifier si le message contient un fichier
                        if (message.file) {
                            addMessageToChat(message.content, 'received', message.time, message.file);
                        } else {
                            addMessageToChat(message.content, 'received', message.time);
                        }
                    }
                    break;
                    
                case 'message_sent':
                    // Confirmation que le message a été envoyé
                    console.log('Message envoyé avec succès');
                    break;
                    
                case 'init_chat':
                    // Un admin a initialisé un chat
                    if (message.reclamationId == currentReclamationId) {
                        // Mettre à jour l'interface
                        updateStatusDisplay('en cours');
                        
                        // Ajouter le message à la conversation
                        addMessageToChat(message.content, 'received', message.time);
                        
                        // Activer la saisie de message
                        enableChatInput();
                    }
                    
                    // Rafraîchir la liste des réclamations
                    refreshReclamationsList();
                    break;
                    
                case 'mark_resolved':
                    // Un admin a marqué une réclamation comme résolue
                    if (message.reclamationId == currentReclamationId) {
                        // Mettre à jour l'interface
                        updateStatusDisplay('resolue');
                        
                        // Ajouter le message système
                        const systemMessage = document.createElement('div');
                        systemMessage.className = 'system-message';
                        systemMessage.textContent = 'Réclamation marquée comme résolue';
                        chatMessages.appendChild(systemMessage);
                        
                        // Désactiver la saisie de message
                        disableChatInput();
                    }
                    
                    // Rafraîchir la liste des réclamations
                    refreshReclamationsList();
                    break;
            }
        }
        
        // Fonction pour charger une conversation
        function loadConversation(reclamationId) {
            showLoading();
            
            // Vider la zone de messages
            chatMessages.innerHTML = '';
            chatPlaceholder.style.display = 'none';
            
            // Récupérer les messages de la réclamation
            fetch(`../api/get_client_messages.php?id=${reclamationId}`)
                .then(response => response.json())
                .then(data => {
                    // Mettre à jour les informations de l'admin
                    if (data.admin) {
                        adminAvatar.src = "../image/admin.png";
                        adminName.textContent = data.admin.prenom + ' ' + data.admin.nom;
                        adminStatus.textContent = 'En ligne';
                        
                        // Activer la saisie de message si la réclamation est en cours
                        if (data.reclamation.satus === 'en cours') {
                            enableChatInput();
                        } else {
                            disableChatInput();
                        }
                    } else {
                        adminAvatar.src = '../image/admin.png';
                        adminName.textContent = 'Support Technique';
                        adminStatus.textContent = 'En attente d\'attribution';
                        
                        // Désactiver la saisie de message
                        disableChatInput();
                    }
                    
                    // Ajouter les messages
                    if (data.messages.length > 0) {
                        // Grouper les messages par date
                        const messagesByDate = groupMessagesByDate(data.messages);
                        
                        // Ajouter les messages groupés par date
                        for (const date in messagesByDate) {
                            // Ajouter un séparateur de date
                            const dateElement = document.createElement('div');
                            dateElement.className = 'system-message';
                            dateElement.textContent = formatDateHeader(date);
                            chatMessages.appendChild(dateElement);
                            
                            // Ajouter les messages de cette date
                            messagesByDate[date].forEach(message => {
                                const isClient = message.id_utilisateur == userId;
                                
                                // Vérifier si le message contient un fichier
                                if (message.file) {
                                    addMessageToChat(
                                        '',
                                        isClient ? 'sent' : 'received',
                                        formatTime(message.temps),
                                        message.file,
                                        message.id_message
                                    );
                                } else {
                                    addMessageToChat(
                                        message.contenue,
                                        isClient ? 'sent' : 'received',
                                        formatTime(message.temps),
                                        null,
                                        message.id_message
                                    );
                                }
                            });
                        }
                    } else {
                        // Aucun message
                        const noMessagesElement = document.createElement('div');
                        noMessagesElement.className = 'system-message';
                        noMessagesElement.textContent = 'Aucun message dans cette conversation';
                        chatMessages.appendChild(noMessagesElement);
                    }
                    
                    // Faire défiler jusqu'au dernier message
                    setTimeout(() => {
                        scrollToBottom();
                    }, 200);
                    
                    hideLoading();
                })
                .catch(error => {
                    console.error('Erreur lors du chargement de la conversation:', error);
                    showNotification('Erreur lors du chargement de la conversation', 'error');
                    hideLoading();
                });
        }
        
        // Fonction pour envoyer un message
        function sendMessage() {
            const content = chatInput.value.trim();
            
            if ((!content && !currentFile) || !currentReclamationId || !currentAdminId || !isConnected) {
                return;
            }
            
            // Si un fichier est joint, l'uploader d'abord
            if (currentFile) {
                uploadFile(currentFile, content);
                return;
            }
            
            // Ajouter le message à la conversation
            addMessageToChat(content, 'sent', formatTime(new Date().toTimeString().split(' ')[0]));
            
            // Vider le champ de saisie
            chatInput.value = '';
            
            // Faire défiler jusqu'au dernier message
            scrollToBottom();
            
            // Envoyer le message via WebSocket
            const message = {
                type: 'message',
                fromId: userId,
                toId: currentAdminId,
                reclamationId: currentReclamationId,
                content: content
            };
            
            socket.send(JSON.stringify(message));
        }
        
        // Fonction pour uploader un fichier
        function uploadFile(file, content) {
            // Afficher la barre de progression
            fileUploadProgress.style.display = 'block';
            fileUploadProgressBar.style.width = '0%';
            
            // Créer un FormData
            const formData = new FormData();
            formData.append('file', file);
            
            // Envoyer le fichier
            const xhr = new XMLHttpRequest();
            
            xhr.upload.addEventListener('progress', function(e) {
                if (e.lengthComputable) {
                    const percentComplete = (e.loaded / e.total) * 100;
                    fileUploadProgressBar.style.width = percentComplete + '%';
                }
            });
            
            xhr.addEventListener('load', function() {
                if (xhr.status === 200) {
                    const response = JSON.parse(xhr.responseText);
                    
                    if (response.success) {
                        // Envoyer le message avec l'ID du fichier
                        const fileInfo = response.file;
                        
                        // Ajouter le message à la conversation
                        addMessageToChat(content, 'sent', formatTime(new Date().toTimeString().split(' ')[0]), fileInfo);
                        
                        // Vider le champ de saisie et réinitialiser le fichier
                        chatInput.value = '';
                        currentFile = null;
                        fileInput.value = '';
                        
                        // Faire défiler jusqu'au dernier message
                        scrollToBottom();
                        
                        // Envoyer le message via WebSocket
                        const message = {
                            type: 'message',
                            fromId: userId,
                            toId: currentAdminId,
                            reclamationId: currentReclamationId,
                            content: content,
                            fileId: fileInfo.id
                        };
                        
                        socket.send(JSON.stringify(message));
                    } else {
                        showNotification('Erreur lors de l\'upload du fichier: ' + response.message, 'error');
                    }
                } else {
                    showNotification('Erreur lors de l\'upload du fichier', 'error');
                }
                
                // Masquer la barre de progression
                setTimeout(() => {
                    fileUploadProgress.style.display = 'none';
                }, 500);
            });
            
            xhr.addEventListener('error', function() {
                showNotification('Erreur lors de l\'upload du fichier', 'error');
                fileUploadProgress.style.display = 'none';
            });
            
            xhr.open('POST', '../api/upload_file.php', true);
            xhr.send(formData);
        }
        
        // Fonction pour démarrer l'enregistrement audio
        function startAudioRecording() {
            // Vérifier si l'API MediaRecorder est disponible
            if (!navigator.mediaDevices || !window.MediaRecorder) {
                showNotification('Votre navigateur ne prend pas en charge l\'enregistrement audio', 'error');
                return;
            }
            
            // Demander l'accès au microphone
            navigator.mediaDevices.getUserMedia({ audio: true })
                .then(stream => {
                    // Afficher l'interface d'enregistrement
                    audioRecorder.style.display = 'flex';
                    chatInput.style.display = 'none';
                    fileBtn.disabled = true;
                    audioBtn.disabled = true;
                    chatSendBtn.disabled = true;
                    
                    // Créer le MediaRecorder
                    mediaRecorder = new MediaRecorder(stream);
                    audioChunks = [];
                    
                    // Événement pour collecter les données
                    mediaRecorder.addEventListener('dataavailable', e => {
                        audioChunks.push(e.data);
                    });
                    
                    // Événement de fin d'enregistrement
                    mediaRecorder.addEventListener('stop', () => {
                        // Arrêter tous les tracks du stream
                        stream.getTracks().forEach(track => track.stop());
                        
                        // Créer un blob avec les données audio
                        const audioBlob = new Blob(audioChunks, { type: 'audio/webm' });
                        
                        // Créer un fichier à partir du blob
                        const audioFile = new File([audioBlob], `audio_${Date.now()}.webm`, { type: 'audio/webm' });
                        
                        // Stocker le fichier
                        currentFile = audioFile;
                        
                        // Afficher le nom du fichier dans la zone de saisie
                        chatInput.value = `Enregistrement audio (${formatTime(new Date(recordingDuration * 1000).toISOString().substr(11, 8))})`;
                        
                        // Réinitialiser l'interface
                        audioRecorder.style.display = 'none';
                        chatInput.style.display = 'block';
                        fileBtn.disabled = false;
                        audioBtn.disabled = false;
                        chatSendBtn.disabled = false;
                        
                        // Arrêter le timer
                        clearInterval(recordingTimer);
                        recordingDuration = 0;
                        audioRecorderTimer.textContent = '00:00';
                        audioRecorderVisualizerBar.style.transform = 'scaleX(0)';
                    });
                    
                    // Démarrer l'enregistrement
                    mediaRecorder.start();
                    
                    // Démarrer le timer
                    recordingDuration = 0;
                    recordingTimer = setInterval(() => {
                        recordingDuration++;
                        const minutes = Math.floor(recordingDuration / 60).toString().padStart(2, '0');
                        const seconds = (recordingDuration % 60).toString().padStart(2, '0');
                        audioRecorderTimer.textContent = `${minutes}:${seconds}`;
                        
                        // Animer la barre de visualisation
                        const randomScale = 0.3 + Math.random() * 0.7;
                        audioRecorderVisualizerBar.style.transform = `scaleX(${randomScale})`;
                        
                        // Limiter l'enregistrement à 3 minutes
                        if (recordingDuration >= 180) {
                            stopAudioRecording();
                        }
                    }, 1000);
                })
                .catch(error => {
                    console.error('Erreur lors de l\'accès au microphone:', error);
                    showNotification('Erreur lors de l\'accès au microphone', 'error');
                });
        }
        
        // Fonction pour arrêter l'enregistrement audio
        function stopAudioRecording() {
            if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                mediaRecorder.stop();
            }
        }
        
        // Fonction pour annuler l'enregistrement audio
        function cancelAudioRecording() {
            if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                mediaRecorder.stop();
                
                // Réinitialiser l'interface sans créer de fichier
                audioRecorder.style.display = 'none';
                chatInput.style.display = 'block';
                fileBtn.disabled = false;
                audioBtn.disabled = false;
                chatSendBtn.disabled = true;
                chatInput.value = '';
                
                // Arrêter le timer
                clearInterval(recordingTimer);
                recordingDuration = 0;
                audioRecorderTimer.textContent = '00:00';
                audioRecorderVisualizerBar.style.transform = 'scaleX(0)';
                
                // Réinitialiser le fichier
                currentFile = null;
            }
        }
        
        // Fonction pour rafraîchir la liste des réclamations
        function refreshReclamationsList() {
            fetch('../api/get_client_reclamations.php')
                .then(response => response.json())
                .then(data => {
                    // Sauvegarder la sélection actuelle
                    const currentSelection = reclamationSelect.value;
                    
                    // Vider la liste
                    reclamationSelect.innerHTML = '<option value="">Sélectionner une réclamation</option>';
                    
                    // Ajouter les réclamations
                    data.forEach(reclamation => {
                        const option = document.createElement('option');
                        option.value = reclamation.id_reclamation;
                        option.dataset.admin = reclamation.id_admin;
                        option.dataset.status = reclamation.satus;
                        option.textContent = `Réclamation #${reclamation.id_reclamation} - ${reclamation.objet.substring(0, 30)}${reclamation.objet.length > 30 ? '...' : ''}`;
                        
                        // Sélectionner l'option si c'était celle sélectionnée précédemment
                        if (reclamation.id_reclamation == currentSelection) {
                            option.selected = true;
                        }
                        
                        reclamationSelect.appendChild(option);
                    });
                    
                    // Si une réclamation était sélectionnée, mettre à jour son statut
                    if (currentSelection) {
                        const selectedOption = reclamationSelect.options[reclamationSelect.selectedIndex];
                        if (selectedOption) {
                            updateStatusDisplay(selectedOption.dataset.status);
                        }
                    }
                })
                .catch(error => {
                    console.error('Erreur lors du rafraîchissement de la liste des réclamations:', error);
                    showNotification('Erreur lors du rafraîchissement de la liste', 'error');
                });
        }
        
        // Fonction pour mettre à jour l'affichage du statut
        function updateStatusDisplay(status) {
            let statusText = '';
            let statusClass = '';
            
            switch (status) {
                case 'non attribuer':
                    statusText = 'Non attribuée';
                    statusClass = 'non-attribuer';
                    break;
                case 'en cours':
                    statusText = 'En cours';
                    statusClass = 'en-cours';
                    break;
                case 'resolue':
                    statusText = 'Résolue';
                    statusClass = 'resolue';
                    break;
                default:
                    statusText = status;
                    statusClass = '';
            }
            
            statusValue.textContent = statusText;
            statusValue.className = 'status-value ' + statusClass;
        }
        
        // Fonction pour activer la saisie de message
        function enableChatInput() {
            chatInput.disabled = false;
            chatSendBtn.disabled = false;
            fileBtn.disabled = false;
            audioBtn.disabled = false;
            chatInput.placeholder = 'Tapez votre message...';
        }
        
        // Fonction pour désactiver la saisie de message
        function disableChatInput() {
            chatInput.disabled = true;
            chatSendBtn.disabled = true;
            fileBtn.disabled = true;
            audioBtn.disabled = true;
            chatInput.placeholder = 'Vous ne pouvez pas répondre à cette conversation';
        }
        
        // Fonction pour réinitialiser l'interface de chat
        function resetChatInterface() {
            currentReclamationId = null;
            currentAdminId = null;
            
            // Réinitialiser le statut
            statusValue.textContent = '-';
            statusValue.className = 'status-value';
            
            // Réinitialiser les informations de l'admin
            adminAvatar.src = '../image/admin.png';
            adminName.textContent = 'Support Technique';
            adminStatus.textContent = 'Sélectionnez une réclamation';
            
            // Vider la zone de messages
            chatMessages.innerHTML = '';
            chatPlaceholder.style.display = 'flex';
            
            // Désactiver la saisie de message
            disableChatInput();
        }
        
        // Fonction pour ajouter un message à la conversation
        function addMessageToChat(content, type, time, file = null, id = null) {
            const messageElement = document.createElement('div');
            messageElement.className = `message ${type}`;
            if (id) {
                messageElement.dataset.id = id;
            }
            
            const avatar = type === 'sent' ? '../<?php echo $user_data['image_url']; ?>' : adminAvatar.src;
            
            let messageHTML = `
                <img src="${avatar}" alt="${type === 'sent' ? 'You' : 'Admin'}" class="message-avatar">
                <div class="message-content">
                    <div class="message-bubble">
                        <div class="message-text">${formatMessageContent(content)}</div>
            `;
            
            // Ajouter le fichier si présent
            if (file) {
                const fileUrl = `../${file.url}`;
                
                // Ajouter le contenu en fonction du type de fichier
                if (file.type === 'image') {
                    messageHTML += `
                        <div class="message-file">
                            <img src="${fileUrl}" alt="Image" class="message-file-image" onclick="previewImage('${fileUrl}')">
                        </div>
                    `;
                } else if (file.type === 'audio') {
                    messageHTML += `
                        <div class="message-file">
                            <audio controls class="message-file-audio">
                                <source src="${fileUrl}" type="audio/mpeg">
                                Votre navigateur ne supporte pas la lecture audio.
                            </audio>
                        </div>
                    `;
                } else if (file.type === 'video') {
                    messageHTML += `
                        <div class="message-file">
                            <video controls class="message-file-video">
                                <source src="${fileUrl}" type="video/mp4">
                                Votre navigateur ne supporte pas la lecture vidéo.
                            </video>
                        </div>
                    `;
                } else {
                    // Document ou autre type de fichier
                    const fileName = file.url.split('/').pop();
                    const fileSize = 'Fichier';
                    
                    messageHTML += `
                        <div class="message-file-document">
                            <i class="fas fa-file-alt"></i>
                            <div class="message-file-document-info">
                                <div class="message-file-document-name">${fileName}</div>
                                <div class="message-file-document-size">${fileSize}</div>
                            </div>
                            <a href="${fileUrl}" target="_blank" class="message-file-document-download">
                                <i class="fas fa-download"></i>
                            </a>
                        </div>
                    `;
                }
            }
            
            messageHTML += `
                    </div>
                    <div class="message-time">${time}</div>
                </div>
            `;
            
            messageElement.innerHTML = messageHTML;
            
            chatMessages.appendChild(messageElement);
            scrollToBottom();
        }
        
        // Fonction pour prévisualiser une image
        function previewImage(url) {
            filePreviewImage.src = url;
            filePreviewModal.style.display = 'flex';
        }
        
        // Exposer la fonction pour qu'elle soit accessible depuis le HTML
        window.previewImage = previewImage;
        
        /* Modifier la fonction scrollToBottom pour s'assurer qu'elle fonctionne correctement */
        // Fonction pour faire défiler jusqu'au dernier message
        function scrollToBottom() {
            // Utiliser setTimeout pour s'assurer que le DOM est complètement mis à jour
            setTimeout(() => {
                chatMessages.scrollTop = chatMessages.scrollHeight;
            }, 100);
        }
        
        // Fonction pour grouper les messages par date
        function groupMessagesByDate(messages) {
            const groups = {};
            
            messages.forEach(message => {
                const date = message.date;
                
                if (!groups[date]) {
                    groups[date] = [];
                }
                
                groups[date].push(message);
            });
            
            return groups;
        }
        
        // Fonction pour formater le contenu d'un message
        function formatMessageContent(content) {
            // Remplacer les sauts de ligne par des balises <br>
            return content.replace(/\n/g, '<br>');
        }
        
        // Fonction pour formater une date
        function formatDate(dateStr) {
            const date = new Date(dateStr);
            return date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
        }
        
        // Fonction pour formater une heure
        function formatTime(timeStr) {
            if (!timeStr) return '';
            
            // Si c'est déjà au format HH:MM, retourner tel quel
            if (timeStr.length === 5) {
                return timeStr;
            }
            
            // Sinon, extraire les heures et minutes
            const timeParts = timeStr.split(':');
            return timeParts[0] + ':' + timeParts[1];
        }
        
        // Fonction pour formater un en-tête de date
        function formatDateHeader(dateStr) {
            const date = new Date(dateStr);
            const today = new Date();
            const yesterday = new Date(today);
            yesterday.setDate(yesterday.getDate() - 1);
            
            if (date.toDateString() === today.toDateString()) {
                return 'Aujourd\'hui';
            } else if (date.toDateString() === yesterday.toDateString()) {
                return 'Hier';
            } else {
                return date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
            }
        }
        
        // Fonction pour afficher le chargement
        function showLoading() {
            loadingSpinner.style.display = 'block';
        }
        
        // Fonction pour masquer le chargement
        function hideLoading() {
            loadingSpinner.style.display = 'none';
        }
        
        // Fonction pour afficher une notification
        function showNotification(message, type = 'success') {
            notification.textContent = message;
            notification.className = 'notification ' + type;
            notification.classList.add('show');
            
            setTimeout(() => {
                notification.classList.remove('show');
            }, 3000);
        }
    </script>
</body>
</html>
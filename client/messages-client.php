<?php
require_once __DIR__ . '/../database-config.php';
// Start session
session_start();

// Initialize session for testing purposes
$_SESSION['user_id'] = 3; // Client user ID
$_SESSION['role'] = 2;    // Client role

// Generate a session token for WebSocket authentication
if (!isset($_SESSION['ws_token'])) {
    $_SESSION['ws_token'] = md5(session_id() . time());
    
    // Database connection
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    // Store token in database for verification
    $ws_token = $_SESSION['ws_token'];
    $user_id = $_SESSION['user_id'];
    
    $token_stmt = $conn->prepare("UPDATE utilisateur SET session_token = ? WHERE id_utilisateur = ?");
    $token_stmt->bind_param("si", $ws_token, $user_id);
    $token_stmt->execute();
    $token_stmt->close();
}

// Check if user is logged in and is a client
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '2') {
    header('Location: login.php');
    exit();
}

// Database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get client info
$client_id = $_SESSION['user_id'];
$client_query = $conn->prepare("SELECT nom, prenom, image_url FROM utilisateur WHERE id_utilisateur = ?");
$client_query->bind_param("i", $client_id);
$client_query->execute();
$client_result = $client_query->get_result();
$client_data = $client_result->fetch_assoc();
$client_query->close();

// Get all reclamations for this client
$reclamations_query = "
    SELECT r.id_reclamation, r.objet, r.date, r.temps, r.satus, 
           a.id_utilisateur as admin_id, a.nom as admin_nom, a.prenom as admin_prenom, a.image_url as admin_image,
           (SELECT COUNT(*) FROM message WHERE id_reclamation = r.id_reclamation) as message_count,
           (SELECT MAX(m.date) FROM message m WHERE m.id_reclamation = r.id_reclamation) as last_message_date,
           (SELECT MAX(m.temps) FROM message m WHERE m.id_reclamation = r.id_reclamation AND m.date = (SELECT MAX(date) FROM message WHERE id_reclamation = r.id_reclamation)) as last_message_time,
           (SELECT COUNT(*) FROM message m WHERE m.id_reclamation = r.id_reclamation AND m.id_utilisateur = ?) as client_message_count
    FROM reclamation r
    LEFT JOIN utilisateur a ON r.id_admin = a.id_utilisateur
    WHERE r.id_utilisateur = ?
    ORDER BY last_message_date DESC, last_message_time DESC, r.date DESC, r.temps DESC
";

$reclamations_stmt = $conn->prepare($reclamations_query);
$reclamations_stmt->bind_param("ii", $client_id, $client_id);
$reclamations_stmt->execute();
$reclamations_result = $reclamations_stmt->get_result();

$reclamations = [];
while ($row = $reclamations_result->fetch_assoc()) {
    $reclamations[] = $row;
}
$reclamations_stmt->close();

// Get selected reclamation ID (if any)
$selected_reclamation = isset($_GET['id']) ? intval($_GET['id']) : (count($reclamations) > 0 ? $reclamations[0]['id_reclamation'] : null);

// Get messages for selected reclamation
$messages = [];
$admin_data = null;
$reclamation_data = null;

if ($selected_reclamation) {
    // Check if this reclamation belongs to this client
    $check_ownership = $conn->prepare("SELECT r.id_admin, r.id_utilisateur, r.objet, r.date, r.temps, r.satus FROM reclamation r WHERE r.id_reclamation = ? AND r.id_utilisateur = ?");
    $check_ownership->bind_param("ii", $selected_reclamation, $client_id);
    $check_ownership->execute();
    $ownership_result = $check_ownership->get_result();
    $reclamation_data = $ownership_result->fetch_assoc();
    $check_ownership->close();
    
    if ($reclamation_data) {
        // Get admin info for the selected reclamation (if assigned)
        if ($reclamation_data['id_admin']) {
            $admin_id = $reclamation_data['id_admin'];
            $admin_query = $conn->prepare("SELECT nom, prenom, image_url FROM utilisateur WHERE id_utilisateur = ?");
            $admin_query->bind_param("i", $admin_id);
            $admin_query->execute();
            $admin_result = $admin_query->get_result();
            $admin_data = $admin_result->fetch_assoc();
            $admin_query->close();
        }
        
        // Get messages - Order by date and time in ASCENDING order (oldest first)
        $messages_query = $conn->prepare("
            SELECT m.id_message, m.id_utilisateur, m.contenue, m.date, m.temps,
                   u.nom, u.prenom, u.image_url, u.role
            FROM message m
            JOIN utilisateur u ON m.id_utilisateur = u.id_utilisateur
            WHERE m.id_reclamation = ?
            ORDER BY m.date ASC, m.temps ASC
        ");
        $messages_query->bind_param("i", $selected_reclamation);
        $messages_query->execute();
        $messages_result = $messages_query->get_result();
        
        while ($row = $messages_result->fetch_assoc()) {
            $messages[] = $row;
        }
        $messages_query->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - Client</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css">
    <style>
        /* Reset and base styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background-color: #f5f7fb;
            color: #333;
            line-height: 1.6;
        }
        
        /* Layout */
        .main-wrapper {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        
        .header {
            background-color: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header-left {
            display: flex;
            align-items: center;
        }
        
        .logo {
            height: 40px;
            margin-right: 15px;
        }
        
        .logo img {
            height: 100%;
        }
        
        .logo-text {
            font-size: 18px;
            font-weight: 600;
            color: #2563eb;
        }
        
        .header-right {
            display: flex;
            align-items: center;
        }
        
        .user-menu {
            position: relative;
        }
        
        .user-button {
            display: flex;
            align-items: center;
            background: none;
            border: none;
            cursor: pointer;
            padding: 5px;
            border-radius: 5px;
            transition: background-color 0.2s;
        }
        
        .user-button:hover {
            background-color: #f1f5f9;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 10px;
        }
        
        .user-info {
            text-align: left;
            margin-right: 10px;
        }
        
        .user-name {
            font-weight: 600;
            font-size: 14px;
        }
        
        .user-role {
            font-size: 12px;
            color: #64748b;
        }
        
        .dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            background-color: #fff;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            border-radius: 5px;
            width: 200px;
            display: none;
            z-index: 10;
        }
        
        .dropdown-menu.active {
            display: block;
        }
        
        .dropdown-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: #333;
            text-decoration: none;
            transition: background-color 0.2s;
        }
        
        .dropdown-item:hover {
            background-color: #f1f5f9;
        }
        
        .dropdown-item i {
            margin-right: 10px;
            color: #64748b;
            width: 16px;
        }
        
        .content {
            flex: 1;
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
        }
        
        .footer {
            background-color: #fff;
            padding: 15px 20px;
            text-align: center;
            font-size: 14px;
            color: #64748b;
            border-top: 1px solid #e2e8f0;
        }
        
        /* Messages container */
        .messages-container {
            display: flex;
            background-color: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            height: calc(100vh - 160px);
            overflow: hidden;
        }
        
        /* Messages sidebar */
        .messages-sidebar {
            width: 320px;
            border-right: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            background-color: #f8fafc;
        }
        
        .messages-sidebar-header {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .messages-sidebar-title {
            font-weight: 600;
            font-size: 16px;
        }
        
        .messages-sidebar-actions {
            display: flex;
        }
        
        .chat-action-btn {
            background: none;
            border: none;
            color: #64748b;
            cursor: pointer;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s;
        }
        
        .chat-action-btn:hover {
            background-color: #e2e8f0;
            color: #2563eb;
        }
        
        .messages-search {
            padding: 10px 15px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .messages-search-input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 5px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
        }
        
        .messages-search-input:focus {
            border-color: #2563eb;
        }
        
        .messages-list {
            flex: 1;
            overflow-y: auto;
        }
        
        .message-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-bottom: 1px solid #e2e8f0;
            text-decoration: none;
            color: inherit;
            transition: background-color 0.2s;
            position: relative;
        }
        
        .message-item:hover {
            background-color: #f1f5f9;
        }
        
        .message-item.active {
            background-color: #e0f2fe;
        }
        
        .message-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 12px;
        }
        
        .message-info {
            flex: 1;
            min-width: 0;
        }
        
        .message-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 3px;
        }
        
        .message-name {
            font-weight: 600;
            font-size: 14px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .message-time {
            font-size: 12px;
            color: #64748b;
            white-space: nowrap;
        }
        
        .message-preview {
            font-size: 13px;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .needs-response {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            width: 10px;
            height: 10px;
            background-color: #ef4444;
            border-radius: 50%;
        }
        
        /* Chat area */
        .chat-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            position: relative;
        }
        
        .chat-header {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .chat-user-info {
            display: flex;
            align-items: center;
        }
        
        .chat-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 12px;
        }
        
        .chat-user-name {
            font-weight: 600;
            font-size: 16px;
        }
        
        .chat-user-status {
            font-size: 13px;
            color: #64748b;
        }
        
        .chat-actions {
            display: flex;
            align-items: center;
        }
        
        .new-reclamation-btn {
            background-color: #2563eb;
            color: white;
            border: none;
            border-radius: 5px;
            padding: 8px 15px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            transition: background-color 0.2s;
            margin-right: 10px;
        }
        
        .new-reclamation-btn i {
            margin-right: 8px;
        }
        
        .new-reclamation-btn:hover {
            background-color: #1d4ed8;
        }
        
        .reclamation-info {
            padding: 10px 15px;
            background-color: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .reclamation-title {
            font-weight: 600;
            font-size: 15px;
            margin-bottom: 3px;
        }
        
        .reclamation-date {
            font-size: 13px;
            color: #64748b;
        }
        
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 15px;
            display: flex;
            flex-direction: column;
        }
        
        .chat-message {
            max-width: 70%;
            margin-bottom: 15px;
            padding: 10px 15px;
            border-radius: 10px;
            position: relative;
        }
        
        .message-received {
            align-self: flex-start;
            background-color: #f1f5f9;
            border-bottom-left-radius: 0;
        }
        
        .message-sent {
            align-self: flex-end;
            background-color: #e0f2fe;
            border-bottom-right-radius: 0;
        }
        
        .message-content {
            font-size: 14px;
            word-break: break-word;
        }
        
        .message-meta {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            margin-top: 5px;
            font-size: 12px;
            color: #64748b;
        }
        
        .message-time-chat {
            margin-right: 5px;
        }
        
        .system-message {
            align-self: center;
            background-color: #f8fafc;
            color: #64748b;
            font-size: 12px;
            padding: 5px 10px;
            border-radius: 15px;
            margin: 10px 0;
        }
        
        .chat-input-area {
            padding: 15px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
        }
        
        .chat-input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
        }
        
        .chat-input:focus {
            border-color: #2563eb;
        }
        
        .chat-send-btn {
            background-color: #2563eb;
            color: white;
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            margin-left: 10px;
            transition: background-color 0.2s;
        }
        
        .chat-send-btn:hover {
            background-color: #1d4ed8;
        }
        
        .empty-chat {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: #64748b;
            padding: 20px;
            text-align: center;
        }
        
        .empty-chat-icon {
            font-size: 60px;
            color: #cbd5e1;
            margin-bottom: 20px;
        }
        
        .empty-chat-title {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .empty-chat-text {
            font-size: 14px;
            max-width: 400px;
        }
        
        .create-reclamation-btn {
            background-color: #2563eb;
            color: white;
            border: none;
            border-radius: 5px;
            padding: 10px 20px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            transition: background-color 0.2s;
            margin-top: 20px;
        }
        
        .create-reclamation-btn i {
            margin-right: 8px;
        }
        
        .create-reclamation-btn:hover {
            background-color: #1d4ed8;
        }
        
        /* Loading spinner */
        .loading-spinner {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(255, 255, 255, 0.8);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        
        .spinner {
            width: 40px;
            height: 40px;
            border: 4px solid rgba(37, 99, 235, 0.1);
            border-radius: 50%;
            border-top-color: #2563eb;
            animation: spin 1s linear infinite;
        }
        
        .loading-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(255, 255, 255, 0.8);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 10;
        }
        
        .chat-spinner {
            width: 30px;
            height: 30px;
            border: 3px solid rgba(37, 99, 235, 0.1);
            border-radius: 50%;
            border-top-color: #2563eb;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
        
        /* Responsive styles */
        @media (max-width: 768px) {
            .messages-container {
                flex-direction: column;
                height: calc(100vh - 140px);
            }
            
            .messages-sidebar {
                width: 100%;
                height: 200px;
                border-right: none;
                border-bottom: 1px solid #e2e8f0;
            }
            
            .chat-area {
                height: calc(100vh - 340px);
            }
        }
        
        /* WebSocket status indicator */
        .websocket-status {
            display: flex;
            align-items: center;
            padding: 5px 10px;
            font-size: 12px;
            border-radius: 15px;
            margin-right: 10px;
        }
        
        .websocket-status.connected {
            background-color: #dcfce7;
            color: #166534;
        }
        
        .websocket-status.disconnected {
            background-color: #fee2e2;
            color: #b91c1c;
        }
        
        .websocket-status.connecting {
            background-color: #fef3c7;
            color: #92400e;
        }
        
        .websocket-status i {
            margin-right: 5px;
        }
        
        /* New message animation */
        .new-message {
            animation: highlight 2s ease-in-out;
        }
        
        @keyframes highlight {
            0% { background-color: rgba(37, 99, 235, 0.2); }
            100% { background-color: inherit; }
        }
    </style>
</head>
<body>
    <!-- Loading Spinner -->
    <div class="loading-spinner" id="loading-spinner">
        <div class="spinner"></div>
    </div>

    <!-- Notification Sound -->
    <audio id="notification-sound" preload="auto">
        <source src="../sounds/notification.mp3" type="audio/mp3">
    </audio>

    <div class="main-wrapper">
        <!-- Header -->
        <header class="header">
            <div class="header-left">
                <div class="logo">
                    <img src="../image/logo.png" alt="Logo">
                </div>
                <div class="logo-text">Système de Réclamation</div>
            </div>
            <div class="header-right">
                <div class="websocket-status disconnected" id="ws-status">
                    <i class="fas fa-plug"></i>
                    <span>WebSocket déconnecté</span>
                </div>
                <div class="user-menu">
                    <button class="user-button" id="user-button">
                        <img src="../<?php echo $client_data['image_url'] ?>" alt="Profile" class="user-avatar">
                        <div class="user-info">
                            <div class="user-name"><?php echo $client_data['prenom'] . ' ' . $client_data['nom']; ?></div>
                            <div class="user-role">Client</div>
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
        <main class="content">
            <div class="messages-container">
                <!-- Messages Sidebar -->
                <div class="messages-sidebar">
                    <div class="messages-sidebar-header">
                        <div class="messages-sidebar-title">Mes réclamations</div>
                        <div class="messages-sidebar-actions">
                            <button class="chat-action-btn" id="refresh-list" title="Rafraîchir">
                                <i class="fas fa-sync-alt"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="messages-search">
                        <input type="text" class="messages-search-input" id="search-reclamation" placeholder="Rechercher une réclamation...">
                    </div>
                    
                    <div class="messages-list" id="reclamations-list">
                        <?php if (count($reclamations) > 0): ?>
                            <?php foreach ($reclamations as $reclamation): ?>
                                <a href="messages-client.php?id=<?php echo $reclamation['id_reclamation']; ?>" class="message-item <?php echo $reclamation['id_reclamation'] == $selected_reclamation ? 'active' : ''; ?>">
                                    <img src="../<?php echo $reclamation['admin_image'] ? $reclamation['admin_image'] : 'image/default-avatar.png'; ?>" alt="Avatar" class="message-avatar">
                                    <div class="message-info">
                                        <div class="message-header">
                                            <div class="message-name">
                                                <?php 
                                                if ($reclamation['admin_nom']) {
                                                    echo htmlspecialchars($reclamation['admin_prenom'] . ' ' . $reclamation['admin_nom']);
                                                } else {
                                                    echo "Non assigné";
                                                }
                                                ?>
                                            </div>
                                            <div class="message-time">
                                                <?php 
                                                if ($reclamation['last_message_date']) {
                                                    $date = new DateTime($reclamation['last_message_date'] . ' ' . $reclamation['last_message_time']);
                                                    echo $date->format('d/m/Y H:i');
                                                } else {
                                                    $date = new DateTime($reclamation['date'] . ' ' . $reclamation['temps']);
                                                    echo $date->format('d/m/Y H:i');
                                                }
                                                ?>
                                            </div>
                                        </div>
                                        <div class="message-preview">
                                            <?php echo htmlspecialchars(substr($reclamation['objet'], 0, 50) . (strlen($reclamation['objet']) > 50 ? '...' : '')); ?>
                                            <span style="color: <?php echo getStatusColor($reclamation['satus']); ?>">
                                                (<?php echo $reclamation['satus']; ?>)
                                            </span>
                                        </div>
                                    </div>
                                    <?php if ($reclamation['admin_id'] && $reclamation['client_message_count'] == 0): ?>
                                        <span class="needs-response" title="Nécessite une réponse"></span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state" style="padding: 20px; text-align: center;">
                                <div style="font-size: 40px; color: #ccc; margin-bottom: 10px;">
                                    <i class="fas fa-comments"></i>
                                </div>
                                <div style="font-weight: 600; margin-bottom: 5px;">Aucune réclamation</div>
                                <div style="color: #666; font-size: 14px;">Vous n'avez pas encore créé de réclamation.</div>
                                <button class="create-reclamation-btn" id="create-reclamation-btn">
                                    <i class="fas fa-plus"></i> Créer une réclamation
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Chat Area -->
                <div class="chat-area">
                    <?php if ($selected_reclamation && isset($reclamation_data)): ?>
                        <div class="chat-header">
                            <div class="chat-user-info">
                                <img src="../<?php echo $admin_data ? $admin_data['image_url'] : 'image/default-avatar.png'; ?>" alt="Avatar" class="chat-avatar">
                                <div>
                                    <div class="chat-user-name">
                                        <?php 
                                        if ($admin_data) {
                                            echo htmlspecialchars($admin_data['prenom'] . ' ' . $admin_data['nom']);
                                        } else {
                                            echo "En attente d'assignation";
                                        }
                                        ?>
                                    </div>
                                    <div class="chat-user-status">
                                        Réclamation #<?php echo $selected_reclamation; ?> - <?php echo $reclamation_data['satus']; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="chat-actions">
                                <button class="new-reclamation-btn" id="new-reclamation-btn">
                                    <i class="fas fa-plus"></i> Nouvelle réclamation
                                </button>
                                <button class="chat-action-btn" id="refresh-chat" title="Rafraîchir" onClick="window.location.reload();">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="reclamation-info">
                            <div class="reclamation-title">Objet: <?php echo htmlspecialchars($reclamation_data['objet']); ?></div>
                            <div class="reclamation-date">
                                Créée le <?php echo date('d/m/Y à H:i', strtotime($reclamation_data['date'] . ' ' . $reclamation_data['temps'])); ?>
                            </div>
                        </div>
                        
                        <div class="chat-messages" id="chat-messages">
                            <?php if (count($messages) > 0): ?>
                                <?php 
                                $prev_date = null;
                                foreach ($messages as $message): 
                                    $message_date = new DateTime($message['date']);
                                    $current_date = $message_date->format('Y-m-d');
                                    
                                    // Show date separator if it's a new day
                                    if ($prev_date !== $current_date):
                                ?>
                                    <div class="system-message">
                                        <?php 
                                        $today = new DateTime();
                                        $yesterday = new DateTime('yesterday');
                                        
                                        if ($current_date === $today->format('Y-m-d')) {
                                            echo "Aujourd'hui";
                                        } elseif ($current_date === $yesterday->format('Y-m-d')) {
                                            echo "Hier";
                                        } else {
                                            echo $message_date->format('d/m/Y');
                                        }
                                        ?>
                                    </div>
                                <?php 
                                    endif;
                                    $prev_date = $current_date;
                                ?>
                                
                                <div class="chat-message <?php echo $message['id_utilisateur'] == $client_id ? 'message-sent' : 'message-received'; ?>" data-id="<?php echo $message['id_message']; ?>">
                                    <div class="message-content"><?php echo nl2br(htmlspecialchars($message['contenue'])); ?></div>
                                    <div class="message-meta">
                                        <span class="message-time-chat"><?php echo date('H:i', strtotime($message['temps'])); ?></span>
                                        <?php if ($message['id_utilisateur'] == $client_id): ?>
                                            <i class="fas fa-check-double" style="color: #4fc3f7;"></i>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="system-message">
                                    Aucun message dans cette conversation.
                                </div>
                                <?php if ($reclamation_data['satus'] == 'en attente'): ?>
                                <div class="system-message">
                                    Votre réclamation est en attente d'assignation à un administrateur.
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        
                        <div class="chat-input-area" id="chat-input-container">
                            <input type="text" class="chat-input" id="message-input" placeholder="Tapez votre message..." <?php echo $reclamation_data['satus'] == 'résolu' ? 'disabled' : ''; ?>>
                            <button class="chat-send-btn" id="send-message" <?php echo $reclamation_data['satus'] == 'résolu' ? 'disabled' : ''; ?>>
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                        
                        <!-- Loading overlay for chat -->
                        <div class="loading-overlay" id="chat-loading">
                            <div class="chat-spinner"></div>
                        </div>
                    <?php else: ?>
                        <div class="empty-chat">
                            <div class="empty-chat-icon">
                                <i class="fas fa-comments"></i>
                            </div>
                            <div class="empty-chat-title">Aucune conversation sélectionnée</div>
                            <div class="empty-chat-text">
                                Sélectionnez une réclamation dans la liste pour afficher la conversation ou créez une nouvelle réclamation.
                            </div>
                            <button class="create-reclamation-btn" id="empty-create-btn">
                                <i class="fas fa-plus"></i> Créer une réclamation
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
        
        <!-- Footer -->
        <footer class="footer">
            <div>&copy; <?php echo date('Y'); ?> Système de Gestion des Réclamations. Tous droits réservés.</div>
        </footer>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
    <script>
        // Helper function for status colors
        <?php
        function getStatusColor($status) {
            switch ($status) {
                case 'en attente':
                    return '#f59e0b';
                case 'en cours':
                    return '#2563eb';
                case 'résolu':
                    return '#10b981';
                default:
                    return '#64748b';
            }
        }
        ?>
        
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle user dropdown
            const userButton = document.getElementById('user-button');
            const userDropdown = document.getElementById('user-dropdown');
            
            userButton.addEventListener('click', () => {
                userDropdown.classList.toggle('active');
            });
            
            // Close dropdown when clicking outside
            document.addEventListener('click', (e) => {
                if (!userButton.contains(e.target) && !userDropdown.contains(e.target)) {
                    userDropdown.classList.remove('active');
                }
            });
            
            // Chat functionality
            const chatMessages = document.getElementById('chat-messages');
            const messageInput = document.getElementById('message-input');
            const sendButton = document.getElementById('send-message');
            const refreshButton = document.getElementById('refresh-chat');
            const refreshListButton = document.getElementById('refresh-list');
            const searchInput = document.getElementById('search-reclamation');
            const notificationSound = document.getElementById('notification-sound');
            const newReclamationBtn = document.getElementById('new-reclamation-btn');
            const createReclamationBtn = document.getElementById('create-reclamation-btn');
            const emptyCreateBtn = document.getElementById('empty-create-btn');
            const wsStatus = document.getElementById('ws-status');
            
            // Variables for WebSocket
            let ws;
            let wsConnected = false;
            let reconnectAttempts = 0;
            let reconnectInterval = null;
            
            // Variables for chat
            let lastMessageId = <?php echo count($messages) > 0 ? $messages[count($messages) - 1]['id_message'] : 0; ?>;
            let isUserActive = false;
            let refreshTimer = null;
            let newMessagesCount = 0;
            
            // Scroll to bottom of chat
            if (chatMessages) {
                chatMessages.scrollTop = chatMessages.scrollHeight;
            }
            
            // Track user activity
            function trackUserActivity() {
                isUserActive = true;
                clearTimeout(refreshTimer);
                
                // Reset user activity after 1 minute of inactivity
                refreshTimer = setTimeout(() => {
                    isUserActive = false;
                }, 60000);
            }
            
            // Add event listeners to track user activity
            ['mousemove', 'keydown', 'click', 'scroll', 'touchstart'].forEach(event => {
                document.addEventListener(event, trackUserActivity);
            });
            
            // Initialize activity tracking
            trackUserActivity();
            
            // Initialize WebSocket connection
            function initWebSocket() {
                // Update status to connecting
                wsStatus.className = 'websocket-status connecting';
                wsStatus.innerHTML = '<i class="fas fa-sync fa-spin"></i><span>Connexion en cours...</span>';
                
                // Create WebSocket connection
                ws = new WebSocket('ws://localhost:8080');
                
                ws.onopen = function() {
                    console.log('WebSocket connected');
                    wsConnected = true;
                    reconnectAttempts = 0;
                    
                    // Update status indicator
                    wsStatus.className = 'websocket-status connected';
                    wsStatus.innerHTML = '<i class="fas fa-plug"></i><span>WebSocket connecté</span>';
                    
                    // Send authentication message
                    const authMessage = {
                        type: 'auth',
                        token: '<?php echo $_SESSION['ws_token']; ?>',
                        user_id: <?php echo $_SESSION['user_id']; ?>,
                        role: <?php echo $_SESSION['role']; ?>
                    };
                    ws.send(JSON.stringify(authMessage));
                    
                    // Subscribe to reclamation channels if we have a selected reclamation
                    const reclamationId = <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?>;
                    if (reclamationId) {
                        const subscribeMessage = {
                            type: 'subscribe',
                            channel: `reclamation_${reclamationId}`
                        };
                        ws.send(JSON.stringify(subscribeMessage));
                    }
                };
                
                ws.onmessage = function(event) {
                    console.log('Message from server:', event.data);
                    
                    try {
                        const data = JSON.parse(event.data);
                        
                        // Handle different message types
                        switch (data.type) {
                            case 'message':
                                // Handle new message
                                if (data.reclamation_id == <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?>) {
                                    // Add message to chat
                                    appendNewMessages([data.message]);
                                    
                                    // Update last message ID
                                    lastMessageId = data.message.id_message;
                                    
                                    // Play notification sound if message is from admin
                                    if (data.message.id_utilisateur != <?php echo $client_id; ?>) {
                                        if (notificationSound) {
                                            notificationSound.play().catch(e => console.log('Could not play notification sound'));
                                        }
                                    }
                                }
                                break;
                                
                            case 'status_update':
                                // Handle reclamation status update
                                if (data.reclamation_id == <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?>) {
                                    // Show notification
                                    Swal.fire({
                                        icon: 'info',
                                        title: 'Statut mis à jour',
                                        text: `Le statut de la réclamation a été changé à "${data.status}"`,
                                        timer: 3000,
                                        showConfirmButton: false
                                    }).then(() => {
                                        // Reload page to reflect changes
                                        window.location.reload();
                                    });
                                }
                                break;
                                
                            case 'admin_assigned':
                                // Handle admin assignment
                                if (data.reclamation_id == <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?>) {
                                    // Show notification
                                    Swal.fire({
                                        icon: 'info',
                                        title: 'Administrateur assigné',
                                        text: `Un administrateur a été assigné à votre réclamation`,
                                        timer: 3000,
                                        showConfirmButton: false
                                    }).then(() => {
                                        // Reload page to reflect changes
                                        window.location.reload();
                                    });
                                }
                                break;
                        }
                    } catch (error) {
                        console.error('Error parsing WebSocket message:', error);
                    }
                };
                
                ws.onclose = function() {
                    console.log('WebSocket disconnected');
                    wsConnected = false;
                    
                    // Update status indicator
                    wsStatus.className = 'websocket-status disconnected';
                    wsStatus.innerHTML = '<i class="fas fa-plug"></i><span>WebSocket déconnecté</span>';
                    
                    // Attempt to reconnect
                    if (reconnectAttempts < 5) {
                        reconnectAttempts++;
                        console.log(`Attempting to reconnect (${reconnectAttempts}/5)...`);
                        
                        // Clear any existing reconnect interval
                        if (reconnectInterval) {
                            clearTimeout(reconnectInterval);
                        }
                        
                        // Set reconnect interval with exponential backoff
                        const delay = Math.min(1000 * Math.pow(2, reconnectAttempts), 30000);
                        reconnectInterval = setTimeout(initWebSocket, delay);
                    } else {
                        console.log('Max reconnect attempts reached');
                        
                        // Show error message
                        Swal.fire({
                            icon: 'error',
                            title: 'Erreur de connexion',
                            text: 'Impossible de se connecter au serveur WebSocket. Les mises à jour en temps réel ne sont pas disponibles.',
                            confirmButtonText: 'Réessayer',
                        }).then((result) => {
                            if (result.isConfirmed) {
                                reconnectAttempts = 0;
                                initWebSocket();
                            }
                        });
                    }
                };
                
                ws.onerror = function(error) {
                    console.error('WebSocket error:', error);
                };
            }
            
            // Initialize WebSocket connection
            initWebSocket();
            
            // Send message on Enter key
            if (messageInput) {
                messageInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter' && !e.shiftKey) {
                        e.preventDefault();
                        sendMessage();
                    }
                });
            }
            
            // Send message on button click
            if (sendButton) {
                sendButton.addEventListener('click', sendMessage);
            }
            
            function sendMessage() {
                const message = messageInput.value.trim();
                if (!message) return;
                
                const reclamationId = <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?>;
                if (!reclamationId) return;
                
                // Show loading
                document.getElementById('chat-loading').style.display = 'flex';
                messageInput.disabled = true;
                sendButton.disabled = true;
                
                // Send message via AJAX
                fetch('ajax/message_actions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=send&id_reclamation=${reclamationId}&message=${encodeURIComponent(message)}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        messageInput.value = '';
                        
                        // If WebSocket is connected, the message will be pushed by the server
                        // Otherwise, add it manually
                        if (!wsConnected) {
                            appendNewMessages([data.message]);
                            lastMessageId = data.message.id_message;
                        }
                    } else {
                        throw new Error(data.message || 'Erreur lors de l\'envoi du message');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    Swal.fire({
                        icon: 'error',
                        title: 'Erreur',
                        text: error.message || 'Une erreur est survenue lors de l\'envoi du message.'
                    });
                })
                .finally(() => {
                    // Hide loading
                    document.getElementById('chat-loading').style.display = 'none';
                    messageInput.disabled = false;
                    sendButton.disabled = false;
                    messageInput.focus();
                });
            }
            
            // Refresh chat
            if (refreshButton) {
                refreshButton.addEventListener('click', function() {
                    refreshChat();
                });
            }
            
            function refreshChat() {
                const reclamationId = <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?>;
                if (!reclamationId) return;
                
                // Show loading
                document.getElementById('chat-loading').style.display = 'flex';
                
                // Get messages in ascending order (oldest first)
                fetch(`ajax/message_actions.php?action=get&id_reclamation=${reclamationId}&order=asc`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update chat messages
                        updateChatMessages(data.messages, true);
                        
                        // Store last message ID for incremental updates
                        if (data.messages.length > 0) {
                            lastMessageId = data.messages[data.messages.length - 1].id_message;
                        }
                        
                        // Reset new messages counter
                        newMessagesCount = 0;
                        document.title = "Messages - Client";
                    } else {
                        console.error('Error refreshing chat:', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                })
                .finally(() => {
                    // Hide loading
                    document.getElementById('chat-loading').style.display = 'none';
                });
            }
            
            // Check for new messages without full refresh (fallback if WebSocket is not available)
            function checkNewMessages() {
                const reclamationId = <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?>;
                if (!reclamationId || isUserActive || wsConnected) return;
                
                fetch(`ajax/message_actions.php?action=get_new&id_reclamation=${reclamationId}&last_id=${lastMessageId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.messages.length > 0) {
                        appendNewMessages(data.messages);
                        lastMessageId = data.messages[data.messages.length - 1].id_message;
                        
                        // Update new messages counter
                        newMessagesCount += data.messages.length;
                        if (newMessagesCount > 0) {
                            document.title = `(${newMessagesCount}) Messages - Client`;
                            
                            // Play notification sound only for received messages
                            if (data.messages.some(m => m.id_utilisateur != <?php echo $client_id; ?>)) {
                                if (notificationSound) {
                                    notificationSound.play().catch(e => console.log('Could not play notification sound'));
                                }
                            }
                        }
                    }
                })
                .catch(error => {
                    console.error('Error checking new messages:', error);
                })
                .finally(() => {
                    // Schedule next check in 10 seconds
                    setTimeout(checkNewMessages, 10000);
                });
            }
            
            // Update chat messages
            function updateChatMessages(messages, scrollToBottom = false) {
                if (!chatMessages) return;
                
                // Clear current messages
                chatMessages.innerHTML = '';
                
                if (messages.length === 0) {
                    // Show empty state
                    const emptyMessage = document.createElement('div');
                    emptyMessage.className = 'system-message';
                    emptyMessage.textContent = 'Aucun message dans cette conversation.';
                    chatMessages.appendChild(emptyMessage);
                    
                    // Show waiting message if reclamation is pending
                    const reclamationStatus = '<?php echo $reclamation_data ? $reclamation_data['satus'] : ''; ?>';
                    if (reclamationStatus === 'en attente') {
                        const waitingMessage = document.createElement('div');
                        waitingMessage.className = 'system-message';
                        waitingMessage.textContent = 'Votre réclamation est en attente d\'assignation à un administrateur.';
                        chatMessages.appendChild(waitingMessage);
                    }
                    
                    return;
                }
                
                // Group messages by date
                let prevDate = null;
                const clientId = <?php echo $client_id; ?>;
                
                messages.forEach(message => {
                    const messageDate = new Date(message.date);
                    const currentDate = messageDate.toISOString().split('T')[0];
                    
                    // Show date separator if it's a new day
                    if (prevDate !== currentDate) {
                        const dateSeparator = document.createElement('div');
                        dateSeparator.className = 'system-message';
                        
                        const today = new Date();
                        const yesterday = new Date(today);
                        yesterday.setDate(yesterday.getDate() - 1);
                        
                        if (currentDate === today.toISOString().split('T')[0]) {
                            dateSeparator.textContent = "Aujourd'hui";
                        } else if (currentDate === yesterday.toISOString().split('T')[0]) {
                            dateSeparator.textContent = "Hier";
                        } else {
                            dateSeparator.textContent = new Date(message.date).toLocaleDateString('fr-FR');
                        }
                        
                        chatMessages.appendChild(dateSeparator);
                        prevDate = currentDate;
                    }
                    
                    // Create message element
                    const messageElement = document.createElement('div');
                    messageElement.className = `chat-message ${message.id_utilisateur == clientId ? 'message-sent' : 'message-received'}`;
                    messageElement.setAttribute('data-id', message.id_message);
                    
                    const messageContent = document.createElement('div');
                    messageContent.className = 'message-content';
                    messageContent.innerHTML = message.contenue.replace(/\n/g, '<br>');
                    
                    const messageMeta = document.createElement('div');
                    messageMeta.className = 'message-meta';
                    
                    const messageTime = document.createElement('span');
                    messageTime.className = 'message-time-chat';
                    messageTime.textContent = new Date(`2000-01-01T${message.temps}`).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
                    
                    messageMeta.appendChild(messageTime);
                    
                    // Add check mark for client messages
                    if (message.id_utilisateur == clientId) {
                        const checkIcon = document.createElement('i');
                        checkIcon.className = 'fas fa-check-double';
                        checkIcon.style.color = '#4fc3f7';
                        messageMeta.appendChild(checkIcon);
                    }
                    
                    messageElement.appendChild(messageContent);
                    messageElement.appendChild(messageMeta);
                    
                    chatMessages.appendChild(messageElement);
                });
                
                // Scroll to bottom if requested
                if (scrollToBottom) {
                    chatMessages.scrollTop = chatMessages.scrollHeight;
                }
                
                // Store last message ID for incremental updates
                if (messages.length > 0) {
                    lastMessageId = messages[messages.length - 1].id_message;
                }
            }
            
            // Append new messages
            function appendNewMessages(messages) {
                if (!chatMessages || messages.length === 0) return;
                
                // Check if we're near the bottom of the chat
                const isNearBottom = chatMessages.scrollHeight - chatMessages.scrollTop - chatMessages.clientHeight < 100;
                
                const clientId = <?php echo $client_id; ?>;
                
                messages.forEach(message => {
                    // Check if message already exists
                    if (document.querySelector(`.chat-message[data-id="${message.id_message}"]`)) {
                        return;
                    }
                    
                    // Check if we need to add a date separator
                    const messageDate = new Date(message.date);
                    const currentDate = messageDate.toISOString().split('T')[0];
                    const lastDateSeparator = Array.from(chatMessages.querySelectorAll('.system-message')).pop();
                    
                    let needsDateSeparator = true;
                    
                    if (lastDateSeparator) {
                        const today = new Date();
                        const yesterday = new Date(today);
                        yesterday.setDate(yesterday.getDate() - 1);
                        
                        if (
                            (currentDate === today.toISOString().split('T')[0] && lastDateSeparator.textContent === "Aujourd'hui") ||
                            (currentDate === yesterday.toISOString().split('T')[0] && lastDateSeparator.textContent === "Hier") ||
                            (lastDateSeparator.textContent === new Date(message.date).toLocaleDateString('fr-FR'))
                        ) {
                            needsDateSeparator = false;
                        }
                    }
                    
                    if (needsDateSeparator) {
                        const dateSeparator = document.createElement('div');
                        dateSeparator.className = 'system-message';
                        
                        const today = new Date();
                        const yesterday = new Date(today);
                        yesterday.setDate(yesterday.getDate() - 1);
                        
                        if (currentDate === today.toISOString().split('T')[0]) {
                            dateSeparator.textContent = "Aujourd'hui";
                        } else if (currentDate === yesterday.toISOString().split('T')[0]) {
                            dateSeparator.textContent = "Hier";
                        } else {
                            dateSeparator.textContent = new Date(message.date).toLocaleDateString('fr-FR');
                        }
                        
                        chatMessages.appendChild(dateSeparator);
                    }
                    
                    // Create message element
                    const messageElement = document.createElement('div');
                    messageElement.className = `chat-message ${message.id_utilisateur == clientId ? 'message-sent' : 'message-received'} new-message`;
                    messageElement.setAttribute('data-id', message.id_message);
                    
                    const messageContent = document.createElement('div');
                    messageContent.className = 'message-content';
                    messageContent.innerHTML = message.contenue.replace(/\n/g, '<br>');
                    
                    const messageMeta = document.createElement('div');
                    messageMeta.className = 'message-meta';
                    
                    const messageTime = document.createElement('span');
                    messageTime.className = 'message-time-chat';
                    messageTime.textContent = new Date(`2000-01-01T${message.temps}`).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
                    
                    messageMeta.appendChild(messageTime);
                    
                    if (message.id_utilisateur == clientId) {
                        const checkIcon = document.createElement('i');
                        checkIcon.className = 'fas fa-check-double';
                        checkIcon.style.color = '#4fc3f7';
                        messageMeta.appendChild(checkIcon);
                    }
                    
                    messageElement.appendChild(messageContent);
                    messageElement.appendChild(messageMeta);
                    
                    chatMessages.appendChild(messageElement);
                });
                
                // Scroll to bottom if we were near the bottom or if it's a new message from admin
                if (isNearBottom || messages.some(m => m.id_utilisateur != clientId)) {
                    setTimeout(() => {
                        chatMessages.scrollTop = chatMessages.scrollHeight;
                    }, 100);
                }
            }
            
            // Refresh reclamations list
            if (refreshListButton) {
                refreshListButton.addEventListener('click', function() {
                    // Show loading
                    document.getElementById('loading-spinner').style.display = 'flex';
                    
                    // Fetch updated list via AJAX
                    fetch('ajax/reclamation_actions.php?action=get_client_list')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Update reclamations list
                            updateReclamationsList(data.reclamations);
                        } else {
                            console.error('Error refreshing list:', data.message);
                            // Fallback to page reload if AJAX fails
                            window.location.reload();
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        // Fallback to page reload if AJAX fails
                        window.location.reload();
                    })
                    .finally(() => {
                        // Hide loading
                        document.getElementById('loading-spinner').style.display = 'none';
                    });
                });
            }
            
            // Update reclamations list
            function updateReclamationsList(reclamations) {
                const reclamationsList = document.getElementById('reclamations-list');
                if (!reclamationsList) return;
                
                // Clear current list
                reclamationsList.innerHTML = '';
                
                if (reclamations.length === 0) {
                    // Show empty state
                    reclamationsList.innerHTML = `
                        <div class="empty-state" style="padding: 20px; text-align: center;">
                            <div style="font-size: 40px; color: #ccc; margin-bottom: 10px;">
                                <i class="fas fa-comments"></i>
                            </div>
                            <div style="font-weight: 600; margin-bottom: 5px;">Aucune réclamation</div>
                            <div style="color: #666; font-size: 14px;">Vous n'avez pas encore créé de réclamation.</div>
                            <button class="create-reclamation-btn" id="create-reclamation-btn">
                                <i class="fas fa-plus"></i> Créer une réclamation
                            </button>
                        </div>
                    `;
                    
                    // Add event listener to the new button
                    const newCreateBtn = document.getElementById('create-reclamation-btn');
                    if (newCreateBtn) {
                        newCreateBtn.addEventListener('click', createNewReclamation);
                    }
                    
                    return;
                }
                
                // Add reclamations to list
                reclamations.forEach(reclamation => {
                    const reclamationItem = document.createElement('a');
                    reclamationItem.href = `messages-client.php?id=${reclamation.id_reclamation}`;
                    reclamationItem.className = `message-item ${reclamation.id_reclamation == <?php echo $selected_reclamation ? $selected_reclamation : 'null'; ?> ? 'active' : ''}`;
                    
                    let dateDisplay;
                    if (reclamation.last_message_date) {
                        const date = new Date(reclamation.last_message_date + ' ' + reclamation.last_message_time);
                        dateDisplay = date.toLocaleDateString('fr-FR') + ' ' + date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
                    } else {
                        const date = new Date(reclamation.date + ' ' + reclamation.temps);
                        dateDisplay = date.toLocaleDateString('fr-FR') + ' ' + date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
                    }
                    
                    const statusColor = getStatusColor(reclamation.satus);
                    
                    reclamationItem.innerHTML = `
                        <img src="../${reclamation.admin_image ? reclamation.admin_image : 'image/default-avatar.png'}" alt="Avatar" class="message-avatar">
                        <div class="message-info">
                            <div class="message-header">
                                <div class="message-name">
                                    ${reclamation.admin_nom ? reclamation.admin_prenom + ' ' + reclamation.admin_nom : 'Non assigné'}
                                </div>
                                <div class="message-time">${dateDisplay}</div>
                            </div>
                            <div class="message-preview">
                                ${reclamation.objet.substring(0, 50)}${reclamation.objet.length > 50 ? '...' : ''}
                                <span style="color: ${statusColor}">
                                    (${reclamation.satus})
                                </span>
                            </div>
                        </div>
                        ${reclamation.admin_id && reclamation.client_message_count == 0 ? '<span class="needs-response" title="Nécessite une réponse"></span>' : ''}
                    `;
                    
                    reclamationsList.appendChild(reclamationItem);
                });
            }
            
            // Search functionality
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const searchTerm = this.value.toLowerCase();
                    const reclamationItems = document.querySelectorAll('.message-item');
                    
                    reclamationItems.forEach(item => {
                        const name = item.querySelector('.message-name').textContent.toLowerCase();
                        const preview = item.querySelector('.message-preview').textContent.toLowerCase();
                        
                        if (name.includes(searchTerm) || preview.includes(searchTerm)) {
                            item.style.display = 'flex';
                        } else {
                            item.style.display = 'none';
                        }
                    });
                });
            }
            
            // Create new reclamation
            function createNewReclamation() {
                Swal.fire({
                    title: 'Nouvelle réclamation',
                    html: `
                        <div style="text-align: left;">
                            <div style="margin-bottom: 15px;">
                                <label for="reclamation-objet" style="display: block; margin-bottom: 5px; font-weight: 500;">Objet de la réclamation</label>
                                <input id="reclamation-objet" class="swal2-input" placeholder="Entrez l'objet de votre réclamation" style="width: 100%;">
                            </div>
                            <div>
                                <label for="reclamation-message" style="display: block; margin-bottom: 5px; font-weight: 500;">Message</label>
                                <textarea id="reclamation-message" class="swal2-textarea" placeholder="Décrivez votre problème en détail" style="width: 100%; height: 150px;"></textarea>
                            </div>
                        </div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: 'Envoyer',
                    cancelButtonText: 'Annuler',
                    focusConfirm: false,
                    preConfirm: () => {
                        const objet = document.getElementById('reclamation-objet').value;
                        const message = document.getElementById('reclamation-message').value;
                        
                        if (!objet.trim()) {
                            Swal.showValidationMessage('Veuillez entrer un objet pour votre réclamation');
                            return false;
                        }
                        
                        if (!message.trim()) {
                            Swal.showValidationMessage('Veuillez entrer un message pour votre réclamation');
                            return false;
                        }
                        
                        return { objet, message };
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Show loading
                        document.getElementById('loading-spinner').style.display = 'flex';
                        
                        // Send request to create reclamation
                        fetch('ajax/reclamation_actions.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=create&objet=${encodeURIComponent(result.value.objet)}&message=${encodeURIComponent(result.value.message)}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            // Hide loading
                            document.getElementById('loading-spinner').style.display = 'none';
                            
                            if (data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Réclamation créée',
                                    text: 'Votre réclamation a été créée avec succès.',
                                    timer: 2000,
                                    showConfirmButton: false
                                }).then(() => {
                                    // Redirect to the new reclamation
                                    window.location.href = `messages-client.php?id=${data.reclamation_id}`;
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Erreur',
                                    text: data.message || 'Une erreur est survenue lors de la création de la réclamation.'
                                });
                            }
                        })
                        .catch(error => {
                            // Hide loading
                            document.getElementById('loading-spinner').style.display = 'none';
                            
                            console.error('Error:', error);
                            Swal.fire({
                                icon: 'error',
                                title: 'Erreur',
                                text: 'Une erreur est survenue lors de la création de la réclamation.'
                            });
                        });
                    }
                });
            }
            
            // Add event listeners for new reclamation buttons
            if (newReclamationBtn) {
                newReclamationBtn.addEventListener('click', createNewReclamation);
            }
            
            if (createReclamationBtn) {
                createReclamationBtn.addEventListener('click', createNewReclamation);
            }
            
            if (emptyCreateBtn) {
                emptyCreateBtn.addEventListener('click', createNewReclamation);
            }
            
            // Start checking for new messages (fallback if WebSocket is not available)
            setTimeout(checkNewMessages, 10000);
        });
        
        // Helper function to get status color
        function getStatusColor(status) {
            switch (status) {
                case 'en attente':
                    return '#f59e0b';
                case 'en cours':
                    return '#2563eb';
                case 'résolu':
                    return '#10b981';
                default:
                    return '#64748b';
            }
        }
    </script>
</body>
</html>
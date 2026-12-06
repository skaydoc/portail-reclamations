<?php
require_once __DIR__ . '/../database-config.php';
// Démarrer la session
session_start();

// Vérifier si l'utilisateur est connecté et est un administrateur
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '1') {
    header('Location: ../login.php');
    exit();
}

// Récupérer les informations de l'administrateur
$admin_id = $_SESSION['user_id'];

// Connexion à la base de données
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Récupérer les informations de l'administrateur
$admin_query = $conn->prepare("SELECT nom, prenom, email, image_url FROM utilisateur WHERE id_utilisateur = ?");
$admin_query->bind_param("i", $admin_id);
$admin_query->execute();
$admin_result = $admin_query->get_result();
$admin_data = $admin_result->fetch_assoc();

// Récupérer les réclamations assignées à cet administrateur
$reclamations_query = $conn->prepare("
    SELECT r.*, u.nom, u.prenom, u.image_url, 
    (SELECT COUNT(*) FROM message WHERE id_reclamation = r.id_reclamation) as message_count,
    (SELECT MAX(date) FROM message WHERE id_reclamation = r.id_reclamation) as last_message_date,
    (SELECT MAX(temps) FROM message WHERE id_reclamation = r.id_reclamation) as last_message_time
    FROM reclamation r 
    JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
    WHERE r.id_admin = ? 
    ORDER BY last_message_date DESC, last_message_time DESC
");
$reclamations_query->bind_param("i", $admin_id);
$reclamations_query->execute();
$reclamations_result = $reclamations_query->get_result();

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

// Fermer la connexion
$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="../css/messages.css">
    <link rel="stylesheet" href="../css/websocket-styles.css">
    <style>
        /* Style pour l'affichage de la durée des médias */
        .media-duration {
            display: inline-flex;
            align-items: center;
            background-color: rgba(0, 0, 0, 0.6);
            color: white;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 12px;
            position: absolute;
            bottom: 8px;
            right: 8px;
            z-index: 2;
        }

        .media-duration i {
            margin-right: 4px;
            font-size: 10px;
        }

        /* Ajuster la position relative pour les conteneurs de médias */
        .message-file {
            position: relative;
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
            <img src="../image/robot.png" alt="Aperçu de l'image" class="file-preview-image" id="file-preview-image">
        </div>
    </div>

    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <a href="#" class="sidebar-logo">
                <i class="fas fa-headset"></i>
                <span>SRM System</span>
            </a>
        </div>
        <ul class="sidebar-menu">
            <li>
                <a href="index.php">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Tableau de bord</span>
                </a>
            </li>
            <li>
                <a href="reclamations.php">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Réclamations</span>
                </a>
            </li>
            <li>
                <a href="clients.php">
                    <i class="fas fa-users"></i>
                    <span>Clients</span>
                </a>
            </li>
            <li>
                <a href="messages.php" class="active">
                    <i class="fas fa-comments"></i>
                    <span>Messages</span>
                </a>
            </li>
            <li>
                <a href="rapports.php">
                    <i class="fas fa-chart-bar"></i>
                    <span>Rapports</span>
                </a>
            </li>
            <li>
                <a href="profil.php">
                    <i class="fas fa-user-circle"></i>
                    <span>Profil</span>
                </a>
            </li>
            <li>
                <a href="../admin/logout.php">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Déconnexion</span>
                </a>
            </li>
        </ul>
    </aside>
    
    <!-- Dark overlay for mobile -->
    <div class="overlay"></div>
    
    <div class="main-wrapper">
        <!-- Header -->
        <header class="header">
            <div class="header-left">
                <button class="menu-toggle" id="menu-toggle">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="logo">
                    <img src="../image/logo.png" alt="Logo SRM">
                </div>
                <div class="logo-text">Système de Réclamation</div>
            </div>
            <div class="header-right">
                <div class="user-menu">
                    <button class="user-button" id="user-button">
                        <img src="../<?php echo $admin_data['image_url']; ?>" alt="Photo de profil" class="user-avatar">
                        <div class="user-info">
                            <div class="user-name"><?php echo $admin_data['prenom'] . ' ' . $admin_data['nom']; ?></div>
                            <div class="user-role">Administrateur</div>
                        </div>
                        <i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="dropdown-menu" id="user-dropdown">
                        <a href="profil.php" class="dropdown-item">
                            <i class="fas fa-user"></i>
                            <span>Mon profil</span>
                        </a>
                        <a href="../logout.php" class="dropdown-item">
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
                        <div class="messages-sidebar-title">Conversations</div>
                    </div>

                    <div class="filter-container">
                        <select class="filter-select" id="status-filter">
                            <option value="all">Tous les statuts</option>
                            <option value="en cours">En cours</option>
                            <option value="resolue">Résolue</option>
                            <option value="non attribuer">Non attribuée</option>
                        </select>
                    </div>
                    
                    <div class="messages-list" id="reclamations-list">
                        <!-- Les réclamations assignées à l'administrateur -->
                        <?php if ($reclamations_result->num_rows > 0): ?>
                            <?php while ($reclamation = $reclamations_result->fetch_assoc()): ?>
                                <a href="#" class="message-item" data-id="<?php echo $reclamation['id_reclamation']; ?>" data-user-id="<?php echo $reclamation['id_utilisateur']; ?>" data-status="<?php echo $reclamation['satus']; ?>">
                                    <img src="../<?php echo $reclamation['image_url']; ?>" alt="Avatar de <?php echo $reclamation['prenom'] . ' ' . $reclamation['nom']; ?>" class="message-avatar">
                                    <div class="message-info">
                                        <div class="message-header">
                                            <div class="message-name"><?php echo $reclamation['prenom'] . ' ' . $reclamation['nom']; ?></div>
                                            <div class="message-time">
                                                <?php 
                                                    if (!empty($reclamation['last_message_date'])) {
                                                        echo date('d/m/Y', strtotime($reclamation['last_message_date'])) . ' ' . 
                                                             date('H:i', strtotime($reclamation['last_message_time']));
                                                    } else {
                                                        echo date('d/m/Y', strtotime($reclamation['date'])) . ' ' . 
                                                             date('H:i', strtotime($reclamation['temps']));
                                                    }
                                                ?>
                                            </div>
                                        </div>
                                        <div class="message-preview"><?php echo substr($reclamation['objet'], 0, 50) . (strlen($reclamation['objet']) > 50 ? '...' : ''); ?></div>
                                    </div>
                                    <span class="status-indicator <?php echo str_replace(' ', '-', $reclamation['satus']); ?>" title="<?php echo ucfirst($reclamation['satus']); ?>"></span>
                                </a>
                            <?php endwhile; ?>
                        <?php endif; ?>
                        
                        <!-- Les réclamations non attribuées -->
                        <?php if ($unassigned_result->num_rows > 0): ?>
                            <div class="messages-category">Réclamations non attribuées</div>
                            <?php while ($reclamation = $unassigned_result->fetch_assoc()): ?>
                                <a href="#" class="message-item unassigned" data-id="<?php echo $reclamation['id_reclamation']; ?>" data-user-id="<?php echo $reclamation['id_utilisateur']; ?>" data-status="<?php echo $reclamation['satus']; ?>">
                                <img src="<?php echo !empty($reclamation['image_url']) ? '../' . $reclamation['image_url'] : '../image_utilisateur/profil.png'; ?>" alt="Avatar de <?php echo $reclamation['prenom'] . ' ' . $reclamation['nom']; ?>" class="message-avatar">
                                    <div class="message-info">
                                        <div class="message-header">
                                            <div class="message-name"><?php echo $reclamation['prenom'] . ' ' . $reclamation['nom']; ?></div>
                                            <div class="message-time">
                                                <?php echo date('d/m/Y', strtotime($reclamation['date'])) . ' ' . 
                                                       date('H:i', strtotime($reclamation['temps'])); ?>
                                            </div>
                                        </div>
                                        <div class="message-preview"><?php echo substr($reclamation['objet'], 0, 50) . (strlen($reclamation['objet']) > 50 ? '...' : ''); ?></div>
                                    </div>
                                    <span class="status-indicator non-attribuer" title="Non attribuée"></span>
                                </a>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Chat Area -->
                <div class="chat-area">
                    <!-- Chat Placeholder (affiché quand aucune conversation n'est sélectionnée) -->
                    <div class="empty-chat" id="chat-placeholder">
                        <div class="empty-chat-icon">
                            <i class="fas fa-comments"></i>
                        </div>
                        <div class="empty-chat-title">Aucune conversation sélectionnée</div>
                        <div class="empty-chat-text">
                            Sélectionnez une conversation dans la liste pour commencer à discuter
                        </div>
                    </div>
                    
                    <!-- Chat Content (affiché quand une conversation est sélectionnée) -->
                    <div id="chat-content" style="display: none; flex-direction: column; height: 100%;">
                        <div class="chat-header">
                            <div class="chat-user-info">
                                <img src="../image/robot.png" alt="Avatar du client" class="chat-avatar" id="chat-avatar">
                                <div>
                                    <div class="chat-user-name" id="chat-user-name"></div>
                                    <div class="chat-user-status" id="chat-user-status"></div>
                                </div>
                            </div>
                            <div class="chat-actions">
                                <button class="resolve-btn" id="resolve-btn">
                                    <i class="fas fa-check-circle"></i> Marquer comme résolue
                                </button>
                                <button class="chat-action-btn" id="refresh-chat-btn" title="Rafraîchir">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="reclamation-info">
                            <div class="reclamation-title" id="reclamation-title"></div>
                            <div class="reclamation-date" id="reclamation-date"></div>
                        </div>
                        
                        <div class="chat-messages" id="chat-messages"></div>
                        
                        <div class="chat-input-area" id="chat-input-container">
                            <div class="chat-actions">
                                <button class="chat-action-btn" id="file-btn" title="Joindre un fichier">
                                    <i class="fas fa-paperclip"></i>
                                </button>
                                <input type="file" id="file-input" class="file-input" accept="image/*,audio/*,video/*,.pdf,.doc,.docx,.xls,.xlsx,.txt">
                                
                                <button class="chat-action-btn" id="audio-btn" title="Enregistrer un audio">
                                    <i class="fas fa-microphone"></i>
                                </button>
                            </div>
                            
                            <input type="text" class="chat-input" id="chat-input" placeholder="Tapez votre message...">
                            
                            <button class="chat-send-btn" id="chat-send-btn">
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
            
            <!-- Template pour le message de bienvenue -->
            <div class="welcome-message-template" id="welcome-message-template" style="display: none;">
                <div class="welcome-message-form">
                    <h3>Initialiser la conversation</h3>
                    <textarea class="welcome-message-textarea" id="welcome-message-textarea">Bonjour,

Votre réclamation (référence #RECLAMATION_ID) est maintenant en cours de traitement.

Je suis ADMIN_NAME, et je prends en charge votre demande. Notre équipe technique va analyser votre situation et nous vous contacterons dans les plus brefs délais.

Cordialement,
ADMIN_NAME
Service Client</textarea>
                    <div class="welcome-message-actions">
                        <button class="welcome-message-button cancel" id="welcome-message-cancel">Annuler</button>
                        <button class="welcome-message-button" id="welcome-message-send">Envoyer</button>
                    </div>
                </div>
            </div>
        </main>
        
        <!-- Footer -->
        <footer class="footeer">
            <div class="footer-left">
                &copy; <?php echo date('Y'); ?> Système de Gestion des Réclamations. Tous droits réservés.
            </div>
        </footer>
    </div>
    
    <script>
        // Variables globales
        let currentReclamationId = null;
        let currentUserId = null;
        let adminId = <?php echo $admin_id; ?>;
        let adminName = "<?php echo $admin_data['prenom'] . ' ' . $admin_data['nom']; ?>";
        let socket = null;
        let isConnected = false;
        let currentFile = null;
        let mediaRecorder = null;
        let audioChunks = [];
        let recordingTimer = null;
        let recordingDuration = 0;
        let reconnectAttempts = 0;
        const MAX_RECONNECT_ATTEMPTS = 5;
        
        // Éléments DOM
        const loadingSpinner = document.getElementById('loading-spinner');
        const notification = document.getElementById('notification');
        const reclamationsList = document.getElementById('reclamations-list');
        const chatPlaceholder = document.getElementById('chat-placeholder');
        const chatContent = document.getElementById('chat-content');
        const chatAvatar = document.getElementById('chat-avatar');
        const chatUserName = document.getElementById('chat-user-name');
        const chatUserStatus = document.getElementById('chat-user-status');
        const reclamationTitle = document.getElementById('reclamation-title');
        const reclamationDate = document.getElementById('reclamation-date');
        const chatMessages = document.getElementById('chat-messages');
        const chatInput = document.getElementById('chat-input');
        const chatSendBtn = document.getElementById('chat-send-btn');
        const resolveBtn = document.getElementById('resolve-btn');
        const refreshChatBtn = document.getElementById('refresh-chat-btn');
        const statusFilter = document.getElementById('status-filter');
        const welcomeMessageTemplate = document.getElementById('welcome-message-template');
        const welcomeMessageTextarea = document.getElementById('welcome-message-textarea');
        const welcomeMessageSend = document.getElementById('welcome-message-send');
        const welcomeMessageCancel = document.getElementById('welcome-message-cancel');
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
            console.log('DOM chargé, initialisation...');
            
            // Connexion WebSocket
            connectWebSocket();
            
            // Événements UI
            initUIEvents();
            
            // Événements WebSocket
            initWebSocketEvents();
            
            // Événements pour les fichiers et l'audio
            initFileAndAudioEvents();
            
            // Événements pour la prévisualisation des fichiers
            initFilePreviewEvents();
            
            // Événements pour le message de bienvenue
            initWelcomeMessageEvents();
            
            // Ajouter un événement pour le filtre par statut
            statusFilter.addEventListener('change', filterReclamations);
            
            // Initialiser les durées des médias
            initMediaDurations();
            
            // Configurer l'observateur pour les nouveaux médias
            setupMediaDurationObserver();
        });
        
        // Fonction pour se connecter au serveur WebSocket
        function connectWebSocket() {
            showLoading();
            console.log('Tentative de connexion WebSocket...');
            
            // Vérifier si le nombre maximum de tentatives a été atteint
            if (reconnectAttempts >= MAX_RECONNECT_ATTEMPTS) {
                showNotification('Impossible de se connecter au serveur après plusieurs tentatives. Veuillez rafraîchir la page.', 'error');
                hideLoading();
                return;
            }
            
            // Incrémenter le compteur de tentatives
            reconnectAttempts++;
            
            // Créer une nouvelle connexion WebSocket
            // Utiliser une URL relative pour que ça fonctionne en production
            const wsProtocol = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
            const wsHost = window.location.hostname;
            const wsPort = 8080; // Port du serveur WebSocket
            
            try {
                socket = new WebSocket(`${wsProtocol}//${wsHost}:${wsPort}`);
                
                // Événement d'ouverture de connexion
                socket.onopen = function() {
                    console.log('Connexion WebSocket établie');
                    isConnected = true;
                    reconnectAttempts = 0; // Réinitialiser le compteur en cas de succès
                    
                    // Enregistrer l'administrateur
                    registerAdmin();
                    
                    hideLoading();
                    showNotification('Connexion établie avec le serveur', 'success');
                };
                
                // Événement de réception de message
                socket.onmessage = function(event) {
                    try {
                        const message = JSON.parse(event.data);
                        console.log('Message WebSocket reçu:', message);
                        handleWebSocketMessage(message);
                    } catch (error) {
                        console.error('Erreur lors du traitement du message WebSocket:', error);
                    }
                };
                
                // Événement de fermeture de connexion
                socket.onclose = function(event) {
                    console.log('Connexion WebSocket fermée. Code:', event.code, 'Raison:', event.reason);
                    isConnected = false;
                    
                    // Tenter de se reconnecter après un délai
                    setTimeout(connectWebSocket, 5000);
                    
                    showNotification('Connexion perdue avec le serveur. Tentative de reconnexion...', 'error');
                };
                
                // Événement d'erreur
                socket.onerror = function(error) {
                    console.error('Erreur WebSocket:', error);
                    isConnected = false;
                    showNotification('Erreur de connexion au serveur', 'error');
                    hideLoading();
                    
                    // Tenter de se reconnecter après un délai si ce n'est pas déjà en cours
                    if (reconnectAttempts < MAX_RECONNECT_ATTEMPTS) {
                        setTimeout(connectWebSocket, 5000);
                    }
                };
            } catch (error) {
                console.error('Erreur lors de la création de la connexion WebSocket:', error);
                showNotification('Erreur de connexion au serveur', 'error');
                hideLoading();
                
                // Tenter de se reconnecter après un délai
                setTimeout(connectWebSocket, 5000);
            }
        }
        
        // Fonction pour enregistrer l'administrateur auprès du serveur WebSocket
        function registerAdmin() {
            if (!isConnected) {
                console.log('Impossible d\'enregistrer l\'administrateur: non connecté');
                return;
            }
            
            const message = {
                type: 'register',
                userId: adminId,
                role: 1 // 1 = admin
            };
            
            try {
                socket.send(JSON.stringify(message));
                console.log('Demande d\'enregistrement envoyée:', message);
            } catch (error) {
                console.error('Erreur lors de l\'envoi du message d\'enregistrement:', error);
            }
        }
        
        // Fonction pour initialiser les événements UI
        function initUIEvents() {
            console.log('Initialisation des événements UI');
            
            // Toggle sidebar
            const menuToggle = document.getElementById('menu-toggle');
            const sidebar = document.querySelector('.sidebar');
            const overlay = document.querySelector('.overlay');
            
            if (menuToggle) {
                menuToggle.addEventListener('click', function() {
                    sidebar.classList.toggle('expanded');
                    overlay.classList.toggle('active');
                });
            }
            
            // Close sidebar when clicking on overlay (mobile)
            if (overlay) {
                overlay.addEventListener('click', function() {
                    sidebar.classList.remove('expanded');
                    overlay.classList.remove('active');
                });
            }
            
            // Toggle user dropdown
            const userButton = document.getElementById('user-button');
            const userDropdown = document.getElementById('user-dropdown');
            
            if (userButton && userDropdown) {
                userButton.addEventListener('click', function() {
                    userDropdown.classList.toggle('active');
                });
                
                // Close dropdown when clicking outside
                document.addEventListener('click', function(e) {
                    if (userButton && !userButton.contains(e.target) && !userDropdown.contains(e.target)) {
                        userDropdown.classList.remove('active');
                    }
                });
            }
            
            // CORRECTION: Cliquer sur une réclamation - Utiliser une délégation d'événement correcte
            reclamationsList.addEventListener('click', function(e) {
                const messageItem = e.target.closest('.message-item');
                if (!messageItem) return;
                
                e.preventDefault();
                
                // Récupérer les données de la réclamation
                const reclamationId = messageItem.dataset.id;
                const userId = messageItem.dataset.userId;
                const status = messageItem.dataset.status;
                
                console.log('Réclamation sélectionnée:', reclamationId, 'User ID:', userId, 'Status:', status);
                
                // Marquer l'élément comme actif
                document.querySelectorAll('.message-item').forEach(item => {
                    item.classList.remove('active');
                });
                messageItem.classList.add('active');
                
                // Charger la conversation
                loadConversation(reclamationId, userId, status);
            });
            
            // Envoyer un message
            chatSendBtn.addEventListener('click', sendMessage);
            chatInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    sendMessage();
                }
            });
            
            // Marquer comme résolue
            resolveBtn.addEventListener('click', markAsResolved);
            
            // Rafraîchir la conversation
            refreshChatBtn.addEventListener('click', function() {
                if (currentReclamationId) {
                    loadConversation(currentReclamationId, currentUserId);
                }
            });
        }
        
        // Fonction pour initialiser les événements de fichiers et d'audio
        function initFileAndAudioEvents() {
            console.log('Initialisation des événements de fichiers et d\'audio');
            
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
            console.log('Initialisation des événements de prévisualisation des fichiers');
            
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
        
        // Fonction pour initialiser les événements du message de bienvenue
        function initWelcomeMessageEvents() {
            console.log('Initialisation des événements du message de bienvenue');
            
            // Envoyer le message de bienvenue
            welcomeMessageSend.addEventListener('click', sendWelcomeMessage);
            
            // Annuler le message de bienvenue
            welcomeMessageCancel.addEventListener('click', hideWelcomeMessage);
        }
        
        // Fonction pour initialiser les événements WebSocket
        function initWebSocketEvents() {
            console.log('Initialisation des événements WebSocket');
            // Les événements sont gérés dans la fonction handleWebSocketMessage
        }
        
        // Fonction pour gérer les messages WebSocket
        function handleWebSocketMessage(message) {
            console.log('Message WebSocket reçu:', message);
            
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
                    
                    // Rafraîchir la liste des réclamations
                    refreshReclamationsList();
                    break;
                    
                case 'message_sent':
                    // Confirmation que le message a été envoyé
                    console.log('Message envoyé avec succès');
                    break;
                    
                case 'init_chat_confirm':
                    // Confirmation que le chat a été initialisé
                    console.log('Chat initialisé avec succès');
                    hideWelcomeMessage();
                    
                    // Rafraîchir la liste des réclamations
                    refreshReclamationsList();
                    
                    // Recharger la conversation
                    if (currentReclamationId) {
                        loadConversation(currentReclamationId, currentUserId);
                    }
                    break;
                    
                case 'mark_resolved_confirm':
                    // Confirmation que la réclamation a été marquée comme résolue
                    console.log('Réclamation marquée comme résolue avec succès');
                    
                    // Rafraîchir la liste des réclamations
                    refreshReclamationsList();
                    
                    // Recharger la conversation
                    if (currentReclamationId) {
                        loadConversation(currentReclamationId, currentUserId);
                    }
                    break;
                    
                default:
                    console.log('Type de message non géré:', message.type);
                    break;
            }
        }
        
        // Fonction pour charger une conversation
        function loadConversation(reclamationId, userId, status) {
            showLoading();
            console.log('Chargement de la conversation:', reclamationId, 'User ID:', userId, 'Status:', status);
            
            // Mettre à jour les variables globales
            currentReclamationId = reclamationId;
            currentUserId = userId;
            
            // Afficher la zone de chat
            chatPlaceholder.style.display = 'none';
            chatContent.style.display = 'flex';
            
            // Récupérer les détails de la réclamation et les messages
            fetch(`../api/get_reclamation.php?id=${reclamationId}`)
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Erreur réseau: ' + response.status);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Données récupérées:', data); // Débogage
                    
                    // Mettre à jour les informations de la réclamation
                    chatAvatar.src = '../' + data.user.image_url; // CORRECTION: Ajout du préfixe '../'
                    chatUserName.textContent = data.user.prenom + ' ' + data.user.nom;
                    chatUserStatus.textContent = 'Réclamation #' + data.reclamation.id_reclamation + ' - ' + getStatusText(data.reclamation.satus);
                    reclamationTitle.textContent = 'Objet: ' + data.reclamation.objet;
                    reclamationDate.textContent = 'Créée le ' + formatDate(data.reclamation.date) + ' à ' + formatTime(data.reclamation.temps);
                    
                    // Vider la zone de messages
                    chatMessages.innerHTML = '';
                    
                    // Ajouter les messages
                    if (data.messages && data.messages.length > 0) {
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
                                const isAdmin = message.id_utilisateur == adminId;
                                
                                // Vérifier si le message contient un fichier
                                if (message.file) {
                                    if (message.file) {
                                        addMessageToChat(
                                            message.file.name || '',
                                            isAdmin ? 'sent' : 'received',
                                            formatTime(message.temps),
                                            message.file,
                                            message.id_message
                                        );
                                    } else {
                                        addMessageToChat(
                                            message.contenue,
                                            isAdmin ? 'sent' : 'received',
                                            formatTime(message.temps),
                                            null,
                                            message.id_message
                                        );
                                    }
                                } else {
                                    addMessageToChat(
                                        message.contenue,
                                        isAdmin ? 'sent' : 'received',
                                        formatTime(message.temps),
                                        null,
                                        message.id_message
                                    );
                                }
                            });
                        }
                    } else {
                        // Aucun message, proposer d'initialiser la conversation
                        if (status === 'non attribuer') {
                            showWelcomeMessage(reclamationId);
                        } else {
                            const noMessagesElement = document.createElement('div');
                            noMessagesElement.className = 'system-message';
                            noMessagesElement.textContent = 'Aucun message dans cette conversation';
                            chatMessages.appendChild(noMessagesElement);
                        }
                    }
                    
                    // Faire défiler jusqu'au dernier message
                    scrollToBottom();
                    
                    // Gérer le bouton de résolution
                    if (data.reclamation.satus === 'resolue') {
                        resolveBtn.style.display = 'none';
                        fileBtn.disabled = true;
                        audioBtn.disabled = true;
                        chatInput.disabled = true;
                        chatSendBtn.disabled = true;
                        chatInput.placeholder = 'Cette réclamation est résolue';
                    } else {
                        resolveBtn.style.display = 'inline-block';
                        fileBtn.disabled = false;
                        audioBtn.disabled = false;
                        chatInput.disabled = false;
                        chatSendBtn.disabled = false;
                        chatInput.placeholder = 'Tapez votre message...';
                    }
                    
                    // Initialiser les durées des médias après le chargement de la conversation
                    initMediaDurations();
                    
                    hideLoading();
                })
                .catch(error => {
                    console.error('Erreur lors du chargement de la conversation:', error);
                    showNotification('Erreur lors du chargement de la conversation: ' + error.message, 'error');
                    hideLoading();
                });
        }
        
        // Fonction pour envoyer un message
        function sendMessage() {
            const content = chatInput.value.trim();
            
            if ((!content && !currentFile) || !currentReclamationId || !currentUserId || !isConnected) {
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
                fromId: adminId,
                toId: currentUserId,
                reclamationId: currentReclamationId,
                content: content
            };
            
            try {
                socket.send(JSON.stringify(message));
                console.log('Message envoyé:', message);
            } catch (error) {
                console.error('Erreur lors de l\'envoi du message:', error);
                showNotification('Erreur lors de l\'envoi du message', 'error');
            }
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
                    try {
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
                                fromId: adminId,
                                toId: currentUserId,
                                reclamationId: currentReclamationId,
                                content: content,
                                fileId: fileInfo.id
                            };
                            
                            socket.send(JSON.stringify(message));
                        } else {
                            showNotification('Erreur lors de l\'upload du fichier: ' + response.message, 'error');
                        }
                    } catch (error) {
                        console.error('Erreur lors du traitement de la réponse:', error);
                        showNotification('Erreur lors du traitement de la réponse', 'error');
                    }
                } else {
                    showNotification('Erreur lors de l\'upload du fichier: ' + xhr.status, 'error');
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
                chatSendBtn.disabled = false;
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
        
        // Fonction pour marquer une réclamation comme résolue
        function markAsResolved() {
            if (!currentReclamationId || !currentUserId || !isConnected) {
                return;
            }
            
            // Demander confirmation
            if (!confirm('Êtes-vous sûr de vouloir marquer cette réclamation comme résolue ?')) {
                return;
            }
            
            // Envoyer la demande via WebSocket
            const message = {
                type: 'mark_resolved',
                adminId: adminId,
                userId: currentUserId,
                reclamationId: currentReclamationId
            };
            
            try {
                socket.send(JSON.stringify(message));
                console.log('Demande de résolution envoyée:', message);
                
                // Ajouter un message système
                const systemMessage = document.createElement('div');
                systemMessage.className = 'system-message';
                systemMessage.textContent = 'Réclamation marquée comme résolue';
                chatMessages.appendChild(systemMessage);
                
                // Faire défiler jusqu'au dernier message
                scrollToBottom();
                
                // Masquer le bouton de résolution
                resolveBtn.style.display = 'none';
                
                // Désactiver la saisie de message
                fileBtn.disabled = true;
                audioBtn.disabled = true;
                chatInput.disabled = true;
                chatSendBtn.disabled = true;
                chatInput.placeholder = 'Cette réclamation est résolue';
            } catch (error) {
                console.error('Erreur lors de l\'envoi de la demande de résolution:', error);
                showNotification('Erreur lors de la résolution de la réclamation', 'error');
            }
        }
        
        // Fonction pour rafraîchir la liste des réclamations
        function refreshReclamationsList() {
            console.log('Rafraîchissement de la liste des réclamations');
            
            fetch('../api/get_admin_reclamations.php')
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Erreur réseau: ' + response.status);
                    }
                    return response.json();
                })
                .then(data => {
                    console.log('Données récupérées:', data);
                    
                    // Sauvegarder l'ID de la réclamation active
                    const activeReclamationId = document.querySelector('.message-item.active')?.dataset.id;
                    
                    // Mettre à jour la liste des réclamations
                    let html = '';
                    
                    // Réclamations assignées
                    if (data.assigned && data.assigned.length > 0) {
                        data.assigned.forEach(reclamation => {
                            html += `
                                <a href="#" class="message-item ${activeReclamationId == reclamation.id_reclamation ? 'active' : ''}" 
                                   data-id="${reclamation.id_reclamation}" 
                                   data-user-id="${reclamation.id_utilisateur}" 
                                   data-status="${reclamation.satus}">
                                    <img src="../${reclamation.image_url}" alt="Avatar de ${reclamation.prenom} ${reclamation.nom}" class="message-avatar">
                                    <div class="message-info">
                                        <div class="message-header">
                                            <div class="message-name">${reclamation.prenom} ${reclamation.nom}</div>
                                            <div class="message-time">${formatDate(reclamation.last_message_date || reclamation.date)} ${formatTime(reclamation.last_message_time || reclamation.temps)}</div>
                                        </div>
                                        <div class="message-preview">${reclamation.objet.substring(0, 50)}${reclamation.objet.length > 50 ? '...' : ''}</div>
                                    </div>
                                    <span class="status-indicator ${reclamation.satus.replace(' ', '-')}" title="${getStatusText(reclamation.satus)}"></span>
                                </a>
                            `;
                        });
                    }
                    
                    // Réclamations non attribuées
                    if (data.unassigned && data.unassigned.length > 0) {
                        html += '<div class="messages-category">Réclamations non attribuées</div>';
                        
                        data.unassigned.forEach(reclamation => {
                            const imageUrl = reclamation.image_url ? `../${reclamation.image_url}` : '../image_utilisateur/profil.png';
                            
                            html += `
                                <a href="#" class="message-item unassigned ${activeReclamationId == reclamation.id_reclamation ? 'active' : ''}" 
                                   data-id="${reclamation.id_reclamation}" 
                                   data-user-id="${reclamation.id_utilisateur}" 
                                   data-status="${reclamation.satus}">
                                    <img src="${imageUrl}" alt="Avatar de ${reclamation.prenom} ${reclamation.nom}" class="message-avatar">
                                    <div class="message-info">
                                        <div class="message-header">
                                            <div class="message-name">${reclamation.prenom} ${reclamation.nom}</div>
                                            <div class="message-time">${formatDate(reclamation.date)} ${formatTime(reclamation.temps)}</div>
                                        </div>
                                        <div class="message-preview">${reclamation.objet.substring(0, 50)}${reclamation.objet.length > 50 ? '...' : ''}</div>
                                    </div>
                                    <span class="status-indicator non-attribuer" title="Non attribuée"></span>
                                </a>
                            `;
                        });
                    }
                    
                    // Mettre à jour le contenu
                    reclamationsList.innerHTML = html;
                    
                    // Appliquer les filtres
                    filterReclamations();
                })
                .catch(error => {
                    console.error('Erreur lors du rafraîchissement de la liste des réclamations:', error);
                    showNotification('Erreur lors du rafraîchissement de la liste', 'error');
                });
        }
        
        // Fonction pour filtrer les réclamations
        function filterReclamations() {
            const statusValue = statusFilter.value;
            console.log('Filtrage des réclamations par statut:', statusValue);
            
            document.querySelectorAll('.message-item').forEach(item => {
                const status = item.dataset.status;
                
                // Filtrer par statut
                const matchesStatus = statusValue === 'all' || status === statusValue;
                
                // Afficher ou masquer l'élément
                item.style.display = matchesStatus ? 'flex' : 'none';
            });
            
            // Vérifier si des catégories sont vides
            document.querySelectorAll('.messages-category').forEach(category => {
                const nextCategory = category.nextElementSibling;
                if (nextCategory && nextCategory.classList.contains('messages-category')) {
                    category.style.display = 'none';
                    return;
                }
                
                let hasVisibleItems = false;
                let next = category.nextElementSibling;
                
                while (next && !next.classList.contains('messages-category')) {
                    if (next.style.display !== 'none' && next.classList.contains('message-item')) {
                        hasVisibleItems = true;
                        break;
                    }
                    next = next.nextElementSibling;
                }
                
                category.style.display = hasVisibleItems ? 'block' : 'none';
            });
        }
        
        // Fonction pour afficher le message de bienvenue
        function showWelcomeMessage(reclamationId) {
            // Préparer le message de bienvenue
            let welcomeMessage = welcomeMessageTextarea.value;
            welcomeMessage = welcomeMessage.replace('RECLAMATION_ID', reclamationId);
            welcomeMessage = welcomeMessage.replace(/ADMIN_NAME/g, adminName);
            
            welcomeMessageTextarea.value = welcomeMessage;
            
            // Afficher la modal
            welcomeMessageTemplate.style.display = 'flex';
        }
        
        // Fonction pour masquer le message de bienvenue
        function hideWelcomeMessage() {
            welcomeMessageTemplate.style.display = 'none';
        }
        
        // Fonction pour envoyer le message de bienvenue
        function sendWelcomeMessage() {
            if (!currentReclamationId || !currentUserId || !isConnected) {
                return;
            }
            
            const content = welcomeMessageTextarea.value.trim();
            
            if (!content) {
                return;
            }
            
            // Envoyer le message via WebSocket
            const message = {
                type: 'init_chat',
                adminId: adminId,
                userId: currentUserId,
                reclamationId: currentReclamationId,
                content: content
            };
            
            try {
                socket.send(JSON.stringify(message));
                console.log('Message de bienvenue envoyé:', message);
                
                // Ajouter le message à la conversation
                addMessageToChat(content, 'sent', formatTime(new Date().toTimeString().split(' ')[0]));
                
                // Masquer la modal
                hideWelcomeMessage();
                
                // Faire défiler jusqu'au dernier message
                scrollToBottom();
            } catch (error) {
                console.error('Erreur lors de l\'envoi du message de bienvenue:', error);
                showNotification('Erreur lors de l\'envoi du message de bienvenue', 'error');
            }
        }
        
        // Fonction pour faire défiler jusqu'au dernier message
        function scrollToBottom() {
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
            // Vérifier si le contenu est défini
            if (!content) return '';
            
            // Remplacer les sauts de ligne par des balises <br>
            return content.replace(/\n/g, '<br>');
        }
        
        // Fonction pour formater une date
        function formatDate(dateStr) {
            if (!dateStr) return '';
            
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
        
        // Fonction pour obtenir le texte du statut
        function getStatusText(status) {
            switch (status) {
                case 'non attribuer':
                    return 'Non attribuée';
                case 'en cours':
                    return 'En cours';
                case 'resolue':
                    return 'Résolue';
                default:
                    return status;
            }
        }
        
        // Fonction pour afficher le chargement
        function showLoading() {
            loadingSpinner.style.display = 'flex';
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
        
        // Fonction pour ajouter un message à la conversation
        function addMessageToChat(content, type, time, file = null, id = null) {
            const messageElement = document.createElement('div');
            messageElement.className = `message ${type}`;
            if (id) {
                messageElement.dataset.id = id;
            }
            
            const avatar = type === 'sent' ? '../<?php echo $admin_data['image_url']; ?>' : chatAvatar.src;
            
            let messageHTML = `
                <img src="${avatar}" alt="${type === 'sent' ? 'Vous' : 'Utilisateur'}" class="message-avatar">
                <div class="message-content">
                    <div class="message-bubble">
                        <div class="message-text">${formatMessageContent(content)}</div>
            `;
            
            // Ajouter le fichier si présent
            if (file) {
                const fileUrl = `../${file.url}`;
                const mediaId = `media-${Date.now()}-${Math.floor(Math.random() * 1000)}`;
                
                // Ajouter le contenu en fonction du type de fichier
                if (file.type === 'image') {
                    messageHTML += `
                        <div class="message-file">
                            <img src="${fileUrl}" alt="Image envoyée" class="message-file-image" 
                                 onclick="previewImage('${fileUrl}')" 
                                 onerror="this.onerror=null; this.src='../image/robot.png';">
                        </div>
                    `;
                } else if (file.type === 'audio') {
                    messageHTML += `
                        <div class="message-file" id="${mediaId}">
                            <audio controls class="message-file-audio">
                                <source src="${fileUrl}" type="audio/mpeg">
                                Votre navigateur ne supporte pas la lecture audio.
                            </audio>
                        </div>
                    `;
                    // Appeler la fonction pour calculer la durée après l'ajout du message
                    setTimeout(() => addDurationToMedia(document.querySelector(`#${mediaId} audio`), document.getElementById(mediaId)), 100);
                } else if (file.type === 'video') {
                    messageHTML += `
                        <div class="message-file" id="${mediaId}">
                            <video controls class="message-file-video">
                                <source src="${fileUrl}" type="video/mp4">
                                <source src="${fileUrl}" type="video/webm">
                                <source src="${fileUrl}" type="video/ogg">
                                Votre navigateur ne supporte pas la lecture vidéo.
                            </video>
                            <a href="${fileUrl}" target="_blank" class="video-fallback-link">
                                <i class="fas fa-external-link-alt"></i> Ouvrir la vidéo
                            </a>
                        </div>
                    `;
                    // Appeler la fonction pour calculer la durée après l'ajout du message
                    setTimeout(() => addDurationToMedia(document.querySelector(`#${mediaId} video`), document.getElementById(mediaId)), 100);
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
            // Vérifier si l'URL est valide
            if (!url) {
                console.error("URL d'image invalide");
                return;
            }
            
            // Mettre à jour la source de l'image
            filePreviewImage.src = url;
            
            // Afficher la modal
            filePreviewModal.style.display = 'flex';
        }
        
        // S'assurer que la fonction est accessible globalement
        if (typeof window !== 'undefined') {
            window.previewImage = previewImage;
        }
        
        // Fonction pour formater la durée en MM:SS ou HH:MM:SS
        function formatDuration(seconds) {
            seconds = Math.round(seconds);
            
            const hours = Math.floor(seconds / 3600);
            const minutes = Math.floor((seconds % 3600) / 60);
            const remainingSeconds = seconds % 60;
            
            if (hours > 0) {
                return `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${remainingSeconds.toString().padStart(2, '0')}`;
            } else {
                return `${minutes.toString().padStart(2, '0')}:${remainingSeconds.toString().padStart(2, '0')}`;
            }
        }
        
        // Fonction pour ajouter la durée à un élément audio ou vidéo
        function addDurationToMedia(mediaElement, containerElement) {
            // Vérifier si les éléments existent
            if (!mediaElement || !containerElement) {
                console.error("Éléments média non trouvés");
                return;
            }
            
            // Vérifier si la durée est déjà affichée
            if (containerElement.querySelector('.media-duration')) {
                return;
            }
            
            // Créer un élément pour afficher la durée
            const durationElement = document.createElement('div');
            durationElement.className = 'media-duration';
            
            // Ajouter un texte de chargement
            durationElement.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Chargement...';
            containerElement.appendChild(durationElement);
            
            // Événement déclenché lorsque les métadonnées sont chargées
            mediaElement.addEventListener('loadedmetadata', function() {
                // Récupérer la durée en secondes
                const durationSeconds = mediaElement.duration;
                
                // Mettre à jour l'élément avec la durée formatée
                durationElement.innerHTML = `<i class="fas fa-clock"></i> ${formatDuration(durationSeconds)}`;
            });
            
            // Gérer les erreurs
            mediaElement.addEventListener('error', function() {
                durationElement.innerHTML = '<i class="fas fa-exclamation-circle"></i> Durée inconnue';
            });
        }
        
        // Fonction pour initialiser les durées des médias dans le chat
        function initMediaDurations() {
            // Rechercher tous les éléments audio
            document.querySelectorAll('.message-file-audio').forEach(function(audioElement) {
                const container = audioElement.closest('.message-file');
                if (container && !container.querySelector('.media-duration')) {
                    addDurationToMedia(audioElement, container);
                }
            });
            
            // Rechercher tous les éléments vidéo
            document.querySelectorAll('.message-file-video').forEach(function(videoElement) {
                const container = videoElement.closest('.message-file');
                if (container && !container.querySelector('.media-duration')) {
                    addDurationToMedia(videoElement, container);
                }
            });
        }
        
        // Observer pour détecter les nouveaux messages avec médias
        function setupMediaDurationObserver() {
            // Créer un MutationObserver pour surveiller les nouveaux messages
            const observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    // Vérifier s'il y a de nouveaux nœuds
                    if (mutation.addedNodes.length) {
                        mutation.addedNodes.forEach(function(node) {
                            // Vérifier si c'est un élément DOM
                            if (node.nodeType === 1) {
                                // Rechercher les médias dans le nouveau nœud
                                const audioElements = node.querySelectorAll('.message-file-audio');
                                const videoElements = node.querySelectorAll('.message-file-video');
                                
                                // Ajouter la durée aux éléments audio
                                audioElements.forEach(function(audioElement) {
                                    const container = audioElement.closest('.message-file');
                                    if (container && !container.querySelector('.media-duration')) {
                                        addDurationToMedia(audioElement, container);
                                    }
                                });
                                
                                // Ajouter la durée aux éléments vidéo
                                videoElements.forEach(function(videoElement) {
                                    const container = videoElement.closest('.message-file');
                                    if (container && !container.querySelector('.media-duration')) {
                                        addDurationToMedia(videoElement, container);
                                    }
                                });
                            }
                        });
                    }
                });
            });
            
            // Observer les changements dans la zone de messages
            observer.observe(chatMessages, { childList: true, subtree: true });

            // Initial check for any existing media elements
            initMediaDurations();
        }
    </script>
</body>
</html>

</body>
</html>

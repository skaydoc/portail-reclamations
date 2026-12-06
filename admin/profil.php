<?php
require_once __DIR__ . '/../database-config.php';
// Start session
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '1') {
    header('Location: login.php');
    exit();
}

// Database connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get admin info
$admin_id = $_SESSION['user_id'];
$admin_query = $conn->prepare("SELECT * FROM utilisateur WHERE id_utilisateur = ?");
$admin_query->bind_param("i", $admin_id);
$admin_query->execute();
$admin_result = $admin_query->get_result();
$admin_data = $admin_result->fetch_assoc();

$success_message = '';
$error_message = '';

// Handle profile update
if (isset($_POST['update_profile'])) {
    $nom = $_POST['nom'];
    $prenom = $_POST['prenom'];
    $email = $_POST['email'];
    $telephone = $_POST['telephone'];
    $cin = $_POST['cin'];

    // Check if email already exists
    if ($email != $admin_data['email']) {
        $email_check = $conn->prepare("SELECT id_utilisateur FROM utilisateur WHERE email = ? AND id_utilisateur != ?");
        $email_check->bind_param("si", $email, $admin_id);
        $email_check->execute();
        $email_result = $email_check->get_result();
        
        if ($email_result->num_rows > 0) {
            $error_message = "Email invalide";
            goto end_update;
        }
    }

    // Check if CIN already exists
    if ($cin != $admin_data['cin']) {
        $cin_check = $conn->prepare("SELECT id_utilisateur FROM utilisateur WHERE cin = ? AND id_utilisateur != ?");
        $cin_check->bind_param("si", $cin, $admin_id);
        $cin_check->execute();
        $cin_result = $cin_check->get_result();
        
        if ($cin_result->num_rows > 0) {
            $error_message = "CIN invalide";
            goto end_update;
        }
    }

    // Update profile
    $update_query = $conn->prepare("UPDATE utilisateur SET nom = ?, prenom = ?, email = ?, telephone = ?, cin = ? WHERE id_utilisateur = ?");
    $update_query->bind_param("sssssi", $nom, $prenom, $email, $telephone, $cin, $admin_id);

    if ($update_query->execute()) {
        $success_message = "Profil mis à jour avec succès";
        // Update the data for display
        $admin_data['nom'] = $nom;
        $admin_data['prenom'] = $prenom;
        $admin_data['email'] = $email;
        $admin_data['telephone'] = $telephone;
        $admin_data['cin'] = $cin;
    } else {
        $error_message = "Erreur lors de la mise à jour du profil";
    }

    end_update:
}

// Handle password update
if (isset($_POST['update_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Verify current password
    if (!password_verify($current_password, $admin_data['mdp'])) {
        $error_message = "Mot de passe actuel incorrect";
        goto end_password_update;
    }

    // Check if new passwords match
    if ($new_password != $confirm_password) {
        $error_message = "Les nouveaux mots de passe ne correspondent pas";
        goto end_password_update;
    }

    // Update password
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    $password_update = $conn->prepare("UPDATE utilisateur SET mdp = ? WHERE id_utilisateur = ?");
    $password_update->bind_param("si", $hashed_password, $admin_id);

    if ($password_update->execute()) {
        $success_message = "Mot de passe mis à jour avec succès";
    } else {
        $error_message = "Erreur lors de la mise à jour du mot de passe";
    }

    end_password_update:
}

// Handle profile picture update
if (isset($_POST['update_picture'])) {
    // Check if file was uploaded without errors
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['profile_picture']['name'];
        $filetype = pathinfo($filename, PATHINFO_EXTENSION);
        
        // Check if file type is allowed
        if (in_array(strtolower($filetype), $allowed)) {
            // Generate unique filename
            $new_filename = $admin_data['nom'] . '_' . $admin_data['prenom'] . '_' . $admin_id . '_' . uniqid() . '.' . $filetype;
            $upload_dir = '../image_utilisateur/';
            $upload_path = $upload_dir . $new_filename;
            $db_path = 'image_utilisateur/' . $new_filename; // Path to store in database
            
            // Create directory if it doesn't exist
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            // Vérifier si l'image actuelle est l'image par défaut
            $default_image = 'image_utilisateur/profil.png';
            $current_image = $admin_data['image_url'];
            
            // Normaliser les chemins pour la comparaison
            $default_image = ltrim($default_image, '/');
            $current_image = ltrim($current_image, '/');
            
            // Si l'image actuelle n'est PAS l'image par défaut, la supprimer
            if ($current_image != $default_image) {
                $old_image_path = '../' . $current_image;
                if (file_exists($old_image_path) && basename($old_image_path) != 'profil.png') {
                    unlink($old_image_path);
                }
            }
            
            // Dans tous les cas, ajouter la nouvelle image
            if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
                // Mettre à jour la base de données
                $update_image = $conn->prepare("UPDATE utilisateur SET image_url = ? WHERE id_utilisateur = ?");
                $update_image->bind_param("si", $db_path, $admin_id);
                
                if ($update_image->execute()) {
                    $success_message = "Photo de profil mise à jour avec succès";
                    $admin_data['image_url'] = $db_path; // Mettre à jour les données pour l'affichage
                } else {
                    $error_message = "Erreur lors de la mise à jour de la photo de profil";
                }
            } else {
                $error_message = "Erreur lors du téléchargement de l'image";
            }
        } else {
            $error_message = "Type de fichier non autorisé";
        }
    } else {
        $error_message = "Veuillez sélectionner une image";
    }
}

// Calculer les statistiques réelles
// 1. Nombre de réclamations traitées par l'admin
$reclamations_query = $conn->prepare("
    SELECT COUNT(*) as total_reclamations 
    FROM reclamation 
    WHERE satus IN ('en cours', 'resolue')
");
$reclamations_query->execute();
$reclamations_result = $reclamations_query->get_result();
$reclamations_data = $reclamations_result->fetch_assoc();
$total_reclamations = $reclamations_data['total_reclamations'] ?: 0;

// 2. Taux de résolution (pourcentage des réclamations avec statut 'resolue')
$resolution_query = $conn->prepare("
    SELECT 
        COUNT(CASE WHEN satus = 'resolue' THEN 1 END) as resolved,
        COUNT(*) as total
    FROM reclamation
");
$resolution_query->execute();
$resolution_result = $resolution_query->get_result();
$resolution_data = $resolution_result->fetch_assoc();
$resolution_rate = ($resolution_data['total'] > 0) 
    ? round(($resolution_data['resolved'] / $resolution_data['total']) * 100) 
    : 0;

// 3. Nombre total de clients
$clients_query = $conn->prepare("
    SELECT COUNT(*) as total_clients 
    FROM utilisateur 
    WHERE role = '2'
");
$clients_query->execute();
$clients_result = $clients_query->get_result();
$clients_data = $clients_result->fetch_assoc();
$total_clients = $clients_data['total_clients'] ?: 0;

// 4. Nombre moyen de messages par réclamation
$avg_messages_query = $conn->prepare("
    SELECT AVG(message_count) as avg_messages
    FROM (
        SELECT COUNT(*) as message_count
        FROM message
        GROUP BY id_reclamation
    ) as message_counts
");
$avg_messages_query->execute();
$avg_messages_result = $avg_messages_query->get_result();
$avg_messages_data = $avg_messages_result->fetch_assoc();
$avg_messages = round($avg_messages_data['avg_messages'] ?: 0, 1);

$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/profil_admin.css">
    <style>
        /* Style pour l'animation des statistiques */
        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: #4a6cf7;
            margin-bottom: 0.5rem;
            transition: color 0.3s ease;
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: #64748b;
        }
        
        .stat-item {
            text-align: center;
            padding: 1rem;
            background-color: #fff;
            border-radius: 0.5rem;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .stat-item:hover .stat-value {
            color: #2d3fdd;
        }
        
        /* Style pour les champs de formulaire avec erreur */
        .form-control.error {
            border-color: #e74c3c;
            background-color: #fff8f8;
        }
        
        .error-message {
            color: #e74c3c;
            font-size: 0.8rem;
            margin-top: 0.25rem;
            display: none;
        }
        
        .error-message.visible {
            display: block;
        }
        
        /* Style pour les boutons de visibilité du mot de passe */
        .password-field {
            position: relative;
        }
        
        .toggle-password {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #64748b;
        }
        
        .toggle-password:hover {
            color: #4a6cf7;
        }

        /* Style pour le popup modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.4);
        }

        .modal-content {
            background-color: #fefefe;
            margin: 15% auto;
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 8px;
            width: 80%;
            max-width: 500px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            animation: modalFadeIn 0.3s;
        }

        @keyframes modalFadeIn {
            from {opacity: 0; transform: translateY(-20px);}
            to {opacity: 1; transform: translateY(0);}
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }

        .modal-title {
            font-size: 1.2rem;
            font-weight: 600;
            color: #e74c3c;
        }

        .close-modal {
            color: #aaa;
            font-size: 1.5rem;
            font-weight: bold;
            cursor: pointer;
            transition: color 0.2s;
        }

        .close-modal:hover {
            color: #e74c3c;
        }

        .modal-body {
            margin-bottom: 15px;
        }

        .modal-footer {
            text-align: right;
            border-top: 1px solid #eee;
            padding-top: 10px;
        }

        .modal-btn {
            padding: 8px 16px;
            background-color: #4a6cf7;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .modal-btn:hover {
            background-color: #2d3fdd;
        }

        /* Style pour les règles de mot de passe */
        .password-rules {
            margin-top: 8px;
            font-size: 0.8rem;
            color: #64748b;
        }

        .password-rule {
            display: flex;
            align-items: center;
            margin-bottom: 4px;
            transition: color 0.3s ease;
        }

        .password-rule i {
            margin-right: 5px;
            font-size: 0.7rem;
            transition: all 0.3s ease;
        }

        .rule-valid {
            color: #10b981;
        }

        .rule-invalid {
            color: #64748b;
        }

        /* Style pour le message de correspondance des mots de passe */
        .password-match-message {
            font-size: 0.8rem;
            margin-top: 0.25rem;
            transition: all 0.3s ease;
            display: none;
        }

        .password-match-success {
            color: #10b981;
            display: block;
        }

        .password-match-error {
            color: #e74c3c;
            display: block;
        }
    </style>
</head>
<body>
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
                <a href="messages.php">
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
                <a href="profil.php" class="active">
                    <i class="fas fa-user-circle"></i>
                    <span>Profil</span>
                </a>
            </li>
            <li>
                <a href="logout.php">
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
                    <img src="../image/logo.png" alt="Logo" onerror="this.src='https://via.placeholder.com/40x40?text=SRM';this.onerror='';">
                    
                </div>
                <span class="logo-text">Système de Réclamation</span>
            </div>
            <div class="header-right">
                <div class="user-menu">
                    <button class="user-button" id="user-button">
                        <img src="../<?php echo $admin_data['image_url']?>" alt="Profile" class="user-avatar">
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
            <div class="page-title">Mon Profil</div>
            <div class="page-subtitle">Gérez vos informations personnelles et vos préférences</div>
            
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <div class="profile-container">
                <div class="profile-sidebar">
                    <div class="profile-picture-card">
                        <div class="profile-picture-header">
                            <h3>Photo de profil</h3>
                            <p>Choisissez une image qui vous représente</p>
                        </div>
                        <div class="profile-picture-content">
                            <div class="profile-avatar-wrapper">
                                <img src="../<?php echo $admin_data['image_url'] ?>" alt="Photo de profil" id="profile-preview" class="profile-avatar">
                                <label for="profile_picture" class="profile-avatar-overlay">
                                    <i class="fas fa-camera"></i>
                                </label>
                            </div>
                            
                            <form action="" method="post" enctype="multipart/form-data" class="profile-picture-form">
                                <input type="file" name="profile_picture" id="profile_picture" class="file-input" accept="image/*" onchange="previewImage(this)">
                                <label for="profile_picture" class="file-label">
                                    <i class="fas fa-upload"></i> Choisir une photo
                                </label>
                                <button type="submit" name="update_picture" class="btn btn-primary btn-block">
                                    <i class="fas fa-save"></i> Mettre à jour la photo
                                </button>
                            </form>
                        </div>
                    </div>
                    
                    <div class="profile-stats" id="stats-section">
                        <div class="stats-title">Statistiques</div>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-value" id="stat-reclamations" data-value="<?php echo $total_reclamations; ?>">0</div>
                                <div class="stat-label">Réclamations traitées</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value" id="stat-resolution" data-value="<?php echo $resolution_rate; ?>">0%</div>
                                <div class="stat-label">Taux de résolution</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value" id="stat-clients" data-value="<?php echo $total_clients; ?>">0</div>
                                <div class="stat-label">Clients enregistrés</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value" id="stat-messages" data-value="<?php echo $avg_messages; ?>">0</div>
                                <div class="stat-label">Messages par réclamation</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="profile-main">
                    <div class="profile-card">
                        <div class="profile-card-header">
                            <div class="profile-card-title">Informations personnelles</div>
                            <div class="profile-card-subtitle">Modifiez vos informations de base</div>
                        </div>
                        <div class="profile-card-content">
                            <form action="" method="post" id="profile-form">
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="nom" class="form-label">Nom</label>
                                        <input type="text" name="nom" id="nom" class="form-control" value="<?php echo $admin_data['nom']; ?>">
                                        <div class="error-message" id="nom-error">Le nom doit contenir uniquement des lettres</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="prenom" class="form-label">Prénom</label>
                                        <input type="text" name="prenom" id="prenom" class="form-control" value="<?php echo $admin_data['prenom']; ?>">
                                        <div class="error-message" id="prenom-error">Le prénom doit contenir uniquement des lettres</div>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="email" class="form-label">Email</label>
                                        <input type="email" name="email" id="email" class="form-control" value="<?php echo $admin_data['email']; ?>">
                                        <div class="error-message" id="email-error">Veuillez entrer une adresse email valide</div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="telephone" class="form-label">Téléphone</label>
                                        <input type="tel" name="telephone" id="telephone" class="form-control" value="<?php echo $admin_data['telephone']; ?>">
                                        <div class="error-message" id="telephone-error">Le téléphone doit commencer par 06 ou 07 et contenir 10 chiffres</div>
                                    </div>
                                </div>
                                
                                <div class="form-group">
                                    <label for="cin" class="form-label">CIN</label>
                                    <input type="text" name="cin" id="cin" class="form-control" value="<?php echo $admin_data['cin']; ?>">
                                    <div class="error-message" id="cin-error">Le CIN doit commencer par une lettre suivie de 6 chiffres</div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="reset" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </button>
                                    <button type="submit" name="update_profile" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Mettre à jour le profil
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <div class="profile-card">
                        <div class="profile-card-header">
                            <div class="profile-card-title">Sécurité</div>
                            <div class="profile-card-subtitle">Changez votre mot de passe</div>
                        </div>
                        <div class="profile-card-content">
                            <form action="" method="post" id="password-form">
                                <div class="form-group">
                                    <label for="current_password" class="form-label">Mot de passe actuel</label>
                                    <div class="password-field">
                                        <input type="password" name="current_password" id="current_password" class="form-control">
                                        <button type="button" class="toggle-password" data-target="current_password">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    <div class="error-message" id="current-password-error">Veuillez entrer votre mot de passe actuel</div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="new_password" class="form-label">Nouveau mot de passe</label>
                                        <div class="password-field">
                                            <input type="password" name="new_password" id="new_password" class="form-control">
                                            <button type="button" class="toggle-password" data-target="new_password">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                        </div>
                                        <div class="error-message" id="new-password-error">Veuillez entrer un nouveau mot de passe</div>
                                        <div class="password-rules">
                                            <div class="password-rule" id="rule-length">
                                                <i class="fas fa-circle"></i> Au moins 8 caractères
                                            </div>
                                            <div class="password-rule" id="rule-uppercase">
                                                <i class="fas fa-circle"></i> Au moins une lettre majuscule
                                            </div>
                                            <div class="password-rule" id="rule-lowercase">
                                                <i class="fas fa-circle"></i> Au moins une lettre minuscule
                                            </div>
                                            <div class="password-rule" id="rule-number">
                                                <i class="fas fa-circle"></i> Au moins un chiffre
                                            </div>
                                            <div class="password-rule" id="rule-special">
                                                <i class="fas fa-circle"></i> Au moins un caractère spécial
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="confirm_password" class="form-label">Confirmer le mot de passe</label>
                                        <input type="password" name="confirm_password" id="confirm_password" class="form-control">
                                        <div class="error-message" id="confirm-password-error">Les mots de passe ne correspondent pas</div>
                                        <div class="password-match-message" id="password-match-message"></div>
                                    </div>
                                </div>
                                
                                <div class="form-actions">
                                    <button type="reset" class="btn btn-secondary">
                                        <i class="fas fa-undo"></i> Réinitialiser
                                    </button>
                                    <button type="submit" name="update_password" class="btn btn-primary">
                                        <i class="fas fa-lock"></i> Changer le mot de passe
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        
        <!-- Footer -->
        <footer class="footer">
            <div class="footer-left">
                &copy; <?php echo date('Y'); ?> Système de Gestion des Réclamations. Tous droits réservés.
            </div>
        </footer>
    </div>

    <!-- Modal pour les erreurs de mot de passe -->
    <div id="password-modal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">
                    <i class="fas fa-exclamation-triangle"></i> Erreur de validation
                </div>
                <span class="close-modal" id="close-modal">&times;</span>
            </div>
            <div class="modal-body" id="modal-message">
                <!-- Le message d'erreur sera inséré ici -->
            </div>
            <div class="modal-footer">
                <button class="modal-btn" id="modal-close-btn">Fermer</button>
            </div>
        </div>
    </div>

    <script>
        // Toggle sidebar
        const menuToggle = document.getElementById('menu-toggle');
        const sidebar = document.querySelector('.sidebar');
        const overlay = document.querySelector('.overlay');
        const mainWrapper = document.querySelector('.main-wrapper');
        
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('expanded');
            overlay.classList.toggle('active');
        });
        
        // Close sidebar when clicking on overlay (mobile)
        overlay.addEventListener('click', () => {
            sidebar.classList.remove('expanded');
            overlay.classList.remove('active');
        });
        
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
        
        // Preview image before upload
        function previewImage(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    document.getElementById('profile-preview').src = e.target.result;
                }
                
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        // Animation des statistiques lors du défilement
        document.addEventListener('DOMContentLoaded', function() {
            const statsSection = document.getElementById('stats-section');
            const statElements = document.querySelectorAll('.stat-value');
            let animated = false;
            
            // Fonction pour animer un compteur
            function animateCounter(element, target, suffix = '', duration = 2000) {
                let start = 0;
                const increment = target / (duration / 16); // 60fps
                const timer = setInterval(() => {
                    start += increment;
                    if (start >= target) {
                        clearInterval(timer);
                        element.textContent = target + suffix;
                    } else {
                        // Pour les valeurs décimales (comme 4.8)
                        if (target % 1 !== 0) {
                            element.textContent = start.toFixed(1) + suffix;
                        } else {
                            element.textContent = Math.floor(start) + suffix;
                        }
                    }
                }, 16);
            }
            
            // Fonction pour vérifier si un élément est visible dans la fenêtre
            function isElementInViewport(el) {
                const rect = el.getBoundingClientRect();
                return (
                    rect.top >= 0 &&
                    rect.left >= 0 &&
                    rect.bottom <= (window.innerHeight || document.documentElement.clientHeight) &&
                    rect.right <= (window.innerWidth || document.documentElement.clientWidth)
                );
            }
            
            // Fonction pour démarrer l'animation si la section est visible
            function checkAnimation() {
                if (isElementInViewport(statsSection) && !animated) {
                    animated = true;
                    
                    statElements.forEach(element => {
                        const value = parseFloat(element.getAttribute('data-value'));
                        const suffix = element.id === 'stat-resolution' ? '%' : '';
                        animateCounter(element, value, suffix);
                    });
                }
            }
            
            // Vérifier au chargement et lors du défilement
            checkAnimation();
            window.addEventListener('scroll', checkAnimation);
            
            // Validation du formulaire de profil
            const profileForm = document.getElementById('profile-form');
            
            // Fonctions de validation
            function showError(input, message) {
                input.classList.add('error');
                const errorElement = document.getElementById(input.id + '-error');
                if (errorElement) {
                    errorElement.textContent = message;
                    errorElement.classList.add('visible');
                }
                return false;
            }
            
            function hideError(input) {
                input.classList.remove('error');
                const errorElement = document.getElementById(input.id + '-error');
                if (errorElement) {
                    errorElement.classList.remove('visible');
                }
                return true;
            }
            
            function validateNom(input) {
                const value = input.value.trim();
                if (value === '') {
                    return showError(input, 'Le nom est obligatoire');
                }
                if (!/^[A-Za-zÀ-ÖØ-öø-ÿ\s-]+$/.test(value)) {
                    return showError(input, 'Le nom doit contenir uniquement des lettres');
                }
                return hideError(input);
            }
            
            function validatePrenom(input) {
                const value = input.value.trim();
                if (value === '') {
                    return showError(input, 'Le prénom est obligatoire');
                }
                if (!/^[A-Za-zÀ-ÖØ-öø-ÿ\s-]+$/.test(value)) {
                    return showError(input, 'Le prénom doit contenir uniquement des lettres');
                }
                return hideError(input);
            }
            
            function validateEmail(input) {
                const value = input.value.trim();
                if (value === '') {
                    return showError(input, 'L\'email est obligatoire');
                }
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                    return showError(input, 'Veuillez entrer une adresse email valide');
                }
                return hideError(input);
            }
            
            function validateTelephone(input) {
                const value = input.value.trim();
                if (value === '') {
                    return showError(input, 'Le téléphone est obligatoire');
                }
                if (!/^(06|07)\d{8}$/.test(value)) {
                    return showError(input, 'Le téléphone doit commencer par 06 ou 07 et contenir 10 chiffres');
                }
                return hideError(input);
            }
            
            function validateCIN(input) {
                const value = input.value.trim();
                if (value === '') {
                    return showError(input, 'Le CIN est obligatoire');
                }
                if (!/^[A-Za-z]\d{6}$/.test(value)) {
                    return showError(input, 'Le CIN doit commencer par une lettre suivie de 6 chiffres');
                }
                return hideError(input);
            }
            
            // Validation du formulaire de profil
            if (profileForm) {
                const nomInput = document.getElementById('nom');
                const prenomInput = document.getElementById('prenom');
                const emailInput = document.getElementById('email');
                const telephoneInput = document.getElementById('telephone');
                const cinInput = document.getElementById('cin');
                
                // Validation en temps réel
                nomInput.addEventListener('input', () => validateNom(nomInput));
                prenomInput.addEventListener('input', () => validatePrenom(prenomInput));
                emailInput.addEventListener('input', () => validateEmail(emailInput));
                telephoneInput.addEventListener('input', () => validateTelephone(telephoneInput));
                cinInput.addEventListener('input', () => validateCIN(cinInput));
                
                // Validation à la soumission
                profileForm.addEventListener('submit', function(e) {
                    let isValid = true;
                    
                    isValid = validateNom(nomInput) && isValid;
                    isValid = validatePrenom(prenomInput) && isValid;
                    isValid = validateEmail(emailInput) && isValid;
                    isValid = validateTelephone(telephoneInput) && isValid;
                    isValid = validateCIN(cinInput) && isValid;
                    
                    if (!isValid) {
                        e.preventDefault();
                    }
                });
            }
            
            // Validation du formulaire de mot de passe
            const passwordForm = document.getElementById('password-form');
            const passwordModal = document.getElementById('password-modal');
            const modalMessage = document.getElementById('modal-message');
            const closeModal = document.getElementById('close-modal');
            const modalCloseBtn = document.getElementById('modal-close-btn');
            
            if (passwordForm) {
                const currentPasswordInput = document.getElementById('current_password');
                const newPasswordInput = document.getElementById('new_password');
                const confirmPasswordInput = document.getElementById('confirm_password');
                const passwordMatchMessage = document.getElementById('password-match-message');
                
                function validateCurrentPassword(input) {
                    const value = input.value.trim();
                    if (value === '') {
                        return showError(input, 'Veuillez entrer votre mot de passe actuel');
                    }
                    return hideError(input);
                }
                
                function validateNewPassword(input, isSubmitting = false) {
                    const value = input.value.trim();
                    if (value === '') {
                        return showError(input, 'Veuillez entrer un nouveau mot de passe');
                    }
                    
                    // Vérifier les règles de complexité
                    const hasLength = value.length >= 8;
                    const hasUppercase = /[A-Z]/.test(value);
                    const hasLowercase = /[a-z]/.test(value);
                    const hasNumber = /[0-9]/.test(value);
                    const hasSpecial = /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(value);
                    
                    // Seulement afficher le modal d'erreur lors de la soumission du formulaire
                    if (isSubmitting && (!hasLength || !hasUppercase || !hasLowercase || !hasNumber || !hasSpecial)) {
                        let errorMessage = 'Le mot de passe doit contenir:';
                        if (!hasLength) errorMessage += '<br>- Au moins 8 caractères';
                        if (!hasUppercase) errorMessage += '<br>- Au moins une lettre majuscule';
                        if (!hasLowercase) errorMessage += '<br>- Au moins une lettre minuscule';
                        if (!hasNumber) errorMessage += '<br>- Au moins un chiffre';
                        if (!hasSpecial) errorMessage += '<br>- Au moins un caractère spécial';
                        
                        // Afficher le modal avec les erreurs
                        modalMessage.innerHTML = errorMessage;
                        passwordModal.style.display = 'block';
                        
                        return showError(input, 'Le mot de passe ne respecte pas les critères de sécurité');
                    }
                    
                    // Pendant la saisie, ne pas afficher d'erreur
                    if (!isSubmitting) {
                        hideError(input);
                        return true;
                    }
                    
                    // Vérifier si toutes les règles sont respectées lors de la soumission
                    if (hasLength && hasUppercase && hasLowercase && hasNumber && hasSpecial) {
                        return hideError(input);
                    } else {
                        return showError(input, 'Le mot de passe ne respecte pas les critères de sécurité');
                    }
                }
                
                function validateConfirmPassword(input, passwordInput) {
                    const value = input.value.trim();
                    const passwordValue = passwordInput.value.trim();
                    
                    if (value === '') {
                        passwordMatchMessage.textContent = '';
                        passwordMatchMessage.className = 'password-match-message';
                        return showError(input, 'Veuillez confirmer votre mot de passe');
                    }
                    
                    if (value !== passwordValue) {
                        passwordMatchMessage.textContent = 'Les mots de passe ne correspondent pas';
                        passwordMatchMessage.className = 'password-match-message password-match-error';
                        return showError(input, 'Les mots de passe ne correspondent pas');
                    }
                    
                    passwordMatchMessage.textContent = 'Les mots de passe correspondent';
                    passwordMatchMessage.className = 'password-match-message password-match-success';
                    return hideError(input);
                }
                
                // Validation en temps réel
                currentPasswordInput.addEventListener('input', () => validateCurrentPassword(currentPasswordInput));
                
                newPasswordInput.addEventListener('input', function() {
                    validateNewPassword(newPasswordInput, false); // false = n'est pas en train de soumettre
                    if (confirmPasswordInput.value.trim() !== '') {
                        validateConfirmPassword(confirmPasswordInput, newPasswordInput);
                    }
                    updatePasswordRules(this.value);
                });
                
                confirmPasswordInput.addEventListener('input', function() {
                    validateConfirmPassword(confirmPasswordInput, newPasswordInput);
                });
                
                // Validation à la soumission
                passwordForm.addEventListener('submit', function(e) {
                    let isValid = true;
                    
                    isValid = validateCurrentPassword(currentPasswordInput) && isValid;
                    isValid = validateNewPassword(newPasswordInput, true) && isValid; // true = est en train de soumettre
                    isValid = validateConfirmPassword(confirmPasswordInput, newPasswordInput) && isValid;
                    
                    if (!isValid) {
                        e.preventDefault();
                    }
                });
                
                // Boutons pour afficher/masquer les mots de passe
                const toggleButtons = document.querySelectorAll('.toggle-password');
                
                toggleButtons.forEach(button => {
                    button.addEventListener('click', function() {
                        const targetId = this.getAttribute('data-target');
                        const targetInput = document.getElementById(targetId);
                        const icon = this.querySelector('i');
                        
                        if (targetInput.type === 'password') {
                            targetInput.type = 'text';
                            icon.classList.remove('fa-eye');
                            icon.classList.add('fa-eye-slash');
                        } else {
                            targetInput.type = 'password';
                            icon.classList.remove('fa-eye-slash');
                            icon.classList.add('fa-eye');
                        }
                    });
                });
                
                // Empêcher le copier-coller sur le champ de confirmation de mot de passe
                confirmPasswordInput.addEventListener('cut', e => e.preventDefault());
                confirmPasswordInput.addEventListener('copy', e => e.preventDefault());
                confirmPasswordInput.addEventListener('paste', e => e.preventDefault());
                confirmPasswordInput.addEventListener('contextmenu', e => e.preventDefault());
                
                // Fermer le modal
                closeModal.addEventListener('click', function() {
                    passwordModal.style.display = 'none';
                });
                
                modalCloseBtn.addEventListener('click', function() {
                    passwordModal.style.display = 'none';
                });
                
                window.addEventListener('click', function(event) {
                    if (event.target == passwordModal) {
                        passwordModal.style.display = 'none';
                    }
                });
                
                // Mise à jour des règles de mot de passe en temps réel
                function updatePasswordRules(password) {
                    const ruleLength = document.getElementById('rule-length');
                    const ruleUppercase = document.getElementById('rule-uppercase');
                    const ruleLowercase = document.getElementById('rule-lowercase');
                    const ruleNumber = document.getElementById('rule-number');
                    const ruleSpecial = document.getElementById('rule-special');
                    
                    const hasLength = password.length >= 8;
                    const hasUppercase = /[A-Z]/.test(password);
                    const hasLowercase = /[a-z]/.test(password);
                    const hasNumber = /[0-9]/.test(password);
                    const hasSpecial = /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(password);
                    
                    updateRuleUI(ruleLength, hasLength);
                    updateRuleUI(ruleUppercase, hasUppercase);
                    updateRuleUI(ruleLowercase, hasLowercase);
                    updateRuleUI(ruleNumber, hasNumber);
                    updateRuleUI(ruleSpecial, hasSpecial);
                }
                
                function updateRuleUI(element, isValid) {
                    const icon = element.querySelector('i');
                    
                    if (isValid) {
                        element.classList.remove('rule-invalid');
                        element.classList.add('rule-valid');
                        icon.className = 'fas fa-check-circle';
                    } else {
                        element.classList.remove('rule-valid');
                        element.classList.add('rule-invalid');
                        icon.className = 'fas fa-circle';
                    }
                }
            }
        });
    </script>
</body>
</html>

<?php
require_once __DIR__ . '/../database-config.php';
// Démarrer la session
session_start();

// Vérifier si l'utilisateur est connecté et est un client
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '2') {
    header('Location: login.php');
    exit();
}

// Récupérer les informations de l'utilisateur
$user_id = $_SESSION['user_id'];

// Connexion à la base de données
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Récupérer les informations complètes du client
$client_query = $conn->prepare("SELECT * FROM utilisateur WHERE id_utilisateur = ?");
$client_query->bind_param("i", $user_id);
$client_query->execute();
$client_result = $client_query->get_result();
$client_data = $client_result->fetch_assoc();

$success_message = '';
$error_message = '';

// Gérer la mise à jour du profil
if (isset($_POST['update_profile'])) {
    $nom = $_POST['nom'];
    $prenom = $_POST['prenom'];
    $email = $_POST['email'];
    $telephone = $_POST['telephone'];
    // CIN n'est pas récupéré car non modifiable

    // Vérifier si l'email existe déjà pour un autre utilisateur
    if ($email != $client_data['email']) {
        $email_check = $conn->prepare("SELECT id_utilisateur FROM utilisateur WHERE email = ? AND id_utilisateur != ?");
        $email_check->bind_param("si", $email, $user_id);
        $email_check->execute();
        $email_result = $email_check->get_result();

        if ($email_result->num_rows > 0) {
            $error_message = "Cette adresse e-mail est déjà utilisée par un autre compte.";
            goto end_update;
        }
         $email_check->close();
    }

    // Mettre à jour le profil
    $update_query = $conn->prepare("UPDATE utilisateur SET nom = ?, prenom = ?, email = ?, telephone = ? WHERE id_utilisateur = ?");
    $update_query->bind_param("ssssi", $nom, $prenom, $email, $telephone, $user_id);

    if ($update_query->execute()) {
        $success_message = "Profil mis à jour avec succès.";
        // Mettre à jour les données pour l'affichage immédiat
        $client_data['nom'] = $nom;
        $client_data['prenom'] = $prenom;
        $client_data['email'] = $email;
        $client_data['telephone'] = $telephone;
    } else {
        $error_message = "Erreur lors de la mise à jour du profil : " . $conn->error;
    }
     $update_query->close();

    end_update:;
}

// Gérer la mise à jour du mot de passe
if (isset($_POST['update_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    // Vérifier le mot de passe actuel
    if (!password_verify($current_password, $client_data['mdp'])) {
        $error_message = "Mot de passe actuel incorrect.";
        goto end_password_update;
    }

    // Vérifier si les nouveaux mots de passe correspondent
    if ($new_password != $confirm_password) {
        $error_message = "Les nouveaux mots de passe ne correspondent pas.";
        goto end_password_update;
    }

     // Validation de la complexité du nouveau mot de passe
     if (strlen($new_password) < 8 ||
         !preg_match('/[A-Z]/', $new_password) ||
         !preg_match('/[a-z]/', $new_password) ||
         !preg_match('/[0-9]/', $new_password) ||
         !preg_match('/[!@#$%^&*()_+\-=\[\]{};\':"\\|,.<>\/?]/', $new_password)) {
         $error_message = "Le nouveau mot de passe ne respecte pas les critères de sécurité.";
         goto end_password_update;
     }


    // Mettre à jour le mot de passe
    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
    $password_update = $conn->prepare("UPDATE utilisateur SET mdp = ? WHERE id_utilisateur = ?");
    $password_update->bind_param("si", $hashed_password, $user_id);

    if ($password_update->execute()) {
        $success_message = "Mot de passe mis à jour avec succès.";
    } else {
        $error_message = "Erreur lors de la mise à jour du mot de passe : " . $conn->error;
    }
     $password_update->close();

    end_password_update:;
}

// Gérer la mise à jour de la photo de profil
if (isset($_POST['update_picture'])) {
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['profile_picture']['name'];
        $filetype = pathinfo($filename, PATHINFO_EXTENSION);
        $filesize = $_FILES['profile_picture']['size'];
        $max_size = 5 * 1024 * 1024; // 5MB

        if (!in_array(strtolower($filetype), $allowed)) {
            $error_message = "Type de fichier non autorisé (autorisés: jpg, jpeg, png, gif).";
        } elseif ($filesize > $max_size) {
             $error_message = "Le fichier est trop volumineux (max 5MB).";
        } else {
            $new_filename = 'user_' . $user_id . '_' . uniqid() . '.' . $filetype;
            $upload_dir = '../image_utilisateur/';
            $upload_path = $upload_dir . $new_filename;
            $db_path = 'image_utilisateur/' . $new_filename;

            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }

            $default_image = 'image_utilisateur/profil.png';
            $current_image = $client_data['image_url'];
            $current_image_path = ltrim($current_image ?: '', '/'); // Gère le cas où c'est null
            $default_image_path = ltrim($default_image, '/');

            // Supprimer l'ancienne image si différente de l'image par défaut et si elle existe
            if ($current_image_path && $current_image_path != $default_image_path) {
                $old_image_full_path = '../' . $current_image_path;
                if (file_exists($old_image_full_path) && is_file($old_image_full_path)) {
                    @unlink($old_image_full_path); // @ pour ignorer les erreurs si le fichier n'existe pas etc.
                }
            }

            if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $upload_path)) {
                $update_image = $conn->prepare("UPDATE utilisateur SET image_url = ? WHERE id_utilisateur = ?");
                $update_image->bind_param("si", $db_path, $user_id);

                if ($update_image->execute()) {
                    $success_message = "Photo de profil mise à jour avec succès.";
                    $client_data['image_url'] = $db_path;
                } else {
                    $error_message = "Erreur lors de la mise à jour de la base de données : " . $conn->error;
                }
                 $update_image->close();
            } else {
                $error_message = "Erreur lors du déplacement du fichier téléchargé.";
            }
        }
    } else {
         switch ($_FILES['profile_picture']['error'] ?? UPLOAD_ERR_NO_FILE) { // Utilise ?? pour php 7+
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $error_message = "Le fichier téléchargé est trop volumineux.";
                break;
            case UPLOAD_ERR_PARTIAL:
                 $error_message = "Le fichier n'a été que partiellement téléchargé.";
                 break;
            case UPLOAD_ERR_NO_FILE:
                // Pas forcément une erreur si l'utilisateur n'a rien choisi
                // $error_message = "Aucun fichier n'a été sélectionné.";
                break;
             case UPLOAD_ERR_NO_TMP_DIR:
                 $error_message = "Erreur serveur : dossier temporaire manquant.";
                 break;
             case UPLOAD_ERR_CANT_WRITE:
                 $error_message = "Erreur serveur : impossible d'écrire le fichier sur le disque.";
                 break;
             case UPLOAD_ERR_EXTENSION:
                 $error_message = "Erreur serveur : une extension PHP a arrêté l'envoi du fichier.";
                 break;
            default:
                $error_message = "Erreur inconnue lors du téléchargement de l'image.";
        }
    }
}

// Fermer la connexion globale à la fin du script
$conn->close();

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil - Système de Réclamation</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        /* === Variables Globales (Basées sur index.php) === */
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --secondary: #06b6d4; /* Utilisé pour le bouton 'Choisir photo' */
            --secondary-dark: #0891b2;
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
            --card-border-radius: 10px; /* Consistance */
            --shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-sm: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --header-height: 70px; /* Hauteur approx du header */
        }

        /* === Réinitialisation et Base === */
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
            padding-top: var(--header-height); /* Espace pour le header fixe */
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        ul {
            list-style: none;
        }

        .container { /* Container général pour centrer le contenu */
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* === Header Styles (from index.php) === */
        .header {
            background-color: var(--white);
            box-shadow: var(--shadow-sm);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            transition: box-shadow 0.3s ease;
            height: var(--header-height); /* Défini explicitement */
            display: flex; /* Pour aligner les éléments */
            align-items: center; /* Alignement vertical */
        }

        .header.scrolled {
            /* Peut être utilisé pour un effet au scroll si désiré */
            box-shadow: var(--shadow);
        }

        .header-container { /* Container spécifique au header */
             width: 100%;
             max-width: 1200px;
             margin: 0 auto;
             padding: 0 20px;
             display: flex;
             justify-content: space-between;
             align-items: center;
             /* padding: 15px 0; Supprimé car hauteur fixe */
         }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0; /* Empêche le logo de rétrécir */
        }

        .logo img {
            height: 40px;
            width: auto;
            /* margin-bottom: 0.5rem; */ /* Ajusté */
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
            transition: color 0.3s ease;
             white-space: nowrap; /* Empêche les retours à la ligne */
        }

        .nav-link:hover {
            color: var(--primary);
        }

        .nav-link::after {
            content: '';
            position: absolute;
            bottom: -2px; /* Légèrement en dessous */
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
            font-weight: 600; /* Met en évidence le lien actif */
        }

        .user-menu {
            position: relative;
             flex-shrink: 0; /* Empêche le user-menu de rétrécir */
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
            transition: background-color 0.3s ease;
        }

        .user-button:hover {
            background-color: #f1f5f9; /* Léger fond au survol */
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
            align-items: flex-start; /* Align text left */
             text-align: left;
        }

        .user-name {
            font-weight: 500;
             font-size: 0.9rem;
             white-space: nowrap;
        }

        .user-role {
            font-size: 0.8rem;
            color: var(--text-medium);
        }

        .dropdown-menu {
            position: absolute;
            top: calc(100% + 10px); /* Espace entre bouton et dropdown */
            right: 0;
            background-color: var(--white);
            border-radius: var(--card-border-radius);
            box-shadow: var(--shadow);
            width: 200px;
            padding: 10px 0;
            opacity: 0;
            visibility: hidden;
            transform: translateY(10px);
            transition: opacity 0.3s ease, transform 0.3s ease, visibility 0.3s;
            z-index: 1100; /* Au dessus du header */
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
            transition: background-color 0.3s ease, color 0.3s ease;
             font-size: 0.9rem;
        }

        .dropdown-item i {
             width: 16px; /* Largeur fixe pour l'icône */
             text-align: center;
             color: var(--primary);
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
             padding: 5px;
        }

         /* === Contenu Principal === */
        .main-content {
            padding: 30px 0; /* Padding vertical, horizontal géré par .container */
        }

        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 5px;
        }

        .page-subtitle {
            font-size: 1rem;
            color: var(--text-medium);
            margin-bottom: 30px;
        }

        /* === Structure du Profil === */
        .profile-container {
            display: grid;
            grid-template-columns: 300px 1fr; /* Colonne photo et colonne formulaires */
            gap: 30px;
            align-items: start; /* Aligne le haut des colonnes */
        }

        .profile-sidebar { /* Contient la carte photo */
            position: sticky; /* Reste visible au scroll */
            top: calc(var(--header-height) + 20px); /* Sous le header fixe + marge */
        }

        .profile-main { /* Contient les cartes formulaire */
            display: flex;
            flex-direction: column;
            gap: 30px; /* Espace entre les cartes formulaire */
        }

        /* === Cartes de Profil === */
        .profile-picture-card, .profile-card {
            background-color: var(--white);
            border-radius: var(--card-border-radius);
            box-shadow: var(--shadow-sm);
            margin-bottom: 0; /* Géré par le gap du container */
            overflow: hidden;
            transition: box-shadow 0.3s ease, transform 0.3s ease;
        }
         .profile-picture-card:hover, .profile-card:hover {
             box-shadow: var(--shadow);
             /* transform: translateY(-3px); Optionnel */
         }

         /* En-tête des cartes (optionnel, peut être simplifié) */
        .profile-picture-header, .profile-card-header {
            padding: 20px;
            border-bottom: 1px solid var(--border);
            /* background: linear-gradient(135deg, var(--primary), var(--primary-dark)); */ /* Retiré pour simplicité */
            /* color: white; */
        }

        .profile-card-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--text-dark); /* Ajusté */
        }

        .profile-card-subtitle {
            font-size: 0.9rem;
            color: var(--text-medium);
        }

        /* Contenu des cartes */
        .profile-picture-content, .profile-card-content {
            padding: 25px; /* Un peu plus d'espace */
        }

        /* === Section Photo de Profil === */
        .profile-avatar-wrapper {
            position: relative;
            width: 150px;
            height: 150px;
            margin: 0 auto 25px; /* Centré et espace en dessous */
            border-radius: 50%;
            overflow: hidden;
            border: 4px solid var(--white); /* Bordure blanche pour détacher */
            box-shadow: var(--shadow-sm);
        }

        .profile-avatar {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block; /* Empêche espace blanc sous l'image */
        }

        .profile-avatar-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            opacity: 0;
            transition: opacity 0.3s ease;
            cursor: pointer;
            border-radius: 50%;
        }

        .profile-avatar-wrapper:hover .profile-avatar-overlay {
            opacity: 1;
        }

        .profile-picture-form {
            display: flex;
            flex-direction: column;
            gap: 15px; /* Espace entre les boutons */
        }

        .file-input {
            display: none; /* Masquer l'input file */
        }

        /* Boutons (styles généraux) */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 5px;
            font-weight: 500;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-size: 0.9rem;
            text-align: center;
        }

        .btn-primary {
            background-color: var(--primary);
            color: var(--white);
        }
        .btn-primary:hover {
            background-color: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 10px rgba(79, 70, 229, 0.2);
        }

        .btn-secondary { /* Utilisé pour 'Choisir photo' et 'Annuler' */
            background-color: var(--text-medium);
            color: var(--white);
        }
        .btn-secondary:hover {
            background-color: var(--text-dark); /* Plus sombre */
            transform: translateY(-2px);
            box-shadow: 0 5px 10px rgba(100, 116, 139, 0.2);
        }

         .btn-block { /* Pour que les boutons prennent toute la largeur */
            width: 100%;
         }

         /* Style spécifique pour le label 'Choisir photo' */
         .file-label.btn {
             background-color: var(--secondary); /* Couleur différente */
         }
         .file-label.btn:hover {
            background-color: var(--secondary-dark);
            box-shadow: 0 5px 10px rgba(6, 182, 212, 0.2);
         }


        /* === Formulaires === */
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .form-row:last-child {
            margin-bottom: 0;
        }

        .form-group {
            margin-bottom: 20px; /* Espacement standard */
        }
         .form-row .form-group {
             margin-bottom: 0; /* Pas de marge si dans une row */
         }
          .profile-card-content > .form-group:last-of-type {
             margin-bottom: 0; /* Pas de marge pour le dernier champ avant les actions */
         }


        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid var(--border);
            border-radius: 5px;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
            font-size: 0.9rem;
             background-color: var(--white); /* Fond blanc par défaut */
             color: var(--text-dark);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }

         /* Style pour champ non modifiable (CIN) */
        .form-control[readonly] {
            background-color: #e9ecef; /* Gris clair */
            cursor: not-allowed;
             color: var(--text-medium); /* Texte grisé */
             border-color: var(--border); /* Assurer la même bordure */
        }
         .form-control[readonly]:focus {
            box-shadow: none; /* Pas d'effet de focus */
            border-color: var(--border);
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }

        /* === Validation et Messages === */
        .alert {
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: 5px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.9rem;
        }

        .alert-success {
            background-color: rgba(16, 185, 129, 0.1);
            color: #047857; /* Plus foncé */
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
         .alert-success i { color: var(--success); }

        .alert-danger {
            background-color: rgba(239, 68, 68, 0.1);
            color: #b91c1c; /* Plus foncé */
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
         .alert-danger i { color: var(--danger); }

        .form-control.error {
            border-color: var(--danger);
            background-color: rgba(239, 68, 68, 0.05);
        }
         .form-control.error:focus {
             box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.1);
         }

        .error-message {
            color: var(--danger);
            font-size: 0.8rem;
            margin-top: 5px;
            display: none; /* Masqué par défaut */
        }

        .error-message.visible {
            display: block;
        }

        /* === Champs Mot de Passe === */
        .password-field {
            position: relative;
        }

        .toggle-password {
            position: absolute;
            right: 1px; /* Collé au bord */
            top: 1px; /* Collé au bord */
            bottom: 1px; /* Collé au bord */
             width: 40px; /* Largeur fixe */
            background: transparent;
            border: none;
            border-left: 1px solid var(--border); /* Séparateur visuel */
            cursor: pointer;
            color: var(--text-medium);
             padding: 0;
             display: flex;
             align-items: center;
             justify-content: center;
             border-radius: 0 5px 5px 0; /* Arrondi côté droit */
        }
        .form-control:focus + .toggle-password {
            border-left-color: var(--primary); /* Change couleur séparateur au focus */
        }

        .toggle-password:hover {
            color: var(--primary);
        }

        /* Règles de mot de passe */
        .password-rules {
            margin-top: 10px;
            font-size: 0.8rem;
            color: var(--text-medium);
        }

        .password-rule {
            display: flex;
            align-items: center;
            margin-bottom: 5px;
            transition: color 0.3s ease;
        }

        .password-rule i {
            margin-right: 8px;
            font-size: 0.75rem;
            width: 1.2em; /* Alignement */
            text-align: center;
            transition: all 0.3s ease;
        }

        .rule-valid { color: var(--success); }
        .rule-invalid { color: var(--text-medium); } /* Moins agressif que rouge */
         .rule-valid i::before { content: "\f058"; font-family: "Font Awesome 6 Free"; font-weight: 900; } /* Check circle solid */
         .rule-invalid i::before { content: "\f111"; font-family: "Font Awesome 6 Free"; font-weight: 400; } /* Circle regular */


        /* Message de correspondance */
        .password-match-message {
            font-size: 0.8rem;
            margin-top: 5px;
            transition: all 0.3s ease;
            min-height: 1.2em; /* Évite les sauts de layout */
            font-weight: 500;
        }

        .password-match-success { color: var(--success); }
        .password-match-error { color: var(--danger); }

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

        /* === Responsive Design === */
        @media (max-width: 992px) {
             .profile-container {
                 grid-template-columns: 1fr; /* Une seule colonne */
                 gap: 30px;
             }
             .profile-sidebar {
                  position: static; /* La sidebar ne flotte plus */
                  order: -1; /* Met la photo en premier sur tablette/mobile */
             }
             .profile-picture-card { /* Prend toute la largeur */
                 max-width: 400px; /* Limite la largeur pour l'esthétique */
                 margin-left: auto;
                 margin-right: auto;
             }
             .form-actions {
                 justify-content: center; /* Centre les boutons */
             }
         }

        @media (max-width: 768px) {
            body { padding-top: calc(var(--header-height) + 10px); } /* Plus d'espace si header s'agrandit */
             .header-container { padding: 0 15px; }
             .nav-menu {
                 display: none; /* Cacher le menu desktop */
                 /* Le menu mobile sera géré par JS si activé */
                 /* Exemple de style pour menu mobile activé */
                /*
                 &.active {
                     display: flex;
                     flex-direction: column;
                     position: absolute;
                     top: var(--header-height);
                     left: 0;
                     right: 0;
                     background-color: var(--white);
                     padding: 20px;
                     box-shadow: var(--shadow);
                     z-index: 1050;
                     gap: 15px;
                     border-top: 1px solid var(--border);
                 }
                 .nav-link { padding: 10px 0; width: 100%; text-align: center; }
                 .nav-link::after { display: none; }
                 */
             }
             .mobile-toggle {
                 display: block; /* Afficher le bouton burger */
                 order: 3; /* Place le burger après le menu user */
                  margin-left: 15px;
             }
             .user-menu { margin-left: auto; /* Pousse le menu user à droite */ }

             .main-content { padding: 20px 0; }
             .container { padding: 0 15px; } /* Réduire padding horizontal */
             .page-title { font-size: 1.5rem; }
             .page-subtitle { font-size: 0.9rem; margin-bottom: 20px; }

              .profile-container { gap: 20px; }
               .profile-picture-card { max-width: 100%; } /* Pleine largeur */

             .form-row {
                 grid-template-columns: 1fr; /* Une seule colonne */
                 gap: 0;
             }
             .form-row .form-group { margin-bottom: 20px; }
              .form-group { margin-bottom: 20px; } /* Rétablir marge pour tous les champs */
             .profile-card-content > .form-group:last-of-type { margin-bottom: 0; } /* Sauf le dernier */

             .form-actions {
                  flex-direction: column;
                  gap: 10px;
             }
             .btn { width: 100%; } /* Boutons pleine largeur */
         }

    </style>
</head>
<body>
    <header class="header" id="header">
        <div class="header-container"> <div class="logo">
                <a href="index.php"> <img src="../image/logo.png" alt="Logo SRM System">
                </a>
            </div>

            <nav class="nav-menu" id="nav-menu">
                <a href="index.php" class="nav-link">Accueil</a>
                <a href="reclamations.php" class="nav-link">Réclamations</a>
                <a href="chat.php" class="nav-link">Support Chat</a>
            </nav>

            <div class="user-menu">
                <button class="user-button" id="user-button" aria-haspopup="true" aria-expanded="false" aria-controls="user-dropdown">
                    <img src="../<?php echo htmlspecialchars($client_data['image_url'] ?: 'image_utilisateur/profil.png'); ?>" alt="Avatar" class="user-avatar">
                    <div class="user-info">
                        <div class="user-name"><?php echo htmlspecialchars($client_data['prenom'] . ' ' . $client_data['nom']); ?></div>
                        <div class="user-role">Client</div>
                    </div>
                    <i class="fas fa-chevron-down fa-xs"></i> </button>

                <div class="dropdown-menu" id="user-dropdown" role="menu" aria-labelledby="user-button">
                    <a href="profil.php" class="dropdown-item" role="menuitem">
                        <i class="fas fa-user fa-fw"></i> <span>Mon profil</span>
                    </a>
                    <a href="logout.php" class="dropdown-item" role="menuitem">
                        <i class="fas fa-sign-out-alt fa-fw"></i>
                        <span>Déconnexion</span>
                    </a>
                </div>
            </div>

            <button class="mobile-toggle" id="mobile-toggle" aria-label="Menu" aria-expanded="false" aria-controls="nav-menu">
                <i class="fas fa-bars"></i>
            </button>

        </div>
    </header>

     <main class="main-content">
        <div class="container"> <div class="page-title">Mon Profil</div>
            <div class="page-subtitle">Gérez vos informations personnelles et votre mot de passe</div>

            <div id="alert-placeholder">
                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success" role="alert">
                        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>
            </div>


            <div class="profile-container">
                <div class="profile-sidebar">
                    <div class="profile-picture-card">
                        <div class="profile-picture-header">
                            <div class="profile-card-title">Photo de profil</div>
                        </div>
                        <div class="profile-picture-content">
                            <div class="profile-avatar-wrapper">
                                <img src="../<?php echo htmlspecialchars($client_data['image_url'] ?: 'image_utilisateur/profil.png'); ?>" alt="Photo de profil actuelle" id="profile-preview" class="profile-avatar">
                                <label for="profile_picture" class="profile-avatar-overlay" title="Changer la photo">
                                    <i class="fas fa-camera"></i>
                                </label>
                            </div>

                            <form action="profil.php" method="post" enctype="multipart/form-data" class="profile-picture-form">
                                <input type="file" name="profile_picture" id="profile_picture" class="file-input" accept="image/jpeg, image/png, image/gif" onchange="previewImage(this); document.getElementById('update-pic-btn').style.display='inline-flex';">
                                <label for="profile_picture" class="file-label btn btn-secondary">
                                    <i class="fas fa-upload"></i> Choisir une photo...
                                </label>
                                <button type="submit" name="update_picture" id="update-pic-btn" class="btn btn-primary btn-block" style="display: none;"> <i class="fas fa-save"></i> Mettre à jour la photo
                                </button>
                            </form>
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
                            <form action="profil.php" method="post" id="profile-form" novalidate>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="nom" class="form-label">Nom</label>
                                        <input type="text" name="nom" id="nom" class="form-control" value="<?php echo htmlspecialchars($client_data['nom']); ?>" required pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s'-]+$" title="Lettres, espaces, tirets et apostrophes autorisés.">
                                        <div class="error-message" id="nom-error"></div>
                                    </div>

                                    <div class="form-group">
                                        <label for="prenom" class="form-label">Prénom</label>
                                        <input type="text" name="prenom" id="prenom" class="form-control" value="<?php echo htmlspecialchars($client_data['prenom']); ?>" required pattern="^[A-Za-zÀ-ÖØ-öø-ÿ\s'-]+$" title="Lettres, espaces, tirets et apostrophes autorisés.">
                                        <div class="error-message" id="prenom-error"></div>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="email" class="form-label">Email</label>
                                        <input type="email" name="email" id="email" class="form-control" value="<?php echo htmlspecialchars($client_data['email']); ?>" required>
                                         <div class="error-message" id="email-error"></div>
                                    </div>

                                    <div class="form-group">
                                        <label for="telephone" class="form-label">Téléphone</label>
                                        <input type="tel" name="telephone" id="telephone" class="form-control" value="<?php echo htmlspecialchars($client_data['telephone']); ?>" required pattern="^(06|07)\d{8}$" title="Doit commencer par 06 ou 07 et contenir 10 chiffres.">
                                        <div class="error-message" id="telephone-error"></div>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="cin" class="form-label">CIN</label>
                                    <input type="text" name="cin" id="cin" class="form-control" value="<?php echo htmlspecialchars($client_data['cin']); ?>" readonly title="Le CIN ne peut pas être modifié.">
                                    </div>

                                <div class="form-actions">
                                    <button type="reset" class="btn btn-secondary" onclick="resetProfileForm()">
                                        <i class="fas fa-undo"></i> Annuler
                                    </button>
                                    <button type="submit" name="update_profile" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Enregistrer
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
                            <form action="profil.php" method="post" id="password-form" novalidate>
                                <div class="form-group">
                                    <label for="current_password" class="form-label">Mot de passe actuel</label>
                                    <div class="password-field">
                                        <input type="password" name="current_password" id="current_password" class="form-control" required>
                                        <button type="button" class="toggle-password" data-target="current_password" aria-label="Afficher/Masquer le mot de passe actuel">
                                            <i class="fas fa-eye fa-fw"></i>
                                        </button>
                                    </div>
                                    <div class="error-message" id="current-password-error"></div>
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="new_password" class="form-label">Nouveau mot de passe</label>
                                        <div class="password-field">
                                            <input type="password" name="new_password" id="new_password" class="form-control" required pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z])(?=.*[!@#$%^&*()_+\-=\[\]{};':\\|,.<>\/?]).{8,}" title="Doit contenir au moins 8 caractères, une majuscule, une minuscule, un chiffre et un caractère spécial.">
                                            <button type="button" class="toggle-password" data-target="new_password" aria-label="Afficher/Masquer le nouveau mot de passe">
                                                <i class="fas fa-eye fa-fw"></i>
                                            </button>
                                        </div>
                                        <div class="error-message" id="new-password-error"></div>
                                         <div class="password-rules">
                                            <div class="password-rule rule-invalid" id="rule-length">
                                                <i class="fas fa-circle"></i> <span>Au moins 8 caractères</span>
                                            </div>
                                            <div class="password-rule rule-invalid" id="rule-uppercase">
                                                <i class="fas fa-circle"></i> <span>Une majuscule (A-Z)</span>
                                            </div>
                                            <div class="password-rule rule-invalid" id="rule-lowercase">
                                                <i class="fas fa-circle"></i> <span>Une minuscule (a-z)</span>
                                            </div>
                                            <div class="password-rule rule-invalid" id="rule-number">
                                                <i class="fas fa-circle"></i> <span>Un chiffre (0-9)</span>
                                            </div>
                                            <div class="password-rule rule-invalid" id="rule-special">
                                                <i class="fas fa-circle"></i> <span>Un caractère spécial (!@#...)</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label for="confirm_password" class="form-label">Confirmer le mot de passe</label>
                                         <div class="password-field">
                                            <input type="password" name="confirm_password" id="confirm_password" class="form-control" required>
                                            <button type="button" class="toggle-password" data-target="confirm_password" aria-label="Afficher/Masquer la confirmation du mot de passe">
                                                 <i class="fas fa-eye fa-fw"></i>
                                             </button>
                                        </div>
                                        <div class="error-message" id="confirm-password-error"></div>
                                        <div class="password-match-message" id="password-match-message"></div>
                                    </div>
                                </div>

                                <div class="form-actions">
                                     <button type="reset" class="btn btn-secondary" onclick="resetPasswordForm()">
                                        <i class="fas fa-undo"></i> Annuler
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
        </div> </main>


    <script>
        // --- Fonctions Utilitaires ---
        function $(selector) { return document.querySelector(selector); }
        function $$(selector) { return document.querySelectorAll(selector); }

        // --- Header Scroll Effect ---
        const header = $('#header');
        if (header) {
            window.addEventListener('scroll', () => {
                header.classList.toggle('scrolled', window.scrollY > 50);
            });
        }

        // --- Mobile Menu Toggle ---
        const mobileToggle = $('#mobile-toggle');
        const navMenu = $('#nav-menu');
        if (mobileToggle && navMenu) {
            mobileToggle.addEventListener('click', () => {
                const isExpanded = mobileToggle.getAttribute('aria-expanded') === 'true';
                mobileToggle.setAttribute('aria-expanded', !isExpanded);
                navMenu.classList.toggle('active'); // Assurez-vous d'avoir un style pour .nav-menu.active
                mobileToggle.innerHTML = !isExpanded ? '<i class="fas fa-times"></i>' : '<i class="fas fa-bars"></i>';
                // Gérer le focus ou l'overlay si nécessaire
            });
        }

        // --- User Dropdown Toggle ---
        const userButton = $('#user-button');
        const userDropdown = $('#user-dropdown');
        if (userButton && userDropdown) {
            userButton.addEventListener('click', (event) => {
                event.stopPropagation();
                 const isExpanded = userButton.getAttribute('aria-expanded') === 'true';
                 userButton.setAttribute('aria-expanded', !isExpanded);
                userDropdown.classList.toggle('active');
            });

            document.addEventListener('click', (e) => {
                if (!userButton.contains(e.target) && !userDropdown.contains(e.target) && userDropdown.classList.contains('active')) {
                    userDropdown.classList.remove('active');
                     userButton.setAttribute('aria-expanded', 'false');
                }
            });

             // Fermer avec la touche Echap
             document.addEventListener('keydown', (e) => {
                if (e.key === "Escape" && userDropdown.classList.contains('active')) {
                    userDropdown.classList.remove('active');
                    userButton.setAttribute('aria-expanded', 'false');
                    userButton.focus(); // Redonne le focus au bouton
                }
            });
        }

        // --- Preview Image ---
        function previewImage(input) {
            const preview = $('#profile-preview');
            const updateBtn = $('#update-pic-btn');
            if (input.files && input.files[0] && preview) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                }
                reader.readAsDataURL(input.files[0]);
                 if (updateBtn) updateBtn.style.display = 'inline-flex'; // Afficher le bouton MAJ
            } else {
                // Optionnel: réinitialiser si aucun fichier choisi?
                // preview.src = 'chemin/image/par/defaut.png';
                 if (updateBtn) updateBtn.style.display = 'none';
            }
        }

        // --- Validation des Formulaires ---
        document.addEventListener('DOMContentLoaded', function() {

            // Fonction pour afficher/masquer erreur
            function toggleError(input, message = '', show = false) {
                const errorElement = $(`#${input.id}-error`);
                 input.classList.toggle('error', show);
                 input.setAttribute('aria-invalid', show);
                if (errorElement) {
                    errorElement.textContent = message;
                    errorElement.classList.toggle('visible', show);
                     errorElement.setAttribute('aria-live', show ? 'polite' : 'off');
                }
                return !show; // Retourne true si valide, false si erreur
            }

            // --- Formulaire Profil ---
            const profileForm = $('#profile-form');
            if (profileForm) {
                const nomInput = $('#nom');
                const prenomInput = $('#prenom');
                const emailInput = $('#email');
                const telephoneInput = $('#telephone');

                 const validateName = (input) => toggleError(input, 'Nom/Prénom invalide (lettres, espaces, tirets, apostrophes).', !input.checkValidity());
                 const validateEmail = (input) => toggleError(input, 'Adresse email invalide.', !input.checkValidity());
                 const validateTelephone = (input) => toggleError(input, 'Format: 06XXXXXXXX ou 07XXXXXXXX.', !input.checkValidity());

                 nomInput?.addEventListener('input', () => validateName(nomInput));
                 prenomInput?.addEventListener('input', () => validateName(prenomInput));
                 emailInput?.addEventListener('input', () => validateEmail(emailInput));
                 telephoneInput?.addEventListener('input', () => validateTelephone(telephoneInput));

                profileForm.addEventListener('submit', function(e) {
                     // Efface les anciens messages d'alerte serveur
                     $('#alert-placeholder').innerHTML = '';

                    let isProfileValid = true;
                    isProfileValid = validateName(nomInput) && isProfileValid;
                    isProfileValid = validateName(prenomInput) && isProfileValid;
                    isProfileValid = validateEmail(emailInput) && isProfileValid;
                    isProfileValid = validateTelephone(telephoneInput) && isProfileValid;

                    if (!isProfileValid) {
                        e.preventDefault();
                        const firstError = profileForm.querySelector('.form-control.error');
                        firstError?.focus();
                    }
                });

                 // Reset form function
                 window.resetProfileForm = function() {
                     profileForm.reset(); // Remet les valeurs initiales chargées par PHP
                     $$('#profile-form .form-control').forEach(input => toggleError(input, '', false)); // Cache erreurs
                 }
            }


             // --- Formulaire Mot de Passe ---
            const passwordForm = $('#password-form');
            if (passwordForm) {
                const currentPasswordInput = $('#current_password');
                const newPasswordInput = $('#new_password');
                const confirmPasswordInput = $('#confirm_password');
                const passwordMatchMessage = $('#password-match-message');

                 const ruleElements = {
                    length: $('#rule-length'),
                    uppercase: $('#rule-uppercase'),
                    lowercase: $('#rule-lowercase'),
                    number: $('#rule-number'),
                    special: $('#rule-special')
                 };

                 function updateRuleUI(element, isValid) {
                    if (!element) return;
                    element.classList.toggle('rule-valid', isValid);
                    element.classList.toggle('rule-invalid', !isValid);
                    const icon = element.querySelector('i');
                     if (icon) icon.className = isValid ? 'fas fa-check-circle' : 'fas fa-circle';
                 }

                 function checkPasswordComplexity(password) {
                     const checks = {
                         length: password.length >= 8,
                         uppercase: /[A-Z]/.test(password),
                         lowercase: /[a-z]/.test(password),
                         number: /[0-9]/.test(password),
                         special: /[!@#$%^&*()_+\-=\[\]{};':"\\|,.<>\/?]/.test(password)
                     };
                     Object.keys(checks).forEach(key => updateRuleUI(ruleElements[key], checks[key]));
                     return Object.values(checks).every(Boolean); // True si tout est valide
                 }

                 const validateCurrentPassword = (input) => toggleError(input, 'Mot de passe actuel requis.', !input.checkValidity());

                 const validateNewPassword = (input) => {
                    const isValid = checkPasswordComplexity(input.value);
                    return toggleError(input, 'Le mot de passe ne respecte pas les critères requis.', !isValid && input.value !== '');
                 }

                 const validateConfirmPassword = (confirmInput, passwordInput) => {
                     const match = confirmInput.value === passwordInput.value;
                     const showMatchMessage = confirmInput.value !== '' && passwordInput.value !== '';

                     passwordMatchMessage.textContent = showMatchMessage ? (match ? 'Les mots de passe correspondent.' : 'Les mots de passe ne correspondent pas.') : '';
                     passwordMatchMessage.className = `password-match-message ${showMatchMessage ? (match ? 'password-match-success' : 'password-match-error') : ''}`;

                     return toggleError(confirmInput, 'La confirmation ne correspond pas.', !match && confirmInput.value !== '');
                 }

                 currentPasswordInput?.addEventListener('input', () => validateCurrentPassword(currentPasswordInput));

                 newPasswordInput?.addEventListener('input', () => {
                    validateNewPassword(newPasswordInput);
                    validateConfirmPassword(confirmPasswordInput, newPasswordInput); // Revalider confirmation
                 });

                 confirmPasswordInput?.addEventListener('input', () => {
                    validateConfirmPassword(confirmPasswordInput, newPasswordInput);
                 });

                 passwordForm.addEventListener('submit', function(e) {
                     // Efface les anciens messages d'alerte serveur
                      $('#alert-placeholder').innerHTML = '';

                     let isPasswordValid = true;
                     isPasswordValid = validateCurrentPassword(currentPasswordInput) && isPasswordValid;
                     // La validation de complexité est implicite dans validateNewPassword
                     isPasswordValid = validateNewPassword(newPasswordInput) && isPasswordValid;
                     isPasswordValid = validateConfirmPassword(confirmPasswordInput, newPasswordInput) && isPasswordValid;

                     if (!isPasswordValid) {
                         e.preventDefault();
                         const firstError = passwordForm.querySelector('.form-control.error');
                         firstError?.focus();
                     }
                 });

                 // Reset form function
                 window.resetPasswordForm = function() {
                     passwordForm.reset();
                     $$('#password-form .form-control').forEach(input => toggleError(input, '', false));
                     passwordMatchMessage.textContent = '';
                     passwordMatchMessage.className = 'password-match-message';
                      // Réinitialiser les indicateurs de règles
                      checkPasswordComplexity('');
                 }
             }


            // --- Boutons Toggle Password ---
            $$('.toggle-password').forEach(button => {
                button.addEventListener('click', function() {
                    const targetId = this.getAttribute('data-target');
                    const targetInput = $(`#${targetId}`);
                    if (targetInput) {
                        const icon = this.querySelector('i');
                        const isPassword = targetInput.type === 'password';
                        targetInput.type = isPassword ? 'text' : 'password';
                        icon.classList.toggle('fa-eye', !isPassword);
                        icon.classList.toggle('fa-eye-slash', isPassword);
                        this.setAttribute('aria-label', isPassword ? `Masquer ${targetInput.labels[0]?.textContent || 'le mot de passe'}` : `Afficher ${targetInput.labels[0]?.textContent || 'le mot de passe'}`);
                    }
                });
            });

             // Enlever les messages d'alerte serveur après qqs secondes
            const alertBox = $('#alert-placeholder .alert');
            if(alertBox){
                setTimeout(() => {
                    alertBox.style.transition = 'opacity 0.5s ease';
                    alertBox.style.opacity = '0';
                    setTimeout(() => alertBox.remove(), 500);
                }, 5000); // Disparaît après 5 secondes
            }


        }); // Fin DOMContentLoaded

    </script>
 <footer>
    <p>&copy; 2025 SRM Oriental. Tous droits réservés.</p>
  </footer>
</body>
</html>
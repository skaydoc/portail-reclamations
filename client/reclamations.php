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

// Récupérer les informations du client
$user_query = $conn->prepare("SELECT nom, prenom, email, image_url FROM utilisateur WHERE id_utilisateur = ?");
$user_query->bind_param("i", $user_id);
$user_query->execute();
$user_result = $user_query->get_result();
$user_data = $user_result->fetch_assoc();

// Variables pour les messages
$success_message = '';
$error_message = '';

// Traitement AJAX pour ajouter une réclamation
if (isset($_POST['ajax_submit']) && $_POST['ajax_submit'] == 'true') {
    header('Content-Type: application/json');
    
    $response = array('success' => false, 'message' => '');
    
    if (isset($_POST['type_reclamation'])) {
        $type_reclamation = $_POST['type_reclamation'];
        
        // Si "autre" est sélectionné, utiliser le champ objet_personnalise
        if ($type_reclamation === 'autre' && !empty($_POST['objet_personnalise'])) {
            $objet = $_POST['objet_personnalise'];
        } else {
            $objet = $type_reclamation;
        }
        
        $date = date('Y-m-d');
        $temps = date('H:i:s');
        $status = 'non attribuer'; // Statut par défaut

        // Validation des données
        if (empty($objet)) {
            $response['message'] = "Veuillez remplir tous les champs obligatoires.";
        } else {
            // Insertion de la réclamation dans la base de données
            $insert_query = $conn->prepare("INSERT INTO reclamation (id_utilisateur, objet, date, temps, satus) VALUES (?, ?, ?, ?, ?)");
            $insert_query->bind_param("issss", $user_id, $objet, $date, $temps, $status);
            
            if ($insert_query->execute()) {
                $response['success'] = true;
                $response['message'] = "Votre réclamation a été soumise avec succès.";
            } else {
                $response['message'] = "Une erreur s'est produite lors de la soumission de votre réclamation. Veuillez réessayer.";
            }
        }
        
        echo json_encode($response);
        exit();
    }
}

// Traitement AJAX pour charger les réclamations
if (isset($_GET['ajax_load']) && $_GET['ajax_load'] == 'true') {
    header('Content-Type: application/json');
    
    // Récupérer les paramètres
    $filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
    $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $records_per_page = 10;
    $offset = ($page - 1) * $records_per_page;
    
    // Construire la requête en fonction du filtre
    $where_clause = "id_utilisateur = ?";
    $params = array($user_id);
    $types = "i";

    if ($filter === 'pending') {
        $where_clause .= " AND satus = 'non attribuer'";
    } elseif ($filter === 'inprogress') {
        $where_clause .= " AND satus = 'en cours'";
    } elseif ($filter === 'resolved') {
        $where_clause .= " AND satus = 'resolue'";
    }
    
    // Récupérer le nombre total de réclamations pour la pagination
    $total_query = $conn->prepare("SELECT COUNT(*) as total FROM reclamation WHERE " . $where_clause);
    $total_query->bind_param($types, ...$params);
    $total_query->execute();
    $total_result = $total_query->get_result();
    $total_data = $total_result->fetch_assoc();
    $total_records = $total_data['total'];
    $total_pages = ceil($total_records / $records_per_page);
    
    // Récupérer les réclamations avec pagination
    $complaints_query = $conn->prepare("SELECT id_reclamation, objet, date, temps, satus FROM reclamation WHERE " . $where_clause . " ORDER BY date DESC, temps DESC LIMIT ?, ?");
    $params[] = $offset;
    $params[] = $records_per_page;
    $types .= "ii";
    $complaints_query->bind_param($types, ...$params);
    $complaints_query->execute();
    $complaints_result = $complaints_query->get_result();
    
    $complaints = array();
    while ($row = $complaints_result->fetch_assoc()) {
        $complaints[] = $row;
    }
    
    $response = array(
        'success' => true,
        'complaints' => $complaints,
        'pagination' => array(
            'current_page' => $page,
            'total_pages' => $total_pages,
            'total_records' => $total_records
        )
    );
    
    echo json_encode($response);
    exit();
}

// Configuration initiale pour le chargement de la page
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;

// Fermer la connexion
$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Réclamations - Système de Réclamation</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- AOS Animation Library -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.css">
    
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
            padding-top: 70px;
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
        }
        
        .header.scrolled {
            padding: 10px 0;
            box-shadow: var(--shadow);
        }
        
        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        
        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: -5px;
        }
        
        .logo img {
            height: 40px;
            width: auto;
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
        
        /* Page Title */
        .page-title-section {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: var(--white);
            padding: 40px 0;
            margin-bottom: 40px;
        }
        
        .page-title {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .page-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
        }
        
        /* Main Content */
        .main-content {
            padding: 0 0 60px;
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            margin-bottom: 30px;
            border-bottom: 1px solid var(--border);
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        
        .tab {
            padding: 15px 25px;
            font-weight: 500;
            cursor: pointer;
            position: relative;
            transition: all 0.3s ease;
            white-space: nowrap;
        }
        
        .tab.active {
            color: var(--primary);
        }
        
        .tab::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            width: 0;
            height: 3px;
            background-color: var(--primary);
            transition: width 0.3s ease;
        }
        
        .tab.active::after {
            width: 100%;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 20px;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 50px;
            font-weight: 500;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }
        
        .btn-primary {
            background-color: var(--primary);
            color: var(--white);
        }
        
        .btn-primary:hover {
            background-color: var(--primary-dark);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(79, 70, 229, 0.3);
        }
        
        .btn-outline {
            background-color: transparent;
            color: var(--primary);
            border: 2px solid var(--primary);
        }
        
        .btn-outline:hover {
            background-color: var(--primary);
            color: var(--white);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(79, 70, 229, 0.3);
        }
        
        /* New Complaint Form */
        .new-complaint-form {
            background-color: var(--white);
            border-radius: 10px;
            padding: 30px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            display: none;
        }
        
        .new-complaint-form.active {
            display: block;
        }
        
        .form-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--text-dark);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            font-weight: 500;
            margin-bottom: 8px;
            color: var(--text-dark);
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.2);
        }
        
        .form-select {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            font-size: 1rem;
            transition: all 0.3s ease;
            background-color: var(--white);
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%231e293b' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 15px center;
            background-size: 12px;
        }
        
        .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.2);
        }
        
        .hidden {
            display: none;
        }
        
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 30px;
        }
        
        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            opacity: 1;
            transition: opacity 0.5s ease;
        }
        
        .alert-success {
            background-color: rgba(16, 185, 129, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }
        
        .alert-error {
            background-color: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            background-color: var(--white);
            border-radius: 10px;
            box-shadow: var(--shadow-sm);
        }
        
        .empty-icon {
            font-size: 3rem;
            color: var(--text-light);
            margin-bottom: 20px;
        }
        
        .empty-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--text-dark);
        }
        
        .empty-description {
            color: var(--text-medium);
            margin-bottom: 20px;
            max-width: 500px;
            margin-left: auto;
            margin-right: auto;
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
        
        /* Table Styles */
        .table-container {
            background-color: var(--white);
            border-radius: 10px;
            box-shadow: var(--shadow-sm);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .table th {
            background-color: var(--background);
            color: var(--text-medium);
            font-weight: 500;
            text-align: left;
            padding: 15px;
            border-bottom: 1px solid var(--border);
        }
        
        .table td {
            padding: 15px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }
        
        .table tr:last-child td {
            border-bottom: none;
        }
        
        .table tr:hover {
            background-color: rgba(79, 70, 229, 0.05);
        }
        
        .table-id {
            font-weight: 600;
            color: var(--primary);
        }
        
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-pending {
            background-color: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        .status-inprogress {
            background-color: rgba(79, 70, 229, 0.1);
            color: var(--primary);
        }
        
        .status-resolved {
            background-color: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }
        
        .action-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background-color: var(--background);
            color: var(--text-medium);
            transition: all 0.3s ease;
        }
        
        .action-icon:hover {
            background-color: var(--primary);
            color: var(--white);
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 30px;
        }
        
        .page-item {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .page-item:hover {
            background-color: var(--background);
            color: var(--primary);
        }
        
        .page-item.active {
            background-color: var(--primary);
            color: var(--white);
        }
        
        .page-item.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        /* Loading Spinner */
        .loading-spinner {
            display: none;
            text-align: center;
            padding: 20px;
        }
        
        .spinner {
            border: 4px solid rgba(0, 0, 0, 0.1);
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border-left-color: var(--primary);
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }
        
        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }
            100% {
                transform: rotate(360deg);
            }
        }
        
        /* Responsive Styles */
        @media (max-width: 768px) {
            .header-container {
                padding: 10px 0;
            }
            
            .nav-menu {
                position: fixed;
                top: 70px;
                left: -100%;
                width: 100%;
                height: calc(100vh - 70px);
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
            
            .tabs {
                overflow-x: auto;
                white-space: nowrap;
                padding-bottom: 5px;
            }
            
            .tab {
                padding: 15px 15px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
            .table-container {
                overflow-x: auto;
            }
            
            .table {
                min-width: 600px;
            }
            
            .hide-on-mobile {
                display: none;
            }
        }
    </style>
</head>
<body>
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
                <a href="reclamations.php" class="nav-link active">Réclamations</a>
                <a href="chat.php" class="nav-link">Support Chat</a>
            </nav>
            
            <div class="user-menu">
                <button class="user-button" id="user-button">
                    <img src="../<?php echo $user_data['image_url']; ?>" alt="Avatar" class="user-avatar">
                    <div class="user-info">
                        <div class="user-name"><?php echo $user_data['prenom'] . ' ' . $user_data['nom']; ?></div>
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
    
    <!-- Page Title -->
    <section class="page-title-section">
        <div class="container">
            <h1 class="page-title">Mes Réclamations</h1>
            <p class="page-subtitle">Gérez vos réclamations et suivez leur progression</p>
        </div>
    </section>
    
    <!-- Main Content -->
    <main class="main-content">
        <div class="container">
            <!-- Tabs -->
            <div class="tabs" data-aos="fade-up">
                <div class="tab <?php echo $filter === 'all' ? 'active' : ''; ?>" data-filter="all">Toutes</div>
                <div class="tab <?php echo $filter === 'pending' ? 'active' : ''; ?>" data-filter="pending">En attente</div>
                <div class="tab <?php echo $filter === 'inprogress' ? 'active' : ''; ?>" data-filter="inprogress">En cours</div>
                <div class="tab <?php echo $filter === 'resolved' ? 'active' : ''; ?>" data-filter="resolved">Résolues</div>
            </div>
            
            <!-- Action Buttons -->
            <div class="action-buttons" data-aos="fade-up">
                <button class="btn btn-primary" id="new-complaint-btn">
                    <i class="fas fa-plus"></i>
                    Nouvelle réclamation
                </button>
            </div>
            
            <!-- Alert Messages Container -->
            <div id="alerts-container"></div>
            
            <!-- New Complaint Form -->
            <div class="new-complaint-form" id="new-complaint-form" data-aos="fade-up">
                <h2 class="form-title">Soumettre une nouvelle réclamation</h2>
                
                <form id="complaint-form">
                    <div class="form-group">
                        <label for="type_reclamation" class="form-label">Type de réclamation *</label>
                        <select id="type_reclamation" name="type_reclamation" class="form-select" required>
                              name="type_reclamation" class="form-select" required>
                            <option value="" disabled selected>Sélectionnez le type de réclamation</option>
                            <option value="Problème d'électricité">Problème d'électricité</option>
                            <option value="Problème d'eau">Problème d'eau</option>
                            <option value="Mal fonctionnement du compteur">Mal fonctionnement du compteur</option>
                            <option value="Problème de raccordement">Problème de raccordement</option>
                            <option value="Problème de paiement de facture">Problème de paiement de facture</option>
                            <option value="autre">Autre</option>
                        </select>
                    </div>
                    
                    <div class="form-group hidden" id="objet_personnalise_group">
                        <label for="objet_personnalise" class="form-label">Précisez votre problème *</label>
                        <input type="text" id="objet_personnalise" name="objet_personnalise" class="form-control" placeholder="Décrivez brièvement votre problème">
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-outline" id="cancel-btn">
                            <i class="fas fa-times"></i>
                            Annuler
                        </button>
                        <button type="submit" class="btn btn-primary" id="submit-btn">
                            <i class="fas fa-paper-plane"></i>
                            Soumettre
                        </button>
                    </div>
                </form>
            </div>
            
            <!-- Loading Spinner -->
            <div class="loading-spinner" id="loading-spinner">
                <div class="spinner"></div>
            </div>
            
            <!-- Complaints Table -->
            <div class="table-container" data-aos="fade-up" id="complaints-table-container">
                <table class="table" id="complaints-table">
                    <thead>
                        <tr>
                            <th width="80">ID</th>
                            <th>Objet</th>
                            <th class="hide-on-mobile">Date</th>
                            <th>Statut</th>
                            <th width="80">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="complaints-table-body">
                        <!-- Le contenu sera chargé dynamiquement via AJAX -->
                    </tbody>
                </table>
            </div>
            
            <!-- Empty State (affiché si aucune réclamation) -->
            <div class="empty-state" id="empty-state" style="display: none;">
                <div class="empty-icon">
                    <i class="fas fa-clipboard"></i>
                </div>
                <h2 class="empty-title">Aucune réclamation trouvée</h2>
                <p class="empty-description">
                    Vous n'avez pas encore soumis de réclamation. Cliquez sur le bouton "Nouvelle réclamation" pour en créer une.
                </p>
                <button class="btn btn-primary" id="empty-new-complaint-btn">
                    <i class="fas fa-plus"></i>
                    Nouvelle réclamation
                </button>
            </div>
            
            <!-- Pagination -->
            <div class="pagination" id="pagination" data-aos="fade-up">
                <!-- La pagination sera générée dynamiquement via JavaScript -->
            </div>
        </div>
    </main>
    
    <footer>
    <p>&copy; 2025 SRM Oriental. Tous droits réservés.</p>
  </footer>
    
    <!-- AOS Animation Library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/aos/2.3.4/aos.js"></script>
    
    <script>
        // Initialize AOS
        AOS.init({
            once: true,
            duration: 800,
            easing: 'ease-in-out'
        });
        
        // Variables globales
        let currentFilter = '<?php echo $filter; ?>';
        let currentPage = <?php echo $page; ?>;
        
        // Fonction pour charger les réclamations via AJAX
        function loadComplaints(filter = currentFilter, page = 1) {
            // Afficher le spinner de chargement
            document.getElementById('loading-spinner').style.display = 'block';
            
            // Masquer la table et l'état vide pendant le chargement
            document.getElementById('complaints-table-container').style.display = 'none';
            document.getElementById('empty-state').style.display = 'none';
            
            // Effectuer la requête AJAX
            fetch(`reclamations.php?ajax_load=true&filter=${filter}&page=${page}`)
                .then(response => response.json())
                .then(data => {
                    // Masquer le spinner de chargement
                    document.getElementById('loading-spinner').style.display = 'none';
                    
                    if (data.success) {
                        // Mettre à jour les variables globales
                        currentFilter = filter;
                        currentPage = page;
                        
                        // Mettre à jour l'URL sans recharger la page
                        const url = new URL(window.location);
                        url.searchParams.set('filter', filter);
                        url.searchParams.set('page', page);
                        window.history.pushState({}, '', url);
                        
                        // Mettre à jour les onglets actifs
                        document.querySelectorAll('.tab').forEach(tab => {
                            tab.classList.remove('active');
                            if (tab.getAttribute('data-filter') === filter) {
                                tab.classList.add('active');
                            }
                        });
                        
                        // Vérifier s'il y a des réclamations
                        if (data.complaints.length > 0) {
                            // Afficher la table
                            document.getElementById('complaints-table-container').style.display = 'block';
                            
                            // Générer le contenu de la table
                            const tableBody = document.getElementById('complaints-table-body');
                            tableBody.innerHTML = '';
                            
                            data.complaints.forEach(complaint => {
                                let statusClass = '';
                                let statusText = '';
                                
                                switch(complaint.satus) {
                                    case 'non attribuer':
                                        statusClass = 'status-pending';
                                        statusText = 'En attente';
                                        break;
                                    case 'en cours':
                                        statusClass = 'status-inprogress';
                                        statusText = 'En cours';
                                        break;
                                    case 'resolue':
                                        statusClass = 'status-resolved';
                                        statusText = 'Résolue';
                                        break;
                                    default:
                                        statusClass = 'status-pending';
                                        statusText = complaint.satus;
                                }
                                
                                const date = new Date(complaint.date + 'T' + complaint.temps);
                                const formattedDate = date.toLocaleDateString('fr-FR') + ' ' + date.toLocaleTimeString('fr-FR', {hour: '2-digit', minute:'2-digit'});
                                
                                tableBody.innerHTML += `
                                    <tr>
                                        <td class="table-id">#${complaint.id_reclamation}</td>
                                        <td>${complaint.objet}</td>
                                        <td class="hide-on-mobile">${formattedDate}</td>
                                        <td><span class="status-badge ${statusClass}">${statusText}</span></td>
                                        <td>
                                            <a href="chat.php?id=${complaint.id_reclamation}" class="action-icon" title="Voir les détails">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                `;
                            });
                            
                            // Générer la pagination
                            generatePagination(data.pagination);
                        } else {
                            // Afficher l'état vide
                            document.getElementById('empty-state').style.display = 'block';
                            document.getElementById('pagination').innerHTML = '';
                        }
                    } else {
                        // Afficher une erreur
                        showAlert('Une erreur est survenue lors du chargement des réclamations.', 'error');
                    }
                })
                .catch(error => {
                    // Masquer le spinner de chargement
                    document.getElementById('loading-spinner').style.display = 'none';
                    
                    // Afficher une erreur
                    showAlert('Une erreur est survenue lors du chargement des réclamations.', 'error');
                    console.error('Erreur:', error);
                });
        }
        
        // Fonction pour générer la pagination
        function generatePagination(pagination) {
            const paginationContainer = document.getElementById('pagination');
            paginationContainer.innerHTML = '';
            
            if (pagination.total_pages > 1) {
                // Bouton précédent
                const prevDisabled = pagination.current_page <= 1;
                paginationContainer.innerHTML += `
                    <div class="page-item ${prevDisabled ? 'disabled' : ''}" data-page="${pagination.current_page - 1}" ${prevDisabled ? 'aria-disabled="true"' : ''}>
                        <i class="fas fa-chevron-left"></i>
                    </div>
                `;
                
                // Pages
                for (let i = 1; i <= pagination.total_pages; i++) {
                    paginationContainer.innerHTML += `
                        <div class="page-item ${pagination.current_page == i ? 'active' : ''}" data-page="${i}">
                            ${i}
                        </div>
                    `;
                }
                
                // Bouton suivant
                const nextDisabled = pagination.current_page >= pagination.total_pages;
                paginationContainer.innerHTML += `
                    <div class="page-item ${nextDisabled ? 'disabled' : ''}" data-page="${pagination.current_page + 1}" ${nextDisabled ? 'aria-disabled="true"' : ''}>
                        <i class="fas fa-chevron-right"></i>
                    </div>
                `;
                
                // Ajouter les écouteurs d'événements
                document.querySelectorAll('.page-item:not(.disabled)').forEach(item => {
                    item.addEventListener('click', function() {
                        const page = this.getAttribute('data-page');
                        loadComplaints(currentFilter, page);
                    });
                });
            }
        }
        
        // Fonction pour afficher une alerte
        function showAlert(message, type = 'success') {
            const alertsContainer = document.getElementById('alerts-container');
            
            const alert = document.createElement('div');
            alert.className = `alert alert-${type}`;
            alert.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check' : 'exclamation'}-circle"></i>
                ${message}
            `;
            
            alertsContainer.appendChild(alert);
            
            // Auto-hide après 5 secondes
            setTimeout(() => {
                alert.style.opacity = '0';
                setTimeout(() => {
                    alertsContainer.removeChild(alert);
                }, 500);
            }, 5000);
        }
        
        // Écouteurs d'événements pour les onglets
        document.querySelectorAll('.tab').forEach(tab => {
            tab.addEventListener('click', function() {
                const filter = this.getAttribute('data-filter');
                loadComplaints(filter, 1);
            });
        });
        
        // Écouteur d'événement pour le formulaire de nouvelle réclamation
        document.getElementById('complaint-form').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            formData.append('ajax_submit', 'true');
            
            // Désactiver le bouton de soumission
            const submitBtn = document.getElementById('submit-btn');
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Envoi...';
            
            // Envoyer la requête AJAX
            fetch('reclamations.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                // Réactiver le bouton de soumission
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Soumettre';
                
                if (data.success) {
                    // Afficher un message de succès
                    showAlert(data.message, 'success');
                    
                    // Réinitialiser le formulaire
                    document.getElementById('complaint-form').reset();
                    
                    // Masquer le formulaire
                    document.getElementById('new-complaint-form').classList.remove('active');
                    document.getElementById('new-complaint-btn').style.display = 'flex';
                    
                    // Recharger les réclamations
                    loadComplaints(currentFilter, 1);
                } else {
                    // Afficher un message d'erreur
                    showAlert(data.message, 'error');
                }
            })
            .catch(error => {
                // Réactiver le bouton de soumission
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Soumettre';
                
                // Afficher un message d'erreur
                showAlert('Une erreur est survenue lors de la soumission de votre réclamation.', 'error');
                console.error('Erreur:', error);
            });
        });
        
        // Écouteur d'événement pour le type de réclamation
        const typeReclamation = document.getElementById('type_reclamation');
        const objetPersonnaliseGroup = document.getElementById('objet_personnalise_group');
        const objetPersonnalise = document.getElementById('objet_personnalise');
        
        typeReclamation.addEventListener('change', function() {
            if (this.value === 'autre') {
                objetPersonnaliseGroup.classList.remove('hidden');
                objetPersonnalise.setAttribute('required', 'required');
            } else {
                objetPersonnaliseGroup.classList.add('hidden');
                objetPersonnalise.removeAttribute('required');
            }
        });
        
        // Écouteurs d'événements pour les boutons de nouvelle réclamation
        const newComplaintBtn = document.getElementById('new-complaint-btn');
        const emptyNewComplaintBtn = document.getElementById('empty-new-complaint-btn');
        const newComplaintForm = document.getElementById('new-complaint-form');
        const cancelBtn = document.getElementById('cancel-btn');
        
        newComplaintBtn.addEventListener('click', () => {
            newComplaintForm.classList.add('active');
            newComplaintBtn.style.display = 'none';
            
            // Scroll to form
            newComplaintForm.scrollIntoView({ behavior: 'smooth' });
        });
        
        if (emptyNewComplaintBtn) {
            emptyNewComplaintBtn.addEventListener('click', () => {
                newComplaintForm.classList.add('active');
                
                // Scroll to form
                newComplaintForm.scrollIntoView({ behavior: 'smooth' });
            });
        }
        
        cancelBtn.addEventListener('click', () => {
            newComplaintForm.classList.remove('active');
            newComplaintBtn.style.display = 'flex';
        });
        
        // Header scroll effect
        const header = document.getElementById('header');
        window.addEventListener('scroll', () => {
            if (window.scrollY > 50) {
                header.classList.add('scrolled');
            } else {
                header.classList.remove('scrolled');
            }
        });
        
        // Mobile menu toggle
        const mobileToggle = document.getElementById('mobile-toggle');
        const navMenu = document.getElementById('nav-menu');
        
        mobileToggle.addEventListener('click', () => {
            navMenu.classList.toggle('active');
            mobileToggle.innerHTML = navMenu.classList.contains('active') 
                ? '<i class="fas fa-times"></i>' 
                : '<i class="fas fa-bars"></i>';
        });
        
        // User dropdown toggle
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
        
        // Charger les réclamations au chargement de la page
        document.addEventListener('DOMContentLoaded', () => {
            loadComplaints(currentFilter, currentPage);
        });
    </script>
</body>
</html>

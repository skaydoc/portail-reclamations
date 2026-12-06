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
$admin_query = $conn->prepare("SELECT nom, prenom, image_url FROM utilisateur WHERE id_utilisateur = ?");
$admin_query->bind_param("i", $admin_id);
$admin_query->execute();
$admin_result = $admin_query->get_result();
$admin_data = $admin_result->fetch_assoc();

// Handle assignment action
$message = '';
if (isset($_POST['assign_complaint'])) {
    $complaint_id = $_POST['complaint_id'];
    $admin_id = $_SESSION['user_id']; // Retrieve the admin's user ID from the session
    
    // Update the complaint status to "en cours" and assign it to the admin
    $update_query = $conn->prepare("UPDATE reclamation SET satus = 'en cours', id_admin = ? WHERE id_reclamation = ?");
    $update_query->bind_param("ii", $admin_id, $complaint_id);
    
    if ($update_query->execute()) {
        $message = '<div class="alert success">La réclamation a été attribuée avec succès.</div>';
    } else {
        $message = '<div class="alert error">Erreur lors de l\'attribution de la réclamation.</div>';
    }
}

// Get unassigned complaints
$unassigned_query = $conn->query("
    SELECT r.id_reclamation, r.objet, r.date, r.temps, u.nom, u.prenom, u.email
    FROM reclamation r
    JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
    WHERE r.satus = 'non attribuer'
    ORDER BY r.date DESC, r.temps DESC
");

$unassigned_complaints = [];
while ($row = $unassigned_query->fetch_assoc()) {
    $unassigned_complaints[] = $row;
}

// Get in-progress complaints assigned to this admin
$in_progress_query = $conn->prepare("
    SELECT r.id_reclamation, r.objet, r.date, r.temps, u.nom, u.prenom, u.email
    FROM reclamation r
    JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
    WHERE r.satus = 'en cours' AND r.id_admin = ?
    ORDER BY r.date DESC, r.temps DESC
");
$in_progress_query->bind_param("i", $admin_id);
$in_progress_query->execute();
$in_progress_result = $in_progress_query->get_result();

$in_progress_complaints = [];
while ($row = $in_progress_result->fetch_assoc()) {
    $in_progress_complaints[] = $row;
}

// Get resolved complaints handled by this admin
$resolved_query = $conn->prepare("
    SELECT r.id_reclamation, r.objet, r.date, r.temps, u.nom, u.prenom, u.email
    FROM reclamation r
    JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
    WHERE r.satus = 'resolue' AND r.id_admin = ?
    ORDER BY r.date DESC, r.temps DESC
");
$resolved_query->bind_param("i", $admin_id);
$resolved_query->execute();
$resolved_result = $resolved_query->get_result();

$resolved_complaints = [];
while ($row = $resolved_result->fetch_assoc()) {
    $resolved_complaints[] = $row;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Réclamations Non Attribuées - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        .alert {
            padding: 12px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        .alert.success {
            background-color: rgba(6, 214, 160, 0.2);
            color: var(--success);
            border-left: 4px solid var(--success);
        }
        .alert.error {
            background-color: rgba(239, 71, 111, 0.2);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }
        .complaint-card {
            background-color: white;
            border-radius: var(--card-border-radius);
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.5rem;
            overflow: hidden;
            transition: all 0.3s;
        }
        .complaint-card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-3px);
        }
        .complaint-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--gray-light);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .complaint-title {
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark);
        }
        .complaint-date {
            font-size: 0.875rem;
            color: var(--gray);
        }
        .complaint-body {
            padding: 1.5rem;
        }
        .complaint-info {
            display: flex;
            flex-wrap: wrap;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        .complaint-info-item {
            display: flex;
            align-items: center;
        }
        .complaint-info-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary-light);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
        }
        .complaint-info-content {
            display: flex;
            flex-direction: column;
        }
        .complaint-info-label {
            font-size: 0.75rem;
            color: var(--gray);
        }
        .complaint-info-value {
            font-weight: 500;
        }
        .complaint-content {
            background-color: #f8fafc;
            padding: 1.5rem;
            border-radius: 0.5rem;
            margin-bottom: 1.5rem;
        }
        .complaint-actions {
            display: flex;
            justify-content: flex-end;
        }
        .btn-assign {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 0.5rem;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            transition: all 0.2s;
        }
        .btn-assign:hover {
            background-color: var(--primary-dark);
        }
        .btn-assign i {
            margin-right: 0.5rem;
        }
        .btn-assign a {
            color: white;
            text-decoration: none;
        }
        .empty-state {
            text-align: center;
            padding: 3rem;
            background-color: white;
            border-radius: var(--card-border-radius);
            box-shadow: var(--shadow-sm);
        }
        .empty-state-icon {
            font-size: 4rem;
            color: var(--gray-light);
            margin-bottom: 1.5rem;
        }
        .empty-state-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        .empty-state-text {
            color: var(--gray);
            margin-bottom: 1.5rem;
        }
        /* Tabs styling */
        .tabs {
            display: flex;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid var(--gray-light);
        }
        .tab {
            padding: 1rem 1.5rem;
            font-weight: 500;
            color: var(--gray);
            cursor: pointer;
            position: relative;
            transition: all 0.2s;
        }
        .tab:hover {
            color: var(--primary);
        }
        .tab.active {
            color: var(--primary);
        }
        .tab.active::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            width: 100%;
            height: 3px;
            background-color: var(--primary);
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .tab-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background-color: var(--gray-light);
            color: var(--gray);
            font-size: 0.75rem;
            margin-left: 0.5rem;
        }
        .tab.active .tab-badge {
            background-color: var(--primary);
            color: white;
        }

        /* Status badges */
        .status-badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 1rem;
            font-size: 0.75rem;
            font-weight: 500;
        }
        .status-non-attribuer {
            background-color: rgba(107, 114, 128, 0.2);
            color: #4b5563;
        }
        .status-en-cours {
            background-color: rgba(59, 130, 246, 0.2);
            color: #2563eb;
        }
        .status-resolue {
            background-color: rgba(16, 185, 129, 0.2);
            color: #059669;
        }

        /* Chat button */
        .btn-chat {
            background-color: var(--primary-light);
            color: white;
            border: none;
            padding: 0.75rem;
            border-radius: 0.5rem;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            margin-right: 0.75rem;
        }
        .btn-chat:hover {
            background-color: var(--primary);
        }

        /* Table styling */
        .complaints-table {
            width: 100%;
            border-collapse: collapse;
            background-color: white;
            border-radius: var(--card-border-radius);
            box-shadow: var(--shadow-sm);
            overflow: hidden;
        }
        .complaints-table th {
            background-color: #f8fafc;
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            color: var(--gray);
            border-bottom: 1px solid var(--gray-light);
        }
        .complaints-table td {
            padding: 1rem;
            border-bottom: 1px solid var(--gray-light);
            vertical-align: middle;
        }
        .complaints-table tr:last-child td {
            border-bottom: none;
        }
        .complaints-table tr:hover {
            background-color: #f8fafc;
        }
        .table-actions {
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }
        .table-actions a {
           
            text-decoration: none;
        }
        .client-info {
            display: flex;
            flex-direction: column;
        }
        .client-name {
            font-weight: 500;
        }
        .client-email {
            font-size: 0.875rem;
            color: var(--gray);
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
                <a href="reclamations.php" class="active">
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
                <a href="profil.php">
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
                    <img src="../image/logo.png" alt="Logo">
                </div>
                <div class="logo-text">Système de Réclamation</div>
            </div>
            <div class="header-right">
                <div class="user-menu">
                    <button class="user-button" id="user-button">
                        <img src="../<?php echo $admin_data['image_url'] ?>" alt="Profile" class="user-avatar">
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
            <div class="welcome-message">Gestion des Réclamations</div>
            <div class="welcome-subtitle">Consultez et gérez les réclamations des clients</div>
            
            <?php echo $message; ?>
            
            <!-- Tabs -->
            <div class="tabs">
                <div class="tab active" data-tab="non-attribuees">
                    Non attribuées <span class="tab-badge"><?php echo count($unassigned_complaints); ?></span>
                </div>
                <div class="tab" data-tab="en-cours">
                    En cours <span class="tab-badge"><?php echo count($in_progress_complaints); ?></span>
                </div>
                <div class="tab" data-tab="resolues">
                    Résolues <span class="tab-badge"><?php echo count($resolved_complaints); ?></span>
                </div>
            </div>
            
            <!-- Non attribuées -->
            <div class="tab-content active" id="non-attribuees">
    <?php if (count($unassigned_complaints) > 0): ?>
        <table class="complaints-table">
            <thead>
                <tr>
                    <th>Référence</th>
                    <th>Objet</th>
                    <th>Client</th>
                    <th>Date</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($unassigned_complaints as $complaint): ?>
                <tr>
                    <td>#<?php echo $complaint['id_reclamation']; ?></td>
                    <td><?php echo htmlspecialchars($complaint['objet']); ?></td>
                    <td>
                        <div class="client-info">
                            <span class="client-name"><?php echo htmlspecialchars($complaint['prenom'] . ' ' . $complaint['nom']); ?></span>
                            <span class="client-email"><?php echo htmlspecialchars($complaint['email']); ?></span>
                        </div>
                    </td>
                    <td><?php echo date('d/m/Y', strtotime($complaint['date'])) . ' à ' . date('H:i', strtotime($complaint['temps'])); ?></td>
                    <td><span class="status-badge status-non-attribuer">Non attribuée</span></td>
                    <td>
                        <div class="table-actions">
                            <form method="post" action="">
                                <input type="hidden" name="complaint_id" value="<?php echo $complaint['id_reclamation']; ?>">
                                <button type="submit" name="assign_complaint" class="btn-assign">
                                    <i class="fas fa-user-check"></i> S'attribuer
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="empty-state-title">Aucune réclamation non attribuée</div>
            <div class="empty-state-text">Toutes les réclamations ont été attribuées. Bon travail!</div>
            <button class="btn-assign">
                <i class="fas fa-arrow-left"></i> <a href="index.php">Retour au tableau de bord</a>
            </button>
        </div>
    <?php endif; ?>
</div>
            
            <!-- En cours -->
            <div class="tab-content" id="en-cours">
    <?php if (count($in_progress_complaints) > 0): ?>
        <table class="complaints-table">
            <thead>
                <tr>
                    <th>Référence</th>
                    <th>Objet</th>
                    <th>Client</th>
                    <th>Date</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($in_progress_complaints as $complaint): ?>
                <tr>
                    <td>#<?php echo $complaint['id_reclamation']; ?></td>
                    <td><?php echo htmlspecialchars($complaint['objet']); ?></td>
                    <td>
                        <div class="client-info">
                            <span class="client-name"><?php echo htmlspecialchars($complaint['prenom'] . ' ' . $complaint['nom']); ?></span>
                            <span class="client-email"><?php echo htmlspecialchars($complaint['email']); ?></span>
                        </div>
                    </td>
                    <td><?php echo date('d/m/Y', strtotime($complaint['date'])) . ' à ' . date('H:i', strtotime($complaint['temps'])); ?></td>
                    <td><span class="status-badge status-en-cours">En cours</span></td>
                    <td>
                        <div class="table-actions">
                            <a href="messages.php" class="btn-chat" title="Accéder au chat">
                                <i class="fas fa-comments"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fas fa-clipboard-list"></i>
            </div>
            <div class="empty-state-title">Aucune réclamation en cours</div>
            <div class="empty-state-text">Vous n'avez pas de réclamations en cours de traitement.</div>
        </div>
    <?php endif; ?>
</div>
            
            <!-- Résolues -->
            <div class="tab-content" id="resolues">
    <?php if (count($resolved_complaints) > 0): ?>
        <table class="complaints-table">
            <thead>
                <tr>
                    <th>Référence</th>
                    <th>Objet</th>
                    <th>Client</th>
                    <th>Date</th>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resolved_complaints as $complaint): ?>
                <tr>
                    <td>#<?php echo $complaint['id_reclamation']; ?></td>
                    <td><?php echo htmlspecialchars($complaint['objet']); ?></td>
                    <td>
                        <div class="client-info">
                            <span class="client-name"><?php echo htmlspecialchars($complaint['prenom'] . ' ' . $complaint['nom']); ?></span>
                            <span class="client-email"><?php echo htmlspecialchars($complaint['email']); ?></span>
                        </div>
                    </td>
                    <td><?php echo date('d/m/Y', strtotime($complaint['date'])) . ' à ' . date('H:i', strtotime($complaint['temps'])); ?></td>
                    <td><span class="status-badge status-resolue">Résolue</span></td>
                    <td>
                        <div class="table-actions">
                            <a href="messages.php" class="btn-chat" title="Voir l'historique du chat">
                                <i class="fas fa-history"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <i class="fas fa-check-double"></i>
            </div>
            <div class="empty-state-title">Aucune réclamation résolue</div>
            <div class="empty-state-text">Vous n'avez pas encore résolu de réclamations.</div>
        </div>
    <?php endif; ?>
</div>
        </main>
        
        <!-- Footer -->
        <footer class="footer">
            <div class="footer-left">
                &copy; <?php echo date('Y'); ?> Système de Gestion des Réclamations. Tous droits réservés.
            </div>
        </footer>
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
        
        // Auto-hide alert messages after 5 seconds
        const alerts = document.querySelectorAll('.alert');
        if (alerts.length > 0) {
            setTimeout(() => {
                alerts.forEach(alert => {
                    alert.style.opacity = '0';
                    alert.style.transition = 'opacity 0.5s';
                    setTimeout(() => {
                        alert.style.display = 'none';
                    }, 500);
                });
            }, 5000);
        }

        // Tab switching
        const tabs = document.querySelectorAll('.tab');
        const tabContents = document.querySelectorAll('.tab-content');

        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                const tabId = tab.getAttribute('data-tab');
                
                // Remove active class from all tabs and contents
                tabs.forEach(t => t.classList.remove('active'));
                tabContents.forEach(c => c.classList.remove('active'));
                
                // Add active class to clicked tab and corresponding content
                tab.classList.add('active');
                document.getElementById(tabId).classList.add('active');
            });
        });
    </script>
</body>
</html>

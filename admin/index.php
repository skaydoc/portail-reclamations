<?php
require_once __DIR__ . '/../database-config.php';
// Start session
session_start();


// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '1') {
    header('Location: ../login.php');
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

// Get total clients (users with role 2)
$clients_query = $conn->query("SELECT COUNT(*) as total FROM utilisateur WHERE role = '2'");
$total_clients = $clients_query->fetch_assoc()['total'];

// Get total complaints
$complaints_query = $conn->query("SELECT COUNT(*) as total FROM reclamation");
$total_complaints = $complaints_query->fetch_assoc()['total'];

// Get complaints by status
$unassigned_query = $conn->query("SELECT COUNT(*) as total FROM reclamation WHERE satus = 'non attribuer'");
$in_progress_query = $conn->query("SELECT COUNT(*) as total FROM reclamation WHERE satus = 'en cours'");
$resolved_query = $conn->query("SELECT COUNT(*) as total FROM reclamation WHERE satus = 'resolue'");

$unassigned_complaints = $unassigned_query->fetch_assoc()['total'];
$in_progress_complaints = $in_progress_query->fetch_assoc()['total'];
$resolved_complaints = $resolved_query->fetch_assoc()['total'];

// Get most frequent problems
$frequent_problems_query = $conn->query("
    SELECT objet, COUNT(*) as count 
    FROM reclamation 
    GROUP BY objet 
    ORDER BY count DESC 
    LIMIT 5
");
$frequent_problems = [];
while ($row = $frequent_problems_query->fetch_assoc()) {
    $frequent_problems[] = $row;
}

// Get monthly resolution data for chart
$monthly_data_query = $conn->query("
    SELECT 
        MONTH(date) as month, 
        COUNT(CASE WHEN satus = 'resolue' THEN 1 END) as resolved,
        COUNT(CASE WHEN satus = 'en cours' THEN 1 END) as in_progress,
        COUNT(CASE WHEN satus = 'non attribuer' THEN 1 END) as unassigned
    FROM reclamation
    WHERE YEAR(date) = YEAR(CURRENT_DATE)
    GROUP BY MONTH(date)
    ORDER BY MONTH(date)
");
$monthly_data = [];
while ($row = $monthly_data_query->fetch_assoc()) {
    $monthly_data[] = $row;
}

// Get recent complaints (3)
$recent_complaints_query = $conn->query("
    SELECT r.id_reclamation, r.objet, r.date, r.satus, u.nom, u.prenom
    FROM reclamation r
    JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
    ORDER BY r.date DESC, r.temps DESC
    LIMIT 3
");
$recent_complaints = [];
while ($row = $recent_complaints_query->fetch_assoc()) {
    $recent_complaints[] = $row;
}

// Calculer les pourcentages de croissance
// Pour les clients
$last_month = date('Y-m-d', strtotime('-1 month'));
$clients_last_month_query = $conn->query("SELECT COUNT(*) as total FROM utilisateur WHERE role = '2' AND ddn < '$last_month'");
$clients_last_month = $clients_last_month_query->fetch_assoc()['total'];
$clients_growth = $clients_last_month > 0 ? round(($total_clients - $clients_last_month) / $clients_last_month * 100) : 0;

// Pour les réclamations
$complaints_last_month_query = $conn->query("SELECT COUNT(*) as total FROM reclamation WHERE date < '$last_month'");
$complaints_last_month = $complaints_last_month_query->fetch_assoc()['total'];
$complaints_growth = $complaints_last_month > 0 ? round(($total_complaints - $complaints_last_month) / $complaints_last_month * 100) : 0;

// Pour les réclamations résolues
$resolved_last_month_query = $conn->query("SELECT COUNT(*) as total FROM reclamation WHERE satus = 'resolue' AND date < '$last_month'");
$resolved_last_month = $resolved_last_month_query->fetch_assoc()['total'];
$resolved_growth = $resolved_last_month > 0 ? round(($resolved_complaints - $resolved_last_month) / $resolved_last_month * 100) : 0;

$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de Bord Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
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
                <a href="index.php" class="active">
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
            <div class="welcome-message">Bonjour, <?php echo $admin_data['prenom']; ?> 👋</div>
            <div class="welcome-subtitle">Voici un aperçu de votre système de gestion des réclamations</div>
            
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: var(--primary);">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-title">Clients Totaux</div>
                    <div class="stat-value"><?php echo $total_clients; ?></div>
                    <div class="stat-trend <?php echo $clients_growth >= 0 ? 'up' : 'down'; ?>">
                        <i class="fas fa-arrow-<?php echo $clients_growth >= 0 ? 'up' : 'down'; ?>"></i>
                        <span><?php echo abs($clients_growth); ?>% ce mois</span>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: var(--secondary);">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <div class="stat-title">Réclamations Totales</div>
                    <div class="stat-value"><?php echo $total_complaints; ?></div>
                    <div class="stat-trend <?php echo $complaints_growth >= 0 ? 'up' : 'down'; ?>">
                        <i class="fas fa-arrow-<?php echo $complaints_growth >= 0 ? 'up' : 'down'; ?>"></i>
                        <span><?php echo abs($complaints_growth); ?>% ce mois</span>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: var(--warning);">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-title">Non Attribuées</div>
                    <div class="stat-value"><?php echo $unassigned_complaints; ?></div>
                    <div class="stat-trend <?php echo $unassigned_complaints > 0 ? 'up' : 'down'; ?>">
                        <i class="fas fa-<?php echo $unassigned_complaints > 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                        <span><?php echo $unassigned_complaints > 0 ? 'Nécessite attention' : 'Tout est attribué'; ?></span>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: var(--accent);">
                        <i class="fas fa-spinner"></i>
                    </div>
                    <div class="stat-title">En Cours</div>
                    <div class="stat-value"><?php echo $in_progress_complaints; ?></div>
                    <div class="stat-trend up">
                        <i class="fas fa-arrow-up"></i>
                        <span>En traitement</span>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: var(--success);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-title">Résolues</div>
                    <div class="stat-value"><?php echo $resolved_complaints; ?></div>
                    <div class="stat-trend <?php echo $resolved_growth >= 0 ? 'up' : 'down'; ?>">
                        <i class="fas fa-arrow-<?php echo $resolved_growth >= 0 ? 'up' : 'down'; ?>"></i>
                        <span><?php echo abs($resolved_growth); ?>% ce mois</span>
                    </div>
                </div>
            </div>
            
            <div class="chart-container">
                <div class="chart-card">
                    <div class="chart-header">
                        <div class="chart-title">Progression des Réclamations par Mois</div>
                        <div class="chart-actions">
                            <button class="chart-action" title="Télécharger">
                                <i class="fas fa-download"></i>
                            </button>
                            <button class="chart-action" title="Actualiser">
                                <i class="fas fa-sync-alt"></i>
                            </button>
                        </div>
                    </div>
                    <div class="chart-body">
                        <canvas id="monthlyChart"></canvas>
                    </div>
                </div>
                
                <div class="chart-card">
                    <div class="chart-header">
                        <div class="chart-title">Problèmes Fréquents</div>
                        <div class="chart-actions">
                            <button class="chart-action" title="Voir tous">
                                <i class="fas fa-external-link-alt"></i>
                            </button>
                        </div>
                    </div>
                    <ul class="problem-list">
                        <?php foreach ($frequent_problems as $problem): ?>
                            <li class="problem-item">
                                <span class="problem-text"><?php echo substr($problem['objet'], 0, 30) . (strlen($problem['objet']) > 30 ? '...' : ''); ?></span>
                                <span class="problem-count"><?php echo $problem['count']; ?></span>
                            </li>
                        <?php endforeach; ?>
                        <?php if (empty($frequent_problems)): ?>
                            <li class="problem-item">
                                <span class="problem-text">Aucun problème fréquent trouvé</span>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
            
            <div class="recent-container">
                <div class="recent-card">
                    <div class="recent-header">
                        <div class="recent-title">Réclamations Récentes</div>
                        <a href="reclamations.php" class="recent-action">Voir tout <i class="fas fa-arrow-right"></i></a>
                    </div>
                    <?php foreach ($recent_complaints as $complaint): ?>
                        <div class="recent-item">
                            <div class="recent-item-title"><?php echo substr($complaint['objet'], 0, 50) . (strlen($complaint['objet']) > 50 ? '...' : ''); ?></div>
                            <div class="recent-item-info">
                                <div class="recent-item-user">
                                    <span><?php echo $complaint['prenom'] . ' ' . $complaint['nom']; ?></span>
                                </div>
                                <div class="recent-item-date"><?php echo date('d/m/Y', strtotime($complaint['date'])); ?></div>
                            </div>
                            <div style="margin-top: 0.5rem;">
                                <span class="status-badge status-<?php echo str_replace(' ', '-', $complaint['satus']); ?>">
                                    <?php 
                                        switch($complaint['satus']) {
                                            case 'non attribuer':
                                                echo 'Non attribuée';
                                                break;
                                            case 'en cours':
                                                echo 'En cours';
                                                break;
                                            case 'resolue':
                                                echo 'Résolue';
                                                break;
                                            default:
                                                echo $complaint['satus'];
                                        }
                                    ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (empty($recent_complaints)): ?>
                        <div class="recent-item">
                            <div class="recent-item-title">Aucune réclamation récente</div>
                        </div>
                    <?php endif; ?>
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
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        // Monthly chart data
        const monthlyData = <?php echo json_encode($monthly_data); ?>;
        
        // Prepare data for Chart.js
        const months = [];
        const resolvedData = [];
        const inProgressData = [];
        const unassignedData = [];
        
        // Month names in French
        const monthNames = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
        
        monthlyData.forEach(data => {
            months.push(monthNames[data.month - 1]);
            resolvedData.push(data.resolved);
            inProgressData.push(data.in_progress);
            unassignedData.push(data.unassigned);
        });
        
        // Create chart
        const ctx = document.getElementById('monthlyChart').getContext('2d');
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: months,
                datasets: [
                    {
                        label: 'Résolues',
                        data: resolvedData,
                        backgroundColor: '#06d6a0',
                        borderColor: '#06d6a0',
                        borderWidth: 1,
                        borderRadius: 5
                    },
                    {
                        label: 'En cours',
                        data: inProgressData,
                        backgroundColor: '#4895ef',
                        borderColor: '#4895ef',
                        borderWidth: 1,
                        borderRadius: 5
                    },
                    {
                        label: 'Non attribuées',
                        data: unassignedData,
                        backgroundColor: '#ffd166',
                        borderColor: '#ffd166',
                        borderWidth: 1,
                        borderRadius: 5
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                },
                plugins: {
                    legend: {
                        position: 'top',
                    }
                }
            }
        });
    </script>
</body>
</html>

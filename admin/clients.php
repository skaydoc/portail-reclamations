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

// Pagination settings
$records_per_page = 10;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$offset = ($page - 1) * $records_per_page;

// Search parameters
$search_nom = isset($_GET['nom']) ? $_GET['nom'] : '';
$search_prenom = isset($_GET['prenom']) ? $_GET['prenom'] : '';
$search_cin = isset($_GET['cin']) ? $_GET['cin'] : '';

// Build the query with search conditions
$where_conditions = ["role = '2'"]; // Only get clients (role 2)
$params = [];
$types = '';

if (!empty($search_nom)) {
    $where_conditions[] = "nom LIKE ?";
    $params[] = "%$search_nom%";
    $types .= 's';
}

if (!empty($search_prenom)) {
    $where_conditions[] = "prenom LIKE ?";
    $params[] = "%$search_prenom%";
    $types .= 's';
}

if (!empty($search_cin)) {
    $where_conditions[] = "cin LIKE ?";
    $params[] = "%$search_cin%";
    $types .= 's';
}

$where_clause = implode(' AND ', $where_conditions);

// Count total records for pagination
$count_query = "SELECT COUNT(*) as total FROM utilisateur WHERE $where_clause";
$count_stmt = $conn->prepare($count_query);

if (!empty($types)) {
    $count_stmt->bind_param($types, ...$params);
}

$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Get clients with pagination and search
$clients_query = "SELECT id_utilisateur, nom, prenom, email, telephone, cin, ddn, sexe, image_url 
                 FROM utilisateur 
                 WHERE $where_clause 
                 ORDER BY nom, prenom 
                 LIMIT ?, ?";

$clients_stmt = $conn->prepare($clients_query);

// Add pagination parameters
$params[] = $offset;
$params[] = $records_per_page;
$types .= 'ii';

$clients_stmt->bind_param($types, ...$params);
$clients_stmt->execute();
$clients_result = $clients_stmt->get_result();

$clients = [];
while ($row = $clients_result->fetch_assoc()) {
    $clients[] = $row;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Clients - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <link rel="stylesheet" href="../css/clients.css">
    <style>
        /* Style for password container */
        .password-container {
            position: relative;
        }
        
        /* Style for password toggle button */
        .password-toggle {
            
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            cursor: pointer;
            color: #64748b;
        }
    </style>
</head>
<body>
    <!-- Loading Spinner -->
    <div class="loading-spinner" id="loading-spinner">
        <div class="spinner"></div>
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
                <a href="clients.php" class="active">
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
            <div class="welcome-message">Gestion des Clients</div>
            <div class="welcome-subtitle">Recherchez, ajoutez, modifiez ou supprimez des clients</div>
            
            <!-- Search Form -->
            <div class="search-container">
                <form id="search-form" class="search-form" method="get" action="clients.php">
                    <div class="form-group">
                        <label for="nom" class="form-label">Nom</label>
                        <input type="text" id="nom" name="nom" class="form-control" value="<?php echo htmlspecialchars($search_nom); ?>" placeholder="Rechercher par nom">
                    </div>
                    <div class="form-group">
                        <label for="prenom" class="form-label">Prénom</label>
                        <input type="text" id="prenom" name="prenom" class="form-control" value="<?php echo htmlspecialchars($search_prenom); ?>" placeholder="Rechercher par prénom">
                    </div>
                    <div class="form-group">
                        <label for="cin" class="form-label">CIN</label>
                        <input type="text" id="cin" name="cin" class="form-control" value="<?php echo htmlspecialchars($search_cin); ?>" placeholder="Rechercher par CIN">
                    </div>
                </form>
                
                <div class="search-actions">
                    <button type="button" id="add-client-btn" class="add-client-btn">
                        <i class="fas fa-user-plus"></i> Ajouter un client
                    </button>
                    
                    <div class="search-buttons">
                        <button type="button" id="reset-search" class="btn btn-secondary">
                            <i class="fas fa-redo"></i> Réinitialiser
                        </button>
                        <button type="submit" form="search-form" class="btn btn-primary">
                            <i class="fas fa-search"></i> Rechercher
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Clients List -->
            <div class="clients-container">
                <div class="clients-header">
                    <div class="clients-title">Liste des Clients</div>
                    <div class="clients-count"><?php echo $total_records; ?> clients</div>
                </div>
                
                <div class="clients-table-container">
                    <table class="clients-table" id="clients-table">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Email</th>
                                <th>Téléphone</th>
                                <th>CIN</th>
                                <th>Date de naissance</th>
                                <th>Sexe</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($clients) > 0): ?>
                                <?php foreach ($clients as $client): ?>
                                    <tr data-id="<?php echo $client['id_utilisateur']; ?>">
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 0.75rem;">
                                                <img src="../<?php echo $client['image_url']; ?>" alt="Avatar" class="client-avatar">
                                                <div>
                                                    <div class="client-name"><?php echo htmlspecialchars($client['prenom'] . ' ' . $client['nom']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="client-email"><?php echo htmlspecialchars($client['email']); ?></td>
                                        <td><?php echo htmlspecialchars($client['telephone']); ?></td>
                                        <td><?php echo htmlspecialchars($client['cin']); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($client['ddn'])); ?></td>
                                        <td><?php echo $client['sexe'] == 'h' ? 'Homme' : 'Femme'; ?></td>
                                        <td>
                                            <div class="client-actions">
                                                <button class="action-btn action-btn-edit edit-client-btn" data-id="<?php echo $client['id_utilisateur']; ?>" title="Modifier">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="action-btn action-btn-delete delete-client-btn" data-id="<?php echo $client['id_utilisateur']; ?>" title="Supprimer">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7">
                                        <div class="empty-state">
                                            <div class="empty-state-icon">
                                                <i class="fas fa-users"></i>
                                            </div>
                                            <div class="empty-state-title">Aucun client trouvé</div>
                                            <div class="empty-state-text">Aucun client ne correspond à vos critères de recherche.</div>
                                            <a href="clients.php" class="btn btn-primary">
                                                <i class="fas fa-redo"></i> Réinitialiser la recherche
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <a href="?page=1&nom=<?php echo urlencode($search_nom); ?>&prenom=<?php echo urlencode($search_prenom); ?>&cin=<?php echo urlencode($search_cin); ?>" class="pagination-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <i class="fas fa-angle-double-left"></i>
                    </a>
                    <a href="?page=<?php echo $page - 1; ?>&nom=<?php echo urlencode($search_nom); ?>&prenom=<?php echo urlencode($search_prenom); ?>&cin=<?php echo urlencode($search_cin); ?>" class="pagination-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <i class="fas fa-angle-left"></i>
                    </a>
                    
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($start_page + 4, $total_pages);
                    
                    if ($end_page - $start_page < 4 && $start_page > 1) {
                        $start_page = max(1, $end_page - 4);
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++):
                    ?>
                        <a href="?page=<?php echo $i; ?>&nom=<?php echo urlencode($search_nom); ?>&prenom=<?php echo urlencode($search_prenom); ?>&cin=<?php echo urlencode($search_cin); ?>" class="pagination-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <a href="?page=<?php echo $page + 1; ?>&nom=<?php echo urlencode($search_nom); ?>&prenom=<?php echo urlencode($search_prenom); ?>&cin=<?php echo urlencode($search_cin); ?>" class="pagination-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <i class="fas fa-angle-right"></i>
                    </a>
                    <a href="?page=<?php echo $total_pages; ?>&nom=<?php echo urlencode($search_nom); ?>&prenom=<?php echo urlencode($search_prenom); ?>&cin=<?php echo urlencode($search_cin); ?>" class="pagination-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <i class="fas fa-angle-double-right"></i>
                    </a>
                </div>
            <?php endif; ?>
        </main>
        
        <!-- Footer -->
        <footer class="footer">
            <div class="footer-left">
                &copy; <?php echo date('Y'); ?> Système de Gestion des Réclamations. Tous droits réservés.
            </div>
        </footer>
    </div>
    
    <!-- Add/Edit Client Modal -->
    <div class="modal" id="client-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modal-title">Ajouter un client</h3>
                <button type="button" class="modal-close" id="close-modal">&times;</button>
            </div>
            <div class="modal-body">
                <form id="client-form" enctype="multipart/form-data">
                    <input type="hidden" id="client-id" name="id_utilisateur" value="">
                    <input type="hidden" name="action" id="form-action" value="add">
                    <!-- Add hidden input for default image -->
                    <input type="hidden" name="default_image" value="image_utilisateur/profil.png">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="client-nom" class="form-label">Nom *</label>
                            <input type="text" id="client-nom" name="nom" class="form-control" required minlength="2" maxlength="45">
                            <div class="invalid-feedback" id="nom-feedback"></div>
                        </div>
                        <div class="form-group">
                            <label for="client-prenom" class="form-label">Prénom *</label>
                            <input type="text" id="client-prenom" name="prenom" class="form-control" required minlength="2" maxlength="45">
                            <div class="invalid-feedback" id="prenom-feedback"></div>
                        </div>
                        <div class="form-group">
                            <label for="client-email" class="form-label">Email *</label>
                            <input type="email" id="client-email" name="email" class="form-control" required maxlength="150">
                            <div class="invalid-feedback" id="email-feedback"></div>
                        </div>
                        <div class="form-group">
                            <label for="client-telephone" class="form-label">Téléphone *</label>
                            <input type="tel" id="client-telephone" name="telephone" class="form-control" required maxlength="10">  
                            <div class="invalid-feedback" id="telephone-feedback"></div>
                        </div>
                        <div class="form-group">
                            <label for="client-cin" class="form-label">CIN *</label>
                            <input type="text" id="client-cin" name="cin" class="form-control" required maxlength="7">
                            <div class="invalid-feedback" id="cin-feedback"></div>
                        </div>
                        <div class="form-group">
                            <label for="client-ddn" class="form-label">Date de naissance *</label>
                            <input type="date" id="client-ddn" name="ddn" class="form-control" required>
                            <div class="invalid-feedback" id="ddn-feedback"></div>
                        </div>
                        <div class="form-group form-grid-full">
                            <label class="form-label">Sexe *</label>
                            <div class="gender-options">
                                <div class="gender-option">
                                    <input type="radio" id="sexe-h" name="sexe" value="h" required>
                                    <label for="sexe-h">Homme</label>
                                </div>
                                <div class="gender-option">
                                    <input type="radio" id="sexe-f" name="sexe" value="f" required>
                                    <label for="sexe-f">Femme</label>
                                </div>
                            </div>
                            <div class="invalid-feedback" id="sexe-feedback"></div>
                        </div>
                        <div class="form-group" id="password-group">
                            <label for="client-mdp" class="form-label">Mot de passe *</label>
                            <div class="password-container">
                                <input type="password" id="client-mdp" name="mdp" class="form-control" minlength="8">
                                <span class="password-toggle" id="password-toggle">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                            <div class="invalid-feedback" id="mdp-feedback"></div>
                        </div>
                        <div class="form-group" id="confirm-password-group">
                            <label for="client-mdp-confirm" class="form-label">Confirmer le mot de passe *</label>
                            <div class="password-container">
                                <input type="password" id="client-mdp-confirm" name="mdp_confirm" class="form-control" minlength="8">
                            </div>
                            <div class="invalid-feedback" id="mdp-confirm-feedback"></div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="cancel-modal">Annuler</button>
                <button type="button" class="btn btn-primary" id="save-client">Enregistrer</button>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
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
        
        // Reset search form
        document.getElementById('reset-search').addEventListener('click', () => {
            window.location.href = 'clients.php';
        });
        
        // Form validation functions
        function validateName(name, fieldName) {
            if (!name) {
                return `Le ${fieldName} est requis`;
            }
            if (name.length < 2) {
                return `Le ${fieldName} doit contenir au moins 2 caractères`;
            }
            if (!/^[A-Za-zÀ-ÖØ-öø-ÿ\s-]+$/.test(name)) {
                return `Le ${fieldName} ne doit contenir que des lettres, espaces et tirets`;
            }
            return '';
        }
        
        function validateEmail(email) {
            if (!email) {
                return 'L\'email est requis';
            }
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                return 'Veuillez entrer une adresse email valide';
            }
            return '';
        }
        
        // Updated phone validation - must start with 06 or 07 and contain 10 digits
        function validatePhone(phone) {
            if (!phone) {
                return 'Le numéro de téléphone est requis';
            }
            if (!/^(06|07)[0-9]{8}$/.test(phone)) {
                return 'Le numéro de téléphone doit commencer par 06 ou 07 et contenir 10 chiffres';
            }
            return '';
        }
        
        // Updated CIN validation - must start with a letter followed by 6 digits
        function validateCIN(cin) {
            if (!cin) {
                return 'Le CIN est requis';
            }
            if (!/^[A-Za-z][0-9]{6}$/.test(cin)) {
                return 'Le CIN doit commencer par une lettre suivie de 6 chiffres';
            }
            return '';
        }
        
        // Updated date validation - must be at least 18 years old
        function validateDate(date) {
            if (!date) {
                return 'La date de naissance est requise';
            }
            
            const selectedDate = new Date(date);
            const today = new Date();
            
            // Calculate age
            let age = today.getFullYear() - selectedDate.getFullYear();
            const monthDiff = today.getMonth() - selectedDate.getMonth();
            
            if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < selectedDate.getDate())) {
                age--;
            }
            
            if (selectedDate > today) {
                return 'La date de naissance ne peut pas être dans le futur';
            }
            
            if (age < 18) {
                return 'Le client doit avoir au moins 18 ans';
            }
            
            const minDate = new Date();
            minDate.setFullYear(today.getFullYear() - 100); // 100 years ago
            
            if (selectedDate < minDate) {
                return 'La date de naissance est trop ancienne';
            }
            
            return '';
        }
        
        // Updated password validation with complexity requirements
        function validatePassword(password, isRequired) {
            if (isRequired && !password) {
                return 'Le mot de passe est requis';
            }
            
            if (password && password.length < 8) {
                return 'Le mot de passe doit contenir au moins 8 caractères';
            }
            
            if (password && !/[A-Z]/.test(password)) {
                return 'Le mot de passe doit contenir au moins une lettre majuscule';
            }
            
            if (password && !/[a-z]/.test(password)) {
                return 'Le mot de passe doit contenir au moins une lettre minuscule';
            }
            
            if (password && !/[0-9]/.test(password)) {
                return 'Le mot de passe doit contenir au moins un chiffre';
            }
            
            if (password && !/[^A-Za-z0-9]/.test(password)) {
                return 'Le mot de passe doit contenir au moins un caractère spécial';
            }
            
            return '';
        }
        
        function validateConfirmPassword(password, confirmPassword) {
            if (password && password !== confirmPassword) {
                return 'Les mots de passe ne correspondent pas';
            }
            return '';
        }
        
        // Real-time validation for email
        document.getElementById('client-email').addEventListener('blur', function() {
            const email = this.value.trim();
            const clientId = document.getElementById('client-id').value;
            
            if (email && validateEmail(email) === '') {
                // Check if email exists in database
                fetch(`ajax/check_exists.php?field=email&value=${encodeURIComponent(email)}&id=${clientId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.exists) {
                            document.getElementById('email-feedback').textContent = 'Cette adresse email est déjà utilisée';
                            this.classList.add('is-invalid');
                        } else {
                            document.getElementById('email-feedback').textContent = '';
                            this.classList.remove('is-invalid');
                        }
                    });
            }
        });
        
        // Real-time validation for CIN
        document.getElementById('client-cin').addEventListener('blur', function() {
            const cin = this.value.trim();
            const clientId = document.getElementById('client-id').value;
            
            if (cin && validateCIN(cin) === '') {
                // Check if CIN exists in database
                fetch(`ajax/check_exists.php?field=cin&value=${encodeURIComponent(cin)}&id=${clientId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.exists) {
                            document.getElementById('cin-feedback').textContent = 'Ce numéro CIN est déjà utilisé';
                            this.classList.add('is-invalid');
                        } else {
                            document.getElementById('cin-feedback').textContent = '';
                            this.classList.remove('is-invalid');
                        }
                    });
            }
        });
        
        // Toggle password visibility
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle password visibility for password field
            document.getElementById('password-toggle').addEventListener('click', function() {
                const passwordField = document.getElementById('client-mdp');
                const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordField.setAttribute('type', type);
                this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
            });
            
            // Toggle password visibility for confirm password field
            document.getElementById('confirm-password-toggle').addEventListener('click', function() {
                const confirmField = document.getElementById('client-mdp-confirm');
                const type = confirmField.getAttribute('type') === 'password' ? 'text' : 'password';
                confirmField.setAttribute('type', type);
                this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
            });
            
            // Prevent copy/paste in password confirmation field
            document.getElementById('client-mdp-confirm').addEventListener('copy', function(e) {
                e.preventDefault();
                return false;
            });
            
            document.getElementById('client-mdp-confirm').addEventListener('paste', function(e) {
                e.preventDefault();
                return false;
            });
            
            document.getElementById('client-mdp-confirm').addEventListener('cut', function(e) {
                e.preventDefault();
                return false;
            });
        });
        
        // Modal functionality
        const clientModal = document.getElementById('client-modal');
        const modalTitle = document.getElementById('modal-title');
        const clientForm = document.getElementById('client-form');
        const clientId = document.getElementById('client-id');
        const formAction = document.getElementById('form-action');
        const passwordGroup = document.getElementById('password-group');
        const confirmPasswordGroup = document.getElementById('confirm-password-group');
        const clientMdp = document.getElementById('client-mdp');
        const clientMdpConfirm = document.getElementById('client-mdp-confirm');
        
        // Open modal for adding a client
        document.getElementById('add-client-btn').addEventListener('click', () => {
            modalTitle.textContent = 'Ajouter un client';
            clientForm.reset();
            clientId.value = '';
            formAction.value = 'add';
            passwordGroup.style.display = 'block';
            confirmPasswordGroup.style.display = 'block';
            clientMdp.required = true;
            clientMdpConfirm.required = true;
            
            // Clear all validation messages
            document.querySelectorAll('.invalid-feedback').forEach(el => {
                el.textContent = '';
            });
            document.querySelectorAll('.form-control').forEach(el => {
                el.classList.remove('is-invalid');
            });
            
            clientModal.style.display = 'block';
        });
        
        // Close modal
        document.getElementById('close-modal').addEventListener('click', () => {
            clientModal.style.display = 'none';
        });
        
        document.getElementById('cancel-modal').addEventListener('click', () => {
            clientModal.style.display = 'none';
        });
        
        // Validate form before submission
        function validateForm() {
            const nom = document.getElementById('client-nom').value.trim();
            const prenom = document.getElementById('client-prenom').value.trim();
            const email = document.getElementById('client-email').value.trim();
            const telephone = document.getElementById('client-telephone').value.trim();
            const cin = document.getElementById('client-cin').value.trim();
            const ddn = document.getElementById('client-ddn').value;
            const sexeH = document.getElementById('sexe-h').checked;
            const sexeF = document.getElementById('sexe-f').checked;
            const mdp = document.getElementById('client-mdp').value;
            const mdpConfirm = document.getElementById('client-mdp-confirm').value;
            const isNewClient = formAction.value === 'add';
            
            let isValid = true;
            
            // Validate nom
            const nomError = validateName(nom, 'nom');
            if (nomError) {
                document.getElementById('nom-feedback').textContent = nomError;
                document.getElementById('client-nom').classList.add('is-invalid');
                isValid = false;
            } else {
                document.getElementById('nom-feedback').textContent = '';
                document.getElementById('client-nom').classList.remove('is-invalid');
            }
            
            // Validate prenom
            const prenomError = validateName(prenom, 'prénom');
            if (prenomError) {
                document.getElementById('prenom-feedback').textContent = prenomError;
                document.getElementById('client-prenom').classList.add('is-invalid');
                isValid = false;
            } else {
                document.getElementById('prenom-feedback').textContent = '';
                document.getElementById('client-prenom').classList.remove('is-invalid');
            }
            
            // Validate email
            const emailError = validateEmail(email);
            if (emailError) {
                document.getElementById('email-feedback').textContent = emailError;
                document.getElementById('client-email').classList.add('is-invalid');
                isValid = false;
            }
            
            // Validate telephone
            const telephoneError = validatePhone(telephone);
            if (telephoneError) {
                document.getElementById('telephone-feedback').textContent = telephoneError;
                document.getElementById('client-telephone').classList.add('is-invalid');
                isValid = false;
            } else {
                document.getElementById('telephone-feedback').textContent = '';
                document.getElementById('client-telephone').classList.remove('is-invalid');
            }
            
            // Validate CIN
            const cinError = validateCIN(cin);
            if (cinError) {
                document.getElementById('cin-feedback').textContent = cinError;
                document.getElementById('client-cin').classList.add('is-invalid');
                isValid = false;
            }
            
            // Validate date
            const ddnError = validateDate(ddn);
            if (ddnError) {
                document.getElementById('ddn-feedback').textContent = ddnError;
                document.getElementById('client-ddn').classList.add('is-invalid');
                isValid = false;
            } else {
                document.getElementById('ddn-feedback').textContent = '';
                document.getElementById('client-ddn').classList.remove('is-invalid');
            }
            
            // Validate sexe
            if (!sexeH && !sexeF) {
                document.getElementById('sexe-feedback').textContent = 'Veuillez sélectionner le sexe';
                isValid = false;
            } else {
                document.getElementById('sexe-feedback').textContent = '';
            }
            
            // Validate password
            const mdpError = validatePassword(mdp, isNewClient);
            if (mdpError) {
                document.getElementById('mdp-feedback').textContent = mdpError;
                document.getElementById('client-mdp').classList.add('is-invalid');
                isValid = false;
            } else {
                document.getElementById('mdp-feedback').textContent = '';
                document.getElementById('client-mdp').classList.remove('is-invalid');
            }
            
            // Validate confirm password
            if (mdp) {
                const mdpConfirmError = validateConfirmPassword(mdp, mdpConfirm);
                if (mdpConfirmError) {
                    document.getElementById('mdp-confirm-feedback').textContent = mdpConfirmError;
                    document.getElementById('client-mdp-confirm').classList.add('is-invalid');
                    isValid = false;
                } else {
                    document.getElementById('mdp-confirm-feedback').textContent = '';
                    document.getElementById('client-mdp-confirm').classList.remove('is-invalid');
                }
            }
            
            return isValid;
        }
        
        // Save client (add or edit)
        document.getElementById('save-client').addEventListener('click', () => {
            // Validate form
            if (!validateForm()) {
                Swal.fire({
                    icon: 'error',
                    title: 'Erreur de validation',
                    text: 'Veuillez corriger les erreurs dans le formulaire.'
                });
                return;
            }
            
            // Show loading spinner
            document.getElementById('loading-spinner').style.display = 'flex';
            
            // Create FormData object
            const formData = new FormData(clientForm);
            
            // Send AJAX request
            fetch('ajax/client_actions.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                // Hide loading spinner
                document.getElementById('loading-spinner').style.display = 'none';
                
                if (data.success) {
                    // Show success message
                    Swal.fire({
                        icon: 'success',
                        title: 'Succès',
                        text: data.message,
                        timer: 2000,
                        showConfirmButton: false
                    }).then(() => {
                        // Reload the page to show updated data
                        window.location.reload();
                    });
                } else {
                    // Show error message
                    Swal.fire({
                        icon: 'error',
                        title: 'Erreur',
                        text: data.message
                    });
                }
            })
            .catch(error => {
                // Hide loading spinner
                document.getElementById('loading-spinner').style.display = 'none';
                
                // Show error message
                Swal.fire({
                    icon: 'error',
                    title: 'Erreur',
                    text: 'Une erreur est survenue. Veuillez réessayer.'
                });
                console.error('Error:', error);
            });
        });
        
        // Edit client
        document.querySelectorAll('.edit-client-btn').forEach(button => {
            button.addEventListener('click', () => {
                const id = button.getAttribute('data-id');
                
                // Show loading spinner
                document.getElementById('loading-spinner').style.display = 'flex';
                
                // Fetch client data
                fetch(`ajax/client_actions.php?action=get&id=${id}`)
                    .then(response => response.json())
                    .then(data => {
                        // Hide loading spinner
                        document.getElementById('loading-spinner').style.display = 'none';
                        
                        if (data.success) {
                            // Fill form with client data
                            modalTitle.textContent = 'Modifier un client';
                            clientId.value = data.client.id_utilisateur;
                            formAction.value = 'edit';
                            
                            document.getElementById('client-nom').value = data.client.nom;
                            document.getElementById('client-prenom').value = data.client.prenom;
                            document.getElementById('client-email').value = data.client.email;
                            document.getElementById('client-telephone').value = data.client.telephone;
                            document.getElementById('client-cin').value = data.client.cin;
                            document.getElementById('client-ddn').value = data.client.ddn;
                            
                            if (data.client.sexe === 'h') {
                                document.getElementById('sexe-h').checked = true;
                            } else {
                                document.getElementById('sexe-f').checked = true;
                            }
                            
                            // Password fields are optional when editing
                            passwordGroup.style.display = 'block';
                            confirmPasswordGroup.style.display = 'block';
                            clientMdp.required = false;
                            clientMdpConfirm.required = false;
                            
                            // Clear password fields
                            clientMdp.value = '';
                            clientMdpConfirm.value = '';
                            
                            // Clear all validation messages
                            document.querySelectorAll('.invalid-feedback').forEach(el => {
                                el.textContent = '';
                            });
                            document.querySelectorAll('.form-control').forEach(el => {
                                el.classList.remove('is-invalid');
                            });
                            
                            // Show modal
                            clientModal.style.display = 'block';
                        } else {
                            // Show error message
                            Swal.fire({
                                icon: 'error',
                                title: 'Erreur',
                                text: data.message
                            });
                        }
                    })
                    .catch(error => {
                        // Hide loading spinner
                        document.getElementById('loading-spinner').style.display = 'none';
                        
                        // Show error message
                        Swal.fire({
                            icon: 'error',
                            title: 'Erreur',
                            text: 'Une erreur est survenue. Veuillez réessayer.'
                        });
                        console.error('Error:', error);
                    });
            });
        });
        
        // Delete client
        document.querySelectorAll('.delete-client-btn').forEach(button => {
            button.addEventListener('click', () => {
                const id = button.getAttribute('data-id');
                
                // Show confirmation dialog
                Swal.fire({
                    title: 'Êtes-vous sûr?',
                    text: "Cette action est irréversible!",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ef476f',
                    cancelButtonColor: '#64748b',
                    confirmButtonText: 'Oui, supprimer',
                    cancelButtonText: 'Annuler'
                }).then((result) => {
                    if (result.isConfirmed) {
                        // Show loading spinner
                        document.getElementById('loading-spinner').style.display = 'flex';
                        
                        // Send delete request
                        fetch('ajax/client_actions.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=delete&id_utilisateur=${id}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            // Hide loading spinner
                            document.getElementById('loading-spinner').style.display = 'none';
                            
                            if (data.success) {
                                // Show success message
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Supprimé!',
                                    text: data.message,
                                    timer: 2000,
                                    showConfirmButton: false
                                }).then(() => {
                                    // Remove the row from the table
                                    const row = document.querySelector(`tr[data-id="${id}"]`);
                                    if (row) {
                                        row.remove();
                                    }
                                    
                                    // Reload if no clients left
                                    if (document.querySelectorAll('#clients-table tbody tr').length === 0) {
                                        window.location.reload();
                                    }
                                });
                            } else {
                                // Show error message
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Erreur',
                                    text: data.message
                                });
                            }
                        })
                        .catch(error => {
                            // Hide loading spinner
                            document.getElementById('loading-spinner').style.display = 'none';
                            
                            // Show error message
                            Swal.fire({
                                icon: 'error',
                                title: 'Erreur',
                                text: 'Une erreur est survenue. Veuillez réessayer.'
                            });
                            console.error('Error:', error);
                        });
                    }
                });
            });
        });
    </script>
</body>
</html>
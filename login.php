<?php
// Activer le reporting d'erreurs
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Titre de la page
$pageTitle = "Connexion";
$pageClass = "login-page";

// Initialisation des variables
$loginError = '';
$loginEmail = '';

// Traitement du formulaire de connexion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {
    require_once __DIR__ . '/includes/functions.php';
    require_once __DIR__ . '/includes/db.php';
    
    // Récupérer les données
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Valider les données
    if (empty($email) || empty($password)) {
        $loginError = 'Veuillez remplir tous les champs';
        $loginEmail = $email;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $loginError = 'Email invalide';
        $loginEmail = $email;
    } else {
        try {
            // Configuration PDO pour afficher les erreurs
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // Vérifier les identifiants
            $sql = "SELECT id_utilisateur, prenom, nom, email, mdp, role FROM utilisateur WHERE email = :email";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':email', $email);
            $stmt->execute();
            
            if ($stmt->rowCount() === 1) {
                $user = $stmt->fetch();
                
                // Vérifier le mot de passe
                if (password_verify($password, $user['mdp'])) {
                    // Démarrer la session si elle n'est pas déjà active
                    if (session_status() === PHP_SESSION_NONE) {
                        session_start();
                    }
                    
                    // Régénérer l'ID de session pour la sécurité
                    session_regenerate_id(true);
                    
                    // Stocker les données utilisateur
                    $_SESSION['user_id'] = $user['id_utilisateur'];
                    $_SESSION['role'] = $user['role']; // Conserver la valeur originale du rôle
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_name'] = $user['prenom'] . ' ' . $user['nom'];
                    
                    // Redirection selon le rôle
                    if ($_SESSION['role'] == '1') { // Admin
                        header('Location: admin/index.php');
                    } else { // Client
                        header('Location: client/index.php');
                    }
                    exit;
                } else {
                    $loginError = 'Email ou mot de passe incorrect';
                    $loginEmail = $email;
                }
            } else {
                $loginError = 'Email ou mot de passe incorrect';
                $loginEmail = $email;
            }
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            $loginError = 'Une erreur est survenue lors de la connexion';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> - SRM Oriental</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Styles généraux */
        body {
            font-family: 'Poppins', sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f8f9fa;
            color: #333;
        }
        
        /* En-tête */
        header {
            background-color: rgba(255, 255, 255, 0.95);
            padding: 15px 5%;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        
        header img {
            height: 70px;
        }
        
        nav ul {
            list-style: none;
            display: flex;
            gap: 30px;
            margin: 0;
            padding: 0;
        }
        
        nav ul li a {
            text-decoration: none;
            color: #333;
            font-weight: 500;
            position: relative;
            padding: 5px 0;
            transition: color 0.3s;
        }
        
        nav ul li a:hover {
            color: #6c63ff;
        }
        
        nav ul li a::after {
            content: '';
            position: absolute;
            width: 0;
            height: 2px;
            bottom: 0;
            left: 0;
            background-color: #6c63ff;
            transition: width 0.3s ease;
        }
        
        nav ul li a:hover::after {
            width: 100%;
        }
        
        /* Section de connexion */
        .auth-section {
            padding: 80px 0;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
        }
        
        .auth-container {
            max-width: 500px;
            margin: 0 auto;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .auth-content {
            padding: 40px;
        }
        
        .auth-form h2 {
            margin-top: 0;
            margin-bottom: 30px;
            color: #333;
            text-align: center;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
        }
        
        .form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus {
            border-color: #6c63ff;
            outline: none;
        }
        
        .password-field {
            position: relative;
        }
        
        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #777;
        }
        
        .forgot-password {
            display: block;
            text-align: right;
            font-size: 14px;
            color: #6c63ff;
            text-decoration: none;
        }
        
        .forgot-password:hover {
            text-decoration: underline;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 25px;
            background-color: #6c63ff;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 0.3s;
            text-align: center;
        }
        
        .btn-full {
            width: 100%;
        }
        
        .btn:hover {
            background-color: #5a52d3;
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-size: 14px;
        }
        
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .auth-footer {
            margin-top: 20px;
            text-align: center;
            font-size: 14px;
        }
        
        .auth-footer a {
            color: #6c63ff;
            text-decoration: none;
        }
        
        .auth-footer a:hover {
            text-decoration: underline;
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


        /* Responsive */
        @media (max-width: 768px) {
            header {
                flex-direction: column;
                padding: 15px;
            }
            
            header img {
                margin-bottom: 15px;
            }
            
            nav ul {
                flex-wrap: wrap;
                justify-content: center;
                gap: 15px;
            }
            
            .auth-content {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body class="<?php echo htmlspecialchars($pageClass); ?>">
    <header id="header">
        <a href="index.html">
            <img src="image/logo.png" alt="Logo SRM Oriental">
        </a>
        <nav>
            <ul>
                <li><a href="index.html">Accueil</a></li>
                <li><a href="services.html">Services</a></li>
                <li><a href="contact.html">Contact</a></li>
                <li><a href="login.php">Connexion</a></li>
                <li><a href="register.php">Inscription</a></li>
            </ul>
        </nav>
    </header>
    
    <section class="auth-section">
        <div class="container">
            <div class="auth-container">
                <div class="auth-content">
                    <div class="auth-form active" id="login-form">
                        <h2>Connexion à votre compte</h2>
                        
                        <?php if (!empty($loginError)): ?>
                            <div class="alert alert-danger">
                                <?php echo htmlspecialchars($loginError); ?>
                            </div>
                        <?php endif; ?>
                        
                        <form id="loginForm" action="login.php" method="POST" autocomplete="off">
                            <div class="form-group">
                                <label for="login-email">Email</label>
                                <input type="email" id="login-email" name="email" 
                                    value="<?php echo htmlspecialchars($loginEmail); ?>" 
                                    required autocomplete="email">
                            </div>
                            <div class="form-group">
                                <label for="login-password">Mot de passe</label>
                                <div class="password-field">
                                    <input type="password" id="login-password" name="password" 
                                        required autocomplete="current-password">
                                    <i class="fas fa-eye toggle-password"></i>
                                </div>
                            </div>
                           
                            <input type="hidden" name="login_submit" value="1">
                            <button type="submit" class="btn btn-full">Se connecter</button>
                        </form>
                        <div class="auth-footer">
                            <p>Vous n'avez pas de compte? <a href="register.php">Inscrivez-vous</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <script>
        // Toggle password visibility
        document.querySelectorAll('.toggle-password').forEach(icon => {
            icon.addEventListener('click', function() {
                const input = this.previousElementSibling;
                const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
                input.setAttribute('type', type);
                this.classList.toggle('fa-eye-slash');
            });
        });
    </script>
     <footer>
    <p>&copy; 2025 SRM Oriental. Tous droits réservés.</p>
  </footer>
</body>
</html>
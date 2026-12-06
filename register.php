<?php 
$pageTitle = "Inscription";
$pageClass = "register-page";

$formErrors = [];
$formData = [];

error_reporting(E_ALL);
ini_set('display_errors', 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_submit'])) {
    require_once 'includes/functions.php';
    require_once 'includes/db.php';
    
    // Récupération
    $nom = sanitize($_POST['nom'] ?? '');
    $prenom = sanitize($_POST['prenom'] ?? '');
    $ddn = sanitize($_POST['ddn'] ?? '');
    $cin = sanitize($_POST['cin'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $telephone = sanitize($_POST['telephone'] ?? '');
    $sexe = sanitize($_POST['sexe'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validation
    if (empty($nom) || !preg_match('/^[a-zA-ZÀ-ÿ\s\-]{2,50}$/', $nom)) {
        $formErrors['nom'] = 'Nom invalide';
    }

    if (empty($prenom) || !preg_match('/^[a-zA-ZÀ-ÿ\s\-]{2,50}$/', $prenom)) {
        $formErrors['prenom'] = 'Prénom invalide';
    }

    if (empty($ddn)) {
        $formErrors['ddn'] = 'Date de naissance requise';
    } else {
        try {
            $dobDate = new DateTime($ddn);
            $today = new DateTime();
            $age = $today->diff($dobDate)->y;

            if ($dobDate > $today || $age < 18 || $age > 120) {
                $formErrors['ddn'] = 'Date de naissance invalide';
            }
        } catch (Exception $e) {
            $formErrors['ddn'] = 'Format de date invalide';
        }
    }

    if (empty($cin) || !preg_match('/^[A-Z0-9]{7}$/', $cin)) {
        $formErrors['cin'] = 'CIN invalide';
    }

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $formErrors['email'] = 'Email invalide';
    }

    if (empty($telephone) || !preg_match('/^0[5-7][0-9]{8}$/', $telephone)) {
        $formErrors['telephone'] = 'Téléphone invalide';
    }

    if (empty($sexe) || !in_array($sexe, ['h', 'f'])) {
        $formErrors['sexe'] = 'Sexe requis';
    }

    // Mot de passe (aucune erreur affichée volontairement dans $formErrors['password'])
    $validPassword = true;
    if (empty($password) || strlen($password) < 8 ||
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/[0-9]/', $password) ||
        !preg_match('/[\W]/', $password)) {
        $validPassword = false;
    }

    if (empty($confirm_password) || $confirm_password !== $password) {
        $formErrors['confirm_password'] = 'Les mots de passe ne correspondent pas';
    }

    // Vérifier doublons en base
    if (empty($formErrors) && $validPassword) {
        try {
            $checkFields = ['cin' => $cin, 'email' => $email, 'telephone' => $telephone];
            $duplicates = [];

            foreach ($checkFields as $field => $value) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateur WHERE $field = :val");
                $stmt->bindParam(':val', $value);
                $stmt->execute();
                if ($stmt->fetchColumn() > 0) {
                    $duplicates[] = $field;
                }
            }

            if (!empty($duplicates)) {
                foreach ($duplicates as $dup) {
                    $$dup = ''; // vide la variable (cin, email, téléphone)
                    $formData[$dup] = ''; // vide aussi la valeur dans le formulaire
                }

                $formErrors['general'] = "Certains champs sont invalides ";
            } else {
                $hashedPassword = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $role = 2;
                $image_url = 'image_utilisateur/profil.png';

                $stmt = $pdo->prepare("INSERT INTO utilisateur 
                    (nom, prenom, ddn, cin, email, mdp, sexe, telephone, role, image_url)
                    VALUES 
                    (:nom, :prenom, :ddn, :cin, :email, :mdp, :sexe, :telephone, :role, :image_url)");

                $stmt->execute([
                    ':nom' => $nom,
                    ':prenom' => $prenom,
                    ':ddn' => $ddn,
                    ':cin' => $cin,
                    ':email' => $email,
                    ':mdp' => $hashedPassword,
                    ':sexe' => $sexe,
                    ':telephone' => $telephone,
                    ':role' => $role,
                    ':image_url' => $image_url
                ]);

                header('Location: login.php?registered=1');
                exit;
            }

        } catch (PDOException $e) {
            error_log("Erreur BDD: " . $e->getMessage());
            $formErrors['general'] = 'Erreur lors de l\'inscription. Veuillez réessayer.';
        }
    }

    // Conserver les champs valides
    $formData = [
        'nom' => $nom,
        'prenom' => $prenom,
        'ddn' => $ddn,
        'cin' => $cin,
        'email' => $email,
        'telephone' => $telephone,
        'sexe' => $sexe
    ];
}
?>


<!DOCTYPE html>
<html lang="fr">
<head>
    <?php include 'includes/head.php'; 
    ?>
    
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <style>
        .error-message {
            color: #dc3545;
            font-size: 0.875em;
            margin-top: 0.25rem;
        }
        .password-field {
            position: relative;
        }
        .toggle-password {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
        }
        .is-invalid {
            border-color: #dc3545;
        }
        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
            padding: 0.75rem 1.25rem;
            margin-bottom: 1rem;
            border: 1px solid transparent;
            border-radius: 0.25rem;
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
      transition: all 0.3s ease;
    }

    header.scrolled {
      padding: 10px 5%;
      box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
    }

    header img {
      height: 70px;
      transition: height 0.3s ease;
    }

    header.scrolled img {
      height: 60px;
    }

    nav ul {
      list-style: none;
      display: flex;
      gap: 30px;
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
  </style>
    <section class="auth-section">
        <div class="container">
            <div class="auth-container register-container">
                <h2>Créer un compte</h2>
                
                <?php if (isset($formErrors['general'])): ?>
                    <div class="alert alert-danger">
                        <?php echo htmlspecialchars($formErrors['general']); ?>
                    </div>
                <?php endif; ?>
                
                <form id="registerForm" action="register.php" method="POST" novalidate>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="nom">Nom</label>
                            <input type="text" id="nom" name="nom" 
                                   value="<?php echo htmlspecialchars($formData['nom'] ?? ''); ?>" 
                                   required
                                   class="<?php echo isset($formErrors['nom']) ? 'is-invalid' : ''; ?>">
                            <?php if (isset($formErrors['nom'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['nom']); ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="prenom">Prénom</label>
                            <input type="text" id="prenom" name="prenom" 
                                   value="<?php echo htmlspecialchars($formData['prenom'] ?? ''); ?>" 
                                   required
                                   class="<?php echo isset($formErrors['prenom']) ? 'is-invalid' : ''; ?>">
                            <?php if (isset($formErrors['prenom'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['prenom']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="ddn">Date de naissance</label>
                            <input type="date" id="ddn" name="ddn" 
                                   value="<?php echo htmlspecialchars($formData['ddn'] ?? ''); ?>" 
                                   required
                                   class="<?php echo isset($formErrors['ddn']) ? 'is-invalid' : ''; ?>">
                            <?php if (isset($formErrors['ddn'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['ddn']); ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="cin">CIN</label>
                            <input type="text" id="cin" name="cin" 
                                   value="<?php echo htmlspecialchars($formData['cin'] ?? ''); ?>" 
                                   required maxlength="7"
                                   class="<?php echo isset($formErrors['cin']) ? 'is-invalid' : ''; ?>">
                            <?php if (isset($formErrors['cin'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['cin']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" 
                                   value="<?php echo htmlspecialchars($formData['email'] ?? ''); ?>" 
                                   required
                                   class="<?php echo isset($formErrors['email']) ? 'is-invalid' : ''; ?>">
                            <?php if (isset($formErrors['email'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['email']); ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="telephone">Téléphone</label>
                            <input type="tel" id="telephone" name="telephone" 
                                   value="<?php echo htmlspecialchars($formData['telephone'] ?? ''); ?>" 
                                   required maxlength="10"
                                   class="<?php echo isset($formErrors['telephone']) ? 'is-invalid' : ''; ?>">
                            <?php if (isset($formErrors['telephone'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['telephone']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Sexe</label>
                        <div class="radio-group">
                            <div class="radio-option">
                                <input type="radio" id="homme" name="sexe" value="h" 
                                       <?php echo (isset($formData['sexe']) && $formData['sexe'] === 'h') ? 'checked' : ''; ?> 
                                       required
                                       class="<?php echo isset($formErrors['sexe']) ? 'is-invalid' : ''; ?>">
                                <label for="homme">Homme</label>
                            </div>
                            <div class="radio-option">
                                <input type="radio" id="femme" name="sexe" value="f" 
                                       <?php echo (isset($formData['sexe']) && $formData['sexe'] === 'f') ? 'checked' : ''; ?>>
                                <label for="femme">Femme</label>
                            </div>
                        </div>
                        <?php if (isset($formErrors['sexe'])): ?>
                            <small class="error-message"><?php echo htmlspecialchars($formErrors['sexe']); ?></small>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">Mot de passe</label>
                            <div class="password-field">
                                <input type="password" id="password" name="password" 
                                       required
                                       class="<?php echo isset($formErrors['password']) ? 'is-invalid' : ''; ?>">
                                <i class="fas fa-eye toggle-password"></i>
                            </div>
                            <?php if (isset($formErrors['password'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['password']); ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">Confirmer le mot de passe</label>
                            <div class="password-field">
                                <input type="password" id="confirm_password" name="confirm_password" 
                                       required
                                       class="<?php echo isset($formErrors['confirm_password']) ? 'is-invalid' : ''; ?>">
                                <i class="fas fa-eye toggle-password"></i>
                            </div>
                            <?php if (isset($formErrors['confirm_password'])): ?>
                                <small class="error-message"><?php echo htmlspecialchars($formErrors['confirm_password']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <input type="hidden" name="register_submit" value="1">
                    <button type="submit" class="btn btn-primary btn-block">S'inscrire</button>
                </form>
                
                <div class="auth-footer">
                    <p>Vous avez déjà un compte? <a href="login.php">Connectez-vous</a></p>
                </div>
            </div>
        </div>
    </section>

      <footer>
    <p>&copy; 2025 SRM Oriental. Tous droits réservés.</p>
  </footer>
    <?php include 'includes/scripts.php'; ?>
    
    <script>
    // Basculer la visibilité du mot de passe
    document.querySelectorAll('.toggle-password').forEach(icon => {
        icon.addEventListener('click', function() {
            const input = this.previousElementSibling;
            const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
            input.setAttribute('type', type);
            this.classList.toggle('fa-eye-slash');
        });
    });
    
    // Validation côté client
    document.getElementById('registerForm').addEventListener('submit', function(e) {
        let valid = true;
        
        // Vérifier que les mots de passe correspondent
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('confirm_password').value;
        
        if (password !== confirmPassword) {
            alert('Les mots de passe ne correspondent pas');
            valid = false;
        }
        
        if (!valid) {
            e.preventDefault();
        }
    });
    document.querySelectorAll('.toggle-password').forEach(icon => {
    icon.addEventListener('click', function() {
        const input = this.previousElementSibling;
        const type = input.getAttribute('type') === 'password' ? 'text' : 'password';
        input.setAttribute('type', type);
        this.classList.toggle('fa-eye-slash');
    });
});

    </script>
    
</body>
</html>
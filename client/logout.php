<?php
// Démarrer la session
session_start();

// Vérifier si l'utilisateur est déjà déconnecté
$is_logged_in = isset($_SESSION['user_id']);

// Traiter la déconnexion si confirmée via POST
if (isset($_POST['confirm_logout']) && $_POST['confirm_logout'] === 'true') {
    // Détruire toutes les variables de session
    $_SESSION = array();
    
    // Détruire la session
    session_destroy();
    
    // Rediriger vers la page de connexion
    header('Location: ../login.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Déconnexion - Système de Réclamation</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <!-- SweetAlert2 CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.min.css">
   
</head>
<body>
   
    
    
    <!-- SweetAlert2 JS -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.7.32/dist/sweetalert2.all.min.js"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Afficher automatiquement la boîte de dialogue SweetAlert2
            <?php if ($is_logged_in): ?>
            Swal.fire({
                title: 'Déconnexion',
                text: 'Êtes-vous sûr de vouloir vous déconnecter?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Oui, me déconnecter',
                cancelButtonText: 'Annuler'
            }).then((result) => {
                if (result.isConfirmed) {
                    // Envoyer une requête POST pour confirmer la déconnexion
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = 'logout.php';
                    
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'confirm_logout';
                    input.value = 'true';
                    
                    form.appendChild(input);
                    document.body.appendChild(form);
                    form.submit();
                } else {
                    // Rediriger vers la page précédente
                    window.history.back();
                }
            });
            <?php endif; ?>
        });
    </script>
</body>
</html>
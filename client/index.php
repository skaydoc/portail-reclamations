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

// Récupérer le nombre de réclamations du client
$complaints_query = $conn->prepare("SELECT COUNT(*) as total FROM reclamation WHERE id_utilisateur = ?");
$complaints_query->bind_param("i", $user_id);
$complaints_query->execute();
$complaints_result = $complaints_query->get_result();
$complaints_data = $complaints_result->fetch_assoc();
$total_complaints = $complaints_data['total'];

// Récupérer les réclamations récentes
$recent_complaints_query = $conn->prepare("SELECT id_reclamation, objet, date, temps, satus FROM reclamation WHERE id_utilisateur = ? ORDER BY date DESC, temps DESC LIMIT 3");
$recent_complaints_query->bind_param("i", $user_id);
$recent_complaints_query->execute();
$recent_complaints_result = $recent_complaints_query->get_result();

// Fermer la connexion
$conn->close();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accueil - Système de Réclamation</title>
    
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
           
        }
        
        .logo img {
            height: 40px;
            width: auto;
            margin-bottom: 0.5rem;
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
        
        .user-name {
            font-weight: 500;
        }

        .user-info {
            display: flex;
            flex-direction: column;
            margin-right: 5px;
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
        
        /* Hero Section */
        .hero {
            height: 100vh;
            display: flex;
            align-items: center;
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, rgba(79, 70, 229, 0.1) 0%, rgba(6, 182, 212, 0.1) 100%);
        }
        
        .hero-content {
            max-width: 600px;
            z-index: 1;
        }
        
        .hero-title {
            font-size: 2.9rem;
            font-weight: 700;
            margin-bottom: 20px;
            line-height: 1.2;
        }
        
        .hero-subtitle {
            font-size: 1.2rem;
            color: var(--text-medium);
            margin-bottom: 30px;
        }
        
        .hero-buttons {
            display: flex;
            gap: 15px;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 25px;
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
        
        .hero-image {
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 27%;
            max-width: 600px;
            z-index: 0;
        }
        
        .hero-image img {
            width: 100%;
            height: auto;
            animation: float 6s ease-in-out infinite;
        }
        
        @keyframes float {
            0% {
                transform: translateY(0px);
            }
            50% {
                transform: translateY(-20px);
            }
            100% {
                transform: translateY(0px);
            }
        }
        
        .scroll-indicator {
            position: absolute;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            color: var(--text-medium);
            font-size: 0.9rem;
            animation: bounce 2s infinite;
        }
        
        @keyframes bounce {
            0%, 20%, 50%, 80%, 100% {
                transform: translateY(0) translateX(-50%);
            }
            40% {
                transform: translateY(-20px) translateX(-50%);
            }
            60% {
                transform: translateY(-10px) translateX(-50%);
            }
        }
        
        /* Features Section */
        .section {
            padding: 100px 0;
        }
        
        .section-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 20px;
            text-align: center;
        }
        
        .section-subtitle {
            font-size: 1.1rem;
            color: var(--text-medium);
            margin-bottom: 50px;
            text-align: center;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
        }
        
        .features {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
        }
        
        .feature-card {
            background-color: var(--white);
            border-radius: 15px;
            padding: 30px;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow);
        }
        
        .feature-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 5px;
            height: 100%;
            background: linear-gradient(to bottom, var(--primary), var(--secondary));
            border-radius: 5px 0 0 5px;
        }
        
        .feature-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--white);
            margin-bottom: 20px;
        }
        
        .feature-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .feature-description {
            color: var(--text-medium);
            margin-bottom: 20px;
        }
        
        .feature-link {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: var(--primary);
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .feature-link:hover {
            gap: 10px;
        }
        
        /* Stats Section */
        .stats-section {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: var(--white);
            padding: 80px 0;
            position: relative;
            overflow: hidden;
        }
        
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 30px;
            position: relative;
            z-index: 1;
        }
        
        .stat-item {
            text-align: center;
            padding: 20px;
        }
        
        .stat-number {
            font-size: 3rem;
            font-weight: 700;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }
        
        .stat-label {
            font-size: 1.1rem;
            opacity: 0.9;
        }
        
        .stats-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0.1;
            background-image: url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiB2aWV3Qm94PSIwIDAgMTAwIDEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48Y2lyY2xlIGN4PSIxMCIgY3k9IjEwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iMzAiIGN5PSIxMCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjUwIiBjeT0iMTAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSI3MCIgY3k9IjEwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iOTAiIGN5PSIxMCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjEwIiBjeT0iMzAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSIzMCIgY3k9IjMwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iNTAiIGN5PSIzMCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjcwIiBjeT0iMzAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSI5MCIgY3k9IjMwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iMTAiIGN5PSI1MCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjMwIiBjeT0iNTAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSI1MCIgY3k9IjUwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iNzAiIGN5PSI1MCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjkwIiBjeT0iNTAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSIxMCIgY3k9IjcwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iMzAiIGN5PSI3MCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjUwIiBjeT0iNzAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSI3MCIgY3k9IjcwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iOTAiIGN5PSI3MCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjEwIiBjeT0iOTAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSIzMCIgY3k9IjkwIiByPSIyIiBmaWxsPSIjZmZmIi8+PGNpcmNsZSBjeD0iNTAiIGN5PSI5MCIgcj0iMiIgZmlsbD0iI2ZmZiIvPjxjaXJjbGUgY3g9IjcwIiBjeT0iOTAiIHI9IjIiIGZpbGw9IiNmZmYiLz48Y2lyY2xlIGN4PSI5MCIgY3k9IjkwIiByPSIyIiBmaWxsPSIjZmZmIi8+PC9zdmc+');
        }
        
        /* Recent Complaints Section */
        .complaints-section {
            background-color: var(--white);
        }
        
        .complaints-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }
        
        .complaint-card {
            background-color: var(--background);
            border-radius: 10px;
            padding: 20px;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .complaint-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow);
        }
        
        .complaint-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .complaint-id {
            font-weight: 600;
            color: var(--primary);
        }
        
        .complaint-date {
            font-size: 0.9rem;
            color: var(--text-light);
        }
        
        .complaint-subject {
            font-weight: 500;
            font-size: 1.1rem;
        }
        
        .complaint-status {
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
        
        .complaint-footer {
            display: flex;
            justify-content: flex-end;
        }
        
        .complaint-link {
            color: var(--primary);
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s ease;
        }
        
        .complaint-link:hover {
            gap: 10px;
        }
        
        .view-all {
            display: flex;
            justify-content: center;
            margin-top: 40px;
        }
        
        /* How It Works Section */
        .how-it-works {
            position: relative;
        }
        
        .steps {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            counter-reset: step;
        }
        
        .step {
            position: relative;
            padding-left: 80px;
            counter-increment: step;
        }
        
        .step::before {
            content: counter(step);
            position: absolute;
            left: 0;
            top: 0;
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--white);
        }
        
        .step-title {
            font-size: 1.3rem;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .step-description {
            color: var(--text-medium);
        }
        
        .steps-connector {
            position: absolute;
            top: 30px;
            left: 30px;
            width: calc(100% - 60px);
            height: 2px;
            background-color: var(--border);
            z-index: -1;
        }
        
        /* CTA Section */
        .cta-section {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: var(--white);
            text-align: center;
            padding: 80px 0;
            border-radius: 20px;
            margin: 0 20px;
        }
        
        .cta-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 20px;
        }
        
        .cta-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: 30px;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
        }
        
        .cta-buttons {
            display: flex;
            justify-content: center;
            gap: 15px;
        }
        
        .btn-white {
            background-color: var(--white);
            color: var(--primary);
        }
        
        .btn-white:hover {
            background-color: rgba(255, 255, 255, 0.9);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(255, 255, 255, 0.2);
        }
        
        .btn-outline-white {
            background-color: transparent;
            color: var(--white);
            border: 2px solid var(--white);
        }
        
        .btn-outline-white:hover {
            background-color: var(--white);
            color: var(--primary);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(255, 255, 255, 0.2);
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

        
        /* Animations */
        .reveal-text {
            position: relative;
            overflow: hidden;
        }
        
        .reveal-text span {
           
            transform: translateY(100%);
            opacity: 0;
            transition: transform 0.5s ease, opacity 0.5s ease;
        }
        
        .reveal-text.active span {
            transform: translateY(0);
            opacity: 1;
        }
        
        .parallax-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-size: cover;
            background-position: center;
            z-index: -1;
            transition: transform 0.1s ease-out;
        }
        
        /* Responsive Styles */
        @media (max-width: 992px) {
            .hero-content {
                max-width: 100%;
                text-align: center;
                padding: 0 20px;
            }
            
            .hero-buttons {
                justify-content: center;
            }
            
            .hero-image {
                display: none;
            }
            
            .section-title {
                font-size: 2rem;
            }
            
            .cta-title {
                font-size: 2rem;
            }
        }
        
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
            
            .hero-title {
                font-size: 2.5rem;
            }
            
            .section {
                padding: 60px 0;
            }
            
            .steps-connector {
                display: none;
            }
            
            .step {
                margin-bottom: 30px;
            }
            
            .cta-buttons {
                flex-direction: column;
                align-items: center;
            }
            
            .footer-bottom {
                flex-direction: column;
                text-align: center;
            }
            
            .footer-bottom-links {
                justify-content: center;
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
                <a href="index.php" class="nav-link active">Accueil</a>
                <a href="reclamations.php" class="nav-link">Réclamations</a>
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
    
    <!-- Hero Section -->
    <section class="hero">
        <div class="container">
            <div class="hero-content" data-aos="fade-right" data-aos-duration="1000">
                <h1 class="hero-title reveal-text">
                    <span>Bienvenue sur votre</span>
                    <span>Système de Réclamation</span>
                </h1>
                <p class="hero-subtitle" data-aos="fade-up" data-aos-delay="200">
                    Nous sommes là pour vous aider à résoudre vos problèmes rapidement et efficacement. Soumettez vos réclamations et suivez leur progression en temps réel.
                </p>
                <div class="hero-buttons" data-aos="fade-up" data-aos-delay="400">
                    <a href="reclamations.php" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i>
                        Nouvelle réclamation
                    </a>
                    <a href="reclamations.php" class="btn btn-outline">
                        <i class="fas fa-clipboard-list"></i>
                        Mes réclamations
                    </a>
                </div>
            </div>
            
            <div class="hero-image" data-aos="fade-left" data-aos-duration="1000">
                <img src="../image/robot.png" alt="Illustration">
            </div>
        </div>
        
        <div class="scroll-indicator">
            <span>Défiler pour découvrir</span>
            <i class="fas fa-chevron-down"></i>
        </div>
    </section>
    
    <!-- Features Section -->
    <section class="section">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Nos services</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="200">
                Découvrez comment notre système de réclamation peut vous aider à résoudre vos problèmes rapidement et efficacement.
            </p>
            
            <div class="features">
                <div class="feature-card" data-aos="fade-up" data-aos-delay="300">
                    <div class="feature-icon">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <h3 class="feature-title">Soumission facile</h3>
                    <p class="feature-description">
                        Soumettez vos réclamations en quelques clics grâce à notre interface intuitive et conviviale.
                    </p>
                    <a href="reclamations.php" class="feature-link">
                        Soumettre une réclamation <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="feature-card" data-aos="fade-up" data-aos-delay="400">
                    <div class="feature-icon">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <h3 class="feature-title">Suivi en temps réel</h3>
                    <p class="feature-description">
                        Suivez l'état de vos réclamations en temps réel et recevez des notifications à chaque mise à jour.
                    </p>
                    <a href="reclamations.php" class="feature-link">
                        Voir mes réclamations <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <div class="feature-card" data-aos="fade-up" data-aos-delay="500">
                    <div class="feature-icon">
                        <i class="fas fa-comments"></i>
                    </div>
                    <h3 class="feature-title">Support chat</h3>
                    <p class="feature-description">
                        Discutez en direct avec nos agents de support pour obtenir de l'aide ou des informations supplémentaires.
                    </p>
                    <a href="chat.php" class="feature-link">
                        Démarrer une conversation <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Stats Section -->
    <section class="stats-section">
        <div class="stats-bg"></div>
        <div class="container">
            <div class="stats-container">
                <div class="stat-item" data-aos="fade-up">
                    <div class="stat-number">
                        <span class="counter" data-target="<?php echo $total_complaints; ?>">0</span>
                    </div>
                    <div class="stat-label">Vos réclamations</div>
                </div>
                
                <div class="stat-item" data-aos="fade-up" data-aos-delay="200">
                    <div class="stat-number">
                        <span class="counter" data-target="98">0</span>
                        <span>%</span>
                    </div>
                    <div class="stat-label">Taux de résolution</div>
                </div>
                
                <div class="stat-item" data-aos="fade-up" data-aos-delay="400">
                    <div class="stat-number">
                        <span class="counter" data-target="24">0</span>
                        <span>h</span>
                    </div>
                    <div class="stat-label">Temps de réponse moyen</div>
                </div>
                
                <div class="stat-item" data-aos="fade-up" data-aos-delay="600">
                    <div class="stat-number">
                        <span class="counter" data-target="100">0</span>
                        <span>%</span>
                    </div>
                    <div class="stat-label">Satisfaction client</div>
                </div>
            </div>
        </div>
    </section>
    
    <!-- Recent Complaints Section -->
    <section class="section complaints-section">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Vos réclamations récentes</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="200">
                Consultez l'état de vos réclamations récentes et suivez leur progression.
            </p>
            
            <div class="complaints-container">
                <?php if ($recent_complaints_result->num_rows > 0): ?>
                    <?php while ($complaint = $recent_complaints_result->fetch_assoc()): ?>
                        <div class="complaint-card" data-aos="fade-up">
                            <div class="complaint-header">
                                <div class="complaint-id">Réclamation #<?php echo $complaint['id_reclamation']; ?></div>
                                <div class="complaint-date"><?php echo date('d/m/Y H:i', strtotime($complaint['date'] . ' ' . $complaint['temps'])); ?></div>
                            </div>
                            
                            <div class="complaint-subject"><?php echo $complaint['objet']; ?></div>
                            
                            <?php
                            $status_class = '';
                            $status_text = '';
                            
                            switch($complaint['satus']) {
                                case 'non attribuer':
                                    $status_class = 'status-pending';
                                    $status_text = 'En attente';
                                    break;
                                case 'en cours':
                                    $status_class = 'status-inprogress';
                                    $status_text = 'En cours';
                                    break;
                                case 'resolue':
                                    $status_class = 'status-resolved';
                                    $status_text = 'Résolue';
                                    break;
                                default:
                                    $status_class = 'status-pending';
                                    $status_text = $complaint['satus'];
                            }
                            ?>
                            
                            <div class="complaint-status <?php echo $status_class; ?>"><?php echo $status_text; ?></div>
                            
                            <div class="complaint-footer">
                                <a href="reclamations.php" class="complaint-link">
                                    Voir les détails <i class="fas fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="complaint-card" data-aos="fade-up">
                        <div class="complaint-subject">Aucune réclamation récente</div>
                        <p>Vous n'avez pas encore soumis de réclamation. Cliquez sur le bouton ci-dessous pour en créer une.</p>
                        <div class="complaint-footer">
                            <a href="reclamations.php" class="complaint-link">
                                Nouvelle réclamation <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="view-all" data-aos="fade-up">
                <a href="reclamations.php" class="btn btn-primary">
                    <i class="fas fa-clipboard-list"></i>
                    Voir toutes mes réclamations
                </a>
            </div>
        </div>
    </section>
    
    <!-- How It Works Section -->
    <section class="section how-it-works">
        <div class="container">
            <h2 class="section-title" data-aos="fade-up">Comment ça marche</h2>
            <p class="section-subtitle" data-aos="fade-up" data-aos-delay="200">
                Découvrez comment notre système de réclamation fonctionne en quelques étapes simples.
            </p>
            
            <div class="steps">
                <div class="step" data-aos="fade-up" data-aos-delay="300">
                    <h3 class="step-title">Soumettez votre réclamation</h3>
                    <p class="step-description">
                        Remplissez le formulaire de réclamation en fournissant tous les détails nécessaires pour nous aider à comprendre votre problème.
                    </p>
                </div>
                
                <div class="step" data-aos="fade-up" data-aos-delay="400">
                    <h3 class="step-title">Traitement par nos équipes</h3>
                    <p class="step-description">
                        Notre équipe de support analyse votre réclamation et l'assigne à l'expert le plus qualifié pour résoudre votre problème.
                    </p>
                </div>
                
                <div class="step" data-aos="fade-up" data-aos-delay="500">
                    <h3 class="step-title">Suivi en temps réel</h3>
                    <p class="step-description">
                        Suivez l'état de votre réclamation en temps réel et recevez des notifications à chaque mise à jour importante.
                    </p>
                </div>
                
                <div class="step" data-aos="fade-up" data-aos-delay="600">
                    <h3 class="step-title">Résolution et feedback</h3>
                    <p class="step-description">
                        Une fois votre problème résolu, vous pouvez nous faire part de votre satisfaction et nous aider à améliorer nos services.
                    </p>
                </div>
            </div>
        </div>
    </section>
    
    <!-- CTA Section -->
    <section class="section">
        <div class="cta-section" data-aos="fade-up">
            <div class="container">
                <h2 class="cta-title">Besoin d'aide supplémentaire ?</h2>
                <p class="cta-subtitle">
                    Notre équipe de support est disponible pour vous aider à résoudre vos problèmes. N'hésitez pas à nous contacter.
                </p>
                <div class="cta-buttons">
                    <a href="chat.php" class="btn btn-white">
                        <i class="fas fa-comments"></i>
                        Discuter avec un agent
                    </a>
                    
                </div>
            </div>
        </div>
    </section>
    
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
        
        // Text reveal animation
        const revealText = document.querySelectorAll('.reveal-text');

        revealText.forEach(text => {
            // Get all child span elements
            const spans = text.querySelectorAll('span');
            
            spans.forEach(span => {
                // Split text into words with proper spacing
                const content = span.textContent;
                const words = content.split(' ');
                span.textContent = '';
                
                words.forEach((word, i) => {
                    const wordSpan = document.createElement('span');
                    wordSpan.textContent = word + (i < words.length - 1 ? ' ' : '');
                    wordSpan.style.transitionDelay = `${i * 0.05}s`;
                    span.appendChild(wordSpan);
                });
            });
            
            // Add active class after a delay
            setTimeout(() => {
                text.classList.add('active');
            }, 500);
        });
        
        // Counter animation
        const counters = document.querySelectorAll('.counter');
        
        counters.forEach(counter => {
            const target = parseInt(counter.getAttribute('data-target'));
            const duration = 2000; // ms
            const step = target / (duration / 16); // 60fps
            
            const updateCounter = () => {
                const current = parseInt(counter.textContent);
                if (current < target) {
                    counter.textContent = Math.ceil(Math.min(current + step, target));
                    setTimeout(updateCounter, 16);
                }
            };
            
            // Start counter when element is in viewport
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        updateCounter();
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.5 });
            
            observer.observe(counter);
        });
        
        // Parallax effect
        document.addEventListener('mousemove', (e) => {
            const parallaxElements = document.querySelectorAll('.parallax-bg');
            const mouseX = e.clientX / window.innerWidth - 0.5;
            const mouseY = e.clientY / window.innerHeight - 0.5;
            
            parallaxElements.forEach(element => {
                const speed = element.getAttribute('data-speed') || 20;
                const x = mouseX * speed;
                const y = mouseY * speed;
                element.style.transform = `translate(${x}px, ${y}px)`;
            });
        });
    </script>
</body>
</html>

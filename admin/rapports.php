<?php
require_once __DIR__ . '/../database-config.php';
// Start session and prevent any output before PDF generation
ob_start();
session_start();

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != '1') {
    header('Location: ../login.php');
    exit();
}

// Include FPDF library
require('fpdf/fpdf.php');

// Extended FPDF class to handle multi-line cells and page numbers
class PDF extends FPDF {
    function MultiLineCell($w, $h, $txt, $border=0, $align='J', $fill=false) {
        // Calculate height of the text with given width
        $lines = $this->WordWrap($txt, $w-2);
        $height = count($lines) * $h;
        
        // Issue a page break if needed
        $this->CheckPageBreak($height);
        
        // Draw the cell
        $this->Cell($w, $height, '', $border, 0, '', $fill);
        $this->x -= $w;
        
        // Print the text
        foreach($lines as $line) {
            $this->Cell($w, $h, $line, 0, 2, $align);
        }
        
        // Go to the right
        $this->x = $this->lMargin;
    }
    
    function WordWrap($txt, $maxwidth) {
        $lines = array();
        $words = explode(' ', $txt);
        $line = '';
        
        foreach($words as $word) {
            $testline = $line . ' ' . $word;
            if($this->GetStringWidth($testline) > $maxwidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $testline;
            }
        }
        $lines[] = $line;
        
        // Remove first space from first line
        if(count($lines) > 0 && strlen($lines[0]) > 0 && $lines[0][0] == ' ') {
            $lines[0] = substr($lines[0], 1);
        }
        
        return $lines;
    }
    
    function CheckPageBreak($h) {
        // If the height h would cause an overflow, add a new page
        if($this->GetY() + $h > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
    }
    
    // Page footer with page numbers
    function Footer() {
        // Position at 15 mm from bottom
        $this->SetY(-15);
        // Set font
        $this->SetFont('Arial', 'I', 8);
        // Page number
        $this->Cell(0, 10, 'Page ' . $this->PageNo() . '/{nb}', 0, 0, 'C');
    }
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

// Process form submission for generating reports
$report_message = '';
$report_type = '';
$period_type = '';
$start_date = '';
$end_date = '';

if (isset($_POST['generate_report'])) {
    $report_type = $_POST['report_type'];
    $period_type = $_POST['period_type'];
    
    // Set date range based on period type
    if ($period_type == 'weekly') {
        // Current week
        $start_date = date('Y-m-d', strtotime('monday this week'));
        $end_date = date('Y-m-d', strtotime('sunday this week'));
        
        if (isset($_POST['week_selector']) && !empty($_POST['week_selector'])) {
            $selected_week = $_POST['week_selector'];
            $parts = explode('-W', $selected_week);
            if (count($parts) == 2) {
                $year = $parts[0];
                $week = $parts[1];
                $start_date = date('Y-m-d', strtotime($year . 'W' . $week . '1')); // Monday
                $end_date = date('Y-m-d', strtotime($year . 'W' . $week . '7')); // Sunday
            }
        }
    } else if ($period_type == 'monthly') {
        // Current month
        $start_date = date('Y-m-01'); // First day of current month
        $end_date = date('Y-m-t'); // Last day of current month
        
        if (isset($_POST['month_selector']) && !empty($_POST['month_selector'])) {
            $selected_month = $_POST['month_selector'];
            $start_date = date('Y-m-01', strtotime($selected_month));
            $end_date = date('Y-m-t', strtotime($selected_month));
        }
    } else if ($period_type == 'custom') {
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
    }
    
    // Generate PDF report
    generatePDFReport($conn, $admin_id, $admin_data, $report_type, $period_type, $start_date, $end_date);
    
    $report_message = 'Rapport généré avec succès.';
}

// Function to generate PDF report
function generatePDFReport($conn, $admin_id, $admin_data, $report_type, $period_type, $start_date, $end_date) {
    // Clear any output buffering to prevent "headers already sent" errors
    ob_clean();
    
    // Create new PDF instance with UTF-8 support
    $pdf = new PDF('P', 'mm', 'A4');
    
    // Pour la numérotation des pages
    $pdf->AliasNbPages();
    
    $pdf->AddPage();
    
    // Set font
    $pdf->SetFont('Arial', 'B', 16);
    
    // Title
    $pdf->Cell(190, 10, 'Systeme de Gestion des Reclamations', 0, 1, 'C');
    
    // Report type and period
    $pdf->SetFont('Arial', 'B', 12);
    if ($report_type == 'all') {
        $pdf->Cell(190, 10, 'Rapport de toutes les reclamations', 0, 1, 'C');
    } else if ($report_type == 'assigned') {
        $pdf->Cell(190, 10, 'Rapport des reclamations assignees', 0, 1, 'C');
    } else if ($report_type == 'resolved') {
        $pdf->Cell(190, 10, 'Rapport des reclamations resolues', 0, 1, 'C');
    }
    
    if ($period_type == 'weekly') {
        $pdf->Cell(190, 10, 'Periode: Semaine du ' . date('d/m/Y', strtotime($start_date)) . ' au ' . date('d/m/Y', strtotime($end_date)), 0, 1, 'C');
    } else if ($period_type == 'monthly') {
        $month_name = date('F Y', strtotime($start_date));
        // Traduire le mois en français
        $english_months = array('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December');
        $french_months = array('Janvier', 'Fevrier', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Aout', 'Septembre', 'Octobre', 'Novembre', 'Decembre');
        $month_name = str_replace($english_months, $french_months, $month_name);
        
        $pdf->Cell(190, 10, 'Periode: ' . $month_name, 0, 1, 'C');
    } else if ($period_type == 'custom') {
        $pdf->Cell(190, 10, 'Periode: Du ' . date('d/m/Y', strtotime($start_date)) . ' au ' . date('d/m/Y', strtotime($end_date)), 0, 1, 'C');
    }
    
    // Admin info
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(190, 10, 'Administrateur: ' . $admin_data['prenom'] . ' ' . $admin_data['nom'], 0, 1, 'L');
    $pdf->Cell(190, 10, 'Date du rapport: ' . date('d/m/Y H:i'), 0, 1, 'L');
    
    // Add a line
    $pdf->Line(10, $pdf->GetY(), 200, $pdf->GetY());
    $pdf->Ln(5);
    
    // Query to get complaints based on report type - now including CIN
    $query = "SELECT r.id_reclamation, r.objet, r.date, r.temps, r.satus, 
                     u.nom as client_nom, u.prenom as client_prenom, u.cin as client_cin,
                     a.nom as admin_nom, a.prenom as admin_prenom
              FROM reclamation r
              JOIN utilisateur u ON r.id_utilisateur = u.id_utilisateur
              LEFT JOIN utilisateur a ON r.id_admin = a.id_utilisateur
              WHERE 1=1 ";
    
    // Filter by report type
    if ($report_type == 'assigned') {
        $query .= "AND r.id_admin = $admin_id ";
    } else if ($report_type == 'resolved') {
        $query .= "AND r.satus = 'resolue' ";
        if ($report_type != 'all') {
            $query .= "AND r.id_admin = $admin_id ";
        }
    }
    
    // Filter by date range
    $query .= "AND r.date BETWEEN '$start_date' AND '$end_date' ";
    
    // Order by date
    $query .= "ORDER BY r.date DESC, r.temps DESC";
    
    $result = $conn->query($query);
    
    // Check if there are complaints
    if ($result->num_rows > 0) {
        // Table header
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(25, 10, 'CIN Client', 1, 0, 'C');
        $pdf->Cell(75, 10, 'Objet', 1, 0, 'C');
        $pdf->Cell(30, 10, 'Client', 1, 0, 'C');
        $pdf->Cell(30, 10, 'Date', 1, 0, 'C');
        $pdf->Cell(30, 10, 'Statut', 1, 1, 'C');
        
        // Table content
        $pdf->SetFont('Arial', '', 9);
        
        while ($row = $result->fetch_assoc()) {
            // Format status text
            switch($row['satus']) {
                case 'non attribuer':
                    $status = 'Non attribuee';
                    break;
                case 'en cours':
                    $status = 'En cours';
                    break;
                case 'resolue':
                    $status = 'Resolue';
                    break;
                default:
                    $status = $row['satus'];
            }
            
            // Format date
            $date_formatted = date('d/m/Y H:i', strtotime($row['date'] . ' ' . $row['temps']));
            
            // Get client name and CIN
            $client_name = remove_accents($row['client_prenom'] . ' ' . $row['client_nom']);
            $client_cin = $row['client_cin'];
            
            // Start a new row
            $pdf->Cell(25, 10, $client_cin, 1, 0, 'C');
            
            // Calculate height needed for the object text
            $object_text = remove_accents($row['objet']);
            
            // Store current position
            $x = $pdf->GetX();
            $y = $pdf->GetY();
            
            // Calculate how many lines the object text will take
            $lines = $pdf->WordWrap($object_text, 75);
            $line_count = count($lines);
            $line_height = 5; // Height per line
            $total_height = max(10, $line_count * $line_height); // Minimum 10mm
            
            // Draw the cell border first
            $pdf->Cell(75, $total_height, '', 1, 0);
            $pdf->SetXY($x, $y);
            
            // Print the text with proper wrapping
            $pdf->MultiCell(75, 5, $object_text, 0, 'L');
            
            // Reset position for next cells
            $pdf->SetXY($x + 75, $y);
            
            // Continue with other cells
            $pdf->Cell(30, $total_height, $client_name, 1, 0, 'L');
            $pdf->Cell(30, $total_height, $date_formatted, 1, 0, 'C');
            $pdf->Cell(30, $total_height, remove_accents($status), 1, 1, 'C');
        }
        
        // Add statistics
        $pdf->Ln(10);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(190, 10, 'Statistiques', 0, 1, 'L');
        
        // Get statistics
        $stats_query = "SELECT 
                            COUNT(*) as total,
                            SUM(CASE WHEN satus = 'non attribuer' THEN 1 ELSE 0 END) as non_attribuer,
                            SUM(CASE WHEN satus = 'en cours' THEN 1 ELSE 0 END) as en_cours,
                            SUM(CASE WHEN satus = 'resolue' THEN 1 ELSE 0 END) as resolue
                        FROM reclamation
                        WHERE date BETWEEN '$start_date' AND '$end_date'";
        
        if ($report_type == 'assigned') {
            $stats_query .= " AND id_admin = $admin_id";
        }
        
        $stats_result = $conn->query($stats_query);
        $stats = $stats_result->fetch_assoc();
        
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(95, 10, 'Nombre total de reclamations: ' . $stats['total'], 0, 0, 'L');
        $pdf->Cell(95, 10, 'Non attribuees: ' . $stats['non_attribuer'], 0, 1, 'L');
        $pdf->Cell(95, 10, 'En cours: ' . $stats['en_cours'], 0, 0, 'L');
        $pdf->Cell(95, 10, 'Resolues: ' . $stats['resolue'], 0, 1, 'L');
        
        // Calculate resolution rate
        if ($stats['total'] > 0) {
            $resolution_rate = round(($stats['resolue'] / $stats['total']) * 100, 2);
            $pdf->Cell(190, 10, 'Taux de resolution: ' . $resolution_rate . '%', 0, 1, 'L');
        }
    } else {
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(190, 10, 'Aucune reclamation trouvee pour cette periode.', 0, 1, 'C');
    }
    
    // Ajouter un espace avant la signature
    $pdf->Ln(15);
    
    // Texte "Signature" décalé vers la gauche
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 10, 'Signature:', 0, 1, 'L');
    
    // Dessiner un carré pour la signature
    $signature_y = $pdf->GetY();
    $pdf->Rect(10, $signature_y, 40, 30); // x, y, largeur, hauteur
    
    // Ajouter un peu d'espace après le carré de signature
    $pdf->SetY($signature_y + 35);
    
    // Ligne de séparation pour le footer
    $pdf->Line(10, $pdf->GetY(), 200, $pdf->GetY());
    $pdf->Ln(5);
    
    // Copyright à gauche sans accents
    $pdf->SetFont('Arial', 'I', 8);
    $pdf->Cell(190, 10, 'Copyright (c) ' . date('Y') . ' - Systeme de Gestion des Reclamations. Tous droits reserves.', 0, 1, 'L');
    
    // Output PDF
    $filename = 'rapport_' . $period_type . '_' . date('Y-m-d') . '.pdf';
    
    // Create reports directory if it doesn't exist
    $reports_dir = 'reports/';
    if (!is_dir($reports_dir)) {
        mkdir($reports_dir, 0755, true);
    }
    
    // Save a copy in the reports directory
    $pdf->Output('F', $reports_dir . $filename);
    
    // Send to browser
    $pdf->Output('D', $filename);
    exit;
}

// Function to remove accents (alternative to utf8_decode)
function remove_accents($str) {
    $unwanted_array = array(
        'é'=>'e', 'è'=>'e', 'ê'=>'e', 'ë'=>'e', 'à'=>'a', 'á'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a',
        'ì'=>'i', 'í'=>'i', 'î'=>'i', 'ï'=>'i', 'ò'=>'o', 'ó'=>'o', 'ô'=>'o', 'õ'=>'o', 'ö'=>'o',
        'ù'=>'u', 'ú'=>'u', 'û'=>'u', 'ü'=>'u', 'ñ'=>'n', 'ç'=>'c',
        'É'=>'E', 'È'=>'E', 'Ê'=>'E', 'Ë'=>'E', 'À'=>'A', 'Á'=>'A', 'Â'=>'A', 'Ã'=>'A', 'Ä'=>'A',
        'Ì'=>'I', 'Í'=>'I', 'Î'=>'I', 'Ï'=>'I', 'Ò'=>'O', 'Ó'=>'O', 'Ô'=>'O', 'Õ'=>'O', 'Ö'=>'O',
        'Ù'=>'U', 'Ú'=>'U', 'Û'=>'U', 'Ü'=>'U', 'Ñ'=>'N', 'Ç'=>'C'
    );
    return strtr($str, $unwanted_array);
}

// Check if we need to display the HTML page or generate a PDF
if (!isset($_POST['generate_report'])) {
    // Only output HTML if we're not generating a PDF
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports - Système de Réclamation</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/admin.css">
    <style>
        .report-container {
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .report-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--primary);
        }
        
        .report-form {
            display: grid;
            gap: 20px;
        }
        
        .form-group {
            display: grid;
            gap: 8px;
        }
        
        .form-label {
            font-weight: 500;
            color: var(--text-dark);
        }
        
        .form-select, .form-input {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 0.9rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }
        
        .date-inputs {
            display: none;
        }
        
        .report-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 20px;
        }
        
        .btn-generate {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-generate:hover {
            background-color: var(--primary-dark);
        }
        
        .report-message {
            background-color: #d4edda;
            color: #155724;
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .report-history {
            margin-top: 30px;
        }
        
        .history-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 15px;
            color: var(--text-dark);
        }
        
        .history-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .history-table th, .history-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .history-table th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        
        .history-table tr:hover {
            background-color: #f5f5f5;
        }
        
        .btn-download {
            background-color: var(--accent);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-download:hover {
            background-color: var(--accent-dark);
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
                <a href="rapports.php" class="active">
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
            <div class="welcome-message">Rapports</div>
            <div class="welcome-subtitle">Générez et consultez les rapports des réclamations</div>
            
            <?php if (!empty($report_message)): ?>
            <div class="report-message">
                <i class="fas fa-check-circle"></i>
                <?php echo $report_message; ?>
            </div>
            <?php endif; ?>
            
            <div class="report-container">
                <div class="report-title">Générer un nouveau rapport</div>
                
                <form class="report-form" method="post" action="">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Type de rapport</label>
                            <select name="report_type" class="form-select" required>
                                <option value="all" <?php echo ($report_type == 'all') ? 'selected' : ''; ?>>Toutes les réclamations</option>
                                <option value="assigned" <?php echo ($report_type == 'assigned') ? 'selected' : ''; ?>>Mes réclamations assignées</option>
                                <option value="resolved" <?php echo ($report_type == 'resolved') ? 'selected' : ''; ?>>Réclamations résolues</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Période</label>
                            <select name="period_type" id="period_selector" class="form-select" required>
                                <option value="weekly" <?php echo ($period_type == 'weekly') ? 'selected' : ''; ?>>Hebdomadaire</option>
                                <option value="monthly" <?php echo ($period_type == 'monthly') ? 'selected' : ''; ?>>Mensuelle</option>
                                <option value="custom" <?php echo ($period_type == 'custom') ? 'selected' : ''; ?>>Personnalisée</option>
                            </select>
                        </div>
                    </div>
                    
                    <div id="weekly_inputs" class="date-inputs">
                        <div class="form-group">
                            <label class="form-label">Sélectionner une semaine</label>
                            <input type="week" name="week_selector" class="form-input" value="<?php echo date('Y-\WW'); ?>">
                        </div>
                    </div>
                    
                    <div id="monthly_inputs" class="date-inputs">
                        <div class="form-group">
                            <label class="form-label">Sélectionner un mois</label>
                            <input type="month" name="month_selector" class="form-input" value="<?php echo date('Y-m'); ?>">
                        </div>
                    </div>
                    
                    <div id="custom_inputs" class="date-inputs">
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Date de début</label>
                                <input type="date" name="start_date" class="form-input" value="<?php echo date('Y-m-01'); ?>">
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Date de fin</label>
                                <input type="date" name="end_date" class="form-input" value="<?php echo date('Y-m-d'); ?>">
                            </div>
                        </div>
                    </div>
                    
                    <div class="report-actions">
                        <button type="submit" name="generate_report" class="btn-generate">
                            <i class="fas fa-file-pdf"></i>
                            Générer le rapport
                        </button>
                    </div>
                </form>
            </div>
            
            <div class="report-history">
                <div class="history-title">Historique des rapports récents</div>
                
                <?php
                // Get recent reports from a directory
                $reports_dir = 'reports/';
                $recent_reports = [];
                
                if (is_dir($reports_dir)) {
                    $files = scandir($reports_dir);
                    foreach ($files as $file) {
                        if ($file != '.' && $file != '..' && pathinfo($file, PATHINFO_EXTENSION) == 'pdf') {
                            $filepath = $reports_dir . $file;
                            $recent_reports[] = [
                                'name' => $file,
                                'date' => date('Y-m-d H:i:s', filemtime($filepath)),
                                'size' => filesize($filepath),
                                'path' => $filepath
                            ];
                        }
                    }
                    
                    // Sort by date (newest first)
                    usort($recent_reports, function($a, $b) {
                        return strtotime($b['date']) - strtotime($a['date']);
                    });
                    
                    // Limit to 10 most recent
                    $recent_reports = array_slice($recent_reports, 0, 10);
                }
                ?>
                
                <?php if (!empty($recent_reports)): ?>
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Nom du rapport</th>
                            <th>Date de génération</th>
                            <th>Taille</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_reports as $report): ?>
                        <tr>
                            <td><?php echo $report['name']; ?></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($report['date'])); ?></td>
                            <td><?php echo round($report['size'] / 1024, 2); ?> KB</td>
                            <td>
                                <a href="<?php echo $report['path']; ?>" class="btn-download" download>
                                    <i class="fas fa-download"></i> Télécharger
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p>Aucun rapport récent trouvé.</p>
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
        
        // Show/hide date inputs based on period type
        const periodSelector = document.getElementById('period_selector');
        const weeklyInputs = document.getElementById('weekly_inputs');
        const monthlyInputs = document.getElementById('monthly_inputs');
        const customInputs = document.getElementById('custom_inputs');
        
        function updateDateInputs() {
            const selectedPeriod = periodSelector.value;
            
            weeklyInputs.style.display = 'none';
            monthlyInputs.style.display = 'none';
            customInputs.style.display = 'none';
            
            if (selectedPeriod === 'weekly') {
                weeklyInputs.style.display = 'block';
            } else if (selectedPeriod === 'monthly') {
                monthlyInputs.style.display = 'block';
            } else if (selectedPeriod === 'custom') {
                customInputs.style.display = 'block';
            }
        }
        
        // Initial update
        updateDateInputs();
        
        // Update on change
        periodSelector.addEventListener('change', updateDateInputs);
    </script>
</body>
</html>
<?php
}
?>
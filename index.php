<?php
session_start();
require_once 'config/db.php';

$loginError = '';

// 1. Traitement  LOGIN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_login'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    // Identifiants
    if ($username === 'EMIT_Fort-Dauphin@2026.com' && $password === 'FD-Emit@2026') {
        $_SESSION['is_logged_in'] = true;
        $_SESSION['username'] = $username;
        header("Location: index.php");
        exit;
    } else {
        $loginError = "Nom d'utilisateur ou mot de passe incorrect !";
    }
}

// 2. Traitement an'ny LOGOUT 
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

$isLoggedIn = isset($_SESSION['is_logged_in']) && $_SESSION['is_logged_in'] === true;

$message = '';
$messageType = '';

// Impossible d'ajouter des élèves sans être connecté.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter_etudiant']) && $isLoggedIn) {
    $matricule = trim($_POST['matricule']);
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $date_naissance = $_POST['date_naissance'];
    $id_parcours = $_POST['id_parcours'];
    $niveau = $_POST['niveau'];

    $photo_name = 'default.png';
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['photo']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (in_array($ext, $allowed)) {
            $photo_name = time() . '_' . preg_replace("/[^a-zA-Z0-9.]/", "_", $filename);
            $target = 'uploads/' . $photo_name;

            if (!is_dir('uploads')) {
                mkdir('uploads', 0777, true);
            }
            move_uploaded_file($_FILES['photo']['tmp_name'], $target);
        }
    }

    try {
        $sql = "INSERT INTO etudiants (matricule, nom, prenom, date_naissance, id_parcours, niveau, photo_url) 
                VALUES (:matricule, :nom, :prenom, :date_naissance, :id_parcours, :niveau, :photo_url)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':matricule' => $matricule,
            ':nom' => $nom,
            ':prenom' => $prenom,
            ':date_naissance' => $date_naissance,
            ':id_parcours' => $id_parcours,
            ':niveau' => $niveau,
            ':photo_url' => $photo_name
        ]);

        $message = "Étudiant ajouté avec succès !";
        $messageType = "success";
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            $message = "Erreur: Ce matricule existe déjà !";
        } else {
            $message = "Erreur: " . $e->getMessage();
        }
        $messageType = "danger";
    }
}

// DONNÉES STATISTIQUES //
$stmtTotal = $pdo->query("SELECT COUNT(*) as total FROM etudiants");
$totalEtudiants = $stmtTotal->fetch()['total'] ?? 0;

$stmtParcours = $pdo->query("SELECT p.code_parcours, COUNT(e.id_etudiant) as total FROM parcours p LEFT JOIN etudiants e ON p.id_parcours = e.id_parcours GROUP BY p.code_parcours");
$parcoursData = [];
while ($row = $stmtParcours->fetch()) {
    $parcoursData[$row['code_parcours']] = $row['total'];
}

$reqNiveau = $pdo->query("
    SELECT p.code_parcours, e.niveau, COUNT(e.id_etudiant) as total 
    FROM etudiants e 
    JOIN parcours p ON e.id_parcours = p.id_parcours 
    GROUP BY p.code_parcours, e.niveau
")->fetchAll(PDO::FETCH_ASSOC);

$dataAES = [0, 0, 0];
$dataICM = [0, 0, 0];
$levels = ['L1', 'L2', 'L3'];

foreach ($reqNiveau as $row) {
    $idx = array_search($row['niveau'], $levels);
    if ($idx !== false) {
        if (strtoupper($row['code_parcours']) === 'AES') $dataAES[$idx] = (int)$row['total'];
        if (strtoupper($row['code_parcours']) === 'ICM') $dataICM[$idx] = (int)$row['total'];
    }
}

$statMateriel = ['Bon' => 0, 'Moyen' => 0, 'En panne' => 0, 'Hors service' => 0];
try {
    $reqMat = $pdo->query("SELECT etat, COUNT(*) as total FROM materiel GROUP BY etat")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($reqMat as $etat => $tot) {
        if (isset($statMateriel[$etat])) $statMateriel[$etat] = (int)$tot;
    }
} catch (Exception $e) {}

$clubsListes = [];
try {
    $reqClubs = $pdo->query("
        SELECT c.nom_club, COUNT(cm.id_inscription) as total_membres
        FROM clubs c
        LEFT JOIN club_membres cm ON c.id_club = cm.id_club
        GROUP BY c.id_club, c.nom_club
        ORDER BY c.nom_club ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $clubsListes = $reqClubs;
} catch (Exception $e) {
    $clubsListes = [];
}

$parcoursList = $pdo->query("SELECT * FROM parcours")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIRENE - EMIT</title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        :root {
            --bg-dark: #191633;
            --accent: #90c7ee;
            --bg-light: #f4f6f9;
            --text-dark: #191633;
            --card-shadow: 0 4px 10px rgba(0,0,0,0.05);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }

        body {
            background-color: var(--bg-light);
            color: var(--text-dark);
            display: flex;
            min-height: 100vh;
        }

        /* Dashboard non connecté sy flou/blur */
        .content-blur {
            filter: blur(5px);
            pointer-events: none;
            user-select: none;
        }

        /* SIDEBAR FIXE */
        .sidebar {
            width: 250px;
            height: 100vh;
            position: fixed;
            top: 0; left: 0;
            background-color: var(--bg-dark);
            color: #ffffff;
            padding: 20px 15px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            z-index: 1000;
            overflow-y: auto;
        }

        .sidebar img {
            max-width: 75px !important; max-height: 75px !important;
            width: 75px !important; height: 75px !important;
            border-radius: 50% !important; object-fit: cover;
            background: #ffffff; display: block; margin: 0 auto 10px auto;
        }

        .sidebar .brand {
            font-size: 1.1rem; font-weight: bold; color: var(--accent);
            margin-bottom: 20px; text-align: center;
            border-bottom: 1px solid rgba(144, 199, 238, 0.2); padding-bottom: 10px;
        }

        .menu-list { list-style: none; }
        .menu-item { margin-bottom: 5px; }

        .menu-link {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 12px; color: #e0e0e0; text-decoration: none;
            border-radius: 6px; font-size: 0.85rem; transition: background 0.2s, color 0.2s;
        }

        .menu-link img { width: 18px !important; height: 18px !important; margin: 0 !important; border-radius: 0 !important; background: transparent !important; }

        .menu-link:hover, .menu-link.active { background-color: var(--accent); color: var(--bg-dark); font-weight: 600; }

        .submenu { list-style: none; padding-left: 20px; display: none; margin-top: 4px; }
        .menu-item.has-submenu:hover .submenu { display: block; }
        .submenu-link { display: block; padding: 6px 10px; color: #b0b0b0; text-decoration: none; font-size: 0.8rem; border-radius: 4px; }
        .submenu-link:hover { color: var(--accent); }

        .sidebar-footer {
            margin-top: auto; padding-top: 15px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center; font-size: 0.75rem; color: #a0a0a0;
        }

        .sidebar-footer .author-name { color: var(--accent); font-weight: bold; font-size: 0.8rem; margin-top: 3px; display: block; }
        .sidebar-footer .year { color: #e0e0e0; font-size: 0.75rem; margin-top: 2px; }

        .main-content { margin-left: 250px; flex: 1; padding: 25px; min-height: 100vh; }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .stat-card { background: #ffffff; padding: 15px 18px; border-radius: 10px; box-shadow: var(--card-shadow); border-left: 4px solid var(--accent); }
        .stat-card h3 { font-size: 0.75rem; color: #666; margin-bottom: 6px; text-transform: uppercase; }
        .stat-card .number { font-size: 1.5rem; font-weight: bold; color: var(--bg-dark); }

        .details-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px; margin-bottom: 20px; }
        .detail-card { background: white; padding: 12px 18px; border-radius: 10px; box-shadow: var(--card-shadow); }
        .badge-niveau { display: inline-block; padding: 2px 6px; background: #eef5fc; color: #191633; font-size: 0.75rem; font-weight: bold; border-radius: 4px; margin-right: 4px; }

        .charts-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        @media (max-width: 1024px) { .charts-grid { grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); } }

        .chart-card { background: white; padding: 15px; border-radius: 10px; box-shadow: var(--card-shadow); display: flex; flex-direction: column; }
        .chart-card h3 { font-size: 0.85rem; margin-bottom: 12px; color: #333; }
        .chart-wrapper { position: relative; height: 200px; width: 100%; }

        .clubs-summary-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; margin-top: 5px; }
        .clubs-summary-table th { text-align: left; padding: 8px; background: #f0f4f8; color: #191633; border-bottom: 2px solid #ddd; }
        .clubs-summary-table td { padding: 8px; border-bottom: 1px solid #eee; }

        /* MODAL POPUP LOGIN STYLES */
        .login-overlay {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(25, 22, 51, 0.85);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 9999;
        }

        .login-box {
            background: #ffffff;
            padding: 30px;
            border-radius: 12px;
            width: 90%;
            max-width: 380px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            text-align: center;
        }

        .login-box img.logo { width: 70px; height: 70px; margin-bottom: 10px; }
        .login-box h2 { font-size: 1.2rem; color: var(--bg-dark); margin-bottom: 5px; }
        .login-box p { font-size: 0.8rem; color: #666; margin-bottom: 20px; }

        .form-group { margin-bottom: 15px; text-align: left; }
        .form-group label { display: block; font-size: 0.75rem; font-weight: bold; margin-bottom: 5px; color: #333; }
        .form-group input {
            width: 100%; padding: 10px; border: 1px solid #ccc;
            border-radius: 6px; font-size: 0.85rem; outline: none;
        }

        /* Style spécifique pour l'affichage des mots de passe */
        .password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        .password-wrapper input {
            padding-right: 40px;
        }
        .toggle-pwd-btn {
            position: absolute;
            right: 8px;
            background: none;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 4px;
            outline: none;
        }
        .toggle-pwd-btn img {
            width: 20px;
            height: 20px;
            object-fit: contain;
           /* Petit filtre pour rendre l'icône noire/gris clair */
            filter: invert(30%);
        }

        .btn-login {
            width: 100%; background: var(--bg-dark); color: white;
            border: none; padding: 10px; border-radius: 6px;
            font-weight: bold; cursor: pointer; transition: background 0.2s;
        }
        .btn-login:hover { background: #3e9fe4; }

        /* DARK MODE STYLES */
        body.dark-mode { background-color: #121212 !important; color: #e0e0e0 !important; }
        body.dark-mode .main-content { background-color: #121212 !important; }
        body.dark-mode .chart-card, body.dark-mode .stat-card, body.dark-mode .detail-card {
            background-color: #1e1e1e !important; color: #ffffff !important; box-shadow: 0 4px 10px rgba(0,0,0,0.3) !important;
        }
        body.dark-mode h1, body.dark-mode h3, body.dark-mode h4 { color: #ffffff !important; }
        body.dark-mode p { color: #aaa !important; }
        body.dark-mode .clubs-summary-table th { background: #2a2a2a; color: #90c7ee; }
        body.dark-mode .clubs-summary-table td { border-bottom-color: #333; }
    </style>
</head>
<body>

    <!-- POP-UP LOGIN -->
    <?php if (!$isLoggedIn): ?>
    <div class="login-overlay">
        <div class="login-box">
            <img src="image/Logo EMIT.png" alt="Logo EMIT" class="logo">
            <h2>Authentification</h2>
            <p>Saisissez vos identifiants pour accéder à SIRENE.</p>

            <?php if ($loginError): ?>
                <div style="background: #f8d7da; color: #721c24; padding: 8px; border-radius: 5px; font-size: 0.75rem; margin-bottom: 12px;">
                    <?= htmlspecialchars($loginError) ?>
                </div>
            <?php endif; ?>

            <form action="" method="POST">
                <input type="hidden" name="action_login" value="1">
                <div class="form-group">
                    <label>Nom d'utilisateur</label>
                    <input type="text" name="username" placeholder="Ohatra: EMIT_Fort-Dauphin@2025.com" required autofocus>
                </div>
                
                <div class="form-group">
                    <label>Mot de passe</label>
                    <div class="password-wrapper">
                        <input type="password" id="loginPassword" name="password" placeholder="••••••••" required>
                        <button type="button" class="toggle-pwd-btn" onclick="togglePasswordVisibility()">
                            <img id="eyeIcon" src="image/eyelashes.png" alt="Afficher/Masquer">
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-login">Se Connecter</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <!-- SIDEBAR -->
    <aside class="sidebar <?= !$isLoggedIn ? 'content-blur' : '' ?>">
        <div>
            <div class="images">
                <img src="image/Logo EMIT.png" alt="Logo EMIT">
            </div>
            <div class="brand">EMIT Fort-Dauphin</div>
            <ul class="menu-list">
                <li class="menu-item"><a href="index.php" class="menu-link active"><img src="image/chart.png" alt=""> Tableau de bord</a></li>
                <li class="menu-item has-submenu">
                    <a href="#" class="menu-link"><img src="image/Gestion1.png" alt=""> Gestion Étudiants ▾</a>
                    <ul class="submenu">
                        <li><a href="pages/etudiants_digitalisation.php?parcours=AES" class="submenu-link">Digitalisations</a></li>
                        <li><a href="pages/etudiants.php" class="submenu-link">Tous les Étudiants</a></li>
                    </ul>
                </li>
                <li class="menu-item has-submenu">
                    <a href="#" class="menu-link"><img src="image/finance.png" alt=""> Suivi Financier ▾</a>
                    <ul class="submenu">
                        <li><a href="pages/ecolage.php" class="submenu-link">Suivi Tranche</a></li>
                        <li><a href="pages/wifi.php" class="submenu-link">Suivi WiFi</a></li>
                        <li><a href="pages/bourse.php" class="submenu-link">Bourse</a></li>
                    </ul>
                </li>
                <li class="menu-item"><a href="pages/notes.php" class="menu-link"><img src="image/note.png" alt=""> Notes, Évaluations</a></li>
                <li class="menu-item"><a href="pages/matieres.php" class="menu-link"><img src="image/matiere.png" alt=""> Matières</a></li>
                <li class="menu-item"><a href="pages/clubs.php" class="menu-link"><img src="image/club.png" alt=""> CLUB</a></li>
                <li class="menu-item"><a href="pages/materiel.php" class="menu-link"><img src="image/materiel.png" alt=""> Matériels Bureau</a></li>
                
                <?php if ($isLoggedIn): ?>
                    <li class="menu-item" style="margin-top: 15px;">
                        <a href="?logout=1" class="menu-link" style="background: #dc3545; color: white;">
                            Deconnexion
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="sidebar-footer">
            Développé par :
            <i><span class="author-name">Jocin RANDRIAMIASINA</span></i>
            <div class="year">© <?= date('Y') ?> SIRENE</div>
        </div>
    </aside>

    <!-- DASHBOARD CONTENT -->
    <main class="main-content <?= !$isLoggedIn ? 'content-blur' : '' ?>">
        
        <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 10px;">
            <div>
                <h1 style="color: var(--bg-dark); font-size: 1.3rem; margin: 0;"><b>SIRENE</b></h1>
                <p style="color: #666; font-size: 0.8rem; margin-top: 3px;">
                    <b><span style="color: #3e9fe4;">S</span></b>ystème d'<b><span style="color: #3e9fe4;">I</span></b>nformation et des <b><span style="color: #3e9fe4;">R</span></b>enseignements de l'<b><span style="color: #3e9fe4;">E</span></b>MIT pour le <b><span style="color: #3e9fe4;">N</span></b>umérique et l'<b><span style="color: #3e9fe4;">E</span></b>xcellence.
                </p>
            </div>
            <div style="display: flex; gap: 10px; align-items: center;">
                <button onclick="toggleDarkMode()" id="darkModeBtn" style="background: #191633; color: white; border: none; padding: 8px 14px; border-radius: 6px; font-weight: bold; font-size: 0.8rem; cursor: pointer;">
                    <img src="image/moon.png" alt="moon">
                </button>
            </div>
        </header>

        <!-- Cards Statistiques -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>TOTAL GÉNÉRAL ÉTUDIANTS</h3>
                <div class="number"><?= $totalEtudiants ?></div>
            </div>
            <div class="stat-card">
                <h3>ÉTUDIANTS EN AES</h3>
                <div class="number"><?= $parcoursData['AES'] ?? 0 ?></div>
            </div>
            <div class="stat-card">
                <h3>ÉTUDIANTS EN ICM</h3>
                <div class="number"><?= $parcoursData['ICM'] ?? 0 ?></div>
            </div>
        </div>

        <!-- Detail Par Niveau -->
        <div class="details-grid">
            <div class="detail-card" style="border-left: 4px solid #3e9fe4;">
                <h4 style="color: #3e9fe4; font-size: 0.85rem; margin-bottom: 8px;">Parcours AES </h4>
                <div style="display: flex; justify-content: space-around; font-weight: bold; font-size: 0.8rem;">
                    <span><span class="badge-niveau">L1</span> <?= $dataAES[0] ?> étud.</span>
                    <span><span class="badge-niveau">L2</span> <?= $dataAES[1] ?> étud.</span>
                    <span><span class="badge-niveau">L3</span> <?= $dataAES[2] ?> étud.</span>
                </div>
            </div>

            <div class="detail-card" style="border-left: 4px solid #3e9fe4;">
                <h4 style="color: #3e9fe4; font-size: 0.85rem; margin-bottom: 8px;">Parcours ICM</h4>
                <div style="display: flex; justify-content: space-around; font-weight: bold; font-size: 0.8rem;">
                    <span><span class="badge-niveau">L1</span> <?= $dataICM[0] ?> étud.</span>
                    <span><span class="badge-niveau">L2</span> <?= $dataICM[1] ?> étud.</span>
                    <span><span class="badge-niveau">L3</span> <?= $dataICM[2] ?> étud.</span>
                </div>
            </div>
        </div>

        <!-- Section Graphiques -->
        <div class="charts-grid">
            <div class="chart-card">
                <h3>Répartition par Licence</h3>
                <div class="chart-wrapper"><canvas id="licenceChart"></canvas></div>
            </div>

            <div class="chart-card">
                <h3>État Matériels Bureau</h3>
                <div class="chart-wrapper"><canvas id="materielChart"></canvas></div>
            </div>

            <div class="chart-card">
                <h3>Statut Suivi WiFi</h3>
                <div class="chart-wrapper"><canvas id="wifiChart"></canvas></div>
            </div>

            <div class="chart-card" style="grid-column: span 2;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                    <h3 style="margin:0; font-size:0.9rem;">Répartition des Membres par Club</h3>
                    <a href="pages/clubs.php" style="font-size:0.8rem; color:#3e9fe4; text-decoration:none; font-weight:bold;">Gérer les clubs ➔</a>
                </div>
                
                <div style="overflow-y: auto; max-height: 200px;">
                    <table class="clubs-summary-table">
                        <thead>
                            <tr>
                                <th>Nom du Club</th>
                                <th style="text-align: right;">Total Membres Enregistrés</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($clubsListes)): ?>
                                <tr><td colspan="2" style="text-align:center;">Aucun club enregistré.</td></tr>
                            <?php else: ?>
                                <?php foreach ($clubsListes as $club): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($club['nom_club']) ?></strong></td>
                                        <td style="text-align: right; font-weight: bold; color: #28a745;">
                                            <?= $club['total_membres'] ?> membre(s)
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="chart-card">
                <h3>Statut Suivi Tranches</h3>
                <div class="chart-wrapper"><canvas id="trancheChart"></canvas></div>
            </div>
        </div>

    </main>

    <script>
        // Fonction pour afficher/masquer les mots de passe
        function togglePasswordVisibility() {
            const pwdInput = document.getElementById('loginPassword');
            const eyeIcon = document.getElementById('eyeIcon');

            if (pwdInput.type === 'password') {
                pwdInput.type = 'text';
                eyeIcon.src = 'image/eye.png'; // On voit les yeux ouverts.
            } else {
                pwdInput.type = 'password';
                eyeIcon.src = 'image/eyelashes.png'; // Cacher les yeux (cils)
            }
        }

        function toggleDarkMode() {
            document.body.classList.toggle('dark-mode');
        }

        Chart.defaults.font.size = 11;

        const ctxLicence = document.getElementById('licenceChart').getContext('2d');
        new Chart(ctxLicence, {
            type: 'bar',
            data: {
                labels: ['L1', 'L2', 'L3'],
                datasets: [
                    { label: 'AES', data: <?= json_encode($dataAES) ?>, backgroundColor: '#3e9fe4', borderRadius: 3, barPercentage: 0.4 },
                    { label: 'ICM', data: <?= json_encode($dataICM) ?>, backgroundColor: '#28a745', borderRadius: 3, barPercentage: 0.4 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } }
        });

        const ctxMateriel = document.getElementById('materielChart').getContext('2d');
        new Chart(ctxMateriel, {
            type: 'doughnut',
            data: {
                labels: ['Bon', 'Moyen', 'En panne', 'Hors service'],
                datasets: [{
                    data: [<?= $statMateriel['Bon'] ?>, <?= $statMateriel['Moyen'] ?>, <?= $statMateriel['En panne'] ?>, <?= $statMateriel['Hors service'] ?>],
                    backgroundColor: ['#28a745', '#ffc107', '#fd7e14', '#dc3545']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });

        const ctxWifi = document.getElementById('wifiChart').getContext('2d');
        new Chart(ctxWifi, {
            type: 'pie',
            data: {
                labels: ['Payé', 'En Retard'],
                datasets: [{ data: [75, 25], backgroundColor: ['#17a2b8', '#dc3545'] }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });

        const ctxTranche = document.getElementById('trancheChart').getContext('2d');
        new Chart(ctxTranche, {
            type: 'bar',
            data: {
                labels: ['Tranche 1', 'Tranche 2', 'Tranche 3'],
                datasets: [{
                    label: 'Payés (%)',
                    data: [90, 60, 30],
                    backgroundColor: '#6f42c1',
                    borderRadius: 3,
                    barPercentage: 0.4
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, max: 100 } } }
        });
    </script>
</body>
</html>
<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// 1. SUPPRESSION ETUDIANT
if (isset($_GET['delete'])) {
    $id_to_delete = intval($_GET['delete']);
    try {
        $stmt_img = $pdo->prepare("SELECT photo_url FROM etudiants WHERE id_etudiant = ?");
        $stmt_img->execute([$id_to_delete]);
        $student_img = $stmt_img->fetch();

        if ($student_img && $student_img['photo_url'] !== 'default.png') {
            @unlink('../uploads/' . $student_img['photo_url']);
        }

        $stmt = $pdo->prepare("DELETE FROM etudiants WHERE id_etudiant = ?");
        $stmt->execute([$id_to_delete]);

        header("Location: etudiants.php?msg=deleted");
        exit();
    } catch (PDOException $e) {
        $message = "Erreur de suppression: " . $e->getMessage();
        $messageType = "danger";
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "Étudiant supprimé avec succès !";
    $messageType = "success";
}

// 2. ENREGISTREMENT / MODIFICATION ETUDIANT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_etudiant_full'])) {
    $id_etudiant     = $_POST['id_etudiant'] ?? '';
    $num_inscription = trim($_POST['num_inscription']);
    $nom             = trim($_POST['nom']);
    $prenom          = trim($_POST['prenom']);
    $sexe            = $_POST['sexe'];
    $date_naissance  = $_POST['date_naissance'];
    $nom_parent      = trim($_POST['nom_parent']);
    $cin             = trim($_POST['cin']);
    $date_delivrance = !empty($_POST['date_delivrance']) ? $_POST['date_delivrance'] : NULL;
    $lieu_delivrance = trim($_POST['lieu_delivrance']);
    $nationalite     = trim($_POST['nationalite']);
    $serie_bacc      = trim($_POST['serie_bacc']);
    $date_bacc       = !empty($_POST['date_bacc']) ? intval($_POST['date_bacc']) : NULL;
    $adresse_exacte  = trim($_POST['adresse_exacte']);
    $telephone       = trim($_POST['telephone']);
    $email           = trim($_POST['email']);
    $id_parcours     = intval($_POST['id_parcours']);
    $niveau          = $_POST['niveau'];
    $frais_scolarite = floatval($_POST['frais_scolarite'] ?? 300000);
    $annee_academique= intval($_POST['annee_academique'] ?? date('Y'));

    // Upload Photo
    $photo_name = $_POST['existing_photo'] ?? 'default.png';
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed)) {
            $photo_name = time() . '_' . preg_replace("/[^a-zA-Z0-9.]/", "_", $_FILES['photo']['name']);
            if (!is_dir('../uploads')) { mkdir('../uploads', 0777, true); }
            if (move_uploaded_file($_FILES['photo']['tmp_name'], '../uploads/' . $photo_name)) {
                if (!empty($_POST['existing_photo']) && $_POST['existing_photo'] !== 'default.png') {
                    @unlink('../uploads/' . $_POST['existing_photo']);
                }
            }
        }
    }

    try {
        $pdo->beginTransaction();

        // Insérer / Mettre à jour amin'ny etudiants_digitalisation
        $check_dig = $pdo->prepare("SELECT id_etudiant FROM etudiants_digitalisation WHERE num_inscription = ?");
        $check_dig->execute([$num_inscription]);
        $exists_dig = $check_dig->fetch();

        if ($exists_dig) {
            $sql_dig = "UPDATE etudiants_digitalisation SET 
                        nom=:nom, prenom=:prenom, sexe=:sexe, date_naissance=:date_naissance, 
                        nom_parent=:nom_parent, cin=:cin, date_delivrance=:date_delivrance, 
                        lieu_delivrance=:lieu_delivrance, nationalite=:nationalite, 
                        serie_bacc=:serie_bacc, date_bacc=:date_bacc, adresse_exacte=:adresse_exacte, 
                        telephone=:telephone, email=:email, id_parcours=:id_parcours, 
                        niveau=:niveau, frais_scolarite=:frais_scolarite, annee_academique=:annee_academique, 
                        photo_url=:photo_url WHERE num_inscription=:num_inscription";
        } else {
            $sql_dig = "INSERT INTO etudiants_digitalisation 
                        (num_inscription, nom, prenom, sexe, date_naissance, nom_parent, cin, 
                         date_delivrance, lieu_delivrance, nationalite, serie_bacc, date_bacc, 
                         adresse_exacte, telephone, email, id_parcours, niveau, frais_scolarite, annee_academique, photo_url) 
                        VALUES 
                        (:num_inscription, :nom, :prenom, :sexe, :date_naissance, :nom_parent, :cin, 
                         :date_delivrance, :lieu_delivrance, :nationalite, :serie_bacc, :date_bacc, 
                         :adresse_exacte, :telephone, :email, :id_parcours, :niveau, :frais_scolarite, :annee_academique, :photo_url)";
        }
        $stmt_dig = $pdo->prepare($sql_dig);
        $stmt_dig->execute([
            ':num_inscription' => $num_inscription, ':nom' => $nom, ':prenom' => $prenom, ':sexe' => $sexe,
            ':date_naissance' => $date_naissance, ':nom_parent' => $nom_parent, ':cin' => $cin,
            ':date_delivrance' => $date_delivrance, ':lieu_delivrance' => $lieu_delivrance,
            ':nationalite' => $nationalite, ':serie_bacc' => $serie_bacc, ':date_bacc' => $date_bacc,
            ':adresse_exacte' => $adresse_exacte, ':telephone' => $telephone, ':email' => $email,
            ':id_parcours' => $id_parcours, ':niveau' => $niveau, ':frais_scolarite' => $frais_scolarite,
            ':annee_academique' => $annee_academique, ':photo_url' => $photo_name
        ]);

        // Insérer / Mettre à jour amin'ny tabilao etudiants
        if (!empty($id_etudiant)) {
            $sql = "UPDATE etudiants SET matricule = :matricule, nom = :nom, prenom = :prenom, 
                    date_naissance = :date_naissance, id_parcours = :id_parcours, niveau = :niveau, photo_url = :photo_url 
                    WHERE id_etudiant = :id_etudiant";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':matricule' => $num_inscription,
                ':nom' => $nom,
                ':prenom' => $prenom,
                ':date_naissance' => $date_naissance,
                ':id_parcours' => $id_parcours,
                ':niveau' => $niveau,
                ':photo_url' => $photo_name,
                ':id_etudiant' => $id_etudiant
            ]);
            $message = "Étudiant mis à jour avec succès !";
        } else {
            $sql = "INSERT INTO etudiants (matricule, nom, prenom, date_naissance, id_parcours, niveau, photo_url) 
                    VALUES (:matricule, :nom, :prenom, :date_naissance, :id_parcours, :niveau, :photo_url)
                    ON DUPLICATE KEY UPDATE nom=VALUES(nom), prenom=VALUES(prenom), date_naissance=VALUES(date_naissance), id_parcours=VALUES(id_parcours), niveau=VALUES(niveau), photo_url=VALUES(photo_url)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':matricule' => $num_inscription,
                ':nom' => $nom,
                ':prenom' => $prenom,
                ':date_naissance' => $date_naissance,
                ':id_parcours' => $id_parcours,
                ':niveau' => $niveau,
                ':photo_url' => $photo_name
            ]);
            $message = "Étudiant ajouté et synchronisé avec succès !";
        }

        $pdo->commit();
        $messageType = "success";
    } catch (PDOException $e) {
        $pdo->rollBack();
        $message = "Erreur: " . $e->getMessage();
        $messageType = "danger";
    }
}

// Récupération ny lisitry ny mpianatra rehetra
$query = "SELECT e.*, p.code_parcours, p.nom_parcours 
          FROM etudiants e 
          JOIN parcours p ON e.id_parcours = p.id_parcours 
          ORDER BY e.id_etudiant DESC";
$etudiants = $pdo->query($query)->fetchAll();

// Liste parcours ho an'ny Modal
$parcoursList = $pdo->query("SELECT * FROM parcours ORDER BY code_parcours ASC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
    <title>Gestion des Étudiants - EMIT</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            height: 100vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            margin: 0;
            background: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .main-wrapper {
            max-width: 1350px;
            width: 100%;
            margin: 0 auto;
            padding: 15px 20px;
            display: flex;
            flex-direction: column;
            height: 100vh;
            box-sizing: border-box;
        }

        .sticky-header-container {
            flex-shrink: 0;
            background: #f4f6f9;
            padding-bottom: 10px;
        }

        .sticky-header-container a {
            color: #3e9fe4;
            padding: 6px;
            margin: 20px;
            border-radius: 10px;            
        }

        .sticky-header-container a:hover {
            color: #191633;        
        }

        .filter-card {
            background: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            box-shadow: var(--card-shadow, 0 4px 10px rgba(0,0,0,0.05));
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-card input, .filter-card select {
            padding: 8px 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            outline: none;
        }

        .search-box {
            flex: 1;
            min-width: 200px;
        }

        .btn-exp {
            padding: 8px 14px;
            border-radius: 6px;
            border: none;
            font-weight: bold;
            cursor: pointer;
            color: white;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: 0.2s;
        }
        .btn-excel { background: #3e9fe4; }
        .btn-excel:hover { background: #1d7dc2; }
        .btn-print { background: #3e9fe4; }
        .btn-print:hover { background: #1d7dc2; }

        .btn-ajouter {
            background: #3e9fe4;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 5px;
            transition: 0.2s;
        }
        .btn-ajouter:hover { background: #105f97; }

        .table-container {
            background: #ffffff;
            border-radius: 10px;
            box-shadow: var(--card-shadow, 0 4px 10px rgba(0,0,0,0.05));
            flex: 1;
            overflow-y: auto;
            margin-top: 10px;
            position: relative;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        thead th {
            position: sticky;
            top: 0;
            background: #191633;
            font-size: 12px;
            color: #ffffff;
            padding: 14px 15px;
            z-index: 10;
        }

        td {
            padding: 6px 8px;
            border-bottom: 1px solid #eee;
        }

        tr:hover { background: #eaf5fd; }

        tbody {
            font-size: 12px;
        }

        .student-avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            object-fit: cover;
        }

        .badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.85rem;
            font-weight: bold;
        }
        .badge-l1 { background: #e3f2fd; color: #0d47a1; }
        .badge-l2 { background: #e8f5e9; color: #1b5e20; }
        .badge-l3 { background: #fff3e0; color: #e65100; }

        .btn-action {
            padding: 5px 9px;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            font-size: 11px;
            font-weight: bold;
            text-decoration: none;
            display: inline-block;
        }
        .btn-edit { background: #3e9fe4; color: #fff; margin-right: 5px; }
        .btn-edit:hover { background: #1d7dc2; }
        .btn-delete { background: #dc3545; color: #fff; }
        .btn-delete:hover { background: #c82333; }

        /* Modal Overlay */
        .modal-overlay {
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(25, 22, 51, 0.6);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .modal-content {
            background: #ffffff;
            padding: 25px;
            border-radius: 12px;
            width: 95%;
            max-width: 900px;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            box-shadow: 0 5px 20px rgba(0,0,0,0.3);
        }
        .close-btn {
            position: absolute;
            top: 15px; right: 20px;
            font-size: 1.8rem;
            cursor: pointer;
            color: #888;
            font-weight: bold;
        }

        /* Formulaire Grid */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }
        .form-group {
            display: flex;
            flex-direction: column;
        }
        .form-group label {
            font-weight: bold;
            font-size: 0.78rem;
            margin-bottom: 4px;
            color: #191633;
        }

        .form-material input[type="text"],
        .form-material input[type="number"],
        .form-material input[type="date"],
        .form-material input[type="email"],
        .form-material select {
            width: 100%;
            padding: 8px 12px;
            border: 1.5px solid #ccc;
            border-radius: 6px;
            box-sizing: border-box;
            outline: none;
            transition: all 0.3s ease;
            background-color: #fff;
        }

        .form-material input:focus, .form-material select:focus {
            border-color: #3e9fe4;
            box-shadow: 0 0 0 1px #3e9fe4;
        }

     @media print {
            @page {
                size: landscape;
                margin: 0; /* Manala ny en-tête / pied de page (URL, Date) */
            }
            body { background: #fff; padding: 10mm; }
            .header-actions, .filter-card, .btn-act, .btn-add, .close-btn, .search-box { display: none !important; }
            .table-card { box-shadow: none; padding: 0; }
            table { font-size: 9px; }
            th:last-child, td:last-child { display: none; }
        }

        @media print {
    
    @page {
        size: landscape;
        margin: 5mm; 
    }

    body {
        background: #fff;
        overflow: visible;
        height: auto;
        padding: 0 !important;
        margin: 0 !important;
    }

    
    .sticky-header-container a, 
    .header-actions, 
    .filter-card, 
    .btn-action, 
    .btn-act, 
    .btn-ajouter, 
    .close-btn, 
    .search-box { 
        display: none !important; 
    }

    .table-container, .table-card { 
        box-shadow: none !important; 
        overflow: visible !important; 
        padding: 0 !important; 
        margin: 0 !important; 
    }

    table { 
        width: 100% !important; 
        font-size: 10px !important; 
    }

    
    th:last-child, td:last-child { 
        display: none !important; 
    }
}

      
    </style>
</head>
<body>

    <div class="main-wrapper">
        <div class="sticky-header-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <div>
                    <a href="../index.php" style="text-decoration: none; font-weight: bold;">⬅ Tableau de Bord</a>
                    <h2 style="color: #191633; margin-top: 5px; margin-bottom: 0;">Liste Générale des Étudiants</h2>
                </div>
            </div>

            <div class="filter-card">
                <input type="text" id="searchInput" style="font-size: 11px;" onkeyup="filterTable()" placeholder="Rechercher par Nom, Prénom ou Matricule..." class="search-box">
                
                <select id="filterParcours" style="font-size: 11px;" onchange="filterTable()">
                    <option value="">Tous les Parcours</option>
                    <?php foreach ($parcoursList as $p): ?>
                        <option value="<?= htmlspecialchars($p['code_parcours']) ?>"><?= htmlspecialchars($p['code_parcours']) ?></option>
                    <?php endforeach; ?>
                </select>

                <select id="filterNiveau" style="font-size: 11px;" onchange="filterTable()">
                    <option value="">Tous les Niveaux (L1, L2, L3)</option>
                    <option value="L1">L1</option>
                    <option value="L2">L2</option>
                    <option value="L3">L3</option>
                </select>

                <!-- BOUTON AJOUTER MODIFIÉ -->
                <button onclick="openModalForAdd()" class="btn-ajouter">
                    ➕ 
                </button>

                 <!-- BOUTON IMPRIMER PDF -->
                <button onclick="window.print()" class="btn-exp btn-print">
                    Imprimer PDF
                </button>

                <button onclick="exportToExcel()" class="btn-exp btn-excel">
                    Exporter
                </button>

                               
            </div>
        </div>

        <?php if ($message): ?>
            <div style="padding: 10px; border-radius: 6px; font-size:11px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="table-container">
            <table id="studentsTable">
                <thead>
                    <tr>
                        <th>Photo</th>
                        <th>Matricule</th>
                        <th>Nom, Prénoms</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Date de Naissance</th>
                        <th style="text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($etudiants)): ?>
                        <tr><td colspan="7" style="text-align:center;">Aucun étudiant trouvé.</td></tr>
                    <?php else: ?>
                        <?php foreach ($etudiants as $e): ?>
                            <tr>
                                <td>
                                    <img src="../uploads/<?= htmlspecialchars($e['photo_url']) ?>" alt="Photo" class="student-avatar" onerror="this.src='../uploads/default.png';">
                                </td>
                                <td><strong><?= htmlspecialchars($e['matricule']) ?></strong></td>
                                <td><?= htmlspecialchars($e['nom']) ?> <?= htmlspecialchars($e['prenom']) ?></td>
                                <td><strong style="color: #191633;"><?= htmlspecialchars($e['code_parcours']) ?></strong></td>
                                <td>
                                    <span class="badge badge-<?= strtolower($e['niveau']) ?>"><?= htmlspecialchars($e['niveau']) ?></span>
                                </td>
                                <td><?= $e['date_naissance'] ? date('d/m/Y', strtotime($e['date_naissance'])) : '-' ?></td>
                                <td style="text-align: center;">
                                    <button class="btn-action btn-edit" onclick="openModalForEdit(<?= htmlspecialchars(json_encode($e)) ?>)">
                                        🖊 Edit
                                    </button>
                                    <a href="etudiants.php?delete=<?= $e['id_etudiant'] ?>" class="btn-action btn-delete" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet étudiant ?');">
                                        🗑️
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL OVERLAY (FORMULAIRE COMPLET MITOVY AMIN'NY DIGITALISATION) -->
    <div id="studentModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h3 id="modalTitle" style="color: #191633; margin-top: 0; font-size: 14px;">Ajouter un Étudiant</h3>
            
            <form action="etudiants.php" method="POST" enctype="multipart/form-data" class="form-material" style="font-size:12px;">
                <input type="hidden" name="save_etudiant_full" value="1">
                <input type="hidden" name="id_etudiant" id="m_id_etudiant" value="">
                <input type="hidden" name="existing_photo" id="m_existing_photo" value="default.png">

                <div class="form-grid">
                    <div class="form-group">
                        <label>N° Inscription / Matricule :</label>
                        <input type="text" name="num_inscription" id="m_num_inscription" required placeholder="3R3725" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Nom :</label>
                        <input type="text" name="nom" id="m_nom" required style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Prénom(s) :</label>
                        <input type="text" name="prenom" id="m_prenom" required style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Sexe :</label>
                        <select name="sexe" id="m_sexe" style="font-size:11px;">
                            <option value="Masculin">Masculin</option>
                            <option value="Féminin">Féminin</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Date de Naissance :</label>
                        <input type="date" name="date_naissance" id="m_date_naissance" required style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Nom du Parent / Tuteur :</label>
                        <input type="text" name="nom_parent" id="m_nom_parent" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>N° CIN :</label>
                        <input type="text" name="cin" id="m_cin" placeholder="12 chiffres" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Date Délivrance CIN :</label>
                        <input type="date" name="date_delivrance" id="m_date_delivrance" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Lieu Délivrance CIN :</label>
                        <input type="text" name="lieu_delivrance" id="m_lieu_delivrance" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Nationalité :</label>
                        <input type="text" name="nationalite" id="m_nationalite" value="Malagasy" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Série Bacc :</label>
                        <input type="text" name="serie_bacc" id="m_serie_bacc" placeholder="C, D, A2, OSE" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Année Bacc :</label>
                        <input type="number" name="date_bacc" id="m_date_bacc" placeholder="2024" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Adresse Exacte :</label>
                        <input type="text" name="adresse_exacte" id="m_adresse_exacte" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Numéro Téléphone :</label>
                        <input type="text" name="telephone" id="m_telephone" style="font-size:11px;" placeholder="034 XX XXX XX">
                    </div>
                    <div class="form-group">
                        <label>E-mail :</label>
                        <input type="email" name="email" id="m_email" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Parcours :</label>
                        <select name="id_parcours" id="m_id_parcours" required style="font-size:11px;">
                            <?php foreach ($parcoursList as $p): ?>
                                <option value="<?= $p['id_parcours'] ?>"><?= htmlspecialchars($p['code_parcours']) ?> - <?= htmlspecialchars($p['nom_parcours']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Niveau :</label>
                        <select name="niveau" id="m_niveau" required style="font-size:11px;">
                            <option value="L1">L1</option>
                            <option value="L2">L2</option>
                            <option value="L3">L3</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Frais Scolarité (Ar) :</label>
                        <input type="number" step="any" name="frais_scolarite" id="m_frais_scolarite" value="300000" style="font-size:11px;">
                    </div>
                    <div class="form-group">
                        <label>Année Académique :</label>
                        <input type="number" style="font-size:11px;" name="annee_academique" id="m_annee_academique" value="<?= date('Y') ?>">
                    </div>
                    <div class="form-group" style="grid-column: span 2;">
                        <label>Photo :</label>
                        <input type="file" style="font-size:11px;" name="photo" accept="image/*">
                    </div>
                </div>

                <button type="submit" style="background: #3e9fe4; color: white; border: none; padding: 12px; border-radius: 6px; font-weight: bold; cursor: pointer; width: 100%; margin-top: 15px; font-size: 0.95rem;">Enregistrer</button>
            </form>
        </div>
    </div>

    <script>
        function openModalForAdd() {
            document.getElementById('modalTitle').innerText = "Ajouter un Étudiant";
            document.getElementById('m_id_etudiant').value = "";
            document.getElementById('m_existing_photo').value = "default.png";
            
            document.querySelectorAll("#studentModal input:not([type=hidden]):not([type=submit]), #studentModal select").forEach(i => i.value = "");
            document.getElementById('m_nationalite').value = "Malagasy";
            document.getElementById('m_frais_scolarite').value = "300000";
            document.getElementById('m_annee_academique').value = "<?= date('Y') ?>";
            
            document.getElementById('studentModal').style.display = 'flex';
        }

        function openModalForEdit(data) {
            document.getElementById('modalTitle').innerText = "Modifier l'Étudiant";
            document.getElementById('m_id_etudiant').value = data.id_etudiant;
            document.getElementById('m_existing_photo').value = data.photo_url || 'default.png';
            document.getElementById('m_num_inscription').value = data.matricule || '';
            document.getElementById('m_nom').value = data.nom || '';
            document.getElementById('m_prenom').value = data.prenom || '';
            document.getElementById('m_date_naissance').value = data.date_naissance || '';
            document.getElementById('m_id_parcours').value = data.id_parcours;
            document.getElementById('m_niveau').value = data.niveau;
            
            document.getElementById('studentModal').style.display = 'flex';
        }

        function closeModal() { 
            document.getElementById('studentModal').style.display = 'none'; 
        }

        window.onclick = function(e) { 
            if (e.target == document.getElementById('studentModal')) closeModal(); 
        }

        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let filterP = document.getElementById('filterParcours').value.toLowerCase();
            let filterN = document.getElementById('filterNiveau').value.toLowerCase();
            
            let rows = document.querySelectorAll('#studentsTable tbody tr');

            rows.forEach(row => {
                let text = row.innerText.toLowerCase();
                let parcoursText = row.children[3] ? row.children[3].innerText.toLowerCase() : '';
                let niveauText = row.children[4] ? row.children[4].innerText.toLowerCase() : '';

                let matchesSearch = text.includes(search);
                let matchesParcours = filterP === '' || parcoursText.includes(filterP);
                let matchesNiveau = filterN === '' || niveauText.trim() === filterN;

                if (matchesSearch && matchesParcours && matchesNiveau) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        function exportToExcel() {
            let table = document.getElementById("studentsTable");
            let rows = table.querySelectorAll("tr");
            let csv = [];

            let pFilter = document.getElementById('filterParcours').value || 'TOUS';
            let nFilter = document.getElementById('filterNiveau').value || 'TOUS';
            let filename = `Etudiants_EMIT_${pFilter}_${nFilter}.csv`;

            for (let i = 0; i < rows.length; i++) {
                if (rows[i].style.display === 'none') continue;

                let row = [], cols = rows[i].querySelectorAll("td, th");

                for (let j = 0; j < cols.length; j++) {
                    if ((j === 0 || j === 6) && i !== 0) continue; 
                    if (j === 0 && i === 0) { row.push("Ligne"); continue; }
                    if (j === 6 && i === 0) continue;

                    let data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, "").replace(/;/g, ",");
                    row.push('"' + data.trim() + '"');
                }
                csv.push(row.join(";"));
            }

            let csvFile = new Blob(["\ufeff" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            let downloadLink = document.createElement("a");
            downloadLink.download = filename;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>
<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// 1. SUPPRESSION ETUDIANT
if (isset($_GET['delete'])) {
    $id_del = intval($_GET['delete']);
    try {
        $stmt_img = $pdo->prepare("SELECT photo_url, num_inscription FROM etudiants_digitalisation WHERE id_etudiant = ?");
        $stmt_img->execute([$id_del]);
        $student_info = $stmt_img->fetch();

        if ($student_info) {
            if ($student_info['photo_url'] !== 'default.png') {
                @unlink('../uploads/' . $student_info['photo_url']);
            }

            if (!empty($student_info['num_inscription'])) {
                $stmt_del_main = $pdo->prepare("DELETE FROM etudiants WHERE matricule = ?");
                $stmt_del_main->execute([$student_info['num_inscription']]);
            }
        }

        $stmt = $pdo->prepare("DELETE FROM etudiants_digitalisation WHERE id_etudiant = ?");
        $stmt->execute([$id_del]);

        header("Location: etudiants_digitalisation.php?msg=deleted");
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

// 2. ENREGISTREMENT / MODIFICATION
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

    // VERIFICATION UNICITE (CLE PRIMAIRE)
    $check_sql = "SELECT id_etudiant FROM etudiants_digitalisation WHERE (num_inscription = :num OR (cin != '' AND cin = :cin))";
    if (!empty($id_etudiant)) {
        $check_sql .= " AND id_etudiant != :id";
    }
    $stmt_check = $pdo->prepare($check_sql);
    $params_check = [':num' => $num_inscription, ':cin' => $cin];
    if (!empty($id_etudiant)) { $params_check[':id'] = $id_etudiant; }
    $stmt_check->execute($params_check);

    if ($stmt_check->rowCount() > 0) {
        $message = "Erreur: Ce numéro d'inscription ou ce numéro CIN existe déjà dans la base de données !";
        $messageType = "danger";
    } else {
        // Upload Photo
        $photo_name = $_POST['existing_photo'] ?? 'default.png';
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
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

            if (!empty($id_etudiant)) {
                $sql = "UPDATE etudiants_digitalisation SET 
                        num_inscription=:num_inscription, nom=:nom, prenom=:prenom, sexe=:sexe, 
                        date_naissance=:date_naissance, nom_parent=:nom_parent, cin=:cin, 
                        date_delivrance=:date_delivrance, lieu_delivrance=:lieu_delivrance, 
                        nationalite=:nationalite, serie_bacc=:serie_bacc, date_bacc=:date_bacc, 
                        adresse_exacte=:adresse_exacte, telephone=:telephone, email=:email, 
                        id_parcours=:id_parcours, niveau=:niveau, frais_scolarite=:frais_scolarite, 
                        annee_academique=:annee_academique, photo_url=:photo_url 
                        WHERE id_etudiant=:id_etudiant";
                $stmt = $pdo->prepare($sql);
                $params = [
                    ':num_inscription' => $num_inscription, ':nom' => $nom, ':prenom' => $prenom, ':sexe' => $sexe,
                    ':date_naissance' => $date_naissance, ':nom_parent' => $nom_parent, ':cin' => $cin,
                    ':date_delivrance' => $date_delivrance, ':lieu_delivrance' => $lieu_delivrance,
                    ':nationalite' => $nationalite, ':serie_bacc' => $serie_bacc, ':date_bacc' => $date_bacc,
                    ':adresse_exacte' => $adresse_exacte, ':telephone' => $telephone, ':email' => $email,
                    ':id_parcours' => $id_parcours, ':niveau' => $niveau, ':frais_scolarite' => $frais_scolarite,
                    ':annee_academique' => $annee_academique, ':photo_url' => $photo_name, ':id_etudiant' => $id_etudiant
                ];
                $stmt->execute($params);
            } else {
                $sql = "INSERT INTO etudiants_digitalisation 
                        (num_inscription, nom, prenom, sexe, date_naissance, nom_parent, cin, 
                         date_delivrance, lieu_delivrance, nationalite, serie_bacc, date_bacc, 
                         adresse_exacte, telephone, email, id_parcours, niveau, frais_scolarite, annee_academique, photo_url) 
                        VALUES 
                        (:num_inscription, :nom, :prenom, :sexe, :date_naissance, :nom_parent, :cin, 
                         :date_delivrance, :lieu_delivrance, :nationalite, :serie_bacc, :date_bacc, 
                         :adresse_exacte, :telephone, :email, :id_parcours, :niveau, :frais_scolarite, :annee_academique, :photo_url)";
                $stmt = $pdo->prepare($sql);
                $params = [
                    ':num_inscription' => $num_inscription, ':nom' => $nom, ':prenom' => $prenom, ':sexe' => $sexe,
                    ':date_naissance' => $date_naissance, ':nom_parent' => $nom_parent, ':cin' => $cin,
                    ':date_delivrance' => $date_delivrance, ':lieu_delivrance' => $lieu_delivrance,
                    ':nationalite' => $nationalite, ':serie_bacc' => $serie_bacc, ':date_bacc' => $date_bacc,
                    ':adresse_exacte' => $adresse_exacte, ':telephone' => $telephone, ':email' => $email,
                    ':id_parcours' => $id_parcours, ':niveau' => $niveau, ':frais_scolarite' => $frais_scolarite,
                    ':annee_academique' => $annee_academique, ':photo_url' => $photo_name
                ];
                $stmt->execute($params);
            }

            // Sync
            $sql_sync = "INSERT INTO etudiants (matricule, nom, prenom, date_naissance, id_parcours, niveau, photo_url)
                         VALUES (:matricule, :nom, :prenom, :date_naissance, :id_parcours, :niveau, :photo_url)
                         ON DUPLICATE KEY UPDATE 
                         nom = VALUES(nom), prenom = VALUES(prenom), date_naissance = VALUES(date_naissance),
                         id_parcours = VALUES(id_parcours), niveau = VALUES(niveau), photo_url = VALUES(photo_url)";

            $stmt_sync = $pdo->prepare($sql_sync);
            $stmt_sync->execute([
                ':matricule'      => $num_inscription,
                ':nom'            => $nom,
                ':prenom'         => $prenom,
                ':date_naissance' => $date_naissance,
                ':id_parcours'     => $id_parcours,
                ':niveau'          => $niveau,
                ':photo_url'      => $photo_name
            ]);

            $pdo->commit();
            $message = "Élève enregistré et synchronisé avec succès !";
            $messageType = "success";

        } catch (PDOException $e) {
            $pdo->rollBack();
            $message = "Erreur SQL: " . $e->getMessage();
            $messageType = "danger";
        }
    }
}

// 3. FILTRES ET RECUPERATION
$where_clauses = [];
$params_query = [];

if (!empty($_GET['filter_annee'])) {
    $where_clauses[] = "e.annee_academique = :annee";
    $params_query[':annee'] = $_GET['filter_annee'];
}
if (!empty($_GET['filter_parcours'])) {
    $where_clauses[] = "e.id_parcours = :parcours";
    $params_query[':parcours'] = $_GET['filter_parcours'];
}
if (!empty($_GET['filter_niveau'])) {
    $where_clauses[] = "e.niveau = :niveau";
    $params_query[':niveau'] = $_GET['filter_niveau'];
}

$sql_where = !empty($where_clauses) ? " WHERE " . implode(" AND ", $where_clauses) : "";

$query = "SELECT e.*, p.code_parcours, p.nom_parcours 
          FROM etudiants_digitalisation e 
          LEFT JOIN parcours p ON e.id_parcours = p.id_parcours 
          $sql_where
          ORDER BY e.id_etudiant DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params_query);
$etudiants = $stmt->fetchAll();

$parcoursList = $pdo->query("SELECT * FROM parcours ORDER BY code_parcours ASC")->fetchAll();
$anneesList = $pdo->query("SELECT DISTINCT annee_academique FROM etudiants_digitalisation ORDER BY annee_academique DESC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Digitalisation Profil Étudiants - EMIT</title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">

    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

    <style>
        body { margin: 0; padding: 20px; background: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: #333; }
        .container { max-width: 100%; margin: 0 auto; }
        
        .header-actions { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .btn-add { background: #3e9fe4; color: white; border: none; padding: 10px 18px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.9rem; }
        .btn-add:hover { background: #1d7dc2; }

        .filter-card { background: #fff; padding: 15px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); margin-bottom: 15px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; }
        .filter-group { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .filter-group select, .filter-group input { padding: 8px; border: 1px solid #ccc; border-radius: 5px; font-size: 0.85rem; }
        
        .btn-exp { padding: 8px 14px; border-radius: 5px; border: none; font-weight: bold; cursor: pointer; color: white; font-size: 0.85rem; display: inline-flex; align-items: center; gap: 5px; }
        .btn-excel { background: #3e9fe4; }
        .btn-excel:hover { background: #1d7dc2; }
        .btn-print { background: #3e9fe4; }
        .btn-print:hover { background: #1d7dc2; }

        .table-card { background: #fff; padding: 20px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); }
        .table-responsive { overflow-x: auto; max-width: 100%; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; text-align: left; }
        table th { background: #191633; color: white; padding: 10px 8px; font-weight: 600; white-space: nowrap; }
        table td { padding: 8px; border-bottom: 1px solid #eee; white-space: nowrap; }
        table tbody tr:hover { background-color: #f8f9fa; }
        
        .student-avatar { width: 35px; height: 35px; border-radius: 50%; object-fit: cover; }
        
        .btn-act { padding: 5px 9px; border-radius: 4px; text-decoration: none; color: white; font-weight: bold; font-size: 11px; border: none; cursor: pointer; display: inline-block; margin-right: 2px; }
        .btn-preview { background: #17a2b8; }
        .btn-preview:hover { background: #138496; }
        .btn-edit { background: #3e9fe4; }
        .btn-del { background: #dc3545; }

        .modal-overlay { position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(25, 22, 51, 0.6); display:none; justify-content:center; align-items:center; z-index:1000; }
        .modal-content { background:#fff; padding:25px; border-radius:12px; width:95%; max-width:950px; max-height:90vh; overflow-y:auto; position:relative; box-shadow: 0 5px 20px rgba(0,0,0,0.3); }
        .close-btn { position:absolute; top:15px; right:20px; font-size:1.8rem; cursor:pointer; color:#888; font-weight:bold; }

        .form-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { font-weight: bold; font-size: 0.78rem; margin-bottom: 4px; color: #191633; }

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

        .form-material input[type="text"]:hover,
        .form-material input[type="number"]:hover,
        .form-material input[type="date"]:hover,
        .form-material input[type="email"]:hover,
        .form-material select:hover {
            border-color: #3e9fe4;
            box-shadow: 0 2px 6px rgba(62, 159, 228, 0.2);
        }

        .form-material input[type="text"]:focus,
        .form-material input[type="number"]:focus,
        .form-material input[type="date"]:focus,
        .form-material input[type="email"]:focus,
        .form-material select:focus {
            border-color: #3e9fe4;
            box-shadow: 0 0 0 1px #3e9fe4;
        }

        .btn-submit { background: #3e9fe4; color: white; border: none; padding: 12px; border-radius: 6px; font-weight: bold; cursor: pointer; width: 100%; margin-top: 15px; font-size: 0.95rem; }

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
    </style>
</head>
<body>

<div class="container">
    <div class="header-actions">
        <div>
            <a href="../index.php" style="color:#3e9fe4; font-weight:bold; text-decoration:none; font-size: 0.9rem;">← Tableau de Bord</a>
            <h4 style="color: #191633; margin: 5px 0 0 0;">Digitalisation Profil Étudiants</h4>
        </div>

        <div class="filter-card">
            <form method="GET" action="etudiants_digitalisation.php" class="filter-group">
                <input type="text" class="filtre" id="searchInput" onkeyup="searchTable()" style="font-size:12px; width: 200px;" placeholder="Rechercher nom, matricule...">
                
                <select name="filter_annee" class="filtre" onchange="this.form.submit()" style="font-size:12px;">
                    <option value="">Toutes les années</option>
                    <?php foreach ($anneesList as $a): ?>
                        <option value="<?= $a['annee_academique'] ?>" <?= (isset($_GET['filter_annee']) && $_GET['filter_annee'] == $a['annee_academique']) ? 'selected' : '' ?>>
                            Année <?= $a['annee_academique'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="filter_parcours" class="filtre" onchange="this.form.submit()" style="font-size:12px;">
                    <option value="">Tous les parcours</option>
                    <?php foreach ($parcoursList as $p): ?>
                        <option value="<?= $p['id_parcours'] ?>" <?= (isset($_GET['filter_parcours']) && $_GET['filter_parcours'] == $p['id_parcours']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['code_parcours']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="filter_niveau" class="filtre" onchange="this.form.submit()" style="font-size:11px;">
                    <option value="">Tous les niveaux</option>
                    <option value="L1" <?= (isset($_GET['filter_niveau']) && $_GET['filter_niveau'] == 'L1') ? 'selected' : '' ?>>L1</option>
                    <option value="L2" <?= (isset($_GET['filter_niveau']) && $_GET['filter_niveau'] == 'L2') ? 'selected' : '' ?>>L2</option>
                    <option value="L3" <?= (isset($_GET['filter_niveau']) && $_GET['filter_niveau'] == 'L3') ? 'selected' : '' ?>>L3</option>
                </select>
            </form>

            <div class="filter-group" style="font-size:12px;">
                <button onclick="openModalAdd()" class="btn-add" style="font-size:10px;">➕ Ajouter</button>
                <button onclick="exportExcel()" class="btn-exp btn-excel" style="font-size:10px;">Exporter</button>
                <button onclick="window.print()" class="btn-exp btn-print" style="font-size:10px;">Imprimer PDF</button>
            </div>
        </div>
    </div>

    <?php if ($message): ?>
        <div style="padding:10px; border-radius:6px; margin-bottom:15px; font-size:10px; background:<?= $messageType==='success'?'#d4edda':'#f8d7da' ?>; color:<?= $messageType==='success'?'#155724':'#721c24' ?>;">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="table-card">
        <div class="table-responsive">
            <table id="digitalTable">
                <thead>
                    <tr>
                        <th>Photo</th>
                        <th>N° Inscription</th>
                        <th>Nom</th>
                        <th>Prénom(s)</th>
                        <th>Sexe</th>
                        <th>Date de Naissance</th>
                        <th>Parent / Tuteur</th>
                        <th>N° CIN</th>
                        <th>Date Délivrance</th>
                        <th>Lieu Délivrance</th>
                        <th>Nationalité</th>
                        <th>Série Bacc</th>
                        <th>Année Bacc</th>
                        <th>Adresse</th>
                        <th>Téléphone</th>
                        <th>Email</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Frais Scolarité</th> <!-- COLONNE VAOVAO -->
                        <th style="text-align:center; min-width: 150px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($etudiants)): ?>
                        <tr><td colspan="20" style="text-align:center; padding:20px;">Aucun étudiant trouvé.</td></tr>
                    <?php else: ?>
                        <?php foreach ($etudiants as $row): ?>
                            <tr>
                                <td><img src="../uploads/<?= htmlspecialchars($row['photo_url'] ?? 'default.png') ?>" class="student-avatar" onerror="this.src='../uploads/default.png';"></td>
                                <td><strong><?= htmlspecialchars($row['num_inscription']) ?></strong></td>
                                <td><?= htmlspecialchars($row['nom']) ?></td>
                                <td><?= htmlspecialchars($row['prenom']) ?></td>
                                <td><?= htmlspecialchars($row['sexe']) ?></td>
                                <td><?= $row['date_naissance'] ? date('d/m/Y', strtotime($row['date_naissance'])) : '-' ?></td>
                                <td><?= htmlspecialchars($row['nom_parent'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['cin'] ?? '-') ?></td>
                                <td><?= $row['date_delivrance'] ? date('d/m/Y', strtotime($row['date_delivrance'])) : '-' ?></td>
                                <td><?= htmlspecialchars($row['lieu_delivrance'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['nationalite'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['serie_bacc'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['date_bacc'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['adresse_exacte'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['telephone'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['email'] ?? '-') ?></td>
                                <td><strong><?= htmlspecialchars($row['code_parcours'] ?? '-') ?></strong></td>
                                <td><span style="background:#e0f2fe; color:#0369a1; padding:2px 6px; border-radius:10px; font-weight:bold;"><?= htmlspecialchars($row['niveau']) ?></span></td>
                                <td><strong><?= number_format($row['frais_scolarite'] ?? 300000, 0, ',', ' ') ?> Ar</strong></td> <!-- DISPLAY FRAIS SCOLARITE -->
                                
                                <td style="text-align:center;">
                                    <a href="fiche_etudiant.php?id=<?= $row['id_etudiant'] ?>" target="_blank" class="btn-act btn-preview">Aperçu</a>
                                    <button type="button" class="btn-act btn-edit" onclick='openModalEdit(<?= json_encode($row) ?>)'>🖊️ Edit</button>
                                    <a href="etudiants_digitalisation.php?delete=<?= $row['id_etudiant'] ?>" class="btn-act btn-del" onclick="return confirm('Êtes-vous sûr de vouloir supprimer cet étudiant ?')">🗑️</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL FORMULARIO -->
<div id="studentModal" class="modal-overlay">
    <div class="modal-content">
        <span class="close-btn" onclick="closeModal()">&times;</span>
        <h3 id="modalTitle" style="color:#191633; font-size: 14px; margin-top:0;">Ajouter un Nouveau Étudiant</h3>
        
        <form action="etudiants_digitalisation.php" method="POST" enctype="multipart/form-data" class="form-material" style="font-size:12px;">
            <input type="hidden" name="save_etudiant_full" value="1">
            <input type="hidden" name="id_etudiant" id="m_id_etudiant">
            <input type="hidden" name="existing_photo" id="m_existing_photo">

            <div class="form-grid">
                <div class="form-group">
                    <label>N° Inscription :</label>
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
                    <input type="text" name="serie_bacc" id="m_serie_bacc" placeholder=" C, D, A2, OSE" style="font-size:11px;">
                </div>
                <div class="form-group">
                    <label>Année Bacc :</label>
                    <input type="number" name="date_bacc" id="m_date_bacc" placeholder=" 2024" style="font-size:11px;">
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
                    <label>Frais Scolarité (Ar) :</label> <!-- INPUT VAOVAO AO AMIN'NY FORM -->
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

            <button type="submit" class="btn-submit">Enregistrer</button>
        </form>
    </div>
</div>

<script>
    function openModalAdd() {
        document.getElementById('modalTitle').innerText = "Ajouter un Nouveau Étudiant";
        document.getElementById('m_id_etudiant').value = "";
        document.getElementById('m_existing_photo').value = "default.png";
        
        document.querySelectorAll("#studentModal input:not([type=hidden]):not([type=submit]), #studentModal select").forEach(i => i.value = "");
        document.getElementById('m_nationalite').value = "Malagasy";
        document.getElementById('m_frais_scolarite').value = "300000";
        document.getElementById('m_annee_academique').value = "<?= date('Y') ?>";
        
        document.getElementById('studentModal').style.display = 'flex';
    }

    function openModalEdit(data) {
        document.getElementById('modalTitle').innerText = "Modifier l'Étudiant";
        document.getElementById('m_id_etudiant').value = data.id_etudiant;
        document.getElementById('m_existing_photo').value = data.photo_url || 'default.png';
        document.getElementById('m_num_inscription').value = data.num_inscription || '';
        document.getElementById('m_nom').value = data.nom || '';
        document.getElementById('m_prenom').value = data.prenom || '';
        document.getElementById('m_sexe').value = data.sexe || 'Masculin';
        document.getElementById('m_date_naissance').value = data.date_naissance || '';
        document.getElementById('m_nom_parent').value = data.nom_parent || '';
        document.getElementById('m_cin').value = data.cin || '';
        document.getElementById('m_date_delivrance').value = data.date_delivrance || '';
        document.getElementById('m_lieu_delivrance').value = data.lieu_delivrance || '';
        document.getElementById('m_nationalite').value = data.nationalite || 'Malagasy';
        document.getElementById('m_serie_bacc').value = data.serie_bacc || '';
        document.getElementById('m_date_bacc').value = data.date_bacc || '';
        document.getElementById('m_adresse_exacte').value = data.adresse_exacte || '';
        document.getElementById('m_telephone').value = data.telephone || '';
        document.getElementById('m_email').value = data.email || '';
        document.getElementById('m_id_parcours').value = data.id_parcours;
        document.getElementById('m_niveau').value = data.niveau;
        document.getElementById('m_frais_scolarite').value = data.frais_scolarite || 300000;
        document.getElementById('m_annee_academique').value = data.annee_academique || <?= date('Y') ?>;
        
        document.getElementById('studentModal').style.display = 'flex';
    }

    function closeModal() {
        document.getElementById('studentModal').style.display = 'none';
    }

    window.onclick = function(e) {
        if (e.target == document.getElementById('studentModal')) {
            closeModal();
        }
    }

    function searchTable() {
        let input = document.getElementById("searchInput").value.toLowerCase();
        let rows = document.querySelectorAll("#digitalTable tbody tr");
        rows.forEach(row => {
            let text = row.innerText.toLowerCase();
            row.style.display = text.includes(input) ? "" : "none";
        });
    }

    function exportExcel() {
        let table = document.getElementById("digitalTable");
        let wb = XLSX.utils.table_to_book(table, { sheet: "Etudiants" });
        XLSX.writeFile(wb, "Liste_Etudiants_Digitalises.xlsx");
    }
</script>
</body>
</html>
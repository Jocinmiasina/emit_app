<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// Filtres
$selected_mois = $_GET['mois'] ?? date('n'); // Nom de mois na numéro (1 à 12)
$mois_liste = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"];

// Convertir le nom du mois en numéro si besoin
if (is_numeric($selected_mois)) {
    $mois_num = intval($selected_mois);
    $selected_mois_nom = $mois_liste[$mois_num - 1] ?? $mois_liste[date('n') - 1];
} else {
    $selected_mois_nom = $selected_mois;
    $mois_num = array_search($selected_mois, $mois_liste) + 1;
}

$selected_annee = intval($_GET['annee'] ?? date('Y'));
$selected_parcours = intval($_GET['parcours'] ?? 0);
$selected_niveau = $_GET['niveau'] ?? 'Tous';
$selected_statut = $_GET['statut'] ?? 'Tous';


// =========================================================================
// AUTO-GENERATION : Raha miditra amin'ny volana vaovao dia duplicate-na
// ny matière fototra miaraka amin'ny statut 'Non fait' ho an'io volana io
// =========================================================================
if ($mois_num > 0 && $selected_annee > 0) {
    // Jereo raha efa misy matière amin'io volana sy taona io
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM matieres WHERE MONTH(date_matiere) = :m AND YEAR(date_matiere) = :a");
    $checkStmt->execute([':m' => $mois_num, ':a' => $selected_annee]);
    $count = $checkStmt->fetchColumn();

    // Raha mbola TSIRAIRAY TSY MISY amin'io volana io dia kopiahy ny matière nampidirina tamin'ny volana teo aloha
    if ($count == 0) {
        // Alaina ny matière rehetra tamin'ny volana teo aloha (na ny matiere rehetra uniques)
        $baseMatieres = $pdo->query("SELECT DISTINCT code_matiere, nom_matiere, id_parcours, niveau FROM matieres WHERE code_matiere IS NOT NULL AND code_matiere != ''")->fetchAll();
        
        if (!empty($baseMatieres)) {
            $insertStmt = $pdo->prepare("INSERT INTO matieres (code_matiere, nom_matiere, id_parcours, niveau, date_matiere, examen_statut) 
                                         VALUES (:code, :nom, :parcours, :niveau, :date_m, 'Non fait')");
            
            // Mamorona date amin'ny andro voalohan'io volana io (ex: 2026-08-01)
            $firstDayOfMonth = sprintf('%04d-%02d-01', $selected_annee, $mois_num);

            foreach ($baseMatieres as $bm) {
                $insertStmt->execute([
                    ':code' => $bm['code_matiere'],
                    ':nom' => $bm['nom_matiere'],
                    ':parcours' => $bm['id_parcours'],
                    ':niveau' => $bm['niveau'],
                    ':date_m' => $firstDayOfMonth
                ]);
            }
        }
    }
}


// 1. AJOUT OU MODIFICATION D'UNE MATIÈRE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_matiere'])) {
    $id_matiere = intval($_POST['id_matiere'] ?? 0);
    $code_matiere = trim($_POST['code_matiere']);
    $nom_matiere = trim($_POST['nom_matiere']);
    $id_parcours = intval($_POST['id_parcours']);
    $niveau = trim($_POST['niveau']);
    $date_matiere = !empty($_POST['date_matiere']) ? $_POST['date_matiere'] : date('Y-m-d');
    $examen_statut = trim($_POST['examen_statut'] ?? 'Non fait');

    if (!empty($nom_matiere) && $id_parcours > 0) {
        try {
            if ($id_matiere > 0) {
                // Modification
                $stmt = $pdo->prepare("UPDATE matieres SET code_matiere = :code, nom_matiere = :nom, id_parcours = :parcours, niveau = :niveau, date_matiere = :date_m, examen_statut = :examen_statut WHERE id_matiere = :id");
                $stmt->execute([
                    ':code' => $code_matiere,
                    ':nom' => $nom_matiere,
                    ':parcours' => $id_parcours,
                    ':niveau' => $niveau,
                    ':date_m' => $date_matiere,
                    ':examen_statut' => $examen_statut,
                    ':id' => $id_matiere
                ]);
                $message = "Matière modifiée avec succès !";
            } else {
                // Ajout
                $stmt = $pdo->prepare("INSERT INTO matieres (code_matiere, nom_matiere, id_parcours, niveau, date_matiere, examen_statut) VALUES (:code, :nom, :parcours, :niveau, :date_m, :examen_statut)");
                $stmt->execute([
                    ':code' => $code_matiere,
                    ':nom' => $nom_matiere,
                    ':parcours' => $id_parcours,
                    ':niveau' => $niveau,
                    ':date_m' => $date_matiere,
                    ':examen_statut' => $examen_statut
                ]);
                $message = "Matière ajoutée avec succès !";
            }
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Erreur : " . $e->getMessage();
            $messageType = "danger";
        }
    } else {
        $message = "Veuillez remplir tous les champs obligatoires.";
        $messageType = "danger";
    }
}

// 2. SUPPRESSION D'UNE MATIÈRE
if (isset($_GET['delete'])) {
    $id_del = intval($_GET['delete']);
    try {
        $stmt = $pdo->prepare("DELETE FROM matieres WHERE id_matiere = ?");
        $stmt->execute([$id_del]);
        header("Location: matieres.php?msg=deleted");
        exit();
    } catch (PDOException $e) {
        $message = "Impossible de supprimer cette matière.";
        $messageType = "danger";
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "Matière supprimée avec succès !";
    $messageType = "success";
}

// Récupération des parcours
$parcours_list = $pdo->query("SELECT * FROM parcours ORDER BY code_parcours ASC")->fetchAll();

// 3. REQUETE AVEC FILTRES
$sql = "SELECT m.*, p.nom_parcours, p.code_parcours 
        FROM matieres m 
        JOIN parcours p ON m.id_parcours = p.id_parcours 
        WHERE 1=1";

$params = [];

if ($selected_annee > 0) {
    $sql .= " AND YEAR(COALESCE(m.date_matiere, CURRENT_DATE)) = :annee";
    $params[':annee'] = $selected_annee;
}

if ($mois_num > 0) {
    $sql .= " AND MONTH(COALESCE(m.date_matiere, CURRENT_DATE)) = :mois";
    $params[':mois'] = $mois_num;
}

if ($selected_parcours > 0) {
    $sql .= " AND m.id_parcours = :parcours";
    $params[':parcours'] = $selected_parcours;
}

if ($selected_niveau !== 'Tous') {
    $sql .= " AND m.niveau = :niveau";
    $params[':niveau'] = $selected_niveau;
}

if ($selected_statut !== 'Tous') {
    $sql .= " AND m.examen_statut = :statut";
    $params[':statut'] = $selected_statut;
}

$sql .= " ORDER BY p.code_parcours ASC, m.niveau ASC, m.nom_matiere ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$matieres = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Matières - EMIT</title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { height: 100vh; overflow: hidden; display: flex; flex-direction: column; margin: 0; background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .main-wrapper { max-width: 1500px; width: 100%; margin: 0 auto; padding: 15px 20px; display: flex; flex-direction: column; height: 100vh; box-sizing: border-box; }
        .sticky-header-container { flex-shrink: 0; background: #f4f6f9; padding-bottom: 10px; }
        .sticky-header-container a { color: #3e9fe4; padding: 6px; border-radius: 10px; text-decoration: none; font-weight: bold; }
        
        .filter-card { background: #ffffff; padding: 10px 15px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .filter-card select, .filter-card input { padding: 8px 10px; border: 1px solid #ccc; border-radius: 6px; font-size: 0.85rem; outline: none; }
        .search-box { flex: 1; min-width: 220px; }
        .btn-add { background: #3e9fe4; color: white; border: none; padding: 8px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.85rem; }
        .btn-export { background: #3e9fe4; color: white; border: none; padding: 8px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.85rem; }
        
        .table-container { background: #ffffff; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); flex: 1; overflow-y: auto; overflow-x: auto; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; text-align: left; white-space: nowrap; }
        thead th { position: sticky; top: 0; background: #191633; font-size: 12px; color: #ffffff; padding: 12px 15px; z-index: 10; }
        tbody { font-size: 12px; }
        td { padding: 10px 12px; border-bottom: 1px solid #eee; }
        tr:hover { background: #eaf5fd; }
        
        .btn-edit { background: #3e9fe4; color: white; border: none; padding: 5px 10px; border-radius: 4px; cursor: pointer; }
        .btn-delete { background: #dc3545; color: white; border: none; padding: 5px 10px; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 0.85rem; }
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(25, 22, 51, 0.6); display: none; justify-content: center; align-items: center; z-index: 1000; }
        .modal-content { background: #ffffff; padding: 25px; border-radius: 12px; width: 90%; max-width: 450px; position: relative; }
        .close-btn { position: absolute; top: 15px; right: 20px; font-size: 1.5rem; cursor: pointer; color: #888; }
        .form-material input, .form-material select { width: 100%; padding: 8px 12px; border: 1.5px solid #ccc; border-radius: 6px; box-sizing: border-box; outline: none; background-color: #fff; margin-top: 4px; }
        
        .badge-fait { background: #d4edda; color: #155724; padding: 4px 8px; border-radius: 12px; font-weight: bold; }
        .badge-nonfait { background: #f8d7da; color: #721c24; padding: 4px 8px; border-radius: 12px; font-weight: bold; }
    </style>
</head>
<body>

    <div class="main-wrapper">
        <div class="sticky-header-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                <div>
                    <a href="../index.php">⬅ Tableau de Bord</a>
                    <h3 style="color: #191633; margin-top: 5px; margin-bottom: 0;">Gestion des Matières</h3>
                </div>
                
            </div>

            <?php if ($message): ?>
                <div style="padding: 10px; border-radius: 6px; font-size: 11px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="filter-card">
                <div style="display: flex; flex-direction: column; align-items: center;">
                    <div style="display: flex; gap: 4px;">
                        <select id="filter_mois" style="font-size:11px;" onchange="applyFilters()">
                            <?php foreach ($mois_liste as $index => $m): ?>
                                <option value="<?= $m ?>" <?= $selected_mois_nom === $m ? 'selected' : '' ?>><?= $m ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" id="filter_annee" value="<?= $selected_annee ?>" style="width: 70px; font-size:11px;" onchange="applyFilters()">
                    </div>
                </div>

                <input type="text" style="font-size:11px;" id="searchInput" onkeyup="filterTable()" placeholder="Rechercher par Code, Matière..." class="search-box">

                <select id="filter_parcours" onchange="applyFilters()">
                    <option value="0">Tous les parcours</option>
                    <?php foreach ($parcours_list as $p): ?>
                        <option style="font-size:11px;" value="<?= $p['id_parcours'] ?>" <?= $selected_parcours == $p['id_parcours'] ? 'selected' : '' ?>><?= htmlspecialchars($p['code_parcours']) ?></option>
                    <?php endforeach; ?>
                </select>

                <select id="filter_niveau" onchange="applyFilters()" style="font-size:11px;">
                    <option value="Tous">Tous les niveaux</option>
                    <option value="L1" <?= $selected_niveau === 'L1' ? 'selected' : '' ?>>L1</option>
                    <option value="L2" <?= $selected_niveau === 'L2' ? 'selected' : '' ?>>L2</option>
                    <option value="L3" <?= $selected_niveau === 'L3' ? 'selected' : '' ?>>L3</option>
                    <option value="M1" <?= $selected_niveau === 'M1' ? 'selected' : '' ?>>M1</option>
                    <option value="M2" <?= $selected_niveau === 'M2' ? 'selected' : '' ?>>M2</option>
                </select>

                <select id="filter_statut" onchange="applyFilters()">
                    <option value="Tous">Tous les statuts</option>
                    <option style="font-size:11px;" value="Fait" <?= $selected_statut === 'Fait' ? 'selected' : '' ?>>Fait</option>
                    <option style="font-size:11px;" value="Non fait" <?= $selected_statut === 'Non fait' ? 'selected' : '' ?>>Non fait</option>
                </select>
                <button class="btn-add" style="font-size:12px;" onclick="openModalAdd()">➕ Matière</button>
                <button class="btn-export" style="font-size:12px;">Exporter</button>
            </div>
        </div>

        <div class="table-container">
            <table id="matieresTable">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Nom de la Matière</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Examen</th>
                        <th>Date</th>
                        <th style="text-align: center;">Action</th>
                    </tr>
                </thead>
                <tbody style="font-size: 12px;">
                    <?php if (empty($matieres)): ?>
                        <tr><td colspan="7" style="text-align:center; font-size:11px;">Aucune matière enregistrée pour ce mois.</td></tr>
                    <?php else: ?>
                        <?php foreach ($matieres as $row): ?>
                            <?php $date_aff = !empty($row['date_matiere']) ? date('d/m/Y', strtotime($row['date_matiere'])) : '-'; ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['code_matiere'] ?: '-') ?></strong></td>
                                <td><?= htmlspecialchars($row['nom_matiere']) ?></td>
                                <td><span style="background:#e9ecef; padding:4px 8px; border-radius:4px; font-weight:bold;"><?= htmlspecialchars($row['code_parcours']) ?></span></td>
                                <td><?= htmlspecialchars($row['niveau']) ?></td>
                                <td>
                                    <?php if (($row['examen_statut'] ?? 'Non fait') === 'Fait'): ?>
                                        <span class="badge-fait">✔ Fait</span>
                                    <?php else: ?>
                                        <span class="badge-nonfait">⚠ Non fait</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= $date_aff ?></strong></td>
                                <td style="text-align: center; font-size: 11px;">
                                    <button class="btn-edit" style="font-size: 10px;" onclick='openModalEdit(<?= json_encode($row) ?>)'>Modifier</button>
                                    <a href="matieres.php?delete=<?= $row['id_matiere'] ?>" class="btn-delete" style="font-size: 10px;" onclick="return confirm('Voulez-vous vraiment supprimer ?')">Supprimer</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL AJOUT / MODIFICATION -->
    <div id="matiereModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h3 id="modalTitle" style="color: #191633; font-size: 12px; margin-bottom: 15px;">Nouvelle Matière</h3>
            
            <form action="" method="POST" class="form-material" style="font-size: 11px;">
                <input type="hidden" name="save_matiere" value="1">
                <input type="hidden" name="id_matiere" id="modal_id_matiere" value="0" style="font-size: 11px;">

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Code Matière :</label>
                    <input type="text" name="code_matiere" id="modal_code" placeholder="FDA" style="font-size: 11px;">
                </div>

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Nom de la Matière :</label>
                    <input type="text" name="nom_matiere" id="modal_nom" required placeholder="Français De Affaires" style="font-size: 11px;">
                </div>

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Parcours :</label>
                    <select name="id_parcours" id="modal_parcours" required style="font-size: 11px;">
                        <?php foreach ($parcours_list as $p): ?>
                            <option value="<?= $p['id_parcours'] ?>"><?= htmlspecialchars($p['code_parcours']) ?> - <?= htmlspecialchars($p['nom_parcours']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Niveau :</label>
                    <select name="niveau" id="modal_niveau" required style="font-size: 11px;">
                        <option value="L1">L1</option>
                        <option value="L2">L2</option>
                        <option value="L3">L3</option>
                        <option value="M1">M1</option>
                        <option value="M2">M2</option>
                    </select>
                </div>

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Date :</label>
                    <input type="date" name="date_matiere" style="font-size: 11px;" id="modal_date" value="<?= date('Y-m-d') ?>">
                </div>

                <div style="margin-bottom: 18px;">
                    <label style="font-weight:600;">Examen :</label>
                    <select name="examen_statut" id="modal_examen_statut" style="font-size: 11px;">
                        <option value="Non fait">Non fait</option>
                        <option value="Fait">Fait</option>
                    </select>
                </div>

                <button type="submit" style="background: #3e9fe4; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold;">
                    Enregistrer
                </button>
            </form>
        </div>
    </div>

    <script>
        function applyFilters() {
            let m = document.getElementById('filter_mois').value;
            let a = document.getElementById('filter_annee').value;
            let p = document.getElementById('filter_parcours').value;
            let n = document.getElementById('filter_niveau').value;
            let s = document.getElementById('filter_statut').value;

            window.location.href = `matieres.php?mois=${encodeURIComponent(m)}&annee=${a}&parcours=${p}&niveau=${encodeURIComponent(n)}&statut=${encodeURIComponent(s)}`;
        }

        function openModalAdd() {
            document.getElementById('modalTitle').innerText = "Nouvelle Matière";
            document.getElementById('modal_id_matiere').value = 0;
            document.getElementById('modal_code').value = '';
            document.getElementById('modal_nom').value = '';
            document.getElementById('modal_date').value = new Date().toISOString().split('T')[0];
            document.getElementById('modal_examen_statut').value = 'Non fait';
            document.getElementById('matiereModal').style.display = 'flex';
        }

        function openModalEdit(data) {
            document.getElementById('modalTitle').innerText = "Modifier la Matière";
            document.getElementById('modal_id_matiere').value = data.id_matiere;
            document.getElementById('modal_code').value = data.code_matiere || '';
            document.getElementById('modal_nom').value = data.nom_matiere;
            document.getElementById('modal_parcours').value = data.id_parcours;
            document.getElementById('modal_niveau').value = data.niveau;
            document.getElementById('modal_date').value = data.date_matiere || new Date().toISOString().split('T')[0];
            document.getElementById('modal_examen_statut').value = data.examen_statut || 'Non fait';
            document.getElementById('matiereModal').style.display = 'flex';
        }

        function closeModal() { document.getElementById('matiereModal').style.display = 'none'; }
        window.onclick = function(e) { if (e.target == document.getElementById('matiereModal')) closeModal(); }

        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let rows = document.querySelectorAll('#matieresTable tbody tr');

            rows.forEach(row => {
                if (row.children.length < 7) return;
                let text = row.innerText.toLowerCase();
                row.style.display = text.includes(search) ? '' : 'none';
            });
        }
    </script>
</body>
</html>
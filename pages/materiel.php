<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// Gestion des filtres Mois et Année (Par défaut "Tous")
$selected_annee = $_GET['annee'] ?? 'Tous';
$selected_mois = $_GET['mois'] ?? 'Tous';

// 1. AJOUT OU MODIFICATION D'UN MATÉRIEL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_materiel'])) {
    $id_materiel = intval($_POST['id_materiel'] ?? 0);
    $code_materiel = trim($_POST['code_materiel'] ?? '');
    $designation = trim($_POST['designation'] ?? '');
    $quantite = intval($_POST['quantite'] ?? 1);
    
    // Management an'ny Catégorie raha "Autre" no voafidy
    $categorie_select = trim($_POST['categorie'] ?? '');
    $categorie_autre = trim($_POST['categorie_autre'] ?? '');
    $categorie = ($categorie_select === 'Autre' && !empty($categorie_autre)) ? $categorie_autre : $categorie_select;

    $etat = trim($_POST['etat'] ?? 'Bon');
    $emplacement_bureau = trim($_POST['emplacement_bureau'] ?? '');
    $emprunteur_nom = trim($_POST['emprunteur_nom'] ?? '');
    $emprunteur_contact = trim($_POST['emprunteur_contact'] ?? '');
    $date_acquisition = !empty($_POST['date_acquisition']) ? $_POST['date_acquisition'] : NULL;

    if (!empty($designation) && !empty($emplacement_bureau)) {
        try {
            if ($id_materiel > 0) {
                // Modification
                $stmt = $pdo->prepare("UPDATE materiel SET code_materiel = :code, designation = :des, quantite = :qte, categorie = :cat, etat = :etat, emplacement_bureau = :emp, emprunteur_nom = :nom, emprunteur_contact = :contact, date_acquisition = :dt WHERE id_materiel = :id");
                $stmt->execute([
                    ':code' => $code_materiel,
                    ':des' => $designation,
                    ':qte' => $quantite,
                    ':cat' => $categorie,
                    ':etat' => $etat,
                    ':emp' => $emplacement_bureau,
                    ':nom' => $emprunteur_nom,
                    ':contact' => $emprunteur_contact,
                    ':dt' => $date_acquisition,
                    ':id' => $id_materiel
                ]);
                $message = "Matériel modifié avec succès !";
            } else {
                // Ajout
                $stmt = $pdo->prepare("INSERT INTO materiel (code_materiel, designation, quantite, categorie, etat, emplacement_bureau, emprunteur_nom, emprunteur_contact, date_acquisition) VALUES (:code, :des, :qte, :cat, :etat, :emp, :nom, :contact, :dt)");
                $stmt->execute([
                    ':code' => $code_materiel,
                    ':des' => $designation,
                    ':qte' => $quantite,
                    ':cat' => $categorie,
                    ':etat' => $etat,
                    ':emp' => $emplacement_bureau,
                    ':nom' => $emprunteur_nom,
                    ':contact' => $emprunteur_contact,
                    ':dt' => $date_acquisition
                ]);
                $message = "Matériel ajouté avec succès !";
            }
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Erreur : " . $e->getMessage();
            $messageType = "danger";
        }
    } else {
        $message = "Veuillez remplir les champs obligatoires.";
        $messageType = "danger";
    }
}

// 2. SUPPRESSION D'UN MATÉRIEL
if (isset($_GET['delete'])) {
    $id_del = intval($_GET['delete']);
    try {
        $stmt = $pdo->prepare("DELETE FROM materiel WHERE id_materiel = ?");
        $stmt->execute([$id_del]);
        header("Location: materiel.php?msg=deleted");
        exit();
    } catch (PDOException $e) {
        $message = "Erreur lors de la suppression du matériel.";
        $messageType = "danger";
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'deleted') {
    $message = "Matériel supprimé avec succès !";
    $messageType = "success";
}

// 3. RECUPERATION DES ANNEES DISPONIBLES POUR LE FILTRE
$annees_query = $pdo->query("SELECT DISTINCT YEAR(date_acquisition) as annee FROM materiel WHERE date_acquisition IS NOT NULL ORDER BY annee DESC")->fetchAll(PDO::FETCH_COLUMN);

// 4. CONSTRUCTION DE LA REQUETE DE RECUPERATION AVEC FILTRES MOIS / ANNEE
$sql = "SELECT * FROM materiel WHERE 1=1";
$params = [];

if ($selected_annee !== 'Tous' && !empty($selected_annee)) {
    $sql .= " AND YEAR(date_acquisition) = :annee";
    $params[':annee'] = intval($selected_annee);
}

if ($selected_mois !== 'Tous' && !empty($selected_mois)) {
    $sql .= " AND MONTH(date_acquisition) = :mois";
    $params[':mois'] = intval($selected_mois);
}

$sql .= " ORDER BY id_materiel DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$materiels = $stmt->fetchAll();

// Tableau pour affichage nom des mois
$liste_mois = [
    1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
    5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
    9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion du Matériel de Bureau - EMIT</title>
    <link rel="icon" type="image/png" href="LogoEMIT.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            height: 100vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            margin: 0;
            background-color: #f4f6f9;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .main-wrapper {
            max-width: 1400px;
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
            border-radius: 10px;
            text-decoration: none;
            font-weight: bold;
        }

        .filter-card {
            background: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-card input, .filter-card select {
            padding: 8px 10px;
            border: 1px solid #ccc;
            border-radius: 6px;
            outline: none;
            font-size: 0.85rem;
        }

        .search-box { flex: 1; min-width: 180px; }

        .btn-add {
            background: #3e9fe4;
            color: white;
            border: none;
            padding: 8px 14px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-add:hover { background: #1a85d1; }

        .btn-excel {
            background: #0d9488;
            color: white;
            border: none;
            padding: 8px 14px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            font-size: 0.85rem;
        }

        .table-container {
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            flex: 1;
            overflow-y: auto;
            overflow-x: auto;
            margin-top: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            white-space: nowrap;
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

        td { padding: 6px 8px; border-bottom: 1px solid #eee; }
        tr:hover { background: #eaf5fd; }
        tbody { font-size: 12px; }

        .badge-etat { padding: 5px 12px; border-radius: 20px; font-size: 0.82rem; font-weight: bold; display: inline-block; }
        .badge-bon { background: #d4edda; color: #155724; }
        .badge-moyen { background: #fff3cd; color: #856404; }
        .badge-panne { background: #ffeba2; color: #b76e00; }
        .badge-hors { background: #f8d7da; color: #721c24; }

        .btn-edit { background: #3e9fe4; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; }
        .btn-delete { background: #dc3545; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 0.85rem; }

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
            width: 90%;
            max-width: 520px;
            position: relative;
            max-height: 90vh;
            overflow-y: auto;
        }

        .form-material input[type="text"],
        .form-material input[type="number"],
        .form-material input[type="date"],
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

        .close-btn { position: absolute; top: 15px; right: 20px; font-size: 1.5rem; cursor: pointer; color: #888; }
    </style>
</head>
<body>

    <div class="main-wrapper">
        <div class="sticky-header-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <div>
                    <a href="../index.php">⬅ Tableau de Bord</a>
                    <h2 style="color: #191633; margin-top: 5px; margin-bottom: 0;">Gestion du Matériel de Bureau</h2>
                </div>
            </div>

            <?php if ($message): ?>
                <div style="padding: 10px; border-radius: 6px; font-size: 11px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="filter-card">
                <!-- FILTRE ANNEE -->
                <div>
                    <select id="selectAnnee" style="font-size:11px;" onchange="filterDateURL()">
                        <option value="Tous" <?= $selected_annee === 'Tous' ? 'selected' : '' ?>>Toutes les années</option>
                        <?php foreach ($annees_query as $a): ?>
                            <option value="<?= $a ?>" <?= strval($selected_annee) === strval($a) ? 'selected' : '' ?>><?= $a ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- FILTRE MOIS -->
                <div>
                    <select id="selectMois" style="font-size:11px;" onchange="filterDateURL()">
                        <option value="Tous" <?= $selected_mois === 'Tous' ? 'selected' : '' ?>>Tous les mois</option>
                        <?php foreach ($liste_mois as $num => $nom): ?>
                            <option value="<?= $num ?>" <?= strval($selected_mois) === strval($num) ? 'selected' : '' ?>><?= $nom ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- RECHERCHE JS -->
                <div style="flex: 1;">
                    <input type="text" style="font-size:11px;" id="searchInput" onkeyup="filterTable()" placeholder="Code, désignation, responsable, bureau..." class="search-box" style="width: 100%;">
                </div>

                <!-- FILTRE ETAT -->
                <div>
                    <select id="filterEtat" style="font-size:11px;" onchange="filterTable()">
                        <option value="">Tous les états</option>
                        <option value="Bon">Bon</option>
                        <option value="Moyen">Moyen</option>
                        <option value="En panne">En panne</option>
                        <option value="Hors service">Hors service</option>
                    </select>
                </div>

                <!-- BOUTONS ACTION -->
                <div style="display: flex; gap: 8px; align-self: flex-end;">
                    <button class="btn-add" style="font-size:12px;" onclick="openModalAdd()">➕ Matériel</button>
                    <button onclick="exportToExcel()" style="font-size:12px;" class="btn-excel">Excel</button>
                </div>
            </div>
        </div>

        <div class="table-container">
            <table id="materielTable" style="font-size: 12px;">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Désignation</th>
                        <th>Qté</th>
                        <th>Catégorie</th>
                        <th>Emplacement</th>
                        <th>Responsable</th>
                        <th>Contact</th>
                        <th>État</th>
                        <th>Acquisition</th>
                        <th style="text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($materiels)): ?>
                        <tr><td colspan="10" style="text-align:center;">Aucun matériel trouvé pour ces critères.</td></tr>
                    <?php else: ?>
                        <?php foreach ($materiels as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['code_materiel'] ?? '-') ?></strong></td>
                                <td><strong><?= htmlspecialchars($row['designation'] ?? '') ?></strong></td>
                                <td style="text-align: center;"><span style="background: #191633; color: white; padding: 2px 8px; border-radius: 12px; font-weight: bold;"><?= htmlspecialchars($row['quantite'] ?? 1) ?></span></td>
                                <td><span style="background:#e9ecef; padding:3px 8px; border-radius:4px; font-weight: 600;"><?= htmlspecialchars($row['categorie'] ?? '') ?></span></td>
                                <td><?= htmlspecialchars($row['emplacement_bureau'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['emprunteur_nom'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($row['emprunteur_contact'] ?? '-') ?></td>
                                <td>
                                    <?php 
                                        $etatVal = $row['etat'] ?? 'Bon';
                                        $badgeClass = 'badge-bon';
                                        if ($etatVal === 'Moyen') $badgeClass = 'badge-moyen';
                                        elseif ($etatVal === 'En panne') $badgeClass = 'badge-panne';
                                        elseif ($etatVal === 'Hors service') $badgeClass = 'badge-hors';
                                    ?>
                                    <span class="badge-etat <?= $badgeClass ?>"><?= htmlspecialchars($etatVal) ?></span>
                                </td>
                                <td><?= !empty($row['date_acquisition']) ? date('d/m/Y', strtotime($row['date_acquisition'])) : '-' ?></td>
                                <td style="text-align: center;">
                                    <button class="btn-edit" onclick='openModalEdit(<?= json_encode($row) ?>)'>🖊</button>
                                    <a href="materiel.php?delete=<?= $row['id_materiel'] ?>" class="btn-delete" onclick="return confirm('Voulez-vous supprimer ce matériel ?')">🗑️</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL AJOUT / MODIFICATION -->
    <div id="materielModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h3 id="modalTitle" style="color: #191633; background: #eef5fc; padding: 10px; border-radius: 8px; margin-bottom: 15px; font-size: 12px;">Nouveau Matériel</h3>
            
            <form action="" method="POST" style="font-size: 11px;" class="form-material">
                <input type="hidden" name="save_materiel" value="1">
                <input type="hidden" name="id_materiel" id="modal_id_materiel" value="0">

                <div style="display: flex; gap: 10px;">
                    <div style="margin-bottom: 12px; flex: 2;">
                        <label style="display:block; font-weight:600;">Code Matériel :</label>
                        <input type="text" name="code_materiel" id="modal_code" placeholder="ORD-001">
                    </div>
                    <div style="margin-bottom: 12px; flex: 1;">
                        <label style="display:block; font-weight:600;">Quantité :</label>
                        <input type="number" name="quantite" id="modal_quantite" min="1" value="1" required>
                    </div>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Désignation :</label>
                    <input type="text" name="designation" id="modal_designation" placeholder="Ordinateur HP, Table Bureau..." required>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Catégorie :</label>
                    <select name="categorie" id="modal_categorie" onchange="toggleAutreInput()">
                        <option value="Informatique">Informatique</option>
                        <option value="Mobilier">Mobilier</option>
                        <option value="Bureautique">Bureautique</option>
                        <option value="Électroménager">Électroménager</option>
                        <option value="Autre">Autre</option>
                    </select>
                </div>

                <div id="div_categorie_autre" style="margin-bottom: 12px; font-size: 12px; display: none;">
                    <label style="display:block; font-weight:600; color: #3e9fe4;">Catégorie Autre :</label>
                    <input type="text" name="categorie_autre" id="modal_categorie_autre" placeholder="Précisez la catégorie...">
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Emplacement :</label>
                    <input type="text" name="emplacement_bureau" id="modal_emplacement" placeholder="Bureau, Salle, Externe..." required>
                </div>

                <div style="background: #eef5fc; padding: 10px; border-radius: 8px; margin-bottom: 12px;">
                    <div style="margin-bottom: 8px;">
                        <label style="display:block; font-weight:600; color: #191633;">Responsable :</label>
                        <input type="text" name="emprunteur_nom" id="modal_emprunteur_nom" placeholder="...">
                    </div>
                    <div>
                        <label style="display:block; font-weight:600; color: #191633;">Contact :</label>
                        <input type="text" name="emprunteur_contact" id="modal_emprunteur_contact" placeholder="03x xx xxx xx">
                    </div>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">État :</label>
                    <select name="etat" id="modal_etat" required>
                        <option value="Bon">Bon</option>
                        <option value="Moyen">Moyen</option>
                        <option value="En panne">En panne</option>
                        <option value="Hors service">Hors service</option>
                    </select>
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display:block; font-weight:600;">Date d'Acquisition :</label>
                    <input type="date" name="date_acquisition" id="modal_date">
                </div>

                <button type="submit" style="background: #3e9fe4; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold;">
                    Enregistrer
                </button>
            </form>
        </div>
    </div>

    <script>
        // Redirection d'URL pour le filtre Mois / Année
        function filterDateURL() {
            let annee = document.getElementById('selectAnnee').value;
            let mois = document.getElementById('selectMois').value;
            window.location.href = `materiel.php?annee=${annee}&mois=${mois}`;
        }

        // Gestion de l'input dynamique "Autre" catégorie
        function toggleAutreInput() {
            let selectCat = document.getElementById('modal_categorie').value;
            let divAutre = document.getElementById('div_categorie_autre');
            let inputAutre = document.getElementById('modal_categorie_autre');

            if (selectCat === 'Autre') {
                divAutre.style.display = 'block';
                inputAutre.setAttribute('required', 'required');
            } else {
                divAutre.style.display = 'none';
                inputAutre.removeAttribute('required');
                inputAutre.value = '';
            }
        }

        // Modals
        function openModalAdd() {
            document.getElementById('modalTitle').innerText = "Nouveau Matériel";
            document.getElementById('modal_id_materiel').value = 0;
            document.getElementById('modal_code').value = '';
            document.getElementById('modal_quantite').value = 1;
            document.getElementById('modal_designation').value = '';
            document.getElementById('modal_categorie').value = 'Informatique';
            document.getElementById('modal_emplacement').value = '';
            document.getElementById('modal_emprunteur_nom').value = '';
            document.getElementById('modal_emprunteur_contact').value = '';
            document.getElementById('modal_etat').value = 'Bon';
            document.getElementById('modal_date').value = '';
            toggleAutreInput();
            document.getElementById('materielModal').style.display = 'flex';
        }

        function openModalEdit(data) {
            document.getElementById('modalTitle').innerText = "Modifier le Matériel";
            document.getElementById('modal_id_materiel').value = data.id_materiel;
            document.getElementById('modal_code').value = data.code_materiel || '';
            document.getElementById('modal_quantite').value = data.quantite || 1;
            document.getElementById('modal_designation').value = data.designation;
            
            let standardCategories = ['Informatique', 'Mobilier', 'Bureautique', 'Électroménager'];
            if (standardCategories.includes(data.categorie)) {
                document.getElementById('modal_categorie').value = data.categorie;
                document.getElementById('modal_categorie_autre').value = '';
            } else {
                document.getElementById('modal_categorie').value = 'Autre';
                document.getElementById('modal_categorie_autre').value = data.categorie;
            }
            toggleAutreInput();

            document.getElementById('modal_emplacement').value = data.emplacement_bureau;
            document.getElementById('modal_emprunteur_nom').value = data.emprunteur_nom || '';
            document.getElementById('modal_emprunteur_contact').value = data.emprunteur_contact || '';
            document.getElementById('modal_etat').value = data.etat;
            document.getElementById('modal_date').value = data.date_acquisition || '';
            document.getElementById('materielModal').style.display = 'flex';
        }

        function closeModal() { document.getElementById('materielModal').style.display = 'none'; }
        window.onclick = function(e) { if (e.target == document.getElementById('materielModal')) closeModal(); }

        // Filtre de recherche instantané Javascript
        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let etatFilter = document.getElementById('filterEtat').value.toLowerCase();
            let rows = document.querySelectorAll('#materielTable tbody tr');

            rows.forEach(row => {
                if (row.children.length < 10) return;
                let text = row.innerText.toLowerCase();
                let etatText = row.children[7].innerText.toLowerCase();

                let matchesSearch = text.includes(search);
                let matchesEtat = etatFilter === "" || etatText.includes(etatFilter);

                row.style.display = (matchesSearch && matchesEtat) ? '' : 'none';
            });
        }

        // Export vers Excel (CSV)
        function exportToExcel() {
            let table = document.getElementById("materielTable");
            let rows = table.querySelectorAll("tr");
            let csv = [];

            for (let i = 0; i < rows.length; i++) {
                if (rows[i].style.display === 'none') continue;
                let row = [], cols = rows[i].querySelectorAll("td, th");
                for (let j = 0; j < cols.length; j++) {
                    if (j === 9) continue; // Masquer la colonne "Actions"
                    let data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, "").replace(/;/g, ",");
                    row.push('"' + data.trim() + '"');
                }
                csv.push(row.join(";"));
            }

            let csvFile = new Blob(["\ufeff" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            let downloadLink = document.createElement("a");
            downloadLink.download = `Materiels_Bureau_EMIT.csv`;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>
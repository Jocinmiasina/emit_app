<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// Sélection du mois et de l'année
$selected_mois = $_GET['mois'] ?? date('F'); // ex: July / Juillet
$selected_annee = intval($_GET['annee'] ?? date('Y'));

// 1. ENREGISTREMENT OU MODIFICATION BOURSE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bourse'])) {
    $id_etudiant = intval($_POST['id_etudiant']);
    $mois = trim($_POST['mois']);
    $annee = intval($_POST['annee']);
    $statut_paye = intval($_POST['statut_paye']); // 1 = Payé, 0 = Non Payé
    $montant = floatval($_POST['montant']);
    $date_paiement = ($statut_paye === 1) ? ($_POST['date_paiement'] ?: date('Y-m-d')) : NULL;

    try {
        $checkStmt = $pdo->prepare("SELECT id_bourse FROM bourse WHERE id_etudiant = ? AND mois = ? AND annee = ?");
        $checkStmt->execute([$id_etudiant, $mois, $annee]);
        $existing = $checkStmt->fetch();

        if ($existing) {
            $sql = "UPDATE bourse 
                    SET statut_paye = :statut_paye, montant = :montant, date_paiement = :date_paiement 
                    WHERE id_bourse = :id_bourse";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':statut_paye' => $statut_paye,
                ':montant' => $montant,
                ':date_paiement' => $date_paiement,
                ':id_bourse' => $existing['id_bourse']
            ]);
        } else {
            $sql = "INSERT INTO bourse (id_etudiant, mois, annee, statut_paye, montant, date_paiement) 
                    VALUES (:id_etudiant, :mois, :annee, :statut_paye, :montant, :date_paiement)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':id_etudiant' => $id_etudiant,
                ':mois' => $mois,
                ':annee' => $annee,
                ':statut_paye' => $statut_paye,
                ':montant' => $montant,
                ':date_paiement' => $date_paiement
            ]);
        }

        $message = "Mise à jour de l'état de la bourse réussie !";
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "Erreur: " . $e->getMessage();
        $messageType = "danger";
    }
}

// 2. RECUPERATION DES ETUDIANTS
$query = "SELECT e.id_etudiant, e.matricule, e.nom, e.prenom, e.niveau, p.code_parcours,
                 COALESCE(b.statut_paye, 0) as statut_paye,
                 COALESCE(b.montant, 0) as montant,
                 b.date_paiement
          FROM etudiants e
          JOIN parcours p ON e.id_parcours = p.id_parcours
          LEFT JOIN bourse b ON e.id_etudiant = b.id_etudiant AND b.mois = :mois AND b.annee = :annee
          ORDER BY e.nom ASC, e.prenom ASC";

$stmt = $pdo->prepare($query);
$stmt->execute([':mois' => $selected_mois, ':annee' => $selected_annee]);
$listes_bourse = $stmt->fetchAll();

// 3. STATISTIQUES (ALERTE)
$total_paye = 0;
$total_non_paye = 0;
$somme_totale = 0;

foreach ($listes_bourse as $item) {
    if ($item['statut_paye'] == 1) {
        $total_paye++;
        $somme_totale += $item['montant'];
    } else {
        $total_non_paye++;
    }
}

$mois_list = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion Bourses Étudiant - EMIT Fort-Dauphin</title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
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

        .alert-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .card-alert {
            padding: 15px 20px;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            border-left: 6px solid #ccc;
        }

        .card-alert.success { border-left-color: #28a745; }
        .card-alert.danger { border-left-color: #dc3545; }
        .card-alert.info { border-left-color: #17a2b8; }
        .card-alert h4 { margin: 0 0 5px 0; font-size: 0.85rem; color: #555; text-transform: uppercase; }
        .card-alert .count { font-size: 1.5rem; font-weight: bold; }

        .filter-card {
            background: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-card input, .filter-card select {
            padding: 9px 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            outline: none;
            font-size: 0.9rem;
        }

        .search-box { flex: 1; min-width: 200px; }

        .btn-excel {
            background: #17a2b8;
            color: white;
            border: none;
            padding: 9px 15px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn-excel:hover { background: #098699; }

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

        tbody {
            font-size: 12px;
        }

        td { padding: 6px 8px; border-bottom: 1px solid #eee; }
        tr:hover { background: #eaf5fd; }

        .badge-status { padding: 5px 12px; border-radius: 20px; font-size: 0.82rem; font-weight: bold; display: inline-block; }
        .badge-paye { background: #d4edda; color: #155724; }
        .badge-nonpaye { background: #f8d7da; color: #721c24; }

        .btn-action {
            padding: 6px 12px;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: bold;
            background: #3e9fe4;
            color: #fff;
        }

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
            max-width: 450px;
            position: relative;
        }

        .close-btn { position: absolute; top: 15px; right: 20px; font-size: 1.5rem; cursor: pointer; color: #888; }
        tr td button:hover { background: #1d7dc2;}

        /* RESPONSIVE DESIGN STANDARD */
        @media screen and (max-width: 1024px) {
            .main-wrapper { padding: 10px 15px; }
            .filter-card { gap: 10px; }
            .filter-card input, .filter-card select, .btn-excel { flex: 1 1 calc(50% - 10px); }
            .search-box { flex: 1 1 100%; }
        }

        @media screen and (max-width: 768px) {
            body { height: auto; overflow-y: auto; }
            .main-wrapper { height: auto; padding: 10px; }
            .alert-cards-grid { grid-template-columns: 1fr; gap: 10px; }
            .filter-card { flex-direction: column; align-items: stretch; }
            .filter-card div, .filter-card input, .filter-card select, .btn-excel { width: 100%; box-sizing: border-box; }
            .modal-content { width: 95% !important; padding: 18px !important; margin: 10px; max-height: 90vh; overflow-y: auto; }
        }
    </style>
</head>
<body>

    <div class="main-wrapper">
        <div class="sticky-header-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <div>
                    <a href="../index.php">⬅ Tableau de Bord</a>
                    <h2 style="color: #191633; margin-top: 5px; font-size:15px; margin-bottom: 0;">Digitalisation des Bourses d'Études</h2>
                </div>
            </div>

            <?php if ($message): ?>
                <div style="padding: 10px; border-radius: 6px; font-size: 10px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <!-- STATISTIQUES CARDS -->
            <div class="alert-cards-grid">
                <div class="card-alert success">
                    <h5>Bourses Payées / Accordées</h5>
                    <div class="count" style="color: #28a745; font-size: 12.5px;"><?= $total_paye ?> Étudiant(s)</div>
                </div>
                <div class="card-alert danger">
                    <h5>En Attente / Non Perçues</h5>
                    <div class="count" style="color: #dc3545; font-size: 12.5px;"><?= $total_non_paye ?> Étudiant(s)</div>
                </div>
                <div class="card-alert info">
                    <h5>Montant Total Distribué</h5>
                    <div class="count" style="color: #17a2b8; font-size: 12.5px;"><?= number_format($somme_totale, 0, ',', ' ') ?> Ar</div>
                </div>
            </div>

            <!-- FILTRE DE RECHERCHE -->
            <div class="filter-card">
                <div>
                    
                    <select id="selectMois" style="font-size:11px;" onchange="filterPeriod()">
                        <?php foreach ($mois_list as $m): ?>
                            <option value="<?= $m ?>" <?= $selected_mois === $m ? 'selected' : '' ?>><?= $m ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" id="selectAnnee" value="<?= $selected_annee ?>" style="width: 80px; font-size: 11px;" onchange="filterPeriod()">
                </div>

                <input type="text" id="searchInput" style="font-size:11px;" onkeyup="filterTable()" placeholder=" Rechercher par Nom, Prénom, Matricule..." class="search-box">
                
                <select id="filterParcours" style="font-size:11px;" onchange="filterTable()">
                    <option value="">Tous les parcours</option>
                    <option value="AES">AES</option>
                    <option value="ICM">ICM</option>
                </select>

                <select id="filterNiveau" style="font-size:11px;" onchange="filterTable()">
                    <option value="">Tous les niveaux</option>
                    <option value="L1">L1</option>
                    <option value="L2">L2</option>
                    <option value="L3">L3</option>
                </select>

                <select id="filterStatut" style="font-size:11px;" onchange="filterTable()">
                    <option value="">Tous les statuts</option>
                    <option value="Payé">Payé</option>
                    <option value="Non Payé">Non Payé</option>
                </select>

                <button onclick="exportToExcel()" style="font-size:12px;" class="btn-excel">Exporter</button>
            </div>
        </div>

        <!-- TABLEAU DES BOURSES -->
        <div class="table-container">
            <table id="bourseTable">
                <thead>
                    <tr>
                        <th>Matricule</th>
                        <th>Nom, Prénoms</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Statut Bourse</th>
                        <th>Montant Allocation</th>
                        <th>Date de Versement</th>
                        <th style="text-align: center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listes_bourse)): ?>
                        <tr><td colspan="8" style="text-align:center;">Aucun étudiant trouvé dans la base.</td></tr>
                    <?php else: ?>
                        <?php foreach ($listes_bourse as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['matricule']) ?></strong></td>
                                <td><?= htmlspecialchars($row['nom']) ?> <?= htmlspecialchars($row['prenom']) ?></td>
                                <td><strong><?= htmlspecialchars($row['code_parcours']) ?></strong></td>
                                <td><?= htmlspecialchars($row['niveau']) ?></td>
                                <td>
                                    <?php if ($row['statut_paye'] == 1): ?>
                                        <span class="badge-status badge-paye" style="font-size:11px;">✔ Accordée / Payée</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-nonpaye" style="font-size:11px;">⚠ Non Percue</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= number_format($row['montant'], 0, ',', ' ') ?> Ar</td>
                                <td><?= $row['date_paiement'] ? date('d/m/Y', strtotime($row['date_paiement'])) : '-' ?></td>
                                <td style="text-align: center;">
                                    <button class="btn-action" style="font-size:11px;" onclick='openModalBourse(<?= json_encode($row) ?>)'>
                                        Gérer
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL POPUP POUR ATTRIRBUER / GERER LA BOURSE -->
    <div id="bourseModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h3 style="color: #191633; margin-bottom: 15px;">Gestion Bourse d'Étude</h3>
            
            <form action="" method="POST">
                <input type="hidden" name="save_bourse" value="1">
                <input type="hidden" name="id_etudiant" id="modal_id_etudiant">
                <input type="hidden" name="mois" value="<?= htmlspecialchars($selected_mois) ?>">
                <input type="hidden" name="annee" value="<?= htmlspecialchars($selected_annee) ?>">

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Nom de l'étudiant :</label>
                    <input type="text" id="modal_student_name" readonly style="width:100%; padding:8px; background:#f0f0f0; border:1px solid #ccc; border-radius:5px;">
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Mois, Année Concernés :</label>
                    <input type="text" value="<?= htmlspecialchars($selected_mois) ?> <?= htmlspecialchars($selected_annee) ?>" readonly style="width:100%; padding:8px; background:#f0f0f0; border:1px solid #ccc; border-radius:5px;">
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Statut Allocation </label>
                    <select name="statut_paye" id="modal_statut" required style="width:100%; padding:8px; border-radius:5px; border:1px solid #ccc;">
                        <option value="1">Payée (Versement effectué)</option>
                        <option value="0">Non Payée (En attente / Suspendue)</option>
                    </select>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Montant Bourse (Ar) </label>
                    <input type="number" name="montant" id="modal_montant" value="40000" step="5000" required style="width:100%; padding:8px; border-radius:5px; border:1px solid #ccc;">
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display:block; font-weight:600;">Date d'Effectuation :</label>
                    <input type="date" name="date_paiement" id="modal_date_paiement" value="<?= date('Y-m-d') ?>" style="width:100%; padding:8px; border-radius:5px; border:1px solid #ccc;">
                </div>

                <button type="submit" style="background: #3e9fe4; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold;">
                    Enregistrer la Bourse
                </button>
            </form>
        </div>
    </div>

    <script>
        function filterPeriod() {
            let m = document.getElementById('selectMois').value;
            let a = document.getElementById('selectAnnee').value;
            window.location.href = `bourse.php?mois=${encodeURIComponent(m)}&annee=${a}`;
        }

        function openModalBourse(data) {
            document.getElementById('modal_id_etudiant').value = data.id_etudiant;
            document.getElementById('modal_student_name').value = data.matricule + " - " + data.nom + " " + data.prenom;
            document.getElementById('modal_statut').value = data.statut_paye;
            document.getElementById('modal_montant').value = data.montant > 0 ? data.montant : 40000;
            document.getElementById('modal_date_paiement').value = data.date_paiement || '<?= date('Y-m-d') ?>';
            document.getElementById('bourseModal').style.display = 'flex';
        }

        function closeModal() { document.getElementById('bourseModal').style.display = 'none'; }
        window.onclick = function(e) { if (e.target == document.getElementById('bourseModal')) closeModal(); }

        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let filterP = document.getElementById('filterParcours').value.toLowerCase();
            let filterN = document.getElementById('filterNiveau').value.toLowerCase();
            let filterS = document.getElementById('filterStatut').value.toLowerCase();

            let rows = document.querySelectorAll('#bourseTable tbody tr');

            rows.forEach(row => {
                if (row.children.length < 8) return;
                let text = row.innerText.toLowerCase();
                let parcours = row.children[2].innerText.toLowerCase();
                let niveau = row.children[3].innerText.toLowerCase();
                let statut = row.children[4].innerText.toLowerCase();

                let matchesSearch = text.includes(search);
                let matchesP = filterP === '' || parcours.includes(filterP);
                let matchesN = filterN === '' || niveau.trim() === filterN;
                let matchesS = filterS === '' || statut.includes(filterS);

                row.style.display = (matchesSearch && matchesP && matchesN && matchesS) ? '' : 'none';
            });
        }

        function exportToExcel() {
            let table = document.getElementById("bourseTable");
            let rows = table.querySelectorAll("tr");
            let csv = [];
            let m = document.getElementById('selectMois').value;
            let a = document.getElementById('selectAnnee').value;

            for (let i = 0; i < rows.length; i++) {
                if (rows[i].style.display === 'none') continue;
                let row = [], cols = rows[i].querySelectorAll("td, th");
                for (let j = 0; j < cols.length; j++) {
                    if (j === 7) continue;
                    let data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, "").replace(/;/g, ",");
                    row.push('"' + data.trim() + '"');
                }
                csv.push(row.join(";"));
            }

            let csvFile = new Blob(["\ufeff" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            let downloadLink = document.createElement("a");
            downloadLink.download = `Suivi_Bourse_EMIT_${m}_${a}.csv`;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>

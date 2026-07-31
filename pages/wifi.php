<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// Amboarina ny mois courant raha tsy misy sélectionné (Format: YYYY-MM)
$selected_mois = $_GET['mois'] ?? date('Y-m');

// 1. TRAITEMENT DU PAIEMENT (AJOUT OU MODIFICATION)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_wifi'])) {
    $id_etudiant = intval($_POST['id_etudiant']);
    $mois_annee = trim($_POST['mois_annee']);
    $statut = $_POST['statut'];
    $montant = floatval($_POST['montant']);
    $date_paiement = ($statut === 'Payé') ? ($_POST['date_paiement'] ?: date('Y-m-d')) : NULL;

    try {
        $sql = "INSERT INTO wifi_payements (id_etudiant, mois_annee, montant, statut, date_paiement)
                VALUES (:id_etudiant, :mois_annee, :montant, :statut, :date_paiement)
                ON DUPLICATE KEY UPDATE 
                montant = VALUES(montant), 
                statut = VALUES(statut), 
                date_paiement = VALUES(date_paiement)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_etudiant' => $id_etudiant,
            ':mois_annee' => $mois_annee,
            ':montant' => $montant,
            ':statut' => $statut,
            ':date_paiement' => $date_paiement
        ]);

        $message = "Mise à jour du paiement WiFi effectuée avec succès !";
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "Erreur: " . $e->getMessage();
        $messageType = "danger";
    }
}

// 2. RECUPERATION DES ETUDIANTS ET LEUR STATUT DE PAIEMENT POUR LE MOIS SELECTIONNE
$query = "SELECT e.id_etudiant, e.matricule, e.nom, e.prenom, e.niveau, p.code_parcours,
                 COALESCE(w.statut, 'Non Payé') as statut_wifi,
                 COALESCE(w.montant, 0) as montant_wifi,
                 w.date_paiement
          FROM etudiants e
          JOIN parcours p ON e.id_parcours = p.id_parcours
          LEFT JOIN wifi_payements w ON e.id_etudiant = w.id_etudiant AND w.mois_annee = :mois
          ORDER BY e.nom ASC, e.prenom ASC";

$stmt = $pdo->prepare($query);
$stmt->execute([':mois' => $selected_mois]);
$listes_wifi = $stmt->fetchAll();

// 3. KAJY NY STATISTIQUES (ALERTE)
$total_paye = 0;
$total_non_paye = 0;
foreach ($listes_wifi as $item) {
    if ($item['statut_wifi'] === 'Payé') {
        $total_paye++;
    } else {
        $total_non_paye++;
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi WiFi - EMIT Fort-Dauphin</title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            height: 100vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            margin: 0;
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
            border-radius: 10px;
            text-decoration: none;
            font-weight: bold;
        }

        .sticky-header-container a:hover {
            color: #191633;
        }

        /* CARDS ALERTE FINANCIERE */
        .alert-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .card-alert {
            padding: 15px 20px;
            border-radius: 10px;
            background: #fff;
            box-shadow: var(--card-shadow);
            border-left: 6px solid #ccc;
        }

        .card-alert.success { border-left-color: #28a745; }
        .card-alert.danger { border-left-color: #dc3545; }

        .card-alert h4 {
            margin: 0 0 5px 0;
            font-size: 0.85rem;
            color: #555;
            text-transform: uppercase;
        }

        .card-alert .count {
            font-size: 1.6rem;
            font-weight: bold;
            color: var(--bg-dark);
        }

        .filter-card {
            background: #ffffff;
            padding: 12px 18px;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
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
        }

        .search-box {
            flex: 1;
            min-width: 200px;
        }

        .btn-excel {
            background: #3e9fe4;
            color: white;
            border: none;
            padding: 9px 15px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }
        .btn-excel:hover { background: #2e6ad8; }

        .table-container {
            background: #ffffff;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            flex: 1;
            overflow-y: auto;
            margin-top: 10px;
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
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
        }

        tbody {
            font-size: 12px;
        }

        /* BADGES STATUT */
        .badge-status {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.82rem;
            font-weight: bold;
            display: inline-block;
        }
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
        .btn-action:hover { background: #2e6ad8; }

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
            width: 90%;
            max-width: 450px;
            position: relative;
        }
        .close-btn {
            position: absolute;
            top: 15px; right: 20px;
            font-size: 1.5rem;
            cursor: pointer;
            color: #888;
        }

        /*   1. BASE RESPONSIVE LAYOUT (PC PORTABLE & DESKTOP) */
body {
    height: 100vh;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    margin: 0;
    background-color: var(--bg-light, #fafafa);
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

/* CARDS STATISTIQUES / ALERTE */
.alert-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 15px;
    margin-bottom: 15px;
}

/* FILTRE ET RECHERCHE CARD */
.filter-card {
    background: #ffffff;
    padding: 12px 18px;
    border-radius: 10px;
    box-shadow: var(--card-shadow, 0 4px 12px rgba(0,0,0,0.05));
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: center;
}

.filter-card input, 
.filter-card select {
    padding: 9px 12px;
    border: 1px solid #ccc;
    border-radius: 6px;
    outline: none;
    font-size: 0.9rem;
}

.search-box {
    flex: 1;
    min-width: 200px;
}

/* TABLEAU SCROLLABLE RESPONSIVE */
.table-container {
    background: #ffffff;
    border-radius: 10px;
    box-shadow: var(--card-shadow, 0 4px 12px rgba(0,0,0,0.05));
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

tr:hover { background: #eaf5fd; }

/*BREAKPOINT: TABLETTE (Max-width: 1024px) */
@media screen and (max-width: 1024px) {
    .main-wrapper {
        padding: 10px 15px;
    }

    .filter-card {
        gap: 10px;
    }

    .filter-card input, 
    .filter-card select,
    .btn-excel {
        flex: 1 1 calc(50% - 10px); 
    }

    .search-box {
        flex: 1 1 100%; 
    }
}

/*BREAKPOINT: SMARTPHONE (Max-width: 768px) */
@media screen and (max-width: 768px) {
    body {
        height: auto;
        overflow-y: auto; 
    }

    .main-wrapper {
        height: auto;
        padding: 10px;
    }

    /* titre*/
    .sticky-header-container h2 {
        font-size: 1.2rem;
    }

    /* Cards Alerte  (1 column) */
    .alert-cards-grid {
        grid-template-columns: 1fr;
        gap: 10px;
        /*font-size: 18px;*/
        
    }

    
    /* Filtre */
    .filter-card {
        flex-direction: column;
        align-items: stretch;
    }

    .filter-card div,
    .filter-card input, 
    .filter-card select,
    .btn-excel {
        width: 100%;
        box-sizing: border-box;
    }

    /* MODAL POPUP RESPONSIVE  SMARTPHONE */
    .modal-content {
        width: 95% !important;
        padding: 18px !important;
        margin: 10px;
        max-height: 90vh;
        overflow-y: auto;
    }
}


         /* Formulaire */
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
            transition: all 0.3s ease; /* silky / smooth */
            background-color: #fff;
        }

        /* EFFET HOVER  */
        .form-material input[type="text"]:hover,
        .form-material input[type="number"]:hover,
        .form-material input[type="date"]:hover,
        .form-material select:hover {
            border-color: 1.5px solid #3e9fe4;
            box-shadow: 0 2px 6px rgba(62, 159, 228, 0.2);
        }

        /* EFFET FOCUS  */
        .form-material input[type="text"]:focus,
        .form-material input[type="number"]:focus,
        .form-material input[type="date"]:focus,
        .form-material select:focus {
            border-color:  #3e9fe4;
            box-shadow: 0 0 0 1px #3e9fe4;
        }

        /* EFFET HOVER Bouton Enregistrer */
        .form-material button[type="submit"] {
            transition: background-color 0.3s ease, transform 0.1s ease;
        }
        .form-material button[type="submit"]:hover {
            background-color: #2b82c2 !important; 
            cursor: pointer;
        }
        .form-material button[type="submit"]:active {
            transform: scale(0.98); 
        }

    </style>
</head>
<body>

    <div class="main-wrapper">
        <div class="sticky-header-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <div>
                    <a href="../index.php">⬅ Tableau de Bord</a>
                    <h4 style="color: var(--bg-dark); margin-top: 5px; margin-bottom: 0;">Suivi WiFi Par Mois</h4>
                </div>
            </div>

            <?php if ($message): ?>
                <div style="padding: 10px; border-radius: 6px; font-size: 10px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <!-- ALERTE STATISTIQUES -->
            <div class="alert-cards-grid">
                <div class="card-alert success">
                    <h5>Payé</h5>
                    <div class="count" style="color: #28a745; font-size: 12.5px; "><?= $total_paye ?> Etudiant(s)</div>
                </div>
                <div class="card-alert danger">
                    <h5>Non Payé</h5>
                    <div class="count" style="color: #dc3545; font-size: 12.5px; "><?= $total_non_paye ?> Etudiant(s)</div>
                </div>
            </div>

            <!-- FILTRE ET RECHERCHE -->
            <div class="filter-card">
                <div>
                    <label style="font-weight:bold; font-size:0.60rem; display:block;">Mois:</label>
                    <input type="month" id="selectMois" style=" font-size: 11px;" value="<?= htmlspecialchars($selected_mois) ?>" onchange="changeMois(this.value)">
                </div>

                <input type="text" id="searchInput" onkeyup="filterTable()" placeholder=" Rechercher par Nom, Prénom, Matricule..." class="search-box" style="margin-top:15px; font-size: 11px;">
                
                <select id="filterParcours" onchange="filterTable()" style="margin-top:15px; font-size: 11px;">
                    <option value="">Tous Parcours (AES, ICM)</option>
                    <option value="AES">AES</option>
                    <option value="ICM">ICM</option>
                </select>

                <select id="filterNiveau" onchange="filterTable()" style="margin-top:15px; font-size: 11px;">
                    <option value="">Tous Niveaux (L1, L2, L3)</option>
                    <option value="L1">L1</option>
                    <option value="L2">L2</option>
                    <option value="L3">L3</option>
                </select>

                <select id="filterStatut" onchange="filterTable()" style="margin-top:15px; font-size: 11px;">
                    <option value="">Tous Statuts</option>
                    <option value="Payé">Payé</option>
                    <option value="Non Payé">Non Payé</option>
                </select>

                <button onclick="exportToExcel()" class="btn-excel" style="margin-top:15px; font-size: 11px;">Exporter</button>
            </div>
        </div>

        <!-- TABLEAU DES ETUDIANTS -->
        <div class="table-container">
            <table id="wifiTable">
                <thead>
                    <tr>
                        <th>Matricule</th>
                        <th>Nom, Prénoms</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Statut</th>
                        <th>Montant</th>
                        <th>Date Paiement</th>
                        <th style="text-align: center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listes_wifi)): ?>
                        <tr><td colspan="8" style="text-align:center;">Aucun étudiant trouvé.</td></tr>
                    <?php else: ?>
                        <?php foreach ($listes_wifi as $row): ?>
                            <tr style="font-size: 12px;">
                                <td><strong><?= htmlspecialchars($row['matricule']) ?></strong></td>
                                <td><?= htmlspecialchars($row['nom']) ?> <?= htmlspecialchars($row['prenom']) ?></td>
                                <td><strong><?= htmlspecialchars($row['code_parcours']) ?></strong></td>
                                <td><?= htmlspecialchars($row['niveau']) ?></td>
                                <td>
                                    <?php if ($row['statut_wifi'] === 'Payé'): ?>
                                        <span class="badge-status badge-paye">✔ Payé</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-nonpaye">⚠ Non Payé</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= number_format($row['montant_wifi'], 0, ',', ' ') ?> Ar</td>
                                <td><?= $row['date_paiement'] ? date('d/m/Y', strtotime($row['date_paiement'])) : '-' ?></td>
                                <td style="text-align: center;">
                                    <button class="btn-action" style="font-size:11px;" onclick='openModalWifi(<?= json_encode($row) ?>)'>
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

    <!-- MODAL REGLEMENT WIFI -->
    <div id="wifiModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h3 style="color: var(--bg-dark); margin-bottom: 15px; font-size: 14px;">Règlement WiFi</h3>
            
            <form action="" method="POST" class="form-material" style="font-size: 12px;">
                <input type="hidden" name="save_wifi" value="1">
                <input type="hidden" name="id_etudiant" id="modal_id_etudiant">
                <input type="hidden" name="mois_annee" style="font-size: 11px;" value="<?= htmlspecialchars($selected_mois) ?>">

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Étudiant</label>
                    <input type="text" id="modal_student_name" readonly style="width:100%; font-size: 11px; padding:8px; background:#f0f0f0; border:1px solid #ccc; border-radius:5px;">
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Mois Concerné</label>
                    <input type="text" value="<?= htmlspecialchars($selected_mois) ?>" readonly style="width:100%; font-size: 11px; padding:8px; background:#f0f0f0; border:1px solid #ccc; border-radius:5px;">
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Statut Paiement</label>
                    <select name="statut" id="modal_statut" required style="width:100%; padding:8px; font-size: 11px; border-radius:5px; border:1px solid #ccc;">
                        <option value="Payé">Payé </option>
                        <option value="Non Payé">Non Payé </option>
                    </select>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Montant (Ar)</label>
                    <input type="number" name="montant" id="modal_montant" value="5000" step="500" required style="width:100%; font-size:11px; padding:8px; border-radius:5px; border:1px solid #ccc;">
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display:block; font-weight:600;">Date de Paiement</label>
                    <input type="date" name="date_paiement" id="modal_date_paiement" value="<?= date('Y-m-d') ?>" style="width:100%; font-size:11px; padding:8px; border-radius:5px; border:1px solid #ccc;">
                </div>

                <button type="submit" style="background: #3e9fe4; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold;">
                    Enregistrer le paiement
                </button>
            </form>
        </div>
    </div>

    <script>
        // MHOVA MOIS SELECTIONNE
        function changeMois(val) {
            window.location.href = 'wifi.php?mois=' + val;
        }

        // OPEN MODAL
        function openModalWifi(data) {
            document.getElementById('modal_id_etudiant').value = data.id_etudiant;
            document.getElementById('modal_student_name').value = data.matricule + " - " + data.nom + " " + data.prenom;
            document.getElementById('modal_statut').value = data.statut_wifi;
            document.getElementById('modal_montant').value = data.montant_wifi > 0 ? data.montant_wifi : 5000;
            document.getElementById('modal_date_paiement').value = data.date_paiement || '<?= date('Y-m-d') ?>';
            document.getElementById('wifiModal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('wifiModal').style.display = 'none';
        }

        window.onclick = function(e) {
            if (e.target == document.getElementById('wifiModal')) closeModal();
        }

        // FILTRE DYNAMIQUE
        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let filterP = document.getElementById('filterParcours').value.toLowerCase();
            let filterN = document.getElementById('filterNiveau').value.toLowerCase();
            let filterS = document.getElementById('filterStatut').value.toLowerCase();

            let rows = document.querySelectorAll('#wifiTable tbody tr');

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

                if (matchesSearch && matchesP && matchesN && matchesS) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        // EXPORT EXCEL
        function exportToExcel() {
            let table = document.getElementById("wifiTable");
            let rows = table.querySelectorAll("tr");
            let csv = [];
            let currentMois = document.getElementById('selectMois').value;

            for (let i = 0; i < rows.length; i++) {
                if (rows[i].style.display === 'none') continue;
                let row = [], cols = rows[i].querySelectorAll("td, th");

                for (let j = 0; j < cols.length; j++) {
                    if (j === 7) continue; // Tsy ampidirina ny bouton action
                    let data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, "").replace(/;/g, ",");
                    row.push('"' + data.trim() + '"');
                }
                csv.push(row.join(";"));
            }

            let csvFile = new Blob(["\ufeff" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            let downloadLink = document.createElement("a");
            downloadLink.download = `Suivi_WiFi_EMIT_${currentMois}.csv`;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>

<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// Sélectioner annee
$selected_annee = intval($_GET['annee'] ?? date('Y'));
$selected_statut_filter = $_GET['statut_filter'] ?? 'Tous'; // 'Tous', 'Payé', 'Non Payé', 'Double Payé', 'Complet'

// 1. ENREGISTREMENT OU MODIFICATION PAIEMENT ECOLAGE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_ecolage'])) {
    $id_etudiant = intval($_POST['id_etudiant']);
    $type_payement = trim($_POST['type_payement']);
    $annee = intval($_POST['annee']);
    $statut_paye = intval($_POST['statut_paye']);
    $montant = floatval($_POST['montant']);
    $date_paiement = ($statut_paye === 1) ? ($_POST['date_paiement'] ?: date('Y-m-d')) : NULL;

    try {
        $checkStmt = $pdo->prepare("SELECT id_ecolage FROM ecolages WHERE id_etudiant = ? AND type_payement = ? AND annee = ?");
        $checkStmt->execute([$id_etudiant, $type_payement, $annee]);
        $existing = $checkStmt->fetch();

        if ($existing) {
            $sql = "UPDATE ecolages 
                    SET statut_paye = :statut_paye, montant = :montant, date_paiement = :date_paiement 
                    WHERE id_ecolage = :id_ecolage";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':statut_paye' => $statut_paye,
                ':montant' => $montant,
                ':date_paiement' => $date_paiement,
                ':id_ecolage' => $existing['id_ecolage']
            ]);
        } else {
            $sql = "INSERT INTO ecolages (id_etudiant, type_payement, annee, statut_paye, montant, date_paiement) 
                    VALUES (:id_etudiant, :type_payement, :annee, :statut_paye, :montant, :date_paiement)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':id_etudiant' => $id_etudiant,
                ':type_payement' => $type_payement,
                ':annee' => $annee,
                ':statut_paye' => $statut_paye,
                ':montant' => $montant,
                ':date_paiement' => $date_paiement
            ]);
        }

        $message = "Mise à jour du règlement d'écolage (" . htmlspecialchars($type_payement) . ") réussie !";
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "Erreur: " . $e->getMessage();
        $messageType = "danger";
    }
}

// 2. RECUPERATION DES ETUDIANTS AVEC TRANCHES
$query = "SELECT e.id_etudiant, e.matricule, e.nom, e.prenom, e.niveau, p.code_parcours,
                 MAX(CASE WHEN ec.type_payement = 'Tranche 1' THEN ec.statut_paye ELSE 0 END) as t1_statut,
                 MAX(CASE WHEN ec.type_payement = 'Tranche 1' THEN ec.montant ELSE 0 END) as t1_montant,
                 MAX(CASE WHEN ec.type_payement = 'Tranche 2' THEN ec.statut_paye ELSE 0 END) as t2_statut,
                 MAX(CASE WHEN ec.type_payement = 'Tranche 2' THEN ec.montant ELSE 0 END) as t2_montant,
                 MAX(CASE WHEN ec.type_payement = 'Tranche 3' THEN ec.statut_paye ELSE 0 END) as t3_statut,
                 MAX(CASE WHEN ec.type_payement = 'Tranche 3' THEN ec.montant ELSE 0 END) as t3_montant,
                 MAX(CASE WHEN ec.type_payement = 'Complet' THEN ec.statut_paye ELSE 0 END) as complet_statut,
                 MAX(CASE WHEN ec.type_payement = 'Complet' THEN ec.montant ELSE 0 END) as complet_montant
          FROM etudiants e
          JOIN parcours p ON e.id_parcours = p.id_parcours
          LEFT JOIN ecolages ec ON e.id_etudiant = ec.id_etudiant AND ec.annee = :annee
          GROUP BY e.id_etudiant, e.matricule, e.nom, e.prenom, e.niveau, p.code_parcours
          ORDER BY e.nom ASC, e.prenom ASC";

$stmt = $pdo->prepare($query);
$stmt->execute([':annee' => $selected_annee]);
$raw_listes = $stmt->fetchAll();

// Traitement pour calculer les statuts globaux (Complet, Double Payé, Payé, Non Payé)
$listes_ecolage = [];
$total_complet = 0;
$total_double = 0;
$total_paye = 0;
$total_non_paye = 0;

foreach ($raw_listes as $row) {
    $t1 = $row['t1_statut'] == 1;
    $t2 = $row['t2_statut'] == 1;
    $t3 = $row['t3_statut'] == 1;
    $is_complet_direct = $row['complet_statut'] == 1;

    $nb_tranches_payes = ($t1 ? 1 : 0) + ($t2 ? 1 : 0) + ($t3 ? 1 : 0);
    $total_verse = $row['t1_montant'] + $row['t2_montant'] + $row['t3_montant'] + $row['complet_montant'];

    // Détermination du statut global
    if ($is_complet_direct || $nb_tranches_payes >= 3) {
        $statut_global = "Complet";
        $total_complet++;
    } elseif ($nb_tranches_payes == 2) {
        $statut_global = "Double Payé";
        $total_double++;
    } elseif ($nb_tranches_payes == 1) {
        $statut_global = "Payé";
        $total_paye++;
    } else {
        $statut_global = "Non Payé";
        $total_non_paye++;
    }

    $row['statut_global'] = $statut_global;
    $row['total_verse'] = $total_verse;

    // Filtre PHP si sélectionné
    if ($selected_statut_filter !== 'Tous' && $statut_global !== $selected_statut_filter) {
        continue;
    }

    $listes_ecolage[] = $row;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Suivi Écolages - EMIT Fort-Dauphin</title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { height: 100vh; overflow: hidden; display: flex; flex-direction: column; margin: 0; background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .main-wrapper { max-width: 1500px; width: 100%; margin: 0 auto; padding: 15px 20px; display: flex; flex-direction: column; height: 100vh; box-sizing: border-box; }
        .sticky-header-container { flex-shrink: 0; background: #f4f6f9; padding-bottom: 10px; }
        .sticky-header-container a { color: #3e9fe4; padding: 6px; border-radius: 10px; text-decoration: none; font-weight: bold; }

        .alert-cards-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 12px; }
        .card-alert { padding: 10px 15px; border-radius: 8px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.05); border-left: 5px solid #ccc; }
        .card-alert.success { border-left-color: #28a745; }
        .card-alert.warning { border-left-color: #ffc107; }
        .card-alert.info { border-left-color: #17a2b8; }
        .card-alert.danger { border-left-color: #dc3545; }
        .card-alert h4 { margin: 0 0 3px 0; font-size: 0.75rem; color: #555; text-transform: uppercase; }
        .card-alert .count { font-size: 1.3rem; font-weight: bold; }

        .filter-card { background: #ffffff; padding: 10px 15px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .filter-card input, .filter-card select { padding: 7px 10px; border: 1px solid #ccc; border-radius: 6px; outline: none; font-size: 0.85rem; }
        .search-box { flex: 1; min-width: 180px; }

        .btn-excel { background: #17a2b8; color: white; border: none; padding: 8px 12px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.85rem; }
        .btn-pdf { background: #e11d48; color: white; border: none; padding: 8px 12px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.85rem; }

        .table-container { background: #ffffff; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); flex: 1; overflow-y: auto; overflow-x: auto; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; text-align: left; white-space: nowrap; }
        thead th { position: sticky; top: 0; background: #191633; font-size: 11px; color: #ffffff; padding: 12px 10px; z-index: 10; }
        td { padding: 6px 10px; border-bottom: 1px solid #eee; font-size: 11px; }
        tr:hover { background: #eaf5fd; }

        .badge-status { padding: 4px 8px; border-radius: 12px; font-size: 0.75rem; font-weight: bold; display: inline-block; }
        .badge-paye { background: #d4edda; color: #155724; }
        .badge-nonpaye { background: #f8d7da; color: #721c24; }
        .badge-double { background: #cce5ff; color: #004085; }
        .badge-complet { background: #d1ecf1; color: #0c5460; }

        .btn-action { padding: 5px 10px; border-radius: 5px; border: none; cursor: pointer; font-size: 0.8rem; font-weight: bold; background: #3e9fe4; color: #fff; }

        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(25, 22, 51, 0.6); display: none; justify-content: center; align-items: center; z-index: 1000; }
        .modal-content { background: #ffffff; padding: 20px; border-radius: 12px; width: 90%; max-width: 420px; position: relative; }
        .close-btn { position: absolute; top: 12px; right: 18px; font-size: 1.4rem; cursor: pointer; color: #888; }

        .form-material input, .form-material select { width: 100%; padding: 7px 10px; border: 1.5px solid #ccc; border-radius: 6px; box-sizing: border-box; outline: none; background-color: #fff; margin-top: 3px; }

        /* IMPRESSION STYLES (PDF A4) */
        @media print {
            @page { size: A4 landscape; margin: 10mm; }
            body { height: auto; overflow: visible; background: #fff; font-size: 10pt; }
            .sticky-header-container, .btn-action, .btn-excel, .btn-pdf, .search-box, .filter-card, .alert-cards-grid, a { display: none !important; }
            .main-wrapper { height: auto; padding: 0; max-width: 100%; }
            .table-container { box-shadow: none; overflow: visible; }
            table { width: 100%; border: 1px solid #000; }
            th, td { border: 1px solid #ccc; padding: 6px; }
            thead th { background-color: #191633 !important; color: #fff !important; -webkit-print-color-adjust: exact; }
            .print-header { display: block !important; text-align: center; margin-bottom: 15px; }
        }
        .print-header { display: none; }

         @media print {
            @page {
                size: landscape;
                margin: 30px; /* enlève en-tête / pied de page (URL, Date) */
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

    <!-- ENTETE IMPRESSION -->
    <div class="print-header">
        <h2 style="margin: 0; color: #191633;">EMIT FORT-DAUPHIN</h2>
        <h3 style="margin: 5px 0;">LISTE DES RÈGLEMENTS D'ÉCOLAGE - ANNÉE <?= $selected_annee ?></h3>
        <p style="font-size: 0.85rem; color: #555;">Généré le <?= date('d/m/Y') ?> - Filter: <?= htmlspecialchars($selected_statut_filter) ?></p>
        <hr>
    </div>

    <div class="main-wrapper">
        <div class="sticky-header-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                <div>
                    <a href="../index.php">⬅ Tableau de Bord</a>
                    <h4 style="color: #191633; margin-top: 5px; margin-bottom: 0;">Suivi Réglement Écolage, Tranches</h4>
                </div>
            </div>

            <?php if ($message): ?>
                <div style="padding: 8px 12px; border-radius: 6px; font-size: 11px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <!-- CARDS STATISTIQUES -->
            <div class="alert-cards-grid" style="font-size:12px;">
                <div class="card-alert danger">
                    <h5>Non Payé</h5>
                    <div class="count" style="color: #dc3545; font-size: 12.5px;"><?= $total_non_paye ?></div>
                </div>
                <div class="card-alert info">
                    <h5>Payé (Tranche 1)</h5>
                    <div class="count" style="color: #17a2b8; font-size: 12.5px;"><?= $total_paye ?></div>
                </div>
                <div class="card-alert warning">
                    <h5>Double Payé</h5>
                    <div class="count" style="color: #ffc107; font-size: 12.5px;"><?= $total_double ?></div>
                </div>
                <div class="card-alert success">
                    <h5>Complet</h5>
                    <div class="count" style="color: #28a745; font-size: 12.5px;"><?= $total_complet ?></div>
                </div>
            </div>

            <!-- FILTRES -->
            <div class="filter-card">
                <div>
                  
                    <input type="number" id="selectAnnee" value="<?= $selected_annee ?>" style="width: 75px;" onchange="filterPeriod()">
                </div>

                <div>
                    
                    <select id="selectStatutFilter" onchange="filterPeriod()">
                        <option value="Tous" <?= $selected_statut_filter === 'Tous' ? 'selected' : '' ?>>Tous les statuts</option>
                        <option value="Payé" <?= $selected_statut_filter === 'Payé' ? 'selected' : '' ?>>Payé (Tch1)</option>
                        <option value="Double Payé" <?= $selected_statut_filter === 'Double Payé' ? 'selected' : '' ?>>Double Payé (Tch2)</option>
                        <option value="Complet" <?= $selected_statut_filter === 'Complet' ? 'selected' : '' ?>>Complet (Tch3)</option>
                        <option value="Non Payé" <?= $selected_statut_filter === 'Non Payé' ? 'selected' : '' ?>>Non Payé</option>
                    </select>
                </div>

                <input type="text" id="searchInput" onkeyup="filterTable()" placeholder="Rechercher Nom, Prénom, Matricule..." class="search-box">
                
                <select id="filterParcours" onchange="filterTable()">
                    <option value="">Tous Parcours</option>
                    <option value="AES">AES</option>
                    <option value="ICM">ICM</option>
                </select>

                <select id="filterNiveau" onchange="filterTable()">
                    <option value="">Tous Niveaux</option>
                    <option value="L1">L1</option>
                    <option value="L2">L2</option>
                    <option value="L3">L3</option>
                </select>

                <button onclick="exportToExcel()" class="btn-excel" style="font-size:12px;">Excel</button>
                <button onclick="window.print()" class="btn-pdf" style="background: #17a2b8; font-size:12px;" >Imprimer, PDF</button>
            </div>
        </div>

        <!-- TABLEAU -->
        <div class="table-container">
            <table id="ecolageTable">
                <thead>
                    <tr>
                        <th>Matricule</th>
                        <th>Nom, Prénoms</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Tranche 1</th>
                        <th>Tranche 2</th>
                        <th>Tranche 3</th>
                        <th>Statut Global</th>
                        <th>Total Versé</th>
                        <th style="text-align: center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listes_ecolage)): ?>
                        <tr><td colspan="10" style="text-align:center;">Aucun étudiant trouvé.</td></tr>
                    <?php else: ?>
                        <?php foreach ($listes_ecolage as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['matricule']) ?></strong></td>
                                <td><?= htmlspecialchars($row['nom']) ?> <?= htmlspecialchars($row['prenom']) ?></td>
                                <td><strong><?= htmlspecialchars($row['code_parcours']) ?></strong></td>
                                <td><?= htmlspecialchars($row['niveau']) ?></td>
                                
                                <!-- TRANCHE 1 -->
                                <td>
                                    <?php if ($row['t1_statut'] == 1 || $row['complet_statut'] == 1): ?>
                                        <span class="badge-status badge-paye">Payé</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-nonpaye">Non</span>
                                    <?php endif; ?>
                                </td>

                                <!-- TRANCHE 2 -->
                                <td>
                                    <?php if ($row['t2_statut'] == 1 || $row['complet_statut'] == 1): ?>
                                        <span class="badge-status badge-paye">Payé</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-nonpaye">Non</span>
                                    <?php endif; ?>
                                </td>

                                <!-- TRANCHE 3 -->
                                <td>
                                    <?php if ($row['t3_statut'] == 1 || $row['complet_statut'] == 1): ?>
                                        <span class="badge-status badge-paye">Payé</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-nonpaye">Non</span>
                                    <?php endif; ?>
                                </td>

                                <!-- STATUT GLOBAL -->
                                <td>
                                    <?php if ($row['statut_global'] === 'Complet'): ?>
                                        <span class="badge-status badge-complet" style="font-size:10px;">Complet</span>
                                    <?php elseif ($row['statut_global'] === 'Double Payé'): ?>
                                        <span class="badge-status badge-double" style="font-size:10px;">Double Payé</span>
                                    <?php elseif ($row['statut_global'] === 'Payé'): ?>
                                        <span class="badge-status badge-paye" style="font-size:10px;">Payé (1)</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-nonpaye" style="font-size:10px;">Non Payé</span>
                                    <?php endif; ?>
                                </td>

                                <td><strong><?= number_format($row['total_verse'], 0, ',', ' ') ?> Ar</strong></td>

                                <td style="text-align: center;">
                                    <button class="btn-action" style="font-size:11px;" onclick='openModalEcolage(<?= json_encode($row) ?>)'>
                                         Réglement
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL REGLEMENT ECOLAGE -->
    <div id="ecolageModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h3 style="color: #191633; margin-bottom: 12px; font-size: 13px;">Formulaire de Règlement Écolage</h3>
            
            <form action="" method="POST" style="font-size: 11px;" class="form-material">
                <input type="hidden" name="save_ecolage" value="1">
                <input type="hidden" name="id_etudiant" id="modal_id_etudiant">
                <input type="hidden" name="annee" value="<?= $selected_annee ?>">

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Étudiant :</label>
                    <input type="text" id="modal_student_name" readonly style="background:#f0f0f0;">
                </div>

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Type de Paiement :</label>
                    <select name="type_payement" id="modal_type_payement" required>
                        <option value="Tranche 1">Tranche 1</option>
                        <option value="Tranche 2">Tranche 2</option>
                        <option value="Tranche 3">Tranche 3</option>
                        <option value="Complet">Complet</option>
                    </select>
                </div>

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Statut :</label>
                    <select name="statut_paye" id="modal_statut" required>
                        <option value="1">Payé</option>
                        <option value="0">Non Payé</option>
                    </select>
                </div>

                <div style="margin-bottom: 10px;">
                    <label style="font-weight:600;">Montant (Ar) :</label>
                    <input type="number" name="montant" id="modal_montant" value="100000" step="1000" required>
                </div>

                <div style="margin-bottom: 15px;">
                    <label style="font-weight:600;">Date de Paiement :</label>
                    <input type="date" name="date_paiement" id="modal_date_paiement" value="<?= date('Y-m-d') ?>">
                </div>

                <button type="submit" style="background: #3e9fe4; color: white; border: none; padding: 10px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold;">
                    Enregistrer le règlement
                </button>
            </form>
        </div>
    </div>

    <script>
        function filterPeriod() {
            let a = document.getElementById('selectAnnee').value;
            let s = document.getElementById('selectStatutFilter').value;
            window.location.href = `ecolage.php?annee=${a}&statut_filter=${encodeURIComponent(s)}`;
        }

        function openModalEcolage(data) {
            document.getElementById('modal_id_etudiant').value = data.id_etudiant;
            document.getElementById('modal_student_name').value = data.matricule + " - " + data.nom + " " + data.prenom;
            document.getElementById('modal_type_payement').value = 'Tranche 1';
            document.getElementById('modal_statut').value = '1';
            document.getElementById('modal_montant').value = 300000;
            document.getElementById('modal_date_paiement').value = '<?= date('Y-m-d') ?>';
            document.getElementById('ecolageModal').style.display = 'flex';
        }

        function closeModal() { document.getElementById('ecolageModal').style.display = 'none'; }
        window.onclick = function(e) { if (e.target == document.getElementById('ecolageModal')) closeModal(); }

        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let filterP = document.getElementById('filterParcours').value.toLowerCase();
            let filterN = document.getElementById('filterNiveau').value.toLowerCase();

            let rows = document.querySelectorAll('#ecolageTable tbody tr');

            rows.forEach(row => {
                if (row.children.length < 10) return;
                let text = row.innerText.toLowerCase();
                let parcours = row.children[2].innerText.toLowerCase();
                let niveau = row.children[3].innerText.toLowerCase();

                let matchesSearch = text.includes(search);
                let matchesP = filterP === '' || parcours.includes(filterP);
                let matchesN = filterN === '' || niveau.trim() === filterN;

                row.style.display = (matchesSearch && matchesP && matchesN) ? '' : 'none';
            });
        }

        function exportToExcel() {
            let table = document.getElementById("ecolageTable");
            let rows = table.querySelectorAll("tr");
            let csv = [];
            let a = document.getElementById('selectAnnee').value;

            for (let i = 0; i < rows.length; i++) {
                if (rows[i].style.display === 'none') continue;
                let row = [], cols = rows[i].querySelectorAll("td, th");
                for (let j = 0; j < cols.length; j++) {
                    if (j === 9) continue; 
                    let data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, "").replace(/;/g, ",");
                    row.push('"' + data.trim() + '"');
                }
                csv.push(row.join(";"));
            }

            let csvFile = new Blob(["\ufeff" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            let downloadLink = document.createElement("a");
            downloadLink.download = `Suivi_Tranches_EMIT_${a}.csv`;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>
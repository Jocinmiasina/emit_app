<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// Filtres
$selected_annee = intval($_GET['annee'] ?? date('Y'));
$selected_matiere = intval($_GET['id_matiere'] ?? 0);
$selected_type_eval = $_GET['type_evaluation'] ?? 'Examen Normal';

// 1. ENREGISTREMENT D'UNE NOTE (Ligne vaovao hatrany na Modification)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_note'])) {
    $id_etudiant = intval($_POST['id_etudiant']);
    $id_matiere = intval($_POST['id_matiere']);
    $type_eval = trim($_POST['type_evaluation']);
    $note_val = floatval($_POST['note']);
    $annee = intval($_POST['annee']);
    $id_note = intval($_POST['id_note'] ?? 0);

    try {
        if ($id_note > 0) {
            // Modification de la note existante
            $stmt = $pdo->prepare("UPDATE notes SET id_etudiant = :id_etudiant, id_matiere = :id_matiere, type_evaluation = :type_eval, note = :note, annee = :annee WHERE id_note = :id_note");
            $stmt->execute([
                ':id_etudiant' => $id_etudiant,
                ':id_matiere' => $id_matiere,
                ':type_eval' => $type_eval,
                ':note' => $note_val,
                ':annee' => $annee,
                ':id_note' => $id_note
            ]);
        } else {
            // Insertion d'une nouvelle note (Multiple possible pour un même étudiant)
            $stmt = $pdo->prepare("INSERT INTO notes (id_etudiant, id_matiere, type_evaluation, note, annee) VALUES (:id_etudiant, :id_matiere, :type_eval, :note, :annee)");
            $stmt->execute([
                ':id_etudiant' => $id_etudiant,
                ':id_matiere' => $id_matiere,
                ':type_eval' => $type_eval,
                ':note' => $note_val,
                ':annee' => $annee
            ]);
        }
        $message = "Note enregistrée avec succès !";
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
        $messageType = "danger";
    }
}

// Supprimer une note
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id_note'])) {
    $id_del = intval($_GET['id_note']);
    $pdo->prepare("DELETE FROM notes WHERE id_note = ?")->execute([$id_del]);
    header("Location: notes.php?type_evaluation=" . urlencode($selected_type_eval) . "&annee=" . $selected_annee . "&id_matiere=" . $selected_matiere);
    exit;
}

// Données pour les listes déroulantes
$matieres = $pdo->query("SELECT m.id_matiere, m.nom_matiere, p.code_parcours FROM matieres m JOIN parcours p ON m.id_parcours = p.id_parcours ORDER BY m.nom_matiere ASC")->fetchAll();
$etudiants = $pdo->query("SELECT e.id_etudiant, e.matricule, e.nom, e.prenom, p.code_parcours FROM etudiants e JOIN parcours p ON e.id_parcours = p.id_parcours ORDER BY e.nom ASC")->fetchAll();

// 2. RECUPERATION DES NOTES EXISTANTES
$sql = "SELECT n.id_note, n.note, n.type_evaluation, n.annee,
               e.id_etudiant, e.matricule, e.nom, e.prenom, e.niveau,
               p.code_parcours,
               m.id_matiere, m.nom_matiere
        FROM notes n
        JOIN etudiants e ON n.id_etudiant = e.id_etudiant
        JOIN parcours p ON e.id_parcours = p.id_parcours
        JOIN matieres m ON n.id_matiere = m.id_matiere
        WHERE n.annee = :annee AND n.type_evaluation = :type_eval";

$params = [
    ':annee' => $selected_annee,
    ':type_eval' => $selected_type_eval
];

if ($selected_matiere > 0) {
    $sql .= " AND n.id_matiere = :id_matiere";
    $params[':id_matiere'] = $selected_matiere;
}

$sql .= " ORDER BY e.nom ASC, e.prenom ASC, m.nom_matiere ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listes_notes = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Notes - EMIT</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { height: 100vh; overflow: hidden; display: flex; flex-direction: column; margin: 0; background-color: #f4f6f9; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .main-wrapper { max-width: 1400px; width: 100%; margin: 0 auto; padding: 15px 20px; display: flex; flex-direction: column; height: 100vh; box-sizing: border-box; }
        .sticky-header-container { flex-shrink: 0; background: #f4f6f9; padding-bottom: 10px; }
        .filter-card { background: #ffffff; padding: 12px 18px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .filter-card input, .filter-card select { padding: 9px 12px; border: 1px solid #ccc; border-radius: 6px; outline: none; font-size: 0.9rem; }
        .search-box { flex: 1; min-width: 200px; }
        
        .btn-add { color: white; border: none; padding: 9px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-add:hover { background: #2378da; }
        .btn-excel { background: #3e9fe4; color: white; border: none; padding: 9px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; }

        .table-container { background: #ffffff; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); flex: 1; overflow-y: auto; overflow-x: auto; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; text-align: left; white-space: nowrap; }
        thead th { position: sticky; top: 0; background: #191633; font-size: 12px; color: #ffffff; padding: 14px 15px; z-index: 10; }
        td { padding: 8px 10px; border-bottom: 1px solid #eee; font-size: 12px; }
        tr:hover { background: #eaf5fd; }

        .badge-status { padding: 5px 12px; border-radius: 20px; font-size: 0.82rem; font-weight: bold; display: inline-block; }
        .badge-acquis { background: #d4edda; color: #155724; }
        .badge-nonacquis { background: #f8d7da; color: #721c24; }

        .btn-edit { padding: 5px 10px; border-radius: 4px; border: none; cursor: pointer; background: #3e9fe4; color: #fff; font-weight: bold; }
        .btn-delete { padding: 5px 10px; border-radius: 4px; border: none; cursor: pointer; background: #dc3545; color: #fff; font-weight: bold; text-decoration: none; }

        /*buttonhover*/
        .filter-card button:hover { background: #1379c2 }

        /* button modifier & Supprimer HOVER*/
        tr td button:hover { background: #1379c2; }
        tr td a:hover { background: #a30d1c; }

        /* MODAL STYLES */
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(25, 22, 51, 0.6); display: none; justify-content: center; align-items: center; z-index: 1000; }
        .modal-content { background: #ffffff; padding: 25px; border-radius: 12px; width: 90%; max-width: 480px; position: relative; }
        .close-btn { position: absolute; top: 15px; right: 20px; font-size: 1.5rem; cursor: pointer; color: #888; }
        
        .student-select-list { max-height: 150px; overflow-y: auto; border: 1px solid #ccc; border-radius: 5px; margin-top: 5px; display: none; }
        .student-item { padding: 8px; cursor: pointer; border-bottom: 1px solid #eee; }
        .student-item:hover { background: #f0f4f8; }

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
            <div class="btns" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <div>
                    <a href="../index.php" style="color:#3e9fe4; text-decoration:none; font-weight:bold;">⬅ Tableau de Bord</a>
                    <h3 style="color: #191633; margin-top: 5px; margin-bottom: 0;">Saisie et Recherche des Notes</h3>
                </div>
                
            </div>

            <?php if ($message): ?>
                <div style="padding: 10px; font-size: 10px; border-radius: 6px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <!-- FILTRE DE RECHERCHE DANS LE TABLEAU -->
            <div class="filter-card">
                <div style=" font-size: 10px; ">
                    <select id="selectTypeEval" style="font-size:11px;" onchange="filterPeriod()">
                        <option value="Examen Normal" <?= $selected_type_eval === 'Examen Normal' ? 'selected' : '' ?>>Examen Normal</option>
                        <option value="Session Rattrapage" <?= $selected_type_eval === 'Session Rattrapage' ? 'selected' : '' ?>>Session Rattrapage</option>
                    </select>
                    <input type="number" id="selectAnnee" value="<?= $selected_annee ?>" style="width: 80px; font-size:11px;" onchange="filterPeriod()">
                </div>

                <div>
                    <select id="selectMatiere" style="font-size:11px;" onchange="filterPeriod()">
                        <option value="0">Toutes les matières</option>
                        <?php foreach ($matieres as $m): ?>
                            <option value="<?= $m['id_matiere'] ?>" <?= $selected_matiere == $m['id_matiere'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($m['code_parcours']) ?> - <?= htmlspecialchars($m['nom_matiere']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <input type="text" id="searchInput" style="font-size:11px;" onkeyup="filterTable()" placeholder=" Recherche Étudiant, Matricule..." class="search-box">
                 <button class="btn-add" style="background: #4199fd; font-size: 12px;" onclick="openModalAdd()">➕ Ajouter Note</button>
                <button onclick="exportToExcel()" style="font-size:12px;" class="btn-excel">Exporter</button>
            </div>
        </div>

        <!-- TABLEAU DES NOTES SAISIES -->
        <div class="table-container">
            <table id="notesTable">
                <thead>
                    <tr>
                        <th>Matricule</th>
                        <th>Nom, Prénoms</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Matière</th>
                        <th>Type Examen</th>
                        <th>Note</th>
                        <th>Statut</th>
                        <th style="text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listes_notes)): ?>
                        <tr><td colspan="9" style="text-align:center;">Aucune note enregistrée pour ce filtre. Cliquez sur "Nouvelle Saisie" pour ajouter.</td></tr>
                    <?php else: ?>
                        <?php foreach ($listes_notes as $row): ?>
                            <?php $valNote = floatval($row['note']); ?>
                            <tr style=" font-size: 10px;">
                                <td><strong><?= htmlspecialchars($row['matricule']) ?></strong></td>
                                <td><?= htmlspecialchars($row['nom']) ?> <?= htmlspecialchars($row['prenom']) ?></td>
                                <td><strong><?= htmlspecialchars($row['code_parcours']) ?></strong></td>
                                <td><?= htmlspecialchars($row['niveau']) ?></td>
                                <td><strong><?= htmlspecialchars($row['nom_matiere']) ?></strong></td>
                                <td><?= htmlspecialchars($row['type_evaluation']) ?></td>
                                <td><strong><?= number_format($valNote, 2) ?></strong> </td>
                                <td style=" font-size: 10px;">
                                    <?php if ($valNote >= 10): ?>
                                        <span class="badge-status badge-acquis" style="font-size:11px;">Acquis</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-nonacquis" style="font-size:11px;">Non Acquis</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; font-size: 10px;">
                                    <button class="btn-edit" style=" font-size: 10px;" onclick='openModalEdit(<?= json_encode($row) ?>)'>Modifier</button>
                                    <a href="notes.php?action=delete&id_note=<?= $row['id_note'] ?>&type_evaluation=<?= urlencode($selected_type_eval) ?>&annee=<?= $selected_annee ?>&id_matiere=<?= $selected_matiere ?>" class="btn-delete" onclick="return confirm('Voulez-vous supprimer cette ligne ?')">Supprimer</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL DE SAISIE DE NOTE AVEC RECHERCHE DYNAMIQUE -->
    <div id="noteModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal()">&times;</span>
            <h3 id="modalTitle" style="color: #191633; margin-bottom: 15px; font-size: 14px;">Nouvelle Saisie de Note</h3>
            
            <form action="" method="POST" class="form-material" style=" font-size: 12px;">
                <input type="hidden" name="save_note" value="1">
                <input type="hidden" name="id_note" id="modal_id_note" value="0">
                <input type="hidden" name="id_etudiant" id="modal_id_etudiant" required>
                <input type="hidden" name="annee" value="<?= htmlspecialchars($selected_annee) ?>">

                <!-- RECHERCHE RECHERCHE DYNAMIQUE ETUDIANT -->
                <div style="margin-bottom: 12px; position: relative; font-size: 10px;">
                    <label style="display:block; font-weight:600;">Rechercher Étudiant (Nom / Matricule) :</label>
                    <input type="text" id="searchStudentInput" onkeyup="searchStudent()" placeholder="Tapez le nom ou matricule..." autocomplete="off" style="width:100%; padding:9px; border:1px solid #ccc; border-radius:5px; box-sizing:border-box;">
                    
                    <div id="studentSelectList" class="student-select-list">
                        <?php foreach ($etudiants as $et): ?>
                            <div class="student-item" onclick="selectStudent(<?= $et['id_etudiant'] ?>, '<?= htmlspecialchars($et['matricule'] . ' - ' . $et['nom'] . ' ' . $et['prenom']) ?>')">
                                <strong><?= htmlspecialchars($et['matricule']) ?></strong> - <?= htmlspecialchars($et['nom']) ?> <?= htmlspecialchars($et['prenom']) ?> (<?= htmlspecialchars($et['code_parcours']) ?>)
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Matière :</label>
                    <select name="id_matiere" id="modal_id_matiere" required style="width:100%; font-size: 10px; padding:9px; border-radius:5px; border:1px solid #ccc;">
                        <?php foreach ($matieres as $m): ?>
                            <option value="<?= $m['id_matiere'] ?>"><?= htmlspecialchars($m['code_parcours']) ?> - <?= htmlspecialchars($m['nom_matiere']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Type d'Examen :</label>
                    <select name="type_evaluation" id="modal_type_eval" required style="width:100%; padding:9px; border-radius:5px; border:1px solid #ccc; font-size: 11px;">
                        <option value="Examen Normal">Examen Normal</option>
                        <option value="Session Rattrapage">Session Rattrapage</option>
                    </select>
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display:block; font-weight:600;">Note / 20 :</label>
                    <input type="number" name="note" id="modal_note" min="0" max="20" step="0.25" required style="width:100%; padding:9px; border-radius:5px; border:1px solid #ccc; box-sizing:border-box;">
                </div>

                <button type="submit" style="background: #249fe6; color: white; border: none; padding: 10px 20px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold; font-size: 1rem;">
                    Enregistrer la Note
                </button>
            </form>
        </div>
    </div>

    <script>
        function filterPeriod() {
            let t = document.getElementById('selectTypeEval').value;
            let a = document.getElementById('selectAnnee').value;
            let m = document.getElementById('selectMatiere').value;
            window.location.href = `notes.php?type_evaluation=${encodeURIComponent(t)}&annee=${a}&id_matiere=${m}`;
        }

        // DYNAMIQUE RECHERCHE ETUDIANT IN MODAL
        function searchStudent() {
            let input = document.getElementById('searchStudentInput').value.toLowerCase();
            let list = document.getElementById('studentSelectList');
            let items = list.getElementsByClassName('student-item');

            if (input.trim() === '') {
                list.style.display = 'none';
                return;
            }

            list.style.display = 'block';
            for (let i = 0; i < items.length; i++) {
                let text = items[i].innerText.toLowerCase();
                items[i].style.display = text.includes(input) ? 'block' : 'none';
            }
        }

        function selectStudent(id, text) {
            document.getElementById('modal_id_etudiant').value = id;
            document.getElementById('searchStudentInput').value = text;
            document.getElementById('studentSelectList').style.display = 'none';
        }

        function openModalAdd() {
            document.getElementById('modalTitle').innerText = "Nouvelle Saisie de Note";
            document.getElementById('modal_id_note').value = 0;
            document.getElementById('modal_id_etudiant').value = '';
            document.getElementById('searchStudentInput').value = '';
            document.getElementById('modal_type_eval').value = '<?= htmlspecialchars($selected_type_eval) ?>';
            document.getElementById('modal_note').value = '';
            document.getElementById('noteModal').style.display = 'flex';
        }

        function openModalEdit(data) {
            document.getElementById('modalTitle').innerText = "Modifier la Note";
            document.getElementById('modal_id_note').value = data.id_note;
            document.getElementById('modal_id_etudiant').value = data.id_etudiant;
            document.getElementById('searchStudentInput').value = data.matricule + " - " + data.nom + " " + data.prenom;
            document.getElementById('modal_id_matiere').value = data.id_matiere;
            document.getElementById('modal_type_eval').value = data.type_evaluation;
            document.getElementById('modal_note').value = data.note;
            document.getElementById('noteModal').style.display = 'flex';
        }

        function closeModal() { document.getElementById('noteModal').style.display = 'none'; }
        window.onclick = function(e) { if (e.target == document.getElementById('noteModal')) closeModal(); }

        // FILTRE DU TABLEAU
        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let rows = document.querySelectorAll('#notesTable tbody tr');

            rows.forEach(row => {
                if (row.children.length < 9) return;
                let text = row.innerText.toLowerCase();
                row.style.display = text.includes(search) ? '' : 'none';
            });
        }

        // EXPORT EXCEL
        function exportToExcel() {
            let table = document.getElementById("notesTable");
            let rows = table.querySelectorAll("tr");
            let csv = [];
            let t = document.getElementById('selectTypeEval').value;
            let a = document.getElementById('selectAnnee').value;

            for (let i = 0; i < rows.length; i++) {
                if (rows[i].style.display === 'none') continue;
                let row = [], cols = rows[i].querySelectorAll("td, th");
                for (let j = 0; j < cols.length; j++) {
                    if (j === 8) continue; // Exclure la colonne action
                    let data = cols[j].innerText.replace(/(\r\n|\n|\r)/gm, "").replace(/;/g, ",");
                    row.push('"' + data.trim() + '"');
                }
                csv.push(row.join(";"));
            }

            let csvFile = new Blob(["\ufeff" + csv.join("\n")], { type: "text/csv;charset=utf-8;" });
            let downloadLink = document.createElement("a");
            downloadLink.download = `Notes_EMIT_${t}_${a}.csv`;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>

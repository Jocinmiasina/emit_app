<?php
require_once '../config/db.php';

$message = '';
$messageType = '';

// Filtres
$selected_annee = intval($_GET['annee'] ?? date('Y'));
$selected_club = intval($_GET['id_club'] ?? 0);

// Création de Club
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_new_club'])) {
    $nom_club = trim($_POST['nom_club']);
    $desc_club = trim($_POST['description'] ?? '');

    if (!empty($nom_club)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO clubs (nom_club, description) VALUES (:nom, :desc)");
            $stmt->execute([':nom' => $nom_club, ':desc' => $desc_club]);
            $message = "Club ajouté avec succés!";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Erreur : " . $e->getMessage();
            $messageType = "danger";
        }
    }
}

// CLUB (3 max par étudiant)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_membre'])) {
    $id_etudiant = intval($_POST['id_etudiant']);
    $id_club = intval($_POST['id_club']);
    $role = trim($_POST['role'] ?? 'Membre');
    $date_adhesion = $_POST['date_adhesion'] ?? date('Y-m-d');
    $annee = intval($_POST['annee']);
    $id_inscription = intval($_POST['id_inscription'] ?? 0);

    try {
        if ($id_inscription > 0) {
            // Modification
            $stmt = $pdo->prepare("UPDATE club_membres SET id_etudiant = :id_etudiant, id_club = :id_club, role = :role, date_adhesion = :date_adhesion, annee_academique = :annee WHERE id_inscription = :id");
            $stmt->execute([
                ':id_etudiant' => $id_etudiant,
                ':id_club' => $id_club,
                ':role' => $role,
                ':date_adhesion' => $date_adhesion,
                ':annee' => $annee,
                ':id' => $id_inscription
            ]);
            $message = "Membre modifié avec succès !";
            $messageType = "success";
        } else {
            // REGLE DES 3 CLUBS MAX
            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM club_membres WHERE id_etudiant = :id_etudiant AND annee_academique = :annee");
            $checkStmt->execute([':id_etudiant' => $id_etudiant, ':annee' => $annee]);
            $nb_clubs = $checkStmt->fetchColumn();

            if ($nb_clubs >= 3) {
                $message = "Vous ne pouvez pas enregistrer! 3 clubs max.. kox.";
                $messageType = "danger";
            } else {
                // Insertion
                $stmt = $pdo->prepare("INSERT INTO club_membres (id_etudiant, id_club, role, date_adhesion, annee_academique) VALUES (:id_etudiant, :id_club, :role, :date_adhesion, :annee)");
                $stmt->execute([
                    ':id_etudiant' => $id_etudiant,
                    ':id_club' => $id_club,
                    ':role' => $role,
                    ':date_adhesion' => $date_adhesion,
                    ':annee' => $annee
                ]);
                $message = "Membre ajouté au club avec succès !";
                $messageType = "success";
            }
        }
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
        $messageType = "danger";
    }
}

// Supprimer un membre du club
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id_inscription'])) {
    $id_del = intval($_GET['id_inscription']);
    $pdo->prepare("DELETE FROM club_membres WHERE id_inscription = ?")->execute([$id_del]);
    header("Location: clubs.php?annee=" . $selected_annee . "&id_club=" . $selected_club);
    exit;
}

// Données pour les listes déroulantes
$clubs = $pdo->query("SELECT * FROM clubs ORDER BY nom_club ASC")->fetchAll();
$etudiants = $pdo->query("SELECT e.id_etudiant, e.matricule, e.nom, e.prenom, p.code_parcours FROM etudiants e JOIN parcours p ON e.id_parcours = p.id_parcours ORDER BY e.nom ASC")->fetchAll();

// RECUPERATION DES MEMBRES DES CLUBS
$sql = "SELECT cm.id_inscription, cm.role, cm.date_adhesion, cm.annee_academique,
               e.id_etudiant, e.matricule, e.nom, e.prenom, e.niveau,
               p.code_parcours,
               c.id_club, c.nom_club
        FROM club_membres cm
        JOIN etudiants e ON cm.id_etudiant = e.id_etudiant
        JOIN parcours p ON e.id_parcours = p.id_parcours
        JOIN clubs c ON cm.id_club = c.id_club
        WHERE cm.annee_academique = :annee";

$params = [':annee' => $selected_annee];

if ($selected_club > 0) {
    $sql .= " AND cm.id_club = :id_club";
    $params[':id_club'] = $selected_club;
}

$sql .= " ORDER BY c.nom_club ASC, e.nom ASC, e.prenom ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listes_membres = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Clubs - EMIT</title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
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
        .btn-club { background: #3e9fe4; color: white; border: none; padding: 9px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .btn-club:hover { background: #2378da; }
        .btn-excel { background: #3e9fe4; color: white; border: none; padding: 9px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; }

        .table-container { background: #ffffff; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); flex: 1; overflow-y: auto; overflow-x: auto; margin-top: 10px; }
        table { width: 100%; border-collapse: collapse; text-align: left; white-space: nowrap; }
        thead th { position: sticky; top: 0; background: #191633; font-size: 12px; color: #ffffff; padding: 14px 15px; z-index: 10; }
        td { padding: 8px 10px; border-bottom: 1px solid #eee; font-size: 12px; }
        tr:hover { background: #eaf5fd; }

        .badge-role { padding: 4px 10px; border-radius: 15px; font-size: 0.8rem; font-weight: bold; background: #e0f2fe; color: #0369a1; }

        .btn-edit { padding: 5px 10px; border-radius: 4px; border: none; cursor: pointer; background: #3e9fe4; color: #fff; font-weight: bold; }
        .btn-delete { padding: 5px 10px; border-radius: 4px; border: none; cursor: pointer; background: #dc3545; color: #fff; font-weight: bold; text-decoration: none; }

        .filter-card button:hover { background: #1379c2 }
        tr td button:hover { background: #1379c2; }
        tr td a:hover { background: #a30d1c; }

        /* MODAL STYLES */
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(25, 22, 51, 0.6); display: none; justify-content: center; align-items: center; z-index: 1000; }
        .modal-content { background: #ffffff; padding: 25px; border-radius: 12px; width: 90%; max-width: 480px; position: relative; }
        .close-btn { position: absolute; top: 15px; right: 20px; font-size: 1.5rem; cursor: pointer; color: #888; }
        
        .student-select-list { max-height: 150px; overflow-y: auto; border: 1px solid #ccc; border-radius: 5px; margin-top: 5px; display: none; }
        .student-item { padding: 8px; cursor: pointer; border-bottom: 1px solid #eee; }
        .student-item:hover { background: #f0f4f8; }

        /* Form material */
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
        .form-material input:focus, .form-material select:focus {
            border-color: #3e9fe4;
            box-shadow: 0 0 0 1px #3e9fe4;
        }
    </style>
</head>
<body>

    <div class="main-wrapper">
        <div class="sticky-header-container">
            <div class="btns" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <div>
                    <a href="../index.php" style="color:#3e9fe4; text-decoration:none; font-weight:bold;">⬅ Tableau de Bord</a>
                    <h2 style="color: #191633; margin-top: 5px; margin-bottom: 0;">Gestion des Clubs et Membres</h2>
                </div>
                
                <div>
                    <button class="btn-club" style="font-size: 12px;" onclick="openModalClub()">➕ Club</button>
                    <button class="btn-add" style="background: #4199fd; font-size: 12px;" onclick="openModalAddMembre()">➕ Un(e) Membre</button>
                </div>
            </div>

            <?php if ($message): ?>
                <div style="padding: 10px; font-size: 10px; border-radius: 6px; margin-bottom: 10px; background: <?= $messageType === 'success' ? '#d4edda' : '#f8d7da' ?>; color: <?= $messageType === 'success' ? '#155724' : '#721c24' ?>;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <!-- FILTRE DE RECHERCHE -->
            <div class="filter-card">
                <div>
                    
                    <input type="number" id="selectAnnee" value="<?= $selected_annee ?>" style="width: 90px; font-size:11px;" onchange="filterPeriod()">
                </div>

                <div>
                   
                    <select id="selectClub" style="font-size:11px;" onchange="filterPeriod()">
                        <option value="0">Tous les Clubs</option>
                        <?php foreach ($clubs as $c): ?>
                            <option value="<?= $c['id_club'] ?>" <?= $selected_club == $c['id_club'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['nom_club']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <input type="text" id="searchInput" style="font-size:11px;" onkeyup="filterTable()" placeholder="Recherche Étudiant, Club, Matricule..." class="search-box">

                <button onclick="exportToExcel()" style="font-size:12px;" class="btn-excel">Exporter</button>
            </div>
        </div>

        <!-- TABLEAU DES MEMBRES -->
        <div class="table-container">
            <table id="clubsTable">
                <thead>
                    <tr>
                        <th>Club</th>
                        <th>Matricule</th>
                        <th>Nom, Prénoms</th>
                        <th>Parcours</th>
                        <th>Niveau</th>
                        <th>Rôle au sein du Club</th>
                        <th>Date d'Adhésion</th>
                        <th style="text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listes_membres)): ?>
                        <tr><td colspan="8" style="text-align:center;">Aucun membre inscrit dans ce filtre.</td></tr>
                    <?php else: ?>
                        <?php foreach ($listes_membres as $row): ?>
                            <tr style="font-size: 11px;">
                                <td><strong style="color: #3e9fe4;"><?= htmlspecialchars($row['nom_club']) ?></strong></td>
                                <td><strong><?= htmlspecialchars($row['matricule']) ?></strong></td>
                                <td><?= htmlspecialchars($row['nom']) ?> <?= htmlspecialchars($row['prenom']) ?></td>
                                <td><strong><?= htmlspecialchars($row['code_parcours']) ?></strong></td>
                                <td><?= htmlspecialchars($row['niveau']) ?></td>
                                <td><span class="badge-role"><?= htmlspecialchars($row['role']) ?></span></td>
                                <td><?= date('d/m/Y', strtotime($row['date_adhesion'])) ?></td>
                                <td style="text-align: center;">
                                    <button class="btn-edit" style="font-size: 10px;" onclick='openModalEdit(<?= json_encode($row) ?>)'>Modifier</button>
                                    <a href="clubs.php?action=delete&id_inscription=<?= $row['id_inscription'] ?>&annee=<?= $selected_annee ?>&id_club=<?= $selected_club ?>" class="btn-delete" onclick="return confirm('Voulez-vous désinscrire cet étudiant du club ?')">Désinscrire</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL 1: INSCRIPTION D'UN MEMBRE -->
    <div id="membreModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal('membreModal')">&times;</span>
            <h3 id="modalTitle" style="color: #191633; margin-bottom: 15px; font-size: 14px;">Inscrire un  dans un Club</h3>
            
            <form action="" method="POST" class="form-material" style="font-size: 12px;">
                <input type="hidden" name="save_membre" value="1">
                <input type="hidden" name="id_inscription" id="modal_id_inscription" value="0">
                <input type="hidden" name="id_etudiant" id="modal_id_etudiant" required>
                <input type="hidden" name="annee" value="<?= htmlspecialchars($selected_annee) ?>">

                <!-- RECHERCHE ETUDIANT -->
                <div style="margin-bottom: 12px; position: relative;">
                    <label style="display:block; font-weight:600;">Rechercher Étudiant (Nom / Matricule) :</label>
                    <input type="text" id="searchStudentInput" onkeyup="searchStudent()" placeholder="Tapez le nom ou matricule..." autocomplete="off">
                    
                    <div id="studentSelectList" class="student-select-list">
                        <?php foreach ($etudiants as $et): ?>
                            <div class="student-item" onclick="selectStudent(<?= $et['id_etudiant'] ?>, '<?= htmlspecialchars($et['matricule'] . ' - ' . $et['nom'] . ' ' . $et['prenom']) ?>')">
                                <strong><?= htmlspecialchars($et['matricule']) ?></strong> - <?= htmlspecialchars($et['nom']) ?> <?= htmlspecialchars($et['prenom']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Choisir le Club :</label>
                    <select name="id_club" id="modal_id_club" required>
                        <?php foreach ($clubs as $c): ?>
                            <option value="<?= $c['id_club'] ?>"><?= htmlspecialchars($c['nom_club']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Rôle au sein du Club :</label>
                    <select name="role" id="modal_role">
                        <option value="Membre Simple">Membre Simple</option>
                        <option value="Président">Président(e)</option>
                        <option value="Vice-Président">Vice-Président(e)</option>
                        <option value="Secrétaire">Secrétaire</option>
                        <option value="Trésorier">Trésorier(e)</option>
                        <option value="Trésorier">Logistique</option>
                        <option value="Responsable Com">Responsable Communication</option>
                    </select>
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display:block; font-weight:600;">Date d'Adhésion :</label>
                    <input type="date" name="date_adhesion" id="modal_date_adhesion" value="<?= date('Y-m-d') ?>" required>
                </div>

                <button type="submit" style="background: #249fe6; color: white; border: none; padding: 10px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold;">
                    Enregistrer l'Inscription
                </button>
            </form>
        </div>
    </div>

    <!-- MODAL 2: AJOUTER UN CLUB  -->
    <div id="clubModal" class="modal-overlay">
        <div class="modal-content">
            <span class="close-btn" onclick="closeModal('clubModal')">&times;</span>
            <h3 style="color: #191633; margin-bottom: 15px; font-size: 14px;">Créer un étudiant Nouveau Club</h3>
            
            <form action="" method="POST" class="form-material" style="font-size: 12px;">
                <input type="hidden" name="save_new_club" value="1">

                <div style="margin-bottom: 12px;">
                    <label style="display:block; font-weight:600;">Nom du Club :</label>
                    <input type="text" name="nom_club" placeholder="Club ROBOTIQUE, Club ROBOT..." required>
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display:block; font-weight:600;">Description :</label>
                    <input type="text" name="description" placeholder="...">
                </div>

                <button type="submit" style="background: #3e9fe4; color: white; border: none; padding: 10px; border-radius: 6px; cursor: pointer; width: 100%; font-weight: bold;">
                    Créer le Club
                </button>
            </form>
        </div>
    </div>

    <script>
        function filterPeriod() {
            let a = document.getElementById('selectAnnee').value;
            let c = document.getElementById('selectClub').value;
            window.location.href = `clubs.php?annee=${a}&id_club=${c}`;
        }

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

        function openModalAddMembre() {
            document.getElementById('modalTitle').innerText = "Inscrire un Mpianatra dans un Club";
            document.getElementById('modal_id_inscription').value = 0;
            document.getElementById('modal_id_etudiant').value = '';
            document.getElementById('searchStudentInput').value = '';
            document.getElementById('modal_role').value = 'Membre Simple';
            document.getElementById('membreModal').style.display = 'flex';
        }

        function openModalEdit(data) {
            document.getElementById('modalTitle').innerText = "Modifier l'inscription du membre";
            document.getElementById('modal_id_inscription').value = data.id_inscription;
            document.getElementById('modal_id_etudiant').value = data.id_etudiant;
            document.getElementById('searchStudentInput').value = data.matricule + " - " + data.nom + " " + data.prenom;
            document.getElementById('modal_id_club').value = data.id_club;
            document.getElementById('modal_role').value = data.role;
            document.getElementById('modal_date_adhesion').value = data.date_adhesion;
            document.getElementById('membreModal').style.display = 'flex';
        }

        function openModalClub() {
            document.getElementById('clubModal').style.display = 'flex';
        }

        function closeModal(modalId) { 
            document.getElementById(modalId).style.display = 'none'; 
        }

        window.onclick = function(e) { 
            if (e.target.classList.contains('modal-overlay')) {
                e.target.style.display = 'none';
            }
        }

        function filterTable() {
            let search = document.getElementById('searchInput').value.toLowerCase();
            let rows = document.querySelectorAll('#clubsTable tbody tr');

            rows.forEach(row => {
                if (row.children.length < 8) return;
                let text = row.innerText.toLowerCase();
                row.style.display = text.includes(search) ? '' : 'none';
            });
        }

        function exportToExcel() {
            let table = document.getElementById("clubsTable");
            let rows = table.querySelectorAll("tr");
            let csv = [];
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
            downloadLink.download = `Membres_Clubs_EMIT_${a}.csv`;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
    </script>
</body>
</html>
<?php
require_once '../config/db.php';

// Vérifiez si un identifiant est présent dans l'URL.
if (!isset($_GET['id']) || empty($_GET['id'])) {
    die("ID d'étudiant introuvable.");
}

$id_etudiant = intval($_GET['id']);

// Toutes les données concernant l'élève ont été récupérées.
$stmt = $pdo->prepare("
    SELECT e.*, p.code_parcours, p.nom_parcours 
    FROM etudiants_digitalisation e 
    LEFT JOIN parcours p ON e.id_parcours = p.id_parcours 
    WHERE e.id_etudiant = ?
");
$stmt->execute([$id_etudiant]);
$etudiant = $stmt->fetch();

if (!$etudiant) {
    die("Étudiant introuvable dans la base de données.");
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche Étudiant - <?= htmlspecialchars($etudiant['nom'] . ' ' . $etudiant['prenom']) ?></title>
    <link rel="icon" type="image/png" href="image/Logo EMIT.png">
    
    <!-- Librarie Excel pour Exporter -->
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }
        body {
            background-color: #f4f6f9;
            margin: 0;
            padding: 20px;
        }

        /* Top Bar actions (Print / Exporter / Close) */
        .no-print-bar {
            max-width: 800px;
            margin: 0 auto 15px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn-group {
            display: flex;
            gap: 10px;
        }
        .btn-action {
            padding: 8px 16px;
            background: #3e9fe4;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            font-weight: bold;
            font-size: 13px;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .btn-action:hover {
            opacity: 0.9;
        }
        .btn-excel { background: #28a745; }
        .btn-close { background: #41a3f8; }

        /* LAYOUT FICHE */
        .fiche-container {
            max-width: 800px;
            background: #ffffff;
            margin: 0 auto;
            padding: 40px;
            border: 1px solid #ccc;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            position: relative;
        }

        .header-section {
            display: flex;
            gap: 25px;
            margin-bottom: 25px;
            align-items: flex-start;
        }

        .photo-box {
            width: 150px;
            height: 170px;
            border: 2px solid #191633;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background-color: #fcfcfc;
        }
        .photo-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .info-top {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .field-row {
            display: flex;
            margin-bottom: 6px;
            font-size: 14px;
            line-height: 1.4;
        }

        .field-label {
            font-weight: bold;
            color: #000;
            white-space: nowrap;
        }

        .field-value {
            color: #111;
            margin-left: 6px;
        }

        .right-side {
            min-width: 160px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .section-gap {
            margin-top: 15px;
        }

        @media print {
    /*  */
    @page {
        margin: 0; /*  */
    }
    
    body {
        margin: 1.5cm; /*  */
        background: #fff;
        padding: 0;
    }

    /*  */
    .no-print-bar { 
        display: none !important; 
    }

    .fiche-container { 
        border: none; 
        box-shadow: none; 
        padding: 0; 
        width: 100%; 
    }
}

        /* MEDIA PRINT PDF */
        @media print {
            body { background: #fff; padding: 0; }
            .no-print-bar { display: none !important; }
            .fiche-container { border: none; box-shadow: none; padding: 10px; width: 100%; }
        }
    </style>
</head>
<body>

    <div class="no-print-bar" style="font-size: 12px;">
        <a href="javascript:window.close()" class="btn-action btn-close">← Retour</a>
        <div class="btn-group">
            
            <button onclick="window.print()" class="btn-action">Imprimer PDF</button>
        </div>
    </div>

    <div class="fiche-container" id="ficheContent">
        <!-- EN HAUT PHOTO, NOM, PARCOURS -->
        <div class="header-section">
            <div>
                <div class="photo-box">
                    <img src="../uploads/<?= htmlspecialchars(!empty($etudiant['photo_url']) ? $etudiant['photo_url'] : 'default.png') ?>" 
                         alt="Photo" 
                         onerror="this.src='../uploads/default.png';">
                </div>
                <div class="field-row" style="margin-top: 12px;">
                    <span class="field-label">N° d'inscription :</span>
                    <span class="field-value"><strong><?= htmlspecialchars($etudiant['num_inscription']) ?></strong></span>
                </div>
            </div>

            <div class="info-top">
                <div class="field-row">
                    <span class="field-label">Nom et prénom :</span>
                    <span class="field-value"><strong><?= htmlspecialchars($etudiant['nom'] . ' ' . $etudiant['prenom']) ?></strong></span>
                </div>
                <div class="field-row">
                    <span class="field-label">Sexe :</span>
                    <span class="field-value"><?= htmlspecialchars($etudiant['sexe']) ?></span>
                </div>
                <div class="field-row">
                    <span class="field-label">Date de naissance :</span>
                    <span class="field-value"><?= $etudiant['date_naissance'] ? date('d/m/Y', strtotime($etudiant['date_naissance'])) : '' ?></span>
                </div>
                <div class="field-row">
                    <span class="field-label">Adresse :</span>
                    <span class="field-value"><?= htmlspecialchars($etudiant['adresse_exacte'] ?? '') ?></span>
                </div>
                <div class="field-row">
                    <span class="field-label">Contact :</span>
                    <span class="field-value"><?= htmlspecialchars($etudiant['telephone'] ?? '') ?></span>
                </div>
                <div class="field-row">
                    <span class="field-label">E-mail :</span>
                    <span class="field-value"><?= htmlspecialchars($etudiant['email'] ?? '') ?></span>
                </div>
            </div>

            <div class="right-side">
                <div class="field-row">
                    <span class="field-label">Domaine :</span>
                    <span class="field-value"><strong><?= htmlspecialchars($etudiant['code_parcours'] ?? '') ?></strong></span>
                </div>
                <div class="field-row">
                    <span class="field-label">Niveau :</span>
                    <span class="field-value"><strong><?= htmlspecialchars($etudiant['niveau']) ?></strong></span>
                </div>
            </div>
        </div>

        <!-- CREATION CIN -->
        <div class="section-gap">
            <div class="field-row">
                <span class="field-label">CIN :</span>
                <span class="field-value"><?= htmlspecialchars($etudiant['cin'] ?? '') ?></span>
            </div>
            <div class="field-row">
                <span class="field-label">Date de délivrance :</span>
                <span class="field-value"><?= $etudiant['date_delivrance'] ? date('d/m/Y', strtotime($etudiant['date_delivrance'])) : '' ?></span>
            </div>
            <div class="field-row">
                <span class="field-label">Lieu de délivrance :</span>
                <span class="field-value"><?= htmlspecialchars($etudiant['lieu_delivrance'] ?? '') ?></span>
            </div>
            <div class="field-row">
                <span class="field-label">Nationalité :</span>
                <span class="field-value"><?= htmlspecialchars($etudiant['nationalite'] ?? 'Malagasy') ?></span>
            </div>
        </div>

        <!-- BACCALAUREAT -->
        <div class="section-gap" style="margin-top: 25px;">
            <div class="field-row">
                <span class="field-label" style="text-decoration: underline;">Série Bacc</span>
                <span class="field-label">:</span>
                <span class="field-value"><?= htmlspecialchars($etudiant['serie_bacc'] ?? '') ?></span>
            </div>
            <div class="field-row">
                <span class="field-label" style="text-decoration: underline;">Date de Bacc</span>
                <span class="field-label">:</span>
                <span class="field-value"><?= htmlspecialchars($etudiant['date_bacc'] ?? '') ?></span>
            </div>
        </div>

        <!-- PARENT et SCOLARITE -->
        <div class="section-gap" style="margin-top: 35px;">
            <div class="field-row">
                <span class="field-label">Nom parent / Tuteur :</span>
                <span class="field-value"><?= htmlspecialchars($etudiant['nom_parent'] ?? '') ?></span>
            </div>
            <div class="field-row" style="margin-top: 8px;">
                <span class="field-label">Frais de scolarité :</span>
                <span class="field-value"><?= number_format($etudiant['frais_scolarite'] ?? 0, 0, ',', ' ') ?> Ariary</span>
            </div>
        </div>
    </div>

    <!-- SCRIPT EXPORTER EXCEL -->
    <script>
        function exportFicheExcel() {
            let data = [
                ["CHAMP", "VALEUR"],
                ["N° Inscription", "<?= addslashes($etudiant['num_inscription']) ?>"],
                ["Nom et Prénom", "<?= addslashes($etudiant['nom'] . ' ' . $etudiant['prenom']) ?>"],
                ["Sexe", "<?= addslashes($etudiant['sexe']) ?>"],
                ["Date de Naissance", "<?= $etudiant['date_naissance'] ?>"],
                ["Adresse", "<?= addslashes($etudiant['adresse_exacte']) ?>"],
                ["Contact", "<?= addslashes($etudiant['telephone']) ?>"],
                ["E-mail", "<?= addslashes($etudiant['email']) ?>"],
                ["Domaine / Parcours", "<?= addslashes($etudiant['code_parcours']) ?>"],
                ["Niveau", "<?= addslashes($etudiant['niveau']) ?>"],
                ["CIN", "<?= addslashes($etudiant['cin']) ?>"],
                ["Date Délivrance CIN", "<?= $etudiant['date_delivrance'] ?>"],
                ["Lieu Délivrance CIN", "<?= addslashes($etudiant['lieu_delivrance']) ?>"],
                ["Nationalité", "<?= addslashes($etudiant['nationalite']) ?>"],
                ["Série Bacc", "<?= addslashes($etudiant['serie_bacc']) ?>"],
                ["Année Bacc", "<?= addslashes($etudiant['date_bacc']) ?>"],
                ["Nom Parent / Tuteur", "<?= addslashes($etudiant['nom_parent']) ?>"],
                ["Frais de Scolarité", "<?= $etudiant['frais_scolarite'] ?> Ar"]
            ];

            let ws = XLSX.utils.aoa_to_sheet(data);
            let wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, "Fiche_Etudiant");

            XLSX.writeFile(wb, "Fiche_Etudiant_<?= preg_replace('/[^a-zA-Z0-9]/', '_', $etudiant['num_inscription']) ?>.xlsx");
        }
    </script>
</body>
</html>
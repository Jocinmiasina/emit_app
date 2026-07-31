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
            document.getElementById('modal_montant').value = 100000;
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
            downloadLink.download = `Suivi_Ecolage_Tranches_EMIT_${a}.csv`;
            downloadLink.href = window.URL.createObjectURL(csvFile);
            downloadLink.style.display = "none";
            document.body.appendChild(downloadLink);
            downloadLink.click();
            document.body.removeChild(downloadLink);
        }
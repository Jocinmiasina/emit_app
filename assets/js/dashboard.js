// Function mba hanokafana sy hanakana Modal
function openModal() {
    const modal = document.getElementById('studentModal');
    if (modal) modal.style.display = 'flex';
}

function closeModal() {
    const modal = document.getElementById('studentModal');
    if (modal) modal.style.display = 'none';
}

window.onclick = function(e) {
    const modal = document.getElementById('studentModal');
    if (e.target === modal) closeModal();
};

// Toggle Dark Mode
function toggleDarkMode() {
    document.body.classList.toggle('dark-mode');
    const btn = document.getElementById('darkModeBtn');
    if (btn) {
        if (document.body.classList.contains('dark-mode')) {
            btn.innerHTML = 'Dark Mode ☀';
            btn.style.background = '#2ac6ec';
            btn.style.color = '#0f1836';
        } else {
            btn.innerHTML = 'Dark Mode ❄';
            btn.style.background = '#191633';
            btn.style.color = '#fff';
        }
    }
}

// Global initialization Chart
function initDashboardCharts(config) {
    Chart.defaults.font.size = 11;

    // 1. Bar Chart: Licence
    const ctxLicence = document.getElementById('licenceChart')?.getContext('2d');
    if (ctxLicence) {
        new Chart(ctxLicence, {
            type: 'bar',
            data: {
                labels: ['L1', 'L2', 'L3'],
                datasets: [
                    { label: 'AES', data: config.dataAES, backgroundColor: '#3e9fe4', borderRadius: 3, barPercentage: 0.4 },
                    { label: 'ICM', data: config.dataICM, backgroundColor: '#28a745', borderRadius: 3, barPercentage: 0.4 }
                ]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }

    // 2. Doughnut Chart: Matériels
    const ctxMateriel = document.getElementById('materielChart')?.getContext('2d');
    if (ctxMateriel) {
        new Chart(ctxMateriel, {
            type: 'doughnut',
            data: {
                labels: ['Bon', 'Moyen', 'En panne', 'Hors service'],
                datasets: [{
                    data: config.statMateriel,
                    backgroundColor: ['#28a745', '#ffc107', '#fd7e14', '#dc3545']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });
    }

    // 3. Pie Chart: WiFi
    const ctxWifi = document.getElementById('wifiChart')?.getContext('2d');
    if (ctxWifi) {
        new Chart(ctxWifi, {
            type: 'pie',
            data: {
                labels: ['Payé', 'En Retard'],
                datasets: [{ data: [75, 25], backgroundColor: ['#17a2b8', '#dc3545'] }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
        });
    }

    // 4. Bar Chart: Tranches
    const ctxTranche = document.getElementById('trancheChart')?.getContext('2d');
    if (ctxTranche) {
        new Chart(ctxTranche, {
            type: 'bar',
            data: {
                labels: ['Tranche 1', 'Tranche 2', 'Tranche 3'],
                datasets: [{
                    label: 'Payés (%)',
                    data: [90, 60, 30],
                    backgroundColor: '#6f42c1',
                    borderRadius: 3,
                    barPercentage: 0.4
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, max: 100 } } }
        });
    }
}
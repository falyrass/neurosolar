/**
 * script.js
 * Logique dashboard : fetch des données, rendus Chart.js et gestion des alertes.
 */

'use strict';

// Configuration
const CONFIG = {
    REFRESH_INTERVAL_MS : 3600 * 1000,   // 1 heure automatique
    DEMO_REFRESH_MS     : 5 * 60 * 1000, // 5 min pour le mode démo
    CHART_ANIMATION_MS  : 900,
    ENDPOINTS: {
        predict : 'predict.php',
        data    : 'data.php?hours=24',
    },
};

// ── Références DOM ─────────────────────────────────────────
const DOM = {
    loadingOverlay    : document.getElementById('loading-overlay'),
    alertBanner       : document.getElementById('alert-banner'),
    alertBannerText   : document.getElementById('alert-banner-text'),
    statPower         : document.getElementById('stat-power'),
    statBattery       : document.getElementById('stat-battery'),
    statIrr           : document.getElementById('stat-irradiance'),
    statTemp          : document.getElementById('stat-temperature'),
    statTrend         : document.getElementById('stat-trend'),
    gaugePercent      : document.getElementById('gauge-percent'),
    gaugeFill         : document.getElementById('gauge-fill'),
    battAction        : document.getElementById('batt-action'),
    battCapacity      : document.getElementById('batt-capacity'),
    battNet           : document.getElementById('batt-net'),
    alertsList        : document.getElementById('alerts-list'),
    tableBody         : document.getElementById('sensor-table-body'),
    lastUpdateTime    : document.getElementById('last-update-time'),
    seasonBadge       : document.getElementById('season-badge'),
};

// ── Instances Chart.js ─────────────────────────────────────
let chartReal     = null;
let chartForecast = null;

// Graphiques

/**
 * Crée le gradient ambre pour le graphique de production réelle.
 */
function createAmberGradient(ctx, chartArea) {
    const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
    gradient.addColorStop(0,   'rgba(245, 158, 11, 0.5)');
    gradient.addColorStop(0.6, 'rgba(245, 158, 11, 0.1)');
    gradient.addColorStop(1,   'rgba(245, 158, 11, 0.0)');
    return gradient;
}

/**
 * Crée le gradient violet pour les prévisions LSTM.
 */
function createForecastGradient(ctx, chartArea) {
    const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
    gradient.addColorStop(0,   'rgba(99, 102, 241, 0.45)');
    gradient.addColorStop(0.6, 'rgba(99, 102, 241, 0.08)');
    gradient.addColorStop(1,   'rgba(99, 102, 241, 0.0)');
    return gradient;
}

/** Options communes Chart.js */
function getChartOptions(yLabel = 'Puissance (kW)') {
    return {
        responsive       : true,
        maintainAspectRatio: false,
        animation        : { duration: CONFIG.CHART_ANIMATION_MS, easing: 'easeInOutQuart' },
        interaction      : { mode: 'index', intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor : 'rgba(17, 24, 39, 0.95)',
                borderColor     : 'rgba(245, 158, 11, 0.3)',
                borderWidth     : 1,
                titleColor      : '#f9fafb',
                bodyColor       : '#9ca3af',
                padding         : 10,
                callbacks: {
                    label: (ctx) => ` ${ctx.parsed.y.toFixed(2)} kW`,
                },
            },
        },
        scales: {
            x: {
                grid        : { color: 'rgba(255,255,255,0.04)', drawBorder: false },
                ticks: {
                    color       : '#6b7280',
                    font        : { size: 10, family: 'Inter' },
                    maxTicksLimit: 8,
                    maxRotation : 0,
                },
            },
            y: {
                grid        : { color: 'rgba(255,255,255,0.05)', drawBorder: false },
                ticks: {
                    color       : '#6b7280',
                    font        : { size: 10, family: 'Inter' },
                    callback    : (v) => `${v.toFixed(1)}`,
                },
                title: {
                    display : false,
                },
                min: 0,
            },
        },
    };
}

/** Initialise le graphique de production réelle (24h) */
function initRealChart() {
    const ctx = document.getElementById('chart-real').getContext('2d');
    chartReal = new Chart(ctx, {
        type: 'line',
        data: {
            labels  : [],
            datasets: [{
                label          : 'Production réelle (kW)',
                data           : [],
                borderColor    : '#f59e0b',
                borderWidth    : 2,
                pointRadius    : 3,
                pointHoverRadius: 5,
                pointBackgroundColor: '#f59e0b',
                tension        : 0.4,
                fill           : true,
                backgroundColor: (ctx) => {
                    const chart = ctx.chart;
                    if (!chart.chartArea) return 'transparent';
                    return createAmberGradient(chart.ctx, chart.chartArea);
                },
            }],
        },
        options: getChartOptions('Puissance (kW)'),
    });
}

/** Initialise le graphique de prévision LSTM (48h) */
function initForecastChart() {
    const ctx = document.getElementById('chart-forecast').getContext('2d');
    chartForecast = new Chart(ctx, {
        type: 'line',
        data: {
            labels  : [],
            datasets: [{
                label          : 'Prévision LSTM (kW)',
                data           : [],
                borderColor    : '#818cf8',
                borderWidth    : 2,
                pointRadius    : 2,
                pointHoverRadius: 5,
                pointBackgroundColor: '#818cf8',
                tension        : 0.4,
                fill           : true,
                borderDash     : [],
                backgroundColor: (ctx) => {
                    const chart = ctx.chart;
                    if (!chart.chartArea) return 'transparent';
                    return createForecastGradient(chart.ctx, chart.chartArea);
                },
            }],
        },
        options: getChartOptions('Prévision (kW)'),
    });
}

// ════════════════════════════════════════════════════════════
//  JAUGE BATTERIE SVG
// ════════════════════════════════════════════════════════════

/**
 * updateBatteryGauge() — Met à jour la jauge SVG demi-cercle
 * ─────────────────────────────────────────────────────────────
 * La jauge utilise un arc SVG avec stroke-dasharray/dashoffset.
 * Longueur totale de l'arc = 251.2 (π × r × demi-cercle, r=80).
 */
function updateBatteryGauge(level) {
    const TOTAL_LENGTH = 251.2;
    const clampedLevel = Math.max(0, Math.min(100, level));
    const offset       = TOTAL_LENGTH - (TOTAL_LENGTH * clampedLevel / 100);

    // Couleur selon le niveau
    let color;
    if      (clampedLevel >= 70) color = '#10b981'; // vert
    else if (clampedLevel >= 40) color = '#f59e0b'; // ambre
    else if (clampedLevel >= 20) color = '#fb923c'; // orange
    else                         color = '#ef4444'; // rouge

    // Animation via CSS transition définie dans style.css
    DOM.gaugeFill.style.strokeDashoffset = offset;
    DOM.gaugeFill.style.stroke           = color;
    DOM.gaugePercent.textContent         = Math.round(clampedLevel) + '%';
    DOM.gaugePercent.style.color         = color;
}

// Alertes

/**
 * updateAlertBanner() — Affiche/masque la bande d'alerte en haut
 */
function updateAlertBanner(alertType, message) {
    if (alertType === 'cyclone' || alertType === 'vigilance') {
        DOM.alertBanner.className = `alert-banner active ${alertType === 'cyclone' ? 'cyclone' : 'nuages'}`;
        DOM.alertBannerText.textContent = message;
    } else {
        DOM.alertBanner.className = 'alert-banner';
    }
}

/**
 * updateAlertsList() — Met à jour le panneau d'alertes météo
 */
function updateAlertsList(predictData, dataResponse) {
    if (!DOM.alertsList) return;
    DOM.alertsList.innerHTML = '';

    const alerts = [];

    // Alerte cyclone / météo depuis predict.php
    if (predictData.cyclone_active) {
        alerts.push({
            type    : 'danger',
            icon    : '🌀',
            titre   : `Alerte cyclone — Niveau ${predictData.risk_level.toUpperCase()}`,
            texte   : predictData.alert,
            heure   : formatTime(new Date()),
        });
    } else if (predictData.alert_type === 'vigilance') {
        alerts.push({
            type  : 'warning',
            icon  : '⚠️',
            titre : 'Vigilance météo — Saison cyclonique',
            texte : predictData.alert,
            heure : formatTime(new Date()),
        });
    }

    // Alerte batterie faible
    if (predictData.battery_level < 20) {
        alerts.push({
            type  : 'danger',
            icon  : '🔋',
            titre : 'Batterie critique',
            texte : `Niveau batterie à ${predictData.battery_level}%. Réduire la consommation immédiatement.`,
            heure : formatTime(new Date()),
        });
    } else if (predictData.battery_level < 40) {
        alerts.push({
            type  : 'warning',
            icon  : '🔋',
            titre : 'Batterie faible',
            texte : `Niveau batterie à ${predictData.battery_level}%. Surveillance recommandée.`,
            heure : formatTime(new Date()),
        });
    }

    // Production nulle en journée
    const hour = new Date().getHours();
    if (hour >= 9 && hour <= 15 && (dataResponse?.actuelle?.puissance ?? 0) < 0.1) {
        alerts.push({
            type  : 'warning',
            icon  : '☁️',
            titre : 'Production anormalement faible',
            texte : 'Couverture nuageuse importante détectée malgré une heure d\'ensoleillement théorique.',
            heure : formatTime(new Date()),
        });
    }

    // Pas d'alertes → statut OK
    if (alerts.length === 0) {
        alerts.push({
            type  : 'ok',
            icon  : '✅',
            titre : 'Système opérationnel',
            texte : `Installation fonctionnelle. Saison ${predictData.stats.season}. Prochaine mise à jour dans 1h.`,
            heure : formatTime(new Date()),
        });

        if (predictData.stats.total_energy_48h > 0) {
            alerts.push({
                type  : 'info',
                icon  : '📊',
                titre : 'Prévision 48h disponible',
                texte : `Énergie prévue : ${predictData.stats.total_energy_48h.toFixed(1)} kWh. Pic à ${predictData.stats.max_power_kw.toFixed(1)} kW.`,
                heure : formatTime(new Date()),
            });
        }
    }

    alerts.forEach(a => {
        const div = document.createElement('div');
        div.className = `alert-item ${a.type}`;
        div.innerHTML = `
            <div class="alert-item-icon">${a.icon}</div>
            <div class="alert-item-content">
                <div class="alert-item-title">${a.titre}</div>
                <div class="alert-item-text">${a.texte}</div>
                <div class="alert-item-time">🕐 ${a.heure}</div>
            </div>
        `;
        DOM.alertsList.appendChild(div);
    });
}

// ════════════════════════════════════════════════════════════
//  MISE À JOUR DE L'INTERFACE
// ════════════════════════════════════════════════════════════

/** Met à jour les cartes de statistiques */
function updateStatCards(actuelle, predictData) {
    if (!actuelle) return;

    // Puissance actuelle
    if (DOM.statPower) {
        DOM.statPower.textContent = (actuelle.puissance ?? 0).toFixed(2) + ' kW';
    }
    // Batterie
    if (DOM.statBattery) {
        DOM.statBattery.textContent = Math.round(predictData.battery_level ?? 0) + '%';
    }
    // Ensoleillement
    if (DOM.statIrr) {
        DOM.statIrr.textContent = Math.round(actuelle.ensoleillement ?? 0) + ' W/m²';
    }
    // Température
    if (DOM.statTemp) {
        DOM.statTemp.textContent = (actuelle.temperature ?? 0).toFixed(1) + '°C';
    }
    // Tendance production
    if (DOM.statTrend) {
        const net = predictData.net_power_kw ?? 0;
        if (net > 0.2) {
            DOM.statTrend.textContent = `↑ +${net.toFixed(1)} kW`;
            DOM.statTrend.className   = 'stat-trend up';
        } else if (net < -0.2) {
            DOM.statTrend.textContent = `↓ ${net.toFixed(1)} kW`;
            DOM.statTrend.className   = 'stat-trend down';
        } else {
            DOM.statTrend.textContent = `≈ Équilibre`;
            DOM.statTrend.className   = 'stat-trend neutral';
        }
    }
    // Badge saison
    if (DOM.seasonBadge) {
        DOM.seasonBadge.textContent = '🌤️ Saison ' + (predictData.stats?.season ?? '');
    }
}

/** Met à jour le panneau batterie */
function updateBatteryPanel(predictData) {
    const level  = predictData.battery_level ?? 65;
    const action = predictData.battery_action ?? 'equilibre';

    updateBatteryGauge(level);

    // Badge d'action
    if (DOM.battAction) {
        const icons  = { charge: '⚡ Charge en cours', decharge: '⬇️ Décharge', equilibre: '⟳ Équilibre', standby: '🛡️ Sauvegarde' };
        const classes = { charge: 'charge', decharge: 'decharge', equilibre: 'equilibre', standby: 'decharge' };
        DOM.battAction.textContent = icons[action] ?? action;
        DOM.battAction.className   = `battery-action-badge ${classes[action] ?? 'equilibre'}`;
    }

    if (DOM.battCapacity) {
        const stored = ((level / 100) * 20).toFixed(1);
        DOM.battCapacity.textContent = `${stored} / 20 kWh`;
    }
    if (DOM.battNet) {
        const net = predictData.net_power_kw ?? 0;
        DOM.battNet.textContent = (net >= 0 ? '+' : '') + net.toFixed(2) + ' kW';
        DOM.battNet.style.color = net >= 0 ? '#10b981' : '#f59e0b';
    }
}

/** Met à jour les graphiques Chart.js */
function updateCharts(histData, predictData) {
    // ── Graphique production réelle (24h) ──
    if (chartReal && histData.mesures) {
        const labels = histData.mesures.map(m => formatTime(new Date(m.timestamp)));
        const values = histData.mesures.map(m => parseFloat(m.puissance));

        chartReal.data.labels         = labels;
        chartReal.data.datasets[0].data = values;
        chartReal.update();
    }

    // ── Graphique prévision LSTM (48h) ──
    if (chartForecast && predictData.prediction) {
        // Afficher seulement 24h pour lisibilité (configurable)
        const N      = 24;
        const labels = predictData.labels.slice(0, N);
        const values = predictData.prediction.slice(0, N);

        chartForecast.data.labels           = labels;
        chartForecast.data.datasets[0].data  = values;
        chartForecast.update();
    }
}

/** Met à jour le tableau d'historique capteurs */
function updateSensorTable(mesures) {
    if (!DOM.tableBody || !mesures) return;
    DOM.tableBody.innerHTML = '';

    // Afficher les 10 dernières mesures (les plus récentes en premier)
    const recent = [...mesures].reverse().slice(0, 10);

    recent.forEach(m => {
        const prod = parseFloat(m.puissance);
        let badge, badgeClass;
        if (prod >= 3)      { badge = 'Élevée';  badgeClass = 'high'; }
        else if (prod >= 1) { badge = 'Normale'; badgeClass = 'medium'; }
        else if (prod > 0)  { badge = 'Faible';  badgeClass = 'low'; }
        else                { badge = 'Nulle';   badgeClass = 'none'; }

        const row = document.createElement('tr');
        row.innerHTML = `
            <td>${formatDateTime(new Date(m.timestamp))}</td>
            <td>${parseFloat(m.tension).toFixed(1)} V</td>
            <td>${parseFloat(m.courant).toFixed(2)} A</td>
            <td>${prod.toFixed(3)} kW</td>
            <td>${parseFloat(m.ensoleillement).toFixed(0)} W/m²</td>
            <td>${parseFloat(m.temperature).toFixed(1)} °C</td>
            <td><span class="table-badge ${badgeClass}">${badge}</span></td>
        `;
        DOM.tableBody.appendChild(row);
    });
}

// Fetch

/**
 * loadAllData() — Charge et affiche toutes les données
 * ─────────────────────────────────────────────────────────────
 * Effectue deux appels parallèles (data.php & predict.php)
 * puis met à jour tous les composants de l'interface.
 */
async function loadAllData() {
    try {
        // Appels en parallèle pour optimiser le temps de chargement
        const [histResponse, predictResponse] = await Promise.all([
            fetch(CONFIG.ENDPOINTS.data),
            fetch(CONFIG.ENDPOINTS.predict),
        ]);

        if (!histResponse.ok)    throw new Error(`data.php: HTTP ${histResponse.status}`);
        if (!predictResponse.ok) throw new Error(`predict.php: HTTP ${predictResponse.status}`);

        const histData    = await histResponse.json();
        const predictData = await predictResponse.json();

        if (!histData.success)    throw new Error('data.php a retourné une erreur: ' + histData.error);
        if (!predictData.success) throw new Error('predict.php a retourné une erreur');

        // ── Mise à jour de tous les composants ──
        updateStatCards(histData.actuelle, predictData);
        updateBatteryPanel(predictData);
        updateCharts(histData, predictData);
        updateAlertBanner(predictData.alert_type, predictData.alert);
        updateAlertsList(predictData, histData);
        updateSensorTable(histData.mesures);

        // Heure de dernière mise à jour
        if (DOM.lastUpdateTime) {
            DOM.lastUpdateTime.textContent = `Dernière mise à jour : ${formatDateTime(new Date())}`;
        }

    } catch (error) {
        console.error('Erreur de chargement:', error);
        showError(error.message);
    } finally {
        // Masquer l'overlay de chargement initial
        if (DOM.loadingOverlay && !DOM.loadingOverlay.classList.contains('hidden')) {
            DOM.loadingOverlay.classList.add('hidden');
            setTimeout(() => {
                if (DOM.loadingOverlay) DOM.loadingOverlay.style.display = 'none';
            }, 600);
        }
    }
}

/** Affiche un message d'erreur dans la zone d'alertes */
function showError(message) {
    if (!DOM.alertsList) return;
    DOM.alertsList.innerHTML = `
        <div class="alert-item danger">
            <div class="alert-item-icon">❌</div>
            <div class="alert-item-content">
                <div class="alert-item-title">Erreur de connexion</div>
                <div class="alert-item-text">${message}</div>
                <div class="alert-item-time">Vérifiez que le serveur PHP est démarré.</div>
            </div>
        </div>
    `;
}

// ════════════════════════════════════════════════════════════
//  UTILITAIRES
// ════════════════════════════════════════════════════════════

function formatTime(date) {
    return date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
}

function formatDateTime(date) {
    return date.toLocaleString('fr-FR', {
        day   : '2-digit',
        month : '2-digit',
        hour  : '2-digit',
        minute: '2-digit',
    });
}

// ════════════════════════════════════════════════════════════
//  INITIALISATION
// ════════════════════════════════════════════════════════════

document.addEventListener('DOMContentLoaded', () => {
    // Initialiser les graphiques Chart.js
    initRealChart();
    initForecastChart();

    // Préparer la jauge SVG (stroke-dasharray initial)
    if (DOM.gaugeFill) {
        DOM.gaugeFill.style.strokeDasharray  = '251.2';
        DOM.gaugeFill.style.strokeDashoffset = '251.2'; // vide au départ
    }

    // Premier chargement
    loadAllData();

    // Bouton de refresh manuel
    const btnRefresh = document.getElementById('btn-refresh');
    if (btnRefresh) {
        btnRefresh.addEventListener('click', () => {
            btnRefresh.disabled = true;
            btnRefresh.innerHTML = '⟳ <span>Chargement…</span>';
            loadAllData().finally(() => {
                btnRefresh.disabled = false;
                btnRefresh.innerHTML = '⟳ <span>Actualiser</span>';
            });
        });
    }

    // Auto-refresh toutes les heures
    setInterval(loadAllData, CONFIG.REFRESH_INTERVAL_MS);

    console.log('✅ SolarNeuro-Mada initialisé. Auto-refresh toutes les heures.');
});

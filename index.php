<?php
/**
 * index.php
 * Interface de supervision SolarNeuro-Mada.
 */
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- SEO -->
    <title>SolarNeuro-Mada — Tableau de bord solaire Madagascar</title>
    <meta name="description" content="Système de prédiction et de gestion de production d'énergie solaire à Madagascar basé sur un réseau de neurones LSTM. Prévisions 48h, gestion batterie, alertes cycloniques.">
    <meta name="keywords" content="énergie solaire, Madagascar, LSTM, réseau de neurones, prédiction, batterie, cyclone">
    <meta name="author" content="SolarNeuro-Mada">
    <meta property="og:title" content="SolarNeuro-Mada — Gestion solaire intelligente">
    <meta property="og:description" content="Dashboard de prédiction de production solaire pour Madagascar">

    <!-- Favicon emoji -->
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>☀️</text></svg>">

    <!-- Feuille de style principale -->
    <link rel="stylesheet" href="style.css">

    <!-- Chart.js depuis CDN (léger, ~200KB) -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js" defer></script>

    <!-- Script principal (chargé après le DOM) -->
    <script src="script.js" defer></script>
</head>
<body>

<!-- ══════════════════════════════════════════════════════════
     OVERLAY DE CHARGEMENT INITIAL
══════════════════════════════════════════════════════════════ -->
<div id="loading-overlay" class="loading-overlay" role="status" aria-label="Chargement en cours">
    <div class="spinner" aria-hidden="true"></div>
    <div class="loading-text">☀️ Initialisation SolarNeuro-Mada…</div>
</div>

<!-- BANDE D'ALERTE -->
<div id="alert-banner" class="alert-banner" role="alert" aria-live="polite">
    <span aria-hidden="true">⚠️</span>
    <span id="alert-banner-text"></span>
</div>

<!-- ══════════════════════════════════════════════════════════
     EN-TÊTE DE L'APPLICATION
══════════════════════════════════════════════════════════════ -->
<header class="app-header" role="banner">
    <div class="header-brand">
        <div class="header-logo" aria-hidden="true">☀️</div>
        <div>
            <div class="header-title">SolarNeuro-Mada</div>
            <div class="header-subtitle">Prédiction LSTM · Gestion Solaire · Madagascar</div>
        </div>
    </div>

    <div class="header-right">
        <div class="status-dot" aria-label="Système en ligne">
            <span class="dot" aria-hidden="true"></span>
            <span>En ligne</span>
        </div>
        <span id="season-badge" class="text-muted" aria-live="polite">🌤️ Chargement…</span>
        <button id="btn-refresh" class="btn-refresh" aria-label="Actualiser les données">
            ⟳ <span>Actualiser</span>
        </button>
    </div>
</header>

<!-- GRAPHIQUES -->
<main class="main-content" id="main" role="main">

    <!-- ── 1. Cartes de statistiques ─────────────────────── -->
    <section class="stats-grid" aria-label="Indicateurs clés">

        <!-- Puissance actuelle -->
        <article class="stat-card amber" id="card-power">
            <div class="stat-icon" aria-hidden="true">⚡</div>
            <div class="stat-label">Production actuelle</div>
            <div class="stat-value" id="stat-power" aria-live="polite">— kW</div>
            <div class="stat-sub">Puissance DC panneaux</div>
            <span id="stat-trend" class="stat-trend neutral" aria-live="polite">≈ Calcul…</span>
        </article>

        <!-- Niveau batterie -->
        <article class="stat-card green" id="card-battery">
            <div class="stat-icon" aria-hidden="true">🔋</div>
            <div class="stat-label">Niveau batterie</div>
            <div class="stat-value" id="stat-battery" aria-live="polite">—%</div>
            <div class="stat-sub">Capacité : 20 kWh</div>
        </article>

        <!-- Ensoleillement -->
        <article class="stat-card blue" id="card-irr">
            <div class="stat-icon" aria-hidden="true">🌤️</div>
            <div class="stat-label">Ensoleillement</div>
            <div class="stat-value" id="stat-irradiance" aria-live="polite">— W/m²</div>
            <div class="stat-sub">Irradiance globale</div>
        </article>

        <!-- Température -->
        <article class="stat-card orange" id="card-temp">
            <div class="stat-icon" aria-hidden="true">🌡️</div>
            <div class="stat-label">Température</div>
            <div class="stat-value" id="stat-temperature" aria-live="polite">—°C</div>
            <div class="stat-sub">Ambiante (capteur)</div>
        </article>

    </section>

    <!-- ── 2. Graphiques (côte à côte sur grand écran) ─────── -->
    <section class="charts-grid" aria-label="Graphiques de production">

        <!-- Graphique 1 : Production réelle 24h -->
        <div class="chart-card" id="card-chart-real">
            <div class="chart-header">
                <h2 class="chart-title">📈 Production réelle — 24 heures</h2>
                <span class="chart-badge realtime" aria-label="Données en temps réel">● Temps réel</span>
            </div>
            <div class="chart-wrapper">
                <canvas id="chart-real" role="img" aria-label="Graphique de production solaire réelle sur 24 heures"></canvas>
            </div>
        </div>

        <!-- Graphique 2 : Prévision LSTM 48h -->
        <div class="chart-card" id="card-chart-forecast">
            <div class="chart-header">
                <h2 class="chart-title">🔮 Prévision LSTM — 24 prochaines heures</h2>
                <span class="chart-badge forecast" aria-label="Données prévisionnelles">Calcul Prévisionnel</span>
            </div>
            <div class="chart-wrapper">
                <canvas id="chart-forecast" role="img" aria-label="Graphique de prévision de production solaire LSTM sur 48 heures"></canvas>
            </div>
        </div>

    </section>

    <!-- ── 3. Batterie + Alertes ───────────────────────────── -->
    <section class="bottom-grid" aria-label="État batterie et alertes">

        <!-- Jauge batterie -->
        <div class="battery-card" id="card-battery-gauge">
            <h2 class="battery-card-title">🔋 État de la batterie</h2>

            <!-- Jauge SVG demi-cercle -->
            <div class="gauge-svg-container" role="meter" aria-label="Niveau de charge batterie" aria-valuemin="0" aria-valuemax="100">
                <svg class="gauge-svg" viewBox="0 0 200 110" width="200" height="110">
                    <!-- Arc de fond -->
                    <path class="gauge-bg-path"
                        d="M 20 100 A 80 80 0 0 1 180 100"
                        fill="none" />
                    <!-- Arc de remplissage (animé via JS) -->
                    <path id="gauge-fill"
                        class="gauge-fill-path"
                        d="M 20 100 A 80 80 0 0 1 180 100"
                        fill="none"
                        stroke="#10b981"
                        stroke-dasharray="251.2"
                        stroke-dashoffset="251.2" />
                </svg>
                <div class="gauge-center-text">
                    <div class="gauge-percent" id="gauge-percent" aria-live="polite">—%</div>
                    <div class="gauge-label">Batterie</div>
                </div>
            </div>

            <!-- Badge d'action batterie -->
            <div id="batt-action" class="battery-action-badge equilibre" aria-live="polite">
                ⟳ Calcul…
            </div>

            <!-- Statistiques batterie -->
            <div class="battery-stats">
                <div class="batt-stat">
                    <div class="batt-stat-label">Stocké</div>
                    <div class="batt-stat-value" id="batt-capacity" aria-live="polite">— kWh</div>
                </div>
                <div class="batt-stat">
                    <div class="batt-stat-label">Bilan net</div>
                    <div class="batt-stat-value" id="batt-net" aria-live="polite">— kW</div>
                </div>
            </div>
        </div>

        <!-- Zone d'alertes météo -->
        <div class="alerts-card" id="card-alerts">
            <h2 class="alerts-card-title">🌩️ Alertes météo &amp; Cyclones</h2>
            <div id="alerts-list" aria-live="polite" role="log">
                <div class="no-data-msg">Chargement des alertes…</div>
            </div>
        </div>

    </section>

    <!-- ── 4. Tableau d'historique capteurs ───────────────── -->
    <section class="data-table-card" id="card-table" aria-label="Historique des mesures capteurs">
        <div class="data-table-header">
            <h2 class="data-table-title">📋 Historique des mesures capteurs</h2>
            <span class="text-muted">10 dernières heures</span>
        </div>
        <div class="table-wrapper">
            <table class="sensor-table" id="sensor-table" role="table" aria-label="Tableau des mesures capteurs">
                <thead>
                    <tr>
                        <th scope="col">Horodatage</th>
                        <th scope="col">Tension (V)</th>
                        <th scope="col">Courant (A)</th>
                        <th scope="col">Puissance (kW)</th>
                        <th scope="col">Ensoleillement (W/m²)</th>
                        <th scope="col">Température (°C)</th>
                        <th scope="col">Niveau</th>
                    </tr>
                </thead>
                <tbody id="sensor-table-body">
                    <tr>
                        <td colspan="7" class="no-data-msg">Chargement de l'historique…</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

</main>

<!-- PIED DE PAGE -->
<footer class="app-footer" role="contentinfo">
    <div>
        ☀️ <strong>SolarNeuro-Mada</strong> &mdash; Système LSTM de prédiction solaire &middot; Madagascar
    </div>
    <div class="last-update" id="last-update-time" aria-live="polite">
        🕐 Dernière mise à jour : —
    </div>
    <div class="text-muted">
        Modèle LSTM · Saison cyclonique : nov–avr
    </div>
</footer>

</body>
</html>

<?php
/**
 * predict.php
 * Endpoint de prédiction de production solaire et gestion batterie.
 * Simule un modèle de mémoire temporelle (LSTM) pour les prévisions à 48h.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// Config
define('BATTERY_CAPACITY_KWH',  20.0);   // capacité batterie (kWh)
define('CONSUMPTION_KW',         1.8);    // consommation moyenne (kW)
define('PANEL_PEAK_KW',          8.0);    // puissance crête panneau (kWc)
define('CYCLONE_RISK_MONTHS',    [11, 12, 1, 2, 3, 4]); // mois à risque
define('DB_PATH', __DIR__ . '/solar_data.db');

// ── Lecture du niveau de batterie stocké ───────────────────
function getBatteryLevel(): float {
    $stateFile = __DIR__ . '/battery_state.json';
    if (file_exists($stateFile)) {
        $data = json_decode(file_get_contents($stateFile), true);
        return (float)($data['level'] ?? 65.0);
    }
    return 65.0; // valeur initiale par défaut
}

function saveBatteryLevel(float $level): void {
    $stateFile = __DIR__ . '/battery_state.json';
    file_put_contents($stateFile, json_encode([
        'level'     => round($level, 1),
        'updated_at'=> date('Y-m-d H:i:s')
    ]));
}

/**
 * simulateLSTM() — Cœur de la simulation
 * ─────────────────────────────────────────────────────────────
 * Calcule la puissance solaire prévue (en kW) pour une heure
 * donnée en tenant compte :
 *  - Du rayonnement solaire typique de Madagascar (~{-12°, +47°})
 *  - De la saison (sèche = mai–oct, pluvieuse = nov–avr)
 *  - D'un coefficient nuageux pseudo-aléatoire mais corrélé (AR)
 *  - D'un facteur de dégradation cyclonique
 *
 * @param  int   $hour       Heure absolue (0–47 pour 48h de prévision)
 * @param  int   $startHour  Heure courante du jour (0–23)
 * @param  int   $dayOfYear  Jour de l'année (1–365)
 * @param  int   $seed       Graine pour la reproductibilité journalière
 * @return float             Puissance en kW
 */
function simulateLSTM(int $hour, int $startHour, int $dayOfYear, int $seed, bool $cyclone = false): float {
    // Heure locale réelle sur la timeline de 48h
    $realHour = ($startHour + $hour) % 24;
    $dayOffset = intdiv($startHour + $hour, 24); // 0 = aujourd'hui, 1 = demain

    // ── 1. Facteur saisonnier (hémisphère sud, Madagascar) ──
    // Saison sèche : mai–octobre   → fort ensoleillement
    // Saison pluvieuse : nov–avr   → ensoleillement réduit + cyclones
    $month = date('n');
    $isSaisonSeche = ($month >= 5 && $month <= 10);
    $seasonFactor  = $isSaisonSeche ? 0.92 : 0.58;

    // ── 2. Courbe solaire : sinus rectifié ─────────────────
    // Lever : 06h00 / Coucher : 18h00 (Madagascar, latitude ~-20°)
    // Production nulle la nuit
    if ($realHour < 6 || $realHour >= 18) {
        return 0.0;
    }

    // Angle solaire → pic à 12h (zénith)
    $solarAngle = M_PI * ($realHour - 6) / 12.0;
    $solarBase  = PANEL_PEAK_KW * sin($solarAngle);

    // ── 3. Correction de déclinaison solaire (±23.5°) ─────
    // Madagascar : latitude ~-18° → variation saisonnière modérée
    $declination  = 23.45 * sin(deg2rad(360/365 * ($dayOfYear - 81)));
    $latitudeFactor = 1 + 0.12 * sin(deg2rad($declination));

    // ── 4. Facteur nuageux corrélé (processus AR) ──────────
    // On génère un facteur stable sur 2h (bloc de 2 heures = même nuage)
    $blockHour = intdiv($realHour, 2);
    $daySeed   = $seed + $dayOffset * 997 + $blockHour * 31;
    srand($daySeed);

    // Moyenne 0.78 avec écart-type ~0.18 (réaliste pour Madagascar)
    $cloudBase = 0.60 + (rand(0, 36) / 100.0);   // [0.60 – 0.96]

    // ── 5. Simulation de "mémoire" LSTM ────────────────────
    // Un vrai LSTM lisse les prédictions via son état caché.
    // Ici on simule cette propriété avec une moyenne mobile sur 3 blocs.
    srand($daySeed - 31);
    $prev1 = 0.60 + (rand(0, 36) / 100.0);
    srand($daySeed - 62);
    $prev2 = 0.60 + (rand(0, 36) / 100.0);
    // Lissage AR(3) : moyenne pondérée (0.5*t + 0.3*t-1 + 0.2*t-2)
    $cloudFactor = 0.5 * $cloudBase + 0.3 * $prev1 + 0.2 * $prev2;

    // ── 6. Impact cyclonique ────────────────────────────────
    if ($cyclone) {
        $cloudFactor *= 0.18; // réduction drastique (~82% de perte)
    }

    // ── Calcul final ────────────────────────────────────────
    $power = $solarBase * $seasonFactor * $latitudeFactor * $cloudFactor;

    return max(0.0, round($power, 3));
}

/**
 * detectCyclone() — Détection d'alerte cyclonique simulée
 * ─────────────────────────────────────────────────────────────
 * Simule la réception d'une alerte cyclone depuis un service météo.
 * Probabilité basée sur le mois (saison cyclonique Madagascar : Nov–Avr).
 *
 * @return array ['is_cyclone' => bool, 'risk_level' => string, 'message' => string]
 */
function detectCyclone(): array {
    $month = (int)date('n');
    $day   = (int)date('j');

    // Probabilité mensuelle de cyclone (données historiques BPIM/Météo Madagascar)
    $cycloneProb = [
        1 => 0.15,   // Janvier  — pic saison cyclonique
        2 => 0.18,   // Février  — pic saison cyclonique
        3 => 0.12,   // Mars
        4 => 0.07,   // Avril
        5 => 0.01,   // Mai
        6 => 0.00,   // Juin
        7 => 0.00,   // Juillet
        8 => 0.00,   // Août
        9 => 0.00,   // Septembre
        10=> 0.02,   // Octobre
        11=> 0.08,   // Novembre
        12=> 0.13,   // Décembre
    ];

    $prob = $cycloneProb[$month] ?? 0.0;

    // Graine journalière pour cohérence (même résultat toute la journée)
    srand(date('Ymd') * 7 + 42);
    $roll = rand(0, 100) / 100.0;

    $isCyclone = ($roll < $prob);
    $riskLevel = 'aucun';
    $message   = 'Conditions météorologiques normales.';

    if ($isCyclone) {
        srand(date('Ymd') * 13);
        $severity = rand(1, 3);
        if ($severity === 1) {
            $riskLevel = 'modéré';
            $message   = '⚠️ Dépression tropicale signalée. Réduire la charge batterie. Prévisions de production en baisse de 60%.';
        } elseif ($severity === 2) {
            $riskLevel = 'élevé';
            $message   = '🌀 Cyclone tropical en approche. Sécuriser les installations. Production solaire réduite à ~20%.';
        } else {
            $riskLevel = 'critique';
            $message   = '🔴 ALERTE CYCLONE INTENSE. Mise hors service recommandée. Passer en mode alimentation batterie exclusive.';
        }
    } elseif (in_array($month, CYCLONE_RISK_MONTHS)) {
        $riskLevel = 'vigilance';
        $message   = '☁️ Saison cyclonique active. Surveillance météo renforcée. Légère perturbation nuageuse possible.';
    }

    return [
        'is_cyclone' => $isCyclone,
        'risk_level' => $riskLevel,
        'message'    => $message,
    ];
}

/**
 * computeBatteryAction() — Logique de gestion du stockage
 * ─────────────────────────────────────────────────────────────
 * Décide si la batterie doit être chargée ou déchargée selon
 * la production prévue vs la consommation estimée.
 */
function computeBatteryAction(array $predictions, float $batteryLevel, bool $isCyclone): array {
    $currentHour       = (int)date('G');
    $nextHourProd      = $predictions[0] ?? 0;
    $consumption       = CONSUMPTION_KW;
    $netPower          = $nextHourProd - $consumption;

    // Simulation de l'évolution de la batterie
    $energyDeltaKwh    = $netPower * 1.0; // sur 1 heure
    $newLevel          = $batteryLevel + ($energyDeltaKwh / BATTERY_CAPACITY_KWH) * 100;
    $newLevel          = max(5.0, min(100.0, $newLevel));  // bornes 5%–100%

    if ($isCyclone) {
        $action = 'standby';
        $reason = 'Mode sauvegarde cyclone — décharge minimale';
    } elseif ($netPower > 0.3) {
        $action = 'charge';
        $reason = 'Production excédentaire → charge batterie';
    } elseif ($netPower < -0.3) {
        $action = 'decharge';
        $reason = 'Production insuffisante → décharge batterie';
    } else {
        $action = 'equilibre';
        $reason = 'Production ≈ Consommation → maintien';
    }

    return [
        'action'      => $action,
        'reason'      => $reason,
        'net_power_kw'=> round($netPower, 2),
        'new_level'   => round($newLevel, 1),
    ];
}

//
// TRAITEMENT
//

$currentHour = (int)date('G');
$dayOfYear   = (int)date('z') + 1;  // 1–365
$today       = (int)date('Ymd');

// Générer les prévisions sur 48 heures
$predictions = [];
for ($h = 0; $h < 48; $h++) {
    $predictions[] = simulateLSTM($h, $currentHour, $dayOfYear, $today);
}

// Détection cyclone
$weather      = detectCyclone();
$isCyclone    = $weather['is_cyclone'];

// Si cyclone détecté : recalculer les prévisions avec facteur cyclonique
if ($isCyclone) {
    $predictions = [];
    for ($h = 0; $h < 48; $h++) {
        $predictions[] = simulateLSTM($h, $currentHour, $dayOfYear, $today, true);
    }
}

// Lecture et mise à jour du niveau de batterie
$battLevel    = getBatteryLevel();
$battAction   = computeBatteryAction($predictions, $battLevel, $isCyclone);
saveBatteryLevel($battAction['new_level']);

// Statistiques des prévisions
$prodValues   = array_filter($predictions, fn($v) => $v > 0);
$maxProd      = !empty($prodValues) ? max($prodValues) : 0;
$avgProd      = !empty($prodValues) ? array_sum($prodValues) / count($prodValues) : 0;
$totalEnergyKwh = array_sum($predictions); // kWh sur 48h (1 valeur/heure)

// Labels horaires pour les 48 prochaines heures
$labels = [];
for ($h = 0; $h < 48; $h++) {
    $ts       = strtotime("+{$h} hours");
    $labels[] = date('D H:i', $ts);
}

// ── Réponse JSON ────────────────────────────────────────────
echo json_encode([
    'success'         => true,
    'timestamp'       => date('Y-m-d H:i:s'),

    // Prévisions LSTM (48 valeurs en kW)
    'prediction'      => $predictions,
    'labels'          => $labels,

    // Gestion batterie
    'battery_action'  => $battAction['action'],
    'battery_reason'  => $battAction['reason'],
    'battery_level'   => $battAction['new_level'],
    'net_power_kw'    => $battAction['net_power_kw'],

    // Alertes météo
    'alert'           => $weather['message'],
    'alert_type'      => $isCyclone ? 'cyclone' : ($weather['risk_level'] === 'vigilance' ? 'vigilance' : 'ok'),
    'risk_level'      => $weather['risk_level'],
    'cyclone_active'  => $isCyclone,

    // Statistiques
    'stats' => [
        'max_power_kw'       => round($maxProd, 2),
        'avg_power_kw'       => round($avgProd, 2),
        'total_energy_48h'   => round($totalEnergyKwh, 1),
        'panel_peak_kw'      => PANEL_PEAK_KW,
        'battery_capacity'   => BATTERY_CAPACITY_KWH,
        'consumption_kw'     => CONSUMPTION_KW,
        'season'             => (date('n') >= 5 && date('n') <= 10) ? 'sèche' : 'pluvieuse',
    ],
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

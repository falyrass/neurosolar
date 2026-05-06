<?php
/**
 * data.php
 * Gestion des historiques de mesures capteurs et stockage SQLite.
 * Simule les entrées V/A/Irradiance pour les tests.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

define('DB_PATH', __DIR__ . '/solar_data.db');

// Base de données
function initDatabase(): PDO {
    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Table principale des mesures capteurs
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS mesures (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            timestamp      DATETIME DEFAULT CURRENT_TIMESTAMP,
            heure          INTEGER NOT NULL,
            tension        REAL NOT NULL,
            courant        REAL NOT NULL,
            puissance      REAL NOT NULL,
            ensoleillement REAL NOT NULL,
            temperature    REAL NOT NULL,
            season         TEXT NOT NULL
        )
    ");

    // Index pour les requêtes temporelles
    $pdo->exec("
        CREATE INDEX IF NOT EXISTS idx_mesures_timestamp
        ON mesures (timestamp DESC)
    ");

    return $pdo;
}

/**
 * generateSensorData() — Simulation de capteurs
 * ─────────────────────────────────────────────────────────────
 * Génère des données de capteurs cohérentes pour une heure donnée.
 * Modèle physique simplifié d'une installation solaire :
 *   P (kW) ≈ G × Ac × ηc × ηi × (1 - γ(T - Tref))
 *   avec G = irradiance, Ac = surface panneaux, η = rendements
 *
 * @param  int   $hour       Heure de la mesure (0–23)
 * @param  int   $dayOfYear  Jour de l'année
 * @param  int   $seed       Graine aléatoire
 * @return array Données capteurs
 */
function generateSensorData(int $hour, int $dayOfYear, int $seed): array {
    // Facteur saisonnier Madagascar
    $month  = (int)date('n', mktime(0, 0, 0, 1, $dayOfYear));
    $isSec  = ($month >= 5 && $month <= 10);
    $sf     = $isSec ? 0.90 : 0.62;

    // Irradiance solaire selon l'heure
    if ($hour < 6 || $hour >= 18) {
        $irradiance = 0.0;
        $tension    = 0.0;
        $courant    = 0.0;
        $puissance  = 0.0;
    } else {
        // Courbe d'irradiance théorique (pic à 12h ≈ 1100 W/m²)
        $solarAngle = M_PI * ($hour - 6) / 12;
        $maxIrr     = 1050.0;
        srand($seed + $hour * 17);
        $cloudMod   = 0.68 + (rand(0, 28) / 100.0); // [0.68–0.96]
        $irradiance = $maxIrr * sin($solarAngle) * $sf * $cloudMod;

        // Modèle électrique panneau (48V nominal, 10A max)
        // Tension augmente légèrement au pic solaire
        srand($seed + $hour * 23);
        $tension    = 44.0 + rand(0, 80) / 10.0 + ($irradiance / 1000) * 8;  // [44–60 V]
        $tension    = round($tension, 1);

        // Courant proportionnel à l'irradiance (MPPT tracking)
        $courant    = ($irradiance / 1000) * 9.5 + rand(0, 20) / 100.0; // [0–9.7 A]
        $courant    = round($courant, 2);

        // Puissance DC → convertie en kW
        $puissance  = ($tension * $courant) / 1000.0;
        $puissance  = round($puissance, 3);
        $irradiance = round($irradiance, 1);
    }

    // Température (Madagascar : 24–34°C jour / 18–23°C nuit)
    srand($seed + $hour * 7);
    $baseTempDay  = $isSec ? 27 : 25;
    if ($hour >= 10 && $hour <= 15) {
        $temperature = $baseTempDay + 5 + (rand(0, 40) / 10.0);  // journée chaude
    } elseif ($hour >= 6 && $hour < 10) {
        $temperature = $baseTempDay + rand(0, 30) / 10.0;
    } elseif ($hour > 15 && $hour < 18) {
        $temperature = $baseTempDay + 3 + rand(0, 20) / 10.0;
    } else {
        $temperature = $baseTempDay - 7 + rand(0, 40) / 10.0;   // nuit/matin frais
    }

    return [
        'heure'          => $hour,
        'tension'        => $tension,
        'courant'        => $courant,
        'puissance'      => $puissance,
        'ensoleillement' => $irradiance,
        'temperature'    => round($temperature, 1),
        'season'         => $isSec ? 'sèche' : 'pluvieuse',
    ];
}

/**
 * ensureHourlyData() — Remplissage automatique de l'historique
 * ──────────────────────────────────────────────────────────────
 * Vérifie si les 24 dernières heures sont enregistrées en base.
 * Si non, les insère (démarrage à froid ou premier lancement).
 */
function ensureHourlyData(PDO $pdo): void {
    $stmt    = $pdo->query("SELECT COUNT(*) FROM mesures WHERE timestamp >= datetime('now', '-25 hours')");
    $count   = (int)$stmt->fetchColumn();

    if ($count < 24) {
        // Insertion des 24 dernières heures manquantes
        $insert = $pdo->prepare("
            INSERT OR IGNORE INTO mesures
                (timestamp, heure, tension, courant, puissance, ensoleillement, temperature, season)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $dayOfYear = (int)date('z') + 1;
        $todaySeed = (int)date('Ymd');

        for ($h = 23; $h >= 0; $h--) {
            $ts          = date('Y-m-d H:i:s', strtotime("-{$h} hours"));
            $hourOfDay   = (int)date('G', strtotime("-{$h} hours"));
            $data        = generateSensorData($hourOfDay, $dayOfYear, $todaySeed);

            $insert->execute([
                $ts,
                $data['heure'],
                $data['tension'],
                $data['courant'],
                $data['puissance'],
                $data['ensoleillement'],
                $data['temperature'],
                $data['season'],
            ]);
        }
    }

    // Insérer/actualiser la mesure de l'heure courante
    $currentHour = (int)date('G');
    $dayOfYear   = (int)date('z') + 1;
    $currentData = generateSensorData($currentHour, $dayOfYear, (int)date('Ymd'));

    $pdo->prepare("
        INSERT INTO mesures
            (timestamp, heure, tension, courant, puissance, ensoleillement, temperature, season)
        VALUES (datetime('now'), ?, ?, ?, ?, ?, ?, ?)
    ")->execute([
        $currentData['heure'],
        $currentData['tension'],
        $currentData['courant'],
        $currentData['puissance'],
        $currentData['ensoleillement'],
        $currentData['temperature'],
        $currentData['season'],
    ]);

    // Nettoyage : garder seulement les 72 dernières heures
    $pdo->exec("DELETE FROM mesures WHERE timestamp < datetime('now', '-72 hours')");
}

// Traitement

try {
    $pdo    = initDatabase();
    ensureHourlyData($pdo);

    // Paramètre optionnel : nombre d'heures d'historique (défaut 24)
    $hours = min((int)($_GET['hours'] ?? 24), 72);

    // Récupération de l'historique
    $stmt = $pdo->prepare("
        SELECT timestamp, heure, tension, courant, puissance, ensoleillement, temperature, season
        FROM mesures
        WHERE timestamp >= datetime('now', '-{$hours} hours')
        ORDER BY timestamp ASC
        LIMIT 72
    ");
    $stmt->execute();
    $mesures = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Mesure la plus récente = "actuelle"
    $actuelle = !empty($mesures) ? end($mesures) : [];

    // Statistiques globales 24h
    $prodValues = array_filter(array_column($mesures, 'puissance'), fn($v) => $v > 0);
    $maxProd    = !empty($prodValues) ? max($prodValues)                          : 0;
    $avgProd    = !empty($prodValues) ? array_sum($prodValues) / count($prodValues) : 0;
    $totalProd  = array_sum(array_column($mesures, 'puissance'));  // kWh ≈ (kW × 1h)

    echo json_encode([
        'success'   => true,
        'timestamp' => date('Y-m-d H:i:s'),
        'mesures'   => $mesures,
        'actuelle'  => $actuelle,
        'stats_24h' => [
            'max_power_kw'  => round($maxProd, 3),
            'avg_power_kw'  => round($avgProd, 3),
            'total_kwh'     => round($totalProd, 2),
            'count_records' => count($mesures),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ]);
}

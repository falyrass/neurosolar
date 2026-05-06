# SolarNeuro-Mada

Système de monitoring et de prévision solaire destiné aux réseaux ruraux. Le projet intègre un moteur de calcul basé sur une approche LSTM pour l'anticipation de la charge batterie et de la production photovoltaïque.

## Fonctionnalités
- Monitoring des capteurs en temps réel (Tension, Courant, Irradiance, Température).
- Prévision de production à 48h (modèle de simulation LSTM intégré).
- Gestion pilotée du stockage (algorithme de décision charge/décharge).
- Alertes météo et notifications de risques cycloniques.
- Base de données SQLite pour l'historique local.

## Structure du projet
- `index.php` : Dashboard principal.
- `predict.php` : Moteur de prédiction et gestion batterie (Format JSON).
- `data.php` : Acquisition et stockage des mesures capteurs.
- `script.js` : Moteur de rendu frontend (Chart.js).
- `style.css` : Design system et layout responsive.
- `solar_data.db` : Base locale SQLite.

## Installation et Usage
Le projet tourne sur un serveur PHP standard avec l'extension SQLite activée.

```bash
# Lancement rapide via le serveur intégré
php -S localhost:8080
```

Accès via : `http://localhost:8080/index.php`

## Paramétrage (predict.php)
Les constantes de l'installation sont éditables directement dans le code :
- `BATTERY_CAPACITY_KWH` : Capacité utile du parc (par défaut 20kWh).
- `CONSUMPTION_KW` : Charge moyenne estimée.
- `PANEL_PEAK_KW` : Puissance de crête installée.

## Notes de développement
L'algorithme LSTM est simulé via PHP pour assurer une portabilité totale sans dépendances Python/TensorFlow. Il reproduit les phénomènes de mémoire temporelle et les corrélations d'ensoleillement spécifiques aux latitudes de Madagascar.

---
*SolarNeuro-Mada - 2026*
rectes | Vérifier la date/heure système : `date` dans le terminal |

---

## 📄 Licence

Projet éducatif — Usage libre pour la recherche et la formation en énergies renouvelables à Madagascar.

---

*SolarNeuro-Mada · Système LSTM de prédiction solaire · © 2026*

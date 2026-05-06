# Note de Cadrage : Projet SolarNeuro-Mada

## 1. Présentation
- **Nom** : RASAMIZANANY Falimandimbisoa Luc
- **Classe** : INFO 5EME ANNEE
- **Parcours** : IP
- **Matière** : IA


Ce document définit les axes stratégiques et les objectifs techniques du système de monitoring et de prévision énergétique pour les sites ruraux à Madagascar.

## 2. Vision et Contexte
L'accès à une énergie stable dans les zones isolées de Madagascar dépend fortement des conditions climatiques et de la gestion rigoureuse des parcs de batteries. L'objectif est de passer d'une gestion subie à une gestion prédictive en anticipant les variations d'ensoleillement et les risques cycloniques.

## 3. Objectifs Fonctionnels
- **Anticipation de la production** : Intégrer un algorithme de prévision (type LSTM) capable de projeter la production sur un horizon de 48h afin d'ajuster les usages prioritaires.
- **Monitoring temps réel** : centraliser les données capteurs (Irradiance, Température, V/A) pour un suivi précis de l'état de l'installation.
- **Stratégie de stockage** : Définir des seuils de charge/décharge automatiques basés sur la corrélation entre météo prévue et consommation habituelle.
- **Sécurisation face aux aléas** : Détecter les anomalies et les probabilités cycloniques pour déclencher des protocoles de mise en sécurité du matériel.

## 4. Spécifications Techniques
- **Backend** : Architecture légère en PHP 8.x avec gestion de base de données SQLite pour minimiser l'empreinte logicielle sur les serveurs locaux.
- **Traitement de données** : Simulation des couches neuronales pour la prévision sans dépendances externes lourdes (autonomie complète du script `predict.php`).
- **Interface** : Dashboard réactif utilisant Chart.js pour une lecture rapide des courbes de charge par les techniciens de maintenance.

## 5. Livrables Attendus
- API de prédiction (`predict.php`) retournant les vecteurs de puissance estimée.
- Système de logging des historiques capteurs (`data.php`).
- Interface de supervision centralisée (`index.php`).
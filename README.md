# Clinique Sainte-Lumière : système de gestion hospitalière

Projet personnel du cours de projet web. **Laravel 12** (API REST) et **Vue.js 3** (interface).
Auteur : Albert BOUÊGUI.

## Fonctionnalités
- **File d'attente** : appel par ordre d'arrivée, urgences prioritaires, annonce vocale, écran d'appel, patient absent remis en fin de file puis marqué à la 3e absence, sortie de file par le patient.
- **Rendez-vous** : demande par le patient, confirmation par le médecin ou l'admin, rendez-vous fixé directement par le médecin, contrôle des conflits d'horaire, annulation.
- **Carnet de santé** : diagnostics, ordonnances et groupe sanguin, impression.
- **Facturation et caisse** : factures, paiement (Mobile Money simulé, espèces à la caisse), impression, bilan des encaissements.
- **Pharmacie** : produits, stock, alertes de stock bas et de péremption, délivrance avec facture automatique.
- **Alertes** : nouvelle demande de rendez-vous, rappels 24 h et 2 h avant, stock bas.
- **Gestion** : services, médecins, comptes (patient, médecin, pharmacien, caissier, admin), tableau de bord, recherche de patients.
- Interface responsive (menu burger sur mobile).

## Rôles
| Rôle | Accès |
|---|---|
| Patient | file, rendez-vous, carnet, factures, produits disponibles, alertes |
| Médecin | ses rendez-vous, carnet, patients, alertes |
| Pharmacien | pharmacie, patients, alertes |
| Caissier | factures, bilan, patients |
| Admin | tout |

## Installation
Prérequis : PHP 8.2+, Composer, Node 20+.

**Backend**
```bash
cd backend
composer install
cp .env.example .env        # Windows : copy .env.example .env
php artisan key:generate
php artisan migrate --seed  # répondre « yes » si on propose de créer la base SQLite
php artisan serve
```

**Frontend** (autre terminal)
```bash
cd frontend
npm install
npm run dev
```
Ouvrir http://localhost:5173. L'adresse de l'API se règle avec `VITE_API_URL` (voir `frontend/.env.example`).

## Comptes de démonstration (mot de passe : `password`)
`admin@hopital.bj`, `medecin@hopital.bj`, `pharmacien@hopital.bj`, `caissier@hopital.bj`, `patient@hopital.bj`

## Architecture et sécurité
- API REST sous `backend/routes/api.php`, logique dans `HopitalController`, authentification par jetons **Laravel Sanctum**.
- Contrôle des rôles côté serveur, mots de passe hachés (8 caractères minimum), limitation des tentatives de connexion.
- Transactions et verrous pour l'appel des patients, le paiement et la délivrance de médicaments.
- Les alertes sont affichées dans l'application. Pas d'envoi de SMS ni d'email.

## Limites actuelles
Le paiement Mobile Money est simulé. Le laboratoire et la gestion des lits ne sont pas inclus.

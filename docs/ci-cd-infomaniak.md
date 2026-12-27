# Déploiement CI/CD sur Infomaniak

Ce guide décrit les réglages à effectuer le jour de la mise en ligne sur Infomaniak.

## 1. Secrets GitHub à renseigner
Dans **GitHub → Settings → Secrets and variables → Actions → Secrets** :

| Nom du secret | Description |
| --- | --- |
| `INFOMANIAK_HOST` | Nom d’hôte SSH fourni par Infomaniak |
| `INFOMANIAK_PORT` | Port SSH (laisser vide si `22`) |
| `INFOMANIAK_USER` | Utilisateur SSH de l’hébergement |
| `INFOMANIAK_SSH_KEY` | Clé privée SSH dédiée au déploiement (sans phrase de passe) |
| `INFOMANIAK_PATH` | Chemin absolu du dossier Symfony sur le serveur |

## 2. Variable GitHub pour activer le déploiement automatique sur `main`
Dans **Actions → Variables** :
- Crée la variable `DEPLOY_ENABLED` avec la valeur `true` uniquement lorsque le serveur Infomaniak est prêt.
- Tant que cette variable est absente (ou différente de `true`), le workflow `cd.yml` ne se lance jamais automatiquement (et jamais depuis `dev`).

## 3. Fichier `.env.local` à créer sur le serveur Infomaniak
Place ce fichier hors de Git à la racine du dossier Symfony sur le serveur :

```dotenv
APP_ENV=prod
APP_SECRET=UNE_CLE_ALEATOIRE_LONGUE_ET_UNIQUE
DEFAULT_URI=https://portfolio.chopard-clara.fr
TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR
MAILER_DSN=smtp://USER:PASS@mail.infomaniak.com:587
DATABASE_URL="mysql://USER:PASS@HOST:3306/DBNAME?serverVersion=11.4.0-MariaDB&charset=utf8mb4"
```

## 4. Compte administrateur de production
Après le premier déploiement, connecte-toi en SSH et crée le compte admin avec un mot de passe fort :

```bash
php bin/console app:admin:create clara@chopard-clara.fr --env=prod
```

## 5. Médias importés par le dashboard
Le déploiement `rsync` exclut `public/uploads/projects/*`, `public/uploads/parcours/*` et `var/` afin de ne jamais écraser les images importées depuis la médiathèque ni les messages reçus. Le fichier de protection `public/uploads/.htaccess` et `public/uploads/projets/pub-caudalie.mp4` sont bien déployés.

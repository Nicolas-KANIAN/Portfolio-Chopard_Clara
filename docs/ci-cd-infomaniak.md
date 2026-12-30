# Déploiement CI/CD sur Infomaniak

Ce guide décrit les réglages à effectuer le jour de la mise en ligne sur Infomaniak (environnement cible : **PHP 8.4.27** et **MariaDB 10.11.19**).

## 1. Secrets GitHub à renseigner
Dans **GitHub → Settings → Secrets and variables → Actions → Secrets** :

| Nom du secret | Description |
| --- | --- |
| `INFOMANIAK_HOST` | Nom d’hôte SSH fourni par Infomaniak |
| `INFOMANIAK_PORT` | Port SSH (laisser vide si `22`) |
| `INFOMANIAK_USER` | Utilisateur SSH de l’hébergement |
| `INFOMANIAK_SSH_KEY` | Clé privée SSH dédiée au déploiement (sans phrase de passe) |
| `INFOMANIAK_PATH` | Chemin absolu du dossier Symfony sur le serveur (ex. `/home/clients/.../sites/portfolio.chopard-clara.fr`, correspondant au chemin relatif `/sites/portfolio.chopard-clara.fr`) |

> **Dossier cible du site dans le Manager Infomaniak :** pour le premier déploiement, le site pointe sur `/sites/portfolio.chopard-clara.fr`. **Une fois le premier déploiement effectué**, règle le répertoire racine du site web dans le Manager Infomaniak sur **`/sites/portfolio.chopard-clara.fr/public`** (ajout de `/public`) afin de n’exposer que le contrôleur frontal `public/index.php`.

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
MAILER_DSN=smtps://ADRESSE%40chopard-clara.fr:MOT_DE_PASSE_URL_ENCODE@mail.infomaniak.com:465
MAILER_FROM=no-reply@chopard-clara.fr
CONTACT_RECIPIENT_EMAIL=chopardclara@gmail.com
DATABASE_URL="mysql://USER:PASS@HOST:3306/DBNAME?serverVersion=10.11.19-MariaDB&charset=utf8mb4"
```

## 4. Compte administrateur de production
Après le premier déploiement, connecte-toi en SSH et crée le compte admin avec un mot de passe fort :

```bash
php bin/console app:admin:create clara@chopard-clara.fr --env=prod
```

## 5. Médias importés par le dashboard et CV PDF
- Le déploiement `rsync` exclut `public/uploads/projects/*`, `public/uploads/parcours/*` et `var/` afin de ne jamais écraser les images importées depuis la médiathèque ni les messages reçus.
- Le CV `public/documents/CV-Clara-Chopard.pdf` est également exclu du `rsync --delete` principal puis synchronisé avec `--ignore-existing --relative` : il est bien déposé lors du tout premier déploiement, mais ne sera jamais écrasé par les déploiements suivants si Clara l’a mis à jour depuis `/admin/cv`.
- Le fichier de protection `public/uploads/.htaccess` et les vidéos optimisées `public/uploads/projets/pub-caudalie.mp4` et `public/uploads/projets/babysitting-bande-annonce.mp4` sont bien déployés.
- L’envoi d’e-mails depuis le formulaire de contact est **synchrone** (aucun transport Messenger asynchrone) : le champ `From` utilise `MAILER_FROM` (sur le domaine `@chopard-clara.fr`), `To` utilise `CONTACT_RECIPIENT_EMAIL` et l’adresse du visiteur est placée dans `Reply-To`.

## 6. Sécurité `/admin`, `TRUSTED_PROXIES` et règles WAF recommandées

### `TRUSTED_PROXIES` (indispensable derrière reverse-proxy)
- Sur Infomaniak / reverse-proxy HTTPS, vérifie que `.env.local` définit bien `TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR` (ou les IP exactes des proxies frontaux si différentes).
- Tous les mécanismes anti-brute-force et de rate limiting reposent sur `Request::getClientIp()` afin d’identifier la véritable adresse IP visiteur et **de ne jamais bannir le reverse-proxy**.

### Défense en profondeur sur `/admin/connexion`
- **Rate limiting Symfony (`AdminLoginRateLimiter`)** :
  - `5 tentatives / 15 min` par couple `(IP, identifiant)` (clé hashée SHA-256),
  - `20 tentatives / 15 min` globales par `IP` (absorbe le spray multi-comptes).
- **Ban IP temporaire progressif (`AdminBruteForceGuard`)** :
  - `5 échecs` → cooldown **15 min**, `10 échecs` → **1 h**, `20 échecs` → **24 h** (`429 Too Many Requests` + en-tête `Retry-After`).
  - Remise à zéro automatique à la première connexion légitime réussie ou après 24 h sans activité.
  - Honeypot hors écran `_website` : tout bot qui remplit ce champ est immédiatement rejeté en `429` sans solliciter le hasher de mot de passe.
- **En-têtes HTTP `/admin/*`** : `X-Robots-Tag: noindex, nofollow, noarchive` et `Cache-Control: no-store, private`.
- **Déblocage d’urgence en SSH (anti-lockout)** :
  ```bash
  php bin/console app:security:ip-status <IP> --env=prod
  php bin/console app:security:ip-unban <IP> --env=prod
  ```

### Règles WAF recommandées (Cloudflare / Infomaniak)
- **Sur `POST /admin/connexion`** : limiter le débit en bordure réseau (ex. 10 requêtes / min / IP), activer un challenge géré si pic d’erreurs `429`, et bloquer les User-Agents de scan connus.
- **Sur `POST /la-reservation`** : limiter le débit (ex. 5 requêtes / 10 min / IP) en complément de la déduplication atomique serveur (`flock` + cache PSR-6 anti-double-clic) et du délai minimal signé HMAC.


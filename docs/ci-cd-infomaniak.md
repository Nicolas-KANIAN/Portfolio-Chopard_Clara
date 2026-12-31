# Déploiement CI/CD sur Infomaniak

Ce guide décrit les réglages et le fonctionnement du déploiement atomique sur Infomaniak (environnement cible : **PHP 8.4** et **MariaDB 10.11**).

## 1. Secrets GitHub à renseigner
Dans **GitHub → Settings → Secrets and variables → Actions → Secrets** :

| Nom du secret | Description |
| --- | --- |
| `INFOMANIAK_HOST` | Nom d’hôte SSH fourni par Infomaniak |
| `INFOMANIAK_PORT` | Port SSH (laisser vide si `22`) |
| `INFOMANIAK_USER` | Utilisateur SSH de l’hébergement |
| `INFOMANIAK_SSH_KEY` | Clé privée SSH dédiée au déploiement (sans phrase de passe) |
| `INFOMANIAK_PATH` | Chemin absolu du dossier racine de déploiement sur le serveur (ex. `/home/clients/.../sites/portfolio.chopard-clara.fr`, correspondant au chemin relatif `/sites/portfolio.chopard-clara.fr`) |
| `INFOMANIAK_KNOWN_HOSTS` | *(Recommandé)* Empreinte(s) SSH vérifiée(s) du serveur au format `known_hosts` (obtenue via `ssh-keyscan -p <PORT> -H <HOST>` puis vérifiée côté Infomaniak). Si absent, `cd.yml` utilise un repli résilient en 3 tentatives `ssh-keyscan -T 15` (pause 5 s). |

> **Dossier cible du site dans le Manager Infomaniak :** avec le déploiement atomique (`releases/` + `current/` + `shared/`), règle le répertoire racine du site web dans le Manager Infomaniak sur **`/sites/portfolio.chopard-clara.fr/current/public`** afin de pointer sur la release active tout en n’exposant que `public/index.php`.

## 2. Variable GitHub pour activer le déploiement automatique sur `main`
Dans **Actions → Variables** :
- Crée la variable `DEPLOY_ENABLED` avec la valeur `true` uniquement lorsque le serveur Infomaniak est prêt.
- Tant que cette variable est absente (ou différente de `true`), le job `deploy` de `cd.yml` ne se lance jamais automatiquement (et jamais depuis `dev`).
- Chaque déploiement déclenché via `cd.yml` appelle d’abord `./.github/workflows/ci.yml` (`needs: [ci]`) : aucune mise en production n’est exécutée si la CI (SQLite + MariaDB 10.11 + `asset-map:compile`) échoue.

## 3. Architecture atomique sur le serveur (`releases/`, `shared/`, `current/`)

```text
$INFOMANIAK_PATH/
├── current -> releases/20261230_190000_de85e01   # Lien symbolique basculé de manière atomique
├── releases/                                     # 3 dernières releases conservées
│   ├── 20261230_180000_xxxxxxx/
│   └── 20261230_190000_de85e01/
└── shared/                                       # Données persistantes entre releases
    ├── .env.local
    ├── backups/                                  # 5 derniers dumps SQL pré-migration (.sql.gz)
    ├── public/
    │   ├── documents/CV-Clara-Chopard.pdf
    │   └── uploads/
    └── var/
        ├── log/
        └── security-cache/
```

Lors du **premier déploiement atomique** depuis une ancienne installation plate :
- `cd.yml` crée `shared/{var/log,var/security-cache,public/uploads,public/documents,backups}`.
- Si `shared/.env.local` n’existe pas encore mais que `$INFOMANIAK_PATH/.env.local` existe, il est copié dans `shared/.env.local` (idem pour `public/uploads`, `public/documents` et `var/security-cache` s’ils sont encore absents de `shared/`).
- Si `shared/.env.local` reste introuvable, le déploiement s’arrête immédiatement avec un message d’erreur clair.
- Dans chaque nouvelle release, des liens symboliques pointent vers `shared/.env.local`, `shared/public/uploads`, `shared/public/documents`, `shared/var/log` et `shared/var/security-cache`.
- Les migrations, le seeding, `asset-map:compile --env=prod --no-debug`, `cache:clear --env=prod --no-debug` et `cache:warmup --env=prod --no-debug` s’exécutent **avant** la bascule atomique (`ln -sfn "$RELEASE_DIR" "$DEPLOY_PATH/current_tmp" && mv -Tf "$DEPLOY_PATH/current_tmp" "$DEPLOY_PATH/current"`).
- Après la bascule, `clearstatcache(true)` est tenté en CLI ; selon la configuration Infomaniak, OPcache FPM peut mettre quelques secondes à rafraîchir le symlink (ou être vidé depuis le Manager Infomaniak si nécessaire).

### Sauvegarde BDD pré-migration
Avant `doctrine:migrations:migrate`, `cd.yml` exécute `doctrine:migrations:up-to-date --env=prod`. Si des migrations sont en attente, un dump SQL compressé (`gzip`) est généré dans `shared/backups/` en parsant `DATABASE_URL` dans un fichier temporaire `.my.cnf` en permissions `0600` (jamais de mot de passe affiché dans les logs ni sur la ligne de commande). Seuls les **5 derniers dumps** sont conservés.

### Rollback immédiat en SSH (1 ligne)
Si un problème apparaît juste après un déploiement, bascule immédiatement sur la release précédente :

```bash
cd "$INFOMANIAK_PATH" && ls -1dt releases/* && ln -sfn "$INFOMANIAK_PATH/releases/<RELEASE_PRECEDENTE>" "$INFOMANIAK_PATH/current_tmp" && mv -Tf "$INFOMANIAK_PATH/current_tmp" "$INFOMANIAK_PATH/current"
```

## 4. Fichier `shared/.env.local` à créer sur le serveur Infomaniak
Place ce fichier hors de Git dans `$INFOMANIAK_PATH/shared/.env.local` :

```dotenv
APP_ENV=prod
APP_SECRET=UNE_CLE_ALEATOIRE_LONGUE_ET_UNIQUE
DEFAULT_URI=https://portfolio.chopard-clara.fr
TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR
TRUSTED_HOSTS='^((www\.)?portfolio\.chopard-clara\.fr)$'
MAILER_DSN=smtps://ADRESSE%40chopard-clara.fr:MOT_DE_PASSE_URL_ENCODE@mail.infomaniak.com:465
MAILER_FROM=no-reply@chopard-clara.fr
CONTACT_RECIPIENT_EMAIL=chopardclara@gmail.com
CRON_SECRET=UNE_CLE_ALEATOIRE_DE_64_CARACTERES_HEX
DATABASE_URL="mysql://USER:PASS@HOST:3306/DBNAME?serverVersion=10.11.19-MariaDB&charset=utf8mb4"
```

## 5. Compte administrateur de production
Après le premier déploiement, connecte-toi en SSH dans la release active (`current/`) et crée le compte admin avec un mot de passe fort :

```bash
cd "$INFOMANIAK_PATH/current" && php bin/console app:admin:create clara@chopard-clara.fr --env=prod
```

## 6. Médias importés par le dashboard et CV PDF
- `shared/public/uploads` conserve tous les médias importés depuis la médiathèque entre deux releases.
- `shared/public/documents` conserve le CV `CV-Clara-Chopard.pdf` uploadé depuis `/admin/cv` ; le déploiement ne copie le CV par défaut que si `shared/public/documents/CV-Clara-Chopard.pdf` est absent.
- L’envoi d’e-mails depuis le formulaire de contact est **synchrone** (aucun transport Messenger asynchrone) : le champ `From` utilise `MAILER_FROM` (sur le domaine `@chopard-clara.fr`), `To` utilise `CONTACT_RECIPIENT_EMAIL` et l’adresse du visiteur est placée dans `Reply-To`.

## 7. Purge RGPD planifiée (tâche cron Infomaniak)
Pour supprimer automatiquement les messages de contact plus anciens que 12 mois, deux méthodes utilisent exactement la même logique (`ContactMessagePurger`).

### Option recommandée sur hébergement web mutualisé Infomaniak (URL HTTPS + Basic Auth)
1. **Générer un secret fort (64 caractères hexadécimaux) :**
   ```bash
   openssl rand -hex 32
   ```
2. **Ajouter le secret dans `shared/.env.local` sur le serveur Infomaniak :**
   ```dotenv
   CRON_SECRET=<valeur_generee_ci_dessus>
   ```
   Tant que `CRON_SECRET` est absent ou contient moins de 32 caractères, l’endpoint reste désactivé (mode fail-closed : réponse `503 Service Unavailable`).
3. **Configurer la tâche mensuelle dans le Manager Infomaniak (Planificateur de tâches) :**
   - **Fréquence :** mensuelle (ex. le 1er de chaque mois à `03:30`).
   - **URL à appeler :** `https://portfolio.chopard-clara.fr/cron/contact-purge`
   - **Authentification HTTP Basic Auth :**
     - Utilisateur : `cron`
     - Mot de passe : `<valeur_de_CRON_SECRET>`
   - **Important :** ne passe jamais le secret dans l’URL (`?token=...` est strictement refusé en `403` pour éviter toute fuite dans les journaux `ik-logs`).
4. **Tester sans supprimer (simulation) :**
   Appelle d’abord `https://portfolio.chopard-clara.fr/cron/contact-purge?dry_run=1` avec les mêmes identifiants Basic Auth. Tu dois obtenir un JSON `200 OK` du type `{"status":"ok","dry_run":true,"months":12,"cutoff":"YYYY-MM-DD","count":0}`.
   Un appel alternatif avec l’en-tête HTTP `X-Cron-Token: <CRON_SECRET>` est également accepté (ex. depuis `curl`).

### Option alternative en CLI / SSH
```bash
php /home/clients/.../sites/portfolio.chopard-clara.fr/current/bin/console app:contact:purge --months=12 --env=prod
```

Ajoute l’option `--dry-run` pour simuler la purge sans supprimer aucun message et afficher uniquement le nombre d’entrées concernées.

## 8. Sécurité `/admin`, `TRUSTED_PROXIES` et règles WAF recommandées

### `TRUSTED_PROXIES` (indispensable derrière reverse-proxy)
- Sur Infomaniak / reverse-proxy HTTPS, vérifie que `shared/.env.local` définit bien `TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR` (ou les IP exactes des proxies frontaux si différentes).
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
  cd "$INFOMANIAK_PATH/current" && php bin/console app:security:ip-status <IP> --env=prod
  cd "$INFOMANIAK_PATH/current" && php bin/console app:security:ip-unban <IP> --email=clara@chopard-clara.fr --env=prod
  ```
  L’option `--email` réinitialise également le compteur Symfony `limiter.admin_login_local` associé au couple `(IP, email)` en complément de `limiter.admin_login_ip` et du ban temporaire `AdminBruteForceGuard`.

### Règles WAF recommandées (Cloudflare / Infomaniak)
- **Sur `POST /admin/connexion`** : limiter le débit en bordure réseau (ex. 10 requêtes / min / IP), activer un challenge géré si pic d’erreurs `429`, et bloquer les User-Agents de scan connus.
- **Sur `POST /la-reservation`** : limiter le débit (ex. 5 requêtes / 10 min / IP) en complément de la déduplication atomique serveur (`flock` + cache PSR-6 anti-double-clic) et du délai minimal signé HMAC.

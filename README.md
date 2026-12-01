# odac.tune.audio

Site public d'**ODAC**, le registre ouvert des convertisseurs numérique-analogique.
C'est une petite application Laravel 12 + Inertia (React), sur la même pile que
mozaiklabs.fr. Le code est sous licence Apache-2.0 (voir `LICENSE`).

Le site **consomme** l'artefact que construit la CI du dépôt public ODAC. Il n'écrit
jamais dans ce dépôt, ne porte aucun compte et ne pose aucun cookie. Son seul état
est l'empreinte qu'il détient, plus la projection lisible de cet instantané.

## Ce qui est livré

**Livraison 1 : le miroir et le pointeur d'empreinte**

| route | contenu | cache |
|---|---|---|
| `GET /latest.json` | `{"version", "fingerprint", "url": "artifacts/<nom>", "entries"}` | `max-age=300, must-revalidate, public` ; ETag = empreinte stockée |
| `GET /artifacts/odac-<version>-<empreinte>.jsonl` | l'artefact, **pré-compressé en gzip** si le client l'accepte | `immutable, max-age=31536000, public` ; ETag = empreinte (`-gz` pour la version compressée) ; `Vary: Accept-Encoding` |

- **ETag** : on reprend le motif de `CirclePlaylistController` (`setEtag()` sur une
  valeur stockée), et jamais un `withEtag()` calculé sur le corps rendu. Un
  `If-None-Match` se tranche après **une seule requête indexée**, avant toute
  construction et sans lire le disque. Un test le vérifie : il compte une requête
  SQL pour un 304, et un autre test supprime le fichier avant de demander le 304.
- **Compression** : l'artefact est compressé une fois, à l'ingestion
  (`<nom>.jsonl.gz`). Ce que l'on envoie est donc compressé, quel que soit le
  réglage de nginx. Les tests lisent les octets réellement émis (nombre magique
  gzip, décompression identique à l'original). Après un déploiement, la commande
  `odac:check-mirror` refait cette mesure de l'extérieur.
- **Artefacts anciens conservés** : une adresse qui porte une empreinte sert
  toujours les mêmes octets, même après plusieurs nouvelles versions.
- **Proxys de confiance** : la liste est nommée (`ODAC_TRUSTED_PROXIES`). La valeur
  `*`, un masque plus large que /8 ou un nom d'hôte font **refuser le démarrage**.

**Livraison 2 (début) : la lecture publique**

- `GET /` : la liste, paginée côté serveur par 48. Les filtres passent dans la
  chaîne de requête : `q` (marque, modèle, alias), `brand`, `kind`, `contested`,
  `doubt`. Les fiches remplacées n'apparaissent pas dans la liste.
- `GET /<marque>/<modèle>` : la fiche, **groupée par preuve**. Elle montre un bloc
  par revendication avec sa citation, affichée une seule fois. Vient ensuite un
  récapitulatif où chaque valeur renvoie à son bloc. Les règles d'affichage :
  - une raison (`to_be_measured`, etc.) s'affiche en clair, jamais comme une case
    vide ;
  - « cette source décrit la gamme, pas ce modèle » est signalé franchement ;
  - un champ **contesté** montre toutes les valeurs rivales avec leur preuve et
    leur poids, et nomme celle que la construction a retenue ;
  - un champ sans preuve est marqué « sans preuve » ;
  - le doute ouvert apparaît en haut de la fiche.
- **301** pour un alias de graphie et pour une fiche remplacée (`superseded_by`).
  Un alias « voisin » ne répond pas, et la recherche ne le trouve pas non plus.
- ETag de fiche calculé sur des valeurs stockées (empreinte, identifiant, version
  des assets) ; `Cache-Control: max-age=300, public` ; `Vary: X-Inertia`.

**Livraisons 3 et 4 : l'interface complète** (thème sombre, barre latérale, FR/EN)

| route | page |
|---|---|
| `GET /` | accueil : recherche, aperçu de la base, contributeurs et sources les plus cités |
| `GET /devices` | la liste (anciennement `/?q=…`, qui répond désormais un 301 vers `/devices?q=…`) ; filtres `q`, `brand`, `kind`, `level` (au moins, 2 ou 3), `identified` (1 ou 0), `family`, `contested`, `doubt` ; l'ancien `level=1` se lit `identified=1` |
| `GET /brands`, `/chips` | marques et familles de puces, avec leurs comptes |
| `GET /stats` | répartition par type, niveau, identification, marque, famille ; contributeurs et sources |
| `GET /health` | identification, complétude niveaux 2 et 3, champs les moins renseignés, signaux |
| `GET /compare?d[]=<id>&d[]=<id>` | 2 à 4 appareils côte à côte, écarts mis en évidence |
| `GET /contribute`, `/help` | comment contribuer (PR GitHub + DCO), FAQ |

- **Deux mesures séparées**, calculées à l'ingestion :
  - **identification** (colonne `identified`) : une identité USB exacte
    (VID et PID) **ou** une `device_match`. C'est la porte du niveau 1 de
    `vocabulary/completeness`. Elle dit si un lecteur peut *reconnaître*
    l'appareil, et ne dépend pas du vocabulaire ;
  - **niveau de contenu** (colonne `level`) : 2 ou 3 si la liste de champs
    est complète (le 3 sur le 2), sinon 0 (« sous le niveau 2 »). Le niveau 1
    n'existe plus comme niveau. Sans vocabulaire : inconnu.

  Jusqu'au 2026-11-26, les deux mesures tenaient en un seul chiffre, et le
  contenu était testé d'abord. Sur l'artefact du 2026-11-25, **89 des 91
  fiches** affichées au niveau 2 n'avaient aucune identité : décrites, mais
  qu'aucun lecteur ne pouvait reconnaître. Sur 373 appareils, **3 sont
  identifiés** (USB), aucun par `device_match`.
- **Chiffres** : calculés une fois par empreinte (`CatalogueStats`, cache de
  l'application), depuis la projection et l'artefact local. Aucun appel réseau.
- **Langues** : `?lang=fr|en`, puis le cookie de préférence `odac_lang` (posé
  par le sélecteur, dans le navigateur ; le serveur n'en pose jamais), puis
  `Accept-Language` (français si la première langue est le français, anglais
  sinon). Dictionnaires : `resources/js/i18n/{fr,en}.json`, un test vérifie
  qu'ils ont les mêmes clés. Les noms de champs et les citations ne se
  traduisent pas. Chaque page porte `hreflang` (fr, en, x-default = en) et
  `Vary: X-Inertia, Accept-Language, Cookie` ; le miroir ne varie pas.
- Toutes les pages de lecture ont un ETag calculé sur des valeurs stockées
  (empreinte, adresse, version des assets, langue).

Pas encore faits : l'API `/api/*` documentée en OpenAPI, le formulaire de
contribution et la connexion OAuth.

## Le contrat avec l'artefact

Le format suit le dépôt public `ODAC-Project/ODAC` : `tools/build.py` et
`docs/CONSUMING.md`.

- **Source** : `ODAC_SOURCE` donne l'URL de `latest.json` lui-même, par défaut
  `https://raw.githubusercontent.com/ODAC-Project/ODAC/main/dist/latest.json`. On
  peut aussi donner le dossier `dist/`. Le champ `url` du pointeur est un **nom de
  fichier nu**, résolu **à côté** de `latest.json`, donc dans le même dossier.
- **Empreinte** : `sha256(corps)[:16]`, exactement le calcul de `build.py`. Le
  champ `url` doit valoir `odac-<version>-<empreinte>.jsonl`.
- **Une ligne** : `{"type", "id", "data"}`, avec un type parmi `brand`,
  `chip_family`, `interface`, `vocabulary` et `device`. Une entrée de vocabulaire
  peut être du texte simple ; une marque et un appareil sont des objets.
- **Un appareil** :
  - ses faits résolus sont les **clés de premier niveau** de `data`. Les clés
    `id`, `brand`, `model`, `kind`, `aliases`, `usb`, `inputs`, `evidence`,
    `contested` et `open_doubt` n'en sont pas, ni les clés `_…`, qui sont le
    commentaire des curateurs et ne s'affichent jamais comme des faits ;
  - `data.brand` est l'identifiant de l'entité marque (`audio_gd`). Il peut
    différer du premier segment de l'identifiant (`audio-gd/…`) ;
  - `aliases` est une liste de `{relation, text}`. Un alias non typé est lu comme
    un voisin, par prudence ;
  - `evidence` associe à chaque champ `{claim, names_subject, source:{kind, url, quote, read_on}, submitted_by}`.
    Les clés des entrées s'écrivent `inputs.<interface>.<champ>` ;
  - `contested` associe à chaque champ une liste de valeurs `{value, weight, claims, chosen, claim, source, …}` ;
  - `open_doubt` vaut `{raised_on, text}`.
- **Le niveau atteint** n'est pas dans l'artefact. Il se calcule à partir de
  `vocabulary/completeness` (voir plus haut).

Un artefact incohérent est **refusé en entier** : empreinte fausse, nombre
d'entrées différent, ligne invalide, doublon, identifiant hors motif ou appareil
sans `kind`. Le site continue alors de servir l'instantané précédent.

**Mesure sur le vrai artefact** (`odac-2026.11.25-9237787e4341db0e.jsonl`, 735
entrées, 373 appareils), dans Docker avec PHP 8.4 :

- l'ingestion complète prend 1,8 s, avec un pic de mémoire PHP de 36 Mo (64 Mo
  pour le processus) ;
- les 373 fiches se construisent sans erreur en 1,2 s ;
- le miroir envoie **330 840 octets** compressés pour 5 548 535 octets bruts, soit
  94 % de gain ;
- un 304 sur `latest.json` répond en 40 ms environ avec `artisan serve` ;
- 9 alias de graphie redirigent en 301.

Les fixtures de test (`tests/Fixtures/odac/`) suivent ce format, mais leur contenu
est inventé : marques fictives, citations neutres, adresses `example.org`. Aucune
citation de fabricant n'est versée dans ce dépôt.

## Développement local

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan odac:ingest --source=tests/Fixtures/odac/dist
php artisan serve
```

Tests : `vendor/bin/pest`. Avec le PHP 8.6 de Homebrew, Laravel 12 émet des
avertissements de dépréciation, et l'un d'eux fait échouer un test 404. Les tests
passent sous PHP 8.4, la version visée en production :

```bash
docker run --rm -v "$PWD":/app -w /app php:8.4-cli php vendor/bin/pest
```

## Déploiement (non exécuté)

Cible : l'ancien VPS (Contabo). Les conteneurs sont prévus pour cohabiter avec ce
qu'il héberge déjà : ils n'écoutent que sur `127.0.0.1:8080`.

### 1. Conteneurs

```bash
git clone <dépôt> /opt/odac-site && cd /opt/odac-site
cp .env.example .env    # remplir APP_KEY, ODAC_SOURCE, éventuellement ODAC_CONTRIBUTE_URL
docker compose build
docker compose run --rm odac-app php artisan key:generate --show   # copier dans .env
docker compose up -d
docker compose exec odac-app php artisan migrate --force
docker compose exec odac-app php artisan odac:ingest
```

Trois services :

- `odac-app` : PHP-FPM 8.4 ;
- `odac-scheduler` : `schedule:work`, qui lance `odac:ingest` toutes les 10 minutes
  (`withoutOverlapping`) ;
- `odac-nginx` : nginx avec les fichiers publics de la même image.

La base SQLite et les artefacts vivent dans des volumes (`odac-db`,
`odac-storage`) et survivent à un redéploiement.

### 2. Variables

| variable | rôle |
|---|---|
| `APP_KEY` | requis par Laravel, même sans session |
| `APP_URL` | `https://odac.tune.audio` (redirections et liens de pagination en https) |
| `ODAC_SOURCE` | URL de `latest.json` (par défaut celle de GitHub), du dossier `dist/`, ou un chemin local |
| `ODAC_FINGERPRINT` | `sha256-16`, le calcul de `tools/build.py` |
| `ODAC_TRUSTED_PROXIES` | vide avec ce montage (voir plus bas) ; jamais `*` |
| `ODAC_CONTRIBUTE_URL` | page de contribution sur mozaiklabs.fr ; vide = pas de bouton |
| `ODAC_MAX_ARTIFACT_BYTES`, `ODAC_HTTP_TIMEOUT` | garde-fous de l'ingestion |
| `SESSION_DRIVER` | **`file`** en production (voir « Contribution » plus bas) ; jamais `array` |
| `ODAC_PROPOSALS_OPEN` | `false` par défaut : `/proposer`, `/proposer/fiche` et la connexion répondent 404 |
| `ODAC_MOZAIK_URL`, `ODAC_MOZAIK_CLIENT_ID` | serveur OAuth de mozaiklabs.fr et client `odac-site` (public, PKCE : aucun secret) |
| `ODAC_GITHUB_TOKEN` | jeton à grain fin du **compte robot** d'ODAC ; vide = rien ne part sur GitHub |
| `ODAC_GITHUB_HEAD_REPO` | facultatif : la bifurcation du robot, s'il ouvre ses PR depuis elle |
| `ODAC_RESEND_KEY`, `ODAC_NOTIFY_FROM`, `ODAC_NOTIFY_TO` | courriel au curateur ; `ODAC_NOTIFY_TO` = liste séparée par des virgules, 5 adresses valides au plus ; l'un des trois vide (ou aucune adresse valide) = aucun courriel |
| `ODAC_LEGAL_CONTACT_URL` | contact cité par `/conditions` et `/confidentialite` ; vide : contact@mozaiklabs.fr |

### 2 bis. Contribution (/proposer)

Fermée par défaut, et fermée tant que `config('odac.legal.validated')` est faux,
quoi que dise `ODAC_PROPOSALS_OPEN` : ce drapeau est écrit dans le code, avec la
version des textes (`config('odac.legal.version')`). Il est passé à `true` le
01/12/2026 avec les textes en version 2026-12-01 (`resources/js/Pages/Legal/`,
et le texte du consentement sur mozaiklabs.fr), sur décision de Bertrand, sans
relecture de juriste. Toute modification d'un texte change sa version.

- **Conservation** : une proposition est effacée de ce site 12 mois après son
  envoi (`model:prune`, chaque jour, par le planificateur) ; la durée est
  dans `config('odac.proposals.retention_months')` et dans `/confidentialite`.

- **`SESSION_DRIVER=file`** dans le `.env` du serveur **avant** le déploiement qui
  apporte la contribution. Avec `array`, la session ne survit pas à la requête :
  la connexion échoue et chaque envoi finit en 419. Seules les routes de
  contribution ont une session ; les pages de lecture restent sans cookie.
- **Connexion** : OAuth 2.0 (code + PKCE) contre mozaiklabs.fr, client
  `odac-site`, adresse de retour unique `https://odac.tune.audio/connexion/mozaiklabs/retour`.
  Le client est public : aucun secret à poser ici. Le site lit
  `GET /api/v1/odac/identity`, qui rend un identifiant propre à ODAC (ni numéro
  de compte, ni nom, ni adresse) et l'état du consentement.
- **Consentement** : recueilli et conservé sur mozaiklabs.fr
  (`/odac/consentement`). Sans consentement à jour, la personne y est envoyée
  une fois, puis la connexion reprend.
- **Anonymat** : le pseudonyme est facultatif ; sans lui, la contribution est
  signée `anonymous`. Aucun texte libre ne part sur GitHub sans être neutralisé
  (mentions `@`, `#123`, liens, mise en forme : `App\Support\Odac\GitHubText`).
- **Robot** : chaque proposition devient une PR sur ODAC-Project/ODAC, ouverte
  par le compte robot avec `ODAC_GITHUB_TOKEN` (fichier `proposals/site/<date>-<n>.json`
  sur la branche `site/proposition-<n>`). Jeton vide : la proposition attend dans
  la file (`php artisan odac:proposals`) et le courriel du curateur le dit. Jamais
  le jeton d'une personne.

### 3. Cron d'ingestion

Rien à ajouter si le service `odac-scheduler` tourne. Sans lui, on passe par le
crontab de l'hôte :

```
* * * * * cd /opt/odac-site && docker compose exec -T odac-app php artisan schedule:run >> /dev/null 2>&1
```

Une ingestion lit `latest.json`, soit quelques centaines d'octets. Elle ne
télécharge l'artefact que si l'empreinte a changé.

### 4. nginx frontal (TLS)

Le compose **ne publie que `127.0.0.1:8080`**. Il ne lance ni nginx sur 80/443 ni
certbot : le TLS revient au nginx frontal du serveur. `docker/nginx.conf` est la
configuration du nginx **interne** au compose. Celui-ci ne fait confiance à
`X-Forwarded-For` que depuis la passerelle `172.30.57.1`, le sous-réseau fixé dans
`compose.yaml`, par lequel arrive une connexion vers le port publié. PHP voit donc
le client dans `REMOTE_ADDR`, et `ODAC_TRUSTED_PROXIES` reste vide.

Bloc à ajouter au nginx frontal :

```nginx
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name odac.tune.audio;
    # ssl_certificate / ssl_certificate_key : ceux du frontal (Let's Encrypt)

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $remote_addr;   # écrase, ne concatène pas
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_http_version 1.1;
        gzip off;   # l'artefact est déjà compressé derrière
    }
}
server {
    listen 80;
    listen [::]:80;
    server_name odac.tune.audio;
    return 301 https://$host$request_uri;
}
```

### 5. Vérifier après chaque déploiement

Quand un déploiement apporte une migration qui change la projection (par
exemple la colonne `identified`, le 2026-11-26), il faut reprojeter sans
attendre une nouvelle empreinte. Sinon, la colonne garde sa valeur par défaut
jusqu'au prochain artefact :

```bash
docker compose exec odac-app php artisan migrate --force
docker compose exec odac-app php artisan odac:ingest --force
```

Cette commande mesure les octets réellement envoyés et vérifie le 304 et le cache :

```bash
docker compose exec odac-app php artisan odac:check-mirror https://odac.tune.audio
```

Elle donne aussi la taille compressée de l'artefact. **La question du CDN se
repose au-delà de 1 Mo compressé.**

## Points ouverts

1. **Adresse d'une fiche** : décidée, c'est `odac.tune.audio/<marque>/<modèle>`,
   sans préfixe. Les premiers segments `artifacts`, `api`, `dist`, `odac`, `build`,
   `storage` et `up` sont réservés : ils ne peuvent pas servir de nom de marque.
2. **Adresse du miroir, à confirmer** : `docs/CONSUMING.md` annonce un miroir
   MozAIk Labs « URL to be announced » sans fixer de chemin. On garde donc
   `/latest.json` et `/artifacts/<nom>`. Une fois l'adresse choisie, il faudra
   l'écrire dans `CONSUMING.md`. Le même texte promet aussi un miroir « derrière un
   CDN », alors que la décision actuelle est un VPS sans CDN.
3. **Niveau de complétude** : tranché le 2026-11-26. L'identification est une
   mesure à part, pas un niveau (voir plus haut).

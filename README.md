# Picsou

Picsou est l'application de budget de Marc, au jour le jour : l'argent disponible aujourd'hui, ce qui sort et entre d'ici la prochaine entrée,
des enveloppes (Épicerie, Essence, etc.) et une vue claire de ce qui entre et de ce qui sort.
Application web installable sur Android, PHP sans cadriciel et sans Composer, comme Tchin. Un seul usager.

## Contexte technique

| Élément | Valeur |
|---|---|
| Web | Apache 2.4 sur 127.0.0.1:8080 seulement. Vhost `picsou.interne` (nom interne) tant que Cloudflare Access n'est pas en place |
| PHP | 8.6 FPM, pool `picsou` (open_basedir, disable_functions, sessions dans /var/lib/php/sessions-picsou) |
| Base | MariaDB 12.3, base `picsou`, compte `picsou`@`localhost` limité à SELECT, INSERT, UPDATE, DELETE, LOCK TABLES (aucun DDL) |
| Code | `/var/www/picsou` (dépôt git, root:picsou, 640/750). Écriture seulement dans `storage/` |
| Secrets | `/etc/picsou/picsou.env` (640 root:picsou) : base, mode d'accès, Cloudflare Access, CSP, webhook Home Assistant |
| Dépendances | Aucune, sauf ECharts 6.1.0 (fichier minifié officiel, intégrité sha512 vérifiée, `public/vendor/`). Polices Inter et Space Grotesk locales |

## Carte du code

| Fichier | Rôle |
|---|---|
| `public/index.php` | Point d'entrée : /sante, Cloudflare Access, session, CSRF, puis les routes |
| `src/bootstrap.php` | env(), db(), q(), reglage() (seule lecture des réglages), session, CSRF, en-têtes, jeton Access, tentatives |
| `src/calculs.php` | Calculs purs, sans base : montants, calendrier, enveloppes, report, projection, récurrences, jumelage, Sankey, rapprochement, dettes |
| `src/donnees.php` | Lecture pour les écrans. Toutes les sommes passent par la vue `lignes_comptees`. Lectures groupées (Accueil en 13 requêtes) |
| `src/ecritures.php` | Écritures : saisie, solde vu à la banque, relevé de placement, budget (`enregistrer_budget`), validation des réglages |
| `src/import.php` | Importeur (validation, empreintes, quarantaine, disparues et garde-fou, rapprochement, annulation), appariement des virements, jumelage |
| `src/vues.php` | Gabarit, barre de navigation, composants (`champ`, `cache`, `case_cocher`, `options`, `pastille`, `nav_mois`), courbe SVG |
| `src/vues_admin.php` | Formulaires des Réglages, une fonction par formulaire, un champ par ligne |
| `src/webauthn.php` | Clés d'accès, repris de Tchin et revu (RP et origine depuis l'environnement, crossOrigin refusé) |
| `src/routes/*.php` | connexion, accueil (Aujourd'hui, Plus, Journal), enveloppes, saisie, transactions (À classer, Mouvements à confirmer), mois (`/mois` : Flux, Entrées, À venir, Tendances; `/avoir` : Valeur nette, Dettes, Placements; anciennes adresses en 303), admin (Réglages) |
| `bin/essais.sh` | Essais du code dans la copie de travail (syntaxe, tests sur une base d'essai neuve, versions, valeurs codées en dur), lancés par `projet-git commit` et `projet-git publier` |
| `bin/verifier.sh` | Vérification de l'application en ligne, lancée par `projet-git publier` après la publication (en root) : doit finir par « Tout est beau. ». N'applique jamais de migration sur `picsou` : il échoue s'il en reste une en attente. Écrit une session de test dans le dossier de sessions de production, supprimée à la sortie (trap) |
| `bin/migrer.sh` | Migrations en root, avec registre et somme de contrôle |
| `bin/importer.php` | Importeur en ligne de commande (usager picsou). Appelé par l'outil MCP `picsou_deposer_import` |
| `bin/reclasser.php`, `bin/apparier.php` | Reclasser l'historique avec les règles, apparier les virements de l'historique. Toujours `--essai` d'abord (usager picsou) |
| `bin/etat.php` | État pour la synchro (outil MCP `picsou_etat`) |
| `bin/lien-inscription.php` | Lien d'inscription à usage unique (première clé d'accès, mot de passe de secours) |
| `bin/quotidien.php` | Cron : bilan mensuel, ménage des imports, purge des imports refusés et des alertes (`purge_jours`), alertes Home Assistant. `--essai` : annonce sans rien faire |
| `bin/sauvegardes.sh` | Cron root : copies hebdomadaires (4) et mensuelles (6) du dump quotidien; chiffrement `age` vers l'extérieur, inactif tant que `SAUVEGARDE_CLE_AGE` et `SAUVEGARDE_DESTINATION` sont vides |
| `bin/nombres.php` | Contrôle « aucune valeur codée en dur » |
| `db/migrations/` | 0001 schéma, 0002 réglages, 0003 à 0005 placements et classement Hunch, 0006 à 0018 corrections (réglages, appariement, clés étrangères, objectif d'épargne, réglages avancés). Ne jamais modifier une migration appliquée. `db/depart.sql` : données de départ (une seule fois) |
| `tests/` | run.php (calculs), integration.php (importeur, jumelage, restauration), ecrans.php (écrans en action) |
| `deploy/` | Copies de référence : vhost, pool, cron (dont le ménage des sessions), logrotate, outil MCP |
| `public/app.css` | Jetons en tête (tailles `--t-1` à `--t-6`, rayons `--r-1` à `--r-3`, espacements `--e-1` à `--e-5`), couleurs en `light-dark()`, puis composants. Le dernier bloc (« R-43 ») est l'identité « le registre » : le retirer redonne l'apparence d'avant |

## Règles de calcul

- Disponible aujourd'hui = soldes des comptes inclus (chèques), plus les saisies pas encore à la banque, moins les sorties connues d'ici la prochaine entrée, moins (réglage) ce que les enveloppes vont dépenser d'ici là. L'épargne est montrée à côté.
- Prochaine entrée : la première entrée attendue d'au moins `entree_horizon_min_cents` (500 $). Une plus petite reste dans la courbe et dans « Entre », mais ne ferme pas la période.
- Une sortie en retard (pas vue à la banque) reste retranchée pendant `retard_garde_jours` (14 jours).
- Saisie « Débit » ou « Crédit » : sans compte choisi, elle prend `saisie_compte_debit` ou `saisie_compte_credit`; une saisie par débit baisse donc le disponible tout de suite. Une saisie par carte restée seule après une synchro est une « saisie sans ligne de banque » (page Saisie, Aujourd'hui).
- Virements et paiements : les deux jambes entre comptes suivis sont appariées (`lien_virement_id`, chacune vers l'autre; montants opposés, comptes différents, `virement_fenetre_jours`, candidat unique dans les deux sens). Une jambe seule plus vieille que la fenêtre va dans « Mouvements à confirmer » (À classer); la décision de Marc est gardée (`mouvement_confirme`) et n'est jamais refaite par `bin/reclasser.php`.
- Flux : un versement vers un compte de type prêt (jambe appariée) compte en sortie, sous « Remboursement de prêts ». Les paiements de carte de crédit restent exclus (les achats sont comptés sur la carte).
- Un dépôt positif dans un compte chèques ou épargne, sans catégorie Hunch « Income », est proposé comme revenu, à confirmer; la règle de repli par catégorie Hunch ne s'y applique pas.
- Comptant du mois : retraits reconnus par `retrait_motifs` contre dépenses saisies comptant. Un repère seulement, aucun calcul n'en dépend.
- Un doute (compte non concilié, connexion bancaire en panne, aucun solde, aucune entrée attendue) remplace le chiffre par « non concilié ».
- Enveloppe : disponible = budget de la période + report + ajustements et transferts; reste = disponible moins dépensé. Le report se recalcule toujours, il n'est jamais stocké. Le budget (table `budget`) est la seule source du prévu.
- Montant par jour = reste divisé par les jours restants (aujourd'hui compris), arrondi vers le bas. Reste négatif : dépassement affiché.
- États : attention à 10 points d'avance sur le temps écoulé, trop vite à 25 (réglages).
- Une transaction compte si elle est active et comptée (vue `lignes_comptees`). En attente, disparue, en quarantaine, ignorée ou absorbée par un jumelage : ne compte pas. Virements et paiements de carte : ni dépense ni revenu.
- Une enveloppe est une catégorie du groupe « enveloppe » (sortir la catégorie du groupe la retire, sans perdre son budget).
- Jumelage : la ligne de la banque fait foi pour le montant; la saisie donne l'enveloppe, la note et la date d'achat. Automatique seulement si tout concorde et qu'il n'y a qu'un candidat dans les deux sens. Comptant jamais jumelé. Pourboire et groupes : proposés seulement.

## Synchro

Un seul chemin : l'outil MCP `picsou_deposer_import` écrit dans `storage/imports` et lance `bin/importer.php` sous l'usager picsou.
Format : voir l'en-tête de `src/import.php`. Le fichier est refusé en entier (rien d'écrit) s'il est invalide, si le nombre ou la somme
d'une fenêtre ne concorde pas avec ce que Hunch annonce, ou si plus de `import_disparues_max_pct` (20 %) des lignes déjà connues disparaîtraient.
Les comptes portent encore un identifiant provisoire `csv:` : saisir le vrai `accountId` de Hunch dans Réglages, Comptes avant la première synchro. Même fichier deux fois : aucun effet. Annuler : Administration, Données.

## Publier un changement

Règle commune à tous les projets du serveur : `/opt/kaifi/README.md`, section « Git, la règle ». On ne modifie jamais un fichier directement dans `/var/www/picsou`.

1. Ouvrir la copie de travail : `/opt/kaifi/bin/projet-git travail picsou`, puis éditer dans `/root/travail/picsou` (root).
2. Si `public/app.js` ou `public/app.css` change : monter `APP_VERSION` dans `src/changelog.php` (les adresses portent `?v=APP_VERSION`) et mettre la même version dans `public/sw.js` (`CACHE` et `STATIC`).
3. Ajouter l'entrée au journal (`src/changelog.php`), en français simple, sans tiret long ni moyen.
4. Un commit par étape : `/opt/kaifi/bin/projet-git commit picsou "message"`. Il lance `bin/essais.sh` (toute nouvelle migration y passe sur `picsou_essai`) et ne valide rien si un essai échoue.
5. Mettre en production : `/opt/kaifi/bin/projet-git publier picsou`. Il relance les essais, publie, remet les permissions (root:picsou, fichiers en 640, dossiers en 750), lance `bash bin/verifier.sh` (doit finir par « Tout est beau. ») et pose l'étiquette `v` suivie de la version si elle a monté. Revenir en arrière : `/opt/kaifi/bin/projet-git retour picsou`.
6. Nouvelle migration : après accord de Marc, `/opt/kaifi/bin/projet-git publier picsou --migrations` fait un dump de la base, publie, puis lance `bin/migrer.sh picsou`.

## Mise en ligne (en attente)

1. Créer l'application Cloudflare Access sur picsou.kaifi.ca (courriel de Marc seulement), noter l'audience (AUD) et le domaine d'équipe.
2. Dans `/etc/picsou/picsou.env` : `ACCESS_EQUIPE=<équipe>.cloudflareaccess.com`, `ACCESS_AUD=<aud>`, `ACCES_MODE=cloudflare`.
3. Dans le vhost : `ServerName picsou.kaifi.ca` (garder `ServerAlias picsou.interne` n'est pas utile en mode cloudflare). `apache2ctl configtest && systemctl reload apache2`.
4. Tester : sans jeton, 403; avec Access, la page de connexion. Puis le lien d'inscription.
5. Désactiver Rocket Loader et toute injection de script de Cloudflare sur ce nom.

## Licence

Logiciel privé de Marc (marc3k18). Tous droits réservés : voir `LICENSE`.

Composants de tiers inclus dans le dépôt :

| Composant | Fichier | Licence |
|---|---|---|
| Apache ECharts 6.1.0 | `public/vendor/echarts-6.1.0.min.js` | Apache License 2.0 |
| Inter (police) | `public/polices/inter-*.woff2` | SIL Open Font License 1.1 |
| Space Grotesk (police) | `public/polices/space-grotesk-*.woff2` | SIL Open Font License 1.1 |
| Archivo (police) | `public/polices/archivo-latin.woff2` | SIL Open Font License 1.1 |

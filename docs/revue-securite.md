# Revue de sécurité (étape 6, 25 novembre 2026)

Faite avec les skills secure-code-guardian et security-reviewer du serveur. Outils automatiques (semgrep, gitleaks) absents du serveur :
revue manuelle, appuyée par les tests (tests/integration.php, tests/ecrans.php) et par bin/verifier.sh.

## Constats corrigés

| Gravité | Constat | Correction |
|---|---|---|
| Élevée | L'outil MCP picsou_deposer_import tourne en root et suivait un lien symbolique dans storage/ (dossier contrôlé par l'usager picsou) : un chown root pouvait viser n'importe quel fichier | Ouverture sans suivre les liens (O_NOFOLLOW, dir_fd), chown sur le descripteur ouvert |
| Élevée | bin/sauvegardes.sh (root) écrivait son état dans storage/ : même risque | État écrit dans /etc/picsou (dossier de root) |
| Moyenne | La reconfirmation par mot de passe n'entrait pas dans le délai croissant | Comptée avec les autres échecs de connexion |
| Faible | Le jeton CSRF était copié dans le journal des modifications (catégories) | Retiré avant la journalisation |
| Faible | La recherche de transactions mettait le nom du marchand dans l'adresse (journaux Apache) | Recherche par POST |
| Faible | verifier.sh écrivait la session de test en root dans le dossier de sessions de picsou | Écrite par l'usager picsou |

## Vérifié

- Accès : mode local (nom interne seulement, rien qui vient du tunnel) tant qu'Access n'existe pas; picsou.kaifi.ca répond 403. Jeton Access vérifié en PHP (signature RS256, aud, iss, exp, nbf, courriel), testé avec une clé générée.
- Connexion : clé d'accès (vérification de l'usager exigée, défi à usage unique de 180 s, origine, rpId, crossOrigin refusé, compteur), mot de passe Argon2id, délai croissant après 5 échecs compté pour le compte, identifiant de session changé à la connexion, inscription seulement par lien à usage unique haché en base.
- Session : cookie __Host-picsou, Secure, HttpOnly, SameSite=Lax, 12 h d'inactivité, 7 jours au plus, sessions propres au pool, Clear-Site-Data à la déconnexion.
- CSRF sur chaque POST (champ ou en-tête X-CSRF) et Origin vérifiée; aucune modification par GET (testé).
- CSP stricte sans script ni style en ligne (vérifiée sur chaque écran), infobulles des graphiques en texte sur canvas, données des graphiques par fetch.
- SQL : requêtes préparées; les seuls morceaux assemblés viennent de listes fermées (noms de colonnes validés, table permise).
- Sortie HTML : tout passe par e(); un marchand <script> s'affiche en texte (testé). CSV : formules neutralisées.
- Base : compte de l'app sans DDL; migrations en root.
- Service worker : liste fermée de fichiers statiques, aucune page en cache; Cache-Control no-store sur toutes les réponses dynamiques.
- Aucun numéro de compte complet (4 chiffres au plus, contrainte en base), aucune clé de banque ni de Hunch sur le serveur.

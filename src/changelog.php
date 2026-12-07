<?php
declare(strict_types=1);
// Changelog shown in the app (user-facing, in French). Most recent first. APP_VERSION must match (bin/verifier.sh).
const APP_VERSION = '0.12.0';
const JOURNAL = [
    ['0.12.0', '2026-11-26', [
        'Les onglets Aujourd\'hui, Enveloppes, Mois et Avoir sont maintenant en haut, sous le nom Picsou, comme dans Tchin. Sur ordinateur aussi.',
        'Nouveau menu en haut à droite, avec ton initiale : Transactions, Réglages, Journal des changements et Me déconnecter. L\'onglet Plus n\'existe plus.',
        'Des icônes devant les titres de section. Le bouton pour ajouter une dépense reste en bas à droite.',
    ]],
    ['0.11.0', '2026-11-26', [
        'Fin des corrections de l\'audit : le mode d\'emploi du code (README) est à jour. Ce qui reste à faire de ton côté est dans le rapport (identifiants Hunch, récurrences à vérifier, taux de tes dettes, clé de sauvegarde, file « À classer »).',
    ]],
    ['0.10.5', '2026-11-26', [
        'Apparence : un seul jeu de tailles, d\'arrondis et d\'espacements partout, et le thème sombre suit maintenant ton cellulaire sans doublon. Les montants des tableaux sont alignés à droite, le texte à gauche. Le grand chiffre est le même partout.',
        'Navigation regroupée : la barre du bas devient Aujourd\'hui, Enveloppes, Mois, Avoir et Plus. « Mois » réunit Flux, Entrées, À venir et Tendances (et le bilan du mois); « Avoir » réunit Valeur nette, Dettes et Placements; « Plus » garde Transactions, Réglages et Journal. Les anciennes adresses mènent à la nouvelle place.',
        'Aujourd\'hui : le calcul du disponible est montré en lignes (comptes chèques, ce qui sort, rythme des enveloppes), et une liste « À faire » remplace les bandeaux et les tuiles : chaque ligne mène à l\'écran qui règle le problème.',
        'Sur ordinateur (écran de 900 px et plus) : la barre de navigation passe à gauche avec ses libellés, le contenu s\'élargit, et la page Aujourd\'hui se présente en deux colonnes (le disponible à gauche, « À faire » et les enveloppes à droite). Sur le cellulaire, rien ne change.',
        'Couleurs des catégories : la couleur choisie dans Réglages se retrouve maintenant dans le graphique des tendances, sur les cartes d\'enveloppe et dans la liste du Flux.',
        'Réglages : la page ne montre plus que les réglages que tu changes vraiment (19). Les réglages techniques sont dans « Réglages avancés », au bas de la page.',
        'Réglages, Comptes : une liste simple (nom, type, solde, état); chaque compte a sa page, avec « Solde vu à la banque » en haut et ses propriétés repliées. Les champs de dette, de régime et d\'objectif n\'apparaissent que pour le type de compte qui s\'en sert. Depuis « À faire », un toucher mène au solde à vérifier.',
        'Règles de classement : le champ « Catégorie donnée par Hunch » est maintenant dans le formulaire. Les règles qui s\'en servent s\'affichent « Hunch : Shopping » au lieu d\'un texte vide.',
        'Annuler un import ou ignorer une transaction demande maintenant une confirmation, avec ce qui sera défait. Les petits liens et les sections repliables sont plus grands au toucher.',
        'Transactions : la liste ne s\'arrête plus en silence à 200 lignes. Un bouton « Voir les suivantes » mène aux plus anciennes, en gardant ta recherche.',
        'À venir : chaque récurrence mène directement à son formulaire, et un bandeau rappelle combien il en reste à vérifier (celles que Picsou a détectées seul).',
        'Saisie : ton dernier mode de paiement est coché d\'office sur ce cellulaire; un revenu n\'exige plus de mode de paiement; le message dit « Revenu enregistré » ou « Remboursement enregistré » selon le cas.',
        'En thème clair, la barre du haut du cellulaire est maintenant claire elle aussi (foncée en thème sombre).',
        'Mois, Flux : une section « Abonnements » regroupe tes abonnements par marchand avec leur total sur 12 mois et leur fréquence.',
        'Sans réseau (mode avion), la saisie affiche « Pas de réseau. Ta saisie est gardée : réessaie dans un instant. » et le formulaire reste rempli.',
        'Nouvelle apparence « le registre » (à essayer, facile à retirer) : fond vert pâle de papier de registre, une seule police (Archivo) avec des chiffres serrés et alignés, rouge seulement pour un dépassement ou un solde négatif, vert pour les entrées, laiton pour le bouton d\'ajout et l\'élément choisi. Les jauges d\'enveloppe ont un repère qui montre où devrait en être la dépense aujourd\'hui.',
    ]],
    ['0.10.4', '2026-11-26', [
        'Rangement du code (aucun changement visible) : code inutile retiré, fonctions en double réunies, fonctions rangées au bon endroit, formulaires de l\'administration réécrits ligne par ligne.',
        'L\'Accueil s\'affiche plus vite : 13 lectures de la base au lieu de 164, pour exactement les mêmes chiffres.',
    ]],
    ['0.10.3', '2026-11-25', [
        'Administration : quand un enregistrement échoue pour une raison technique, la cause est maintenant notée dans le journal du serveur (l\'écran garde un message simple).',
        'Administration : une règle ou une récurrence ne peut plus pointer vers un compte ou une catégorie qui n\'existe pas (message clair), et la fenêtre et la tolérance d\'une récurrence ont des bornes. La base le vérifie aussi.',
        'Serveur : les fichiers de session de plus de 7 jours sont effacés chaque nuit (avant, ils s\'accumulaient pour toujours).',
        'Serveur : les journaux de Picsou sont maintenant archivés chaque mois (12 mois gardés). Le petit script d\'import CSV qui avait servi une seule fois est supprimé.',
        'Sauvegardes : les copies chiffrées hors du serveur sont prêtes, mais inactives tant que tu n\'as pas donné ta clé publique et la destination (voir docs/changements-hors-picsou.md, section 4). Correction : le script des copies s\'arrêtait quand le dossier hebdomadaire était encore vide.',
        'Ménage : les imports refusés et les alertes envoyées de plus d\'un an sont effacés chaque nuit (réglage « conservation »). Le journal des modifications et l\'historique des imports sont toujours gardés.',
        'Saisie : deux envois de la même dépense exactement en même temps donnent toujours une seule dépense, sans message d\'erreur.',
        'Administration, Sécurité : le journal des connexions montre maintenant l\'adresse d\'où vient chaque tentative.',
        'Sécurité : exporter toutes tes transactions ou annuler un import demande maintenant de confirmer que c\'est toi si ta connexion date de plus de 5 minutes.',
    ]],
    ['0.10.2', '2026-11-25', [
        'Une catégorie que tu sors du groupe « Enveloppe » n\'est plus traitée comme une enveloppe (ni dans la liste, ni dans le disponible). Si tu la remets, elle revient avec son budget.',
        'Administration, Budget : la page ne montre plus que tes enveloppes. Les montants des autres catégories n\'avaient aucun effet.',
        'Remplir : l\'écran montre maintenant le budget des enveloppes du mois et les revenus reçus ce mois-ci (le budget est mensuel, pas par paye). À la 2e paye du mois, le titre devient « Ajuster le budget » et rien ne change si tu ne modifies rien.',
        'À classer : une carte par marchand au lieu d\'une par transaction. Un seul choix de catégorie classe toutes ses lignes et crée la règle (par exemple, les 42 passages à la Station Multi Service en un toucher). Les lignes restent visibles une à une avec « Voir les lignes ».',
        'Accueil : « À classer » ne compte plus que les transactions du mois, avec le nombre des plus anciennes à côté.',
        'Flux du mois : un repère « Comptant » compare l\'argent retiré au guichet à tes dépenses saisies comptant, et montre ce qui reste sans explication.',
        'Valeur nette : un sous-total « hors régimes enregistrés » (sans REER, RPDB et REEE) et une note : REER et RPDB sont avant impôt, les REEE servent aux études. Le total ne change pas.',
        'Objectif d\'épargne (facultatif) : sur un compte d\'épargne, tu peux mettre une cible et une date dans Administration, Comptes. La Valeur nette montre où tu en es et combien mettre de côté par mois.',
    ]],
    ['0.10.1', '2026-11-25', [
        'Disponible aujourd\'hui : une petite entrée d\'argent (moins de 500 $, comme le chèque du gouvernement) ne coupe plus le calcul. Le disponible va maintenant jusqu\'à ta paye et retranche tout ce qui sort avant.',
        'Une facture en retard (pas encore vue à la banque) reste retranchée de ton disponible pendant 14 jours au lieu de disparaître après 3 jours (réglage « Sortie en retard : jours gardés »).',
        'Virements et paiements : Picsou relie maintenant les deux côtés d\'un virement entre tes comptes . Ceux qui n\'ont pas d\'autre côté (un Interac reçu, un virement vers un compte que Picsou ne suit pas) vont dans « À classer », section « Mouvements à confirmer » : tu dis si c\'est un revenu, une dépense, ou un virement vers un compte non suivi.',
        'Flux du mois : les versements à tes prêts  comptent maintenant dans ce qui sort, sous « Remboursement de prêts ». Un versement de prêt qui n\'est pas un compte suivi (« Loans Versement ») est maintenant une dépense. Avant, ces montants n\'apparaissaient nulle part et le reste du mois paraissait plus gros qu\'en vrai.',
        'Un dépôt inconnu dans ton compte chèques ou épargne n\'est plus classé d\'office comme « remboursement » : Picsou le propose comme revenu et te demande de confirmer (À classer, Mouvements à confirmer). Sur une carte de crédit, rien ne change.',
        'Saisie : « Carte » devient « Débit » ou « Crédit ». Une dépense par débit fait baisser ton disponible tout de suite (ton compte chèques par défaut), sans attendre la synchro. Les comptes utilisés se changent dans les réglages (« Saisie Débit : compte » et « Saisie Crédit : compte »).',
        'Saisie : une nouvelle section « Saisies sans ligne de banque » montre les dépenses saisies par carte que la banque n\'a jamais confirmées après une synchro. Tu peux les jumeler à la bonne ligne, dire que c\'était comptant, ou retirer ta saisie. Avant, ces dépenses pouvaient être comptées deux fois sans avertissement.',
    ]],
    ['0.10.0', '2026-11-25', [
        'Outil de vérification : il ne modifie plus jamais ta vraie base. S\'il reste une mise à jour de la base à faire, il s\'arrête et le dit.',
        'Connexion : des essais ratés avec une fausse clé d\'accès (par un robot, par exemple) ne peuvent plus te bloquer. Le délai après des mots de passe manqués ne dépasse plus 15 minutes (réglage « Délai maximum »).',
        'Synchro : nouveau garde-fou. Si un fichier de Hunch ferait disparaître plus de 20 % des transactions déjà connues (réglage « Disparues : maximum »), il est refusé en entier et rien n\'est changé.',
    ]],
    ['0.9.6', '2026-11-25', [
        'Connexion par mot de passe de secours : nom d\'utilisateur « Marc » en plus du mot de passe (ton cellulaire peut maintenant les retenir ensemble).',
    ]],
    ['0.9.5', '2026-11-25', [
        'Correction : le menu du bas était écrasé (un style de la page Placements portait le même nom).',
        'Correction : un remboursement (ex. un retour chez Walmart) était compté comme une entrée d\'argent. Il réduit maintenant la dépense de sa catégorie.',
        'Classement : les catégories de Hunch servent de repli (Restaurants et livraison, Magasinage, Maison et rénos, Transport et sorties, Abonnements, Assurances), et de nouvelles règles classent la paye, le gouvernement, la pension, les taxes et la pharmacie.',
        'Récurrences refaites à partir de tes vraies transactions.',
    ]],
    ['0.9.4', '2026-11-25', [
        'Nouvelle page Placements (dans Plus) : valeur totale, où est ton argent, rendement sur 12 mois, et une fiche par placement avec sa courbe, ses périodes et ses taux.',
        'Tes REEE sont ajoutés, avec la valeur que montre Hunch.',
        'Administration, Comptes : un placement a son formulaire « Nouveau relevé » (valeurs, cotisations, taux publiés).',
        'Correction : « Solde vu à la banque » accepte maintenant un montant négatif (carte, prêt).',
    ]],
    ['0.9.3', '2026-11-25', [
        'Nouveau type de compte « Placement » pour les REER, le RPDB et les fonds de travailleurs : valeur du dernier relevé, jamais dans le disponible ni l\'épargne de tous les jours.',
        'Tes placements sont ajoutés.',
        'Nouvelle page Valeur nette (dans Plus) : ce que tu as, ce que tu dois et la différence.',
    ]],
    ['0.9.2', '2026-11-25', [
        'Première synchro : 12 mois de transactions importés de ton export Hunch, numéros de compte masqués.',
        'Les soldes sont maintenant calculés par Picsou à partir des transactions : Hunch n\'a plus besoin de les fournir à chaque synchro.',
        'Nouveau dans Administration, Comptes : « Solde vu à la banque » pour vérifier le calcul d\'un compte. Un écart veut dire qu\'il manque une transaction.',
    ]],
    ['0.9.1', '2026-11-25', [
        'Picsou est joignable sur son adresse publique, protégé par ta clé d\'accès et ton mot de passe de secours (sans Cloudflare Access pour l\'instant).',
        'Correction : les formulaires (dont le mot de passe de secours) étaient refusés avec « Origine refusée » sur le cellulaire.',
    ]],
    ['0.9.0', '2026-11-25', [
        'Les 21 fonctions sont en place : enveloppes (mensuelles et annuelles) avec report, montant par jour et transferts, Remplir à la paye, saisie rapide carte ou comptant.',
        'Accueil au jour le jour : disponible aujourd\'hui, ce qui sort et entre d\'ici la prochaine entrée, point le plus bas.',
        'Flux du mois, bilan, récurrences et calendrier des sorties, entrées d\'argent, tendances, dettes, bilans mensuels, alertes Home Assistant, mode sombre.',
        'Synchro par un seul chemin contrôlé : rapprochement des soldes, doublons mis de côté, annulation d\'un import. Section Administration pour tous les réglages.',
        'Pas encore en ligne : il reste Cloudflare Access, ta clé d\'accès et la première synchro.',
    ]],
    ['0.1.0', '2026-11-25', [
        'Fondations de Picsou : base de données, réglages, calculs et importeur.',
    ]],
];

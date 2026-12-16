# CLAUDE.md

Guidelines de code pour le repo OTF (Ouvretaferme), partagées par toute l'équipe. Chargé automatiquement par Claude Code. Il complète les instructions générales, ne les remplace pas.

Ce fichier porte le tronc : ce que toute session du dépôt applique, qu'elle écrive du code ou non. Le reste vit à côté :
- `.claude/rules/code.md` : les règles de code. Claude Code le charge dès qu'une session lit un fichier PHP, `.yml`, JS ou CSS, et les rôles qui écrivent du code y renvoient. Un sous-agent qui écrit du code l'applique, que son brief le cite ou non.
- `.claude/skills/<rôle>/SKILL.md` : le rôle d'une session (codeur, maquetteur, relecteur, ui…). La passe automatique de revue est dans `relecteur`, les règles CSS et de maquette dans `ui`.
- les skills de métier, qui portent les règles de leur domaine : `compta` et `captain-compta` pour la comptabilité et les textes de droit, `api` pour l'API externe.

Le code et les interfaces sont écrites pour 10 ans, et personne ne doit pouvoir dire si cela a été fait par un humain ou par une IA : c'est là qu'est jugée la qualité.

Tu touches un fichier, lis d'abord ces sections de `.claude/rules/code.md` :

| Fichier | Sections |
|---|---|
| `.p.php`, `.l.php`, `.e.php`, `.o.php` | Architecture, Style PHP, Validation et `build()`, Gestion des erreurs, Conventions ORM, Sécurité multi-tenant, Pièges techniques connus |
| `.u.php`, `.v.php` | Architecture, Style PHP, Gestion des erreurs, CSS et maquettes |
| `.yml` | Schémas `.yml`, Conventions ORM |
| `.js` | Architecture, Gestion des erreurs, Pièges techniques connus |
| `.css`, une maquette | CSS et maquettes |
| `.t.php` | Tests, Tests-sentinelles |

« Commentaires » vaut pour tous.

## Comportement
- éviter les variables shell dans les commandes bash, écrire les valeurs en clair
- éviter de proposer des commandes qui impliquent une validation de simple_expansion, trouver des alternatives quand c'est possible
- **Avant de choisir un nom, une signature ou une forme d'écriture, compter comment le dépôt fait déjà.** Un `grep | wc -l` avant d'écrire coûte moins qu'un renommage après. Deux mesures du même motif à des portées différentes ne donnent pas le même nombre : citer la commande, pas le chiffre nu.
- **Le récapitulatif d'un chantier vit dans `.claude/state/<chantier>/recap.html`**, sans date, pour se retrouver au même nom dans chaque chantier : ce que le chantier a livré, ce qui reste, et la marche à suivre pour le lancer, en tête de page. Chaque version remplace la précédente. Les arbitrages, planches et recettes restent où ils sont déjà, dans le dossier d'état du chantier.
- **Une entrée de ce fichier cite du code suivi par git.** Un exemple qui s'évapore réduit la règle à une affirmation sans appui.
- **Une interface se teste dans Chrome, jamais en headless, et sans rien demander à l'utilisateur qu'une session peut faire elle-même**.
  - **Un `data-confirm` se clique après `window.confirm = () => true`** posé par `javascript_tool`, et de nouveau après tout rechargement complet : le `confirm()` natif fait échouer toutes les commandes suivantes de l'extension.
- **Une question reçoit sa réponse et rien d'autre**, ni action lancée, ni fichier modifié, ni piste ouverte qu'elle ne demandait pas.
- **Refaire un écran ne retire aucune fonction.** Chaque geste, lien et donnée de l'écran d'avant se retrouve dans celui d'après, sauf un retrait décidé.
- **Un chiffre se dit mesuré ou estimé**, avec la commande qui l'a mesuré. Une estimation donnée comme une mesure est une erreur.
- **Un message à plusieurs points se rend point par point**, dans son ordre, chacun avec ce qui en a été fait.

## Environnement de dev

- En install Docker, `mysql-otf` n'est résolvable que depuis le réseau docker-compose : tout PHP one-off ou test touchant la DB doit tourner via `docker exec`, pas depuis le shell hôte macOS. En install directe, ces commandes se lancent sans `docker exec`, directement depuis la racine du repo.
- Lancer un test :
  - Docker : `docker exec -w /var/www/otf php-fpm-otf php framework/lime.php -e dev dev/test package=<pkg> file=<File>`
  - Install directe : `php framework/lime.php -e dev dev/test package=<pkg> file=<File>`
  - Toujours passer par `lime.php` (`framework/dev` est un répertoire, pas un script, et renvoie un faux "vert"). `-e dev` est obligatoire.
- Les tests `accounting` migrent automatiquement la base au lancement (`connectDatabase(..., migrate: TRUE)`) : pas besoin de migrer à la main avant un test après un changement de schéma.
- **`StructureLib::connectDatabase()` migre la base à chaque appel, donc ne s'appelle que pour un package de `structure_<id>` (skill `compta`, « Où vit quoi »), et `runAll()` comme `runAccountingAll()` (même fichier) l'appellent sans argument.** Un script de mesure reprend la population du helper et ouvre lui-même avec `migrate: FALSE`.
- **La base de dev s'écrit sans rien demander** : `dev_ouvretaferme` et les bases de structure de dev, par `lime.php -e dev`, reçoivent écritures, DDL, effacements, migrations de `migration/` et scripts de `page/configure/` sans autorisation préalable. Ce qui reste dû, c'est l'annonce aux sessions vivantes d'un DDL ou d'une reprise (skill `pull`). La production ne s'écrit jamais depuis une session.

## Rédaction (doc, UI, contenu public)

- Jamais "ferme"/"fermier" dans un texte rédigé : dire "structure"/"utilisateur" (cohérent avec le renommage produit `Farm` → `Structure`), y compris dans les tournures courantes. Exceptions, où l'on parle de ferme : tout le secteur production (planning, cultures, assolement, bibliothèque de cultures, temps de travail), la mercuriale de prix et la communauté (`community/`).
- Pas d'élision sur la marque : "de Ouvretaferme", jamais "d'Ouvretaferme", convention de marque assumée, pas une erreur à corriger.
- jamais utiliser le — dans les textes
- **Pas de tournure « sujet : ce qui lui arrive » dans un texte du produit**, ni dans une chaîne de `s()`/`p()`, ni dans un `' : '` que le PHP intercale entre deux morceaux. Comme le tiret cadratin, c'est un tic d'IA, pas l'écriture du logiciel. On écrit une vraie phrase (« Anatole Roy ne voit plus ce que le groupe partage »), ou une construction graphique qui porte le lien sans le dire : le libellé au-dessus de sa valeur, deux colonnes d'un tableau, un avant barré suivi de l'après. Pas de sentinelle : ce qui sépare la tournure fautive d'un deux-points de phrase (« Conservez chaque auto-facture reçue : c'est votre pièce ») est le sens, pas la forme. Ne pas redresser l'existant en passant, le retirer sur une ligne qu'on réécrit.
- **Des phrases actives dans un texte du produit**, ni passif ni pronominal à sens passif, fluides, écrites du côté de qui lit : « il est calculé » devient « l'exercice le dit ». Détail dans le skill `redacteur`, « La forme des phrases ».
- **Un texte écrit reste factuel** : ni adjectif qui vend, ni formule creuse, ni promesse, ni point d'exclamation, ni affirmation que le code ou une mesure ne prouve pas (skill `redacteur`, « Factuel et sobre »).

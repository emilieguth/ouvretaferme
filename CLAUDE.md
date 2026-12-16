# CLAUDE.md

Guidelines de code pour le repo OTF (Ouvretaferme), partagées par toute l'équipe. Chargé automatiquement par Claude Code. Il complète les instructions générales, ne les remplace pas.

Ce fichier porte le tronc : ce que toute session du dépôt applique, qu'elle écrive du code ou non. Le reste vit à côté :
- `.claude/rules/code.md` : les règles de code. Claude Code le charge dès qu'une session lit un fichier PHP, `.yml`, JS ou CSS, et les rôles qui écrivent du code y renvoient. Un sous-agent qui écrit du code l'applique, que son brief le cite ou non.
- `.claude/skills/<rôle>/SKILL.md` : le rôle d'une session (codeur, maquetteur, relecteur, ui…). La passe automatique de revue est dans `relecteur`, les règles CSS et de maquette dans `ui`.
- les skills de métier, chacun pour son domaine : `compta` et `captain-compta` (comptabilité, textes de droit), `api` (API externe), `redacteur` (texte publié).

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
- **Une interface se teste dans Chrome, jamais en headless, et sans rien demander à l'utilisateur qu'une session peut faire elle-même**.
- **Une question reçoit sa réponse et rien d'autre**, ni action lancée, ni fichier modifié, ni piste ouverte qu'elle ne demandait pas.
- **Un chiffre se dit mesuré ou estimé**, avec la commande qui l'a mesuré. Une estimation donnée comme une mesure est une erreur.
- **Un message à plusieurs points se rend point par point**, dans son ordre, chacun avec ce qui en a été fait.

## Environnement de dev

- Lancer un test : `php framework/lime.php -e dev dev/test package=<pkg> file=<File>`, précédé de `docker exec -w /var/www/otf php-fpm-otf` en install Docker. Toujours passer par `lime.php` (`framework/dev` est un répertoire, pas un script, et renvoie un faux "vert"). `-e dev` est obligatoire.
- **La base de dev s'écrit sans rien demander** : `dev_ouvretaferme` et les bases de structure de dev, par `lime.php -e dev`, reçoivent écritures, DDL, effacements, migrations de `migration/` et scripts de `page/configure/` sans autorisation préalable. Ce qui reste dû, c'est l'annonce aux sessions vivantes d'un DDL ou d'une reprise (skill `pull`). La production ne s'écrit jamais depuis une session.

## Rédaction (doc, UI, contenu public)

- Jamais "ferme"/"fermier" dans un texte rédigé : dire "structure"/"utilisateur" (cohérent avec le renommage produit `Farm` → `Structure`), y compris dans les tournures courantes. Exceptions, où l'on parle de ferme : tout le secteur production (planning, cultures, assolement, bibliothèque de cultures, temps de travail), la mercuriale de prix et la communauté (`community/`).
- Pas d'élision sur la marque : "de Ouvretaferme", jamais "d'Ouvretaferme", convention de marque assumée, pas une erreur à corriger.
- jamais utiliser le — dans les textes
- **Pas de tournure « sujet : ce qui lui arrive » dans un texte du produit**, ni dans une chaîne de `s()`/`p()`. Détail dans le skill `redacteur`, « La forme des phrases ».
- **Des phrases actives dans un texte du produit**, ni passif ni pronominal à sens passif (skill `redacteur`, « La forme des phrases »).
- **Un texte écrit reste factuel** : ni adjectif qui vend, ni formule creuse, ni promesse, ni point d'exclamation, ni affirmation que le code ou une mesure ne prouve pas (skill `redacteur`, « Factuel et sobre »).

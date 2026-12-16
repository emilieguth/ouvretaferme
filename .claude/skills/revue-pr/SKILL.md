---
name: revue-pr
description: Relire une contribution au code avant qu'elle entre dans le dépôt, chez le contributeur avant d'ouvrir sa pull request comme chez l'équipe sur une pull request reçue. L'essai par dev/try chez le contributeur, les sentinelles bornées au diff sur une PR reçue, puis passes sécurité, performance, design system et règles de dev, et un verdict qui nomme chaque défaut par sa ligne. À invoquer avant d'ouvrir une PR, ou sur une PR reçue (/revue-pr [numéro de PR | patch]).
---

# Revue d'une PR

Une contribution entre dans le dépôt quand chacun de ses défauts a été nommé par sa ligne et corrigé. La
revue ne juge pas l'idée de la fonctionnalité, elle juge le diff : ce qu'il expose, ce qu'il coûte en base,
ce qu'il montre à l'écran et s'il suit les règles de `CLAUDE.md`.

## Ce qu'une contribution n'a pas le droit de faire

Ces refus valent avant toute relecture, et la PR qui en porte un ne se relit pas plus loin.

- **Appeler une fonction qui n'est ni du cœur de PHP, ni appelée ou déclarée par les modules.** Une
  contribution emploie les fonctions que le code des modules appelle, hors cadriciel, tests et scripts,
  celles que les modules déclarent, et les fonctions du cœur du langage (chaines, tableaux, dates, nombres,
  expressions régulières, `mbstring`, `json`, `hash`, `bcmath`, `iconv`). Une fonction du cœur que les
  modules n'appellent pas encore est donnée à lire : son auteur dit à quoi elle sert. Une fonction d'une
  autre extension (`gmp`, `intl`, `curl`, `posix`) est refusée tant que les modules ne l'appellent pas.
  Elle n'appelle jamais une fonction qui lance une commande du système (`exec`, `shell_exec`, `system`,
  `passthru`, `proc_open`, `popen`), charge du code (`eval`, `dl`, `assert`) ou réveille des objets
  (`unserialize`), ni une fonction écartée pour la sécurité : la session, les en-têtes, les gestionnaires
  d'erreur, le réseau et `mail()`, que le cadriciel tient ; le disque, que les modules media et CSV tiennent ;
  le chiffrement et les mots de passe ; le hasard prévisible (`mt_rand`, `uniqid`). Sont refusées de même,
  quand les modules ne les appellent pas déjà, les familles du tampon de sortie (`ob_*`), de la configuration
  (`ini_*`, `set_*_handler`, `register_*`, `gc_*`, `spl_autoload*`), des processus et du réseau (`proc_*`,
  `posix_*`, `pcntl_*`, `stream_*`, `socket_*`, `curl_*`, `ftp_*`, `http_*`), des bases hors de l'ORM
  (`mysqli_*`, `pg_*`, `sqlite*`), les fonctions qui lisent ou écrivent une variable par son nom (`extract`,
  `compact`, `get_defined_vars`, `constant`), et celles qui montrent le code ou la machine (`phpinfo`,
  `highlight_file`, `show_source`, `php_*`). Le rappel d'`array_map()`,
  `usort()`, `array_find()` ou `ob_start()` est une closure (`fn`, `function`, `intval(...)`), jamais une chaine
  ni une variable, et le nom d'une classe ou d'un type passé à `class_exists()`, `is_a()`, `cast()` ou `GET()`
  s'écrit en dur. Une fonction nouvelle se propose dans Construire, avant le code (`CONTRIBUTING.md`).
- **En JavaScript, lire ce que les modules ne lisent pas déjà, ou écrire hors de `Ajax.Query`.** Un nom que le
  fichier ne déclare pas, appelé ou non, est un nom du navigateur que les modules emploient, ou une classe que
  la copie déclare. `eval`, `Function` et `importScripts` sont refusés, comme `fetch`, `XMLHttpRequest` et
  `WebSocket` : une requête passe par `Ajax.Query`. Ils le sont partout, même redéclarés ou lus par
  `window['fetch']`. Sont refusés aussi `document.cookie`, `sendBeacon`, `serviceWorker`, `__proto__`, `srcdoc`,
  `document.write()`, `createElement('script')`, un `setAttribute('on…')`, un `setTimeout()` dont le premier
  argument est une chaine, et un `import` d'une adresse ou d'un module que les modules n'importent pas. Le HTML
  inséré (`innerHTML`), une adresse suivie ou ouverte, une référence passée à `setTimeout()`, un appel par clé
  calculée, un alias de `window` et un `import()` dynamique sont donnés à lire. Le JavaScript qu'un fichier
  PHP écrit dans son HTML, un attribut `on…` (`onrender`, que le cadriciel évalue), une clé `'onclick' =>` ou
  `['onclick'] =`, un `<script>` d'un type qui s'exécute, se juge de même, et une valeur que PHP y insère se
  donne à lire. Un `<script src>`, un `<link>` de feuille ou un `<script type="importmap">` qui chargent d'une
  autre adresse sont refusés, comme un `href`, un `src` ou un `action` en `javascript:`. Une écriture de style
  (`.style`, `cssText`, `insertRule`) est donnée à lire. Les scripts Node du serveur (`main/nodejs/`) restent
  à l'équipe.
- **En CSS, charger quoi que ce soit d'une autre adresse.** Dans une feuille, un `style` ou un `<style>`
  d'un fichier PHP, `@import` est refusé, comme toute adresse `http(s)://` ou `//hôte` (`@font-face`
  compris) et tout `url()` écrit en dur hors de `/static/` et de `data:` : un fond chargé d'ailleurs suit
  la page, et posé sur un sélecteur d'attribut il lit ce qu'on tape. Une chaine PHP qui porte un `url()`
  vers une autre adresse ou un `@import` est refusée où qu'elle serve. Un `url()` dont PHP fournit
  l'adresse se donne à lire.
- **Ajouter une dépendance**, par `composer.json`, `package.json`, leurs fichiers de verrouillage, un fichier
  `*.min.js` ou un dossier `vendor/`, `node_modules/` ou `static/lib/`.
- **Toucher l'outillage, la configuration du serveur ou ce que l'export écrit** : `.github/`, `docker/`,
  `main/main/conf/`, un dossier `.claude/` ou un `CLAUDE.md` où qu'ils soient, `.gitattributes`, `.gitmodules`,
  `.gitleaksignore` et `.gitleaks.toml`. Les workflows et l'installation exécutent ce qu'ils contiennent,
  l'export réécrit `.claude/` et les `CLAUDE.md` depuis leur source à chaque version, `.gitmodules` fait
  pointer un chemin ailleurs, et les trois autres changent ce que le diff et gitleaks montrent.
- **Ajouter ou changer un fichier binaire, un lien symbolique, un sous-module, ou un fichier dont git cite le nom (non ASCII, `"` ou `\`)** :
  le diff n'en montre pas le contenu, ou la liste ne sait pas suivre son chemin.
- **Appeler par un nom calculé** : une fonction, une méthode ou une propriété se nomme dans le code, jamais
  par une chaine ni une variable (`.claude/rules/code.md`, « Un appel se lit sur place »). `DynamicCallSentinel` le
  refuse. La liste blanche refuse en plus tout appel du résultat d'une parenthèse, d'un indice ou d'un autre appel
  (`('sys'.'tem')()`, `[$o, 'm']()`, `f()()`), `new (…)`, `fromCallable()`, un nom de membre entre
  accolades et `ReflectionFunction`, et tout rappel passé autrement qu'en closure à une méthode ou à un constructeur
  qui en prend un (`new Fiber('shell_exec')`, `$tableau->uasort('system')`), et donne à lire `new $x` et `$x::m()`.

## Avant d'ouvrir sa PR

1. **Essayer sa modification** : `php framework/lime.php -e dev dev/try` (skill `essayer`). Il juge
   l'arbre de travail face à `origin/main` et rend `ESSAI VERT` ou `ESSAI ROUGE : <n> refus` ; une PR ne
   s'ouvre pas rouge. `dev/try` exécute le code essayé et celui de l'amont : `base=` ne nomme qu'un amont
   de confiance, jamais la branche d'un tiers.
2. **Relire le diff avec le skill `relecteur`**, puis `ui` si le diff touche un écran et `architecte` s'il
   crée un module ou une table. Chacun rend son verdict ; une remarque non traitée se dit dans la PR.
3. **Décrire la PR** : ce qu'elle change pour l'utilisateur, ce qui a été lancé et ce qui en est sorti.

Sur la PR, le workflow `Contribution` rejoue ces refus, cherche les secrets par gitleaks dans ses commits,
puis lance `dev/try`. Il ne tourne qu'après l'accord d'un mainteneur, et son vert ne remplace pas la relecture.


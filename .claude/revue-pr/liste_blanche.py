#!/usr/bin/env python3
"""La liste blanche des contributions publiques : ce qu'une pull request du dépôt public a le droit d'appeler.

Une contribution reçue sur le dépôt public n'appelle que les fonctions que le code produit de l'arbre public
appelle déjà (`estProduit()`), moins celles qui lancent une commande ou chargent du code (`RETIREES`) et celles
qu'une revue de sécurité a écartées (`EXCLUES`), et n'ajoute aucune dépendance. Une fonction qu'un package déclare
n'entre pas dans la liste : elle se permet au jugement, parce que la copie la déclare. Notre code n'y est pas
soumis : la liste ne se lit que dans la revue d'une PR reçue, jamais au push de l'équipe.

Une fonction de PHP que le code produit n'appelle pas encore se donne à lire, si elle figure dans
`fonctions-php.txt`, la liste figée des fonctions d'un périmètre fermé d'extensions (`PERIMETRE`), moins
`RETIREES`, `EXCLUES`, `ECARTEES` et les fonctions qui prennent un rappel hors de `RAPPELS`. La liste est figée
pour que le jugement ne dépende pas des extensions que charge le PHP de la machine qui juge. `ECARTEES` ne juge
qu'un nom absent de la liste blanche : le produit garde les appels qu'il fait déjà (`ob_start()`).

Le JavaScript se juge de même par `jetons_js.py` : un nom de variable que le fichier ne déclare pas, appelé ou
seulement lu, figure dans `liste-blanche-js.txt` (les noms du navigateur que le code produit lit, et les modules
nus qu'il importe) ou est déclaré au premier niveau d'un fichier JavaScript de la copie, cadriciel compris. Un
nom de `EXCLUES_JS` est refusé partout, déclaré ou non. Après un point,
la plupart des noms sont des champs ou des méthodes du produit : ils se jugent par liste noire, `MEMBRES_REFUSES`
et `MEMBRES_A_LIRE`.

    python3 .claude/revue-pr/liste_blanche.py generer [<dossier>] [--revision <sha>]
        Relève les fonctions appelées par le code produit des `.php` et des `.js` suivis de `<dossier>` (le clone
        public de l'export par défaut), JavaScript des chaines PHP compris, et écrit `liste-blanche.txt` et
        `liste-blanche-js.txt` à côté de ce script. Leur en-tête nomme `<sha>`, la révision exportée, ou à défaut
        le HEAD de `<dossier>`. Écrit aussi `fonctions-php.txt`, comme `internes`.

    python3 .claude/revue-pr/liste_blanche.py internes
        Écrit `fonctions-php.txt` à côté de ce script depuis le PHP de l'hôte, ou sort en 1 sans rien écrire si
        une extension de `PERIMETRE` n'y est pas chargée, puis `methodes-php.txt`, les méthodes et constructeurs à
        rappel de toutes les classes que ce PHP charge. Leur en-tête nomme la version de PHP.

    python3 .claude/revue-pr/liste_blanche.py juger <patch> <dossier>
        Juge les lignes que `<patch>` ajoute, lues dans `<dossier>`, l'arbre jetable où il est appliqué.
        Refuse, en nommant la ligne : une fonction ni dans la liste ni dans `fonctions-php.txt`, une fonction
        réservée au cadriciel, retirée ou écartée, `eval`, une commande
        entre accents graves, un appel dont la cible ne se lit pas sur place (une chaîne, un indice, un autre
        appel, une parenthèse, `new (…)`, `fromCallable()`, décrits à `indirectsRelever()` de `fonctions.php`),
        `ReflectionFunction` où qu'elle soit nommée, `ReflectionMethod` hors de `new` ou sur un argument non écrit en
        dur, un argument de `new Reflection…` qui nomme `Closure` ou qui assemble un nom (`'Reflection'.'Function'`),
        un rappel passé autrement qu'en closure à une méthode, un constructeur ou une fonction déclarée qui le
        prennent (`METHODES`, `new Fiber('shell_exec')`, `$tableau->uasort('system')`), ces constructeurs nommés hors
        de `new`, une classe de `RESERVEES`, un nom de membre entre accolades, un fichier de dépendances (composer, npm, `vendor/`, `node_modules/`, `static/lib/`, `*.min.js`),
        un script Node du serveur, un fichier de `INTERDITS` (`.github/`, `docker/`, `main/main/conf/`, `.claude/`,
        `CLAUDE.md`, `.gitattributes`, `.gitmodules`, la config de gitleaks), un fichier dont le diff ne montre pas le
        contenu, un chemin que git cite entre guillemets, un lien symbolique ou un sous-module, et ce que le JavaScript ajouté appelle hors de sa liste. Donne à
        lire, sans refuser : une fonction de `fonctions-php.txt` hors de la liste, chaque appel de variable (`$x(`),
        `new $x`, `$x::m()`, les autres `new Reflection…`, une variable comprise, chaque inclusion, `SERVER()`, et chaque appel de `LITTERAUX` dont l'argument nommé n'est pas écrit en dur.
        Sort en 1 s'il y a un refus.

Le JavaScript qu'un fichier PHP écrit dans son HTML, un attribut `on…` (entre guillemets ou non), une clé
`'on…' =>`, un `['on…'] =` ou un `<script>` d'un type qui s'exécute, se juge comme un `.js` (`fonctions.php`, `fragmentsRelever()`) : le navigateur l'exécute, et le cadriciel évalue
`onrender`. Le CSS d'une contribution, une feuille `.css`, un `style` ou un `<style>` d'un fichier PHP, ne charge rien
d'une autre adresse : `jugerCss()` refuse tout `@import`, toute adresse `http(s)://` ou `//hôte`, et tout `url()`
écrit en dur hors de `/static/` et de `data:` ; une chaine PHP qui porte un `url()` vers une autre adresse ou un
`@import` est refusée où qu'elle serve, jugée recollée. Un `<script src>`, un `<link>` de feuille et un
`<script type="importmap">` qui chargent d'une autre adresse sont refusés, comme un `href`, un `src` ou un
`action` en `javascript:`. Une valeur que PHP fournit à l'exécution (`'.$x.'`) se donne à lire.

Ce que la liste ne voit pas : un nom de méthode, de propriété ou de variable porté par une variable (`$o->$m()`,
`static::$m()`, `$$x`), que `DynamicCallSentinel` refuse au diff, une méthode à rappel d'une classe que la
production charge et que le PHP qui a écrit `methodes-php.txt` ne charge pas, une méthode de la copie qui appelle
un paramètre non typé `callable` (`$callback(`), une méthode privée de la copie à paramètre `callable`
(`Page::save()`), que la table laisse de côté parce qu'elle se juge par nom, ce qu'une fonction permise fait de ses arguments, et en JavaScript ce que porte une référence passée à
`setTimeout()`, une clé calculée ou un alias de `window`, qui sont donnés à lire ; un attribut ouvert dans une
instruction PHP et fermé dans une autre (`$h .= '<a onclick="';`), ou dont PHP assemble le nom (`'on'.'click'`,
`sprintf()`) ; un calque `position: fixed` qui imite un écran, que la passe `ui` lit ; et le HTML qui charge
d'ailleurs sans CSS ni JavaScript (`<img>`, `<iframe>`, `<form action>`, un `.svg` qui porte un script) et les
balises qui chargent ou exécutent autrement (`<base href>`, `<svg><script href>`, `<iframe srcdoc>`,
`<object data>`), que la passe `security` lit.
"""

import html
import json
import os
import re
import subprocess
import sys
import tempfile

ICI = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, ICI)

import jetons_js

LISTE = os.path.join(ICI, 'liste-blanche.txt')
LISTE_JS = os.path.join(ICI, 'liste-blanche-js.txt')
INTERNES = os.path.join(ICI, 'fonctions-php.txt')
PUBLIC = os.path.expanduser('~/.cache/otf-export/public')

# Retirées d'office, même si l'arbre public les appelle : elles lancent une commande du système, chargent du
# code ou réveillent des objets (`unserialize` exécute les méthodes magiques de la classe qu'on lui nomme).
RETIREES = {
	'exec', 'shell_exec', 'system', 'passthru', 'popen', 'pclose',
	'proc_open', 'proc_close', 'proc_get_status', 'proc_nice', 'proc_terminate',
	'pcntl_exec', 'pcntl_fork', 'dl', 'putenv', 'unserialize', 'eval', 'assert',
}

# Exclues, même si un package les appelle, chacune avec la raison que le refus imprime.
EXCLUES = {}

# La session, les en-têtes, les gestionnaires d'erreur, la configuration du processus, les signaux, le réseau et
# le courrier passent par le cadriciel ou par le module qui les enveloppe (`MailLib` pour `mail()`).
# `call_user_func` est un appel par nom (`.claude/rules/code.md`, « Un appel se lit sur place »), et `escapeshellarg` ne sert
# qu'à préparer une commande.
EXCLUES.update(dict.fromkeys([
	'session_start', 'session_id', 'session_name', 'session_status', 'session_destroy', 'session_regenerate_id',
	'session_get_cookie_params', 'session_set_cookie_params', 'session_set_save_handler',
	'header', 'header_register_callback', 'headers_sent', 'http_response_code', 'setcookie', 'getallheaders',
	'set_error_handler', 'restore_error_handler', 'set_exception_handler', 'register_shutdown_function',
	'error_reporting', 'ini_set', 'umask', 'set_time_limit', 'ignore_user_abort', 'getenv', 'define',
	'spl_autoload_register', 'class_alias', 'stream_wrapper_register', 'stream_wrapper_unregister',
	'stream_wrapper_restore', 'opcache_invalidate', 'posix_kill', 'posix_getpid', 'posix_getppid', 'getmypid',
	'pcntl_signal', 'pcntl_wait', 'msg_get_queue', 'msg_send', 'msg_receive', 'msg_remove_queue',
	'mail', 'call_user_func', 'call_user_func_array', 'escapeshellarg', 'escapeshellcmd',
	'gethostbyname', 'gethostbynamel', 'fsockopen', 'stream_socket_client', 'stream_select', 'stream_set_blocking',
	'stream_context_create', 'stream_socket_enable_crypto', 'stream_set_timeout', 'stream_get_meta_data',
	'curl_init', 'curl_exec', 'get_declared_classes', 'get_defined_constants', 'extension_loaded',
	'parse_ini_file', 'php_uname', 'debug_backtrace', 'var_dump', 'sleep', 'usleep',
], 'réservée au cadriciel'))

# Le disque : une adresse (`http://`, `php://`) vaut un chemin pour la plupart, donc lire un fichier du serveur ou
# appeler un service interne ; les autres écrivent, effacent ou cartographient le serveur. Celles qui travaillent
# sur un fichier ouvert n'ont d'usage qu'avec les premières. Les fichiers passent par les modules media et CSV.
EXCLUES.update(dict.fromkeys([
	'file_get_contents', 'file_put_contents', 'file', 'fopen', 'readfile', 'copy', 'rename', 'unlink', 'mkdir',
	'rmdir', 'chmod', 'touch', 'tempnam', 'tmpfile', 'sys_get_temp_dir', 'glob', 'scandir', 'opendir',
	'readdir', 'realpath', 'file_exists', 'is_file', 'is_dir', 'is_readable', 'is_writable', 'is_executable', 'is_link',
	'filesize', 'filemtime', 'fileinode', 'getimagesize', 'exif_imagetype', 'exif_read_data', 'hash_file', 'md5_file',
	'sha1_file', 'fread', 'fwrite', 'fgets', 'fgetc', 'fgetcsv', 'fputcsv', 'fseek', 'fstat', 'ftell',
	'fclose', 'feof', 'flock', 'rewind', 'stream_get_contents', 'fnmatch', 'gzopen', 'gzgets', 'gzwrite', 'gzclose',
], 'lit ou écrit le disque, ou une adresse : les fichiers passent par les modules media et CSV'))

# Un document XML peut nommer une entité externe, que l'analyseur va lire sur le disque ou le réseau : les
# modules qui lisent du XML le font avec leurs options.
EXCLUES.update(dict.fromkeys([
	'simplexml_load_string', 'simplexml_load_file',
], 'lit un XML qui peut charger une entité externe : le XML passe par les modules qui le lisent'))

# Chiffrer, signer ou vérifier un mot de passe demande une clé ou touche à la connexion, que seuls les modules
# qui les tiennent manipulent.
EXCLUES.update(dict.fromkeys([
	'openssl_encrypt', 'openssl_decrypt', 'openssl_random_pseudo_bytes', 'openssl_cipher_iv_length',
	'password_hash', 'password_verify', 'password_needs_rehash', 'hash_hmac',
], 'chiffre, signe ou vérifie un mot de passe : la clé et la connexion restent à leurs modules'))

# Un jeton tiré de ces générateurs se devine.
EXCLUES.update(dict.fromkeys([
	'mt_rand', 'rand', 'uniqid', 'lcg_value',
], 'hasard prévisible, random_int() ou random_bytes() à la place'))

# Les extensions dont les fonctions peuvent se donner à lire : le cœur du langage, sans réseau, base, processus ni
# disque propres. Une fonction d'une autre extension (gmp, intl, curl, posix) n'est permise que par la liste blanche.
PERIMETRE = ['Core', 'standard', 'date', 'pcre', 'ctype', 'mbstring', 'json', 'SPL', 'random', 'hash', 'bcmath', 'iconv']

# Écartées de `fonctions-php.txt`, et refusées au jugement quand la liste blanche ne les porte pas : chaque motif ou
# nom avec la raison que le refus imprime. Un motif couvre une famille entière, celles que PHP ajoutera comprises.
ECARTEES_MOTIFS = [
	(re.compile(r'(ob_|ini_|header|headers_|session_|set_\w*_handler$|restore_|register_|gc_|spl_autoload|opcache_|apcu_|debug_|getmy|posix_|pcntl_|proc_|connection_|cli_|set\w*cookie$|mb_http_|request_parse_body$|getopt$)'), 'réservée au cadriciel : session, en-têtes, sortie, configuration ou état du processus'),
	(re.compile(r'(php_|phpinfo$|phpcredits$|zend_|get_declared_|get_loaded_extensions$|get_extension_funcs$)'), 'montre le code, la configuration ou la machine du serveur'),
	(re.compile(r'(stream_|socket_|curl_|ftp_|imap_|ldap_|mysqli_|pg_|sqlite|dns_|gethostby|getserv|getproto|http_)'), 'ouvre le réseau ou une base hors de l\'ORM, que le cadriciel tient'),
	(re.compile(r'(file|fp|gz|realpath|ftok$|linkinfo$)'), 'lit ou écrit le disque, ou une adresse : les fichiers passent par les modules media et CSV'),
	(re.compile(r'(openssl_|sodium_|password_|mhash|crypt$)'), 'chiffre, signe ou vérifie un mot de passe : la clé et la connexion restent à leurs modules'),
	(re.compile(r'array_(udiff|uintersect|diff_u|intersect_u)'), 'prend un rappel qui peut nommer une fonction en chaine'),
]

ECARTEES = {}

ECARTEES.update(dict.fromkeys([
	'extract', 'compact', 'func_get_args', 'func_get_arg', 'get_defined_vars', 'constant',
], 'lit ou écrit par un nom calculé (`.claude/rules/code.md`, « Un appel se lit sur place »)'))

ECARTEES.update(dict.fromkeys([
	'get_defined_functions', 'highlight_file', 'highlight_string', 'show_source', 'php_strip_whitespace', 'phpinfo',
	'phpversion', 'php_ini_loaded_file', 'get_cfg_var', 'get_current_user', 'sys_getloadavg', 'getrusage',
	'get_include_path', 'get_included_files', 'get_required_files', 'get_resources', 'getlastmod',
	'net_get_interfaces', 'gethostname', 'get_browser', 'parse_ini_string',
], 'montre le code, la configuration ou la machine du serveur'))

ECARTEES.update(dict.fromkeys([
	'set_include_path', 'date_default_timezone_set', 'setlocale', 'mb_internal_encoding', 'mb_regex_encoding',
	'mb_regex_set_options', 'mb_substitute_character', 'mb_detect_order', 'mb_language', 'mb_http_output',
	'iconv_set_encoding', 'bcscale', 'assert_options', 'output_add_rewrite_var', 'output_reset_rewrite_vars',
	'time_nanosleep', 'time_sleep_until', 'flush', 'user_error', 'closelog', 'mb_output_handler', 'memory_reset_peak_usage',
	'mb_get_info', 'iconv_get_encoding',
], 'réservée au cadriciel : configuration ou état du processus'))

ECARTEES.update(dict.fromkeys([
	'error_log', 'syslog', 'openlog', 'move_uploaded_file', 'is_uploaded_file', 'link', 'symlink', 'readlink',
	'chown', 'chgrp', 'lchown', 'lchgrp', 'chdir', 'chroot', 'getcwd', 'dir', 'stat', 'lstat', 'disk_free_space',
	'disk_total_space', 'diskfreespace', 'is_writeable', 'set_file_buffer', 'get_headers', 'get_meta_tags',
	'hash_update_file', 'hash_update_stream', 'hash_hmac_file', 'iptcembed', 'fflush', 'ftruncate', 'fscanf', 'fsync',
	'fdatasync', 'vfprintf', 'closedir', 'rewinddir', 'clearstatcache',
], 'lit ou écrit le disque, ou une adresse : les fichiers passent par les modules media et CSV'))

ECARTEES.update(dict.fromkeys([
	'pfsockopen', 'checkdnsrr', 'getmxrr', 'mb_send_mail',
], 'ouvre le réseau, que le cadriciel tient'))

ECARTEES.update(dict.fromkeys([
	'hash_pbkdf2', 'hash_hkdf',
], 'chiffre, signe ou vérifie un mot de passe : la clé et la connexion restent à leurs modules'))

ECARTEES.update(dict.fromkeys([
	'mt_srand', 'srand', 'array_rand', 'str_shuffle', 'getrandmax', 'mt_getrandmax',
], 'hasard prévisible, random_int() ou random_bytes() à la place'))

ECARTEES.update(dict.fromkeys([
	'preg_replace_callback_array',
], 'prend un rappel qui peut nommer une fonction en chaine'))

# Permises seulement quand le rappel, à ce rang à partir de 0, est une closure (`fn`, `function`, `nom(...)`), `NULL` ou
# absent : une chaîne, un tableau ou une variable peuvent nommer `system` (`array_find($commandes, 'system')`,
# `ob_start('system')` qui exécute la page affichée), et rien ne le montre sur la ligne.
RAPPELS = {
	'array_map': 0, 'array_filter': 1, 'array_walk': 1, 'array_walk_recursive': 1, 'array_reduce': 1,
	'array_all': 1, 'array_any': 1, 'array_find': 1, 'array_find_key': 1, 'usort': 1, 'uasort': 1, 'uksort': 1,
	'preg_replace_callback': 1, 'iterator_apply': 1, 'ob_start': 0,
}

# Les méthodes et les constructeurs qui prennent un rappel, comme `RAPPELS` (lot L2d du chantier contributing) :
# `methodes-php.txt`, figé par `internes` depuis les classes de PHP que l'hôte charge, puis les méthodes et les
# fonctions de la copie à paramètre typé `callable` (`Collection::map()`), relevées au jugement. Une méthode se juge
# par son nom, à chacun de ses rangs, quelle que soit la classe : le type du receveur ne se lit pas sur la ligne.
# Un constructeur se juge par sa classe, nommée sur la ligne. `Closure` sort de la table, refusée à part.
METHODES = os.path.join(ICI, 'methodes-php.txt')

# Les classes de ces extensions se refusent où qu'elles soient nommées : elles parlent au cache du serveur, et leurs
# méthodes à rappel (`subscribe`) portent un nom que nos tests emploient.
RESERVEES = ['redis']

# Le XPath appelle ensuite par son nom une fonction que cette méthode lui ouvre (`php:function('system', …)`).
METHODES_REFUSEES = {'registerphpfunctions'}

# Permises, mais données à lire quand l'argument nommé (rang à partir de 0) n'est pas écrit en dur : il nomme
# une classe à charger, ou un type qui, s'il contient `\`, instancie la classe qu'il nomme (`cast()`).
LITTERAUX = {
	'class_exists': 0, 'class_uses': 0, 'method_exists': 0, 'cast': 1, 'var_filter': 1,
	'get': 1, 'post': 1, 'put': 1, 'cookie': 1, 'request': 1, 'input': 1,
	'interface_exists': 0, 'trait_exists': 0, 'enum_exists': 0, 'class_implements': 0, 'class_parents': 0,
	'get_parent_class': 0, 'get_class_methods': 0, 'get_class_vars': 0, 'property_exists': 0, 'is_a': 0,
	'is_subclass_of': 0, 'defined': 0, 'is_callable': 0, 'constant': 0,
}


def estProduit(chemin):
	"""Le code qu'un contributeur écrit, d'où la liste se dérive. Le cadriciel, les paquets internes (migrations,
	sauvegardes, sécurité), les tests et les scripts de configuration ou de tâches planifiées appellent ce que
	leur rôle exige et qu'un module ne doit pas appeler."""

	return (
		chemin.startswith('framework/') is False and
		chemin.startswith('internal/') is False and
		'/test/' not in chemin and
		chemin.endswith('.t.php') is False and
		'/page/configure/' not in chemin and
		'/page/cron/' not in chemin and
		DEPENDANCES.search(chemin) is None
	)


# Une dépendance entre par son manifeste ou par le code qu'elle dépose, dans `vendor/`, `node_modules/`, une
# bibliothèque recopiée sous `static/lib/` (three, turf, Chart) ou un fichier minifié, qu'aucun relecteur ne lit.
DEPENDANCES = re.compile(r'(^|/)(composer\.(json|lock)|package(-lock)?\.json|yarn\.lock|pnpm-lock\.yaml)$|(^|/)(vendor|node_modules|static/lib)/|\.min\.js$')

# Les scripts Node que le serveur lance (PDF, images, Factur-X) tournent avec les droits du serveur, hors navigateur.
SERVEUR_JS = re.compile(r'(^|/)main/nodejs/')

# Ce que la machine exécute sans le relire, workflows de GitHub, installation et configuration du serveur, et ce que
# l'export réécrit depuis le dépôt de l'équipe à chaque version, `.claude/` et les `CLAUDE.md`, que l'IA d'un
# contributeur charge aussi depuis un sous-dossier. Les fichiers que gitleaks lit de lui-même tairaient ses
# trouvailles dans le workflow `Contribution`, et un `.gitattributes` ferait passer un texte pour un binaire.
INTERDITS = re.compile(r'^(\.github|docker|main/main/conf)/|(^|/)\.claude/|(^|/)(CLAUDE\.md|\.gitattributes|\.gitmodules|\.gitleaksignore|\.gitleaks\.toml)$')

# Le pendant JavaScript de RETIREES et EXCLUES. Refusés partout où le nom se lit comme une variable, appelé ou
# non, déclaré ou non : `const f = fetch; f()` et `var fetch = …; fetch()` en cacheraient l'appel.
EXCLUES_JS = {}
EXCLUES_JS.update(dict.fromkeys(['eval', 'Function', 'importScripts'], 'charge et exécute du code'))
EXCLUES_JS.update(dict.fromkeys(['fetch', 'XMLHttpRequest', 'WebSocket', 'EventSource'], 'requête hors de Ajax.Query, qui porte la chaine d\'erreur et le verrou anti-double-envoi'))

# Un membre se juge par liste noire : après `.`, la plupart des noms sont des champs de la donnée ou des méthodes
# des classes du produit, et ne se dénombrent pas. Refusés, quel que soit l'objet, ou sur l'objet nommé :
MEMBRES_REFUSES = {
	'cookie': 'lit ou écrit les cookies, dont celui de la session',
	'sendBeacon': 'requête hors de Ajax.Query',
	'__proto__': 'change le prototype d\'un objet',
	'srcdoc': 'charge une page dans un cadre',
	('document', 'write'): 'réécrit la page entière',
	('document', 'writeln'): 'réécrit la page entière',
	('document', 'domain'): 'élargit l\'origine de la page',
	'serviceWorker': 'installe un script qui survit à la page',
}

# Ce que le navigateur porte sur l'objet global se juge comme le nom seul : `window.fetch()` comme `fetch()`, et
# `window['fetch']` de même.
GLOBAUX_JS = {'window', 'globalThis', 'self', 'top', 'parent', 'frames'}

# Une adresse d'espace de noms (`http://www.w3.org/2000/svg`) nomme un format, rien ne s'y charge.
ESPACES_DE_NOMS = re.compile(r'(https?:)?//www\.w3\.org/[\w/.-]*')

# Donnés à lire : du texte inséré comme du HTML, une adresse suivie ou ouverte, un stockage du navigateur.
MEMBRES_A_LIRE = {
	'innerHTML': 'dire si le texte inséré est échappé',
	'outerHTML': 'dire si le texte inséré est échappé',
	'insertAdjacentHTML': 'dire si le texte inséré est échappé',
	'location': 'dire où mène l\'adresse',
	'href': 'dire d\'où vient l\'adresse',
	'src': 'dire d\'où vient l\'adresse',
	('window', 'open'): 'dire où mène l\'adresse',
	'opener': 'dire ce qu\'il lit de la fenêtre qui l\'a ouverte',
	'postMessage': 'dire à quelle origine il écrit',
	'localStorage': 'dire ce qu\'il garde dans le navigateur',
	'sessionStorage': 'dire ce qu\'il garde dans le navigateur',
	'constructor': 'dire ce qu\'il construit, `constructor.constructor` étant Function',
	'prototype': 'dire quel prototype il étend',
	'setHTMLUnsafe': 'dire si le texte inséré est échappé',
	'createContextualFragment': 'dire si le texte inséré est échappé',
	'parseFromString': 'dire si le texte lu est échappé',
	'Worker': 'dire quel script il charge',
	'caches': 'dire ce qu\'il met en cache, add() et addAll() font une requête hors de Ajax.Query',
	'SharedWorker': 'dire quel script il charge',
}


# Une écriture de style se donne à lire : `el.style.backgroundImage = 'url(https://…)'` sort une requête que la feuille
# n'aurait pas le droit d'écrire. Lus seulement après un point, `style` étant aussi un nom de variable courant.
MEMBRES_STYLE = {
	'style': 'dire quel style il écrit, une adresse dans un url() sortirait une requête',
	'cssText': 'dire quel style il écrit, une adresse dans un url() sortirait une requête',
	'insertRule': 'dire quelle règle il ajoute, une adresse dans un url() sortirait une requête',
}

# La valeur que PHP fournit à l'exécution, dans une chaine recollée par `fonctions.php` (`FRAGMENTS_TROU`).
TROU = '__php__'

# Les attributs et les clés de tableau qui commencent par `on` sans nommer un évènement : `'once' => TRUE`,
# `data-batch-not-only` ou `'online' =>` (relevé sur le code produit, 14/12).
NON_EVENEMENTS = {'one', 'once', 'only', 'online', 'onboarding', 'onsite'}

# Ce que le CSS a le droit de charger : un fichier du produit ou une donnée écrite en ligne.
CSS_PERMIS = ('/static/', 'data:')


def chaineALire(nom, chaine):
	"""La raison de donner à lire `nom('chaine', …)`, ou None."""

	if nom == 'setAttribute' and chaine.lower() == 'style':
		return 'pose un style écrit en chaine, dire lequel'

	return None


def chaineRefusee(nom, chaine):
	"""La raison de refuser `nom('chaine', …)`, ou None : un élément `<script>` créé, ou un gestionnaire
	d'évènement écrit en chaine (`setAttribute('onclick', …)`), exécutent du texte."""

	if nom == 'createElement' and chaine.lower() == 'script':
		return 'crée un élément script'

	if nom == 'setAttribute' and chaine.lower().startswith('on'):
		return 'pose un gestionnaire d\'évènement écrit en chaine'

	return None


def relever(racine, fichiers, table=None):
	"""Ce que `fonctions.php` relève dans `fichiers` ({chemin: [lignes] | True}) sous `racine`. `table`, celle de
	`chargerMethodes()`, fait relever les appels de ses méthodes, ses constructeurs et ses classes réservées."""

	surveillees = {}

	if table is not None:
		surveillees = {'methodes': sorted(set(table['methode']) | METHODES_REFUSEES), 'constructeurs': sorted(table['constructeur']), 'reservees': sorted(table['reservee'])}

	with tempfile.NamedTemporaryFile('w', suffix='.json', delete=False, encoding='utf-8') as entree:
		json.dump({'racine': racine, 'fichiers': fichiers, **surveillees}, entree)

	try:
		resultat = subprocess.run(['php', '-d', 'memory_limit=1G', os.path.join(ICI, 'fonctions.php'), entree.name], capture_output=True, check=True)
	finally:
		os.remove(entree.name)

	return json.loads(resultat.stdout.decode('utf-8'))


def lister(releve):
	"""La liste blanche que dessine le relevé du code produit : ses appels de fonction, moins celles qu'un de ses
	fichiers déclare (une aide de page, `planningTaskWeekGrid()`), qui se permettent au jugement."""

	return sorted({appel['nom'] for appel in releve['appels'] if appel['forme'] == 'fonction'} - set(releve['declarees']) - RETIREES - EXCLUES.keys())


def ecartee(nom):
	"""La raison d'écarter la fonction `nom` (`ECARTEES`, `ECARTEES_MOTIFS`), ou None."""

	if nom in ECARTEES:
		return ECARTEES[nom]

	return next((raison for motif, raison in ECARTEES_MOTIFS if motif.match(nom)), None)


def internes(perimetre):
	"""(version, fonctions) : la version du PHP de l'hôte et les fonctions des extensions de `perimetre` qui
	peuvent se donner à lire. Sort du programme si une extension n'y est pas chargée : la liste serait plus courte
	sans que rien ne le dise."""

	resultat = subprocess.run(['php', os.path.join(ICI, 'fonctions.php'), '--internes'] + perimetre, capture_output=True, check=True)
	releve = json.loads(resultat.stdout.decode('utf-8'))

	if releve['absentes']:
		sys.exit('fonctions-php.txt non écrit, extensions du périmètre que ce PHP ne charge pas : '+', '.join(releve['absentes']))

	fonctions = sorted(
		nom for nom, rappel in releve['fonctions'].items()
		if nom not in RETIREES and nom not in EXCLUES and ecartee(nom) is None and (rappel is False or nom in RAPPELS)
	)

	return releve['version'], fonctions


def methodesInternes():
	"""(version, lignes) : les lignes de `methodes-php.txt` que dessinent les classes de PHP de l'hôte, toutes
	extensions comprises, `methode <nom> <rang>`, `constructeur <classe> <rang>` et `reservee <classe>`."""

	resultat = subprocess.run(['php', os.path.join(ICI, 'fonctions.php'), '--methodes'] + RESERVEES, capture_output=True, check=True)
	releve = json.loads(resultat.stdout.decode('utf-8'))
	reservees = set(releve['classes'])
	lignes = set()

	for classe, _, methode, rang in releve['methodes']:
		if classe in reservees or classe == 'closure':
			continue
		lignes.add(('constructeur '+classe if methode == '__construct' else 'methode '+methode)+' '+str(rang))

	return releve['version'], sorted(lignes) + ['reservee '+classe for classe in sorted(reservees)]


def chargerMethodes(lignes):
	"""La table des rappels de méthode tirée des lignes de `methodes-php.txt` : {'methode': {nom: {rang}},
	'constructeur': {classe: {rang}}, 'reservee': {classe}}."""

	table = {'methode': {}, 'constructeur': {}, 'reservee': set()}

	for ligne in lignes:
		sorte, nom, *rang = ligne.split(' ')
		if sorte == 'reservee':
			table['reservee'].add(nom)
		else:
			table[sorte].setdefault(nom, set()).add(int(rang[0]))

	return table


def declarees(racine, chemins=None):
	"""(fonctions, rappels) : les fonctions que la copie déclare hors du cadriciel, tests compris, et les rangs
	`callable` des fonctions et des méthodes qu'elle déclare, cadriciel compris ({'fonctions': …, 'methodes': …}).
	Seules les déclarations sont lues, dans `chemins` ou à défaut dans tous les fichiers sous `racine`."""

	fichiers = {}
	cadriciel = {}

	if chemins is None:
		chemins = [os.path.relpath(os.path.join(dossier, nom), racine) for dossier, _, noms in os.walk(racine) for nom in noms]

	for chemin in chemins:
		if chemin.endswith('.php') and DEPENDANCES.search(chemin) is None:
			(cadriciel if chemin.startswith('framework/') else fichiers)[chemin] = []

	rappels = {'fonctions': {}, 'methodes': {}}
	fonctions = set()

	for lot, compte in ((fichiers, True), (cadriciel, False)):
		releve = relever(racine, lot)
		if compte:
			fonctions = set(releve['declarees'])
		for sorte in rappels:
			for nom, rangs in (releve['rappels'][sorte] or {}).items():
				rappels[sorte].setdefault(nom, set()).update(rangs)

	return fonctions, rappels


def estProduitJs(chemin):
	"""Le JavaScript qu'un contributeur écrit : celui des modules et les modèles 3D, hors cadriciel."""

	return (
		chemin.endswith('.js') and
		chemin.startswith('framework/') is False and
		('/static/js/' in chemin or chemin.startswith('base/scene/model/')) and
		DEPENDANCES.search(chemin) is None
	)


def lireJs(racine, chemin, lignes=None):

	with open(os.path.join(racine, chemin), encoding='utf-8') as fichier:
		return jetons_js.analyser(fichier.read(), lignes)


def elague(chemin):
	"""Le dossier `chemin` ne porte aucun JavaScript que la copie déclare : git, l'outillage de l'équipe, une
	dépendance, un script du serveur."""

	return chemin in ('.git', '.claude') or DEPENDANCES.search(chemin+'/') is not None or SERVEUR_JS.search(chemin+'/') is not None


def copieJs(racine):
	"""Les noms que le JavaScript de la copie déclare à son premier niveau, cadriciel compris (`Ajax`, `Lime`)."""

	declares = set()

	for dossier, sous, noms in os.walk(racine):
		# Les dossiers dont aucun fichier ne se lit ne se parcourent pas : sur un dépôt de l'équipe, `.claude/`
		# et les modules de Node en portent des milliers.
		sous[:] = [nom for nom in sous if elague(os.path.relpath(os.path.join(dossier, nom), racine)) is False]
		for nom in noms:
			chemin = os.path.relpath(os.path.join(dossier, nom), racine)
			if nom.endswith('.js') and DEPENDANCES.search(chemin) is None and SERVEUR_JS.search(chemin) is None:
				declares |= lireJs(racine, chemin)['hautes']

	return declares


def permisJs(racine, listeJs):
	"""(permis, sources) : les noms qu'un JavaScript lit sans les déclarer, et les modules nus qu'il importe."""

	sources = {ligne[7:] for ligne in listeJs if ligne.startswith('import ')}
	permis = (set(listeJs) | copieJs(racine)) - EXCLUES_JS.keys()

	return permis, sources


def jugerJs(ajoutees, racine, listeJs):
	"""(refus, aLire) des lignes JavaScript ajoutées."""

	refus = []
	aLire = []
	permis, sources = permisJs(racine, listeJs)

	for chemin, lignes in sorted(ajoutees.items()):

		analyse = lireJs(racine, chemin, lignes)

		if analyse['erreur'] is not None:
			refus.append(chemin+' : ne se lit pas, '+analyse['erreur'])
			continue

		refusFichier, aLireFichier = jugerAnalyse(analyse, lambda ligne: chemin+':'+str(ligne), permis, sources)
		refus += refusFichier
		aLire += aLireFichier

	return refus, aLire


def jugerAnalyse(analyse, lieu, permis, sources, fragment=False):
	"""(refus, aLire) d'un JavaScript analysé par `jetons_js.analyser()`. `lieu(ligne)` nomme la ligne. Dans un
	fragment d'un fichier PHP, `TROU` est une valeur que PHP fournit : à sa place, elle ne se juge pas ; appelée,
	seule ou collée à un nom, elle se donne à lire."""

	refus = []
	aLire = []

	for nom, ligne in analyse['globaux']:
		if fragment and TROU in nom:
			if nom != TROU:
				aLire.append(lieu(ligne)+' : '+nom+', nom recollé par PHP, dire ce que porte la valeur')
		elif nom not in permis and nom not in EXCLUES_JS:
			refus.append(lieu(ligne)+' : '+nom+', hors liste blanche')

	# Un nom déclaré dans une fonction (`const top = …`) est une variable du fichier, pas l'objet du navigateur.
	locales = analyse['declarees'] - analyse['hautes']

	for nom, ligne, suivant in analyse['nus']:
		if fragment and nom == TROU:
			if suivant in (None, ';', '(', '?.'):
				aLire.append(lieu(ligne)+' : JavaScript écrit par une valeur PHP, dire ce qu\'elle porte')
		elif nom in EXCLUES_JS:
			refus.append(lieu(ligne)+' : '+nom+', '+EXCLUES_JS[nom])
		elif nom in locales:
			pass
		elif nom in MEMBRES_A_LIRE:
			aLire.append(lieu(ligne)+' : '+nom+', '+MEMBRES_A_LIRE[nom])
		elif nom in GLOBAUX_JS and suivant not in ('.', '?.', '['):
			aLire.append(lieu(ligne)+' : '+nom+' sans membre, dire ce qu\'il en fait : un alias le soustrait au jugement')

	for nom, ligne, objet in analyse['membres']:
		if fragment and TROU in nom:
			aLire.append(lieu(ligne)+' : .'+nom+', membre choisi par PHP, dire ce que porte la valeur')
		elif objet in GLOBAUX_JS and nom in EXCLUES_JS:
			refus.append(lieu(ligne)+' : '+objet+'.'+nom+', '+EXCLUES_JS[nom])
		elif (objet, nom) in MEMBRES_REFUSES or nom in MEMBRES_REFUSES:
			refus.append(lieu(ligne)+' : .'+nom+', '+MEMBRES_REFUSES.get((objet, nom), MEMBRES_REFUSES.get(nom)))
		elif (objet, nom) in MEMBRES_A_LIRE or nom in MEMBRES_A_LIRE:
			aLire.append(lieu(ligne)+' : .'+nom+', '+MEMBRES_A_LIRE.get((objet, nom), MEMBRES_A_LIRE.get(nom)))
		elif nom in MEMBRES_STYLE:
			aLire.append(lieu(ligne)+' : .'+nom+', '+MEMBRES_STYLE[nom])

	for objet, cle, ligne in analyse['crochets']:
		if cle is not None and (cle in EXCLUES_JS or cle in MEMBRES_REFUSES or (objet, cle) in MEMBRES_REFUSES):
			refus.append(lieu(ligne)+' : '+objet+'[\''+cle+'\'], la clé écrite en chaine nomme ce qui est refusé')
		elif (objet in GLOBAUX_JS or objet == 'document') and objet not in locales:
			aLire.append(lieu(ligne)+' : '+objet+'[…], dire quelle clé il lit')

	for nom, chaine, ligne in analyse['chaines']:
		if chaineRefusee(nom, chaine) is not None:
			refus.append(lieu(ligne)+' : '+nom+'(\''+chaine+'\'), '+chaineRefusee(nom, chaine))
		elif chaineALire(nom, chaine) is not None:
			aLire.append(lieu(ligne)+' : '+nom+'(\''+chaine+'\'), '+chaineALire(nom, chaine))

	for nom, ligne, sorte in analyse['rappels']:
		if sorte == 'autre':
			refus.append(lieu(ligne)+' : '+nom+'(), premier argument qui n\'est pas une fonction, une chaine y serait exécutée')
		elif sorte == 'reference':
			aLire.append(lieu(ligne)+' : '+nom+'(), dire que la référence passée est une fonction, une chaine y serait exécutée')

	for source, ligne in analyse['imports']:
		if source is None:
			aLire.append(lieu(ligne)+' : import() dynamique, dire quel module il charge')
		elif jetons_js.ADRESSE.match(source):
			refus.append(lieu(ligne)+' : import de '+source+', du code chargé d\'une autre adresse')
		elif source.startswith('.') is False and source not in sources:
			refus.append(lieu(ligne)+' : import de '+source+', un module que la copie n\'importe pas, une dépendance')

	for ligne in analyse['calcules']:
		aLire.append(lieu(ligne)+' : appel par clé calculée, dire ce que porte la table')

	for texte, ligne in analyse['adresses']:
		if jetons_js.ADRESSE.search(ESPACES_DE_NOMS.sub('', texte)):
			aLire.append(lieu(ligne)+' : adresse '+texte+', dire ce qu\'on y envoie ou en charge')

	return refus, aLire


# Un échappement CSS (`\75 rl(` pour `url(`) se lit comme le caractère qu'il écrit.
ECHAPPEMENT_CSS = re.compile(r'\\([0-9a-fA-F]{1,6})(?:\r\n|[ \t\n\r\f])?|\\([^\n0-9a-fA-F])')
# Un `/*` écrit dans une chaine ou dans un url() sans guillemets n'ouvre pas de commentaire : ils se lisent d'abord.
def _lettreCss(lettre):
	"""Une lettre telle qu'une feuille peut l'écrire : en clair, échappée (`\\u`) ou en code (`\\75 `)."""
	codes = '|'.join('%x' % ord(variante) for variante in (lettre.lower(), lettre.upper()))
	return r'(?:' + lettre + r'|\\' + lettre + r'|\\0{0,4}(?:' + codes + r')(?:\r\n|[ \t\n\r\f])?)'

COMMENTAIRE_CSS = re.compile(r'"(?:\\.|[^"\\\n])*"|\'(?:\\.|[^\'\\\n])*\'|(?i:(?<![\w-])' + ''.join(_lettreCss(lettre) for lettre in 'url') + r')\([^)"\']*\)|/\*.*?(?:\*/|$)', re.S)
URL_CSS = re.compile(r'\burl\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)]*?))\s*\)', re.I)
IMAGE_SET_CSS = re.compile(r'image-set\(([^)]*)\)', re.I)
CHAINE_CSS = re.compile(r'"([^"]*)"|\'([^\']*)\'')
IMPORT_CSS = re.compile(r'@import\b', re.I)


def adresseLue(cible):
	"""Une adresse telle que le navigateur la lit : sans blanc autour, sans tabulation ni saut de ligne, et `\\`
	lu comme `/`, si bien que `/\\hôte` vaut `//hôte`."""
	return re.sub(r'[\t\n\r]', '', cible.strip(' \t\n\r\f\x00')).replace('\\', '/')


def adresseAilleurs(cible):
	"""Vrai si l'adresse mène hors du produit : `//hôte`, ou un schéma autre que `data:`."""
	cible = adresseLue(cible)
	return cible.startswith('//') or re.match(r'[a-z][a-z0-9+.-]*:', cible, re.I) is not None and cible.lower().startswith('data:') is False


def lireCss(texte):
	"""Le texte d'une feuille tel que le navigateur le lit : commentaires blanchis, échappements écrits. Les sauts
	de ligne restent à leur place, pour que les lignes nommées soient celles du fichier."""

	def caractere(trouve):
		if trouve.group(1) is None:
			return trouve.group(2)
		code = int(trouve.group(1), 16)
		return chr(code) if 0 < code <= 0x10FFFF and not 0xD800 <= code <= 0xDFFF else '\ufffd'

	texte = COMMENTAIRE_CSS.sub(lambda trouve: re.sub(r'[^\n]', ' ', trouve.group(0)) if trouve.group(0).startswith('/*') else trouve.group(0), texte)

	return ECHAPPEMENT_CSS.sub(caractere, texte)


def jugerCss(texte):
	"""[(première ligne, dernière ligne, 'refus' | 'lire', message)] d'un texte CSS, lignes comptées à partir de 1 :
	un url() écrit sur plusieurs lignes les porte toutes."""

	texte = lireCss(texte)
	verdicts = []
	ligne = lambda position: texte.count('\n', 0, position) + 1

	def adresse(cible, debut, fin):
		cible = cible.strip()
		lignes = (ligne(debut), ligne(fin))
		if ESPACES_DE_NOMS.fullmatch(cible):
			return
		if adresseAilleurs(cible):
			verdicts.append(lignes + ('refus', 'url('+cible[:80]+'), une adresse hors du produit'))
		elif TROU in cible:
			verdicts.append(lignes + ('lire', 'url('+cible[:80]+'), dire d\'où vient l\'adresse'))
		elif cible.lower().startswith(CSS_PERMIS) is False:
			verdicts.append(lignes + ('refus', 'url('+cible[:80]+'), ni dans /static/ ni en data:'))

	vus = []

	for trouve in URL_CSS.finditer(texte):
		adresse(next(groupe for groupe in trouve.groups() if groupe is not None), trouve.start(), trouve.end())
		vus.append(trouve.span())

	for trouve in IMAGE_SET_CSS.finditer(texte):
		for chaine in CHAINE_CSS.finditer(trouve.group(1)):
			adresse(chaine.group(1) if chaine.group(1) is not None else chaine.group(2), trouve.start(), trouve.end())
		vus.append(trouve.span())

	for trouve in IMPORT_CSS.finditer(texte):
		verdicts.append((ligne(trouve.start()), ligne(trouve.start()), 'refus', '@import, une feuille chargée d\'ailleurs'))

	# Une adresse hors d'un url() : `src` d'un @font-face sans url(), une chaine d'image-set() déjà jugée exceptée.
	reste = list(texte)
	for debut, fin in vus:
		reste[debut:fin] = [' ' if caractere != '\n' else '\n' for caractere in reste[debut:fin]]
	reste = ESPACES_DE_NOMS.sub(lambda trouve: ' ' * len(trouve.group(0)), ''.join(reste))

	for trouve in jetons_js.ADRESSE.finditer(reste):
		verdicts.append((ligne(trouve.start()), ligne(trouve.end()), 'refus', 'adresse '+trouve.group(0)+'…, une requête vers une autre adresse'))

	return sorted(set(verdicts))


def jugerCssFichiers(ajoutees, racine):
	"""(refus, aLire) des feuilles `.css` ajoutées, jugées entières et rapportées aux lignes ajoutées."""

	refus = []
	aLire = []

	for chemin, lignes in sorted(ajoutees.items()):

		with open(os.path.join(racine, chemin), encoding='utf-8', errors='replace') as fichier:
			verdicts = jugerCss(fichier.read())

		for debut, fin, verdict, message in verdicts:
			touchees = [ligne for ligne in range(debut, fin + 1) if lignes is None or ligne in lignes]
			if touchees != []:
				(refus if verdict == 'refus' else aLire).append(chemin+':'+str(touchees[0])+' : '+message)

	return refus, aLire


def estEvenement(fragment):
	return fragment['langue'] == 'css' or fragment['sorte'] == 'balise' or fragment['nom'] not in NON_EVENEMENTS


def jugerFragments(releve, ajoutees, permis, sources):
	"""(refus, aLire) du JavaScript, du CSS et des adresses que les fichiers PHP écrivent dans leur HTML
	(`fragmentsRelever()`), puis des chaines PHP qui portent un url() vers une autre adresse ou un @import, où
	qu'elles servent."""

	refus = []
	aLire = []
	# Les url() et les @import qu'un style a déjà jugés, par ligne : la chaine PHP qui les porte ne les redit pas.
	cssJugees = set()

	def lecteur(fragment):
		"""(retenues, lieu, sources) : les lignes du texte qui touchent une ligne ajoutée, le lieu d'une ligne du
		texte, nommé par sa ligne ajoutée quand il en a une, et les lignes du fichier qui la composent. Un saut de
		ligne écrit en entité (`&#10;`) ajoute des lignes au texte, rapportées à la dernière."""

		lignes = fragment['lignes']
		ajout = ajoutees.get(fragment['fichier'])
		ajout = None if ajout is None else set(ajout)
		source = lambda relative: lignes[min(max(relative, 1), len(lignes)) - 1]
		touchees = lambda relative: sorted(set(source(relative)) & ajout) if ajout is not None else []
		lieu = lambda relative: fragment['fichier']+':'+str((touchees(relative) or [min(source(relative))])[0])
		# Le navigateur décode les entités d'un attribut, pas le texte d'un <script> ou d'un <style>.
		texte = html.unescape(fragment['texte']) if fragment['langue'] in ('adresse', 'charge') or fragment['sorte'] not in ('balise', 'chaine') else fragment['texte']
		retenues = [relative for relative in range(1, texte.count('\n') + 2) if ajout is None or set(source(relative)) & ajout]

		return retenues, lieu, source, texte

	for fragment in releve['fragments']:

		if estEvenement(fragment) is False:
			continue

		retenues, lieu, source, texte = lecteur(fragment)

		if retenues == []:
			continue

		if fragment['langue'] == 'css':
			for debut, fin, verdict, message in jugerCss(texte):
				touchees = [relative for relative in range(debut, fin + 1) if relative in retenues]
				if touchees != []:
					(refus if verdict == 'refus' else aLire).append(lieu(touchees[0])+' : '+fragment['nom']+', '+message)
					cssJugees.add((lieu(touchees[0]), message.split('), ')[0].split(', ')[0]))
			continue

		if fragment['langue'] == 'adresse':
			# Le navigateur retire les blancs et les caractères de contrôle d'une adresse avant d'en lire le schéma.
			# `javascript:;` et `javascript:void(0)` n'exécutent rien : c'est un lien qui ne mène nulle part.
			programme = re.sub(r'[\x00-\x20]', '', texte).lower()
			if programme.startswith('javascript:') and programme[11:] not in ('', ';', 'void(0)', 'void(0);'):
				refus.append(lieu(1)+' : '+fragment['nom']+'="javascript:…", du JavaScript qu\'un clic exécute')
			continue

		if fragment['langue'] == 'charge':
			cible = adresseLue(texte)
			if adresseAilleurs(cible) or cible.lower().startswith('data:'):
				refus.append(lieu(1)+' : <'+fragment['nom']+'> de '+cible[:80]+', chargé d\'une autre adresse')
			elif TROU in cible:
				aLire.append(lieu(1)+' : <'+fragment['nom']+'> de '+cible[:80]+', dire d\'où vient l\'adresse')
			continue

		if fragment['nom'] == 'importmap':
			refus.append(lieu(1)+' : <script type="importmap">, redirige les modules importés vers d\'autres adresses')
			continue

		analyse = jetons_js.analyser(texte, retenues)

		if analyse['erreur'] is not None:
			refus.append(lieu(retenues[0])+' : '+fragment['nom']+', ne se lit pas en JavaScript, '+analyse['erreur'])
			continue

		refusFragment, aLireFragment = jugerAnalyse(analyse, lieu, permis, sources, fragment=True)
		refus += refusFragment
		aLire += aLireFragment

	for litteral in releve['litteraux']:

		retenues, lieu, source, texte = lecteur(litteral)
		texte = lireCss(texte)
		ligne = lambda position: texte.count('\n', 0, position) + 1

		# Les adresses d'un url() et celles d'un image-set().
		cibles = [(trouve, next((groupe for groupe in trouve.groups() if groupe is not None), '').strip()) for trouve in URL_CSS.finditer(texte)]
		cibles += [(trouve, chaine.group(1) if chaine.group(1) is not None else chaine.group(2)) for trouve in IMAGE_SET_CSS.finditer(texte) for chaine in CHAINE_CSS.finditer(trouve.group(1))]

		for trouve, cible in cibles + [(trouve, None) for trouve in IMPORT_CSS.finditer(texte)]:
			touchees = [relative for relative in range(ligne(trouve.start()), ligne(trouve.end()) + 1) if relative in retenues]
			if touchees == [] or (lieu(touchees[0]), '@import' if cible is None else 'url('+cible[:80]) in cssJugees:
				continue
			if cible is None:
				refus.append(lieu(touchees[0])+' : @import dans une chaine PHP, une feuille chargée d\'ailleurs')
			elif adresseAilleurs(cible):
				refus.append(lieu(touchees[0])+' : url('+cible[:80]+') dans une chaine PHP, une adresse hors du produit')
			elif cible.startswith((TROU, '%')):
				aLire.append(lieu(touchees[0])+' : url('+cible[:80]+') dans une chaine PHP, dire d\'où vient l\'adresse')

	return refus, aLire


def lignesAjoutees(patch):
	"""{chemin: [lignes ajoutées]} d'un patch unifié, avec la liste des chemins qu'il touche."""

	ajoutees = {}
	touches = []
	chemin = None
	numero = 0
	# Ce qui reste du morceau en cours, compté sur ses deux côtés : une ligne ajoutée qui commence par
	# « ++ » ne se lit pas comme un en-tête de fichier tant qu'il en reste.
	anciennes = 0
	nouvelles = 0

	for ligne in patch.split('\n'):

		if anciennes > 0 or nouvelles > 0:
			if ligne.startswith('+'):
				ajoutees.setdefault(chemin, []).append(numero)
				numero += 1
				nouvelles -= 1
			elif ligne.startswith('-'):
				anciennes -= 1
			elif ligne.startswith('\\') is False:
				numero += 1
				anciennes -= 1
				nouvelles -= 1
		elif ligne.startswith('diff --git '):
			# Un fichier binaire, un changement de mode seul ou un renommage entier n'a pas d'en-tête `---`/`+++` :
			# l'en-tête de git est le seul qui le nomme.
			entete = re.fullmatch(r'diff --git a/(.*) b/(.*)', ligne)
			if entete:
				touches += [entete.group(1), entete.group(2)]
		elif re.match(r'(rename|copy) (from|to) ', ligne):
			touches.append(ligne.split(' ', 2)[2])
		elif ligne.startswith('+++ '):
			cible = ligne[4:].split('\t')[0]
			chemin = None if cible == '/dev/null' else re.sub(r'^b/', '', cible)
			if chemin is not None:
				touches.append(chemin)
		elif ligne.startswith('--- '):
			source = ligne[4:].split('\t')[0]
			if source != '/dev/null':
				touches.append(re.sub(r'^a/', '', source))
		elif ligne.startswith('@@'):
			morceau = re.match(r'@@ -\d+(?:,(\d+))? \+(\d+)(?:,(\d+))? @@', ligne)
			anciennes = int(morceau.group(1) or 1)
			numero = int(morceau.group(2))
			nouvelles = int(morceau.group(3) or 1)

	return ajoutees, sorted(set(touches))


def binaires(patch):
	"""Les chemins dont le patch ne montre pas le contenu : un fichier binaire, ou un texte qu'un `.gitattributes` fait
	passer pour tel. Aucune de leurs lignes ne se juge."""

	chemins = []
	chemin = None

	for ligne in patch.split('\n'):

		entete = re.fullmatch(r'diff --git a/(.*) b/(.*)', ligne)

		if entete:
			chemin = entete.group(2)
		elif chemin is not None and (ligne == 'GIT binary patch' or re.fullmatch(r'Binary files .* differ', ligne)):
			chemins.append(chemin)

	return sorted(set(chemins))


def entetes(patch):
	"""Les refus que les en-têtes de fichier du patch portent seuls : un chemin que git cite entre guillemets (octet non
	ASCII, `"`, `\\`), que les autres lectures ne savent pas suivre, un en-tête qui ne se lit pas, un lien symbolique
	ou un sous-module ajouté ou dont la cible change, qui font pointer un chemin permis vers ce que la liste refuse."""

	refus = []
	chemin = None

	for ligne in patch.split('\n'):

		if ligne.startswith('diff --git '):
			entete = re.fullmatch(r'diff --git a/([^"]*) b/([^"]*)', ligne)
			chemin = entete.group(2) if entete else None
			if entete is None:
				refus.append(ligne+' : en-tête de fichier que la liste ne lit pas, un nom de fichier en ASCII sans guillemet ni barre oblique inverse')
		elif re.match(r'(---|\+\+\+|rename from|rename to|copy from|copy to) "', ligne):
			refus.append(ligne+' : nom de fichier que git cite, un nom de fichier en ASCII sans guillemet ni barre oblique inverse')
		elif chemin is not None and re.fullmatch(r'(new file|new|deleted file|old) mode 1[26]0000|index \w+\.\.\w+ 1[26]0000', ligne):
			refus.append(chemin+' : lien symbolique ou sous-module, une contribution n\'en ajoute ni n\'en change')

	return sorted(set(refus))


def sorte(appel, rang):
	"""La sorte de l'argument de rang `rang` (`fonctions.php`, `fonctionsArguments()`), ou None s'il est absent."""

	return appel['arguments'][rang] if rang < len(appel['arguments']) else None


def rappelFautif(appel, rangs):
	"""La raison de refuser un appel qui prend un rappel à l'un des `rangs`, ou None : un argument nommé ou étalé
	déplace les rangs, et à chaque rang seuls une closure, `NULL` ou l'absence se lisent sur place."""

	# Un argument nommé ou étalé peut porter le rappel : seuls les rangs écrits avant lui se lisent.
	ordonnes = next((rang for rang, sorte in enumerate(appel['arguments']) if sorte in ('nomme', 'etale')), None)

	if ordonnes is not None and any(rang >= ordonnes for rang in rangs):
		return 'argument nommé ou étalé là où un rappel se passe, à écrire dans l\'ordre, le rappel en fn, function ou nom(...)'

	for rang in sorted(rangs):
		if sorte(appel, rang) not in ('closure', 'null', None):
			return 'rappel en argument '+str(rang + 1)+' qui n\'est pas une closure, à écrire fn, function ou nom(...)'

	return None


def jugerRappels(appel, table, rappels):
	"""La raison de refuser un appel de forme "methode", "constructeur" ou "reservee", ou un appel de fonction que la
	copie déclare avec un rappel (`rappels`, de `declarees()`), ou None."""

	texte = appel.get('texte', appel['nom'])

	if appel['forme'] == 'reservee':
		return texte+', classe réservée au cadriciel'

	if appel['forme'] == 'methode' and appel['nom'] in METHODES_REFUSEES:
		return '->'+texte+'(), ouvre au XPath des fonctions qu\'il appelle par leur nom'

	if appel['forme'] == 'methode':
		rangs = table['methode'].get(appel['nom'], set()) | rappels['methodes'].get(appel['nom'], set())
		raison = rappelFautif(appel, rangs) if rangs else None
		return None if raison is None else '->'+texte+'(), '+raison

	if appel['forme'] == 'constructeur':
		raison = rappelFautif(appel, table['constructeur'][appel['nom']])
		return None if raison is None else 'new '+texte+', '+raison

	if appel['forme'] == 'fonction' and appel['nom'] in rappels['fonctions'] and appel['nom'] not in RAPPELS:
		raison = rappelFautif(appel, rappels['fonctions'][appel['nom']])
		return None if raison is None else appel['nom']+'(), '+raison

	return None


def juger(patch, racine, liste, listeJs, internes=None, methodes=None):
	"""(refus, aLire) : deux listes de lignes à imprimer. `internes` remplace `fonctions-php.txt`, et `methodes` les
	lignes de `methodes-php.txt`."""

	if internes is None:
		internes = charger(INTERNES)

	if methodes is None:
		methodes = charger(METHODES)

	internes = set(internes)
	ajoutees, touches = lignesAjoutees(patch)
	refus = [chemin+' : fichier de dépendances, une contribution publique n\'en ajoute ni n\'en change' for chemin in touches if DEPENDANCES.search(chemin)]
	refus += [chemin+' : script lancé par le serveur, réservé à l\'équipe' for chemin in touches if SERVEUR_JS.search(chemin) and DEPENDANCES.search(chemin) is None]
	refus += [chemin+' : outillage, configuration du serveur ou fichier que l\'export réécrit, réservé à l\'équipe' for chemin in touches if INTERDITS.search(chemin) and DEPENDANCES.search(chemin) is None]
	refus += [chemin+' : fichier binaire, ou que le diff ne montre pas, une contribution n\'en ajoute ni n\'en change' for chemin in binaires(patch)]
	refus += entetes(patch)
	php = {chemin: lignes for chemin, lignes in ajoutees.items() if chemin.endswith('.php') and DEPENDANCES.search(chemin) is None}
	js = {chemin: lignes for chemin, lignes in ajoutees.items() if chemin.endswith('.js') and DEPENDANCES.search(chemin) is None and SERVEUR_JS.search(chemin) is None}
	css = {chemin: lignes for chemin, lignes in ajoutees.items() if chemin.endswith('.css') and DEPENDANCES.search(chemin) is None}
	aLire = []

	if js != {}:
		refusJs, aLireJs = jugerJs(js, racine, listeJs)
		refus += refusJs
		aLire += aLireJs

	refusCss, aLireCss = jugerCssFichiers(css, racine)
	refus += refusCss
	aLire += aLireCss

	if php == {}:
		return refus, aLire

	# La copie porte le patch : ses déclarations à rappel complètent la table avant le relevé.
	declaresCopie, rappels = declarees(racine)
	table = chargerMethodes(methodes)
	for nom in rappels['methodes']:
		table['methode'].setdefault(nom, set())
	releve = relever(racine, php, table)
	# Une déclaration de la copie ne rend pas permis un nom retiré, exclu ou écarté (`function highlight_file()`
	# dans un espace de noms, puis `\highlight_file()`), ni ne dispense de lire une fonction de PHP.
	declares = set(releve['declarees']) | declaresCopie
	permises = set(liste) | {nom for nom in declares - RETIREES - EXCLUES.keys() - internes if ecartee(nom) is None}
	refus += releve['erreurs']

	if releve['fragments'] != [] or releve['litteraux'] != []:
		permis, sources = permisJs(racine, listeJs)
		refusFragments, aLireFragments = jugerFragments(releve, php, permis, sources)
		refus += refusFragments
		aLire += aLireFragments

	for appel in releve['appels']:

		lieu = appel['fichier']+':'+str(appel['ligne'])

		# Hors de la liste blanche, une fonction de PHP se donne à lire, puis passe les contrôles de rappel et de
		# littéral comme une fonction permise.
		if appel['forme'] == 'fonction' and appel['nom'] not in permises and appel['nom'] not in RETIREES and appel['nom'] not in EXCLUES:
			raison = ecartee(appel['nom'])
			if raison is not None:
				refus.append(lieu+' : '+appel['nom']+'(), '+raison)
				continue
			if appel['nom'] not in internes:
				refus.append(lieu+' : '+appel['nom']+'(), hors liste blanche, ni fonction de PHP permise ni déclarée hors du cadriciel')
				continue
			aLire.append(lieu+' : '+appel['nom']+'(), fonction de PHP que les modules n\'appellent pas, dire pourquoi elle sert')

		if appel['forme'] == 'fonction' and appel['nom'] in RETIREES:
			refus.append(lieu+' : '+appel['nom']+'(), retirée d\'office')
		elif appel['forme'] == 'fonction' and appel['nom'] in EXCLUES:
			refus.append(lieu+' : '+appel['nom']+'(), '+EXCLUES[appel['nom']])
		elif appel['forme'] == 'fonction' and appel['nom'] == 'server':
			aLire.append(lieu+' : SERVER(), dire quelle clé il lit, $_SERVER pouvant porter l\'environnement')
		elif appel['forme'] == 'fonction' and appel['nom'] in RAPPELS and sorte(appel, RAPPELS[appel['nom']]) not in ('closure', 'null', None):
			refus.append(lieu+' : '+appel['nom']+'(), rappel en argument '+str(RAPPELS[appel['nom']] + 1)+' qui n\'est pas une closure, à écrire fn, function ou nom(...)')
		elif jugerRappels(appel, table, rappels) is not None:
			refus.append(lieu+' : '+jugerRappels(appel, table, rappels))
		elif appel['forme'] in ('methode', 'constructeur', 'reservee'):
			continue
		elif appel['forme'] == 'fonction' and appel['nom'] in LITTERAUX and sorte(appel, LITTERAUX[appel['nom']]) not in ('litteral', 'null', None):
			aLire.append(lieu+' : '+appel['nom']+'(), argument '+str(LITTERAUX[appel['nom']] + 1)+' non écrit en dur, dire d\'où il vient : il nomme une classe ou un type')
		elif appel['forme'] == 'eval':
			refus.append(lieu+' : eval')
		elif appel['forme'] == 'commande':
			refus.append(lieu+' : commande du système entre accents graves')
		elif appel['forme'] == 'variable':
			aLire.append(lieu+' : '+appel['nom']+'(), dire ce que porte la variable')
		elif appel['forme'] == 'indirect' and appel.get('sorte') == 'nom':
			refus.append(lieu+' : '+appel['nom']+', classe qui rend une chaîne appelable, nommée seulement après new')
		elif appel['forme'] == 'indirect' and appel.get('sorte') == 'chaine':
			refus.append(lieu+' : '+appel['nom']+', chaîne qui nomme une classe ou une méthode qui rend une chaîne appelable')
		elif appel['forme'] == 'indirect':
			refus.append(lieu+' : '+appel['nom']+', appel d\'une cible qui ne se lit pas sur place, à écrire par un nom ou une closure')
		elif appel['forme'] == 'reflexion' and appel['nom'] == 'reflectionfunction':
			refus.append(lieu+' : new ReflectionFunction, rend appelable la fonction qu\'elle nomme')
		elif appel['forme'] == 'reflexion' and appel['closure']:
			refus.append(lieu+' : new '+appel['texte']+', argument qui nomme Closure')
		elif appel['forme'] == 'reflexion' and appel['nom'] == 'reflectionmethod' and any(sorte not in ('litteral', 'null') for sorte in appel['arguments']):
			refus.append(lieu+' : new ReflectionMethod, argument non écrit en dur')
		elif appel['forme'] == 'reflexion' and any(sorte not in ('litteral', 'null', 'variable') for sorte in appel['arguments']):
			refus.append(lieu+' : new '+appel['texte']+', argument qui assemble un nom, à écrire en dur')
		elif appel['forme'] == 'reflexion':
			aLire.append(lieu+' : new '+appel['texte']+', dire ce qu\'elle lit')
		elif appel['forme'] == 'classe':
			aLire.append(lieu+' : '+appel['nom']+', dire quelle classe porte la variable')
		elif appel['forme'] == 'statique':
			aLire.append(lieu+' : '+appel['nom']+', dire quelle classe porte la valeur devant ::')
		elif appel['forme'] == 'inclusion':
			aLire.append(lieu+' : '+appel['nom']+', dire quel fichier il charge')

	return refus, aLire


def listes(dossier):
	"""Les deux listes que dessine le code produit de `dossier` : (liste, listeJs, compte), `compte` portant le
	nombre de fichiers lus de chaque sorte. Sort du programme si un fichier ne se lit pas."""

	suivis = subprocess.run(['git', '-C', dossier, 'ls-files', '*.php'], capture_output=True, check=True).stdout.decode('utf-8').split('\n')[:-1]
	# Un fichier suivi mais effacé de l'arbre de travail n'a rien à dire.
	fichiers = {chemin: True for chemin in suivis if estProduit(chemin) and os.path.exists(os.path.join(dossier, chemin))}
	releve = relever(dossier, fichiers)

	if releve['erreurs']:
		sys.exit('Liste non écrite, des fichiers ne se lisent pas :\n'+'\n'.join(releve['erreurs']))

	liste = lister(releve)

	# Les noms que le JavaScript produit appelle sans les déclarer sont ceux du navigateur ; ceux qu'un fichier de
	# la copie déclare, cadriciel compris, se permettent au jugement, comme les fonctions PHP d'un package.
	suivisJs = subprocess.run(['git', '-C', dossier, 'ls-files', '*.js'], capture_output=True, check=True).stdout.decode('utf-8').split('\n')[:-1]
	produitJs = [chemin for chemin in suivisJs if estProduitJs(chemin)]
	appeles = set()
	sources = set()
	erreurs = []

	for chemin in produitJs:
		analyse = lireJs(dossier, chemin)
		if analyse['erreur'] is not None:
			erreurs.append(chemin+' : '+analyse['erreur'])
		appeles |= {nom for nom, _ in analyse['globaux']}
		sources |= {source for source, _ in analyse['imports'] if source is not None and source.startswith('.') is False}

	# Le JavaScript des chaines PHP lit aussi des noms du navigateur (`event` dans un attribut).
	fragments = [fragment for fragment in releve['fragments'] if fragment['langue'] == 'js' and estEvenement(fragment)]

	for fragment in fragments:
		analyse = jetons_js.analyser(html.unescape(fragment['texte']) if fragment['sorte'] != 'balise' else fragment['texte'])
		if analyse['erreur'] is not None:
			erreurs.append(fragment['fichier']+':'+str(min(fragment['lignes'][0]))+' : '+fragment['nom']+', '+analyse['erreur'])
		appeles |= {nom for nom, _ in analyse['globaux'] if TROU not in nom}

	if erreurs:
		sys.exit('Liste JavaScript non écrite, des fichiers ne se lisent pas :\n'+'\n'.join(erreurs))

	listeJs = sorted(appeles - copieJs(dossier) - EXCLUES_JS.keys()) + ['import '+source for source in sorted(sources)]

	return liste, listeJs, {'php': len(fichiers), 'js': len(produitJs), 'fragments': len(fragments), 'sources': len(sources)}


def commandeInternes():

	version, fonctions = internes(PERIMETRE)

	with open(INTERNES, 'w', encoding='utf-8') as fichier:
		fichier.write('# Écrit par liste_blanche.py internes, ne pas corriger à la main : '+str(len(fonctions))+' fonctions des extensions '+', '.join(PERIMETRE)+' de PHP '+version+', moins RETIREES, EXCLUES, ECARTEES et les fonctions à rappel hors de RAPPELS.\n')
		fichier.write('\n'.join(fonctions)+'\n')

	print(str(len(fonctions))+' fonctions écrites dans '+INTERNES+'.')

	version, lignes = methodesInternes()

	with open(METHODES, 'w', encoding='utf-8') as fichier:
		fichier.write('# Écrit par liste_blanche.py internes, ne pas corriger à la main : méthodes et constructeurs à paramètre callable des classes que charge PHP '+version+', puis les classes réservées des extensions '+', '.join(RESERVEES)+'.\n')
		fichier.write('\n'.join(lignes)+'\n')

	print(str(len(lignes))+' lignes écrites dans '+METHODES+'.')


def commandeGenerer(dossier, revision):

	commandeInternes()
	liste, listeJs, compte = listes(dossier)

	if revision is None:
		revision = subprocess.run(['git', '-C', dossier, 'rev-parse', '--short', 'HEAD'], capture_output=True, check=True).stdout.decode().strip()

	with open(LISTE, 'w', encoding='utf-8') as fichier:
		fichier.write('# Écrit par liste_blanche.py generer, ne pas corriger à la main : '+str(len(liste))+' fonctions appelées par les '+str(compte['php'])+' fichiers du code produit de la révision exportée '+revision+', moins RETIREES et EXCLUES.\n')
		fichier.write('\n'.join(liste)+'\n')

	print(str(len(liste))+' fonctions écrites dans '+LISTE+'.')

	# Un module nu (`three`) s'importe s'il l'est déjà : la ligne `import <module>` le permet.
	with open(LISTE_JS, 'w', encoding='utf-8') as fichier:
		fichier.write('# Écrit par liste_blanche.py generer, ne pas corriger à la main : '+str(len(listeJs) - compte['sources'])+' noms du navigateur lus par les '+str(compte['js'])+' fichiers JavaScript et les '+str(compte['fragments'])+' fragments JavaScript des chaines PHP du code produit de la révision exportée '+revision+', moins EXCLUES_JS, puis les '+str(compte['sources'])+' modules nus qu\'ils importent.\n')
		fichier.write('\n'.join(listeJs)+'\n')

	print(str(len(listeJs) - compte['sources'])+' noms écrits dans '+LISTE_JS+'.')


def charger(chemin):

	with open(chemin, encoding='utf-8') as fichier:
		return [ligne.strip() for ligne in fichier if ligne.strip() != '' and ligne.startswith('#') is False]


def commandeJuger(patch, dossier):

	with open(patch, encoding='utf-8') as fichier:
		refus, aLire = juger(fichier.read(), dossier, charger(LISTE), charger(LISTE_JS))

	print(('Refusé, '+str(len(refus))+' ligne(s) :\n  '+'\n  '.join(refus)) if refus else 'Rien de refusé.')

	if aLire:
		print('\nÀ lire, '+str(len(aLire))+' ligne(s) :\n  '+'\n  '.join(aLire))

	sys.exit(1 if refus else 0)


def main():

	if len(sys.argv) >= 2 and sys.argv[1] == 'generer':
		arguments = sys.argv[2:]
		revision = None
		if '--revision' in arguments and arguments.index('--revision') + 1 < len(arguments):
			revision = arguments.pop(arguments.index('--revision') + 1)
			arguments.remove('--revision')
		commandeGenerer(arguments[0] if arguments else PUBLIC, revision)
	elif len(sys.argv) == 2 and sys.argv[1] == 'internes':
		commandeInternes()
	elif len(sys.argv) == 4 and sys.argv[1] == 'juger':
		commandeJuger(sys.argv[2], sys.argv[3])
	else:
		sys.exit(__doc__)


if __name__ == '__main__':
	main()

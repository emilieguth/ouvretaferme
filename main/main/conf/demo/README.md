# Installer un serveur de démonstration de Ouvretaferme

Ce document décrit l'installation complète du serveur qui sert la démonstration publique de Ouvretaferme, de la machine nue à la première nuit. Il est écrit pour être rejoué par quelqu'un qui n'a pas suivi le chantier. Les fichiers de ce dossier (`depot.sh`, `nuit.sh`, `pare-feu.sh`) sont les sources de ce que root recopie sur le serveur. Le vhost `main/main/conf/rewrite/demo.cfg`, lui, se lit dans l'arbre.

## Ce que la démo est, et comment elle vit

La démo est une installation de Ouvretaferme en environnement `demo` (`ENV_DEMO`, `main/Lime.s.php`), ouverte à tous et connectée d'office, sur un serveur à elle. Elle ne joint personne : chaque nuit, la production fabrique une copie fermée de deux bases et d'une archive d'images (`structure\DemoExportLib`, `base/structure/lib/DemoExport.l.php`), la dépose sur le serveur de la démo par ssh, et la démo l'importe puis bascule dessus d'un seul coup. Le matin, la production lit ce que la nuit en a fait par une route signée (`structure\DemoWatchLib`, `base/structure/lib/DemoWatch.l.php`) et n'alerte que si quelque chose cloche.

Un seul compte système porte la démo, `www-data` (décidé le 2026-12-01). Il fait tourner nginx et l'application (pool PHP, Chrome pour les PDF), reçoit le dépôt de la production par ssh, en commande forcée, et joue la nuit. Il possède l'arbre du code, les images, le dossier de dépôt et le fichier de nuit. Jusqu'à cette date, le serveur du 2026-11-15 tournait sous trois comptes, `www-data`, `otf-demo` pour l'application et `otf-nuit` pour la nuit : la section « Bascule sous www-data (2026-12-01) » dit comment il est passé de l'un à l'autre, et ce que ce passage abandonne.

Trois comptes MySQL, chacun borné à ce qu'il fait :

| Compte MySQL | Sert à | Droits |
|---|---|---|
| `otf_import` | charger les dumps de la nuit | création, écriture et lecture sur `demotoday\_%` seulement, sans déclencheur, événement, routine ni vue |
| `otf_bascule` | échanger les tables à la bascule | cinq droits sur `demo\_%`, `demotoday\_%` et `demoyesterday\_%` |
| `otf_demo` | l'application | tous les droits sur `demo\_%` |

Six bases, en deux familles de trois (`…_ouvretaferme`, `…_structure_1`) :

| Préfixe | Contenu |
|---|---|
| `demo_` | ce que la démo sert |
| `demotoday_` | le transit, où la nuit charge les dumps reçus pendant que la démo sert encore la veille |
| `demoyesterday_` | les tables de la veille, écartées par la bascule et gardées jusqu'à la nuit suivante |

Où vit quoi :

| Chemin | Contenu | Propriétaire |
|---|---|---|
| `/var/www/otf-demo` | l'arbre du code, HEAD détaché sur le commit publié | `www-data` |
| `/var/lib/otf-nuit/images/a` et `b` | les images de la démo, le lien `actuel` désigne le dossier servi | `www-data` |
| `/var/lib/otf-nuit/night.json` | le fichier de nuit, lu par l'application (`DemoWatchLib::NIGHT_FILE`) | `www-data` |
| `/var/lib/otf-demo` | le dossier que PHP écrit hors de l'arbre | `www-data`, en 0700 |
| `/srv/otf-depot` | le dépôt de la production : deux dumps, l'archive des images, le témoin `manifest.json`, le verrou | `www-data`, en 0750 |
| `/etc/otf-demo/import.cnf`, `bascule.cnf` | les identifiants MySQL de la nuit | `www-data`, en 0600 |
| `/etc/otf-demo/demo.cnf` | les identifiants MySQL de l'application, recopiés dans le secret au temps B | root, en 0600 |
| `/etc/otf-demo/pare-feu.nft` | les règles du pare-feu, quand il est posé sur la machine. Sa présence dit au pas root de la nuit que la machine a un pare-feu | root |
| `/etc/nginx/sites-available/default` | la seule ligne qui inclut `demo.cfg` depuis l'arbre, activée par le lien `sites-enabled/default` du paquet | root |
| `/var/www/.ssh` | les clés de la connexion, la ligne de la clé de publication de la production, bridée à l'enveloppe du dépôt (B4b), et la clé de lecture du dépôt du code (B1c) | `www-data`, en 0700 |
| `/usr/local/sbin/otf-demo-depot`, `/usr/local/sbin/otf-demo-nuit`, `/usr/local/sbin/otf-demo-pare-feu` | les copies de `depot.sh`, de `nuit.sh` et de `pare-feu.sh` | root |
| `/run/otf-demo-pare-feu/refus` | le compteur des sorties refusées, écrit avant chaque nuit quand le pare-feu est chargé, absent sinon | root |

Le code se pose sur le commit publié par la production, jamais par `git pull`. Le témoin du dépôt nomme le commit dont sortent les dumps, la nuit vérifie qu'il est un ancêtre de `origin/main` puis y détache HEAD : le code et les bases sortent ainsi du même commit, aucune migration n'est à jouer sur la démo, et la veille du matin compare ce commit à celui que porte l'installation.

L'application est ouverte à des visiteurs anonymes, et un défaut de PHP ne doit pas pouvoir réécrire ce que PHP exécute. Aucun compte ne l'en sépare : l'arbre appartient à `www-data`, sous lequel PHP tourne. Les gardes de l'unité PHP-FPM (B2c) y montent le système de fichiers en lecture seule : PHP n'écrit que dans `.min` et `.error` de l'arbre, `/var/lib/otf-demo`, `/run/php` et son `/tmp` privé (B2d). L'unité a aussi son propre espace de processus (`PrivatePIDs=yes`) : PHP ne voit pas les autres processus de `www-data` (la nuit, une session d'administration), et ne peut donc pas passer par leur `/proc/<pid>/root`, où l'arbre est inscriptible. Le 2026-12-02, cette voie était ouverte sans ce réglage et a été fermée par lui, preuve jouée avant et après (B2e). Il lit en revanche tout ce que `www-data` lit, dont les identifiants MySQL de la nuit et la clé de lecture du dépôt du code. Ce qui s'exécute en root (le pas root de la nuit) ou devant la clé de la production (l'enveloppe du dépôt) est une copie posée par root hors de l'arbre, jamais un fichier que `www-data` peut réécrire. Le vhost fait exception, comme en production (décidé le 2026-11-15) : nginx le lit dans l'arbre, donc ce que `www-data` y dépose vaut au rechargement suivant.

## Avant de commencer

Dans les blocs, deux valeurs sont à remplacer avant de coller :

- `<domaine de la démo>`, le nom nu du domaine, sans `www.` ;
- `<adresse du serveur>`, l'adresse ou le nom par lequel on joint le serveur en ssh.

Le temps B en demande quatre de plus, chacune rappelée en tête du bloc qui la porte :

- `<adresse de la production>`, l'adresse d'où la production se connecte au serveur de la démo (B4b) ;
- `<clé publique de publication>`, la partie publique de la clé avec laquelle la production dépose (B4b) ;
- `<dépôt du code>`, l'adresse ssh du dépôt du code chez son hébergeur (B1e) ;
- `<plafond de mémoire du pool>`, choisi sur la mémoire de la machine (B2c).

Le domaine est aussi écrit en littéral dans `main/main/conf/rewrite/demo.cfg`, dans `DemoWatchLib::URL` et dans `main/Lime.s.php` : un autre domaine demande de les changer dans le code.

Les règles de conduite sont les mêmes pour tous les blocs. Un bloc à la fois, dans l'ordre, et sa sortie se relit avant de passer au suivant. Une sortie qui diffère de la sortie attendue arrête la suite. Aucun mot de passe ne s'affiche : MySQL les tire au hasard et `awk` les écrit dans un fichier en 0600 créé avant.

L'installation se fait en deux temps. Le temps A pose les dossiers, MySQL et le certificat, obtenu par le site `default` de nginx : il se joue sans que la démo existe. Le pare-feu du bloc A4 est facultatif (décidé le 2026-11-15) : son absence ne bloque ni l'installation ni la nuit. Le temps B ouvre la démo : pool PHP, vhost, dépôt par ssh, réveil de la nuit, secret, première nuit.

État au 2026-12-01, sur le serveur installé le 2026-11-15 :

| Bloc | Ce qu'il pose | État |
|---|---|---|
| A0 | contrôle de sudo | joué, conforme |
| A1 | paquets, versions, preuve du client mysql | joué, conforme |
| A2 | dossiers | joué le 2026-11-14 avec les comptes `otf-nuit` et `otf-demo`, conforme ; réécrit le 2026-12-01 pour `www-data`, non rejoué |
| A3a | les six bases | joué, conforme |
| A3b | compte MySQL d'import | joué, conforme, le fichier d'identifiants étant alors à `otf-nuit` ; réécrit le 2026-12-01, non rejoué |
| A3c, A3d, A3e | comptes de bascule et de l'application, retrait des droits du compte générique | joués, conformes ; A3c réécrit le 2026-12-01 comme A3b, non rejoué |
| A4 | pare-feu, facultatif | écrit, pas joué : confié à l'hébergeur ; réécrit le 2026-12-01 pour un seul compte, à reprendre avant d'être joué |
| A5, A6 | dossier du défi et certificat | joués, conformes, sauf le crochet de renouvellement de A6 : celui posé le 2026-11-15 recharge nginx sans `nginx -t`, à réécrire en B3 |
| A7 | les trois noms en local | joué, conforme |
| Temps B | ouverture de la démo, blocs B0 à B11 | joué le 2026-11-15 sur Ubuntu 26.04, sous trois comptes, sauf B11 ; les blocs réécrits depuis sans être rejoués, dont ceux réécrits pour `www-data` le 2026-12-01, sont nommés en tête du temps B |
| B11 | veille du matin | joué le 2026-11-30 |
| Bascule | passage du serveur sous le seul compte `www-data` | jouée le 2026-12-01, conforme (section « Bascule sous www-data (2026-12-01) ») |

## Prérequis

Le serveur porte déjà le socle d'une installation de Ouvretaferme sans Docker (`INSTALL.md`, section « Prérequis ») : nginx, PHP avec php-fpm, MySQL, Redis, git, certbot, Node et Chrome pour le rendu des PDF. Les blocs ont été écrits et joués sur ce socle :

| Logiciel | Version jouée | Minimum, et pourquoi |
|---|---|---|
| Ubuntu | 26.04 LTS | systemd (unités `.path`, `systemd-run`, `systemd-resolved` sur 127.0.0.53) et nftables, que les blocs supposent |
| nginx | 1.28.3 | 1.25.1, pour la directive `http2 on` de `demo.cfg` |
| MySQL | 8.4.13 | 8.4.3 pour le client, dont l'option `--system-command` ferme la commande système à l'import |
| PHP | 8.5 | 8.4, comme pour toute installation (`INSTALL.md`) ; le pool du temps B est celui de `php8.5-fpm` |
| Redis | 8.0.5 | aucun minimum relevé ; il n'écoute que sur 127.0.0.1 |
| Node, Chrome | 22, 157 | aucun minimum relevé ; ils rendent les PDF, deux places au plus (`MainSetting::CHROME_MAX`, `main/main/Main.s.php`) |

Ubuntu 26.04 fournit PHP 8.5, et la production tourne en PHP 8.4. Le cadriciel change tout avertissement de dépréciation en exception : une écriture que PHP 8.5 déprécie et que la production joue sans rien dire arrête la page sur la démo. La démo ne sert donc ses pages que sur un commit compatible avec le PHP installé sur son serveur. Les blocs nomment `php8.5` et `/etc/php/8.5`, la version jouée le 2026-11-15. Sur un serveur qui porte une autre version, `8.5` y est à remplacer par la sienne : le serveur du 2026-11-15 est en PHP 8.6 au 2026-12-01.

Le bloc A1 installe `jq` et `nftables`. Les scripts supposent aussi les outils GNU présents sur Ubuntu (`flock`, `mv -T`, `stat -c`, `sha256sum`, `tar`).

Trois choses doivent être vraies avant A0 :

- on se connecte au serveur par ssh sous `www-data`, puis on devient root par `su`, sans sudo. `/var/www/.ssh`, en 0700 à `www-data`, et son fichier `authorized_keys` existent donc déjà : aucun bloc ne les crée, B1b et B4a s'arrêtent s'ils manquent ;
- root ouvre MySQL par `mysql` sans identifiant (authentification par la socket) ;
- les trois noms `<domaine de la démo>`, `www.<domaine de la démo>` et `media.<domaine de la démo>` pointent sur le serveur en IPv4, sans enregistrement AAAA.

## Temps A

Tous les blocs se lancent sur le serveur de la démo, en root, sauf mention contraire en tête du bloc.

### A0 · sudo de www-data

nginx, l'application et la nuit tournent sous `www-data`. Ce bloc ne ferme que sudo : `www-data` garde le vhost, que nginx lit en root (B3).

```bash
ls -la /etc/sudoers.d; grep -rn "www-data" /etc/sudoers /etc/sudoers.d; id www-data
```

**Sortie attendue**

La liste de `/etc/sudoers.d` sans `90-www-data` ni `90-cloud-init-users`, aucune ligne rendue par `grep`, puis `uid=33(www-data) gid=33(www-data) groups=33(www-data)`.

**En cas d'écart**

Si `grep` rend une ligne, s'arrêter. Le retrait (`rm /etc/sudoers.d/90-www-data && visudo -c`) ne se joue qu'après avoir vérifié que `su` suffit pour redevenir root, ce qui est le cas si ce bloc a pu être lancé.

### A1 · paquets, versions et preuve du client mysql

```bash
apt install -y jq nftables && nginx -v; mysql --version; mysql --help | grep -c -E -- "--(binary-mode|system-command)"
```

**Sortie attendue**

La version de nginx (1.25.1 au moins), celle de MySQL (8.4.3 au moins), puis un nombre égal ou supérieur à `2`.

**En cas d'écart**

Un nombre à `0` ou `1` dit que le client ne connait pas une des deux options. S'arrêter : l'import de la nuit est à revoir.

Puis la preuve, sur une base jetable, que le client refuse les commandes qu'un dump piégé porterait :

```bash
mysql -e "CREATE DATABASE demotoday_essai"; printf '\\! touch /root/otf-essai-system\n' | mysql --binary-mode --system-command=OFF --local-infile=0 demotoday_essai; printf 'source /etc/hostname\n' | mysql --binary-mode --system-command=OFF --local-infile=0 demotoday_essai; printf 'tee /root/otf-essai-tee\nSELECT 1;\n' | mysql --binary-mode --system-command=OFF --local-infile=0 demotoday_essai; ls /root/otf-essai-system /root/otf-essai-tee; mysql -e "DROP DATABASE demotoday_essai"
```

**Sortie attendue**

Trois lignes d'erreur, une par commande piégée, puis deux lignes `ls: cannot access ... No such file or directory`. Ce qui compte est qu'aucun des deux fichiers n'existe.

Le 2026-11-14, sur MySQL 8.4.13, la commande système piégée a rendu `Unknown command '\!'` et non une erreur 1064. C'est conforme, le client refuse lui-même la commande au lieu de l'envoyer au serveur. Une erreur `ERROR 1064 (42000) at line 1: You have an error in your SQL syntax` est conforme aussi : le client a envoyé la ligne au serveur au lieu de l'exécuter.

**En cas d'écart**

Si un des deux fichiers existe, ou si une des trois commandes ne rend aucune erreur, le client a exécuté une commande. Lancer `rm -f /root/otf-essai-system /root/otf-essai-tee` et s'arrêter : l'import doit alors passer sous un compte qui n'écrit nulle part.

### A2 · dossiers

Aucun compte n'est créé : tout tourne sous `www-data`, que le système porte déjà.

```bash
install -d -m 0750 -o www-data -g www-data /srv/otf-depot && install -d -m 0711 -o www-data -g www-data /var/lib/otf-nuit && install -d -m 0700 -o www-data -g www-data /var/lib/otf-demo && install -d -m 0755 -o root -g root /etc/otf-demo && id www-data && getent passwd www-data | cut -d : -f 1,6,7 && ls -ld /srv/otf-depot /var/lib/otf-nuit /var/lib/otf-demo /etc/otf-demo
```

`/var/lib/otf-nuit` reçoit le fichier de nuit et les images, `/var/lib/otf-demo` est le dossier que PHP écrit hors de l'arbre (B2c), `/srv/otf-depot` reçoit le dépôt de la production. Les noms et les droits sont ceux du serveur du 2026-11-15, où deux de ces dossiers étaient le dossier personnel d'un compte.

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`uid=33(www-data) gid=33(www-data) groups=33(www-data)`, puis `www-data:/var/www:` et son shell, puis `drwxr-x--- www-data www-data /srv/otf-depot`, `drwx--x--x www-data www-data /var/lib/otf-nuit`, `drwx------ www-data www-data /var/lib/otf-demo`, `drwxr-xr-x root root /etc/otf-demo`.

**En cas d'écart**

Si un dossier existait déjà avec un contenu, `install -d` a changé ses droits et son propriétaire sans rien retirer. Relever ce qu'il porte par `ls -la` et s'arrêter.

### A3 · MySQL

#### A3a · les six bases

```bash
mysql -e "CREATE DATABASE IF NOT EXISTS demo_ouvretaferme; CREATE DATABASE IF NOT EXISTS demo_structure_1; CREATE DATABASE IF NOT EXISTS demotoday_ouvretaferme; CREATE DATABASE IF NOT EXISTS demotoday_structure_1; CREATE DATABASE IF NOT EXISTS demoyesterday_ouvretaferme; CREATE DATABASE IF NOT EXISTS demoyesterday_structure_1" && mysql -N -e "SHOW DATABASES LIKE 'demo%'"
```

**Sortie attendue**

Six lignes, les deux `demo_`, les deux `demotoday_`, les deux `demoyesterday_`. Une septième ligne laissée par un essai antérieur se relève et se laisse.

#### A3b · compte d'import

```bash
install -m 0600 -o www-data -g www-data /dev/null /etc/otf-demo/import.cnf && mysql -B -N -e "CREATE USER 'otf_import'@'localhost' IDENTIFIED BY RANDOM PASSWORD" | awk -F '\t' '{ print "[client]\nuser=otf_import\npassword=\"" $3 "\"" }' > /etc/otf-demo/import.cnf && runuser -u www-data -- mysql --defaults-extra-file=/etc/otf-demo/import.cnf -N -e "SELECT CURRENT_USER()"
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`otf_import@localhost`.

**En cas d'écart**

Sur `ERROR 1045 Access denied`, le mot de passe tiré porte un caractère que le fichier d'options lit mal. Lancer `mysql -e "DROP USER 'otf_import'@'localhost'"` puis relancer le bloc, qui en tire un autre.

```bash
mysql <<'SQL'
GRANT CREATE, DROP, ALTER, INDEX, INSERT, SELECT, LOCK TABLES ON `demotoday\_%`.* TO 'otf_import'@'localhost';
SHOW GRANTS FOR 'otf_import'@'localhost';
SQL
```

**Sortie attendue**

`GRANT USAGE ON *.*` puis une seule ligne qui accorde `SELECT, INSERT, CREATE, DROP, INDEX, ALTER, LOCK TABLES` sur le motif `demotoday\_%` à `otf_import`@`localhost`. Aucun `TRIGGER`, `EVENT`, `ROUTINE` ni `VIEW` : un déclencheur créé en transit suivrait sa table à la bascule.

Lancé ainsi, sur l'entrée standard, le client n'affiche pas en tableau et double l'antislash, ce qui a été constaté le 2026-11-14. Le motif se lit donc `demotoday\\_%` dans la sortie de `SHOW GRANTS`, ce qui est conforme. La remarque vaut pour les blocs A3c, A3d et le second bloc de A3e.

#### A3c · compte de bascule

```bash
install -m 0600 -o www-data -g www-data /dev/null /etc/otf-demo/bascule.cnf && mysql -B -N -e "CREATE USER 'otf_bascule'@'localhost' IDENTIFIED BY RANDOM PASSWORD" | awk -F '\t' '{ print "[client]\nuser=otf_bascule\npassword=\"" $3 "\"" }' > /etc/otf-demo/bascule.cnf && runuser -u www-data -- mysql --defaults-extra-file=/etc/otf-demo/bascule.cnf -N -e "SELECT CURRENT_USER()"
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`otf_bascule@localhost`. Même reprise qu'en A3b sur `ERROR 1045`, avec `DROP USER 'otf_bascule'@'localhost'`.

```bash
mysql <<'SQL'
GRANT SELECT, INSERT, CREATE, DROP, ALTER ON `demo\_%`.* TO 'otf_bascule'@'localhost';
GRANT SELECT, INSERT, CREATE, DROP, ALTER ON `demotoday\_%`.* TO 'otf_bascule'@'localhost';
GRANT SELECT, INSERT, CREATE, DROP, ALTER ON `demoyesterday\_%`.* TO 'otf_bascule'@'localhost';
SHOW GRANTS FOR 'otf_bascule'@'localhost';
SQL
```

**Sortie attendue**

`GRANT USAGE ON *.*` puis trois lignes, une par motif, avec ces cinq droits et aucun autre. Ce sont ceux que demandent le `RENAME TABLE` de la bascule et le vidage des bases de la veille.

#### A3d · compte de l'application

```bash
install -m 0600 -o root -g root /dev/null /etc/otf-demo/demo.cnf && mysql -B -N -e "CREATE USER 'otf_demo'@'localhost' IDENTIFIED BY RANDOM PASSWORD" | awk -F '\t' '{ print "[client]\nuser=otf_demo\npassword=\"" $3 "\"" }' > /etc/otf-demo/demo.cnf && mysql --defaults-extra-file=/etc/otf-demo/demo.cnf -N -e "SELECT CURRENT_USER()"
```

**Sortie attendue**

`otf_demo@localhost`. Même reprise sur `ERROR 1045`, avec `DROP USER 'otf_demo'@'localhost'`. Ce mot de passe ira dans le secret de la démo au temps B, par une commande qui ne l'affiche pas. Le fichier reste à root : `www-data` lit ce mot de passe dans le secret, pas ici.

```bash
mysql <<'SQL'
GRANT ALL PRIVILEGES ON `demo\_%`.* TO 'otf_demo'@'localhost';
SHOW GRANTS FOR 'otf_demo'@'localhost';
SQL
```

**Sortie attendue**

`GRANT USAGE ON *.*` puis une ligne qui accorde `ALL PRIVILEGES` sur le motif `demo\_%` à `otf_demo`@`localhost`.

#### A3e · le compte générique du socle perd les bases de démo

Ce bloc ne concerne qu'un serveur dont le socle a créé un compte MySQL `ouvretaferme` avec des droits sur `demo\_%`. Sans ce compte, passer à A4.

```bash
mysql -e "SHOW GRANTS FOR 'ouvretaferme'@'localhost'; SHOW GRANTS FOR 'ouvretaferme'@'127.0.0.1'"
```

**Sortie attendue**

Pour chacun des deux comptes, une ligne qui porte le motif `demo\_%` parmi les autres. Le bloc suivant ne vaut que si le motif est écrit exactement ainsi. Si un des deux comptes n'existe pas (`ERROR 1141`), sa ligne de `REVOKE` sort du bloc suivant.

```bash
mysql <<'SQL'
REVOKE ALL PRIVILEGES ON `demo\_%`.* FROM 'ouvretaferme'@'localhost';
REVOKE ALL PRIVILEGES ON `demo\_%`.* FROM 'ouvretaferme'@'127.0.0.1';
SHOW GRANTS FOR 'ouvretaferme'@'localhost';
SHOW GRANTS FOR 'ouvretaferme'@'127.0.0.1';
SQL
```

**Sortie attendue**

Plus aucune ligne au motif `demo\_%` pour les deux comptes, les autres inchangées.

**En cas d'écart**

`ERROR 1141 There is no such grant` dit que le motif diffère de celui du bloc. S'arrêter.

### A4 · pare-feu

Ce bloc est facultatif (décidé le 2026-11-15) : l'absence de pare-feu sur la machine ne bloque ni l'installation ni la nuit. Il n'a pas été joué sur ce serveur, dont le pare-feu est confié à l'hébergeur, et ce qui suit reste la description de ce qu'il doit filtrer. Sans lui, passer à A5.

Le pare-feu filtre par compte, en liste blanche à l'entrée comme à la sortie. Dès qu'il est chargé, `www-data` ne joint plus rien, résolution de noms comprise, hors le port 22 des adresses de github.com : un `curl` lancé sous ce compte est refusé et compté.

Ces règles ont été écrites pour trois comptes, l'application d'un côté, la nuit de l'autre, et n'ont jamais été chargées. Réécrites le 2026-12-01 par le seul remplacement des noms de comptes, elles ne séparent plus les deux : le port 22 de github.com, ouvert pour la nuit, l'est aussi pour PHP, et le refus du port 53, posé pour PHP, vaut aussi pour la nuit, qui ne résoudrait plus github.com à l'étape `commit` (déduit). Le bloc A4 est donc à reprendre avant d'être joué.

Sans la table `inet otf_demo` sur la machine, trois choses sont perdues :

- les sorties du compte `www-data` ne sont plus fermées par la machine. Il reste la coupure des appels sortants posée par le secret (B7), les réglages du pool (B2) et ce que l'hébergeur filtre, qui ne distingue pas les comptes ;
- la résolution de noms reste ouverte au pool par le port 53 de 127.0.0.53, que seule la table refusait. Les réglages du pool (B2) ne ferment que les sockets de `systemd-resolved` et de D-Bus ;
- la veille du matin ne compte plus aucun refus. Le pas root de la nuit ne rend pas de compteur, `blocked` vaut `0` chaque nuit dans le fichier de nuit, et une sortie tentée depuis la démo ne se lit nulle part.

L'ensemble `github` n'existe pas non plus : `www-data` joint alors le dépôt du code sans que la machine borne sa destination.

Le fichier `/etc/otf-demo/pare-feu.nft`, écrit en A4b, vaut déclaration : dès qu'il existe, le pas root de la nuit tient la machine pour une machine à pare-feu, et une table `inet otf_demo` qui manque arrête la nuit au lieu de passer pour une absence de pare-feu. Un bloc A4 commencé se mène donc jusqu'à A4d avant la première nuit, et renoncer au pare-feu demande de retirer ce fichier.

**Ne pas jouer ce bloc tel quel.** Sous un seul compte, ses règles refusent à la nuit le port 53 : chargé, le pare-feu passerait A4d puis ferait échouer chaque nuit à l'étape `commit` (déduit). A4a à A4d restent la description de ce que le pare-feu doit filtrer, à reprendre avant d'être jouée.

#### A4a · état avant

```bash
nft list ruleset | head -40; grep nameserver /etc/resolv.conf; id systemd-resolve _apt; ss -lntup
```

**Sortie attendue**

Aucune règle (ou la table vide du paquet), `nameserver 127.0.0.53`, les deux comptes existent, et `ss` ne montre en écoute hors 127.0.0.1 et ::1 que les ports 22, 80 et 443. MySQL (3306, 33060) et Redis (6379) n'écoutent que sur 127.0.0.1 ou ::1.

**En cas d'écart**

Si des règles existent déjà, si `nameserver` n'est pas 127.0.0.53, si un compte manque, ou si MySQL ou Redis écoute sur une autre adresse, s'arrêter : le fichier du bloc suivant suppose les quatre.

#### A4b · le fichier, vérifié sans être chargé

```bash
cat > /etc/otf-demo/pare-feu.nft <<'EOF'
table inet otf_demo
delete table inet otf_demo

table inet otf_demo {

	set github {
		type ipv4_addr
	}

	counter refus {
	}

	chain entree {
		type filter hook input priority filter; policy drop;
		iif "lo" accept
		ct state established,related accept
		ct state invalid drop
		meta l4proto { icmp, ipv6-icmp } accept
		udp sport { 67, 547 } udp dport { 68, 546 } accept
		tcp dport { 22, 80, 443 } accept
	}

	chain sortie {
		type filter hook output priority filter; policy drop;
		ct state established,related accept
		tcp sport 22 accept
		oif "lo" meta skuid "www-data" meta l4proto { tcp, udp } th dport 53 jump refuser
		oif "lo" accept
		icmpv6 type { nd-neighbor-solicit, nd-neighbor-advert, nd-router-solicit, mld-listener-report, mld2-listener-report } accept
		udp sport { 68, 546 } udp dport { 67, 547 } accept
		meta skuid "root" meta l4proto { icmp, ipv6-icmp } accept
		meta skuid "systemd-resolve" meta l4proto { tcp, udp } th dport { 53, 853 } accept
		meta skuid != "www-data" udp dport 123 accept
		meta skuid != "www-data" tcp dport 4460 accept
		meta skuid { "root", "_apt" } tcp dport { 80, 443 } accept
		meta skuid "www-data" ip daddr @github tcp dport 22 accept
		jump refuser
	}

	chain refuser {
		counter name "refus"
		limit rate 6/minute log prefix "otf-demo-out "
		reject
	}

}
EOF
chmod 0644 /etc/otf-demo/pare-feu.nft && nft -c -f /etc/otf-demo/pare-feu.nft && echo fichier-valide
```

L'ensemble `github` reste vide ici : le pas root de la nuit (`pare-feu.sh`) le remplit avec les adresses de github.com, seule destination de `www-data`.

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`fichier-valide`, rien d'autre. Rien n'est chargé à ce stade.

**En cas d'écart**

Si `nft` nomme une ligne, s'arrêter sur son message.

#### A4c · chargement à l'essai, retiré seul au bout de trois minutes

```bash
systemd-run --on-active=180 --unit=otf-demo-pare-feu-essai /usr/sbin/nft delete table inet otf_demo && nft -f /etc/otf-demo/pare-feu.nft && nft list counter inet otf_demo refus
```

**Sortie attendue**

`Running timer as unit: otf-demo-pare-feu-essai.timer`, puis le compteur, `packets 0 bytes 0`. Le retrait est confié à systemd avant le chargement : il se fait même si la connexion tombe.

Dans les trois minutes, depuis un poste extérieur, dans un second terminal et sans fermer le premier :

```bash
ssh <adresse du serveur> true && echo connexion-neuve-ok
```

**Sortie attendue**

`connexion-neuve-ok`.

**En cas d'écart**

Si la connexion neuve échoue ou si le premier terminal se fige, ne rien faire : le pare-feu se retire seul à la troisième minute. S'arrêter là, et lancer `rm /etc/otf-demo/pare-feu.nft` une fois la main reprise : le fichier laissé sans sa table arrêterait chaque nuit.

#### A4d · chargement pour de bon et preuves

À lancer après la troisième minute, quand `nft list table inet otf_demo` répond `No such file or directory`.

```bash
printf '#!/usr/sbin/nft -f\nflush ruleset\ninclude "/etc/otf-demo/pare-feu.nft"\n' > /etc/nftables.conf && nft -f /etc/nftables.conf && systemctl enable nftables && runuser -u www-data -- curl -sS -m 5 -o /dev/null http://1.1.1.1; runuser -u www-data -- getent hosts example.org; curl -sS -m 10 -o /dev/null -w '%{http_code}\n' https://example.org; nft list counter inet otf_demo refus
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Dans l'ordre : `curl: (7) Failed to connect to 1.1.1.1 port 80` tout de suite, sans attendre cinq secondes ; rien pour `getent` ; `200` pour le `curl` de root ; un compteur à `packets 2` ou plus.

**En cas d'écart**

Si le `curl` de `www-data` attend cinq secondes ou réussit, si `getent` rend une adresse, ou si le compteur reste à 0, la sortie n'est pas fermée : s'arrêter. Si le `curl` de root échoue, lancer `nft delete table inet otf_demo` et s'arrêter. La table retirée, le fichier de règles ne reste que si le chargement est repris avant la première nuit : sans sa table, il arrêterait chaque nuit. Y renoncer demande `rm /etc/otf-demo/pare-feu.nft`, et de retirer de `/etc/nftables.conf` la ligne qui l'inclut.

### A5 · dossier du défi, servi par le site default

Le certificat s'obtient sans vhost propre. Le site `default` du paquet nginx, encore activé, sert `/var/www/html` sur le port 80 pour tout nom : un lien y fait paraitre le dossier du défi, qui vit dans `/var/www/letsencrypt` parce que `acme.cfg` le servira de là au temps B.

```bash
nginx -t; ls -la /etc/nginx/sites-enabled /etc/nginx/sites-available; grep -n -E "^\s*(root|listen|include)" /etc/nginx/sites-enabled/default
```

**Sortie attendue**

`syntax is ok` et `test is successful`, dans `sites-enabled` le seul lien `default`, puis au moins `listen 80 default_server;` et `root /var/www/html;`. Une ligne `include` déjà présente dans ce fichier est à noter pour B3. Si `nginx -t` échoue, si un autre vhost est activé ou si `default` ne porte plus son bloc `server`, s'arrêter.

```bash
install -d -m 0755 -o root -g root /var/www/letsencrypt/.well-known/acme-challenge && ln -s /var/www/letsencrypt/.well-known /var/www/html/.well-known && printf 'essai\n' > /var/www/letsencrypt/.well-known/acme-challenge/essai && curl -sS -m 10 http://www.<domaine de la démo>/.well-known/acme-challenge/essai; curl -sS -m 10 http://media.<domaine de la démo>/.well-known/acme-challenge/essai; curl -sS -m 10 http://<domaine de la démo>/.well-known/acme-challenge/essai; rm -f /var/www/letsencrypt/.well-known/acme-challenge/essai
```

**Sortie attendue**

`essai`, trois fois.

**En cas d'écart**

Si `ln` répond `File exists`, lire `ls -la /var/www/html/` avant de toucher à quoi que ce soit. Si un `essai` ne revient pas, lire la sortie de `curl -sv -m 10` sur la même adresse : le certificat de A6 échouerait pour la même raison.

### A6 · certificat

Un seul certificat couvre les trois noms. Il est obtenu par webroot, sans adresse de contact, et renouvelé par le minuteur `certbot.timer` du paquet.

```bash
certbot certonly --webroot -w /var/www/letsencrypt -d <domaine de la démo> -d www.<domaine de la démo> -d media.<domaine de la démo> --register-unsafely-without-email --agree-tos -n && ls /etc/letsencrypt/live/<domaine de la démo>/
```

**Sortie attendue**

`Successfully received certificate`, puis `README cert.pem chain.pem fullchain.pem privkey.pem`.

**En cas d'écart**

Si certbot échoue, lire son message et ne pas relancer plus de deux fois : Let's Encrypt compte cinq échecs par heure.

```bash
install -d -m 0755 /etc/letsencrypt/renewal-hooks/deploy && printf '#!/bin/sh\nnginx -t -q && systemctl reload nginx\n' > /etc/letsencrypt/renewal-hooks/deploy/nginx && chmod 0755 /etc/letsencrypt/renewal-hooks/deploy/nginx && systemctl is-enabled certbot.timer && certbot renew --dry-run 2>&1 | tail -3
```

**Sortie attendue**

`enabled`, puis `Congratulations, all simulated renewals succeeded`.

**En cas d'écart**

Si `certbot.timer` n'est pas `enabled`, lancer `systemctl enable --now certbot.timer`.

Le crochet vérifie la configuration avant de recharger : au temps B, nginx lit le vhost dans l'arbre, et un renouvellement ne doit pas recharger un `demo.cfg` que `nginx -t` refuse. Le 2026-11-15, ce bloc a été joué sur ce serveur avec un crochet qui ne faisait que `systemctl reload nginx` : l'étape B3 le réécrit.

Rien n'écoute encore sur le port 443 : le certificat attend le vhost du temps B, et d'ici là le port 80 ne sert que la page d'origine du paquet.

### A7 · les trois noms en local

Les trois noms de la démo se lisent dans `/etc/hosts`, et Chrome rend ses PDF en passant par nginx en local. Avec le pare-feu, c'est la seule voie : il ferme le port 53 à l'application et à Chrome, qui ne résolvent aucun nom. Sans lui, la ligne se pose quand même : le rendu d'un PDF reste sur la machine et ne dépend d'aucune résolution extérieure.

```bash
grep -c <domaine de la démo> /etc/hosts
```

**Sortie attendue**

`0`. À `1` ou plus, la ligne est déjà là : ne pas lancer le bloc suivant.

```bash
printf '127.0.0.1 <domaine de la démo> www.<domaine de la démo> media.<domaine de la démo>\n' >> /etc/hosts && getent hosts www.<domaine de la démo>
```

**Sortie attendue**

`127.0.0.1`, suivi des trois noms.

## Temps B

Les blocs de ce temps ont été écrits le 2026-11-15 d'après les sources du dépôt, puis joués le même jour sur Ubuntu 26.04, sous trois comptes : `www-data`, `otf-demo` pour le pool PHP et `otf-nuit` pour la nuit. Là où une sortie constatée différait de la sortie attendue, le bloc a été corrigé. Le 2026-12-01, la procédure a été réécrite pour une installation sous le seul compte `www-data`, celle que joue un serveur neuf. Les blocs réécrits ce jour-là n'ont pas été rejoués sous cette forme : A2, A3b, A3c, A4b et A4d au temps A, puis B0, B1b à B1f, B2a, B2b, B2e, B3c, B4a, B4b, B5a, B5c, B6a, B7b, B7c, l'étape 3 de B8, B9c et B9d. Leur sortie attendue le dit, et vaut comme une sortie déduite. Celle de B4b, bloc neuf, porte « déduit ». Le serveur du 2026-11-15, lui, est passé sous `www-data` par les blocs de la section « Bascule sous www-data (2026-12-01) ». D'autres blocs avaient été réécrits avant cette date après avoir été joués, sans être rejoués : le motif de B2d, la liste des fichiers de B3c, la dernière commande de B9c. Chacun le dit sur place. Ailleurs, une mention « déduit » restée dans un bloc date de son écriture. Le pare-feu du bloc A4, confié à l'hébergeur, n'a jamais été joué. Une sortie qui diffère arrête la suite, et se rapporte telle quelle avant de toucher à quoi que ce soit. Les blocs se lancent sur le serveur de la démo, en root, sauf mention contraire en tête du bloc.

Deux conditions ouvrent le temps B. La production tourne sur un commit qui porte la publication de la démo (`structure/cron/demo`, `base/structure/page/cron/demo.p.php`) et la veille du matin. Et aucune clé ssh de la production n'ouvre un shell sur le serveur : `www-data` y sert la démo, joue la nuit et possède le code, une telle clé vaudrait donc le serveur entier. Le bloc B0 lit la seconde.

Les sauvegardes de la production ne passent pas par ce serveur. Elles vont sur hier (`internal/yesterday/conf/README.md`).

Aucun bloc ne suppose le pare-feu du bloc A4 chargé.

### B0 · état du serveur avant d'ouvrir

```bash
getent passwd www-data | cut -d : -f 1,6,7; ls -ld /var/www /var/www/.ssh /var/www/html /var/www/letsencrypt /var/www/otf /var/www/otf-demo; find / -xdev -path /usr/share/man -prune -o -name 'authorized_keys*' ! -type f -printf 'arret, pas un fichier ordinaire, %p (%M)\n'; find / -xdev -path /usr/share/man -prune -o -name 'authorized_keys*' -type f -exec grep -H -c -v -E '^\s*(#|$)' {} +; find / -xdev -path /usr/share/man -prune -o -name 'authorized_keys*' -type f -exec grep -H -c -v -E '^\s*(#|$)|^restrict,from="[^"]+",command=("/usr/local/sbin/otf-[a-z-]+") ' {} +
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Le dossier personnel et le shell de `www-data`, puis une ligne par dossier de `/var/www` qui existe (`No such file or directory` pour les autres, dont `/var/www/otf-demo`), puis aucune ligne `arret` : les relevés ne lisent que des fichiers ordinaires, un lien nommé comme un fichier de clés faisant lire par root ce qu'il désigne. Puis deux relevés des fichiers de clés ssh du serveur, une ligne par fichier : le nombre de clés qu'il porte, puis le nombre de celles qui n'ont pas devant elles `restrict`, `from=` et une commande forcée de `/usr/local/sbin`. Aux deux relevés, un seul fichier porte des clés, et le même nombre : celles par lesquelles on se connecte au serveur, une par poste d'administration (deux le 2026-11-15). Le bloc ne montre aucune clé.

`/usr/share/man` est écarté des trois recherches : la page de manuel `authorized_keys.5.gz` y porte le nom d'un fichier de clés sans en être un, et sortait aux deux relevés le 2026-11-15.

Les clés de la connexion ne sont pas bridées par ce document. Elles ouvrent un shell sous `www-data`, qui possède tout ce que la démo sert, dont le vhost que nginx lit en root : chacune vaut root au rechargement suivant (B3), sans `su`. Elles restent celles des postes d'administration, et elles seules. Elles n'entrent pas dans la condition du temps B, qui porte sur les clés de la production.

**En cas d'écart**

S'arrêter dans quatre cas. Une ligne `arret` sort : ce qui porte le nom d'un fichier de clés est un lien ou un dossier, que les relevés n'ont pas lu, et il faut savoir qui l'a posé avant d'ouvrir. Au second relevé, un fichier de clés porte une clé qui n'est pas celle d'un poste d'administration connu : il faut savoir à qui elle est avant d'ouvrir. Les deux relevés d'un même fichier diffèrent : il porte une clé à commande forcée, qu'aucun bloc n'a encore posée à ce stade. `/var/www/otf-demo` existe déjà.

### B1 · l'arbre du code

`/srv/otf-depot` n'a pas de partition propre (décidé le 2026-11-14). Sa borne est celle de l'enveloppe `depot.sh` : huit noms fixes, les quatre fichiers et leur `.tmp`, chacun sous son plafond, soit 24 Gio au plus pour les dumps et l'archive, et deux fois 64 Kio pour le témoin.

#### B1a · la place

```bash
df -h /srv/otf-depot /var/lib/otf-nuit /var/lib/mysql /var/www
```

**Sortie attendue**

Sur la ligne de `/srv/otf-depot`, un espace libre (`Avail`) supérieur à 33 Gio.

**En cas d'écart**

Sous cette borne, s'arrêter : une partition propre est à poser avant la première nuit, ou la borne est à accepter par écrit.

#### B1b · le dossier personnel de www-data, lu sans être changé

`www-data` garde `/var/www` pour dossier personnel. Son dossier `/var/www/.ssh` porte les clés de la connexion, puis la clé de lecture du dépôt du code (B1c) et la clé de publication de la production (B4b). Le bloc le lit sans rien changer.

```bash
getent passwd www-data | cut -d : -f 1,6,7; pgrep -u www-data -c; pgrep -u www-data -l | cut -d ' ' -f 2 | sort | uniq -c; ls -ld /var/www/.ssh
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`www-data:/var/www:` et son shell, le nombre de processus du compte, leurs noms comptés (nginx, sshd ou sshd-session, le shell de la connexion, php-fpm tant que le pool du paquet tourne), puis `drwx------ www-data www-data /var/www/.ssh`.

**En cas d'écart**

Si `/var/www/.ssh` manque ou n'est pas en `drwx------` à `www-data`, s'arrêter.

#### B1c · le dossier de l'arbre, celui des images et la clé de lecture du dépôt

```bash
install -d -m 0755 -o www-data -g www-data /var/www/otf-demo /var/lib/otf-nuit/images && runuser -u www-data -- ssh-keygen -q -t ed25519 -N '' -C www-data-lecture-du-depot -f /var/www/.ssh/id_ed25519 && cat /var/www/.ssh/id_ed25519.pub
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Une ligne `ssh-ed25519 AAAA… www-data-lecture-du-depot`. C'est la partie publique de la clé, la seule qui s'affiche. Elle se déclare chez l'hébergeur du dépôt du code comme clé de déploiement de ce seul dépôt, en lecture seule, avant le bloc B1e.

Un serveur où `www-data` joint déjà le dépôt du code par une clé de déploiement ne tire pas de clé neuve et ne joue que le premier `install`. C'est le cas du serveur du 2026-11-15, dont la clé est nommée par `/var/www/.ssh/config`.

**En cas d'écart**

Si `ssh-keygen` demande `Overwrite (y/n)?`, une clé est déjà là : répondre `n` et s'arrêter.

#### B1d · l'empreinte de l'hébergeur du dépôt

```bash
runuser -u www-data -- sh -c 'ssh-keyscan -t ed25519 github.com >> /var/www/.ssh/known_hosts' && ssh-keygen -l -F github.com -f /var/www/.ssh/known_hosts
```

L'empreinte s'ajoute au fichier de `www-data`, qui peut déjà en porter d'autres.

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Une ligne `# Host github.com found`, puis une seule empreinte, `SHA256:+DiY3wvvV6TuJJhbpZisF/zLDA0zPMSvHdkr4UvCOqU` pour une clé ED25519 : celle que GitHub publie dans sa documentation (« GitHub's SSH key fingerprints », relevée le 2026-11-15).

**En cas d'écart**

Une autre empreinte dit que le serveur n'a pas joint le bon hôte. Lancer `runuser -u www-data -- ssh-keygen -R github.com -f /var/www/.ssh/known_hosts` et s'arrêter.

Sur une machine où le pare-feu du bloc A4 est chargé, `www-data` ne joint que les adresses de l'ensemble `github`, vide tant que le pas root de la nuit n'a pas tourné. Ce bloc et le suivant y sont alors refusés : ce cas n'a pas de bloc ici, s'arrêter.

#### B1e · le clone

À lancer une fois la clé de B1c déclarée en lecture seule chez l'hébergeur du dépôt.

```bash
cd / && runuser -u www-data -- git clone --quiet <dépôt du code> /var/www/otf-demo && runuser -u www-data -- git -C /var/www/otf-demo checkout --quiet --detach origin/main && runuser -u www-data -- git -C /var/www/otf-demo status --short --branch
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`## HEAD (no branch)`, rien d'autre. HEAD est détaché sur la tête du dépôt en attendant la première nuit, qui le pose sur le commit publié.

**En cas d'écart**

`Permission denied (publickey)` dit que la clé de déploiement n'est pas déclarée, ou pas sur ce dépôt. Tout autre message : s'arrêter sans retirer le dossier.

Puis la preuve que la clé ne peut pas écrire dans le dépôt. `--dry-run` n'envoie rien, même si la clé le pouvait.

```bash
cd / && runuser -u www-data -- git -C /var/www/otf-demo push --dry-run origin HEAD:refs/heads/essai-lecture-seule
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Un refus de l'hébergeur, `ERROR: The key you are authenticating with has been marked as read only.`, suivi de `fatal: Could not read from remote repository.`

**En cas d'écart**

Une ligne `* [new branch]      HEAD -> essai-lecture-seule` dit que la clé écrit dans le dépôt : rien n'a été envoyé, mais s'arrêter, retirer le droit d'écriture de la clé chez l'hébergeur, et relancer ce bloc jusqu'au refus. PHP lit cette clé, comme tout ce que `www-data` lit : son droit d'écriture ouvrirait le dépôt du code à un défaut de la démo.

#### B1f · les deux dossiers que l'application écrit

```bash
install -d -m 0755 -o www-data -g www-data /var/www/otf-demo/.min && install -d -m 0700 -o www-data -g www-data /var/www/otf-demo/.error && find /var/www/otf-demo -maxdepth 1 ! -user www-data; ls -ld /var/www/otf-demo /var/www/otf-demo/.git /var/www/otf-demo/.min /var/www/otf-demo/.error /var/lib/otf-nuit/images
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Aucune ligne pour `find` : tout le premier niveau de l'arbre est à `www-data`. Puis `drwxr-xr-x www-data www-data` pour l'arbre, son `.git`, `.min` et le dossier des images, et `drwx------ www-data www-data` pour `.error`.

Les droits de fichier ne séparent pas l'application de son code : les deux sont à `www-data`. Que PHP n'écrive que dans `.min`, `.error` et `/var/lib/otf-demo` tient aux gardes de son unité, posées en B2c et prouvées en B2e.

Un ancien clone du socle (`/var/www/otf`) ne sert pas à la démo. Aucun bloc ne touche à ce qu'il contient : son retrait attend une décision.

### B2 · pool PHP

L'application tourne dans un pool à elle, sous `www-data`. Aucune crontab n'existe sur le serveur de la démo (décidé le 2026-11-14) : les documents en file ne sont jamais rendus et aucun e-mail ne sort.

#### B2a · état avant

```bash
ls -l /etc/php/8.5/fpm/pool.d /etc/systemd/system/php8.5-fpm.service.d; grep -n -E "^(error_log|pid|include)" /etc/php/8.5/fpm/php-fpm.conf; grep -n -E "^(memory_limit|display_errors|allow_url_fopen|sendmail_path)" /etc/php/8.5/fpm/php.ini; grep -rn -E "fastcgi_pass|\.sock" /etc/nginx/sites-enabled /etc/nginx/conf.d; free -m; ls /etc/cron.d; crontab -l -u www-data | grep -c -v -E "^\s*(#|$)"
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Dans `pool.d`, le seul `www.conf` du paquet. `No such file or directory` pour le dossier du drop-in. La ligne `error_log` de php-fpm, à noter, et son `include` de `pool.d/*.conf`. Les réglages de `php.ini`, dont `memory_limit`, à noter. Aucune ligne de nginx qui nomme une socket PHP. La mémoire de la machine. Puis `0` ou `no crontab for www-data`.

**En cas d'écart**

S'arrêter si un autre pool existe, si un drop-in existe déjà, si nginx passe déjà des requêtes à une socket PHP, ou si `www-data` porte une crontab.

La valeur `<plafond de mémoire du pool>` du bloc B2c se choisit sur cette sortie : huit processus PHP sous leur `memory_limit` et deux Chrome doivent y tenir, MySQL et Redis gardant le reste de la machine.

#### B2b · le pool, à la place de celui du paquet

```bash
cat > /etc/php/8.5/fpm/pool.d/otf-demo.conf <<'EOF'
[global]
error_log = syslog

[otf-demo]
user = www-data
group = www-data
listen = /run/php/otf-demo.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = dynamic
pm.max_children = 8
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
php_admin_flag[allow_url_fopen] = off
php_admin_flag[display_errors] = off
php_admin_value[sendmail_path] = /bin/false
env[HOME] = /var/lib/otf-demo
EOF
mv /etc/php/8.5/fpm/pool.d/www.conf /etc/php/8.5/fpm/pool.d/www.conf.retire && php-fpm8.5 -tt 2>&1 | grep -E "error_log = |\[otf-demo\]|[^_]user = |[^_]listen = |max_children = |allow_url_fopen|display_errors|sendmail_path|test is successful"
```

Le journal de php-fpm part au journal du système : le fichier de `/var/log` que nomme le paquet ne s'ouvre plus une fois l'unité en lecture seule (B2c). Les trois valeurs de `pm` autres que `pm.max_children` sont celles du pool du paquet. `display_errors` est coupé dans le pool pour qu'aucune erreur de PHP ne s'affiche à un visiteur, quoi que dise `php.ini`. `env[HOME]` donne à Chrome, que PHP lance pour les PDF, un dossier personnel où il peut écrire : celui de `www-data`, `/var/www`, est en lecture seule dans l'unité (B2c), et Chrome s'y arrête sans rendre de PDF (ajouté le 2026-12-02).

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Neuf lignes, chacune précédée de `[NOTICE]` et parfois d'une date : `error_log = syslog`, `[otf-demo]`, `user = www-data`, `listen = /run/php/otf-demo.sock`, `pm.max_children = 8`, les trois réglages de PHP (`sendmail_path` à `/bin/false`, `display_errors` et `allow_url_fopen` à `0`), puis `configuration file /etc/php/8.5/fpm/php-fpm.conf test is successful`. Rien n'est encore relancé. Le fichier de pool du 2026-11-15, au compte près, joué avec php-fpm 8.4 sur un poste, rendait ces neuf lignes.

**En cas d'écart**

Sans la ligne `test is successful`, lancer `mv /etc/php/8.5/fpm/pool.d/www.conf.retire /etc/php/8.5/fpm/pool.d/www.conf && rm /etc/php/8.5/fpm/pool.d/otf-demo.conf` et s'arrêter : php-fpm retrouve sa configuration d'avant.

#### B2c · les gardes de l'unité

La valeur `<plafond de mémoire du pool>` est à remplacer avant de coller, par exemple `6G`.

```bash
install -d -m 0755 -o root -g root /etc/systemd/system/php8.5-fpm.service.d && cat > /etc/systemd/system/php8.5-fpm.service.d/otf-demo.conf <<'EOF'
[Service]
MemoryMax=<plafond de mémoire du pool>
PrivateTmp=yes
ProtectHome=read-only
ProtectSystem=strict
ReadWritePaths=/var/lib/otf-demo /var/www/otf-demo/.min /var/www/otf-demo/.error /run/php
InaccessiblePaths=/run/systemd/resolve/io.systemd.Resolve /run/dbus/system_bus_socket
PrivatePIDs=yes
EOF
systemctl daemon-reload && systemctl restart php8.5-fpm; systemctl is-active php8.5-fpm; ls -l /run/php/otf-demo.sock; systemctl show php8.5-fpm -p MemoryMax -p PrivateTmp -p ProtectHome -p ProtectSystem -p ReadWritePaths -p InaccessiblePaths -p PrivatePIDs
```

La socket locale de `systemd-resolved` et celle de D-Bus sont rendues inaccessibles au pool, parce que le refus du port 53 par le pare-feu ne ferme pas cette voie. `PrivatePIDs=yes` donne au pool son propre espace de processus, `/proc` compris : PHP, qui tourne sous le même compte que la nuit et les sessions d'administration, ne peut ni écrire par leur `/proc/<pid>/root`, ni leur envoyer un signal, ni lire leur environnement. Il demande systemd 257 ou plus (259 sur la démo le 2026-12-02) et une unité de type `notify`, ce qu'est celle de php-fpm.

**Sortie attendue**

`active`, puis `srw-rw---- www-data www-data /run/php/otf-demo.sock`, puis les sept réglages tels qu'ils sont écrits dans le fichier, `MemoryMax` en octets.

**En cas d'écart**

Si l'unité n'est pas `active`, lire `journalctl -u php8.5-fpm -n 20 --no-pager` et s'arrêter sur son message. Rien de public ne dépend encore de PHP à ce stade.

#### B2d · le /tmp privé du pool, vidé au bout d'un jour

```bash
printf 'e /tmp/systemd-private-*-php8.5-fpm.service-*/tmp - - - 1d\n' > /etc/tmpfiles.d/otf-demo.conf && systemd-tmpfiles --cat-config | grep -n "systemd-private-.*php8.5-fpm"
```

**Sortie attendue**

La ligne écrite, une fois. Bloc réécrit après avoir été joué, non rejoué sous cette forme. Le motif nomme le dossier privé et non le seul nom du service : `--cat-config` imprime aussi le nom de chaque fichier lu, dont celui du paquet, `/usr/lib/tmpfiles.d/php8.5-fpm.conf`, qu'un `grep` de `php8.5-fpm` prenait pour une seconde ligne. Le vidage lui-même n'a pas été éprouvé : il se constate à partir du surlendemain d'un rendu de PDF, par le bloc du `/tmp` privé de la section « Vérifier que la démo tourne ».

#### B2e · la preuve, jouée dans l'unité du pool

La preuve se joue dans l'unité du pool, et non par `runuser` depuis le shell de root, où les gardes de B2c ne s'appliquent pas et où chaque commande réussirait à tort. `nsenter` entre dans l'espace de montage du processus maitre de `php8.5-fpm`, et `setpriv` y prend le compte `www-data`. Elle éprouve le chemin direct. L'autre voie, l'écriture par `/proc/<pid>/root` d'un processus de `www-data` qui vit hors de l'unité, s'éprouve en lançant `runuser -u www-data -- sleep 30 &` puis le même `touch` vers `/proc/<pid du sleep>/root/var/www/otf-demo/essai-proc`, par `nsenter -t PID -m -p` : sans `PrivatePIDs=yes` le fichier est créé (constaté le 2026-12-02), avec lui `touch` répond `No such file or directory`.

```bash
systemctl show -p MainPID --value php8.5-fpm | xargs -I PID nsenter -t PID -m setpriv --reuid www-data --regid www-data --clear-groups resolvectl query example.org; systemctl show -p MainPID --value php8.5-fpm | xargs -I PID nsenter -t PID -m setpriv --reuid www-data --regid www-data --clear-groups getent hosts example.org; systemctl show -p MainPID --value php8.5-fpm | xargs -I PID nsenter -t PID -m setpriv --reuid www-data --regid www-data --clear-groups touch /var/www/otf-demo/essai-ecriture /var/lib/otf-demo/essai-ecriture; ls /var/www/otf-demo/essai-ecriture /var/lib/otf-demo/essai-ecriture; rm -f /var/lib/otf-demo/essai-ecriture
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Un échec de `resolvectl`, qui ne joint ni D-Bus ni la socket de `systemd-resolved`, et aucune adresse. Pour `getent`, une adresse sur une machine sans pare-feu, rien sur une machine où il est chargé. Puis `touch: cannot touch '/var/www/otf-demo/essai-ecriture'`, suivi de `Read-only file system`, et pour `ls` l'absence du premier fichier et la présence du second.

`InaccessiblePaths=` ne ferme que ces deux sockets : sans la table `inet otf_demo`, le port 53 de 127.0.0.53 reste ouvert au pool, en UDP comme en TCP, et le pool résout encore un nom par ce port. C'est ce que montre l'adresse rendue par `getent`, et ce que le bloc A4 dit perdre.

Cette forme n'a pas été éprouvée : elle est à corriger ici si `nsenter` ne rend pas ce contexte.

**En cas d'écart**

Si `resolvectl` rend une adresse, ou si le fichier d'essai existe dans l'arbre, les gardes de B2c ne s'appliquent pas : lancer `rm -f /var/www/otf-demo/essai-ecriture` et s'arrêter.

### B3 · vhost de la démo

Le vhost vit dans le dépôt et se lit dans l'arbre, comme en production (décidé le 2026-11-15) : le serveur ne porte qu'une ligne d'inclusion, posée dans le fichier `default` du paquet. `demo.cfg` inclut à son tour, depuis l'arbre, `main/main/conf/rewrite/acme.cfg`, `framework/dev/conf/rewrite/bot.cfg`, `framework/dev/conf/rewrite/scan.cfg` et `framework/dev/conf/rewrite/static.cfg`. Rien n'est recopié dans `/etc/nginx`.

nginx lit sa configuration en root, et l'arbre appartient à `www-data` : ce que ce compte écrit dans `demo.cfg` ou dans une de ses quatre inclusions vaut root au rechargement suivant, celui du renouvellement du certificat compris. PHP tourne sous ce compte, et seules les gardes de son unité (B2c) l'empêchent d'écrire dans l'arbre. Il en va de même de `main/main/conf/nginx/gzip.conf` sur un serveur où B3a a repointé son inclusion vers l'arbre. Un `demo.cfg` que `nginx -t` refuse laisse la configuration en cours servie, et se lit dans `journalctl -u nginx`.

#### B3a · état avant

```bash
grep -n -v -E "^\s*(#|$)" /etc/nginx/sites-available/default; ls -l /etc/nginx/sites-enabled /var/www/html/.well-known; cat /etc/letsencrypt/renewal-hooks/deploy/nginx; nginx -T 2> /dev/null | grep -n -E "^\s*include\s"
```

**Sortie attendue**

Le bloc `server` d'origine du paquet et rien d'autre : `listen 80 default_server;`, `listen [::]:80 default_server;`, `root /var/www/html;`, `index`, `server_name _;` et son `location /`. Dans `sites-enabled`, le seul lien `default`. Le lien `.well-known` du bloc A5. Puis le crochet posé en A6, dont la seconde ligne recharge nginx sans `nginx -t` sur un serveur où A6 a été joué le 2026-11-15. Puis toutes les inclusions de la configuration entière, et pas seulement celles du site par défaut : chacune nomme un chemin de `/etc/nginx`, ou un chemin relatif, que nginx lit dans ce dossier.

**En cas d'écart**

Si `default` porte une ligne `include`, s'arrêter et la rapporter : le bloc B3b l'effacerait avec le reste du fichier, et ce cas n'a pas été vu. S'arrêter aussi si un autre site est activé.

Une inclusion qui nomme un fichier d'un ancien clone du socle peut aussi se trouver dans `/etc/nginx/nginx.conf`, que le premier `grep` ne lit pas. Cas vu le 2026-11-15 : `include /var/www/otf/main/main/conf/nginx/gzip.conf;`. Hors de `default`, la consigne est une seule : elle se repointe vers l'arbre de la démo avant B3b, pour que nginx ne lise plus rien dans l'ancien clone. Le bloc B3c contrôle ensuite les droits du fichier repointé :

```bash
sed -i 's#/var/www/otf/main/main/conf/nginx/gzip.conf#/var/www/otf-demo/main/main/conf/nginx/gzip.conf#' /etc/nginx/nginx.conf && nginx -t && nginx -T 2> /dev/null | grep -n -E "^\s*include\s" | grep -c "/var/www/otf/"
```

`syntax is ok` et `test is successful`, puis `0` : plus aucune inclusion ne nomme l'ancien clone. Toute autre inclusion hors de `/etc/nginx` : s'arrêter et rapporter la ligne.

#### B3b · la ligne d'inclusion, vérifiée sans être chargée

Le bloc `server` d'origine du paquet sort de `default` : son `listen 80 default_server` entrerait en conflit avec celui de `demo.cfg`, et il n'a plus rien à servir une fois le certificat obtenu. Une copie du fichier d'avant reste chez root.

```bash
install -m 0644 -o root -g root /etc/nginx/sites-available/default /root/nginx-default-avant-demo && printf 'include /var/www/otf-demo/main/main/conf/rewrite/demo.cfg;\n' > /etc/nginx/sites-available/default && nginx -t
```

**Sortie attendue**

`syntax is ok` et `test is successful`. Rien n'est rechargé à ce stade.

**En cas d'écart**

Si `nginx -t` nomme une ligne, lancer `install -m 0644 -o root -g root /root/nginx-default-avant-demo /etc/nginx/sites-available/default && nginx -t` et s'arrêter sur le premier message.

#### B3c · ce que nginx lit dans l'arbre

```bash
nginx -T 2> /dev/null | grep -n -E "access_log|error_log|include|load_module"; ls -l /var/www/otf-demo/main/main/conf/rewrite/demo.cfg /var/www/otf-demo/main/main/conf/rewrite/acme.cfg /var/www/otf-demo/framework/dev/conf/rewrite/bot.cfg /var/www/otf-demo/framework/dev/conf/rewrite/scan.cfg /var/www/otf-demo/framework/dev/conf/rewrite/static.cfg /var/www/otf-demo/main/main/conf/nginx/gzip.conf; getent group www-data
```

**Sortie attendue**

Pour `grep`, seulement : les journaux de `/var/log/nginx`, les inclusions et les modules de la configuration du paquet, la ligne de `default`, les trois inclusions de `bot.cfg`, `scan.cfg` et `static.cfg`, les deux de `acme.cfg` et celle de `/etc/nginx/fastcgi_params`, plus celle de `main/main/conf/nginx/gzip.conf` dans l'arbre sur un serveur où B3a l'a repointée. Une ligne de `scan.cfg` sort aussi, son motif portant le mot `includes` : elle n'inclut rien. Pour `ls`, six fichiers ordinaires, aucun lien, au compte `www-data`, sans écriture pour les autres : `-rw-r--r--`, ou `-rw-rw-r--` comme le 2026-11-15 pour les cinq premiers. Le sixième, `gzip.conf`, est dans l'arbre sur tout serveur, et nginx ne le lit que là où B3a a repointé son inclusion. Bloc réécrit après avoir été joué, non rejoué sous cette forme : le 2026-11-15, `ls` ne portait que les cinq premiers. L'écriture du groupe est acceptée parce que ce groupe est celui de `www-data`, qui n'a aucun autre membre : `getent group www-data` rend une ligne qui finit par `:` (réécrit le 2026-12-01, non rejoué).

**En cas d'écart**

Un journal hors de `/var/log/nginx`, une inclusion hors de l'arbre et de `/etc/nginx`, un `load_module` qui ne vient pas du paquet, un lien, un fichier inscriptible par les autres ou par un groupe qui n'est pas celui de `www-data` : remettre `default` par la commande d'écart de B3b et s'arrêter.

#### B3d · rechargement, crochet du certificat et retrait du lien du défi

Le crochet de renouvellement posé en A6 est réécrit : il vérifie la configuration avant de recharger, pour qu'un renouvellement ne recharge pas un `demo.cfg` que `nginx -t` refuse. Le lien `/var/www/html/.well-known` du temps A est retiré : `acme.cfg` sert désormais le défi depuis `/var/www/letsencrypt`, où le renouvellement l'écrit.

```bash
systemctl reload nginx && systemctl is-active nginx && printf '#!/bin/sh\nnginx -t -q && systemctl reload nginx\n' > /etc/letsencrypt/renewal-hooks/deploy/nginx && chmod 0755 /etc/letsencrypt/renewal-hooks/deploy/nginx && cat /etc/letsencrypt/renewal-hooks/deploy/nginx && rm /var/www/html/.well-known && certbot renew --dry-run 2>&1 | tail -3; ss -lnt | grep -E ":(80|443) "
```

**Sortie attendue**

`active`, puis les deux lignes du crochet, `#!/bin/sh` et `nginx -t -q && systemctl reload nginx`, puis `Congratulations, all simulated renewals succeeded`, puis nginx en écoute sur `0.0.0.0:80` et `0.0.0.0:443`.

Le site est ouvert dès ce bloc. Tant que le secret (B7) et la première nuit (B9) ne sont pas passés, il répond par une erreur sans contenu.

**En cas d'écart**

Si le rechargement échoue, lire `journalctl -u nginx -n 20 --no-pager` et s'arrêter. Si le renouvellement à blanc échoue, s'arrêter sans remettre le lien : le défi se lit par `curl -sv -m 10 http://www.<domaine de la démo>/.well-known/acme-challenge/essai`, qui doit rendre 404 et non une redirection.

Le renouvellement à blanc ne joue pas les crochets de déploiement : le bloc précédent a relu le crochet sans le lancer. Celui-ci le lance tel que certbot le lancera, et lit son code de sortie.

```bash
/etc/letsencrypt/renewal-hooks/deploy/nginx && echo crochet-reussi || echo crochet-en-echec; systemctl is-active nginx; journalctl -u nginx -n 2 --no-pager
```

**Sortie attendue**

`crochet-reussi`, puis `active`, puis au journal une ligne de rechargement de nginx (`Reloaded`) à l'heure du bloc.

**En cas d'écart**

`crochet-en-echec` dit que `nginx -t` refuse la configuration ou que le rechargement a échoué : lire `nginx -t` et s'arrêter. La configuration en cours reste servie.

### B4 · la clé de publication et sa commande forcée

La production dépose ses fichiers sous `www-data`, qui sert aussi la démo, joue la nuit, possède l'arbre et lit les identifiants de la nuit. La comparaison exacte faite par l'enveloppe est la seule garde entre la clé de la production et ce compte. Et comme nginx lit le vhost en root dans l'arbre de ce compte (B3), qui ouvre `www-data` obtient root au rechargement suivant : les trois options posées devant la clé ne gardent pas seulement le dépôt, elles sont la garde de root. `restrict` ferme le terminal, les redirections et `~/.ssh/rc`, `from=` borne l'adresse d'où la clé entre, `command=` remplace toute commande demandée par l'enveloppe.

La clé est une ligne du fichier de clés de `www-data`, `/var/www/.ssh/authorized_keys`, à côté des clés de la connexion. sshd ne porte aucun réglage propre à la démo.

#### B4a · état avant

```bash
sshd -T | grep -E "^(authorizedkeysfile|permituserenvironment|passwordauthentication|strictmodes|acceptenv) "; grep -n -i -E "^\s*(include|match)" /etc/ssh/sshd_config; ls -l /etc/ssh/sshd_config.d; sysctl kernel.yama.ptrace_scope; getent passwd www-data | cut -d : -f 7; test -f /var/www/.ssh/authorized_keys && test ! -L /var/www/.ssh/authorized_keys && echo fichier-ordinaire && ls -l /var/www/.ssh/authorized_keys
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`authorizedkeysfile .ssh/authorized_keys .ssh/authorized_keys2`, `permituserenvironment no`, `strictmodes yes`, la valeur de `passwordauthentication`, à noter, puis `acceptenv LANG LC_* COLORTERM NO_COLOR` sur une seule ligne, le défaut d'Ubuntu 26.04 (constaté le 2026-11-15). Puis la ligne `Include /etc/ssh/sshd_config.d/*.conf` de `sshd_config`, et aucune ligne `Match`. Puis les fichiers déjà posés dans `sshd_config.d`. Puis `kernel.yama.ptrace_scope = 1`, ou plus : la session du dépôt, la nuit et PHP tournent sous le même compte, et ce réglage borne l'attachement de l'un à l'autre. Il ne dit rien de l'accès par `/proc/<pid>/root`, voie qui n'est pas éprouvée au 2026-12-02 et pour laquelle un bloc de preuve est à jouer. Puis le shell de `www-data`, `/bin/sh` ou `/bin/dash`, qui ne lisent aucun fichier de démarrage quand sshd les lance pour une commande. Puis `fichier-ordinaire` et le fichier de clés, à `www-data`, en `-rw-------` ou `-rw-r--r--`.

**En cas d'écart**

S'arrêter si `sshd_config` n'inclut pas `sshd_config.d`, s'il porte un bloc `Match`, si `permituserenvironment` vaut autre chose que `no`, si une ligne `acceptenv` nomme autre chose que `LANG`, `LC_*`, `COLORTERM` et `NO_COLOR`, ou si `ptrace_scope` vaut `0`. Si `fichier-ordinaire` ne sort pas, le fichier de clés manque ou c'est un lien : `ls -l /var/www/.ssh/authorized_keys`, qui ne suit pas un lien, dit lequel. S'arrêter et le rapporter.

Un shell `bash` lit `/var/www/.bashrc` quand sshd le lance, avant la commande forcée, et `zsh` lit de même `/var/www/.zshenv`. Le bloc qui suit donne alors à `www-data` un shell qui ne lit rien. Il change aussi le shell des connexions de l'administrateur, à partir de la suivante. Le terminal en cours reste ouvert.

```bash
usermod --shell /bin/sh www-data && getent passwd www-data | cut -d : -f 7
```

**Sortie attendue**

`/bin/sh`. Puis, depuis un poste extérieur, dans un second terminal, `ssh <adresse du serveur> true && echo connexion-neuve-ok` rend `connexion-neuve-ok`. Ces sorties sont déduites.

**En cas d'écart**

Si la connexion neuve échoue, relancer le bloc avec le shell d'avant à la place de `/bin/sh`, et s'arrêter.

#### B4b · la ligne de la clé, dans le fichier de clés de www-data

Deux valeurs sont à remplacer avant de coller. `<clé publique de publication>` est la partie publique de la paire de clés propre au dépôt, faite sur la production à l'étape 2 de B8. Une partie publique n'est pas un secret. `<adresse de la production>` est l'adresse d'où la production se connecte au serveur de la démo, donnée par qui administre la production. Elle ne s'écrit ni dans ce document ni dans un compte rendu, et le bloc une fois rempli la porte.

Le bloc ajoute une ligne et ne touche à aucune autre. Il ne fait rien si le fichier n'est pas un fichier ordinaire, si une ligne nomme déjà l'enveloppe, ou si le fichier ne finit pas par un saut de ligne, la ligne neuve se collant alors à la dernière clé. Le terminal en cours reste ouvert jusqu'à la preuve.

```bash
test -f /var/www/.ssh/authorized_keys && test ! -L /var/www/.ssh/authorized_keys && ! grep -q otf-demo-depot /var/www/.ssh/authorized_keys && tail -c 1 /var/www/.ssh/authorized_keys | wc -l | grep -qx 1 && echo pose-permise && { printf '%s\n' 'restrict,from="<adresse de la production>",command="/usr/local/sbin/otf-demo-depot" <clé publique de publication>' >> /var/www/.ssh/authorized_keys; ls -l /var/www/.ssh/authorized_keys; grep -c otf-demo-depot /var/www/.ssh/authorized_keys; grep -F otf-demo-depot /var/www/.ssh/authorized_keys | ssh-keygen -l -f -; grep -F otf-demo-depot /var/www/.ssh/authorized_keys | cut -d ' ' -f 1 | sed -E 's/from="[0-9a-f.:]+"/from="adresse-masquee"/'; }
```

**Sortie attendue** (déduit)

`pose-permise`. Puis le fichier de clés avec le propriétaire et les droits lus en B4a. Puis `1`. Puis l'empreinte de la clé, la même que rend `ssh-keygen -l -f` sur la partie publique, côté production. Puis les options de la ligne et elles seules, son premier champ, sans rien de la clé : `restrict`, `from="adresse-masquee"`, l'adresse étant masquée par le bloc, puis `command=` suivi entre guillemets du chemin de la copie root de l'enveloppe, séparés par des virgules et dans cet ordre. Cette dernière sortie se colle telle quelle dans le compte rendu du bloc. Puis, depuis un poste extérieur, dans un second terminal, `ssh <adresse du serveur> true && echo connexion-neuve-ok` rend `connexion-neuve-ok`.

Rien n'est à recharger : sshd relit le fichier de clés à chaque connexion.

**En cas d'écart**

Si `pose-permise` ne sort pas, rien n'a été écrit : le fichier de clés n'est plus un fichier ordinaire, la ligne est déjà posée, ou le fichier ne finit pas par un saut de ligne. Ne pas recoller le bloc avant de savoir lequel.

Si `ssh-keygen` répond `is not a public key file`, si le premier champ commence par `ssh-` (les options manquent, la clé ouvrirait un shell depuis n'importe où), s'il lui manque une des trois options, si `from=` sort vide ou non masqué, ou si la connexion neuve échoue : lancer `sed -i '/otf-demo-depot/d' /var/www/.ssh/authorized_keys` dans le terminal resté ouvert, vérifier qu'une connexion neuve passe, et s'arrêter.

Tant que le bloc B5 n'a pas posé l'enveloppe, la commande forcée nomme un fichier absent : une connexion par la clé de publication est refusée.

### B5 · copies root des trois scripts

Ce qui s'exécute sur le serveur est une copie root:root de chaque script, dans `/usr/local/sbin`, jamais le fichier de l'arbre, que `www-data` peut réécrire :

- `main/main/conf/demo/depot.sh` vers `/usr/local/sbin/otf-demo-depot`, l'enveloppe du dépôt ;
- `main/main/conf/demo/pare-feu.sh` vers `/usr/local/sbin/otf-demo-pare-feu`, le pas root de la nuit, recopié avec ou sans pare-feu, l'unité le lançant dans les deux cas ;
- `main/main/conf/demo/nuit.sh` vers `/usr/local/sbin/otf-demo-nuit`, la nuit elle-même. L'unité lance cette copie et non le fichier de l'arbre, parce que le commit déposé par une nuit changerait sinon le script de la nuit suivante.

À l'inverse du vhost, un commit publié ne change ces copies qu'à la recopie suivante, faite à la main par les blocs B5a et B5b. `base/structure/test/DemoNightSentinel.t.php` tient les sources d'accord avec le code PHP et avec ce document : étapes, champs du fichier de nuit, commandes du dépôt, noms des fichiers, types d'images, chemins des copies.

#### B5a · ce qui va être recopié

```bash
cd / && runuser -u www-data -- git -C /var/www/otf-demo rev-parse HEAD; runuser -u www-data -- git -C /var/www/otf-demo status --short main/main/conf/demo; sha256sum /var/www/otf-demo/main/main/conf/demo/depot.sh /var/www/otf-demo/main/main/conf/demo/nuit.sh /var/www/otf-demo/main/main/conf/demo/pare-feu.sh; ls -l /usr/local/sbin
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Le commit de l'arbre, aucune ligne pour `git status` (les trois fichiers sont ceux du commit), trois empreintes, et aucun fichier `otf-demo-` dans `/usr/local/sbin`. Les trois scripts se relisent sur un poste, au même commit, avant le bloc suivant : `sha256sum` y rend les mêmes empreintes.

**En cas d'écart**

Si `git status` rend une ligne, un script de l'arbre n'est plus celui du commit : s'arrêter.

#### B5b · la recopie

```bash
install -m 0755 -o root -g root /var/www/otf-demo/main/main/conf/demo/depot.sh /usr/local/sbin/otf-demo-depot && install -m 0755 -o root -g root /var/www/otf-demo/main/main/conf/demo/nuit.sh /usr/local/sbin/otf-demo-nuit && install -m 0755 -o root -g root /var/www/otf-demo/main/main/conf/demo/pare-feu.sh /usr/local/sbin/otf-demo-pare-feu && sh -n /usr/local/sbin/otf-demo-depot && sh -n /usr/local/sbin/otf-demo-pare-feu && bash -n /usr/local/sbin/otf-demo-nuit && ls -l /usr/local/sbin/otf-demo-depot /usr/local/sbin/otf-demo-nuit /usr/local/sbin/otf-demo-pare-feu && sha256sum /usr/local/sbin/otf-demo-depot /usr/local/sbin/otf-demo-nuit /usr/local/sbin/otf-demo-pare-feu
```

**Sortie attendue**

Trois lignes `-rwxr-xr-x root root`, puis les trois empreintes de B5a, dans le même ordre.

**En cas d'écart**

Une empreinte qui diffère de B5a dit que le fichier a changé entre les deux blocs : s'arrêter.

#### B5c · l'enveloppe refuse ce qu'elle ne connait pas

```bash
cd / && runuser -u www-data -- env SSH_ORIGINAL_COMMAND='ls' /usr/local/sbin/otf-demo-depot && echo accepte || echo refuse; runuser -u www-data -- env SSH_ORIGINAL_COMMAND='rm -f manifest.json' /usr/local/sbin/otf-demo-depot && echo accepte || echo refuse; runuser -u www-data -- /usr/local/sbin/otf-demo-depot && echo accepte || echo refuse; ls -l /srv/otf-depot
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`refuse`, `accepte`, `refuse`, puis dans le dossier de dépôt le seul fichier `verrou`, vide, à `www-data`, que l'enveloppe vient de créer et que la nuit attend.

**En cas d'écart**

Si la première ou la troisième ligne dit `accepte`, s'arrêter : l'enveloppe laisse passer une commande qu'elle ne connait pas.

### B6 · unités systemd du réveil

La nuit n'a pas de cron. Elle part quand le témoin du dépôt change. Le retrait du témoin, par lequel chaque dépôt commence, réveille aussi l'unité : la nuit sort alors sans rien écrire.

#### B6a · les deux unités

```bash
cat > /etc/systemd/system/otf-demo-nuit.service <<'EOF'
[Unit]
Description=Nuit de la démo

[Service]
Type=oneshot
User=www-data
Group=www-data
ExecStartPre=+/usr/local/sbin/otf-demo-pare-feu
ExecStart=/usr/local/sbin/otf-demo-nuit
ProtectSystem=strict
ProtectHome=yes
PrivateTmp=yes
ReadWritePaths=/var/lib/otf-nuit /var/www/otf-demo /srv/otf-depot
EOF
cat > /etc/systemd/system/otf-demo-nuit.path <<'EOF'
[Unit]
Description=Réveil de la nuit de la démo au changement du témoin

[Path]
PathChanged=/srv/otf-depot/manifest.json

[Install]
WantedBy=multi-user.target
EOF
systemd-analyze verify /etc/systemd/system/otf-demo-nuit.service /etc/systemd/system/otf-demo-nuit.path && echo unites-valides
```

`ReadWritePaths=` s'arrête à `/var/lib/otf-nuit`, à l'arbre et au dossier de dépôt. Il ne couvre jamais `/etc` ni `/var/www/.ssh` : la nuit lit ses identifiants et la clé de lecture du dépôt (B1c) sans pouvoir les réécrire, pas plus que le fichier de clés ssh de son compte. L'arbre, lui, reste inscriptible, et nginx y lit le vhost en root (B3). `ProtectHome=yes` rend `/home`, `/root` et `/run/user` inaccessibles à la nuit, qui n'y lit rien : le dossier personnel de `www-data` est `/var/www`, que ce réglage ne touche pas. `ExecStartPre=+` lance en root le seul pas root de la nuit, hors de ces gardes. Sans la table `inet otf_demo`, ou sans `nft`, et sans fichier `/etc/otf-demo/pare-feu.nft`, ce pas retire un compteur resté d'avant et sort sans erreur : la nuit part. Si ce fichier existe et que la table manque, le pare-feu est tombé : le pas arrête l'unité, et la veille du matin signale une nuit non importée. Avec la table, un compteur illisible arrête l'unité de même.

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`unites-valides`. Un avertissement de `systemd-analyze` sur une autre unité du serveur ne compte pas.

**En cas d'écart**

Si `systemd-analyze` nomme une ligne d'une des deux unités, s'arrêter sans les activer.

#### B6b · le réveil armé, et un tour à vide

Sans témoin dans le dossier de dépôt, la nuit sort sans rien écrire : le tour à vide éprouve le pas root et les gardes de l'unité.

```bash
systemctl daemon-reload && systemctl enable --now otf-demo-nuit.path && systemctl is-active otf-demo-nuit.path; systemctl cat otf-demo-nuit.service | grep -E "^(User|ExecStartPre|ExecStart|ProtectSystem|ProtectHome|ReadWritePaths)="; systemctl start otf-demo-nuit.service; systemctl show otf-demo-nuit.service -p Result -p ExecMainStatus; ls /var/lib/otf-nuit/night.json /run/otf-demo-pare-feu
```

**Sortie attendue**

`active`, puis les six lignes de l'unité, dont `ProtectHome=yes` et `ReadWritePaths=/var/lib/otf-nuit /var/www/otf-demo /srv/otf-depot`, puis `Result=success` et `ExecMainStatus=0`, puis `No such file or directory` pour le fichier de nuit. Sans pare-feu sur la machine, `/run/otf-demo-pare-feu` est absent lui aussi.

**En cas d'écart**

Si `Result` n'est pas `success`, lire `journalctl -u otf-demo-nuit.service -n 20 --no-pager` et s'arrêter sur son message.

### B7 · secret de la démo

Le secret de l'installation, sur le modèle de `main/secret-example.c.php`, appartient à root et au groupe `www-data`, en 0640 : PHP et la nuit le lisent sans pouvoir écrire dedans. Le dossier `main/` qui le porte est à `www-data` : la nuit pourrait le remplacer par un autre fichier, et seules les gardes de l'unité PHP-FPM le refusent à PHP (déduit). Il pose, sans qu'aucune valeur ne s'affiche :

- l'environnement `demo` ;
- la coupure des appels sortants (`\main\MainSetting::cutOff()`) ;
- le compte MySQL `otf_demo` de `/etc/otf-demo/demo.cnf`, sur la base `demo_ouvretaferme` ;
- le préfixe Redis `demo:`, que la bascule vide ;
- le chemin des images, sur le lien `/var/lib/otf-nuit/images/actuel` ;
- des clés de routes distantes neuves, propres à la démo, tirées au hasard par le bloc ;
- la clé de la veille (`\structure\StructureSetting::setDemoWatchKey()`), la même valeur que dans le secret de la production, de 32 caractères au moins ;
- le jeton de la cartographie, s'il est fourni.

Il ne porte aucun administrateur, aucun webhook, aucune clé d'un service tiers autre que la cartographie.

#### B7a · la clé de la veille, posée sans s'afficher

La valeur à poser, tirée par `openssl rand -hex 32`, est celle que le secret de la production donnera à `\structure\StructureSetting::setDemoWatchKey()` (étape 4 de B8). Elle ne s'écrit ni dans ce document, ni dans un message, ni dans la sortie rapportée d'un bloc. Le bloc coupe l'écho du terminal, qui parait alors figé : il dit d'abord quoi faire. Après l'avoir collé, coller la valeur, qui ne s'affiche pas, appuyer sur Entrée, puis sur Ctrl-D.

```bash
install -m 0600 -o root -g root /dev/null /etc/otf-demo/veille.cle && echo "Coller la clé, appuyer sur Entrée, puis sur Ctrl-D. Rien ne s'affiche pendant la saisie." && stty -echo && cat > /etc/otf-demo/veille.cle; stty echo; wc -c /etc/otf-demo/veille.cle
```

**Sortie attendue**

La consigne, puis rien pendant la saisie, puis le nombre de caractères du fichier : `65` pour une clé tirée par `openssl rand -hex 32` et suivie d'Entrée, `64` si elle a été collée sans saut de ligne, Ctrl-D se frappant alors deux fois. Aucun autre nombre : B7b n'accepte que 64 chiffres hexadécimaux.

**En cas d'écart**

Si le terminal n'affiche plus ce qui est tapé, lancer `stty echo`. Sur un autre nombre que `64` ou `65`, relancer le bloc.

Le jeton de la cartographie se pose de la même façon, dans `/etc/otf-demo/carte.cle`. Il est facultatif : sans lui, la cartographie ne s'affiche pas et le reste fonctionne.

```bash
install -m 0600 -o root -g root /dev/null /etc/otf-demo/carte.cle && echo "Coller le jeton, appuyer sur Entrée, puis sur Ctrl-D. Rien ne s'affiche pendant la saisie." && stty -echo && cat > /etc/otf-demo/carte.cle; stty echo; wc -c /etc/otf-demo/carte.cle
```

#### B7b · le fichier, écrit par PHP

D'abord la forme de la clé de la veille, sans l'afficher :

```bash
grep -q -E '^[0-9a-f]{64}$' /etc/otf-demo/veille.cle && echo cle-bien-formee
```

**Sortie attendue**

`cle-bien-formee` : 64 chiffres hexadécimaux, ce que rend `openssl rand -hex 32`.

**En cas d'écart**

Rien ne sort : la valeur collée n'est pas la clé entière, ou porte autre chose. Reprendre B7a.

Puis le fichier. Le bloc lit le mot de passe MySQL et la clé de la veille dans leurs fichiers, tire les quatre clés de routes distantes et la clé qui signe les ventes de caisse, propre à la démo (sans elle, passer une vente en payée lève une erreur), et écrit le secret. Il n'affiche aucune valeur.

```bash
install -m 0640 -o root -g www-data /dev/null /var/www/otf-demo/main/secret.c.php && php <<'PHP'
<?php
if(preg_match('/^password="(.*)"$/m', file_get_contents('/etc/otf-demo/demo.cnf'), $password) !== 1) {
	fwrite(STDERR, "mot de passe MySQL illisible\n");
	exit(1);
}
$watch = trim(file_get_contents('/etc/otf-demo/veille.cle'));
if(strlen($watch) < 32) {
	fwrite(STDERR, "clé de la veille absente ou trop courte\n");
	exit(1);
}
$map = is_file('/etc/otf-demo/carte.cle') ? trim(file_get_contents('/etc/otf-demo/carte.cle')) : '';
$server = ['name' => 'ouvretaferme', 'type' => 'MySQL', 'host' => 'localhost', 'port' => 3306, 'login' => 'otf_demo', 'password' => $password[1], 'bases' => ['demo_ouvretaferme']];
$lines = [
	'<?php',
	'define(\'LIME_ENV\', ENV_DEMO);',
	'\main\MainSetting::cutOff();',
	'Database::addServer('.var_export($server, TRUE).');',
	'RedisCache::addServer(\'default\', \'127.0.0.1\', 6379, [\'timeout\' => 2]);',
	'RedisCache::setPrefix(\'demo:\');',
	'require_once Lime::getPath().\'/package.c.php\';',
	'\media\MediaSetting::$basePath = \'/var/lib/otf-nuit/images/actuel\';',
	'\map\MapSetting::$mapboxToken = '.var_export($map, TRUE).';',
	'Lime::setRemoteKey(\'selling\', '.var_export(bin2hex(random_bytes(32)), TRUE).');',
	'Lime::setRemoteKey(\'accounting\', '.var_export(bin2hex(random_bytes(32)), TRUE).');',
	'Lime::setRemoteKey(\'invoicing\', '.var_export(bin2hex(random_bytes(32)), TRUE).');',
	'Lime::setRemoteKey(\'head\', '.var_export(bin2hex(random_bytes(32)), TRUE).');',
	'\structure\StructureSetting::setDemoWatchKey('.var_export($watch, TRUE).');',
	'\main\MainSetting::$hmacKeys = ['.var_export(bin2hex(random_bytes(32)), TRUE).'];',
	'?>',
];
file_put_contents('/var/www/otf-demo/main/secret.c.php', implode("\n", $lines)."\n");
PHP
ls -l /var/www/otf-demo/main/secret.c.php; php -l /var/www/otf-demo/main/secret.c.php; grep -c "setRemoteKey" /var/www/otf-demo/main/secret.c.php; grep -c "hmacKeys" /var/www/otf-demo/main/secret.c.php; grep -c -i -E "admin|webhook|mycelium|apikey" /var/www/otf-demo/main/secret.c.php; cd / && runuser -u www-data -- git -C /var/www/otf-demo status --short
```

Les noms qui commencent par `$` sont des variables de PHP, que le shell ne lit pas : le bloc est entre apostrophes.

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`-rw-r----- root www-data /var/www/otf-demo/main/secret.c.php`, puis `No syntax errors detected`, puis `4`, puis `1`, puis `0`, puis aucune ligne pour `git status` : le dépôt ignore ce fichier.

**En cas d'écart**

Sur un des deux messages d'erreur du bloc, le fichier est resté vide : corriger la cause (B7a pour la clé) et relancer. Si `git status` nomme le secret, s'arrêter.

#### B7c · les fichiers de passage sont retirés

```bash
rm -f /etc/otf-demo/veille.cle /etc/otf-demo/carte.cle && ls -l /etc/otf-demo
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`bascule.cnf` et `import.cnf` à `www-data` en `-rw-------`, `demo.cnf` à root en `-rw-------`, et `pare-feu.nft` seulement sur une machine à pare-feu.

### B8 · côté production

Ces gestes se font sur la production, par une personne de l'équipe, dans cet ordre. L'ordre est celui du 2026-11-15. Les étapes 1 et 2 précèdent le bloc B4b, qui reçoit la partie publique de la clé. Les blocs B4 à B7 se jouent ensuite sur le serveur de la démo. L'étape 3 les suit, puisqu'elle prouve par ssh que la clé posée en B4b n'ouvre que l'enveloppe, puis viennent les étapes 4 et 5. La clé de la veille est la même des deux côtés : celle que B7a a posée sur le serveur de la démo est celle que l'étape 4 écrit dans le secret de la production.

**Les blocs de B8 se jouent sur la production, sous le compte qui joue ses crons, jamais sur le serveur de la démo.** Le premier y a été lancé par erreur le 2026-11-15. Il s'y annule par `rmdir /var/www/demo-export` et `rm ~/.ssh/demo-depot ~/.ssh/demo-depot.pub`, sous le compte qui l'a lancé.

Les étapes 1 et 2, le dossier de l'export et la paire de clés propre au dépôt, sans phrase de passe :

```bash
mkdir -m 0750 /var/www/demo-export; test -e ~/.ssh/demo-depot || ssh-keygen -q -t ed25519 -N "" -C demo-depot -f ~/.ssh/demo-depot; ls -ld /var/www/demo-export; ls -l ~/.ssh/demo-depot ~/.ssh/demo-depot.pub; ssh-keygen -l -f ~/.ssh/demo-depot.pub; cat ~/.ssh/demo-depot.pub
```

**Sortie attendue**

`drwxr-x---` pour le dossier, au compte des crons. `-rw-------` pour `demo-depot` et `-rw-r--r--` pour `demo-depot.pub`. Puis l'empreinte de la clé, que B4b doit rendre à l'identique. Puis la partie publique, `ssh-ed25519 AAAA… demo-depot` : c'est la `<clé publique de publication>` de B4b. Rejoué, le bloc dit `File exists` pour le dossier et garde la clé déjà faite.

**En cas d'écart**

Un dossier ou une clé à un autre compte que celui des crons : s'arrêter, `structure/cron/demo` ne pourrait ni écrire l'export ni lire la clé.

L'étape 3, l'empreinte d'hôte du serveur de la démo dans le `known_hosts` de ce compte, et la preuve que la clé n'ouvre que l'enveloppe. L'envoi refuse un hôte inconnu et n'apprend aucune empreinte. Le bloc se joue une fois B4 à B7 passés sur le serveur de la démo, et avant l'étape 5 :

```bash
ssh-keygen -l -F <adresse du serveur>; ssh -i ~/.ssh/demo-depot -o BatchMode=yes -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes www-data@<adresse du serveur> ls; echo code-$?
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué ; le bloc de la production de la section « Bascule sous www-data (2026-12-01) » a prouvé le même refus ce jour-là, par `DemoExportLib::getSendCommand()`)

L'empreinte ED25519 du serveur de la démo, la même que rend sur ce serveur `ssh-keygen -l -f /etc/ssh/ssh_host_ed25519_key.pub`. Puis `code-1`, sans aucun texte : la connexion passe, et l'enveloppe refuse `ls`, qui n'est pas une commande du dépôt.

**En cas d'écart**

`Host key verification failed` : l'empreinte manque au `known_hosts` du compte, ou n'est plus celle du serveur. Elle se compare d'abord à celle du serveur, et ne s'ajoute qu'ensuite. `Permission denied` : la clé n'est pas celle de B4b, ou la production ne sort pas par l'adresse du `from=`. Une liste de fichiers : la clé ouvre un shell, B4b est à relire. Dans les trois cas, s'arrêter avant l'étape 5.

Les étapes suivantes ne sont pas des blocs :

4. dans le secret de la production, `\structure\StructureSetting::setDemoWatchKey()`, avec la valeur tirée par `openssl rand -hex 32` et posée à B7a ;
5. dans le secret de la production, `\structure\StructureSetting::$demoServer`, avec ses trois clés `user` (`www-data`), `hostname` et `identity` (le chemin de la clé `demo-depot` de l'étape 2) ensemble. Dès cette étape, la publication de 4 h part vers le serveur de la démo ;
6. un contrôle, sans rien poser : la crontab du compte porte déjà les lignes `structure/cron/demo` et `structure/cron/demo:watch` de `main/main/conf/crontab/prod` (`migration/2026-11-14-demo-veille-crontab.md`). `crontab -l | grep -c "structure/cron/demo"` y rend `2`.

L'allumage de la veille du matin vient en dernier, au bloc B11.

### B9 · première nuit et recette

#### B9a · avant la publication

```bash
systemctl is-active otf-demo-nuit.path; ls -l /srv/otf-depot /var/lib/otf-nuit/night.json
```

**Sortie attendue**

`active`, le seul fichier `verrou` dans le dossier de dépôt, et `No such file or directory` pour le fichier de nuit.

La première nuit se déclenche alors à la main, sur la production, par une personne de l'équipe, sous le compte qui joue ses crons et depuis l'arbre de la production :

```bash
php framework/lime.php -e prod structure/cron/demo
```

La commande recopie la démo, la publie, et ne rend la main qu'après l'envoi. Elle n'affiche rien quand tout s'est bien passé. Un message qui cite ssh et un code dit que l'envoi a été refusé : les étapes 2, 3 et 5 de B8 et le bloc B4 sont à relire. « Table 'demo_ouvretaferme.structure' doesn't exist » dit que le code de la production est antérieur à la correction de `DemoLib::close()` (`base/structure/lib/Demo.l.php`) : une recopie arrêtée après avoir démonté la base de démonstration la laissait sans cette table, et la suivante levait en voulant la fermer. Sur un code qui porte la correction, la recopie repart d'une base démontée.

#### B9b · ce que la nuit a fait

Sur le serveur de la démo, une fois la commande de la production revenue :

```bash
ls -l /srv/otf-depot; systemctl show otf-demo-nuit.service -p ActiveState -p Result -p ExecMainStatus; journalctl -u otf-demo-nuit.service -n 20 --no-pager; cat /var/lib/otf-nuit/night.json
```

**Sortie attendue**

Dans le dossier de dépôt, `verrou`, les deux dumps, `images.tar.gz` et `manifest.json`, sans aucun `.tmp`. Puis `ActiveState=inactive`, `Result=success`, `ExecMainStatus=0`. Puis le fichier de nuit : `builtAt` et `importedAt` du jour, `commit` sur 40 caractères, `failure` à `null`, `blocked` à `0`.

**En cas d'écart**

`ActiveState=activating` dit que la nuit tourne encore : attendre et relancer le bloc. Si `failure` nomme une étape, la section « Lire un refus » dit quoi regarder. La cause corrigée, `systemctl start otf-demo-nuit.service` rejoue la nuit sur le même dépôt. Si `Result=success` sans fichier de nuit, le témoin posé n'a pas réveillé l'unité : lancer `systemctl start otf-demo-nuit.service`, relancer le bloc, et s'arrêter en le signalant, le réveil par chemin n'ayant pas joué.

#### B9c · la bascule

```bash
readlink /var/lib/otf-nuit/images/actuel; cd / && runuser -u www-data -- git -C /var/www/otf-demo rev-parse HEAD; mysql -N -e "SELECT table_schema, COUNT(*) FROM information_schema.tables WHERE table_schema LIKE 'demo%' GROUP BY table_schema"; zcat /srv/otf-depot/demo_ouvretaferme.sql.gz | grep -c GTID_PURGED; mysql -N -e "SELECT CONCAT('SELECT ''', table_schema, '.', table_name, ''', COUNT(*) FROM \`', table_schema, '\`.\`', table_name, '\`;') FROM information_schema.tables WHERE table_schema LIKE 'demo%' AND table_name LIKE 'training%'" | mysql -N
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`a`, puis le commit du fichier de nuit, puis deux lignes, une par base `demo_`, chacune avec son nombre de tables. Les bases `demotoday_` sont vides après la bascule et ne sortent pas, celles de `demoyesterday_` non plus après une première nuit. Puis `0` : le dump ne porte pas d'instruction `GTID_PURGED`, que le compte d'import ne peut pas jouer. Puis deux tables du package `training`, `demo_ouvretaferme.trainingFarm` et `demo_ouvretaferme.trainingWebinar`, chacune suivie de `0`. Bloc réécrit après avoir été joué, non rejoué sous cette forme : ces deux lignes ont été constatées le 2026-11-15 sur une base de développement, pas sur le serveur de la démo. Elles existent parce que `DemoLib::createTables()` crée la table de chaque module, et elles sont vides parce que `DemoLib::COPY_PACKAGE_EXCLUDE` (`base/structure/lib/Demo.l.php`) n'écarte un package que de la copie des lignes.

**En cas d'écart**

Un commit qui diffère de celui du fichier de nuit, une base `demotoday_` dans la liste, une table `training` qui porte des lignes ou une troisième table `training` : s'arrêter et rapporter la sortie.

#### B9d · l'application, sous son compte

```bash
cd /var/www/otf-demo && runuser -u www-data -- php framework/lime.php -e demo -r 'echo \main\MainSetting::isCutOff() ? "coupure-posee" : "coupure-absente", " ", LIME_ENV, " ", \media\MediaSetting::$basePath, "\n";'; cd /
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

`coupure-posee demo /var/lib/otf-nuit/images/actuel`.

**En cas d'écart**

`coupure-absente`, un autre environnement ou une erreur de connexion à MySQL : s'arrêter, le secret de B7 est à reprendre.

Puis la route de la veille, signée sur le serveur lui-même, sous le compte de l'application, avec la clé du secret. La signature passe à `curl` par son entrée et ne s'affiche pas :

```bash
cd /var/www/otf-demo && runuser -u www-data -- php framework/lime.php -e demo -r 'echo "header = \"Authorization: ", \Lime::signRemoteHeader(\structure\DemoWatchLib::KEY, \structure\DemoWatchLib::URL), "\"\n";' | curl -s -K - https://www.<domaine de la démo>/structure/remote/demo; cd /
```

**Sortie attendue** (réécrit le 2026-12-01, non rejoué)

Le fichier de nuit en JSON, augmenté de `head`, qui porte le même commit que `commit`.

**En cas d'écart**

Une réponse vide ou une page d'erreur : s'arrêter. La clé de la veille est absente, trop courte, ou le site ne répond pas en local (bloc A7).

### B10 · vérification depuis l'extérieur

Depuis un poste extérieur :

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://www.<domaine de la démo>/; curl -sI https://www.<domaine de la démo>/ | grep -i x-robots-tag; curl -s -o /dev/null -w '%{http_code}\n' https://www.<domaine de la démo>/api/x; curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' http://<domaine de la démo>/; curl -s -o /dev/null -w '%{http_code}\n' https://media.<domaine de la démo>/user-avatar/x; curl -s -o /dev/null -w '%{http_code}\n' https://www.<domaine de la démo>/structure/remote/demo
```

**Sortie attendue**

`200`, l'en-tête `x-robots-tag: noindex, nofollow`, `404` pour `/api/`, `301 https://www.<domaine de la démo>/` pour le nom nu, `404` pour un type d'image qui n'est pas publié, et un code autre que `200` pour la route de la veille appelée sans signature.

Aucune connexion ssh ne s'éprouve plus d'ici : le serveur n'a pas de compte propre à la démo à refuser, et `www-data` est le compte par lequel un poste d'administration se connecte. Que la clé de publication n'ouvre que l'enveloppe se prouve depuis la production, à l'étape 3 de B8.

**En cas d'écart**

Un `200` sur la route de la veille sans signature : s'arrêter et rapporter la sortie.

Enfin, dans un navigateur, un PDF se rend depuis la démo et porte la mention de document de démonstration, et une carte s'affiche si le jeton de la cartographie a été posé. Sur une machine où le pare-feu est chargé, `runuser -u www-data -- getent hosts example.org` ne rend rien et le compteur `nft list counter inet otf_demo refus` monte. Sans lui, ce contrôle ne se joue pas ici : il revient à ce que l'hébergeur filtre.

### B11 · côté production, la veille du matin

La veille du matin s'allume en dernier, une fois qu'une nuit a réussi. Ces gestes se font sur la production, par une personne de l'équipe. Aucun n'est un bloc de ce document.

1. Attendre une nuit partie seule à 4 h, par la crontab contrôlée à l'étape 6 de B8, et relire le bloc B9b sur le serveur de la démo : `builtAt` et `importedAt` portent le jour.
2. Dans le secret de la production, poser `\structure\StructureSetting::$demoWatch = TRUE`.
3. Le même jour, lancer la veille à la main, sous le compte qui joue les crons : `php framework/lime.php -e prod structure/cron/demo:watch`. Un bon matin, la commande n'affiche rien et n'écrit rien dans le salon de l'équipe.
4. Un message dans le salon nomme l'écart (`DemoWatchLib::check()`, `base/structure/lib/DemoWatch.l.php`). « La démo n'a pas répondu à la veille » dit que la route signée ne rend pas 200 : la clé de la veille n'est pas la même des deux côtés, ou le site est fermé. Les autres phrases renvoient à la section « Lire un refus ».

À 7 h 30 le lendemain, la veille joue seule. Tant que `$demoWatch` n'est pas posé, elle ne lit rien de la démo et ne signale qu'un réglage posé à moitié.

## Bascule sous www-data (2026-12-01)

Cette section ne concerne qu'un serveur installé avant le 2026-12-01, sous trois comptes : `www-data`, `otf-demo` pour le pool PHP et `otf-nuit` pour la nuit, le dépôt de la production et l'arbre. Un serveur neuf suit les temps A et B et ne joue rien d'ici. Les sauvegardes de la production, que ces comptes isolaient de la démo, vont sur hier depuis la nuit du 2026-11-28, et tout repasse sous `www-data` (décidé le 2026-12-01).

Les trois blocs ont été joués le 2026-12-01 sur le serveur du 2026-11-15, dans cet ordre, entre deux publications de la nuit. Chacun nomme la machine et le compte qu'il attend, et ne lance rien ailleurs. Ils portent `php8.6` : c'est la version de PHP de ce serveur ce jour-là.

Les chemins ne changent pas : `/var/www/otf-demo`, `/var/lib/otf-nuit`, `/var/lib/otf-demo`, `/srv/otf-depot`, `/run/php/otf-demo.sock` et les trois copies root de `/usr/local/sbin`. Les gardes de l'unité PHP-FPM (B2c) et celles de l'unité de la nuit (B6a) restent telles quelles.

Le premier bloc se joue sur le serveur de la démo, en root. Il garde dans `/root/otf-demo-avant-www-data` le pool, l'unité de la nuit, le bloc de sshd, le fichier de clés de `www-data`, le dossier `.ssh` de `otf-nuit` et la liste des fichiers de chaque compte. Il arrête le réveil de la nuit et PHP-FPM, passe le pool, l'unité et les fichiers sous `www-data`, ajoute la clé de publication au fichier de clés de `www-data`, puis relance et prouve. La démo et la sandbox sont coupées de l'étape 3 à l'étape 6.

```bash
if hostname -s | /usr/bin/grep -qx vps-9d50792c && id -un | /usr/bin/grep -qx root; then cd / && echo "1 controles avant ecriture" && test ! -e /root/otf-demo-avant-www-data && ! systemctl is-active --quiet otf-demo-nuit.service && /usr/bin/grep -qx 'user = otf-demo' /etc/php/8.6/fpm/pool.d/otf-demo.conf && /usr/bin/grep -qx 'group = otf-demo' /etc/php/8.6/fpm/pool.d/otf-demo.conf && /usr/bin/grep -qx 'User=otf-nuit' /etc/systemd/system/otf-demo-nuit.service && /usr/bin/grep -qx 'Group=otf-nuit' /etc/systemd/system/otf-demo-nuit.service && /usr/bin/grep -c '' /etc/otf-demo/authorized_keys | /usr/bin/grep -qx 1 && /usr/bin/grep -q '^restrict,.*command="/usr/local/sbin/otf-demo-depot" ssh-' /etc/otf-demo/authorized_keys && test -f /var/www/.ssh/authorized_keys && test ! -L /var/www/.ssh/authorized_keys && ! /usr/bin/grep -q otf-demo-depot /var/www/.ssh/authorized_keys && tail -c 1 /var/www/.ssh/authorized_keys | wc -l | /usr/bin/grep -qx 1 && test -d /var/lib/otf-nuit/.ssh && echo "2 copies d avant dans /root/otf-demo-avant-www-data" && mkdir -m 0700 /root/otf-demo-avant-www-data && cp -p /etc/php/8.6/fpm/pool.d/otf-demo.conf /root/otf-demo-avant-www-data/pool-otf-demo.conf && cp -p /etc/systemd/system/otf-demo-nuit.service /root/otf-demo-avant-www-data/otf-demo-nuit.service && cp -p /etc/ssh/sshd_config.d/otf-demo.conf /root/otf-demo-avant-www-data/sshd-otf-demo.conf && cp -p /var/www/.ssh/authorized_keys /root/otf-demo-avant-www-data/cles-www-data && echo "3 nuit et PHP-FPM arretes : la demo et la sandbox sont coupees jusqu a l etape 6" && systemctl stop otf-demo-nuit.path && systemctl stop php8.6-fpm && mv /var/lib/otf-nuit/.ssh /root/otf-demo-avant-www-data/ssh-otf-nuit && find /var/www/otf-demo /var/lib/otf-nuit /var/lib/otf-demo /srv/otf-depot /etc/otf-demo -xdev -user otf-demo -print0 > /root/otf-demo-avant-www-data/compte-otf-demo && find /var/www/otf-demo /var/lib/otf-nuit /var/lib/otf-demo /srv/otf-depot /etc/otf-demo -xdev -user otf-nuit -print0 > /root/otf-demo-avant-www-data/compte-otf-nuit && find /var/www/otf-demo /var/lib/otf-nuit /var/lib/otf-demo /srv/otf-depot /etc/otf-demo -xdev -group otf-demo -print0 > /root/otf-demo-avant-www-data/groupe-otf-demo && find /var/www/otf-demo /var/lib/otf-nuit /var/lib/otf-demo /srv/otf-depot /etc/otf-demo -xdev -group otf-nuit -print0 > /root/otf-demo-avant-www-data/groupe-otf-nuit && echo "4 pool, unite et dossiers sous www-data" && sed -i -e 's/^user = otf-demo$/user = www-data/' -e 's/^group = otf-demo$/group = www-data/' /etc/php/8.6/fpm/pool.d/otf-demo.conf && sed -i -e 's/^User=otf-nuit$/User=www-data/' -e 's/^Group=otf-nuit$/Group=www-data/' /etc/systemd/system/otf-demo-nuit.service && xargs -0 -r -a /root/otf-demo-avant-www-data/compte-otf-demo chown -h www-data && xargs -0 -r -a /root/otf-demo-avant-www-data/compte-otf-nuit chown -h www-data && xargs -0 -r -a /root/otf-demo-avant-www-data/groupe-otf-demo chgrp -h www-data && xargs -0 -r -a /root/otf-demo-avant-www-data/groupe-otf-nuit chgrp -h www-data && find /var/www/otf-demo /var/lib/otf-nuit /var/lib/otf-demo /srv/otf-depot /etc/otf-demo -xdev \( -user otf-demo -o -user otf-nuit -o -group otf-demo -o -group otf-nuit \) -print | wc -l | tee /dev/stderr | /usr/bin/grep -qx 0 && echo "5 cle du depot de nuit ajoutee a www-data" && cat /etc/otf-demo/authorized_keys >> /var/www/.ssh/authorized_keys && /usr/bin/grep -c otf-demo-depot /var/www/.ssh/authorized_keys | /usr/bin/grep -qx 1 && echo "6 PHP-FPM et reveil de la nuit relances" && php-fpm8.6 -t && systemd-analyze verify /etc/systemd/system/otf-demo-nuit.service && systemctl daemon-reload && systemctl start php8.6-fpm && systemctl start otf-demo-nuit.path && echo "7 preuves" && ps -o user= -C php-fpm8.6 | sort | uniq -c && ! ps -o user= -C php-fpm8.6 | /usr/bin/grep -q otf- && systemd-run --wait --pipe -q -p User=www-data -p Group=www-data -p ProtectSystem=strict -p ProtectHome=yes -p PrivateTmp=yes git -C /var/www/otf-demo ls-remote --heads origin main | cut -c 1-12 | tee /dev/stderr | /usr/bin/grep -q . && runuser -u www-data -- git -C /var/www/otf-demo rev-parse --short HEAD && curl -s -o /dev/null -w '%{http_code}\n' --resolve www.testerouvretaferme.org:443:127.0.0.1 https://www.testerouvretaferme.org/ | tee /dev/stderr | { ! /usr/bin/grep -q '^5'; } && systemctl is-active otf-demo-nuit.path && echo "VERDICT : la demo tourne sous www-data ; jouer maintenant le bloc de la production, avant la publication de la nuit" || echo "VERDICT : echec a l etape du dernier numero affiche ; etape 1 ou 2 : rien n est change, rapporter ; etape 3 ou plus : jouer le retour arriere, qui relance PHP-FPM"; else echo "MAUVAIS SERVEUR OU COMPTE : vps-9d50792c en root attendu, rien n est lance"; fi
```

**Sortie attendue** (joué le 2026-12-01, conforme)

Les étapes 1 à 7. À l'étape 4, `0` : aucun fichier n'est resté aux deux comptes. À l'étape 6, `configuration file … test is successful`. Deux avertissements `CPUAccounting=` de `systemd-analyze` sur l'unité `xfs_scrub` sont sortis, sans portée. À l'étape 7, `1 root` et `4 www-data` pour `php-fpm8.6`, puis la tête du dépôt du code sur 12 caractères, lue par git dans une unité aux gardes de la nuit, puis le commit court de l'arbre, `200` et `active`. Puis `VERDICT : la demo tourne sous www-data ; jouer maintenant le bloc de la production, avant la publication de la nuit`.

**En cas d'écart**

Le verdict d'échec dit quoi faire d'après le dernier numéro affiché. À l'étape 1 ou 2, rien n'est changé. À partir de l'étape 3, le retour arrière se joue, sur le serveur de la démo, en root. Il n'a pas été joué le 2026-12-01.

```bash
if hostname -s | /usr/bin/grep -qx vps-9d50792c && id -un | /usr/bin/grep -qx root; then cd / && test -f /root/otf-demo-avant-www-data/pool-otf-demo.conf && test -f /root/otf-demo-avant-www-data/otf-demo-nuit.service && test -f /root/otf-demo-avant-www-data/cles-www-data && getent passwd otf-demo otf-nuit | wc -l | /usr/bin/grep -qx 2 && systemctl stop otf-demo-nuit.path && systemctl stop php8.6-fpm && cp -p /root/otf-demo-avant-www-data/pool-otf-demo.conf /etc/php/8.6/fpm/pool.d/otf-demo.conf && cp -p /root/otf-demo-avant-www-data/otf-demo-nuit.service /etc/systemd/system/otf-demo-nuit.service && cp -p /root/otf-demo-avant-www-data/cles-www-data /var/www/.ssh/authorized_keys && { test ! -e /root/otf-demo-avant-www-data/compte-otf-demo || xargs -0 -r -a /root/otf-demo-avant-www-data/compte-otf-demo chown -h otf-demo; } && { test ! -e /root/otf-demo-avant-www-data/compte-otf-nuit || xargs -0 -r -a /root/otf-demo-avant-www-data/compte-otf-nuit chown -h otf-nuit; } && { test ! -e /root/otf-demo-avant-www-data/groupe-otf-demo || xargs -0 -r -a /root/otf-demo-avant-www-data/groupe-otf-demo chgrp -h otf-demo; } && { test ! -e /root/otf-demo-avant-www-data/groupe-otf-nuit || xargs -0 -r -a /root/otf-demo-avant-www-data/groupe-otf-nuit chgrp -h otf-nuit; } && { test ! -e /root/otf-demo-avant-www-data/ssh-otf-nuit || mv /root/otf-demo-avant-www-data/ssh-otf-nuit /var/lib/otf-nuit/.ssh; } && php-fpm8.6 -t && systemctl daemon-reload && systemctl start php8.6-fpm && systemctl start otf-demo-nuit.path && ps -o user= -C php-fpm8.6 | sort | uniq -c && mv /root/otf-demo-avant-www-data /root/otf-demo-retour-joue && echo "VERDICT : retour arriere fait, la demo est revenue sous otf-demo et otf-nuit ; si le bloc de la production a ete joue, y remettre otf-nuit" || echo "VERDICT : echec du retour arriere, rapporter la premiere erreur ; si PHP-FPM est arrete, systemctl start php8.6-fpm"; else echo "MAUVAIS SERVEUR OU COMPTE : vps-9d50792c en root attendu, rien n est lance"; fi
```

**Sortie attendue** (déduit)

Les processus de `php-fpm8.6` comptés par compte, dont ceux de `otf-demo`, puis `VERDICT : retour arriere fait, la demo est revenue sous otf-demo et otf-nuit ; si le bloc de la production a ete joue, y remettre otf-nuit`. Le retour arrière ne vaut que tant que les deux comptes existent : une fois le troisième bloc joué, il ne lance rien.

Le deuxième bloc se joue sur la production, sous `www-data`, avant la publication de la nuit. Dans le secret de la production, il écrit `www-data` à la place de `otf-nuit` dans `\structure\StructureSetting::$demoServer`, après en avoir gardé une copie, puis envoie au dépôt une commande hors liste.

```bash
if hostname -s | /usr/bin/grep -qx ns3267797 && id -un | /usr/bin/grep -qx www-data; then cd /var/www/otf && test ! -e /var/www/secret.c.php.avant-demo-www-data && /usr/bin/grep -c "'user' => 'otf-nuit'" main/secret.c.php | /usr/bin/grep -qx 1 && cp -p main/secret.c.php /var/www/secret.c.php.avant-demo-www-data && cp -p main/secret.c.php /var/www/secret.c.php.neuf && sed -i "s/'user' => 'otf-nuit'/'user' => 'www-data'/" /var/www/secret.c.php.neuf && php -l /var/www/secret.c.php.neuf && cat /var/www/secret.c.php.neuf > main/secret.c.php && rm /var/www/secret.c.php.neuf && php framework/lime.php -e prod -r '$server = \structure\DemoExportLib::getServer(); $process = proc_open(\structure\DemoExportLib::getSendCommand($server, "true"), [], $pipes); $code = proc_close($process); echo "compte ".$server["user"].", code ".$code."\n"; exit($code === 1 ? 0 : 1);' && echo "VERDICT : la production depose sous www-data (code 1 : la cle entre et le depot refuse une commande hors liste) ; copie d avant dans /var/www/secret.c.php.avant-demo-www-data" || echo "VERDICT : echec ; sans ligne compte, le secret n est pas touche (copie deja la, ou la ligne user otf-nuit n y est pas une seule fois) ; avec un code autre que 1, le secret est change et la connexion ne passe pas, rapporter le code"; else echo "MAUVAIS SERVEUR OU COMPTE : ns3267797 en www-data attendu, rien n est lance"; fi
```

**Sortie attendue** (joué le 2026-12-01, conforme)

`No syntax errors detected`, puis `compte www-data, code 1`, puis `VERDICT : la production depose sous www-data (code 1 : la cle entre et le depot refuse une commande hors liste) ; copie d avant dans /var/www/secret.c.php.avant-demo-www-data`.

Le troisième bloc se joue sur le serveur de la démo, en root, une fois le deuxième réussi. Il retire le bloc de sshd propre à `otf-nuit` et le fichier de clés de root, recharge sshd et supprime les deux comptes. Il ne retire rien tant qu'un chemin du serveur appartient à l'un d'eux.

```bash
if hostname -s | /usr/bin/grep -qx vps-9d50792c && id -un | /usr/bin/grep -qx root; then cd / && test -f /root/otf-demo-avant-www-data/sshd-otf-demo.conf && /usr/bin/grep -qx 'user = www-data' /etc/php/8.6/fpm/pool.d/otf-demo.conf && /usr/bin/grep -qx 'User=www-data' /etc/systemd/system/otf-demo-nuit.service && /usr/bin/grep -c otf-demo-depot /var/www/.ssh/authorized_keys | /usr/bin/grep -qx 1 && ! pgrep -u otf-demo > /dev/null && ! pgrep -u otf-nuit > /dev/null && find / -xdev \( -user otf-demo -o -user otf-nuit -o -group otf-demo -o -group otf-nuit \) -not -path '/proc/*' -not -path '/root/otf-demo-avant-www-data/*' -print | tee /dev/stderr | wc -l | /usr/bin/grep -qx 0 && rm /etc/ssh/sshd_config.d/otf-demo.conf /etc/otf-demo/authorized_keys && sshd -t && systemctl reload ssh && userdel otf-demo && userdel otf-nuit && getent passwd otf-demo otf-nuit | wc -l | /usr/bin/grep -qx 0 && getent group otf-demo otf-nuit | wc -l | tee /dev/stderr | /usr/bin/grep -qx 0 && ls /etc/ssh/sshd_config.d /etc/otf-demo && echo "VERDICT : comptes otf-demo et otf-nuit supprimes, sshd recharge sans leur bloc ; les copies d avant restent dans /root/otf-demo-avant-www-data" || echo "VERDICT : echec ; des chemins affiches : ils sont encore a un des deux comptes, rien n est retire ; une erreur de sshd -t : cp -p /root/otf-demo-avant-www-data/sshd-otf-demo.conf /etc/ssh/sshd_config.d/otf-demo.conf"; else echo "MAUVAIS SERVEUR OU COMPTE : vps-9d50792c en root attendu, rien n est lance"; fi
```

**Sortie attendue** (joué le 2026-12-01, conforme)

`0` chemin resté aux deux comptes, `0` groupe, puis `/etc/otf-demo` avec `bascule.cnf`, `demo.cnf` et `import.cnf`, et `/etc/ssh/sshd_config.d` sans `otf-demo.conf`. Puis `VERDICT : comptes otf-demo et otf-nuit supprimes, sshd recharge sans leur bloc ; les copies d avant restent dans /root/otf-demo-avant-www-data`.

### Ce que la bascule abandonne

Le compte qui sert la démo à des visiteurs anonymes est désormais celui qui possède son code, joue la nuit et reçoit le dépôt de la production. Ces séparations ne tiennent plus par les comptes :

- PHP lit les identifiants MySQL de l'import et de la bascule (`/etc/otf-demo/import.cnf`, `bascule.cnf`), que seul `otf-nuit` lisait ;
- PHP lit la clé de déploiement du dépôt du code, dans `/var/www/.ssh` ;
- aucun droit de fichier ne sépare plus le compte qui sert la démo de celui qui possède son code, le fichier de nuit, les images et `/srv/otf-depot`, où un témoin posé lance un import. Les gardes de l'unité PHP-FPM (B2c) montent le système de fichiers en lecture seule hors de `ReadWritePaths=`. Un défaut de PHP qui en sort réécrit ce que PHP exécute, et le vhost que nginx lit en root (B3) ;
- ces gardes ne tenaient pas seules : le 2026-12-02, PHP écrivait dans son code par le `/proc/<pid>/root` d'un autre processus de `www-data`. `PrivatePIDs=yes` (B2c) l'a fermé, avec les signaux et la lecture de l'environnement des autres processus du compte. Ce qui ne tourne pas dans l'unité PHP-FPM sous `www-data` reste exposé à un shell sous ce compte ;
- les clés de la connexion, qui n'ouvraient que le compte de nginx, ouvrent désormais le code, la nuit et, par le vhost, root ;
- le pool de la sandbox, qui tourne sous `www-data` dans la même unité PHP-FPM, lit désormais les identifiants de la nuit et la clé de déploiement de la démo ;
- un pare-feu par compte ne distingue plus PHP de la nuit (A4).

La clé de publication de la production, elle, n'est plus dans un fichier de root : sa ligne vit dans le fichier de clés de `www-data`, que ce compte peut réécrire.

### Ce qui reste à retirer

- Sur le serveur de la démo, `/root/otf-demo-avant-www-data`, après une nuit réussie sous `www-data` (bloc B9b). Le dossier porte dans `ssh-otf-nuit` l'ancienne clé de déploiement, et le retour arrière ne se joue plus sans lui. Il se retire en root par `rm -rf /root/otf-demo-avant-www-data`.
- Chez l'hébergeur du dépôt du code, la clé de déploiement de l'ancien compte `otf-nuit`.
- Sur la production, la copie du secret d'avant, `/var/www/secret.c.php.avant-demo-www-data`, que le deuxième bloc a laissée.
- Sur le serveur de la démo, `/root/pool-otf-demo.avant-home`, le pool d'avant la ligne `env[HOME]`, une fois les PDF rendus pendant une semaine.

### Les PDF après la bascule

Le 2026-12-02, le rendu des étiquettes en PDF répondait 500 sur la démo. Le pool ne passait aucune variable d'environnement, donc Chrome prenait pour dossier personnel celui de `www-data`, `/var/www`, en lecture seule dans l'unité, et s'arrêtait sans rendre de PDF (essai sous les gardes du pool par `systemd-run`). Avec `HOME=/var/lib/otf-demo` il en rendait un. La ligne `env[HOME] = /var/lib/otf-demo` a été ajoutée au pool (B2b), avec une copie d'avant dans `/root/pool-otf-demo.avant-home`, et le même rendu a répondu 200 avec un PDF de 26 927 octets, constaté dans un navigateur.

Le même jour, la preuve jouée dans l'unité a montré que PHP écrivait dans son code par le `/proc/<pid>/root` d'un autre processus de `www-data`. `PrivatePIDs=yes` a été posé sur la démo dans un drop-in à part, `/etc/systemd/system/php8.6-fpm.service.d/otf-demo-pid.conf`, et B2c le porte désormais pour une installation neuve. Rejouée, la preuve a échoué comme attendu, la démo a répondu 200 et les étiquettes en PDF ont de nouveau été rendues.

## Ce que la nuit fait

Chaque nuit, la production retire le témoin du dépôt, envoie les deux dumps et l'archive des images, chacun sous un nom temporaire puis renommé, et pose le témoin en dernier (`DemoExportLib::getRemoteCommands()`). L'enveloppe `depot.sh` n'accepte que ces neuf commandes, comparées caractère pour caractère et jamais évaluées, écrit chaque fichier sous un plafond et tient un verrou que la nuit tient aussi du début à la fin.

Le témoin posé réveille `nuit.sh`. Les étapes portent les noms de `DemoWatchLib::STEPS` :

| Étape | Ce qu'elle fait |
|---|---|
| `manifest` | lit le témoin : version, date de fabrication, commit de 40 caractères hexadécimaux, noms des fichiers et des bases. Un témoin absent, ou déjà importé, fait sortir la nuit sans rien écrire |
| `fingerprint` | compare la taille et l'empreinte SHA-256 de chaque fichier au témoin, borne la taille décompressée de chaque dump, et refuse un dump dont une ligne commence par une commande du client mysql |
| `commit` | récupère le dépôt du code et vérifie que le commit publié est un ancêtre de `origin/main` |
| `import` | vide chaque base de transit `demotoday_`, y charge son dump sous `otf_import` avec `--binary-mode --system-command=OFF --local-infile=0`, et compare le nombre de tables au témoin |
| `images` | contrôle la liste de l'archive avant de l'extraire (nombre de membres, noms conformes aux types publiés, fichiers ordinaires seulement, taille totale), puis l'extrait dans celui des dossiers `a` et `b` qui n'est pas servi |
| `switch` | vide les bases `demoyesterday_`, joue un seul `RENAME TABLE` qui envoie chaque table servie vers la veille et chaque table de transit à sa place, détache HEAD sur le commit publié, échange le lien `actuel` des images et vide les clés Redis `demo:*` |

Jusqu'à l'étape `switch`, rien de ce que sert la démo n'a changé : une nuit ratée avant elle laisse la veille servie entière. La nuit se termine en écrivant le fichier de nuit, avec la date de fabrication, le commit, l'heure de l'import et le nombre de sorties que le pare-feu a refusées depuis la nuit précédente, `0` sur une machine sans pare-feu.

### Lire un refus

La première étape qui échoue arrête la nuit. Le fichier de nuit garde alors la dernière nuit réussie et porte le nom de l'étape dans `failure` :

```bash
cat /var/lib/otf-nuit/night.json
```

La raison s'écrit sur la sortie d'erreur du service, sous la forme « nuit de la démo, arrêt à l'étape », suivie du nom de l'étape et de ce qui a été refusé :

```bash
journalctl -u otf-demo-nuit.service -n 50 --no-pager
```

| `failure` | Ce qu'il faut regarder |
|---|---|
| `manifest` | le témoin est illisible ou d'une autre version, ou le fichier `/run/otf-demo-pare-feu/refus` existe sans porter de compteur. Une machine sans pare-feu n'a pas ce fichier et n'échoue pas ici |
| `fingerprint` | un fichier manque, a changé depuis le témoin, dépasse le plafond ou porte une commande du client. Rien n'a été importé |
| `commit` | le dépôt du code n'a pas répondu (avec le pare-feu, l'ensemble `github` ne porte plus la bonne adresse, ou le port 53 est refusé à la nuit, ce que les règles de A4 feraient sous un seul compte, déduit), ou le commit publié n'est pas sur `origin/main` |
| `import` | un dump n'a pas été chargé en entier, ou le nombre de tables diffère du témoin |
| `images` | l'archive porte un membre hors des types publiés, un lien, trop de membres ou trop d'octets |
| `switch` | l'arrêt a eu lieu pendant la bascule : les bases de la nuit peuvent se trouver sous le code de la veille. C'est le seul cas où la démo n'est plus dans un état entier |

Une nuit qui ne part pas du tout n'écrit pas de `failure` : le fichier de nuit garde la nuit précédente, et le journal du service porte l'échec de son pas root (`ExecStartPre`) et le message qui le nomme. C'est le cas d'un pare-feu tombé, le fichier `/etc/otf-demo/pare-feu.nft` présent sans la table `inet otf_demo` : `nft list table inet otf_demo` le confirme, et `nft -f /etc/nftables.conf` recharge les règles.

À 7 h 30, la production lit ce fichier par la route signée et le compare à ce qu'elle a publié. Elle écrit à l'équipe si la démo n'a pas importé la dernière publication, si elle ne tourne pas sur le commit publié, si une étape a échoué ou si le pare-feu a refusé des sorties. Sur une machine sans pare-feu, cette dernière alerte ne part jamais. Avec lui, le détail des sorties refusées se lit au journal du noyau :

```bash
journalctl -k --no-pager -g 'otf-demo-out ' -n 20
```

## Vérifier que la démo tourne

Ces contrôles sont déduits de ce que l'installation pose. Ceux qui touchent au temps B n'ont pas été joués. Ils nomment `php8.5` : remplacer `8.5` par la version de PHP du serveur, 8.6 sur celui du 2026-11-15 au 2026-12-01.

Sur le serveur de la démo, en root, les services et le réveil :

```bash
systemctl is-active nginx php8.5-fpm mysql redis-server otf-demo-nuit.path; nginx -t; grep -n -E "^\s*(include|server|listen)" /etc/nginx/sites-enabled/default; ls /etc/nginx/sites-enabled
```

Chaque ligne doit rendre `active`, `nginx -t` rend `test is successful`, `default` porte la ligne qui inclut `/var/www/otf-demo/main/main/conf/rewrite/demo.cfg` et plus aucun `server` ni `listen`, et `sites-enabled` ne contient que `default`.

Sur le serveur de la démo, en root, la dernière nuit :

```bash
cat /var/lib/otf-nuit/night.json
```

`importedAt` porte la date de la dernière nuit, `failure` vaut `null` et `blocked` vaut `0`. Sans pare-feu sur la machine, `blocked` vaut toujours `0` et ne prouve rien.

Sur le serveur de la démo, en root, les images et le code :

```bash
readlink /var/lib/otf-nuit/images/actuel; cd / && runuser -u www-data -- git -C /var/www/otf-demo rev-parse HEAD
```

Le lien désigne `a` ou `b`, et le commit est celui du champ `commit` du fichier de nuit.

Sur le serveur de la démo, en root, le pare-feu et les sorties fermées, seulement s'il est chargé sur la machine :

```bash
nft list counter inet otf_demo refus; runuser -u www-data -- getent hosts example.org
```

Le compteur s'affiche et `getent` ne rend rien. Sans pare-feu, `nft` répond `No such file or directory` et `getent` rend une adresse, ce qui est attendu.

Sur le serveur de la démo, en root, le `/tmp` privé du pool (règle d'âge du bloc B2d), à partir du surlendemain d'un rendu de PDF :

```bash
find /tmp/systemd-private-*-php8.5-fpm.service-*/tmp -mindepth 1 -atime +1 -mtime +1 -ctime +1 | wc -l; systemctl is-active systemd-tmpfiles-clean.timer; systemctl show systemd-tmpfiles-clean.timer -p LastTriggerUSec
```

`0`, puis `active`, puis un dernier passage du nettoyage qui date de moins d'un jour. Le nettoyage passe une fois par jour et retire ce qui n'a été ni lu ni modifié depuis un jour : un fichier vit donc deux jours au plus, et le bloc compte ceux qui en ont davantage. Un nombre au-dessus de `0` dit que la règle ne s'applique pas : relire sa ligne par `systemd-tmpfiles --cat-config | grep -n "systemd-private-.*php8.5-fpm"` et rapporter les deux sorties, sans rien retirer à la main.

Depuis un poste extérieur :

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://www.<domaine de la démo>/; curl -sI https://www.<domaine de la démo>/ | grep -i x-robots-tag; curl -s -o /dev/null -w '%{http_code}\n' https://www.<domaine de la démo>/api/x
```

`200`, l'en-tête `x-robots-tag: noindex, nofollow`, puis `404`.

## Désinstaller

Cette procédure est déduite, dans l'ordre inverse, de ce que l'installation pose. Elle n'a jamais été jouée. Elle détruit les six bases et les images de la démo. Elle nomme `php8.5` et `/etc/php/8.5` : remplacer `8.5` par la version de PHP du serveur, 8.6 sur celui du 2026-11-15 au 2026-12-01.

1. Sur la production, retirer `$demoWatch` puis `$demoServer` du secret, pour que la publication et la veille s'arrêtent avant que le serveur ne disparaisse.
2. Arrêter le réveil (`systemctl disable --now otf-demo-nuit.path`), puis retirer les deux unités et les copies de `/usr/local/sbin`.
3. Retirer du fichier de clés de `www-data` la ligne de la clé de publication (`sed -i '/otf-demo-depot/d' /var/www/.ssh/authorized_keys`), puis vérifier depuis un poste qu'une connexion neuve passe. sshd n'a rien à recharger.
4. Retirer de `/etc/nginx/sites-available/default` la ligne qui inclut `demo.cfg`, et le lien `/var/www/html/.well-known` s'il est encore là, vérifier par `nginx -t`, recharger nginx. Le bloc `server` d'origine du paquet ne revient pas seul : nginx ne sert alors plus aucun site, sauf à remettre la copie `/root/nginx-default-avant-demo` gardée par le bloc B3b.
5. Retirer le pool (`/etc/php/8.5/fpm/pool.d/otf-demo.conf`), rendre son nom au pool du paquet (`www.conf.retire` redevient `www.conf`), retirer le drop-in (`/etc/systemd/system/php8.5-fpm.service.d/otf-demo.conf`) et la règle `/etc/tmpfiles.d/otf-demo.conf`, puis lancer `systemctl daemon-reload` et redémarrer php-fpm.
6. Révoquer chez l'hébergeur du dépôt la clé de déploiement tirée en B1c, et retirer la paire de `/var/www/.ssh`. Une clé de `www-data` qui servait avant la démo reste.

Puis, sur le serveur de la démo, en root, le certificat :

```bash
certbot delete --cert-name <domaine de la démo> && rm -f /etc/letsencrypt/renewal-hooks/deploy/nginx && rm -rf /var/www/letsencrypt
```

Les bases et les comptes MySQL :

```bash
mysql -e "DROP DATABASE IF EXISTS demo_ouvretaferme; DROP DATABASE IF EXISTS demo_structure_1; DROP DATABASE IF EXISTS demotoday_ouvretaferme; DROP DATABASE IF EXISTS demotoday_structure_1; DROP DATABASE IF EXISTS demoyesterday_ouvretaferme; DROP DATABASE IF EXISTS demoyesterday_structure_1; DROP USER IF EXISTS 'otf_import'@'localhost', 'otf_bascule'@'localhost', 'otf_demo'@'localhost'" && mysql -N -e "SHOW DATABASES LIKE 'demo%'"
```

Le second `mysql` ne doit plus rien rendre.

Le cache de la démo :

```bash
redis-cli --scan --pattern 'demo:*' | xargs -r -d '\n' redis-cli del
```

Le pare-feu, seulement si le bloc A4 a été joué. Le bloc A4d a remplacé `/etc/nftables.conf` : ce fichier est à réécrire selon ce que le serveur doit filtrer ensuite, avant le prochain redémarrage.

```bash
nft delete table inet otf_demo && systemctl disable nftables
```

Les trois noms en local :

```bash
sed -i '/<domaine de la démo>/d' /etc/hosts
```

Enfin les fichiers. Aucun compte n'est à supprimer :

```bash
rm -rf /var/www/otf-demo /srv/otf-depot /etc/otf-demo /run/otf-demo-pare-feu /var/lib/otf-nuit /var/lib/otf-demo
```

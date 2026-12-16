# structure

Complète le `CLAUDE.md` racine pour ce package. Claude Code ne le charge que lorsqu'une session lit
un fichier d'ici : il ne coûte rien aux sessions qui travaillent ailleurs.

## Le décor des tests

Des structures et des comptes existent en dev comme en production pour que les tests aient de quoi
lire. Ils sont déclarés dans `lib/Fixture.l.php` (`FixtureLib::DECOR` et `USERS`), posés par le
script `structure/fixture`, et invisibles du produit parce que leurs identifiants sont
dans `StructureSetting::FIXTURE_STRUCTURES` : ils sortent des fermes installées, des chiffres et des
comptes de l'admin.

Le décor, c'est **toute ligne qui pointe un identifiant de `FIXTURE_STRUCTURES`, plus les comptes
des courriels de `FixtureLib::USERS`**. Un test peut le lire et y écrire dans sa transaction ; il
ne le modifie pas pour de bon. Ce qui manque au décor se déclare dans `DECOR` et se monte par le
script, jamais par une écriture à la main, qui n'existerait que sur la base où on l'a faite.

Un test cite une structure du décor par sa constante, `FixtureLib::F1`, jamais par son identifiant.
`test/StructureSweepSentinel.t.php` refuse une constante `STRUCTURE_*` écrite en littéral, mais ne
voit pas un identifiant écrit dans le corps d'un test (`get(22)`).

Le script est un outil permanent : il se rejoue à chaque changement de `DECOR`, n'écrit que ce qui
manque, et nomme ce qu'il ne sait pas redresser (un type changé, une comptabilité en trop). Son
fichier de `migration/` le joue par une étape `configure` qui porte `- Outil permanent : oui`, sans
laquelle `/enprod` le retirerait.

**Tout changement de `DECOR`, `USERS`, `ORDER` ou `INPUT` part avec un fichier `migration/<date>-decor-<objet>.md`
neuf**, qui porte la ligne `Empreinte du décor : <sha1>` : c'est ce fichier que la production joue, et
elle ne rejoue pas ceux qu'elle a déjà joués. `test/FixtureSentinel.t.php` compare la déclaration à
l'empreinte du dernier fichier, et son message donne celle à recopier.

Une structure insérée sans `StructureLib::create()` (`lib/Structure.l.php:1167`) n'a aucune des lignes
filles qu'il pose (`:1239-1244`), et a donc un état inconnu de la production. Avant d'écrire une
garde pour un état qu'un `COUNT(*)` trouve une ou deux fois, refaire le compte hors de
`FIXTURE_STRUCTURES` et des structures de recette : à zéro, c'est la donnée qui se répare.

## Ajouter une structure au décor

Les étapes 2 à 4 sont contrôlées par `test/FixtureSentinel.t.php`, qui nomme l'écart, les deux
dernières par le script et les tests :

1. Libérer l'identifiant en production. Tout identifiant sous l'auto-incrément a porté ou porte une
   structure réelle : on n'en invente pas, on en libère par un script dédié qui efface des structures
   closes, sur le précédent du commit `c05c32c44` (liste figée, gardes avant écriture, sauvegarde
   hors du dépôt), jamais par du SQL écrit à la main. Le fichier du
   décor qui s'en sert se joue au plus tôt 24 h après l'effacement, le temps que les caches d'une
   structure lue par identifiant expirent. `test/Fixture.t.php` éprouve la garde sur l'identifiant
   qui suit le plus grand du décor, et n'a pas à être touché.
2. L'ajouter à `StructureSetting::FIXTURE_STRUCTURES`.
3. Poser dans `FixtureLib` une constante nommée comme son `code` (`const F4 = …`), et le déclarer
   par elle dans `DECOR` (`self::F4 => […]`) et dans `ORDER`, avec des courriels en `@example.org`.
4. Écrire un **nouveau** fichier `migration/<date>-decor-<objet>.md` sur le modèle de
   `2026-09-28-tech-decor-des-tests.md`, dont la ligne `Structures du décor :` cite l'identifiant,
   et la ligne `Empreinte du décor :` l'empreinte que donne le message de la sentinelle.
   Un fichier poussé ne se réécrit pas.
5. Jouer `php framework/lime.php -e dev structure/fixture write=1`,
   qui doit finir par `DEJA JOUEE`. La base `dev_structure_<id>` qu'il crée est à ajouter, par
   celui qui tient le rechargement de la dev, à la liste des bases qu'il remplace : tenue hors du dépôt,
   elle se dit aussi dans le fichier de `migration/`.
6. Lancer `Fixture`, `FixtureStructure` et les sentinelles, qui doivent être vertes.

## Producteur ou groupe

- **Une adresse bâtie sur `urlStructure()` (`/ferme/<id>`) n'existe que pour un producteur** :
  `main/route.c.php` route bien moins de chemins sous `/groupe/{id}`, et la 404 n'apparait
  qu'à la redirection, sous le message de succès. Un écran partagé branche sur `isCommunity()`, comme
  `StructureUi::urlMembers()` (`ui/Structure.u.php:501`), et relit la structure d'un `Member` avec
  `['id', 'type']` (`page/member.p.php:386`), sa sélection ne chargeant que l'id.
- **`Affiliation.structureCommunity` désigne `structure.id`** (`structure.yml:5`) : une jointure vers
  `Community` se fait sur `Community.structure`, et sur `Community.id` apparie des lignes au hasard
  des identifiants, sans erreur.
- **`Role` sert les producteurs comme les groupes** (`structure.yml:306`), et une colonne de droit
  n'agit que sur la structure où elle est lue. Avant d'en ajouter une, nommer la méthode qui la lira
  et sur quel objet : `canObserveProduction()` (`module/Structure.e.php:926`) lit `productionObserve`
  sur le producteur observé, puis sur le groupe par `sharesWithMemberCommunity()`. Sa migration
  appelle `RoleLib::deleteCache()` (`lib/Role.l.php:621`) pour chaque structure, `deferred()`
  gardant les rôles 24 h.
- **Un membre dont le rôle appartient à une autre structure rend un `Role` vide, sans erreur**
  (`module/Member.e.php:152`, puis `Module::ask()`, `framework/core/Module.php:6076`), et le menu lève
  des `Undefined array key` sur toutes les pages. `build()` refuse ce rôle (étape `known`,
  `module/Member.e.php:356`), mais ni `MemberLib::create()` ni le schéma : une écriture qui ne passe
  pas par `build()` se contrôle par `structureMember` joint à `structureRole` sur
  `r.structure <> m.structure`, dont la symétrique (`=`) doit rendre tout le reste.

## Droits

**`Structure::canWrite()` dit « est membre », pas « peut écrire »** (`module/Structure.e.php:1625`).
L'écriture se garde par un droit de rôle, `canManage()` ou `canPlanning()` (`:181, 1228`), comme
`series\Cultivation::canWrite()`. Les `canRead()` qui l'appellent pour dire « est membre » (`Invite`,
`Member`, `System`) le font exprès. Un `can*` de `Structure` est appelé sur des sélections
partielles : il lit le type de producteur par `producerType()` (`:1633`), jamais sur l'élément.

## Survey

**`Survey` porte l'enquête du moment, pas un moteur de questionnaire**. Une nouvelle enquête réécrit ses colonnes, et leurs règles dans
`internal/data/Anonymize.s.php`, puis efface les réponses de la précédente, sans reprise ni
cohabitation ; une restitution fige ses chiffres en dur (`main/presentation/ui/Restitution.u.php:4`).

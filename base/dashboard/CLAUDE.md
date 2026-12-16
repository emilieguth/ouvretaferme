# dashboard

Complète le `CLAUDE.md` racine pour ce package. Claude Code ne le charge que lorsqu'une session lit
un fichier d'ici : il ne coûte rien aux sessions qui travaillent ailleurs.

## Le moteur ne connaît aucun bloc

Ce package tient l'écran d'accueil : la tête, les trois colonnes, le cadre d'un bloc
et les deux routes. Il ne sait pas ce qu'un bloc montre, et **aucun fichier d'ici ne nomme un bloc**.
Ce qui est propre à un bloc vit dans le package qui l'apporte, sous deux classes au nom fixe :

- `\<package>\DashboardLib` : les blocs que le package apporte et ce que chacun suppose
  (`getBlocks()`), les pièces qu'il apporte au poste du haut (`getContributions()`), la donnée d'une
  pièce (`load()`), et l'écran vers lequel mène son geste de pied (`getUrl()`).
- `\<package>\DashboardUi` : le titre d'une pièce (`getTitle()`), les mots de son geste de pied
  (`getUrlLabel()`) et **l'intérieur** de sa carte ou de sa cellule (`render()`). L'adresse est au Lib
  et les mots à l'UI parce qu'un `.l.php` n'a pas le droit d'appeler `s()`.

**Les quatre méthodes du Lib sont obligatoires, et les trois de l'UI**, et le moteur ne les garde par
aucun `method_exists()` : un package qui n'apporte aucune contribution rend un tableau vide, et la
sentinelle garde le seul moyen de dire si une paire est complète.

Le package se résout depuis le segment qui précède le premier tiret du nom du bloc, comme
`Fail::format()` résout les `AlertUi` depuis le nom d'un fail. Il n'y a donc ni registre ni
liste à tenir à jour : ajouter un bloc, c'est ajouter une entrée à `getBlocks()` du package qui
l'apporte, et une branche dans chacun des `match` de sa paire. Une contribution s'écrit, se nomme et se
résout exactement pareil : c'est l'endroit où elle se range qui change, un emplacement du poste au lieu
d'une section.

Trois conséquences pour qui touche à ce package :

- **Un `match` par bloc dans un fichier d'ici est un défaut**, même s'il marche. Il rouvre la table que
  le cadre a retirée et redevient un endroit qu'un auteur de bloc devrait connaître.
- **`render()` rend l'intérieur d'un bloc, le socle rend son cadre** : la tuile, son intitulé, la
  teinte de l'univers, le lien de pied vers l'écran de la liste, l'emplacement d'un bloc en décalé. C'est
  ce qui permet de déplacer un bloc sans le réécrire : un package qui dessinerait sa propre tuile la
  rendrait indéplaçable.
- **L'accueil range en trois colonnes de tuiles, et la tuile porte son univers** :
  « À faire », pleines et à plat (`util-flat`), « À suivre », au filet, selon le `column` de la
  déclaration (`DashboardSetting::COLUMNS`) ou celui du membre, puis « Bilan », rangée comme les deux
  autres depuis que le bilan de l'année est un bloc de chaque package (L161, décidé le 2026-11-06).
  Le socle pose `util-domain-<section>` sur la tuile (`getBlock()`), et le package n'ajoute ni
  pastille ni liseré.
  La `section` range toujours : l'écran répartit sans retrier ce que `load()` rend. Le réglage aussi :
  les bandes ne restent qu'à l'AMAP, dans `getUnivers()`.

Le contrat est contrôlé par `test/DashboardBlockSentinel.t.php`, qui dérive l'inventaire réel des
packages et nomme chaque écart.

**Ajouter un univers, c'est en toucher deux listes et pas une.** `canSection()` décide ce qui s'ouvre,
`DashboardSetting::SECTIONS` en tient l'ordre par défaut, et `DashboardUi` en porte les mots, la pastille, la
teinte et le titre de bande dans quatre `match` sans `default`, comparés par la sentinelle.

## Ajouter un bloc

Trois gestes, dont aucun n'ouvre ce package : deux fichiers dans le package qui apporte le bloc, et une
entrée dans l'inventaire de la sentinelle.

1. **Nommer le bloc** `<package>-<quoi>`, en minuscules et tirets. Le premier segment est le nom exact
   du package : c'est lui qui résout la paire.
2. **Le déclarer dans `getBlocks()`** : `section` (obligatoire, une section de
   `DashboardSetting::SECTIONS`), puis ce qui s'écarte des défauts : `column` (`TODO` s'il attend un
   geste, `FOLLOW` par défaut), `shape` (`WIDE` sur tout le rang, `NOTE`, `OPEN` sous son titre,
   après les trois colonnes, sur toute la largeur, `TILE` par défaut),
   `feature` (colonne de `structureFeature`, `NULL`), `right` (des `can*` de `structure\Structure`,
   `canRead` par défaut), `accept` (des `accept*` ou `fn(Structure): bool`, `[]`), `default` (`TRUE`, `FALSE` ou `fn(Structure): bool`), `cost` (`light` ou
   `heavy`, seul admis en `deferred`), `deferred` (après la page, `FALSE`), `cache` (secondes), `max` (plafond d'items), `position` (rang dans la section quand le
   membre n'a rien rangé), `choose` (voir plus bas), `views` (menu sur le titre, la vue gardée), `until` (paraît tant que l'accueil montre
   moins de `until` autres blocs remplis, sans réglage, `NULL`). Un bloc n'écrit **aucun `if` de droit**
   pour décider qui le voit : sa déclaration le dit, elle seule. Ce que la déclaration ne
   sait pas dire, c'est le droit d'un **geste** du bloc, souvent plus étroit que celui qui
   le montre. Il se lit dans le rendu, **une fois par méthode publique** et pas ligne à ligne, en `can*` quand aucun
   état ne s'y ajoute : sans `accept*` à consulter, un `assert*` n'en serait qu'un synonyme.
3. **Écrire `load()`**, qui rend **un tableau de scalaires et de tableaux, jamais un `Element` ni une
   `Collection`**, et **`NULL` quand il n'y a rien à dire**. Le résultat part au cache, qui le
   sérialise, et « jamais de tuile à zéro » est une règle de l'écran : `NULL` fait disparaître le bloc
   au lieu de l'afficher vide. Le plafond `max` s'applique **en SQL**, par `LIMIT`, jamais en PHP,
   et ne se lève que pour une liste déroulée (`DashboardSetting::ALL`, plus bas).
   **Changer la forme de ce que rend un `load()` caché monte `DashboardLib::CACHE_VERSION`**, sinon
   l'ancienne entrée lève dans l'UI jusqu'à son expiration.
4. **Écrire `getUrl()`**, l'écran qui porte la liste que le bloc compte.
5. **Écrire `getTitle()`, `getUrlLabel()` et `render()`** dans son `DashboardUi`, et rien d'autre :
   pas de carte, pas de titre en double, pas de bouton écrit à la main. Le bloc donne les mots du
   lien de pied, le socle pose le lien, la flèche et la teinte. Le chiffre en grand passe par
   `DashboardUi::getValue()`, une liste repliée par `getFold()`.
6. **Déclarer le bloc dans `DashboardBlockSentinelTest::BLOCKS`**, avec sa raison.
7. **Lancer** `dev/test package=dashboard`, puis toutes les sentinelles (`package='*' file='*Sentinel*'`).

### Un bloc dont le membre règle le contenu

`choose: TRUE` fait poser par le socle « Choisir », premier lien du pied (`DashboardUi::urlChoice()`).
Le package écrit alors `getChoice()` dans son Lib, ce qui se règle ou `NULL`, et dans son UI, le corps
du panneau ; la sentinelle refuse l'un sans l'autre. Le réglage s'écrit par une route du package, que
le socle ne sait pas interpréter, validée par `build()` et qui ne renvoie que le bloc
(`production/series/page/dashboard.p.php`).

### Les erreurs à ne pas faire

- **Un bloc `light` qui lit une base de structure.** `/` ne connecte aucune base
  `structure_<id>` : un bloc d'un package de `StructureSetting::getPackages()` est
  `heavy`. La sentinelle le refuse.
- **Un `ReloadAction` dans l'action d'un bloc.** Il rechargerait tout l'écran pour une ligne. Une action
  ne renvoie que le nœud qu'elle change. La sentinelle le refuse.
- **Une requête qui joint la base commune et une base de structure**, interdit général du dépôt, que
  `structure/test/CrossDatabaseJoinSentinel.t.php` tient.
- **Appeler un `Lib` depuis `render()`**, ou `s()` depuis `load()`. `LayerSentinel` le refuse.

### Ce qu'un bloc en décalé qui n'a rien à dire devient

Le socle écrit l'emplacement d'un bloc `deferred` **avant** de savoir s'il a quelque chose à dire :
c'est l'intérêt du différé. La route `/ferme/{id}/accueil/bloc/{name}` a donc trois réponses :

- un nom qu'aucun package ne déclare (`DashboardLib::hasBlock()`) rend **404**, qui ne dit rien d'une
  structure ;
- un bloc que cette structure ne voit pas, ou dont le `load()` rend `NULL`, fait **retirer le nœud**
  par la vue, un 404 tombant dans `Ajax.Query.ko()` qui le laisserait ;
- sinon, le cadre rempli remplace l'emplacement, à sa place dans sa colonne.

### Ce sur quoi un bloc se centre

La route d'un bloc accepte un second paramètre, `?focus=<chaîne>`, que le socle **transporte sans
l'interpréter** : il le passe au `load()` du package en troisième argument, et rien d'autre. Le premier
lecteur est la carte des prochaines livraisons, dont un rang des autres jours rejoue le bloc sur ce
jour.

Trois choses en découlent pour qui l'emploie :

- **Le socle ne sait pas ce que la chaîne désigne**, donc il ne vérifie rien. Le `load()` du package
  la compare à ce qu'il offre et retombe sur son défaut : une valeur inventée n'ouvre rien que le bloc
  n'ouvre déjà. Vérifier dans le socle serait un `match` par bloc.
- **Le paramètre est optionnel** : un package qui ne se centre sur rien le déclare sans le lire.
- **La clé de cache le porte** (`getCacheKey()`), sinon deux jours regardés se renverraient la réponse de
  l'autre.

Pas de sentinelle : comparer la chaîne à ce qu'on offre est un sens, pas une forme. Modèle :
`commercialisation/selling/lib/Dashboard.l.php`, `getFocusDay()`.

Un centrage est commun à tous les blocs, `DashboardSetting::ALL` : la ligne « N autres … » d'une
liste coupée (`DashboardUi::getOthers()`) redemande le bloc avec lui, et le `load()` qui le reconnaît
rend sa liste entière, **seul cas où le plafond `max` se lève**. Lue au clic, jamais par le cache
(`loadData()`) : aucun geste n'a de seconde clé à oublier. Modèle : `getRequests()` dans `amap`.
Un bloc sans cette vue, ou dont le centrage est déjà pris, écrit son reste en ligne de texte avec son
total, sans couleur ni curseur de lien (L152, `selling\DashboardUi::getDeliverySales()`).

Ce qui ne passe **pas** par ce paramètre : un geste qui écrit. Une route de bloc est un `read()`, et le
bloc qui porte des gestes garde ses propres routes d'écriture, qui ne renvoient que les nœuds qu'elles
changent (`production/series/page/dashboard.p.php`).

## Ajouter une contribution au poste du haut

Le poste du haut n'est pas une carte : c'est une composition unique, en deux colonnes, qui mêle les
univers. Un bloc ne sait pas dire ça, et le découper en autant de blocs que de packages lui ferait
perdre ses deux colonnes. Un package y apporte donc une **contribution**, par une seconde méthode de la
même paire, et le socle en tient le cadre comme il tient celui d'une carte.

Quatre gestes, ceux d'un bloc à deux différences près, l'endroit où la pièce se range et l'absence
de plafond d'items :

1. **Nommer la pièce** `<package>-<quoi>`, comme un bloc, la convention résolvant la paire de la même
   façon. Un nom déjà pris par un bloc est refusé : les deux formes partagent l'identifiant de nœud que
   le socle pose sur l'écran.
2. **La déclarer dans `getContributions()`** : `slot` (obligatoire, un mot de
   `DashboardSetting::SLOTS`), puis ce qui s'écarte des défauts : `feature`, `right`, `default`, `cost`
   et `cache` comme un bloc, et `position` (`0` par défaut), le rang dans l'emplacement. Il n'y a **pas de
   `max`** : une contribution ne rend pas de liste.
3. **Écrire `load()`, `getUrl()`, `getTitle()`, `getUrlLabel()` et `render()`** dans la même paire, par
   une branche de plus dans chacun des `match` : la signature de `load()` prend déjà le nom en premier
   argument, aucune méthode ne s'ajoute.
4. **Déclarer la pièce dans `DashboardBlockSentinelTest::CONTRIBUTIONS`**, avec sa raison.

### Les quatre emplacements, et ce que chacun promet

`DashboardSetting::SLOTS` les nomme dans l'ordre où l'écran les lit.

- **`WEATHER`** · la météo, seule au pied du groupe Bureau du menu (L52, `loadHome()`), et sous la
  date à la tablette. Non réglable (`SLOTS_FIXED`). Éprouvé par
  `base/structure/test/DashboardWeather.t.php`, `testTheMenuCarriesTheWeatherAlone`.
- **`SHORTCUT`** · des liens `util-chip is-link` sous la date. Sans
  `load()` : la déclaration porte l'`icon`, `each` en fait une pièce par suffixe, dont la donnée va aux closures `icon` et `default` (`test/Shortcut.t.php`).
- **`QUEUE`** · une ligne de ce qui attend un geste. Elle se range **par ce qu'elle attend, jamais par
  univers**. `render()` appelle `DashboardUi::getQueueLine()` (la pastille de l'univers, un nombre, ce
  que c'est, pourquoi ça attend, et le `waitingDays` que `load()` a rendu) ; le bouton est au socle, qui
  pose l'adresse de `getUrl()` et les mots de `getUrlLabel()`. La file est une tuile **en tête de sa
  colonne**, absente sans ligne.
- **`NEWS`** · les nouvelles du blog (L40), **hors des colonnes** : « Du nouveau », dans le groupe
  Bureau, les ouvre en page (L50, `loadNews()`), sans réglage.

**L'emplacement `QUEUE` est le seul endroit où le socle lise dans la donnée d'un package**, et il n'y lit
que deux clés, qui font partie du contrat de l'emplacement :

- `dueAt` · une date ou `NULL`. L'échéance la plus proche passe en tête.
- `waitingDays` · un entier ou `NULL`. À échéance égale, la plus longue attente passe devant. Une valeur
  positive dit aussi que la ligne attend depuis plus longtemps que son échéance : `getQueueLine()` pose
  alors son nombre dans un `badge-danger`.

Une clé absente vaut `NULL` (`loadContributions()` la pose), et `NULL` range la ligne **en dernier** :
ce qu'on ne sait pas ne passe devant rien. L'égalité est tranchée par `position`, puis par l'ordre des
packages, qui est celui de `\Package::getList()`. L'ordre n'est donc jamais indéterminé, et un
`position` n'a jamais besoin d'être unique.

### Le poste ne se rend pas du tout quand aucun emplacement n'est rempli

C'est une règle de l'écran, pas une précaution de style. Mesuré le 2026-09-29 sur le parc réel :

    SELECT (f.hasSales=1)+(f.hasInvoices=1)+(f.hasShops=1) nb, COUNT(*) structures
    FROM structureFeature f JOIN structure s ON s.id=f.structure
    WHERE s.type='producer' AND s.producerType='real' GROUP BY nb ORDER BY nb

rend 4 107 structures à 0 fonctionnalité, 706 à 1, 725 à 2 et **493 à 3**, sur 6 031. Le socle doit
donc composer à une, deux ou trois pièces, et un cadre à deux colonnes vide serait l'écran majoritaire.

D'où la forme du chargement : un emplacement sans occupant est **absent** du tableau que
`loadContributions()` rend, et non une clé vide. Le socle sait alors qu'il n'a rien à dessiner, pour un
emplacement comme pour le poste entier.

### Les erreurs à ne pas faire sur une contribution

- **Une contribution `heavy`.** `/` ne branche aucune base `structure_<id>` : une contribution ne peut
  pas venir d'un package qui vit dans une base de structure. Elle n'a pas non plus l'abri d'un bloc en
  décalé, dont l'emplacement est écrit avant qu'on sache s'il a quelque chose à dire : le poste est ce
  que l'œil lit en premier, et une cellule arrivée après coup décalerait ses voisines. `cost` reste
  dans les défauts parce que le contrat est figé ; la première contribution lourde viendra avec sa
  façon de ne pas faire sauter le poste, et lèvera le contrôle de la sentinelle en même temps.
- **Une carte, un titre ou une grille dessinés par le package.** `render()` rend l'intérieur d'une
  cellule ou d'une ligne, le socle rend la cellule, la ligne, la colonne et la grille. C'est ce qui
  permet de porter demain la même pièce ailleurs dans le poste sans la réécrire.
- **Réemployer un rendu de présentation existant du produit** dans un bloc comme dans une contribution.
  Un écran de mise en route servi tel quel sur l'accueil a été retiré du chantier pour cette raison le
  2026-09-28 : une pièce lit les Lib et rend sa propre présentation.

## Le groupe Bureau du panneau

« Du nouveau » paraît dès qu'il y a une nouvelle. Hors des écrans qui les lisent, un emplacement
les demande une fois au passage sur Bureau (`pilotage.js`). La navigation ajax ne réécrit pas le
groupe, elle déplace la sélection. Le départ d'un membre efface ses réglages
(`MemberLib::deleteInternal()`).

## Ce qu'un membre règle de son accueil

Une ligne de `dashboardPreference` par **pièce réglée**, et rien pour celles qu'un membre n'a jamais
touchées : le défaut se calcule à la lecture depuis le `default` de la déclaration, donc un membre
sans aucune ligne voit exactement ce que le produit lui montrait avant le lot. C'est ce qui fait
qu'un bloc ajouté demain paraît chez tout le monde au lieu de rester éteint pour le parc entier.

Ce qu'il faut savoir avant d'y toucher :

- **La colonne s'appelle `name` et non `block`.** La table porte les blocs **et** les contributions
  du poste, que le moteur interdit de nommer pareil : un nom pris par un bloc est refusé à une
  contribution, et l'inverse. Un seul identifiant sert aux deux, celui que le socle
  pose sur l'écran.
- **Un univers n'a pas de ligne.** Il garde l'ordre de `DashboardSetting::SECTIONS` et paraît dès
  qu'un de ses blocs est allumé (retours du 01/11/2026) ; `getNames()` refuse son nom.
- **`position` est nullable, et `NULL` n'est pas `0`.** `NULL` dit « jamais rangée » et range la
  pièce en fin de **sa** section (`DashboardLib::getPosition()`) : un bloc ajouté demain passe
  après ceux que le membre a ordonnés. Un `0` dirait « première ».
- **Le droit passe avant le réglage.** `isAllowed()` répond de ce que la structure et le rôle
  offrent, `isChosen()` de ce que le membre en garde, et `getEntry()` pose les deux dans cet ordre :
  un membre qui perd un droit ne récupère pas la pièce en ayant un jour réglé son interrupteur. Le
  réglage s'arrête à la première question : il vient montrer les interrupteurs sur « Non ».
- **Un emplacement de `SLOTS_FIXED` ne lit aucune préférence** (`loadContributions()`) : une ligne
  écrite quand son occupant se réglait encore le cacherait sans interrupteur pour le rallumer.

**Le réglage est l'accueil lui-même**, une page à `/ferme/{id}/accueil/personnaliser` dont
`load()` rend les blocs avec `setting: TRUE`, et `loadContributions()` les emplacements tels que
l'accueil les montre. Un bloc éteint ou muet y revient en **cadre** (`frame`), sans payer
son `load()`, et les raccourcis se règlent sous leur rangée (`scope=shortcut`). La route d'un bloc,
sous `?setting=1`, rend ce cadre au lieu de retirer le nœud. L'accueil seul ne charge ni Sortable ni `preference.js`.

Toute écriture passe par `PreferenceLib`, éprouvée par `test/Preference.t.php`.

## Ce qui n'est pas encore écrit

- **`forget()`.** `DashboardLib::loadData()` lit `cache`, rien n'efface une clé : aucun geste ne
  change encore une semaine passée, et le lot qui en écrira un apportera `forget()`. D'ici là,
  `DashboardLib::getCacheKey()` rend la clé à un script. Le cache ignore le changement de semaine
  jusqu'à l'heure qui suit le lundi minuit.

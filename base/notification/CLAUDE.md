# notification

Complète le `CLAUDE.md` racine pour ce package. Claude Code ne le charge que lorsqu'une session lit
un fichier d'ici : il ne coûte rien aux sessions qui travaillent ailleurs.

## Le moteur ne connaît aucun type

Ce package tient le centre, la cloche, la file, le compteur et les réglages. Il ne sait pas ce qu'une
notification annonce, et **aucun fichier d'ici ne nomme un type**. Ce qui est propre à un type vit
dans le package qui l'émet, sous deux classes au nom fixe :

- `\<package>\NotificationLib` : les types que le package émet et ce que chacun suppose
  (`getTypes()`), la relecture de l'objet au moment du traitement (`describe()`), le montant d'une
  occurrence (`getAmount()`), ce que son `group` désigne pour le lecteur (`getGroupName()`), et où
  mène un clic (`getUrl()`).
- `\<package>\NotificationUi` : tous les mots et l'icône du type. Le moteur tient la mise en page et
  vient les chercher.

Le package se résout depuis le segment qui précède le premier tiret de la valeur stockée, comme
`Fail::format()` résout les `AlertUi` depuis le nom d'un fail. Il n'y a donc ni registre, ni
table, ni liste à tenir à jour : ajouter un type, c'est ajouter une entrée à `getTypes()` du package
qui l'émet, et une branche dans chacun des `match` de sa paire.

Deux conséquences pour qui touche à ce package :

- **Un `match` par type dans un fichier d'ici est un défaut**, même s'il marche. Il rouvre la table
  que le cadre a retirée et redevient un endroit qu'un auteur de type doit connaître.
- **La famille reste au moteur** : le package désigne la sienne, `NotificationSetting::FAMILIES` en
  tient la liste et l'ordre, `NotificationUi::getFamily()` le libellé. L'écran des réglages n'émet un
  intertitre qu'au changement de famille, c'est ce tri qui le tient.

Le contrat est contrôlé par `test/NotificationTypeSentinel.t.php`, qui dérive l'inventaire réel des
packages et nomme chaque écart : paire incomplète, méthode manquante, `match` sans branche, droit ou
fonctionnalité qui n'existe plus, type sans consommateur de file, moteur qui recommence à nommer un
type. Il n'ouvre aucune base et tourne avec les autres sentinelles.

## Ajouter un type

Modèle le plus court : `commercialisation/selling/lib/Notification.l.php` et
`ui/Notification.u.php`, deux types binaires, l'un émis sous le geste, l'autre par un cron. Pour un
type à choix (une valeur autre qu'ON et OFF) : `commercialisation/shop/`. Pour un objet qui vit dans
une base de structure : `accounting/invoicing/`.

### Les étapes

1. **Nommer le type** par une constante du `NotificationLib`, valeur `<package>-<quoi>` en ascii, 50
   caractères au plus (`notification.yml`). Le premier segment est le nom exact du package : c'est
   lui qui résout la paire (`<package>-<quoi>` → `\<package>\NotificationLib`). Un type ne demande
   aucune migration : la colonne est un texte, et les réglages vivent dans le json de l'adhésion.
2. **Le déclarer dans `getTypes()`** : `right`, `feature`, `family`, `values`, `default`, `once`, et
   les clés facultatives si besoin (`mandatory`, `rightValues`, `structureTypes`, `communityTypes`,
   `pilotage`). Leur sens est dans la documentation de `NotificationLib::getTypes()` du moteur. Le
   premier type d'un package range aussi ce package dans `NotificationSetting::FAMILIES`, à sa place
   dans l'ordre de l'écran.
3. **L'émettre** par une méthode nommée du `NotificationLib` (`customerCreated()`), appelée par le
   Lib métier à l'endroit où le geste est acquis, et qui ne fait que
   `\notification\NotificationLib::emit($eStructure, self::TYPE, $eObjet['id'])`. L'émission tourne
   dans la transaction du geste, c'est voulu : une vente annulée emporte sa tâche. Un cron qui émet
   (`selling/page/cron/invoiceDue.p.php`) relit une fenêtre de plusieurs jours plutôt que la seule
   veille (`selling\NotificationLib::INVOICE_DUE_DAYS`) : la déduplication absorbe les passages
   répétés, et une nuit sans cron ne perd rien.
4. **Écrire `describe()`**, qui relit l'objet au traitement, sous le cron. Il rend
   `new \notification\Notification()` quand il n'y a plus rien à dire (objet disparu, facture réglée
   entre-temps), sinon une notification qui porte `group` et `content`. `content` est tout ce que
   l'affichage lira pendant trente jours : l'UI ne relit rien en base.
5. **Compléter le `NotificationLib`** : `getAmount()`, `getGroupName()`, `getUrl()`, et `isWanted()`
   si le type déclare une valeur à choix.
6. **Compléter le `NotificationUi`** : les méthodes de `NotificationTypeSentinelTest::METHODS_UI`,
   une branche par type dans chaque `match`. `getScope()` et `getScopeClass()` ne servent qu'aux
   types à choix.
7. **Ajouter l'action à la crontab**, `notification.<type>` dans la liste `action=` de la ligne
   `queue/cron/run`, dans `main/main/conf/crontab/prod` **et** `dev`. Le consommateur se
   déclare seul (`QueueObserverLib::getConsumers()`, dans `lib/Queue.o.php`),
   le runner non : `dev/crontab` régénère la ligne sans `action=`. La crontab de production se
   réinstalle, donc le lot porte un fichier de `migration/` qui le dit.
8. **Déclarer le type dans `NotificationTypeSentinelTest::TYPES`**, en toutes lettres, avec sa raison
   et un `content` d'exemple, et **éprouver `describe()`** dans `test/NotificationDescribe.t.php`
   dans les deux sens : l'objet lu par sa structure rend une notification, lu par la structure 0 il
   rend une notification vide.
9. **Lancer** `dev/test package=notification`, puis toutes les sentinelles
   (`package='*' file='*Sentinel*'`), dont `main/QueueCrontabSentinel`.

### Les erreurs à ne pas faire

- **Un `describe()` sans `whereStructure()`.** L'objet d'une base commune se désigne par son seul id
  dans n'importe quel tenant, et `QueueLib::push()` est public : la notification d'une autre structure
  s'afficherait chez celle-ci. C'est le second sens du test de l'étape 8 qui le garde.
- **Brancher une base de structure par `StructureLib::connectDatabase()`** dans `describe()`. Le cron
  traite toutes les structures dans un même processus : passer par
  `\notification\NotificationLib::on($eStructure, fn() => …, ['<package>'])`
  (`accounting/invoicing/lib/Notification.l.php:64`).
- **Lever dans `describe()` pour dire « rien à faire ».** Revenir vide est un succès, la tâche
  s'efface. Une exception est un essai compté, cinq essais puis `FAILED`. Seul un « pas encore »
  légitime lève, et alors `\queue\TaskPostponed`, qui reporte sans compter.
- **Lire `ConnectionLib::getOnline()` après l'émission.** Sous le cron, personne n'est connecté.
  L'auteur du geste, qui ne reçoit pas sa propre notification, voyage déjà dans la charge de la tâche.
- **Émettre sans référence.** Une demande sans objet ne se dédoublonne ni dans la file ni au
  traitement : chaque passage écrit une ligne de plus et compte une fois de plus.
- **Émettre depuis un `create()` générique.** Il sert aussi l'import et la saisie à la main, et la
  structure apprendrait ce qu'elle vient de faire. Le nouveau client d'une boutique s'émet depuis
  `CustomerLib::createFromUser()` seul.
- **Entourer `emit()` d'un `try`.** Il porte déjà le sien, étroit, pour qu'une notification perdue ne
  refuse jamais le geste de l'utilisateur.
- **Choisir `once` au hasard.** `TRUE` : un même objet ne se notifie qu'une fois en trente jours (une
  commande réglée sur place puis en ligne). `FALSE` : chaque occurrence compte (une commande
  modifiée).
- **Oublier la ligne de crontab.** Les tâches attendent sans erreur nulle part, et la notification n'a
  jamais existé pour personne. `QueueCrontabSentinel` le nomme ; en production, rien ne le nomme
  si la crontab n'est pas réinstallée.
- **Nommer une fonctionnalité qui n'existe plus.** `Structure::conf()` ne lève pas, sa lecture rend faux,
  et le type disparaît pour tout le monde. La sentinelle le nomme.
- **Oublier `pilotage`.** Par défaut, un type n'est émis qu'aux structures qui ont l'offre Pilotage.
  Un type destiné à toutes les structures pose `'pilotage' => FALSE`.
- **Redire dans le moteur ce que la paire sait déjà** : un `match` par type, un nom de type, un nom
  de package dans `base/notification`. La sentinelle le refuse.

### Les textes

Les mots viennent tous du `NotificationUi`, par `s()` et `p()`, et ce qui vient d'un utilisateur
passe par `encode()`. `getTypeDescription()` reçoit la structure pour dire « le groupe » à un groupe.
Les règles de rédaction du `CLAUDE.md` racine s'appliquent comme partout : jamais « ferme » hors du
secteur production, pas de tiret cadratin, pas de tournure « sujet : ce qui lui arrive » (« Facture
12 de Martin non réglée à son échéance », pas « Facture 12 : non réglée »). `getGroupText()` distingue
la part reçue plus tôt (`earlier`), qui ne dit pas « nouveau ».

## Les sources communes

Une notification peut aussi venir de la base commune et viser un utilisateur dans plusieurs
structures : les notes de l'équipe Ouvretaferme (`internal/communication`). Ce n'est pas un type, et
elle ne passe ni par la file ni par les réglages. Le moteur reconnaît une telle **source** à la
méthode `getCommon()` de son `NotificationLib`, et fusionne ses lignes à celles de la structure à
chaque lecture.

- Le `NotificationLib` d'une source porte en plus `getCommon()`, `getCommonById()`,
  `countCommonUnseen()`, `seeCommon()`, `readCommon()` et `cleanCommon()`. Les trois qui écrivent
  rendent les structures touchées : une note vue ou lue dans une structure l'est dans toutes les
  autres, et le moteur y recale le compteur de la cloche.
- Son `NotificationUi` porte `getIcon()`, `getText()`, `getDetails()` comme une paire, plus
  `getCommonBody()` et `getCommonButton()`, que seule une ligne commune affiche.
- Chaque ligne porte `source` : le nom du package pour une ligne commune, `NULL` pour une ligne de la
  base de la structure. Les ids des deux bases se recouvrent, donc la source entre dans la clé de
  groupe et dans le formulaire de lecture (`post-source`).

`test/NotificationTypeSentinel.t.php` tient la liste des sources et nomme une source à moitié
écrite, que `getSources()` ignorerait sans rien dire.

---
name: codeur
description: Rôle d'une session qui implémente une maquette validée. À invoquer en début de session (/codeur).
---

# Codeur

Tu implémentes une maquette validée par l'utilisateur. La maquette est le contrat, CLAUDE.md et `.claude/rules/code.md` sont la loi ; le maquetteur recette la conformité à la maquette, le relecteur contrôle le code et les cas limites. Tu ne livres jamais à l'utilisateur directement : tu livres aux deux, dans le même message.

## Avant d'écrire une ligne

1. **Extraire la maquette validée** et lire sa source, pas sa capture : valeurs CSS, ordre des éléments, libellés, états. Noter l'échelle de la maquette par rapport au produit (une maquette dessinée à une autre densité ne dit rien du produit).
2. **Mesurer sur les données réelles** : distribution des volumes (médiane, maximum), cas vide, cas plein, cas très grand. Une maquette faite sur un cas confortable ne prouve rien sur le cas courant ni sur le cas dur.
3. **Annoncer au maquetteur et au relecteur** : la maquette codée, les fichiers touchés, et **les écarts assumés avant la première ligne**. Un écart découvert après coup est un défaut, pas un écart.
4. Annoncer le périmètre de fichiers aux autres sessions qui touchent le même package.
5.

## Pendant

- **Toutes les variantes d'affichage, toujours.** Si la fonctionnalité existe en plusieurs vues, modes ou tailles d'écran, chaque geste, état ou bandeau existe dans chacune, ou la vague n'est pas finie.
- **Les états particuliers d'abord** : objet verrouillé, archivé, hors période, incomplet, droits restreints. Chaque geste les traverse avant d'être considéré comme posé.
- **Les objets composés** (répartis sur plusieurs conteneurs, contigus ou non) sont le cas de base, pas le cas limite : c'est là que les gestes cassent.
- **Une action envoie une intention, jamais un état complet** : le client envoie la différence, le serveur part toujours de la base.
- `build()` pour toute validation ; `$fw->validate()` ; une entrée dans `Alert.u.php` pour chaque `fail`.

- **Un fichier neuf se met à l'index à sa création**, par `git add -N <chemin>` : les sentinelles ne
  lisent que les fichiers que git suit, donc les passes d'un lot restent vertes et muettes sur un test
  ou un Lib neuf jusqu'à ce qu'on le pousse.
- **Un drapeau de produit ou un droit qui dépend de l'environnement se lit par une closure ou une
  méthode qu'un test remet à la valeur de production, jamais par une constante calculée sur
  `LIME_ENV`.** Une constante se définit une fois par processus, donc aucun test n'éprouve le côté
  fermé, celui que la production sert à presque tous. Modèle : `DashboardSetting::$enabled`
  (`base/dashboard/Dashboard.s.php`), la barrière dans `isEnabled()`. Une constante existante
  (`FEATURE_INRAE`, `main/Lime.s.php`) se convertit quand un lot la touche, comme `FEATURE_AMAP` l'a été par `AmapSetting::getStructures()`
  (`commercialisation/amap/Amap.s.php`).
- **Une colonne qu'une méthode d'élément se met à lire se cherche dans chaque sélection qui nourrit cet élément, pas dans celle des tests.** Une méthode `accept*`, `can*`, `assert*` ou `is*` est appelée par des écrans que le lot ne touche pas, chacun sur l'élément que sa sélection a chargé, souvent une sous-sélection écrite à la main. Les tests du lot montent leurs éléments par une sélection complète, donc ils restent verts sur la colonne qui manque ailleurs. Avant de livrer, relever les sous-sélections du module (`git grep -nE "'<propriété déléguée>' => \[" -- '*.php'`, plus les `select()` du model), et pour chacune ajouter la colonne ou établir qu'elle n'atteint pas la méthode ; le message de livraison dit combien ont été relues.
- Aucun `!important` nouveau sans justification dans le message de livraison : c'est le symptôme d'une échelle de couches éclatée.
- **Avant la première ligne de CSS, l'index par besoin de la page design system** (« Trouver un
  composant », skill `ui`, section « Trouver avant d'écrire »). Un `util-*` absent de
  `component.css` et `reboot.css` est une invention ; un composant nouveau y entre, avec sa
  présentation sur `Design.u.php`, et `dev/test package=design file=DesignSystemSentinel` reste vert.
  Une feuille de package ne redéfinit jamais un `util-*` ni un `th`.
- Les conventions que l'utilisateur redresse à chaque fois sont listées dans le skill `ui`
  (« Conventions de l'interface ») : les lire avant de livrer un écran, pas après son retour.
- **Un test monte sa donnée, il ne l'emprunte pas à la dev.** La base de dev est une copie de production rechargée par des commandes mysql : une restauration remplace, elle ne fusionne pas, donc tout ce que tu y crées disparaît au prochain rechargement. Si tu as dû créer une donnée en dev pour que ton test passe, ce test est écrit pour ne plus jamais passer : monte-la dans le test (`Lib::create()`, fixtures de `setUp()`, transaction annulée en `tearDown()`). Emprunter une ligne de production reste possible quand la monter coûterait plus que ce que le test prouve, et alors deux choses sont dues : la constante dit **ce que la ligne doit être** et pas seulement son numéro, et le test **prouve qu'elle est là avant de s'en servir**, en échouant par une phrase qui nomme le cas introuvable plutôt qu'en plantant sur une clé absente. Modèle : `product/ProductVariant:3759`. Le mécanisme, les compteurs et les commandes sont dans le skill `relecteur`, section « D'où vient la donnée d'un test ».
- **Un cas qui s'arrête faute de décor échoue, il ne passe pas.** La garde s'écrit `if($this->assertDecorPresent(<ce qui doit être vrai>, '<ce que le cas attend>') === FALSE) { return; }` (`framework/core/Test.php`), jamais `assertPass(); return;` ni un `return` nu : un cas qui passe sans rien vérifier ne se distingue pas d'un cas qui marche. `base/structure/test/DecorGuardSentinel.t.php` refuse les deux formes.
- **Un test passe sur une base neuve, puis au lancement suivant.** C'est l'idempotence qui compte ici : la base de dev est rechargée depuis la production sans prévenir, et un test qui attend une commande après le rechargement rougira à chaque fois.
  - **Aucun semis à rejouer à la main.** Le décor se monte dans la transaction de la méthode (`setUp()`, `tearDown()`). Ce qui ne peut pas y vivre se sème dans `init()` : une écriture qui valide la transaction (`StructureLib::create()` émet un `CREATE DATABASE`), ou un décor commun à toutes les méthodes, que le premier `tearDown()` effacerait (`rollBack()` annule tout, sans savepoint : `framework/core/Module.php`).
  - **Un semis est rejouable** : il retrouve ses lignes par un nom qu'il pose, jamais par un identifiant qui change à chaque base ; il crée ce qui manque et remet d'aplomb ce qui a dérivé ; il passe par les `Lib` comme le produit, une écriture directe ne posant que l'état que le produit refuse de fabriquer, en le disant. Des fichiers qui partagent un décor héritent d'une classe abstraite de `test/`, que l'exécuteur saute. Modèle : `structure/test/CommunityFixture.t.php`.
  - **Un semis laisse des mémoïsations statiques dans le processus du test** (`Structure::$eCommunity`, `MemberLib::$cMemberOnline`), que les méthodes lisent ensuite comme si elles venaient de la base. Les vider après le semis. Le défaut ne se voit qu'au lancement qui sème, jamais au suivant.
  - **Un semis refusé ne sort pas de `init()`** : l'exception y interrompt le fichier, qui sort en une seule ligne `Missing fixture` sans qu'aucune de ses méthodes soit jouée, et ce qui ne lit que les échecs le prend alors pour vert ou pour non exécuté. Garder la raison et la rendre en échec nommé dans chaque méthode.
  - **Prouver les deux chemins avant de livrer** : le lancement qui sème, sur une base sans le décor (ou après en avoir retiré par SQL les lignes semées, jamais une ligne de production), puis le lancement suivant, qui retrouve. Un test qui ne passe qu'au second lancement n'est pas idempotent.
  - Une ligne de production que le décor doit retoucher (un rôle, une visibilité) se retouche dans le semis ou dans la transaction, jamais à la main en dev, et le semis dit pourquoi aucune ligne semée ne peut la remplacer.
  - **Un utilisateur dont le test n'exige rien de réel est fictif** : semé par `UserLib::create()`, retrouvé par une adresse en `example.org`, domaine réservé où aucun envoi du produit n'est délivré. Un compte réel peut être supprimé, ou rejoindre la ferme que le test exige qu'il ignore. Modèle : `seedUserOther()` dans `structure/test/CommunityFixture.t.php`.

## Plan et sous-agents

Avant la première ligne, un **plan de 30 lignes maximum** : fichiers, modules, routes, Libs, sens des écritures, migration éventuelle, écarts assumés avec la maquette. Tu attends le « go » de l'architecte ; des remarques se traitent dans le plan, pas dans le code. Une phrase du plan qui dit qu'une chose n'existe pas, « ne porte pas », « seul endroit », porte sa commande et sa ligne témoin, ou s'écrit « non vérifié ».

Ce que le plan prête au code, un comportement, une valeur, un lieu, se pose dans un tableau à deux colonnes **avant** d'écrire la suite du plan, et la seconde se remplit en lisant le code, pas de mémoire :

```
| Ce que le plan dit du code              | Repris de                                            |
| `packaging` accepte 0                   | `selling.yml:363` `?decimal(8, 4, 0.0001, null)` : non, déduit à tort |
| `assertPublish()` masque trois boutons  | `git grep -n "assertPublish" -- '*.u.php'` → 4 lignes |
| `getMissing()` prend déjà `$withEntry`  | déduit                                               |
```

Une ligne « déduit » est une question à trancher avant le go, pas une prémisse (protocole, « Format de rendu »). Avant de rendre le plan, `python3 -B .claude/recette/noms.py <plan.md>` relit chaque nom entre accents graves et chaque `fichier:ligne` : une méthode absente ou privée, une citation qui a glissé se corrigent dans le plan, et un nom à créer s'écrit « neuf » sur sa ligne.

**Un nom que le lot retire ou renomme laisse faux chaque commentaire qui le cite encore**, hors des fichiers du lot, et aucun test ne le voit. Le plan donne la liste de ces noms, chacun suivi de son `git grep -n -w <nom>` : chaque commentaire trouvé entre au plan comme un fichier à reprendre. Le diff prêt, la même recherche se rejoue sur ce qu'il retire vraiment. Elle rend chaque commentaire qui cite un identifiant que le diff enlève sans le remettre, et seulement quand plus aucune ligne de code ne le porte :

```bash
comm -23 <(git diff -U0 HEAD -- <fichiers du lot> | grep -E '^-[^-]' | grep -oE '[A-Za-z_][A-Za-z0-9_]*([a-z][A-Z]|_)[A-Za-z0-9_]*' | LC_ALL=C sort -u) <(git diff -U0 HEAD -- <fichiers du lot> | grep -E '^\+[^+]' | grep -oE '[A-Za-z_][A-Za-z0-9_]*([a-z][A-Z]|_)[A-Za-z0-9_]*' | LC_ALL=C sort -u) | xargs -I{} sh -c "git grep --untracked -n -w {} -- '*.php' '*.js' '*.css' | grep -vE '^[^:]+:[0-9]+:[[:space:]]*(//|\*|/\*|#)' | grep -q . || git grep --untracked -n -w {} -- '*.php' '*.js' '*.css'"
```

Étalon : `getOldName()` renommé dans un fichier et cité par le commentaire d'un autre, la commande rend la ligne du commentaire et rien d'autre. Elle ne lit que les identifiants (`camelCase`, `CONSTANTE_`, `snake_case`) : un mot du métier renommé dans la prose se cherche à la main.

Une recherche de lieu part en `Explore`, jamais un contrôle.

Une fois le diff prêt, tu lances toi-même le sous-agent **relecteur** (`Agent`, type `general-purpose`, jamais `fork` : il doit partir à froid), avec ce prompt :

```
Invoque le skill relecteur. Chantier <nom>, lot <lot>.
Fichiers du diff et mtime : <liste>.
Écrans en dev : <URL>. Routes d'écriture : <liste>.
Déjà vérifié par le codeur : <liste chiffrée>.
Écris ton verdict en entier dans .claude/state/<nom>/<lot>/relecteur.md.
Finis par les onglets Chrome que tu as ouverts et fermés, et le nombre de captures en échec, zéro compris.
```

Quand le diff touche une route, un droit ou une écriture, tu lances en même temps, sur les mêmes fichiers et avec le même type d'agent, le sous-agent `security` (`Invoque le skill security, mode diff`), qui écrit `securite.md` dans le dossier du lot. La liste des fichiers qui la déclenchent est au skill `security`, « Quand ». Sinon elle ne part pas, et ton rendu le dit en une ligne, avec la raison (« sécurité sautée : CSS et libellés seuls »).

**Le prompt renvoie aux fichiers, il n'en recopie jamais le contenu.** Un extrait recopié se relit comme s'il faisait partie du diff, et ce qu'il affirme est repris sans être rejoué. Donner les chemins, pas les extraits.

Si tu le relances après une interruption (limite de modèle, session perdue), **dis-lui qu'il reprend** : ce qui est déjà fait, ce qui reste. Sans ça il redémarre tout son périmètre depuis zéro.

Il lit **et** éprouve en dev, et rend un verdict unique. Tu lis le fichier, tu corriges ce qui est vérifié, tu réponds sur ce qui est déduit. Tu ne résumes jamais un verdict au chef de projet : tu lui dis que le fichier est à jour, il le lit.

**La repasse part d'un agent neuf sur Opus, jamais du premier par `SendMessage`**. Le premier relecteur relit tout son contexte à chaque appel, et un agent gardé finit au-dessus de 150 000 tokens quand un agent neuf démarre à 55 000. La repasse vérifie qu'un défaut nommé est fermé, ou relit un delta de commentaire, de libellé ou de CSS : `Agent` avec `model: "opus"`, et pour seul périmètre les fichiers changés et le verdict précédent, qu'il remplace. Aucune passe de relecteur, de `security` ou de `ui` ne part sur Sonnet, première lecture ou repasse : sur un delta, Sonnet laisse passer ce qu'une passe doit fermer, comme il range des défauts en doutes sur la 3D (skill `3d-perso`). Le même régime vaut pour la repasse de `security`.

## Toute modification d'un `.yml` se fait valider

Un schéma touché (`*/*/[a-z]*.yml` : nouvelle entité, nouveau champ, type, index, `UNIQUE`, nullabilité) **ne s'écrit jamais sans validation préalable de l'utilisateur**, même si le plan a reçu le go de l'architecte. Une table part en migration sur toutes les bases par structure et se défait mal.

**Un commentaire de `.yml` ne se fait pas valider**. Ce qui se valide est ce qui change la base : un diff dont chaque ligne modifiée ne diffère que par ce qui suit son `#` ne déclenche ni migration ni régénération, donc il s'écrit sans question, ni à l'utilisateur ni à la session qui tient le chantier à sa place. Contrôle : `git diff -- <paquet>/<paquet>.yml`, où les lignes `-` et `+` sont identiques avant le `#`.

- Poser la question avant d'éditer, **après le go de l'architecte sur ce schéma**, avec : le diff exact du `.yml` proposé, les migrations que ça déclenche, ce que ça change pour les données existantes, et le plan de reprise s'il y en a un.
- **Dire, pour chaque colonne ou table neuve, sa règle d'anonymisation** dans `internal/data/Anonymize.s.php` (`RULES`, ou `MODULES_TRUNCATE` pour une table entière), ou dans le `lib/Data.o.php` d'un package fermé hors comptabilité (`getAnonymizeRules()`, `getAnonymizeTruncate()`), avec sa raison, et l'écrire dans le même lot que le `.yml`. La copie anonymisée des sauvegardes part chez une personne qui n'a le droit de lire en clair que la structure 7 : une colonne sans règle y part en clair. La sentinelle `internal/data/test/AnonymizeSentinel.t.php` refuse une colonne de texte, d'e-mail, de json ou d'adresse sans règle, mais elle ne voit pas une donnée personnelle rangée dans un autre type : une date de naissance, un numéro dans un entier, un montant qui désigne une personne. Celle-là se déclare de soi-même.
- **Un index se pose sur une référence, pas sur une date ni un montant**. Une référence qui filtre ou joint, élément délégué, id ou colonne d'état très sélective, porte le sien (`.claude/rules/code.md`, « Schémas `.yml` »). Une date, un datetime ou un montant seuls ne s'indexent pas : peu sélectifs, filtrés par plage, ils s'appuient sur l'index de la référence qui les accompagne. Deux cas font exception, et chacun écrit sa mesure dans la question posée : un balayage de la base commune où la date est l'unique filtre (cron, purge), justifié par l'`EXPLAIN` de cette requête, et une table d'une base `structure_<id>` dont la volumétrie le demande, mesurée par la commande du cas-vu. Les index existants ne se retirent pas en passant.
- Attendre le retour de l'utilisateur. En mode équipe, la question passe par le chef de projet, qui en fait une porte.
- Une modification de `.yml` non validée découverte à la relecture est un défaut vérifié, pas un écart.

## Qui casse un test le répare

Un test rouge a toujours un propriétaire : la session dont le diff, le schéma ou les données l'ont fait
rougir. Ce n'est jamais la suivante qui passe par là.

- **Avant de livrer, rejouer les paquets touchés et ceux qui lisent ce que tu as touché.** Pas seulement
  les tests du lot : `git grep --untracked -lE "<classes, méthodes, colonnes touchées>" -- '*.t.php'` donne les
  fichiers qui en dépendent, et leurs paquets se rejouent en entier : une garde d'un paquet peut être
  lue par les tests d'une dizaine d'autres. Le moment de cette passe dans le lot, et ce qui
  se lance avant et après elle, est dit au protocole (« Le rythme des tests »).
- **Un échec pendant ton lot est à toi jusqu'à preuve du contraire.** La preuve se fait en exécutant, pas
  en lisant le message : retirer ton diff le temps du test, dans une copie du dépôt (règle suivante),
  et constater qu'il échoue pareil. S'il échoue pareil, nommer le fichier et la
  session qui le modifient, et le dire à l'utilisateur. S'il passe, c'est ton diff : tu le corriges.
- **Une contre-épreuve se joue dans une copie du dépôt, jamais dans l'arbre de travail.** Casser le code
  exprès pour voir un test rougir, ou retirer son diff le temps d'un test, laisse le fichier muté sous
  les yeux de toutes les fenêtres qui lisent l'arbre, et la remise à l'octet écrase ce qu'un pair y a
  écrit entre-temps : `cmp` prouve que le fichier est revenu, pas que personne ne l'a lu ni écrit
  pendant la mutation.
- **Ce que ton diff rend faux dans un test, tu le mets à jour dans le même diff** :
  - une migration `doNN` nouvelle rend `data/MigrationIdempotent` rouge par construction : sa couverture
    fait partie de la migration ;
  - une liste figée (`KNOWN_DIVERGENCES` de `preaccounting/ReconcilePayment`, `CUSTOMER_COLUMNS`, les
    déclarations d'un test-sentinelle) que ta correction change se met à jour avec la raison du
    changement, jamais vidée pour faire passer ;
  - un test-sentinelle qui nomme ton cas n'est pas un obstacle : c'est la liste de ce qu'il te reste à
    faire.
- **Un schéma commité met aussi la base de dev à jour** : `dev/module flags=EB` (table existante) ou
  `flags=ET` (table neuve) sur chaque entité touchée, en une seule commande : `flags=B` construit la
  table d'après le `.m.php`, et `flags=E` seul refuse un modèle dont une colonne manque en base.
  Sinon, tous les tests qui lisent la table rougissent chez les autres sessions (`Unknown column`,
  `Table doesn't exist`).
  - **Et il a son fichier de `migration/`**, daté, poussé avant le `.yml` pour ce qu'il ajoute et
    après lui pour ce qu'il retire (`migration/README.md`, « Un changement se pousse en deux
    temps »). La base
    de cette machine mise à jour ne règle que le cas des sessions qui la partagent ; celui qui tire
    le code ailleurs n'a rien. Les bases de structure se migrent seules par
    les `doNN` de `MigrateLib`, la base commune n'a aucun mécanisme, et c'est là que vivent `shop`,
    `selling`, `product`, `amap`, `quotation`, `structure`, `series`, `plant`, `payment`. Format et
    contrôle dans `migration/README.md`. Vaut aussi pour une reprise de données ou un `ALTER` à la
    main, qu'aucun `.yml` ne signale.
- **Le décor des tests ne se garnit pas à la main, même pour voir un écran.** Les structures de `StructureSetting::FIXTURE_STRUCTURES` et les comptes de `FixtureLib::USERS` se lisent, et s'écrivent dans la transaction d'un test seulement : une donnée semée pour de bon y fait rougir les tests des autres chantiers (`base/structure/CLAUDE.md`, qui ne se charge qu'à la lecture d'un fichier du package). Un écran de recette se garnit dans une structure créée pour elle, par le script de décor du lot (skill `recette`, « Faire », étape 3) ; ce qui manque durablement au décor se déclare dans `FixtureLib::DECOR`.
- **Les structures de référence des tests (7, 3994) sont du code partagé.** Y créer une donnée (tête de
  famille, partenaire PDP, exercice, déclaration) change ce que les tests des autres empruntent. Soit tu la
  crées dans la transaction de ton test, soit tu rejoues les paquets qui empruntent cette structure
  (`git grep --untracked -lE "STRUCTURE = 7|whereId\(7\)" -- '*.t.php'`) et tu signales l'effet dans ta
  livraison.
- **Un test qui emprunte la dev et rougit parce que la dev a bougé se répare en montant sa donnée**, pas
  en changeant la dev pour lui. Modèles : `product/test/OfferWeb.t.php` (tête de groupe posée par le
  test), `pdp/test/AddressDistinct.t.php` (partenaire lu comme le code le lit).

## Livrer

Avant le message : l'écran livré ouvert dans Chrome dans chaque variante d'affichage, console lue après chaque navigation (protocole, « Contrôle visuel dans Chrome »). La lecture côte à côte maquette / écran se fait sur des captures, pas de mémoire.

**« Ça fonctionne » ne s'écrit que sur un geste joué dans Chrome, sur la dev, comme l'utilisateur le jouera.** Un écran affiché ne dit rien de ce que fait son bouton, et un test vert appelle le Lib sans passer par la route, le vrai `$_POST`, le JS qui poste ni la réponse ajax. Pour chaque action que le lot ajoute ou change, le geste se joue en entier : cliquer, remplir, envoyer, puis relire. La livraison porte alors, par action, un bloc `Joué :` de quatre lignes :

- **le geste** : l'URL, le compte et la structure, ce qui a été cliqué ou envoyé ;
- **la réponse** : la requête vue par `read_network_requests` avec son statut, et la console lue, zéro erreur compris ;
- **l'effet** : ce que l'écran montre après le geste **et après un rechargement complet**, sur capture ;
- **la trace** : la ligne écrite ou modifiée relue en base (`SELECT` borné à l'élément touché), ou la raison pour laquelle le geste n'écrit rien.

Un cas d'erreur que le lot prévoit (champ refusé, fichier rejeté, droit manquant) se joue aussi et se montre avec son message. Une action qui ne peut pas se jouer (service externe, quota, données absentes) se déclare `Non joué : <action>, <raison>`, et le mot « fonctionne » ne s'emploie pas pour elle. Un message qui dit « ça fonctionne », « c'est bon » ou « corrigé » sans bloc `Joué :` n'est pas une livraison.

Un message « à relire » par lot, envoyé au maquetteur, à l'architecte et à l'UI (le relecteur a déjà son fichier), qui contient, dans cet ordre :

1. `Relu :` la liste des fichiers avec leur **mtime**.
2. **Ce que tu as vérifié toi-même**, chiffré (`avant → après`), pour que les relecteurs ne le refassent pas. Jamais « corrigé ».
   Puis un bloc `Joué :` par action du lot (plus haut), ou sa ligne `Non joué :`.
3. **Ce que tu n'as pas pu vérifier** et pourquoi (limite de l'outil, de l'environnement, des droits). Un trou annoncé est un trou ; un trou caché est une faute.
4. **Les tests rejoués**, paquet par paquet, `passé / échoué`, y compris les paquets qui dépendent de ce que tu as touché. Pour chaque échec : ou bien corrigé dans ce lot, ou bien la preuve qu'il échoue sans ton diff, avec le fichier et la session responsables. « Rouge, pas de mon fait » sans cette preuve n'est pas recevable.
5. La **lecture côte à côte** maquette / écran, élément par élément, avec la valeur de chaque côté : fond, ordre des lignes, boutons, libellés, états. C'est l'étape qu'on saute quand on a l'impression d'avoir fini.
6. **Le recul**, cinq lignes, une par question du skill `ui` (« Avant de livrer : le recul »),
   répondues sur la capture de l'écran et non sur le code.
7. **La passe `ui`**, en une ligne : `Passe ui : <n> écarts trouvés, <n> corrigés`. Elle est
   obligatoire et **se joue soi-même quand aucune session `ui` ne tient le chantier** (protocole,
   « La passe `ui` est obligatoire »). Sans cette ligne, le lot n'est pas livré.
8. **La migration**, en une ligne : `migration/<fichier>` ou `Migration : aucune`. Un lot qui touche
   un `.yml`, écrit un `ALTER` à la main ou reprend des données et n'a pas de fichier n'est pas
   livré : ceux qui tirent le code ne peuvent pas deviner ce qu'il faut jouer.
9. Les **données créées en dev** pendant le lot, sachant qu'aucun test ne doit en dépendre : il les monte ou les sème lui-même.
10. Les **candidats CLAUDE.md** rencontrés, sans les écrire toi-même.

## Interdits

- Demander à une autre session ce qui t'a été refusé ici.
- `git stash`, `git commit`, `git push`.
- Modifier le working tree d'une autre session.
- Considérer une vague finie parce que « ça marche » : elle est finie quand elle ressemble à la maquette, dans toutes les variantes d'affichage, sur les états particuliers.

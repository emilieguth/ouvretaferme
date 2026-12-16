# Codeur, annexe : les tests

Annexe du skill `codeur` (`SKILL.md` du même dossier), qui dit quand la lire, dans « Les annexes ».

## Écrire un test

- **Un test monte sa donnée, il ne l'emprunte pas à la dev.** La base de dev est une copie de production rechargée par des commandes mysql : une restauration remplace, elle ne fusionne pas, donc tout ce que tu y crées disparaît au prochain rechargement. Si tu as dû créer une donnée en dev pour que ton test passe, ce test est écrit pour ne plus jamais passer : monte-la dans le test (`Lib::create()`, fixtures de `setUp()`, transaction annulée en `tearDown()`). Emprunter une ligne de production reste possible quand la monter coûterait plus que ce que le test prouve, et alors deux choses sont dues : la constante dit **ce que la ligne doit être** et pas seulement son numéro, et le test **prouve qu'elle est là avant de s'en servir**, en échouant par une phrase qui nomme le cas introuvable plutôt qu'en plantant sur une clé absente. Modèle : `product/ProductVariant:3759`. Le mécanisme, les compteurs et les commandes sont dans `.claude/skills/relecteur/tests.md`, section « D'où vient la donnée d'un test ».
- **Un cas qui s'arrête faute de décor échoue, il ne passe pas.** La garde s'écrit `if($this->assertDecorPresent(<ce qui doit être vrai>, '<ce que le cas attend>') === FALSE) { return; }` (`framework/core/Test.php`), jamais `assertPass(); return;` ni un `return` nu : un cas qui passe sans rien vérifier ne se distingue pas d'un cas qui marche. `base/structure/test/DecorGuardSentinel.t.php` refuse les deux formes.
- **Un test passe sur une base neuve, puis au lancement suivant.** C'est l'idempotence qui compte ici : la base de dev est rechargée depuis la production sans prévenir, et un test qui attend une commande après le rechargement rougira à chaque fois.
  - **Aucun semis à rejouer à la main.** Le décor se monte dans la transaction de la méthode (`setUp()`, `tearDown()`). Ce qui ne peut pas y vivre se sème dans `init()` : une écriture qui valide la transaction (`StructureLib::create()` émet un `CREATE DATABASE`), ou un décor commun à toutes les méthodes, que le premier `tearDown()` effacerait (`rollBack()` annule tout, sans savepoint : `framework/core/Module.php`).
  - **Un semis est rejouable** : il retrouve ses lignes par un nom qu'il pose, jamais par un identifiant qui change à chaque base ; il crée ce qui manque et remet d'aplomb ce qui a dérivé ; il passe par les `Lib` comme le produit, une écriture directe ne posant que l'état que le produit refuse de fabriquer, en le disant. Des fichiers qui partagent un décor héritent d'une classe abstraite de `test/`, que l'exécuteur saute. Modèle : `structure/test/CommunityFixture.t.php`.
  - **Un semis laisse des mémoïsations statiques dans le processus du test** (`Structure::$eCommunity`, `MemberLib::$cMemberOnline`), que les méthodes lisent ensuite comme si elles venaient de la base. Les vider après le semis. Le défaut ne se voit qu'au lancement qui sème, jamais au suivant.
  - **Un semis refusé ne sort pas de `init()`** : l'exception y interrompt le fichier, qui sort en une seule ligne `Missing fixture` sans qu'aucune de ses méthodes soit jouée, et ce qui ne lit que les échecs le prend alors pour vert ou pour non exécuté. Garder la raison et la rendre en échec nommé dans chaque méthode.
  - **Prouver les deux chemins avant de livrer** : le lancement qui sème, sur une base sans le décor (ou après en avoir retiré par SQL les lignes semées, jamais une ligne de production), puis le lancement suivant, qui retrouve. Un test qui ne passe qu'au second lancement n'est pas idempotent.
  - Une ligne de production que le décor doit retoucher (un rôle, une visibilité) se retouche dans le semis ou dans la transaction, jamais à la main en dev, et le semis dit pourquoi aucune ligne semée ne peut la remplacer.
  - **Un utilisateur dont le test n'exige rien de réel est fictif** : semé par `UserLib::create()`, retrouvé par une adresse en `example.org`, domaine réservé où aucun envoi du produit n'est délivré. Un compte réel peut être supprimé, ou rejoindre la ferme que le test exige qu'il ignore. Modèle : `seedUserOther()` dans `structure/test/CommunityFixture.t.php`.

## Ce que ton diff rend faux dans un test

- **Ce que ton diff rend faux dans un test, tu le mets à jour dans le même diff** :
  - une migration `doNN` nouvelle rend `data/MigrationIdempotent` rouge par construction : sa couverture
    fait partie de la migration ;
  - une liste figée (`KNOWN_DIVERGENCES` de `preaccounting/ReconcilePayment`, `CUSTOMER_COLUMNS`, les
    déclarations d'un test-sentinelle) que ta correction change se met à jour avec la raison du
    changement, jamais vidée pour faire passer ;
  - un test-sentinelle qui nomme ton cas n'est pas un obstacle : c'est la liste de ce qu'il te reste à
    faire.

## Une contre-épreuve se joue dans une copie du dépôt

- **Une contre-épreuve se joue dans une copie du dépôt, jamais dans l'arbre de travail.** Casser le code
  exprès pour voir un test rougir, ou retirer son diff le temps d'un test, laisse le fichier muté sous
  les yeux de toutes les fenêtres qui lisent l'arbre, et la remise à l'octet écrase ce qu'un pair y a
  écrit entre-temps : `cmp` prouve que le fichier est revenu, pas que personne ne l'a lu ni écrit
  pendant la mutation.

## Le décor partagé des tests

- **Le décor des tests ne se garnit pas à la main, même pour voir un écran.** Les structures de `StructureSetting::FIXTURE_STRUCTURES` et les comptes de `FixtureLib::USERS` se lisent, et s'écrivent dans la transaction d'un test seulement : une donnée semée pour de bon y fait rougir les tests des autres chantiers (`base/structure/CLAUDE.md`, qui ne se charge qu'à la lecture d'un fichier du package). Un écran de recette se garnit dans une structure créée pour elle, par le script de décor du lot (skill `recette`, « Faire », étape 3) ; ce qui manque durablement au décor se déclare dans `FixtureLib::DECOR`.
- **Les structures de référence des tests (7, 3994) sont du code partagé.** Y créer une donnée (tête de
  famille, partenaire PDP, exercice, déclaration) change ce que les tests des autres empruntent. Soit tu la
  crées dans la transaction de ton test, soit tu rejoues les paquets qui empruntent cette structure
  (`git grep --untracked -lE "STRUCTURE = 7|whereId\(7\)" -- '*.t.php'`) et tu signales l'effet dans ta
  livraison.
- **Un test qui emprunte la dev et rougit parce que la dev a bougé se répare en montant sa donnée**, pas
  en changeant la dev pour lui. Modèles : `product/test/OfferWeb.t.php` (tête de groupe posée par le
  test), `pdp/test/AddressDistinct.t.php` (partenaire lu comme le code le lit).

# block

Complète le `CLAUDE.md` racine, chargé à la lecture d'un fichier d'ici.

## Le moteur ne connaît ni les usages ni les types

Un bloc appartient à un **usage** (`owner`, `<package>-<usage>`, comme les leçons de `learning`) et
à un objet de cet usage (`reference`, l'id de la leçon). Il a un **type** (`type`, `<package>-<type>`,
comme le texte, `block-text`, que le moteur porte). Les deux valeurs se résolvent par leur premier
segment, le nom du package (`BlockSetting::resolve()`), comme les types de `base/notification` :

- `\<package>\BlockOwnerLib` : les usages que le package déclare (`getOwners()`), les types de
  chacun dans l'ordre du menu (`getTypes()`), qu'un observateur complète par objet
  (`getTypesByOwner()`), ceux qu'il pose une fois par objet au premier niveau sans les proposer
  (`getTypesPlaced()`, refusés en second et à la copie par `Block::type.placed`), l'objet qui porte les blocs (`getOwner()`), ses droits (`canRead()`,
  `canWrite()`, `acceptWrite()`), les options d'éditeur des types du moteur (`getEditorOptions()`)
  et la date de l'objet après chaque écriture (`touch()`).
- `\<package>\BlockOwnerUi` : les mots de l'usage dans l'éditeur (`getPlanTitle()`).
- `\<package>\BlockTypeLib` : ce qu'un type écrit (`getProperties*()`), ses enfants
  (`getChildren*()`), ses variantes, fixées au « + », ou non (`isVariantFixed()`,
  `BlockLib::getChoices()`), ses options d'éditeur, la forme de son réglage
  (`castSettings()`), et s'il n'a rien à montrer (`isEmpty()`). Les refus de
  `AlertUi::ERRORS_BY_TYPE` se disent dans son `AlertUi`, sous la même clé.
- `\<package>\BlockTypeUi` : le nom, l'icône, sa ligne de tuile (`getDescription()`), le rendu de
  lecture et le champ d'édition d'un type.

Il n'y a ni registre ni table : ajouter un usage ou un type, c'est écrire sa paire et la déclarer dans
`test/BlockTypeSentinel.t.php` (un type ajouté par un observateur se déclare chez lui), qui nomme
toute paire incomplète, tout usage ou type non déclaré, et tout nom d'usage ou de type d'un autre
package écrit dans les fichiers du moteur. **Un `match` sur un usage ou un type d'un autre package,
dans un fichier d'ici, est un défaut**, même s'il marche.

## Ce qu'il faut savoir avant d'y toucher

- **Un usage vit dans la base commune.** `reference` n'est unique que dans une base : un usage dont
  l'objet vivrait dans une base `structure_<id>` rendrait une même référence ambiguë d'une structure à
  l'autre. La sentinelle refuse un usage dont le package est dans `StructureSetting::getPackages()`.
- **Un objet sans bloc s'ouvre sur le choix de son premier bloc**, toujours rendu, masqué par PHP.
  **Un bloc à écrire de premier niveau a un « + » au-dessus, un au-dessous** (`BlockEditor.insert()`)
  **et « Annuler »**, qui emporte le sien.
- **L'arbre a plusieurs niveaux** (`buildTree()`). Un parent admet sa liste fixe (`getChildren()`) ou,
  selon `getChildrenScope()`, les contenus ou aussi les conteneurs de l'objet ; `getTypesByParent()` est
  le seul point d'admission. Toute transaction commence par `lockObject()` (`BlockLockSentinel`).
- **Les rangs sont contigus à partir de 0**, par fratrie : l'objet et le parent (`whereSiblings`).
  `BlockLib` décale les suivants à la création et à la suppression, dans la même transaction. Les
  flèches passent par `incrementPosition()`, borné à ±1 ; le plan par `updateTree()`, qui refuse un
  arbre périmé ; « Déplacer vers » par `move()`.
- **Toute écriture de bloc date l'objet** par le `touch()` de l'usage, sauf la copie et la
  suppression d'un objet entier (`duplicateByOwnerAndReference()`, `deleteByOwnerAndReference()`),
  qui tournent dans l'écriture de l'objet, et la reprise (`convertToContainers()`).
- **`media` porte une image** (`MediaLib::saveElement()`), **`url` une adresse web**, celle d'une
  vidéo (`BlockSetting::getVideoSource()`) ou d'un bouton.
- **La copie de démonstration n'emporte pas les blocs** (`block` dans `DemoLib::COPY_PACKAGE_EXCLUDE`,
  `base/structure/lib/Demo.l.php`) : la table n'a pas de colonne `structure`, et `learning`, son
  seul usage, n'est pas copié non plus.
- **La lecture et l'édition espacent les blocs par la même liste** : `BlockUi::render()` et
  `BlockUi::getEditor()` posent tous deux `.block-list` et chargent `read.css`, qui met 1 rem entre
  deux blocs et retire les marges basses que les composants portent ailleurs. L'éditeur porte cet
  écart à 1,5 rem, jamais moins de 24 px (`--block-gap`, `block.css`), pour loger son « + ».
  La lecture ne charge ni `block.css` ni `block.js`, que charge `getEditor()`.
- **Un parent peut plafonner ses enfants** (`BlockTypeLib::getChildrenMax()`, quatre chiffres sous un
  bloc de chiffres clés). `BlockLib::isFull()` en décide, et `Block::type.full` refuse l'enfant de
  trop à la création comme à la copie : le « + » et Dupliquer disparaissent de l'écran, mais le POST
  reste contournable.

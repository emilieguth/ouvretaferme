# UI, annexe : les conventions de l'interface

Annexe du skill `ui` (`.claude/skills/ui/SKILL.md`), qui dit quand la lire. Elle porte les conventions d'un écran : gestes et icônes, couleurs et états, tableaux et montants, formulaires et panneaux, espacements entre blocs, hiérarchie, tailles de texte, vocabulaire. Elle se lit en entier dès qu'une planche ou un diff touche un écran (`.u.php`, `.v.php`), un composant de la page design system ou un libellé.

## Conventions de l'interface

Ce que l'utilisateur redresse à chaque fois qu'on l'oublie. Aucune n'est dérivable du code ; chacune
a coûté au moins un aller-retour.

**Une convention nomme sa démonstration sur la page design system**, entre accents graves : la
classe `util-*` ou `badge-*` qui la porte quand elle parle d'un composant, une ancre
`#convention-<nom>` posée dans le balisage de la page quand elle parle d'un comportement, qui se
montre par un avant et un après. Une convention qu'on ne peut regarder nulle part se relit comme une
opinion. Une convention nouvelle arrive donc avec sa démonstration, dans le même lot, et celles qui
n'en ont pas encore sont déclarées, en nombre qui ne peut que baisser :
`dev/test package=design file=ConventionDemonstrationSentinel`.

Un retour qui énonce une convention s'écrit le jour même dans cette section et sur la
fiche du composant qu'il touche, avec le compte de ses usages réels, cité avec sa commande : une
convention restée dans un dossier de chantier n'atteint que ce chantier, et le suivant la redécouvre
en recette (piste 3 des retours d'interface, retenue le 2026-09-30).

- **Une valeur figée est du texte, jamais un contrôle désactivé** (démonstration `#convention-valeur-figee`).
- **Un réglage qu'on n'a pas le droit de changer reste un interrupteur, verrouillé** (démonstration `#convention-reglage-verrouille`) : pas un texte,
  pas une pastille, pas un interrupteur inerte, et jamais masqué à qui voit l'écran. `TextUi::switch()`
  avec `disabled` garde les deux libellés et la largeur, retire les attributs d'action, et la raison
  s'écrit sous lui par `\util\FormUi::info()` (tranché le 2026-09-11, raison sortie du `title` le
  2026-10-04).
- **Une page à onglets garde en titre le nom de sa rubrique**, celui du menu qui y mène, quel que
  soit l'onglet ouvert, et **chaque compteur va dans son onglet**, jamais dans le titre. Un titre qui suit l'onglet change sous les yeux à chaque
  bascule et ne dit plus où l'on est, et un compteur au titre ne compte qu'un des onglets.
  Démonstration : `#convention-titre-rubrique`. Pas de sentinelle : la vue qui pose les onglets
  n'est pas toujours celle qui rend l'en-tête.
- **Deux compteurs visibles en même temps s'additionnent** (démonstration
  `#convention-compteurs-additionnes`). Chaque compteur compte ce qui reste à faire, et deux
  compteurs posés sur le même écran font exactement le troisième qui les couvre : 4 pour la journée
  et 23 pour le reste font 27 interventions. Un total qui ne tombe pas juste fait douter de tous les
  chiffres de l'écran. Modèle : le compteur `getCounter()` de `production/planning/ui/TaskYear.u.php:177`.
- **Aucun attribut `title`**. Une info-bulle ne s'affiche qu'au survol d'une souris,
  donc ce qu'elle porte manque à qui tient l'écran au doigt. Un contrôle neuf se nomme par un
  libellé visible. **Retirer un `title` existant ne fait rien écrire à côté de l'icône qui le
  portait** : l'écran reste celui d'avant, le title en moins. Ce que le title disait seul, et que l'écran ne dit nulle
  part ailleurs, s'en va avec lui, et le code qui ne servait qu'à l'écrire aussi. Démonstration : `#convention-sans-title`.
  L'existant est déclaré par fichier et ne peut que baisser :
  `dev/test package=design file=TitleAttributeSentinel`, qui ne voit ni un `attr('title', …)` ni
  un `'title' =>` passé dans un tableau d'attributs, laissés à la relecture.
- **Un même geste porte la même icône dans tout le produit** (tranché par V-Dashboard sous
  mandat le 2026-10-05). Un outil qui ouvre dans un autre onglet une page que voit le
  public porte `box-arrow-up-right`, comme
  `framework/util/ui/Text.u.php:67` ; `link-45deg` reste au lien entre deux données (une valeur
  qui en suit une autre, l'ancre d'un titre de documentation). Un PDF porte `file-pdf`, et
  `file-earmark-*` reste aux tables qui donnent une icône à chaque type de fichier. Deux icônes
  pour un même geste font croire à deux gestes. Avant de donner une icône à un geste, compter
  celles que le dépôt lui donne déjà (`git grep -ohE "icon\('<motif>'" -- '*.php' | sort | uniq -c`,
  par exemple `<motif>` = `[a-z0-9-]*pdf[a-z0-9-]*`). Démonstration : `#convention-icone-outil`.
  L'icône du PDF est tenue par `dev/test package=design file=PdfIconSentinel`, qui déclare les
  tables de types de fichier avec leur raison. L'icône des pages publiques n'a pas de sentinelle :
  ce qu'un lien ouvre, page publique ou donnée voisine, se lit dans son sens et non dans sa forme.
- **« Barre de boutons », dans une demande, désigne `util-gestures-bar`** (démonstration
  `#design-gesturesBar`), rendue par
  `\main\DesignUi::getGesturesBar()` (`main/main/ui/Design.u.php:5013`) : la ligne de boutons en
  tête d'écran, comme celle du Plan de culture (Assoler, recherche, Organiser l'espace, Affichage,
  PDF). Ce n'est ni un rail `util-segments`, ni une rangée `util-chips`. Un mot d'interface qu'une
  demande emploie se rapporte au composant que la page design system nomme ainsi, jamais à celui
  que sa forme évoque.
- **Un geste neuf porte un mot** (démonstration `#convention-geste-neuf-mot`). Une icône seule ne
  vaut que pour un geste que le produit nomme déjà ailleurs et que l'utilisateur reconnaît ; un geste
  qu'il rencontre pour la première fois s'écrit, « Aujourd'hui » plutôt qu'un soleil. Modèle :
  le bouton `planning-detail-time-nav-today` de `production/planning/ui/TaskDetail.u.php`.
- **Un état se marque par le fond, jamais par la bordure** (démonstration `#convention-etat-fond`) : une bordure qui apparaît décale tout ce
  qui est autour. Sélectionné bat survol : une sélection active neutralise le survol
  des voisins. Une action qui échoue ne coûte pas l'état de sélection.
- **Un rang qui s'ouvre entier ne souligne jamais son lien au survol**, le survol du rang suffit
.
  Le lien qui le couvre par un `::after` étendu porte `util-link-cover`, et la feuille de l'écran nomme
  `a.util-link-cover::after` pour poser l'étendue, sous `@media not all and (min-width: 768px)`. Le souligné ne tombe que là
  où le lien couvre son rang : au-dessus, le lien redevient ordinaire et se souligne. Démonstration : `a.util-link-cover`, section des
  tableaux. Contrôle : `main/design/test/LinkCoverSentinel.t.php`.
- **Un geste qui insère ou ajoute est visible au repos** (démonstration `#convention-insertion-visible`) : ni derrière un survol, ni derrière
  l'ouverture d'un élément voisin. À la
  souris comme au doigt, le « + » est permanent. Un survol reste bon
  pour accentuer, jamais pour révéler le seul moyen d'agir.
- **Le gris atténué veut dire « inactif »** (démonstration `#convention-gris-inactif`) : jamais sur du contenu cliquable. Sur une
  carte, le gris veut dire « aucune donnée ».
- **L'orange et le rouge sont réservés aux alertes**, et au geste qui dit « Supprimer » en toutes
  lettres. Une étape à faire, un état à venir portent la
  teinte de leur section (`util-card-accent-todo` pour une étape à faire, `util-card-accent-info`
  pour ce qui est à venir, `badge badge-info`), jamais `warning`
  ni `danger`. Un message ou un bloc qui demande un geste, une valeur à compléter ou un réglage à
  faire prend `util-todo` ou `util-block-todo`, sauf une liste vide, qui prend `util-block-empty`,
  et jamais `util-warning`, `util-danger` ni leurs blocs, qui disent un risque ou une faute. Le
  bouton qu'on y pose est un `btn` sans variante dans un
  `util-block-todo`, dont il prend la teinte, et `btn-outline-primary` dans un `util-todo` d'une
  ligne, où un `btn` nu se lirait comme du texte. `btn-todo` reste aux tâches de production. Un
  bouton qui existait garde sa variante, sauf si elle devient illisible dans le bloc. Une action dangereuse se
  signale par `data-confirm`, et dans un menu par un `dropdown-divider` avant elle, pas par du
  rouge, sauf dans deux cas. Le bouton qui dit « Supprimer » en toutes lettres est un contour
  rouge, `btn-outline-danger`, toujours avec `data-confirm`. Parmi les portes d'un deck, le geste
  prend `btn-danger-light` (ci-dessous, « Plein ou contour »), même quand il dit « Supprimer ». La
  corbeille en icône seule d'une ligne de tableau reste en `btn btn-only-icon btn-sm
  btn-outline-primary` avec `data-confirm`, et le rouge plein n'y figure jamais. La croix qui
  retire une ligne saisie d'un formulaire, sans rien détruire en base, garde
  `btn btn-only-icon btn-outline-danger btn-sm`, sauf dans un tableau dont une autre croix
  supprime une ligne enregistrée : le geste y garde une seule forme, `btn-outline-primary`.
  Contrôle :
  `main/design/test/AlertOutlineSentinel.t.php`.
- **Une couleur dérivée se calcule en `color-mix()` depuis un token** (démonstration `#convention-couleur-derivee`), jamais en hexadécimal écrit.
  Les états de survol prennent `--primary`, pas `--secondary`.
- **Les montants s'alignent à droite, et la variation va dans sa propre colonne** pour ne pas casser
  cet alignement. Une valeur et son unité restent ensemble (`util-unit`).
- **L'unité d'une colonne de montants s'écrit une fois, dans son en-tête, à droite comme ses
  valeurs** (démonstration `#convention-unite-en-tete`) : « Montant (€) » en `text-end`, et des
  cellules sans symbole. Modèle : l'en-tête `Montant` de `accounting/overview/ui/Sig.u.php:57`.
  Sous un en-tête de groupe qui ne coiffe que des montants, l'unité se pose une fois sur le groupe
  et pas sur chaque sous-colonne ; un groupe qui mêle montants et autres valeurs la laisse sur ses
  seules colonnes de montant. Modèle : « Amortissements économiques (€) » de
  `accounting/asset/ui/Amortization.u.php:1065`.
- **Une valeur que le groupe rend identique sur tous ses rangs remonte en tête du groupe**
  (`util-table-group`), et la ligne ne la répète pas : le retard commun aux échéances d'une même
  date, le contrat et le producteur d'un groupe de contrat. Ce qui découle de ce qui fait le groupe vaut pour tous ses
  rangs, et le redire sur chacun fait lire la même chose à chaque ligne avant la valeur qui change.
  C'est la règle de l'unité dans son en-tête, à l'échelle du groupe, et la colonne qui sert de
  groupe en est un cas (`mobile.md`, règle 3). Le Combien (la valeur qui se
  totalise, `mobile.md`, règle 1) reste sur ses rangs, dont le groupe
  peut porter le total. Modèle : le titre « En retard » de la fiche `listStates`, qui porte l'état
  commun à ses rangs, `main/design/ui/Design.u.php`. Contrôle sur la capture : dans un
  groupe de deux rangs ou plus, aucune colonne dont la valeur découle de ce qui fait le groupe ne
  la montre sur chacun de ses rangs. Deux rangs qui partagent une valeur par hasard, la même date
  dans un groupe d'état par exemple, ne sont pas en faute. Pas de sentinelle : qu'une valeur
  découle du groupe est un sens, pas une forme.
- **Pas de sélecteur de valeur dans une cellule de tableau** (démonstration `#convention-tableau-sans-selecteur`). Les actions sur **une
  sélection** vont sous le tableau, pas dans une cellule qu'elles agrandiraient. Le geste
  d'**une ligne** (modifier, retirer) est une roue au bout de la ligne, `btn-color-primary` avec sa flèche `dropdown-toggle`, comme
  `product/ui/Product.u.php:746` et `selling/ui/Customer.u.php:368`. Tout tableau porte un en-tête.
  Seul cas admis dans une cellule : une note en étoiles posée d'un geste sur la ligne, sans autre
  champ, par `\main\DesignUi::getRatingField()` avec `small: TRUE` (`util-rating-input-sm`), qui ne
  hausse pas la ligne au bureau. Une note qui peut revenir à vide prend `clearable: TRUE`, la croix
  `util-rating-clear` du socle, jamais une croix du package (décidé le 2026-11-12).
  Pas de filets verticaux, sauf celui d'un groupe de colonnes, `util-table-group-rule`.
- **Une cellule de tableau porte une valeur et au plus une ligne secondaire** (démonstration
  `#convention-cellule-une-ligne`). La règle vaut pour une donnée présentée en liste ou en tableau : un `<td>`, une
  cellule d'`util-table-row`, une rangée d'`util-deck-row`, un item d'autocomplétion. Elle ne vaut ni
  pour une page publique, ni pour un document remis à un tiers (facture, PDF), ni pour une scène, ni pour un écran de geste en cours comme une vente en
  caisse.
  - La valeur est ce que la colonne annonce. Un composant qui se rend en plusieurs lignes (la boîte
    de règlement d'une facture) compte pour une valeur. Une liste de même nature (les envois d'une
    facture, les séries d'une variété) aussi, jusqu'à trois éléments : au-delà, la cellule en
    donne le nombre et le détail les liste. La ligne secondaire, en
    `util-annotation`, la précise (catégorie, nombre de ventes). Comptent aussi comme elle un badge
    d'état posé sur sa propre ligne et le lien vers la pièce qui fonde la valeur. Deux preuves se
    fusionnent en une ligne ; un badge et une annotation d'état aussi, ou l'un passe en icône. Une
    liste d'objets de même nature n'est pas un paragraphe.
  - Le reste prend une autre forme : une colonne quand toutes les lignes l'ont, une
    pastille (règle des états, plus haut) ou une icône quand c'est un état, le détail de l'objet quand c'est du contexte. Une
    colonne ajoutée se juge aussi à 360.
  - **Ce qui reste visible sans clic** : les gestes, les alertes, les échéances (une date qui appelle
    un geste) et ce que l'utilisateur de l'écran vient y décider. Le reste passe au détail sans
    compter comme une perte, si ce détail s'atteint en un geste depuis la ligne ; un pli que
    l'utilisateur ouvre lui-même vaut ce détail. Sans détail, l'information peut se retirer, sauf ce
    qu'un humain a saisi (un motif libre, une précision), qui se plie et ne se retire jamais.
  - Une valeur trop longue se coupe sur sa ligne par `util-text-ellipsis`, sans `title` : le texte
    entier se lit sur la fiche, que le nom de la ligne ouvre. Le nom, en `td-fill`, prend la place
    que les autres colonnes laissent, jamais moins que `--cell-fill-min-width`, et c'est lui qui se
    coupe : un tableau qui a une colonne `td-fill` ne coupe pas d'autre valeur à côté d'elle. Sans
    `td-fill`, une valeur d'appoint coupée prend la place de sa colonne, jamais moins que
    `--cell-ellipsis-min-width` (`reboot.css`). Une valeur courte qui ne se lit qu'entière, un numéro de téléphone, reste en
    `util-unit`. Modèle : `InvoiceUi::getList()`
    (`commercialisation/selling/ui/Invoice.u.php`).
  - Contrôle : `.claude/recette/cells.js`, collée dans `javascript_tool` sur chaque iframe de
    `widths.js`, plis fermés, bornée aux écrans du lot. Elle nomme chaque cellule à plus de deux
    blocs ou de deux lignes rendues, avec la hauteur de son rang, et un « rien » ne compte qu'après
    un lancement avec `cellsWitness = true`. Une pile de gestes ou un composant qu'elle nomme se
    juge à l'œil. Pas de sentinelle : le nombre de lignes d'une cellule dépend de la donnée et de la
    largeur, pas du source, et ce qui sépare une valeur de son contexte est un sens. Elle ne lit ni
    `util-deck-row` ni l'autocomplétion, qui se comptent à l'œil. L'existant ne se redresse pas en
    passant.
- **On ajoute à une liste par un bouton à droite de son titre, qui ouvre un panneau**, jamais par un
  formulaire posé sous la liste. La forme est celle de
  `learning/ui/Theme.u.php:90` : `util-title`, compteur, `btn-outline-primary` avec `plus-circle`,
  et un `create()` qui rend un `\Panel`, forme majoritaire du dépôt. Seule exception, qui n'est
  pas une liste : l'écran encore vide, qui invite à créer le premier élément
  (`shop/ui/ShopManage.u.php:279`, `series/ui/Series.u.php:1011`).
  **Une `util-table` dont un élément se saisit en un à trois champs qui tiennent dans ses colonnes
  s'ajoute par sa dernière ligne**, `util-table-add`, qui s'ouvre sur place en ligne de saisie ou en
  liste à choisir, sans panneau. Dès qu'un champ
  ne tient plus dans les colonnes, le bouton à droite du titre et son panneau reviennent. Modèle :
  `production/planning/ui/TaskDetail.u.php`, `getHarvestEntry()` et `getPeopleAdd()`.
- **Les boutons d'un panneau vont dans son corps, sous le dernier champ** (démonstration `#convention-boutons-panneau`), en
  `$form->group(content: $form->submit(…))` comme `base/hr/ui/Absence.u.php`. Le pied
  (`footer:` de `\Panel`) ne sert qu'à un panneau qu'on sait long d'habitude, une liste à parcourir
  avant d'envoyer, pour que le bouton reste à portée sans défiler (`selling/ui/Item.u.php:879`).
  Un panneau court qui pose son bouton au pied l'éloigne du formulaire, qu'il sépare d'un vide
.
  Les « Supprimer » au pied des panneaux courts du dépôt sont une exception tolérée, qu'on ne
  reproduit pas.
- **Un titre ou un bouton ne se colle jamais au cadre qui le précède** (démonstration `#convention-titre-decolle`). Les titres du dépôt n'ont pas de marge haute : l'écart qui les détache
  du bloc d'avant vient de leur conteneur (règle suivante), jamais d'une marge posée sur le titre. La sonde
  `.claude/recette/spacing.js` le mesure à chaque largeur (protocole, « Contrôle visuel dans Chrome »).
- **L'écart entre deux blocs voisins appartient à leur conteneur, jamais au bloc.** Hors d'un
  formulaire, les blocs se posent dans un `util-stack`, et `util-stack-xs` resserre
  (`.util-stack` à `main/main/static/css/component.css:20899` ; modèle, le `util-stack util-stack-xs` de
  `community/exploration/ui/Itinerary.u.php:652`).
  Dans un formulaire, chaque bloc est un `$form->group()`, dont le `form-group` porte l'écart. Un groupe
  sans libellé, un bouton, une note ou l'envoi, reçoit de `FormUi::group()` la classe `form-group-plain`,
  qui le détache du groupe d'avant (`group()` à `framework/util/ui/Form.u.php:163`, la règle `div.form-group-plain` à
  `framework/util/static/css/form.css:859`) ;
  elle ne se pose jamais à la main, et un groupe qui continue le champ du dessus prend `nested: TRUE`. Un bloc ne
  pose aucune marge verticale (`mt-*`, `mb-*`, `my-*`) sur ses bords : chaque session règle sinon l'écart
  du bloc qu'elle écrit sans voir celui du voisin, et les deux s'additionnent à celui du conteneur. Vaut
  pour un écran neuf et pour un bloc qu'on réécrit ; l'existant ne se reprend pas en passant
. Un bloc neuf qui s'insère dans une suite
  dont chaque bloc pose encore sa marge prend la forme de ses voisins : seul dans un `util-stack`, il
  s'écarte d'eux autrement qu'ils ne s'écartent entre eux. La suite passe au conteneur d'un seul geste,
  tous ses blocs ensemble, ou pas du tout.
- **Aérer, sur tout l'écran et pas seulement sous les titres.** (démonstration `#convention-aerer`) Deux blocs voisins, deux cartes
  d'une grille, une rangée de boutons et ce qui la précède sont séparés par l'espacement des
  composants du design system, jamais par zéro ni par une marge inventée. L'écart vient du conteneur
  (règle précédente) ou de la marge d'un composant ; un écart qu'on ne sait pas nommer par l'un d'eux
  ni par un pas de l'échelle (`var(--space-md)`, `css.md`, Espacements) est un défaut.
- **Une section de page pose son titre au-dessus du bloc et son contenu dans un `util-block`**
  (démonstration `#convention-section-bloc`). Vaut pour un écran neuf et pour une section qu'on
  réécrit ; l'existant ne se reprend pas en passant. Exception nommée : la fiche publique d'une
  ferme, `forum\FarmUi::get()`, pose ses ateliers et sa section « Dans la communauté » sans
  `util-block`, pour une page moins massive, et son docblock le dit.
- **Aligner.** (démonstration `#convention-aligner`) Un texte se centre verticalement sur ce qui l'accompagne dans sa rangée : l'icône,
  la vignette, la case, la hauteur de la cellule. Les colonnes d'un tableau partagent leur
  alignement d'une ligne à l'autre, et des blocs posés côte à côte partagent leur bord haut.
  Contrôle : sur la capture, tirer une ligne horizontale par le milieu de chaque rangée et une
  verticale par chaque bord de colonne. Tout ce qui les manque de quelques pixels est à corriger.
- **Rien ne prend plus de place qu'il ne rapporte.** (démonstration `#convention-place`) Un élément qui redit ce que l'écran montre déjà
  (le nom de la structure sur son propre espace, une coche qui confirme ce qu'on vient de faire, un
  bandeau qui répète le titre) s'en va. Une zone qui pousse le contenu principal sous la ligne de
  flottaison se réduit ou se replie.
- **Le libellé et son champ sur une même ligne** (démonstration `#convention-libelle-en-ligne`) quand la largeur le permet et que le formulaire a
  peu de champs. Un formulaire d'un seul champ se pose directement dans l'écran, en ligne, plutôt
  que derrière un bouton qui ouvre un panneau. L'ajout d'un élément à une liste n'est pas concerné :
  il suit la règle de l'ajout à une liste (ci-dessus).
- **Un formulaire réduit à un champ long se monte en `columns 1`** (démonstration
  `#convention-champ-long-seul`), à l'ajout comme à la modification : la colonne de libellé de
  `columns 2`, le défaut (`'columns' => 2`, `framework/util/ui/Form.u.php:40`), laisse un tiers vide à gauche d'une
  zone de texte qui a besoin de toute la largeur. Modèle : `['columns' => 1]` de `accounting/bank/ui/Annotation.u.php:250`.
- **Sous un champ, seulement la consigne de saisie, et le cadre sous le libellé**. Le format, l'unité, ce qu'un vide veut dire
  restent sous le champ, en `$d->after`. À quoi sert le champ, où sa valeur se lira, ce qu'elle
  entraîne montent sous le libellé, en `$d->labelAfter` du describer. Les deux passent par
  `\util\FormUi::info()`. Contrôle : relire chaque `$d->after` du describer qu'on écrit ; un texte
  qui se comprend avant de toucher au champ est un cadre. Modèles :
  `accounting/cash/ui/Register.u.php:877` pour le cadre, `accounting/asset/ui/Asset.u.php:1641` pour
  la consigne. Démonstration : `#convention-label-after`. Pas de sentinelle, une consigne et un
  cadre se séparant par le sens. L'existant ne se redresse pas en passant
  (`git grep -n 'd->after = \\util\\FormUi::info' origin/main -- '*.u.php' | wc -l` rend 140).
- **Un booléen de formulaire se rend en oui / non, jamais en case à cocher seule**.
  `$d->field = 'yesNo'` au describer, ou `$form->yesNo()` hors describer : sans `field`,
  `dynamicField()` rend une propriété `bool` en case à cocher (`$type === 'bool'` en
  `framework/util/ui/Form.u.php:1031`).
  Une liste à choix multiples (`checkboxes()`) n'est pas visée, ni l'interrupteur d'un réglage
  appliqué tout de suite. Un champ qui n'a de sens que sur oui porte `field-toggle`, dans un
  formulaire `field-toggle-wrapper` qui ne porte qu'un oui / non : un seul non du conteneur masque
  tous ses `field-toggle`. Modèle : `commercialisation/shop/ui/Shop.u.php:1447`. Démonstration :
  `#convention-yes-no`. Contrôle : `dev/test package=design file=BooleanFieldSentinel`, qui lit
  les champs dynamiques. Une case posée à la main (`$form->checkbox('nom')`) lui échappe : un
  booléen du schéma y passe au oui / non, et la décision ne tranche pas le consentement, le filtre
  de recherche ni la sélection de lignes, qui ne se redressent pas en passant.
- **Dans une barre d'étapes, un segment clair veut dire que l'étape est enregistrée**. Une étape quittée par « Passer cette étape » garde son segment et son nom
  gris, même derrière l'étape courante, et son nom reste le moyen d'y revenir (`is-skipped`, gris
  mais cliquable). C'est le balisage du segment qui choisit, dans
  `MainOnboarding.goTo()` (`main/main/static/js/onboarding.js`) : un segment qui porte
  `data-step` s'allume par position, un segment qui porte `data-onboarding-name` ne reçoit que
  `is-current` et garde le `is-done` que le serveur a rendu ou que le parcours pose quand l'étape
  s'enregistre, un segment sans attribut n'est pas touché. Un nom suit son segment. Contrôle :
  passer une étape puis avancer, son segment et son nom restent gris, et un clic sur le nom y
  ramène. Modèles : `base/structure/ui/CommunityStart.u.php` pour un parcours tenu par le script,
  `main/learning/ui/CourseStart.u.php:92` pour une barre rendue par le serveur.
  Démonstration : `#convention-step-done`. Pas de sentinelle, ce qui compte comme enregistré se
  décidant écran par écran. L'existant ne se redresse pas en passant, un parcours s'y rend dans son
  chantier
  (`git grep -n -A3 "onboarding-stepper" origin/main -- '*.u.php' ':!main/design' | grep -c 'data-step'`
  rend 3 barres allumées par position).
- **Un chiffre et son intitulé n'ont qu'une famille, `util-figure`**. `util-figures` range les tuiles, `util-figure-value` et `util-figure-label` portent
  le chiffre et son intitulé, `util-figure-variation` la variation, que `util-figure-variation-up`
  et `util-figure-variation-down` colorent selon le sens métier et non selon le signe. La famille
  `util-metric` est retirée, ses règles avec elle, et ne revient pas. Dans une `util-card`, le
  chiffre se pose en `util-figure-value` puis son intitulé, dans l'ordre de la tuile.
  Démonstration : `util-figure-variation`. Contrôle : `dev/test package=design
  file=FigureFamilySentinel`, qui refuse toute ligne qui la porte et ne lit que le PHP.
- **Une précision posée sous ou à côté d'une valeur est un `util-annotation`**, un détail, une
  date, un compte secondaire, jamais `font-sm color-muted` assemblé à la main. Les deux rendent la
  même taille, mais seul le composant porte l'interligne et la graisse qui le séparent du corps
  (`main/main/static/css/component.css`, `.util-annotation`). Démonstration : `util-annotation`.
  Contrôle : `dev/test package=design file=AnnotationSentinel`, qui ne lit que l'attribut
  `class` des `.u.php` et `.v.php` : un `<small class="color-muted">` lui échappe.
- **Pas de thème sombre, `util-block-dark` est un bloc isolé sur un écran clair**. Son contenu ne porte que du blanc et la couleur de marque, jamais une
  teinte d'univers : aucun jeton d'univers ne tient sur un fond sombre, et `util-domain` y passe au
  blanc (`main/main/static/css/component.css`, `.util-block-dark .util-domain`). Contrôle :
  `git grep -n "util-block-dark" origin/main -- '*.u.php'` rend les blocs sombres, dont aucun ne
  couvre un écran ni ne pose de classe d'univers dans son contenu. Démonstration :
  `util-block-dark`. Pas de sentinelle, « isolé » et « teinte d'univers » se jugeant sur l'écran
  rendu.
  **Une seule exception, la bande de nuit `util-band-night`** : une bande pleine largeur au
  pinceau, sombre, à encre blanche. Une seule par page, jamais pour dire un état. Elle se rend par
  `\main\DesignUi::getBrushedBand()`, jamais en markup écrit à la main. Sa couleur se lit dans
  `--band-night`, qui n'a pas de valeur par défaut et que l'écran pose sur sa section. Son encre
  reprend les jetons de `util-block-dark` par un sélecteur commun, sans valeur recopiée
  (`:is(.util-block-dark, .util-band-night)` en `component.css:13038`,
  `.util-band-night` en `component.css:20572`). Les
  contrastes du texte, du texte atténué, des liens, des gestes et du focus se mesurent sur la
  bande, à 4,5:1 au moins. Démonstration : la fiche util-band de `/design`.
- **Plein ou contour** (tranché le 2026-09-16) :
  - `btn-primary` (plein) est l'action qui fait avancer la zone : l'envoi d'un formulaire, l'action
    d'un `util-block-empty`, celle qui remplit l'écran. **Un seul plein par zone visible** : deux pleins
    côte à côte sont un défaut. Seule exception, des choix égaux qui sont le geste même de la page
    restent chacun plein, un par carte : un contour par choix ne laisse plus rien de plein là où le
    client doit agir (modèle : `BasketUi::getPayment()`,
    `commercialisation/shop/ui/Basket.u.php`) ;
  - `btn-outline-primary` pour toute autre action, dont celle à droite d'un titre de section
    (`util-title`, forme majoritaire du dépôt) et l'action d'appoint d'un état vide (importer, aide) ;
  - `btn-color-primary` pour la roue d'une ligne (ci-dessus). `btn-outline-brand` ne se pose plus
    (les emplois restants se rendent à `btn-outline-primary` quand on réécrit la ligne).
  - **Le geste à icône seule d'une ligne est en contour petit**, `btn btn-only-icon btn-sm
    btn-outline-primary`, jamais en plein (arbitré le 2026-11-01), hors la roue et la croix qui
    retire une ligne saisie, qui ont leur forme à elles (ci-dessus). Répété sur chaque ligne, un
    plein pèserait plus que l'action qui fait avancer la zone. **Une ligne n'a qu'une taille de
    gestes** : la roue et les autres gestes à icône de la même ligne prennent aussi `btn-sm`. Le
    geste éteint reste à sa place en `btn btn-only-icon btn-sm disabled`, sans couleur, pour que
    la colonne ne bouge pas, et porte à côté de lui, lisible sans survol, ce qui manque pour le
    rendre possible. Dans un menu, comme celui de la roue d'une ligne, le geste impossible n'a pas
    d'entrée, ni éteinte ni expliquée ; `dropdown-item disabled` est l'existant, retiré quand on
    reprend le menu. Démonstration : `#convention-geste-impossible`. Modèle de la place gardée :
    les flèches de rang, `rankArrows()` de `main/design/ui/Design.u.php`, présentées par la
    fiche `rank` à `main/design/ui/Design.u.php:2935`.
  - **Une porte de deck sort de cette règle** : dans
    `util-deck-band-doors`, le bouton est petit, `btn-sm`, en teinte claire, `btn-light`, ou
    `btn-<domaine>-light` quand la porte mène dans un domaine, jamais `btn-outline-primary`. Une
    porte n'a qu'une forme, taille et couleur ensemble (taille arbitrée le 2026-11-01). Le geste
    qui retire ou déconnecte y prend `btn-danger-light`, la même teinte claire en rouge, jamais
    `btn-outline-danger` (demandé le 2026-10-09). La page design system le montre
    (`#design-cards`), et la règle du contour, appliquée sans l'ouvrir, mène droit à la faute.
    Modèle : la porte `btn-commercialisation-light` de `commercialisation/amap/ui/ContractWaiting.u.php:39`.
    Contrôle sur les fichiers du lot :
    `grep -n -A12 "util-deck-band-doors" <fichiers du lot> | grep -c "btn-outline-primary\|btn-outline-danger"`
    rend 0. Il ne voit ni la taille ni une porte qu'un assistant construit ailleurs : chaque
    bande se suit jusqu'à ses boutons. Exceptions connues, où il rend 1 sans que le lot soit en
    faute : `base/structure/ui/StructureEducation.u.php`, à redresser quand on réécrit sa bande,
    et `main/design/ui/Design.u.php`, dont l'annotation des decks cite la classe.
  - Contrôle, à coller dans le verdict : `grep -rn "btn-primary" --include=*.u.php <fichiers du lot>`,
    dont le verdict nomme chaque pose avec la zone qu'elle fait avancer. **Il ne rend pas 0** : un lot
    qui pose un plein légitime en rend un, c'est la liste qui se juge et non le compte.
    `grep -rn "btn-outline-brand" <fichiers du lot>` doit rendre 0, lui.
    ⚠️ **Ne pas chercher le plein dans une fenêtre de lignes sous `util-title`.** La classe arrive
    souvent par un appel d'assistant, `getRestore($eCustomer, 'customer', 'btn-primary')`, donc à une
    distance que rien ne borne, et le zéro de la fenêtre se lit comme une conformité
.
- **La hiérarchie des éléments se lit sans les lire**.
  Cinq niveaux, du plus au moins visible, et rien d'autre n'y
  entre : le titre · le contenu, qui est le sujet de l'écran · l'action qui fait avancer (`btn-primary`,
  seule) · le contexte (fil, module, durée, format : une ligne `color-muted`, plus petite que le corps)
  · les gestes d'appoint et les états (lien discret, `badge`). Ce qui se redresse à chaque fois :
  - un **état n'est pas une action** : il ne se pose pas dans la rangée des boutons avec la forme
    d'un bouton, il va près du titre ou du contexte, en `badge`, et le geste qui le défait reste un
    lien à côté de lui, pas sous le bouton principal ;
  - une **ligne de contexte n'a jamais le poids du corps** : au même corps que le texte, elle fait
    sous le titre un bloc de même poids que lui, et le contenu devient le moins visible ;
  - une **ligne qui attend un geste se détache par son fond** des lignes au repos :
    `util-table-row-state` sur un rang de `util-table`, `util-deck-row-state` sur une ligne de deck,
    avec `util-deck-accent-todo`, l'accent d'une ligne à traiter. Le reste de la ligne suit ses
    règles : la valeur qu'on vient y lire porte le seul gras (« Le gras marque un seul niveau »), et
    les gestes répétés sur chaque ligne restent en contour (« Plein ou contour »). Ce fond ne se
    confond ni avec la sélection ni avec `util-deck-row-unread`, au fond neutre, qui dit « pas
    encore vu ». Le fond de `util-table-row-state` est posé à
    `main/main/static/css/component.css`, et la fiche `listStates` de
    `main/design/ui/Design.u.php` le présente. Modèle : le rang `$isTodo` de `getTableRow()`,
    `accounting/bank/ui/Import.u.php:727`. Pas de sentinelle : qu'une ligne attende un geste est
    un sens, pas une forme ;
  - un **retard prend l'encre d'alerte, en gras, sans fond ni badge**, dans tout le produit : `util-text-state` avec
    `util-deck-accent-warning`, ou `util-deck-accent-danger` pour un retard qui dure, posés sur le
    même élément, le chiffre du retard d'un rang ou le titre du groupe de rangs en retard. Le
    chiffre est la valeur qu'on vient lire sur ce rang : il porte le seul gras, par `<b>`, que la
    classe ne pose pas ; la fiche `listStates`, qui ne le montre pas en gras, s'écarte de la règle. Le retard fait exception aux états en `badge`, ci-dessus, et au badge de la
    règle 4 de `mobile.md`. Il fait aussi exception au `util-counter` d'une option de filtre (`SKILL.md`,
    « Un nombre est un `util-counter` ») : `getFilterOption()` rend le nombre en retard par
    `$countTone` à `'warning'`. Retenu, il change selon le composant : sur un jeton `util-chip`
    retenu, le nombre prend l'encre du jeton et garde son gras, et c'est le libellé qui dit le
    retard ; sur l'option retenue d'un rail, il garde l'encre d'alerte, sans quoi « Cagnotte 2 »
    s'y lirait comme un nom. Une erreur (`util-deck-accent-danger`) garde son rouge partout. Les
    deux rendus sont posés à `main/main/static/css/component.css`, sous `.util-chip > .util-counter`.
    Le fond léger reste à la ligne qui
    attend un geste, et un rang de `util-table` ou une ligne de deck en retard ne prend jamais
    `util-deck-accent-warning` ni `util-deck-accent-danger` pour fond. L'encre de `util-text-state`
    est posée à `main/main/static/css/component.css`, et la fiche `listStates` la montre sur
    le titre « En retard », `main/design/ui/Design.u.php`. Contrôle sur les fichiers du lot :
    `grep -nE "row-state[^'\"]*util-deck-accent-(warning|danger)" <fichiers du lot>` ne rend aucun
    rang en retard. Il ne voit pas un accent qu'une autre chaîne ajoute au rang, et on suit chaque
    rang en retard jusqu'à sa classe. Exception connue, où il rend 1 sans que le lot soit en faute : la ligne de deck
    `MaintenanceLib::OVERDUE`, `production/toolbox/ui/Maintenance.u.php:201`, qui garde le fond
    d'alerte jusqu'au lot qui la réécrit ;
  - dans un **menu latéral, la section, le sujet et ses enfants ont trois rendus** : le titre de
    section en capitales atténuées, le sujet courant en gras au corps normal, ses enfants en corps
    normal, le courant marqué par le fond. Deux niveaux au même rendu reviennent à n'en avoir
    aucun.
  Contrôle avant de livrer : sur la capture, plisser les yeux et nommer dans l'ordre les trois
  choses qu'on voit encore ; si ce ne sont pas le titre, le contenu et le bouton, l'écran est à refaire.
- **La tête d'une fiche de groupe, de réseau ou d'AMAP s'arrête au titre, à son état et à ses gestes**
  (démonstration `#convention-tete-fiche`). Ni compteur dans le
  titre, ni ligne de contexte dans la tête que pose `getMasthead()` ou `getPageMasthead()` : ils y
  font un bloc du poids du titre. Ce que la fiche décrit (période,
  périmètre, réponses, horaires, ancienneté) ouvre son contenu en `util-record-branches`, dense par elle-même, un
  rang par fait. Modèle : `getFactsRecord()`, `commercialisation/quotation/ui/Collect.u.php`.
- **Sur un écran d'AMAP, de réseau, de groupe ou de formation, la rangée d'onglets de la tête ne porte
  que la navigation d'une page à l'autre** (démonstration `#design-tabs-community`). Le filtre de la
  page ouverte ne vaut que pour elle, et il ouvre donc le corps de l'écran, sous la rangée, dans
  `util-page-filter`, options et compteurs compris. La vue le remet au gabarit par `mainFilter`,
  jamais dans son flux, et le gabarit le place. Seule la tête d'un écran sous `StructureTemplate`
  garde le sien à droite de ses onglets, hors d'un groupe (`CommunityTemplate`, qui en hérite).
  Modèle : `getMainFilter()`, `main/main/view/Masthead.php:71`,
  que chaque gabarit règle par `hasMastheadFilter()`, `main/main/view/Masthead.php:63`. La règle est
  tenue par `testCollectiveFilterLeavesMasthead()`, `base/structure/test/CommunityTemplateView.t.php:109`.
- **Un écran ne s'empile pas** (démonstration `#convention-empilement`). Chaque lot pose sa donnée, son bouton ou
  son bloc à la suite de ce qui existe, juste pris seul et juste face à l'écran d'avant : c'est la
  somme qui est fausse, une hiérarchie qui n'a plus de sens, et aucune revue de l'écart ne la voit.
  - **Ce qui est de même rang se regroupe**, ce qui est plus important se voit davantage : l'ordre et
    le poids suivent la hiérarchie des données, jamais l'ordre dans lequel les lots les ont posées.
  - **Une donnée nouvelle entre dans une structure existante.** Si elle ne tient pas, c'est la zone
    entière qui se redessine avec ce que les lots précédents y ont mis, jamais le dernier ajout qui se
    retouche.
  - **Le jugement porte sur l'écran entier**, contre la planche validée et contre sa capture du début
    du chantier, jamais contre le seul lot précédent.
- **Une mise en route occupe l'écran** (démonstration `#convention-mise-en-route`). Chez un
  producteur, le parcours est seul : ni colonne à côté, ni navigation qui en détourne. Dans un réseau
  ou un groupe, il garde la colonne de ses rubriques et la tête de l'écran, qui disent où l'on est, et
  retire le reste. Modèle :
  la garde `data->start` de `CommunityContentTemplate::getCommunityContent()`, `main/main/view/CommunityContent.php:32`, que les gabarits d'un groupe et d'un réseau partagent.
- **Le réglage d'un écran vit derrière une roue crantée à droite du titre** (démonstration `#convention-roue-reglage`), jamais dans un
  formulaire empilé en bas de page.
- **Un geste ne déplace jamais le défilement** et l'écran garde l'état final sans attendre le
  serveur : rendu optimiste, jamais de
  retour en arrière.
- **Un objet d'une liste est un `util-deck`, un bloc de contenu libre une `util-card`** (tranché le
  2026-09-14). Le deck a une nature qui se lit à ses destinations : lien
  (le bloc entier est un `<a>`, pas de bouton dedans), dépliable, ou portes (`util-deck-band-doors`,
  `util-deck-doors` quand les libellés sont courts). Le lien finit par un chevron, ou par un crayon
  quand il ouvre la modification de l'objet, sur le seul formulaire de cet objet ; un écran qui porte
  un autre geste que son formulaire garde le chevron (modèle :
  `getDeckEntry(edit: TRUE)`, `main/main/view/account.v.php`). Un graphique, un formulaire, des tuiles chiffrées
  restent en `util-card`, et un message d'état à liseré en `util-card-accent-*`. Un interrupteur que
  le titre suffit à nommer va à droite, dans `util-deck-aside`, pas dans une bande, qui prend
  trop de place. `a.util-card` et `util-card-feature` n'existent plus.
- **Le logo d'une structure, sinon son dessin** (démonstration `#convention-logo-reel`) : dans le produit, une structure
  sans logo porte le dessin de son genre sur un fond teinté, jamais un rond aux initiales ni un emplacement vide. Il
  se rend par `StructureUi::getLogo()` et par rien d'autre, pour qu'une structure ait la même image partout où elle
  apparaît. Sur un PDF, un e-mail, une page publique ou l'espace d'un client, le dessin ne sort pas : le nom se lit
  seul. Les initiales restent à une personne (`util-icon-initials`).
- **Le gras marque un seul niveau** (démonstration `#convention-gras`) : l'espèce et pas la variété, le prix promotionnel et pas la
  ligne.
- **Aucun texte ne descend sous 0,9 rem**, gras ou non, démontré par `#convention-taille-minimale`. Le socle le contredit encore, et c'est une dette, pas une dispense :
  `grep -oE 'font-size: *[0-9.]+rem' main/main/static/css/component.css` rend 139 tailles,
  dont 38 sous le seuil, les 101 autres l'étalonnant. Un écran neuf tient la règle ; l'existant du
  socle ne se redresse pas en passant, une taille de `component.css` étant portée par tous les
  écrans à la fois.
  - **Exception : le texte posé sur une carte**, c'est-à-dire les couches `symbol` de Mapbox. Les contrôles et les panneaux HTML de la carte y restent soumis. Les noms gardent 12 à 13 px et les numéros de planche 8 à 11 px (`LABEL_ZONE`, `LABEL_PLOT` et le `text-size` des planches, dans `production/map/static/js/cartography.js`) : un nom plus grand tient dans moins de formes, donc moins de formes sont nommées.
- **Un texte s'écrit à 1 rem, et 0,9 rem est l'exception**, démontré par `#convention-taille-minimale`. Le plancher ci-dessus dit où s'arrêter, pas où se
  placer : un lien, un libellé ou une ligne de liste ne descend pas à 0,9 rem par défaut, et une
  taille à 0,9 rem dit sur sa ligne ce qui la justifie. Pas de sentinelle : `CssSentinel` tient
  le plancher, mais ce qui justifie une exception est un sens, pas une forme.
- **Le survol se neutralise sous les petits écrans.**
- **Le vocabulaire est celui du produit** : « producteurs » et non « répondants », « principal » et
  non « produit mère », jamais un mot interne comme « socle commun ». Les
  titres de section sont des substantifs nus, sans possessif.
  Une consigne s'écrit à l'impératif, « Choisissez une date », jamais « Veuillez choisir une date »
  (contrôle : `WritingSentinel`, en cliquet sur l'existant).
  Les textes de l'écran se relisent avec le lexique du domaine, `.claude/lexique/<domaine>.md`, où
  le mot de l'utilisateur gagne sur celui du code (skill `chef-de-produit`, « 3 · Conception fine »),
  et ses mots refusés se cherchent à l'écran.
- **Une cellule sans valeur se juge en trois cas.** Une valeur qui manque, ou qu'on ne peut pas
  montrer (non saisie, masquée sous un plancher), prend le tiret de `\util\TextUi::none()` (modèle :
  `production/series/ui/VegetableDashboard.u.php:846`). Une valeur sans objet laisse sa cellule
  vide : un poste qu'une date n'a pas, le bénéfice d'un exercice en perte, l'écart du premier mois,
  un mois à venir (modèle : la cellule vide de `getDutyCell`, `commercialisation/amap/ui/Duty.u.php:389`). Une saisie qui vaut zéro
  s'écrit zéro. (démonstration `#convention-cellule-vide`) Le tiret est un
  cadratin grisé (`none()`, `framework/util/ui/Text.u.php:354`) : l'interdit du « — » de CLAUDE.md vaut pour
  un texte rédigé, pas pour ce signe d'écran. Dans une saisie rapide, le même tiret prend l'encre du
  lien et un pointillé dès le repos, par `.util-quick > .util-none` (`reboot.css`) : l'appelant
  écrit `none()` dans les deux cas. Restent vides les cases d'un formulaire officiel
  (déclaration de TVA, liasse fiscale), la colonne des actions et celle de la sélection. Un export
  CSV garde ses propres valeurs. Une colonne toujours sans objet sur l'écran ne s'affiche pas
.
  - **Le tiret s'écrit par `\util\TextUi::none()`**, jamais à la main, grisé ou non, quelle que
    soit la balise qui le porte. Contrôle : `NoneSentinel`, qui relève un `<span>` de classe `util-none`
    ou `color-muted` ne contenant qu'un tiret, et n'a plus d'exception ; un tiret nu, un
    `<td>-</td>`, un tiret grisé par une autre balise, une autre classe ou un style, et un tiret
    écrit par un script se relisent à la main.
  - Un trait d'union, un tiret ou un cadratin écrit à la main dans une cellule, grisé ou non, est
    l'écart : il passe par `\util\TextUi::none()`.
- **`badge-off` éteint par l'opacité**, pas par un contour : confirmé le 2026-09-11. Le contour
  plein est un poids à part, `badge-outline`, qui remplace le poids dilué au lieu de s'y ajouter.
- **Un retour, une attente ou un retrait passe de préférence par un outil du socle, sans
  obligation**. Les outils sont `util-flash` (en PHP par `highlight:`, en JS par
  `MainJuiciness.flash(node)`), `util-pending`, `util-waiting` (un bloc `data-waiting-block` nommé
  par `.trigger()` sur son `Ajax.Query`) et `remove(vanish: TRUE)`. La table « Quel geste
  prend quel mouvement » de `/design/#design-motion` dit lequel convient. Une `@keyframes` ou une
  `transition` écrite dans un package pour le même geste est un écart à relever. Un écran qui n'en
  met pas n'en est pas un : rien ne migre d'office, chaque package adopte au cas par cas. Une
  exception, à toutes les largeurs : une réponse ajax qui change un bloc hors de la vue y ramène la
  page et l'éclaire par `util-flash`. Ce que la
  relecture vérifie quand un package anime lui-même :
  - durée et courbe par les tokens de `juiciness.css` (`var(--duration-sm)`, jamais `0.2s`), ce
    que `CssSentinel` tient ;
  - seuls `transform` et `opacity` s'animent, plus les couleurs et les ombres d'un survol en
    `--duration-xs` ; jamais `transition: all`, ni une taille, une position ou une marge. Une
    exception : un dévoilement borné à un seul rang, joué au geste et sans transition pendant le
    glissé, anime aussi `clip-path`, la règle protégeant le défilement et les animations longues, et
    un fond opaque posé sur chaque cellule coûtant plus au socle (modèle : la `transition` de `.planning-task-swiping-release`,
    `production/planning/static/css/planning.css`, et le `clip-path` de `util-list-swipe`,
    `main/main/static/css/component.css`) ;
  - une variante `prefers-reduced-motion` en `0.01ms`, jamais `animation: none` ni une durée nulle,
    sans quoi `animationend` ne part plus.

  Trois limites du socle, que la table ne dit pas. `util-flash` ne se pose pas sur un nœud dont le
  `::after` est déjà pris, puisque son voile l'occupe. `vanish` ne s'applique pas à une ligne ni à
  une cellule de tableau. Après une réponse avec `vanish`, la copie reste visible 0,15 s : un script
  qui cherche des nœuds par classe l'écarte par `:not([inert], [inert] *)` ou cherche par id. Un
  nœud retiré d'une liste verticale peut se replier sur place au lieu de pâlir : il porte
  `data-vanish-collapse` et part par `remove(vanish: TRUE)`, en `--duration-md`, seule exception à
  « ce qui recalcule la mise en page ne s'anime jamais » ; les cas où le fondu reste sont dans la
  fiche du repli de `/design/#design-motion` (`main/design/ui/Juiciness.u.php`). Aucune
  boucle décorative ni aucun clignotement : seule l'attente tourne ou pulse, et elle s'arrête avec
  la requête qui la pose, jamais sur une minuterie.
- **Pas de cachet au bout du titre d'un panneau** (fiche `util-stamp`, `main/design/ui/Design.u.php`) :
  le cachet d'une offre ou d'une bêta va à côté du geste ou de la valeur qu'il qualifie, puisque le
  panneau dit déjà ce qu'il porte.
- **Un PDF ne porte pas son numéro de page dans son flux** (démonstration
  `#convention-pdf-pied-de-page`) : un numéro posé dans le contenu se répète à l'identique sur chaque
  page. La pagination vient du pied de page, par le paramètre `$footer` de
  `PdfLib::build()`, `main/main/lib/Pdf.l.php:61`. Modèle : `getFooter()` de
  `accounting/financialYear/ui/Pdf.u.php:158`.

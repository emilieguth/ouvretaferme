# UI, annexe : une liste et sa fiche au téléphone

Annexe du skill `ui` (`.claude/skills/ui/SKILL.md`), qui dit quand la lire. Elle porte la méthode d'une page au téléphone, sous 768 px : la liste, sa fiche, les cartes, les onglets, le contenu qui déborde, et ce qui fait d'une page une page migrée. Elle se lit en entier dès qu'une planche ou un diff touche une liste, une fiche ou une disposition au téléphone, ou une page que le skill `migrer-mobile` reprend.

## Une liste et sa fiche au téléphone

Sous 768 px, une liste ne se lit pas comme le tableau du bureau passé en cartes. Elle se redispose
par la méthode « le chiffre d'abord, la liste ensuite ». Les règles s'appliquent dans l'ordre. Aucune ne retire
une fonction : chaque colonne, filtre, tri et geste du bureau garde une place qu'on peut nommer au
téléphone, ou son retrait est décidé au classement de la règle 1, avec sa raison, et la planche nomme
cette place ou cette raison pour chacun. Cette exigence prime sur celle d'un seul balisage : un
`hide-*-down` qui n'a ni place ni raison retire une fonction, même s'il n'est pas un double (décidé le
2026-11-08). Les composants sont dans l'index « Trouver
un composant », ligne « Une liste et ses fiches au téléphone ».

**Une page migrée est une page dont l'état vaut « migrée » dans `PAGES` de
`main/design/test/SocleContradictionSentinel.t.php`**, ce qui exige chacune de ses feuilles sans
aucune règle qui contredit le socle.
Les règles qui suivent se jugent sur une page migrée ou sur la planche d'une page qui migre. Une page
à migrer ne répond qu'à deux exigences, ne retirer aucune fonction et ne rien laisser déborder, et
c'est le lot qui la migre qui porte le reste (décidé le 2026-11-08).

**Une page n'a qu'un balisage à 360, 767 et 1199 px, et seul le CSS change sa disposition**. La contrainte vaut pour
toute page migrée, liste ou non, avant les règles qui suivent. Aucun élément ne se rend deux fois
pour être masqué à une largeur et montré à l'autre, par `hide-sm-down` et `hide-md-up` comme par
toute autre paire de `hide-*` : ni une valeur en colonne puis en annotation, ni un tableau puis ses
cartes, ni un geste dans une barre puis sous elle. Ce qui change de place se déplace par la grille
d'un nœud unique (`util-table`, dont les lignes se redistribuent sous une media query), et ce qui
part à une largeur part sans jumeau : un `hide-*-down` seul est un retrait et non un double, et
l'exigence de ne retirer aucune fonction, plus haut, dit s'il est permis. Le
même texte rendu deux fois tombe sous la règle : l'en-tête d'une colonne redit dans chaque ligne
s'imprime par le CSS sur la cellule qui le porte en attribut (modèle : `[data-label]::before` de
`util-table-stack`, `main/main/static/css/component.css`), et un libellé raccourci que le CSS ne
sait pas tirer du libellé entier se déclare en exception. Deux rendus se corrigent séparément, et
leur écart ne se voit qu'à la largeur où l'on ne regarde pas. Une exception se déclare sur place,
par un commentaire sur la ligne qui rend le second élément, qui dit pourquoi le CSS ne peut pas
déplacer le premier, et dans `DECLARED` de `main/design/test/DuplicateMarkupSentinel.t.php`, avec
la même raison. La sentinelle compte, fichier par fichier, les lignes qui portent ou nomment une
classe `hide-*-up`, c'est-à-dire un élément que seuls les écrans étroits montrent, et ne laisse ce compte
que baisser. L'existant qu'elle déclare ne se redresse pas en passant : un double se retire sur une
ligne qu'on réécrit de toute façon. Contrôle sur le diff, pour la raison que la sentinelle ne lit
pas : chaque ligne ajoutée qui porte une classe `hide-*-up` a son commentaire d'exception ou se
retire. Un fichier neuf se lit entier, par `git diff --no-index /dev/null <fichier>`.

```bash
git diff -U0 -- '*.php' | grep -nE '^\+.*hide-(xxs|xs|sm|md|lg|xl|xxl|lateral)-up'
# Étalon : printf '+<span class="hide-md-up">\n' | grep -cE '^\+.*hide-(xxs|xs|sm|md|lg|xl|xxl|lateral)-up' rend 1.
```

**Une liste au téléphone se lit en un bloc d'un bord à l'autre**. Toute `util-table-stack` porte aussi `util-list-cards`, qui
la lit sous 768 px en un seul bloc blanc d'un bord à l'autre de l'écran, sans arrondi, ses rangs
qui se touchent séparés par le trait de `--table-row-rule`, un bloc par groupe (commentaire de
`util-list-cards` dans `main/main/static/css/component.css`), sur une page migrée comme sur une
page à migrer. Une
variante qui existe sans règle qui la demande ne se pose pas : la migration qui reprend la liste pour
le téléphone la passe sans la voir. Seule exception, qui se déclare : une `util-table-stack` posée
dans un conteneur qui est déjà une carte au téléphone (`util-block`, `util-tile`, une fiche en carte,
la carte d'une liste en cartes), puisqu'une carte ne contient jamais de cartes. Contrôle :
`main/design/test/ListCardsSentinel.t.php`, qui déclare l'existant par fonction et ne le laisse que
baisser.

**Une carte ne contient jamais de cartes**. Seul le premier niveau d'une liste devient carte au téléphone :
`util-list-cards` se pose sur la liste (un tableau, une `util-table-stack`, une `util-cards`), jamais
sur une carte, et toute règle qui fait une carte part de la liste par le combinateur enfant (`>`).
Ce qui reste descendant ne fait pas de carte : le marquage du sujet, l'écart de la frise, les jetons
de fond. Les blocs d'une carte se séparent par un filet, un intitulé ou un vide, jamais par un fond
et un arrondi : le corps d'une carte se règle par la carte elle-même (modèle :
`.util-deck-content > dl.util-presentation-1`, `main/main/static/css/component.css`). Contrôle à
360 sur la capture : dans une carte, aucun descendant ne porte à la fois un fond, un arrondi et plus
d'une ligne de haut, hors tête de carte, icône, bouton, badge et compteur.

1. **Classer les colonnes avant de dessiner.** Chacune est le Combien (la valeur qui se totalise
   dans un groupe), l'État qui fait agir, le Groupe (la colonne qui découpe la liste en moins de dix
   paquets utiles, à défaut l'État), ou bien Qui, Repère, Détail. Une valeur qui ne s'additionne
   pas, comme un prix, est un Repère.
2. **En tête, trois chiffres au plus, et chacun est un filtre** qu'on touche
   (`a.util-figures-line-item`), l'état le plus urgent d'abord. Le serveur le calcule sur toute la
   liste filtrée, jamais sur la page montrée. Un chiffre nul ne s'affiche pas, un chiffre ne répète
   pas un groupe affiché dessous, une date n'est jamais un chiffre. Une liste dont aucun état ne
   fait agir n'a pas de chiffres et s'ouvre sur ses groupes.
3. **Dessous, les groupes**, avec le libellé du bureau et leur compte (`util-counter`), sans
   ordre de tri affiché ni filet de couleur. Un groupe vide ne s'affiche pas. Chaque groupe s'ouvre
   déplié, et sa tête le replie (`util-table-group-fold`), sauf dans un formulaire de saisie, où un
   groupe sans valeur s'ouvre replié et un groupe qui en porte s'ouvre déplié. Ce qui est fait se range en fin de liste,
   en un seul groupe. Un groupe ouvre une liste, jamais une fiche. La colonne qui sert de groupe ne
   se répète pas sur la ligne.
4. **Une ligne d'objet tient en deux rangées et ouvre sa fiche** (`a.util-table-row`, chevron au
   bout). La première porte Qui et Combien. La seconde porte le Repère et le seul badge qui fait
   agir : l'état attendu n'en porte pas (une absence validée), un état qui attend une réponse ou
   qui s'en écarte en porte un (en attente, refusée). Un état attendu que la liste doit pourtant
   laisser lire (une adhésion valide, expirée, à venir) s'écrit en texte au téléphone, sans pastille,
   par `badge-text-sm-down` posé à côté de la teinte.
   Quand l'objet est une période (une absence,
   un séjour), ses dates en sont le titre ; quand elles ne sont que le Repère d'une personne, elles
   ouvrent la seconde rangée au corps et au ton du texte (`util-table-stack-mark`, paramètre `mark`
   de `getStackRow()`), pas en annotation grise. Un contenu multiple montre trois valeurs, puis
   « +n ». La ligne garde la même disposition quelle que soit la longueur de ses valeurs : une
   valeur longue se coupe ou passe à la ligne dans sa cellule, elle ne pousse pas les autres sur une
   rangée de plus. Une valeur trop grande pour les deux rangées, comme une vignette à sa taille du bureau, se
   réduit au téléphone par le CSS sous 768 px, qui ne change pas le bureau ; une rangée de plus qui
   reste est un écart à cette règle, que la planche fait trancher. Une troisième rangée est admise
   dans deux cas : pour ce qui identifie la ligne, quand deux lignes se confondraient sans elle, et
   pour un geste répété sur toute la liste, qui reste dans le rang parce que la ligne n'a pas de
   fiche (une feuille de pointage). Une liste dense range ses valeurs en une phrase par
   `util-table-stack-line`, dont la première cellule prend toute la largeur du rang. Un rang qui
   porte une case ou une image prend `util-table-stack-compact`, qui la garde à côté du sujet : la
   case s'y coche au-dessus du lien qui ouvre le rang, ce que `-line` ne permet plus.
5. **La tête se tranche une fois pour tout le produit, jamais par une page qui migre** (décidé le
   2026-11-04, rouvert pour le téléphone le 2026-11-08). Au bureau, titre, bouton d'action, onglets et titre d'onglet ne changent pas.
   Ce qui suit porte sur le second niveau de menu, les onglets de la page (`tabs-page`,
   `util-masthead-tabs`). Le menu du bandeau, ses rubriques et son ≡, ne change pas au téléphone,
   dans tout le produit (le 2026-11-09 : « le menu principal ne change pas »), sauf sur la
   tête d'un réseau, d'un groupe de formation et d'une AMAP : sous 768 px elle tient en une bande
   de deux lignes, les gestes puis le nom, dont le ≡ ouvre la feuille des rubriques. Cette bande ne retire aucun geste de la tête : la cloche et le menu de la personne y
   restent.
   Le gabarit d'une structure collective suit son type, pas l'usage au téléphone : une structure
   d'accompagnement (un réseau, un groupe de formation) prend la tête de réseau (`NetworkTemplate`,
   `main/main/view/Network.php`), une communauté de producteurs garde la colonne de la ferme
   (`CommunityTemplate`, `main/main/view/Community.php`), une AMAP garde son affichage au bureau et prend la bande ci-dessus au téléphone. Ce qu'un gabarit commun fait perdre à portée, comme le bouton
   Menu du bas à 360, ne se compense pas par une règle : un manque à l'usage se soumet en piste neuve.
   Sous 768 px, les onglets de tête tiennent sur une seule ligne qui défile de côté (décidé le
   2026-11-08) : tous restent dans la rangée, aucun menu ne les replie dans le titre, et l'onglet
   ouvert est ramené dans la vue au chargement comme après une navigation. La rangée défile au
   doigt et à la souris. Un onglet ne se lit jamais comme une action : l'onglet ouvert ne porte pas
   la forme ni la couleur du bouton d'action, qui passe en contour. Une ombre au bord qui cache des
   onglets, au doigt comme à la souris, et une barre fine qui n'apparaît qu'à la souris disent que
   la rangée défile, et sous 768 px le bouton d'action se pose au bord droit
   de la ligne du titre (décidé le 2026-11-09). Une page qui migre reprend la tête du socle
   (`getPageTabs()`, `tabs-page`) telle qu'elle est, sans en dessiner une à elle. La méthode travaille le contenu sous la tête. Un geste du
   contenu garde la place qu'il a au bureau, au bout du titre de sa section ou sous les rangées,
   jamais dans une barre collée au bas de l'écran, sauf la barre de sélection d'un geste de lot que
   le bureau porte déjà, qui garde sa forme. Pas de sélection multiple ni de geste de lot que
   le bureau n'a pas.
6. **Un geste n'a qu'une place**, au bout d'une rangée, au bout d'un titre ou dans la roue d'une rangée, jamais
   à deux de ces endroits, bureau compris : le passage au téléphone retire aussi le doublon du
   bureau, qui est un défaut du bureau. Une page ne mêle pas les deux formes : quand ses rangs ouvrent par un
   chevron ou un crayon, une rangée qui n'a pas de fiche ouvre un panneau qui porte ses gestes, au lieu d'une
   roue. Le plateau qu'un glissé découvre sous une carte (`util-list-swipe`, démonstration
   `#design-list-swipe`) est, au téléphone, la place des gestes que le bureau met dans la roue de la
   rangée : une place par largeur, jamais les deux à la même largeur. Les gestes
   d'une fiche `util-record`, ou d'une carte qui présente un objet seul, sont des disques légendés
   (`util-discs`), posés à côté de la fiche par `\main\DesignUi::getDiscLink()`, comme
   `CustomerUi::getActions()` (`selling/ui/Customer.u.php`). Une fiche qui ne peut
   avoir qu'un geste rare, suppression comprise, le pose en disque direct, le dernier. Une fiche qui
   peut en avoir plusieurs les met dans un dernier disque, « Plus d'actions »
   (`\main\DesignUi::getDiscMore()`, comme `CustomerUi::getMoreActions()`), ce qui défait l'objet après un trait, même quand l'état de
   l'objet n'en laisse qu'un : la forme se juge sur la fiche, pour que le geste ne change pas de place
   d'un objet à l'autre. Quand la fiche à disques présente l'objet de la page, au-dessus de
   ses onglets s'il y en a, la tête n'a pas de roue : la roue reste le geste d'une rangée de liste ou
   de tableau. Une fiche rendue dans un onglet ne prend pas les gestes de la page, et la tête garde
   alors sa roue.
7. **La fiche a une seule identité**, le titre de la page, qui est le nom de l'objet. Une piste qui
   déplace le bureau pour tenir ce titre, ou toute autre règle de ce skill, nomme la règle tenue, et
   c'est le critère qui l'autorise à changer le bureau. Ses valeurs sont les rangées d'une
   `util-record-branches`, une valeur par rangée. Une rangée dont le bureau modifie la valeur seule
   s'ouvre entière au toucher, crayon au bout, sans bouton texte (`util-record-item-open`) : une
   feuille pour un choix court, un panneau ou un écran sinon. Une valeur que seul le formulaire d'ensemble change
   reste en lecture, et ce formulaire s'ouvre par son bouton du bureau. Une action autre que
   l'édition prend un bouton à icône seule quand elle est un signe universel (écrire, appeler),
   à la hauteur des petits boutons de la fiche (règle 11), un mot sinon. La ligne d'une liste fille que le bureau modifie ou supprime ouvre son
   édition, et la suppression vit dans cette édition. Un rang qui ouvre sa propre modification
   (panneau, feuille, ou écran dont c'est le seul formulaire) finit par un crayon, tout autre rang garde
   le chevron, le rang d'une liste comme la rangée d'une fiche (demandé le 2026-11-04, tranché le
   2026-11-04 pour les rangs de pile et le 2026-11-05 pour `util-record-item-open` ;
   modèle : `getStackRow(edit: TRUE)`, et dans un tableau la cellule `hr-presence-open` de
   `PresenceUi::getLines()`). Une `util-deck-row` de réglages qui montre une valeur et mène à l'écran de sa
   rubrique garde le chevron, même quand cet écran n'a qu'un formulaire (modèle : `getSettingRows()`). Sous 992 px, l'encart d'action d'une fiche (date, prix, bouton)
   passe sous son titre, par `util-layout-aside-merge-md-down`, jamais en fin de page ni en barre
   collée.
8. **Quand on lit un objet à la fois, une fiche par objet ; la grille à deux entrées ne revient que
   pour comparer**. Un écran où l'on vient voir ou régler un objet (un rôle et ses droits) rend une carte
   par objet, à toutes les largeurs, dont les rangées sont les mêmes d'une carte à l'autre pour que
   deux cartes voisines se lisent rangée contre rangée (modèle : `RoleUi::getManage()`). Une valeur
   refusée y reste écrite, en ligne secondaire, et un droit qu'un autre ouvre s'écrit ouvert. La
   grille revient quand la tâche est de comparer les objets entrée par entrée, et garde alors au
   téléphone le balisage du bureau (`util-table-cross`) : sous 768 px sa tête liste les objets
   avec leur geste, et chaque ligne de l'autre entrée devient un bloc qui porte son libellé, puis
   la valeur de chaque objet précédée de son nom. Ni l'une ni l'autre ne défile de
   côté ni n'a de second rendu propre au téléphone. Contrôle à 360 px : autant de valeurs et de
   gestes qu'à 1199.
9. **Les lignes courtes d'une fiche se rangent en grille qui se remplit d'elle-même** : une colonne à 360, deux ou plus dès que la place y est, et l'ordre
   se lit ligne par ligne. La grille vaut pour les valeurs d'une fiche et pour une liste fille de
   quelques rangs. Une liste fille qui peut grandir (des absences, des périodes, des ventes) est un
   tableau au bureau, une ligne par objet, ses colonnes alignées, et des rangs sous 768 px : le
   tableau de la liste du même objet, repris sans les colonnes que la fiche porte déjà
   (`util-table-stack-flat` n'a pas de colonnes au bureau). Une grille de vingt cartes ne se lit plus dans l'ordre ni d'une
   colonne à l'autre (le 2026-11-07 : « ceci est peu lisible en écran ordinateur [...]
   reviens sur un tableau »).
10. **Le titre d'une tête d'écran se pose à gauche à toutes les largeurs**, juste après la flèche
   de retour, jamais centré (le 2026-11-06 : « ne centre pas les titres -> mm affichage pour
   toutes tailles d'écran »).
11. **Une case de geste se lit comme un bouton, pas comme un bloc** :
   fond transparent, bordure, texte et état `:active` de `btn-outline-primary`, l'icône au-dessus
   du libellé. Un `btn-only-icon` posé dans une valeur de fiche ne dépasse pas la hauteur des
   petits boutons de la fiche.
12. **Une ligne dont l'état attend une réponse porte ses gestes de réponse sur elle, à toutes les
   largeurs** (le 2026-11-07 : « les actions clés valider /refuser doivent visibles
   immédiatement, prévois au DS mobile la possibilité d'inclure des actions directement sur les
   tableaux »). Valider, refuser, accepter, confirmer : ce que le badge de la règle 4 attend se fait sans ouvrir
   la fiche, en petits boutons sur une troisième rangée au téléphone. Au bureau, ils vont au bout de
   la ligne d'un tableau, et sur la dernière rangée d'une carte, trop étroite pour une colonne de
   boutons à côté d'un titre long.
   Le reste des gestes reste dans la fiche ou le panneau, et la ligne garde son ouverture. Le
   composant est dans l'index « Trouver un composant », ligne « Une liste et ses fiches au
   téléphone ».

Les règles 13 à 16 se jugent sur la famille entière (la liste, sa fiche, ses formulaires, ses
pages intérieures et ses panneaux) et pas sur la seule page du lot : une disparité entre deux pages
n'appartient à aucun lot, donc aucune passe de lot ne la voit (décidé le 2026-11-07 sur le retour
« tu as toujours des disparités »).

13. **Une page sert aux deux largeurs, ou elle ne se dessine pas.** Une page qu'on n'ouvrirait
   qu'au téléphone, ou qu'au bureau, n'entre pas à la planche : ce qu'elle porte va dans la page
   qui sert aux deux largeurs, à la place que lui donnent les règles 8 et 9. Une page déjà codée
   ainsi sort avec sa route et ses liens. Contrôle à la planche : pour chaque page dessinée, nommer
   ce qu'on y fait à 1199 et ce qu'on y fait à 360.
14. **Les actions d'un élément n'ont pas la forme d'un bouton d'ajout.** Ce qui agit sur l'objet
   affiché (le modifier, le sortir d'une liste, l'inviter) se distingue au premier regard de ce qui
   ajoute à une liste. La forme se tranche au design system et n'est pas encore fixée
  . D'ici là, la planche
   montre la distinction et la passe sur la planche la demande, sans imposer de classe.
15. **Pas de titre de groupe sous un titre qui dit la même chose.** Un bloc qui reprend le titre de
   la page, avec ou sans compteur, au-dessus de son unique liste n'apprend rien : il sort, et un
   titre de groupe ne se pose que pour séparer plusieurs groupes. Contrôle : la suite des titres de
   chaque page, que `coherenceProbe()` rend dans `titles` (`.claude/recette/coherence.js`).
16. **Aucun texte ne flotte hors d'un bloc ou d'une tête.** Une mention qui qualifie l'objet (son
   nombre d'utilisations, un état, une date) va dans la tête, sous le titre, ou dans le bloc qui la
   concerne. Posée seule entre deux composants, elle ne se rattache à rien. Contrôle sur la capture,
   aux deux largeurs : chaque texte appartient à une tête, à un bloc, à une rangée ou à un champ.

17. **Une liste de cartes à graphique donne à chaque carte le même chiffre en tête, le même graphique
   dessous.** Quand la ligne du bureau porte un graphique (les barres des mois d'une espèce, la jauge
   des fermes), la carte du téléphone le garde en pleine largeur sous le nom, à la même place d'une
   carte à l'autre, pour que l'œil compare. Le nombre qui en donne l'échelle suit son unité dans la
   même cellule : la cellule pose `util-table-unit` et porte l'unité dans `data-unit`, que le socle
   imprime après le nombre sous 768 px. Une unité ne s'écrit ni par une règle `::after` de la feuille
   du package, ni par un `[data-unit]` attrapé sous un ancêtre, qui prend aussi les cellules des
   autres listes rangées dessous.
18. **Une carte qui s'ouvre sur son détail se replie par `DesignUi::getDeckToggle()`.** Le bloc
   replié est un `util-deck`, et l'élément qui le déplie porte l'attribut que rend
   `getDeckToggle()` (`$container` nomme `util-deck-slot` pour l'emplacement d'un deck à plusieurs),
   jamais un `onclick` écrit à la main ni un état tenu en JS. L'état est la classe `util-deck-open`,
   que le socle lit pour le chevron et le résumé (`util-deck-chevron`, `util-deck-summary`). Ce qui ne
   se lit qu'une fois dans une page garde `util-fold-sm-down` (piste 2 ci-dessous). Modèle :
   `getDeckToggle()`, `main/main/ui/Design.u.php:533`.

Une page migrée se contrôle à 360, 767 et 1199 px par `widthsProbe()`, dans chacun de ses onglets et
chacun des panneaux qu'on y ouvre, pas seulement dans l'état au chargement, et chacun de ses boutons se
clique à 360 avant d'être dit conforme. À 360, rien ne défile de côté, et rien ne se coupe sans le
dire : un bloc plus large que son conteneur, rogné par un `overflow` en `hidden` ou en `clip` sans le
signe d'une ellipse, est un défaut au même titre que le défilement. Une valeur coupée par
`util-text-ellipsis` le dit et reste permise, et `clipped` de `widthsProbe()`, qui compte aussi les
ellipses, se lit en les écartant (décidé le 2026-11-08). Seule la rangée d'onglets de la tête défile
de côté (règle 5). Tout autre bloc qui défile, que `widthsProbe()` relève à chaque largeur, se
justifie par un arbitrage écrit qui l'a voulu défilant, ou il se corrige.

**Beaucoup de contenu sur un petit écran se règle par la première de ces pistes qui suffit**, dans
cet ordre :

1. retirer sous 768 px ce qui ne porte aucun geste et se lit ailleurs : le texte de tête d'une page
   publique, un avertissement que la fiche redit, un chiffre nul ;
2. replier ce qui ne se lit qu'une fois, par `util-fold-sm-down` ;
3. resserrer la ligne en deux rangées (règle 4) ;
4. renvoyer à la fiche ou au panneau ce qui ne sert qu'à un objet (règles 6 et 7) ;
5. réduire la précision sous 768 px, une frise au mois sans numéros de semaine par exemple, plutôt
   que faire défiler ;
6. faire défiler de côté, seulement pour les onglets de tête (règle 5) et pour un cadre qu'un
   arbitrage écrit a voulu défilant.

La planche nomme, pour chaque bloc qui change au téléphone, la piste qui le règle.

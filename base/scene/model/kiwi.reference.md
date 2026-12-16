# Kiwi · fiche de référence

Actinidia deliciosa, actinidiacées. Liane femelle adulte conduite en verger sur un palissage en T (T-bar), en été, feuillée, avant la récolte d'automne.

## Le palissage
- Un rang de poteaux d'environ 2 m hors sol, coiffés d'une traverse horizontale qui fait le T (Chambre d'agriculture de la Gironde : piquet vertical de 2 m, 3 ou 5 fils ; Wikifarmer : T-bar à 1,8 m).
- Trois fils à 1,80 m du sol : un fil central sur l'axe du rang, deux fils latéraux à 0,75 m de l'axe (fiche kiwi Agrobio Bretagne, qui ajoute une seconde paire à 1,40 m du sol et 1,10 m de l'axe). La traverse fait donc environ 1,5 m de large.
- Plantation à 3 à 4,5 m sur le rang, 5 à 6 m entre rangs (Wikifarmer, Agrobio Bretagne). Retenu : **d = 3 m** le long du rang, un pied entre deux poteaux.

## Proportions
- Tronc : unique, 8 à 12 cm de diamètre adulte, tordu, monté le long d'un tuteur jusqu'au fil central, nu sur toute sa hauteur (1,8 m).
- Cordon : à 1,8 m le tronc se divise en deux bras couchés sur le fil central, un de chaque côté, de 1,5 m chacun.
- Cannes : elles partent du cordon à angle droit, tous les 30 à 40 cm, passent sur les fils latéraux et retombent un peu au-delà.
- Feuillage : un toit plat et continu de 3 m de long sur 1,6 à 1,8 m de large, épais de 20 à 30 cm, posé à 1,8 m. Rien en dessous que le tronc et les poteaux. Hauteur totale retenue : **h ≈ 2 m**. Rapport largeur sur hauteur de l'ensemble 1,5 ; le toit lui-même est dix fois plus long qu'épais.
- Feuilles : alternes, grandes, presque rondes, en cœur à la base, 10 à 20 cm de diamètre, à bout court ou tronqué, vert sombre et mat dessus, duveteuses et blanchâtres dessous, sur un long pétiole rougeâtre (connaissance botanique courante, non recoupée par une source chiffrée ce tour). Elles se tiennent à plat, face au ciel, et se recouvrent.
- Fruits : ovoïdes bruns et velus de 5 à 7 cm de long sur 4 à 5 cm, pendus par un pédoncule sous le toit, par groupes de deux à cinq le long des cannes. Posés par le socle (ligne `FRUITS`), pas dans le modèle.

Les proportions tiennent ensemble : tronc de 1,8 m, deux bras de 1,5 m qui font les 3 m d'emprise, cannes de 0,9 m de part et d'autre qui font un toit de 1,8 m de large, feuilles posées dessus qui portent le sommet à 2 m.

## Traits qui font reconnaître, dans l'ordre
1. Un toit de feuillage plat, horizontal, porté haut, avec le vide dessous : une table et non une boule ni un mur.
2. Les poteaux en T et un seul tronc tordu, nu, qui monte au milieu jusqu'au toit.
3. De grandes feuilles rondes en cœur, lisibles une à une, vert sombre, et en saison des fruits bruns qui pendent sous le toit (socle).

## Confusions et ce qui sépare
- **Pommier, poirier, cerisier** (`pomme.n.js`…) : un houppier en masses rondes ou en pyramide sur un tronc. Le kiwi n'a pas de volume : une nappe plate, des poteaux, le jour dessous.
- **Figuier** (`figue.n.js`) : plusieurs troncs clairs coudés, bouquets de feuilles palmées à cinq lobes, pas de palissage. Le kiwi a un tronc unique sombre, des feuilles entières en cœur, un toit continu.
- **Framboisier** (`framboise.n.js`) : un mur vertical étroit de cannes entre deux fils à 1,1 m. Le kiwi est horizontal, à 1,8 m, plus large que le rang.
- **Haricot à rames, concombre palissé** : un A ou un filet vertical couvert du sol au sommet. Le kiwi est nu du sol au toit.
- **Vigne** : mur vertical mince, feuilles lobées, grappes. Le kiwi est une pergola à feuilles entières.

## Couleurs (quatre au plus)
- Sombre : `#2c5a30`, la plupart des feuilles.
- Moyen : `#4f8a3a`, les feuilles du dessus prises par la lumière.
- Bois : `#6b4a34`, le tronc, le cordon et les cannes, brun.
- Clair : `#bdb6a4`, les poteaux, les traverses et les fils du palissage.
- Accent des fruits (socle) : `#8a6a3c`, brun kiwi.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`), famille de repli `tree`, `aligned: true`.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le pied fait 60 px de long sur 40 px de haut.

## Sources
- https://www.agrobio-bretagne.org/wp-content/uploads/2012/04/fiche_kiwi.pdf
- https://gironde.chambre-agriculture.fr/fileadmin/user_upload/Nouvelle-Aquitaine/100_Inst-Gironde/Documents/pdf_diversifier_votre_activite/2024_fichediv_kiwi_vf_web.pdf
- https://wikifarmer.com/library/fr/article/exigences-environnementales-du-sol-et-plantation-des-plants-de-kiwi
- https://wikifarmer.com/library/es/article/poda-y-formacion-de-las-plantas-del-kiwi

## Jugement à l'aveugle (lot 54, t4, au banc avec ses fruits)

3/3. Kiwi pour les trois juges, sûrs : pergola en T, tronc coudé, fruits bruns ovales pendus sous la nappe de feuilles. De loin les fruits bruns se perdent sur la terre.

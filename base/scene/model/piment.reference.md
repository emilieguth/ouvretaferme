# Piment · fiche de référence

Plant adulte en pleine saison (juillet à octobre), au potager, piment fort de type Cayenne ou Espelette, sans tuteur. Les piments mûrs sont posés par le socle (ligne `FRUITS` du compte rendu : une dizaine de cornes rouges, fines et pendantes, semées sur toute la moitié haute de la touffe) : le modèle les porte sur la surface du feuillage, pas dans un vide en dessous comme le poivron.

## Proportions
- Hauteur : 60 cm pour le Cayenne (fiche Truffaut : H 60, L 30 cm), jusqu'à 80 cm pour l'Espelette (cahier des charges de l'AOP). Retenir **0,55 à 0,6 m**.
- Emprise : la consigne donne **0,45 m** (plants à 40-50 cm au potager, ils se touchent en fin d'été ; la largeur de 30 cm des fiches de vente est celle d'un plant serré). Rapport largeur / hauteur ≈ **0,75 à 0,8**.
- Port : buissonnant et dressé à la fois. La tige se ramifie tôt, dès 10 à 15 cm, en de nombreux rameaux fins : pas de tronc nu lisible, pas de fourche en Y haute comme le poivron. La masse est un **dôme ovoïde plein**, de la base au sommet, un peu plus large au tiers haut.
- Feuilles : simples, entières, ovales à lancéolées, pointe effilée, **petites** (5 à 7 cm de long sur 2 à 3 cm, rapport ≈ 2,5), vert foncé, nombreuses (plusieurs centaines). Une feuille fait environ le dixième de la hauteur, deux fois moins que chez le poivron.
- Fruits : cornes coniques lisses de **7 à 14 cm** sur 1,5 à 2 cm (AOP Espelette), pendantes pointe en bas pour le Cayenne, vertes puis rouges, **vingt à quarante** par plant, réparties dans tout le haut de la touffe, souvent à l'extérieur du feuillage.
- Fleurs : blanches, solitaires, 1 cm, invisibles en jeu, non modélisées.

## Traits qui font reconnaître, dans l'ordre
1. **Beaucoup de petits fruits rouges, longs et fins, pendus partout sur la touffe** (posés par le socle) : rouge sur vert foncé, le plus fort contraste.
2. **Une touffe dense et ronde, vert foncé, à petites feuilles**, pleine jusqu'au sol, sans tronc visible.
3. Plus haute que large, sans tuteur, à hauteur de genou.

## Confusions et ce qui sépare
- **Poivron** (`poivron.n.js`, deuxième hypothèse des juges au tour 2 et 3) : charpente en Y sur un tronc nu de 20 cm, grandes feuilles portées en grappes à l'horizontale au bout de branches écartées, silhouette en vase ouvert ; trois grosses cloches lobées en bas, dans le vide sous le feuillage. Le piment est une boule pleine sans tronc, aux feuilles deux fois plus petites et plus nombreuses, et ses fruits sont dix fines cornes semées sur le haut, pas trois cloches en bas.
- **Tomate** (`tomate.n.js`) : colonne de 1,6 m sur tuteur clair, feuilles composées pendantes, grappes de boules rondes. Le piment fait le tiers de sa hauteur, n'a pas de tuteur et ses fruits sont des cornes.
- **Aubergine** : grandes feuilles gris vert ondulées, fruits violets gros et pendants. Le piment est vert foncé franc, à petites feuilles, et ses fruits sont rouges et fins.
- **Fraisier** (confusion du piment au tour 3 des juges) : touffe au ras du sol, fruits rouges posés au sol. Le piment se dresse à 60 cm et ses fruits pendent à mi-hauteur et plus haut.
- **Haricot nain** : touffe basse de folioles larges vert clair, gousses vertes. Le piment est plus sombre et ses cornes sont rouges.

## Couleurs (quatre au plus)
- Sombre : `#1b5425`, le dessous et le cœur de la touffe.
- Moyen : `#2b7a30`, la masse des feuilles (vert foncé franc, plus sombre que le poivron `#2f8f34`, pour que le rouge des cornes ressorte).
- Clair : `#5aa845`, les feuilles du sommet qui prennent la lumière.
- Tige : `#5f7f35`, le court pied visible sous la touffe.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`). `d` 0,45 m.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une trentaine de pixels de haut avec l'exagération ×2,5.

## Sources
- Truffaut, piment de Cayenne : H 60, L 30 cm, port érigé, végétation buissonnante, feuilles vert foncé, ovales, petites ([lien](https://www.truffaut.com/piment-cayenne-c-0-5l-64821.html)).
- INAO, cahier des charges de l'AOP Piment d'Espelette : plante herbacée annuelle jusqu'à 80 cm, feuilles alternes, fleurs blanches solitaires, fruit conique, lisse, de 7 à 14 cm ([lien](https://extranet.inao.gouv.fr/fichier/DU-PimentEspelette-18.07.24-avec-modifs.pdf)).
- Vilmorin, piment demi-long de Cayenne : port buissonnant, fruit de 8 cm ([lien](https://www.bricomarche.com/p/piment-demi-long-de-cayenne-bio-/3182673820745)).
- Jardiner malin, piment d'Espelette : fruits jusqu'à 15 cm ([lien](https://www.jardiner-malin.fr/fiche/piment-d-espelette.html)).
- Recoupement : une feuille de 6 cm sur un plant de 60 cm, sur des rameaux fins partis dès 12 cm, donne une touffe pleine d'environ 40 cm de diamètre, ce qui tient avec l'emprise retenue. Le nombre de fruits par plant (vingt à quarante) est une estimation de jardinier, aucune source chiffrée trouvée pour l'Espelette.

## Jugement à l'aveugle

Lot 20, au banc, avec les fruits du socle, contre l'aubergine, la courgette, le pâtisson, le melon, la courge et le poivron. Les 3 juges le nomment, dont un sûr. En deuxième hypothèse, ils citent le poivron. Remarque de l'Opus : les cornes paraissent posées à côté des feuilles, sans pédoncule, et plusieurs pointent vers le haut.

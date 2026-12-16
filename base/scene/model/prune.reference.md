# Prune · fiche de référence

Prunus domestica, rosacées, type quetsche ou prune d'Ente. Prunier adulte conduit en verger demi-tige, en été, feuillé, au moment où les prunes bleuissent.

## Proportions
- Tronc : la demi-tige a un tronc de 1,0 à 1,2 m (ProSpecieRara, distances de plantation). Il est droit, assez mince, 12 à 18 cm de diamètre, à écorce brun noir, presque noire sur le vieux bois, qui se fendille.
- Hauteur et emprise : le prunier demi-tige se plante à 4,5 m entre les lignes et 4 m sur la ligne (ProSpecieRara), ce qui borne l'emprise adulte ; sur Saint-Julien (CRA-W, choix du porte-greffe) l'arbre conduit en verger reste moyen. Une fiche de pépiniériste donne bien plus pour l'arbre laissé libre (8 m sur 5 m, port érigé, Truffaut) : c'est le rapport qui compte, plus haut que large. Retenu, consigne du chantier : **d = 3,5 m, h = 4 m**.
- Charpentières : le tronc se divise vers 1,1 m en trois ou quatre charpentières dressées, à 30 à 40° de la verticale, qui se perdent vite dans le feuillage. On n'en voit que le départ.
- Houppier : de 1,1 m à 4 m du sol, soit 2,9 m de haut pour 3,5 m de large au plus fort. Le plus grand diamètre est à mi-hauteur du houppier, vers 2,2 à 2,5 m du sol ; le bas se resserre sur le tronc, le haut se resserre en dôme étroit. La silhouette entière, tronc compris, est un ovale dressé. Le contour est assez dense mais désordonné : des masses inégales et des pousses de l'année, fines et droites, qui dépassent en haut et sur les côtés.
- Rameaux : fins, parfois épineux, illisibles en jeu sauf par les pousses qui hérissent le contour.
- Feuilles : ovales, 5 à 8 cm, finement dentées, vert sombre mat dessus, plus pâles dessous. Elles font un feuillage sombre, sans brillant.
- Fruits : prunes ovales allongées de 4 à 5 cm de long pour 3 cm de large, bleu violet sombre voilé de pruine bleu clair, pendues en nombre sous les rameaux, sur tout le pourtour du houppier et surtout dans sa moitié basse. Posées par le socle (ligne `FRUITS`), pas dans le modèle.

Les proportions tiennent ensemble : tronc de 1,1 m, charpentières de 1 m à 35° qui arrivent à 0,6 m de rayon vers 1,9 m de haut, masses de 0,7 à 0,8 m de rayon posées autour qui portent l'emprise à 3,5 m vers 2,3 m du sol, dôme étroit et pousses jusqu'à 4 m.

## Traits qui font reconnaître, dans l'ordre
1. En saison, des prunes ovales bleu violet, pruinées, pendues en nombre sous un feuillage sombre (socle).
2. Un houppier ovale, plus haut que large avec son tronc, dense mais hérissé de pousses, au contour désordonné.
3. Un tronc presque noir, droit et assez mince, visible sur un bon mètre sous le feuillage.

## Confusions et ce qui sépare
- **Cerisier** : plus grand, tronc plus long, lisse et luisant, brun rouge cerclé, charpentières étagées, fruits rouges ronds en bouquets. Le prunier est moyen, à tronc noir et mat, à fruits ovales bleus pendus un à un.
- **Abricotier** : houppier étalé en parasol, plus large que haut, feuillage vert franc et luisant, fruits orange. Le prunier est dressé, sombre et mat.
- **Pêcher** : petit gobelet ouvert et creux, longues feuilles étroites vert clair qui pendent. Le prunier a le centre plein et le feuillage sombre.
- **Pommier** (`pomme.n.js`) : bas et étalé, sommet plat, masses rondes, tronc court gris brun qui se divise bas à l'horizontale, grosses pommes rouges. Le prunier a un tronc plus long et noir, un sommet en dôme hérissé et de petits fruits bleus.
- **Mirabellier** : même genre, mais houppier plus rond et plus clair, petits fruits ronds jaune d'or piqués de rouge. Le prunier d'Ente ou la quetsche a le fruit ovale allongé et bleu violet, sur un feuillage plus sombre.

## Couleurs (quatre au plus)
- Sombre : `#2b2422`, le tronc et les charpentières, brun noir.
- Moyen sombre : `#2f5a2e`, le dessous et le pourtour bas du houppier.
- Moyen : `#487a38`, le haut du houppier, éclairé, mat.
- Clair : `#6f9a48`, les pousses de l'année qui hérissent le contour.
- Accent des fruits (socle) : `#5a5fae`, bleu violet éclairci par la pruine ; le violet nu `#3b2f66` se perdrait sur le feuillage sombre.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`), famille de repli `tree`.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où l'arbre fait environ 70 pixels de large.

## Sources
- https://www.prospecierara.ch/fileadmin/user_upload/prospecierara.ch/Pflanzen/Obst/Distances_plantations_arbres.pdf
- https://rwdf.cra.wallonie.be/sites/default/files/linked_docs/Fruits/1-Choix/Choix_PorteGreffe.pdf
- https://rwdf.cra.wallonie.be/sites/default/files/linked_docs/Fruits/3-Travaux/Plantation_instructions_Dewitte_Lateur.pdf
- https://www.truffaut.com/prunier-quetsche-alsace-demi-tige-4-5-ans-170-180-cm-37821.html

## Jugement à l'aveugle (lot 53, t3 au banc, avec ses fruits)

2/3. Prunier pour deux juges, myrtillier pour le troisième : houppier générique, seule la couleur des fruits le sépare du pommier.

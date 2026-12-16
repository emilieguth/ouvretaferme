# Poire · fiche de référence

Pyrus communis, rosacées. Poirier adulte conduit en verger (axe central, fuseau ou demi-tige sur cognassier), en été, feuillé, avant que les poires soient posées par le socle.

## Proportions
- Hauteur et emprise : les fiches du pépiniériste Ebben donnent 3 à 5 m de haut pour 2 à 4 m de large sur 'Williams', et une couronne « pyramidale » ou « pyramidale étroite » sur 'Saint Rémy', 'Doyenné du Comice' et 'Beech Hill' (8 à 12 m pour 4 à 6 m en haute tige libre, soit toujours deux fois plus haut que large). En verger, greffé sur cognassier et tenu par la taille, retenu : **d = 2,5 m, h = 4 m**, rapport hauteur sur largeur = 1,6.
- Port : un tronc unique, nu sur 0,6 à 0,8 m, qui se prolonge en **axe central jusqu'à la cime**. Les charpentières partent de l'axe en angle aigu, 25 à 40° de la verticale, et montent. La couronne est une flamme : étroite au pied, la plus large au tiers bas (vers 1,4 m du sol), puis effilée jusqu'à une cime en pointe mousse.
- Étages : 3 étages de charpentières serrés le long de l'axe (4 ou 5 branches en bas, 4 au milieu, 3 en haut) et la flèche. Chaque étage recouvre le pied du suivant, sans jour entre eux.
- Feuilles : ovales à elliptiques, 5 à 10 cm, finement dentées, coriaces, **vert sombre et luisantes** dessus, plus grises dessous. Illisibles une à une en jeu : elles font des masses dressées, claires sur le dessus qui brille, sombres dessous.
- Écorce : gris-brun, sombre, crevassée en petites plaques.
- Fruits (socle) : poires de 7 à 10 cm de haut pour 5 à 7 cm de large, en goutte ventrue, le ventre en bas, pendues au pédoncule sous les branches. Vert jaune à maturité.

Les proportions tiennent ensemble : 4 m de haut, tronc nu de 0,7 m, couronne de 3,3 m dont le rayon passe de 0,5 m à sa base à 1,25 m au tiers bas, puis 0,9 m à mi-hauteur, 0,5 m aux trois quarts et la pointe.

## Traits qui font reconnaître, dans l'ordre
1. Une flamme étroite, nettement plus haute que large (1,6), sur un petit tronc nu.
2. Des masses de feuillage dressées, qui montent en angle aigu le long de l'axe, en étages serrés, et une cime en pointe.
3. Un vert sombre et luisant, plus foncé que celui du pommier.
4. En saison, des poires vert jaune en goutte, pendues sous les branches (socle).

## Confusions et ce qui sépare
- **Pommier** : couronne ronde et étalée, aussi large que haute, branches à l'horizontale, vert moyen mat, fruits ronds rouges. Le poirier est la flamme étroite et sombre.
- **Cerisier** : grand, couronne large en dôme ouvert sur un tronc haut et lisse, feuilles pendantes, fruits rouges en bouquets.
- **Prunier** : couronne ronde et brouillonne, plus basse, fruits violets.
- **Pêcher** : gobelet bas et ouvert au centre, feuilles longues et étroites qui pendent, vert clair.
- **Peuplier** : colonne bien plus haute et plus étroite (5 pour 1), feuillée depuis le sol, sans étages ni fruits. Le poirier a un ventre au tiers bas et un tronc nu.
- **Noyer** (`noix.js`) : tronc clair, couronne large et basse en dôme.
- **Sapin** (le piège du modèle) : des étages en cônes à bords droits et pointus. Les masses du poirier sont rondes, dressées et non en jupes.

## Couleurs (quatre au plus)
- Sombre : `#28552b`, le dessous des masses et le cœur de la couronne.
- Moyen : `#3f7a36`, le dessus des masses, luisant.
- Écorce : `#6e5a48`, tronc et charpentières visibles.
- Accent des fruits (socle) : `#c3cf52`, vert jaune.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`), famille de repli `tree`.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où l'arbre fait 50 px de large pour 80 de haut.

## Sources
- https://ebben.nl/fr/treeebb/pycwchri-pyrus-communis-williams-christbirne/pdf
- https://www.ebben.nl/fr/treeebb/pycsremy-pyrus-communis-saint-remy/pdf/
- https://www.ebben.nl/fr/treeebb/pycdcomi-pyrus-communis-doyenne-du-comice/pdf/
- https://www.ebben.nl/fr/treeebb/pycbhill-pyrus-communis-beech-hill/pdf
- https://opendata.paris.fr/api/explore/v2.1/catalog/datasets/fiches-essences-du-guide-des-essences-de-paris/files/4e38738bfa9e66f82fa3d5e2c38bebe0

## Jugement à l'aveugle (lot 54, t3, fruits resserrés (r2), au banc avec ses fruits)

3/3. Poirier pour les trois juges : port pyramidal étagé et fruit piriforme jaune vert. Les fruits restent petits et rares de loin. Au lot 53 (3/3), des fruits flottaient hors du houppier : rayon et hauteur resserrés depuis.

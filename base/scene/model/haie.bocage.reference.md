# Haie de bocage

La haie libre de talus : des cépées inégales et un arbre de haut jet. Demandée le 2026-10-12 pour varier les tracés, recettée le même jour. Proportions citées de mémoire, non relues sur une photo.

## Proportions

| Mesure | Valeur |
|---|---|
| Cépées | 1,9 m de haut et 1,52 m d'épaisseur aux deux bouts, 2,14 à 2,74 m de haut et 1,76 à 2,46 m d'épaisseur entre les deux, sur neuf sections ; crête en deux vagues inégales, 2,59 m à z = 0,72 et 2,74 m à z = 1,9 |
| Tronc | 4,64 m, visible entre la crête des cépées, 2,17 m à son droit, et le dessous de la tête, à partir de 3,03 m |
| Tête de l'arbre | une masse d'un seul tenant, sommet à 5,03 m, 2,4 m de large |

## Ce qui la fait reconnaitre

1. Un arbre qui dépasse d'une masse d'arbustes.
2. Le tronc brun visible sous la tête.
3. Une crête qui monte et descend.

## Avec quoi on la confond

| Objet | Ce qui l'en sépare |
|---|---|
| Un arbre isolé avec un buisson | les cépées courent sur les 3 m et se raccordent au tronçon voisin |
| La haie à baies | pas d'arbre, des grappes rouges |

## Couleurs

| Valeur | Couleur | Ce qu'elle colore |
|---|---|---|
| Clair | `#4d9a4a` | les faces tournées vers le soleil |
| Sombre | `#2f7d3d` | les flancs |
| Accent | `#6b4a2f` | le tronc et les trois charpentières, rigides |
| Accent clair | `#8a6444` | les quatre bouquets de rameaux, rigides |

## Modèle

`haie.bocage.js`, 216 triangles, 4 couleurs, d 3, h 5,03. Tronçon de 3 m selon +Z, pied à y = 0, axe à x = 0, les deux bouts portent la section des bouts de `base/scene/model/haie.js` (1,52 m de large aux épaules, dessus plat à 1,9 m) : un tronçon retourné, ou une haie voisine d'une autre forme, se raccorde sans marche. Généré par Blender depuis `haie.bocage.blend` (skill 3d). Le bois fait la pièce `arbre`, immobile au vent : le tronc et trois charpentières brunes `#6b4a2f`, qui montent à 3,9, 4 et 4,2 m, et quatre bouquets de rameaux plus clairs `#8a6444`, jusqu'à 4,39 m, tous dans l'emprise au sol de la tête, une charpentière partant de 2,96 m, 7 cm sous elle, pour que l'arbre se lise feuilles tombées (4,64 m de haut sans sa tête). La tête, 40 triangles, fait la pièce `feuillage`, le nom que portent déjà les caducs du décor (`base/scene/model/arbre.js`, `chene.js`, `bouleau.js`), à part des cépées dont elle partage les deux verts. L'ancre `arbre` est au pied du tronc, posé à y = 0, à [0.1, 0, 1.5] : la scène remet l'arbre à l'échelle autour de ce point au lieu de l'étirer avec la travée (tranché le 2026-10-12).

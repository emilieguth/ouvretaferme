# Haie taillée, fiche de référence

Couvre `haie.js`. Source : le cordon du prototype de la scène de décor, ramené au contrat des modèles
cuits. La haie est un tracé de décor : la scène répète le tronçon de 3 m le long d'une ligne dessinée, l'étire de 0,7 à 1,3 fois
selon sa longueur, retourne un tronçon sur deux et change son vert.

## Proportions

| Mesure | Valeur | D'où elle vient |
|---|---|---|
| Longueur | 3 m, selon +Z depuis z = 0 | le pas du tracé |
| Largeur au pied | 1,30 à 1,43 m | une haie champêtre taillée au lamier |
| Largeur aux épaules | 1,37 à 1,52 m, à 1,2 m du sol (1,3 m aux deux bouts) | les flancs penchent à peine, l'épaule est la plus large |
| Hauteur | 1,76 à 1,9 m | taillée à hauteur d'homme |
| Épaule | 0,56 à 0,6 m sous le dessus | le dessus est abattu en deux pans des deux côtés |
| Dessus | plat, 0,63 à 0,76 m de large | la coupe du lamier |
| Sections | 5, à z = 0 ; 0,68 ; 1,56 ; 2,21 et 3 m | celles des deux bouts fixes et symétriques, pour que deux tronçons se raccordent |
| Budget | 68 triangles, soit 23 par mètre | plafond de 36 par mètre pour un tracé |

## Traits qui la font reconnaitre, classés

1. Un long cordon vert plus haut que large, sans tronc visible.
2. Le dessus clair, les flancs sombres : la coupe trapézoïde se lit à la lumière.
3. La ligne de crête qui ondule d'une section à l'autre.

## On la confond avec

| Objet | Ce qui l'en sépare |
|---|---|
| Le buisson (`buisson.js`) | la longueur : le buisson est un bloc rond, la haie un cordon |
| Un mur | la couleur et la crête irrégulière |

## Couleurs

| Valeur | Couleur | Ce qu'elle colore |
|---|---|---|
| Clair | `feuille` `#4d9a4a` | les faces tournées vers le soleil |
| Sombre | `feuilleSombre` `#2f7d3d` | les flancs, les tranches et les faces à l'ombre |

## Modèle

`haie.js`, 68 triangles, 2 couleurs, d 3, h 1,9. Tronçon de 3 m selon +Z, pied à y = 0, axe à x = 0. Les deux bouts portent la même section : 1,43 m de large au pied, 1,52 m aux épaules, dessus plat de 0,76 m à 1,9 m. Généré par Blender depuis `haie.blend` (skill 3d), sans ancre ni pièce nommée, immobile au vent.

# Tracteur

Le tracteur de la ferme, garé dans le décor (lot 47, demandé le 2026-10-12). Cotes réelles, à l'échelle du hangar.

## Proportions

| Mesure | Valeur | Source |
|---|---|---|
| Hors tout | 4,17 × 2,28 × 2,75 m | tracteur de 100 ch, dimensions courantes citées de mémoire, non relues sur une photo |
| Roue arrière | 1,58 m de diamètre, 0,48 m de large | deux fois et demie la roue avant en surface vue de côté |
| Roue avant | 1 m de diamètre, 0,32 m de large |  |
| Empattement | 2,5 m | 60 % de la longueur |
| Capot | 2,25 m de long, 0,9 m de large, dessus à 1,8 m | étroit, les roues avant dégagées |
| Cabine | 1,5 m de long, vitrée de 1,45 à 2,6 m, toit à 2,74 m | posée sur l'essieu arrière |

## Ce qui le fait reconnaitre

1. Deux roues arrière énormes et deux roues avant nettement plus petites.
2. Un capot long et étroit devant une cabine vitrée haute.
3. Le rouge de la carrosserie et le pot d'échappement vertical.

## Avec quoi on le confond

| Objet | Ce qui l'en sépare |
|---|---|
| Une voiture, l'utilitaire | quatre roues égales sous une caisse fermée |
| Un engin de chantier | jaune, avec un bras |

## Couleurs

| Valeur | Couleur | Ce qu'elle colore |
|---|---|---|
| Clair | `#8fc1d0`, `#d9d5c7` | les vitres de la cabine ; les jantes et les phares |
| Moyen | `#c8402f` | le capot, les garde-boue, le toit, les montants de la cabine |
| Sombre | `#2a2c2e` | les pneus, le châssis, la calandre, le pot |

## Modèle

`tracteur.js`, 367 triangles, 4 couleurs, plafond d'un objet 900. Emprise de 4,17 m, 2,75 m de haut. Généré par Blender depuis `tracteur.blend` (skill 3d). Rigide, sans ancre, l'avant vers +X. Cinq pièces : `corps`, et les quatre roues `roueAVG`, `roueAVD`, `roueARG` et `roueARD`, chacune sur son pivot au centre de la roue, en [1,45, 0,476, ±0,78] à l'avant et [-1,05, 0,792, ±0,86] à l'arrière. Les roues et les dessous sont fermés, pour la caméra basse du bourg, à 0,69 m du sol : 20 triangles de dessous, 18 à la carrosserie rouge et 2 au châssis, portent le compte de 347 à 367, au-dessus des 348 de l'ancien module (décidé le 2026-11-13).

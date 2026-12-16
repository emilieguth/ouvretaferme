# Haie à baies

La haie d'arbustes à petits fruits, laissés en boule. Demandée le 2026-10-12 pour varier les tracés, recettée le même jour. Proportions citées de mémoire, non relues sur une photo.

## Proportions

| Mesure | Valeur |
|---|---|
| Hauteur | 1,75 à 1,9 m |
| Épaisseur | 1,52 à 1,64 m, 1,73 m avec les grappes |
| Arbustes | neuf sections, deux bosses par tronçon (1,88 m à z = 1,1 et 1,85 m à z = 2,26), un creux à 1,75 m entre les deux |
| Grappes | 17, de 0,11 à 0,12 m de large et 0,14 m de haut, entre 0,86 et 1,82 m du sol : sur le dessus, les épaules et le haut des flancs |

## Ce qui la fait reconnaitre

1. Une crête bosselée d'arbustes ronds.
2. Les grappes rouge sombre semées sur le dessus.

## Avec quoi on la confond

| Objet | Ce qui l'en sépare |
|---|---|
| Une haie fleurie | les juges hésitent entre fruit et fleur : la couleur rouge sombre est celle d'une baie mûre |
| La haie basse | deux fois et demie plus haute, bosselée |

## Couleurs

| Valeur | Couleur | Ce qu'elle colore |
|---|---|---|
| Clair | `#4d9a4a` | les faces tournées vers le soleil |
| Sombre | `#2f7d3d` | les flancs |
| Accent | `#7a1f3d` | les grappes, pièce nommée `fruit` que la scène montre selon la saison |

## Modèle

`haie.baies.js`, 208 triangles dont 102 pour les grappes, 3 couleurs. Tronçon de 3 m selon +Z, pied à y = 0, axe à x = 0, les deux bouts portent la section des bouts de `base/scene/model/haie.js` (1,52 m de large aux épaules, dessus plat à 1,9 m) : un tronçon retourné, ou une haie voisine d'une autre forme, se raccorde sans marche. Généré par Blender depuis `haie.baies.blend` (skill 3d), sans ancre. Les grappes sont la pièce `fruit`, six triangles chacune.

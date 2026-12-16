# Orge · fiche de référence

*Hordeum vulgare*, Poacées. Plant mûr, en plein champ, juste avant la moisson : toute la plante a blondi.

## Proportions
- Une touffe de 4 à 8 talles issues d'un même pied, semée dense : la planche se lit en nappe continue, on ne distingue pas les pieds.
- Hauteur 0,8 m (30 à 120 cm selon la variété, plus courte que le blé et bien plus que le seigle), emprise de la touffe 0,3 m.
- Chaume fin, nu sur les deux tiers supérieurs, dressé puis arqué sous l'épi.
- Épi : 2 à 10 cm, 8 cm retenus, étroit et aplati (orge à deux rangs). Il occupe le dernier dixième de la hauteur.
- Barbes : jusqu'à 15 cm, raides, une par grain, parallèles et serrées dans le prolongement de l'épi : un pinceau droit qui dépasse la pointe, du même blond que l'épi. Ouvertes en éventail et pâles, elles se lisent comme une panicule d'avoine (juges à l'aveugle, version t5).
- À maturité, le col se courbe et l'épi bascule à l'horizontale ou en dessous : le pinceau de barbes pointe de côté et non vers le ciel. Le sommet de la plante est alors le coude du col, pas la pointe de l'épi.
- Feuilles : 4 à 5 par talle, rubans de 15 à 25 cm, sèches et retombantes à maturité, concentrées dans la moitié basse.

Recoupement : chaume 0,65 m + épi courbé qui ne monte plus que de 0,05 à 0,1 m = 0,75 à 0,8 m. Épi 0,08 m + barbes 0,13 m partant à l'horizontale débordent le pied d'une vingtaine de centimètres : c'est le plumet, et non la base, qui fait l'emprise de 0,3 m.

## Traits qui font reconnaître, dans l'ordre
1. L'épi dense, long et étroit, à rangs de grains, blond doré, courbé en crosse au lieu de se dresser.
2. Le pinceau de barbes raides et parallèles qui prolonge sa pointe, du même blond.
3. Une touffe de chaumes fins, blonde de haut en bas, sans feuillage vert.

## Confusions et ce qui sépare
- **Blé** : épi dressé, compact, sans barbes, doré soutenu. L'orge a un épi long, courbé, prolongé par ses barbes.
- **Seigle** : beaucoup plus haut (1,5 m et plus), bleuté, épi long et fin à barbes courtes, à peine incliné. L'orge est basse, blonde, et son épi se couche.
- **Avoine** : panicule lâche, épillets pendants séparés les uns des autres, pas d'épi. L'orge a un seul épi plein et doré par chaume, sans rien de crème ni d'étalé.
- **Millet** : panicule dense retombante, feuilles larges de maïs, vert. L'orge a des chaumes nus et des barbes.
- **Poireau, ciboulette, ail** : feuillage vert, pas d'épi. L'orge est blonde et porte ses têtes pâles en haut.

## Couleurs (quatre au plus)
- Clair : `#dccd96`, les chaumes.
- Moyen : `#e8c257` et `#c4912f`, les deux tons de l'épi, le premier aussi pour les barbes.
- Sombre : `#a8894a`, les feuilles sèches et le pied de la touffe.

## Sources
- Hauteur 30 à 120 cm : mémoire « Origine et description de l'orge », https://depot.univ-msila.dz/bitstreams/43539f6d-3625-432f-a4da-bb3f3b83389c/download
- Épi de 2 à 10 cm, barbes jusqu'à 15,2 cm : https://wikifarmer.com/library/fr/article/histoire-de-lorge-informations-sur-les-plantes-et-valeur-nutritionnelle
- Épi à arêtes, deux ou six rangs : https://www.larousse.fr/encyclopedie/divers/orge/75303
- L'épi qui se courbe à maturité vient de la consigne du chantier, la recherche ne l'a pas recoupé par une source.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Plantée en parterre, touffes à 0,7 fois l'emprise : la vue « jeu » de la planche (rang à 20 px/m) doit se lire en nappe.

## Jugement à l aveugle (lot 56, reprise r3)

2 juges sur 3 : « orge ou seigle », « orge » ; le troisième lit millet ou sorgho. Défauts nommés : barbes peu nombreuses, un seul chaume par pied, rang maigre.

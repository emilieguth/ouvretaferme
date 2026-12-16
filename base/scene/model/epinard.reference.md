# Épinard · fiche de référence

Plant au potager pendant l'essentiel de sa saison, de la rosette formée à la récolte des feuilles. La montée à graines, qui dresse une tige florale au centre, n'est pas l'état du potager.

## Proportions
- Plant : 25 à 30 cm d'emprise, 12 à 20 cm de haut (rapport hauteur sur emprise ≈ 0,4 à 0,5 en fin de saison, plus bas avant). Une rosette basse et ouverte, plaquée au sol.
- Feuilles : 9 à 13 par plant selon la variété, de 10 à 20 cm de long pétiole compris. Les feuilles du tour se couchent presque à l'horizontale, leur bout touche le sol ; celles du cœur se relèvent à 40-60°.
- Pétiole : court, environ le quart de la feuille, vert pâle. Le limbe commence près du collet, ce qui distingue l'épinard de la blette (longue côte) et du céleri.
- Limbe : en fer de lance arrondi (sagitté chez les formes anciennes, plus ample et arrondi chez les variétés cultivées), le plus large au premier tiers, deux oreillettes courtes à la base, bout mousse. Épais, lisse ou un peu cloqué, pli marqué le long de la nervure.
- Recoupement : une feuille de 14 cm qui monte de 20° et se couche au bout porte à 12-13 cm de l'axe, d'où une emprise de 25 cm ; les feuilles du cœur, à 50° sur 11 cm, montent à 8-10 cm. Hauteur et emprise tiennent ensemble.

## Traits qui font reconnaître, dans l'ordre
1. Un vert très sombre et luisant, le plus sombre du potager, avec un reflet clair sur une moitié de limbe.
2. Une rosette basse et ouverte, collée au sol, sans cœur pommé ni tige.
3. Des feuilles larges en fer de lance arrondi, sur des pétioles courts.

## Confusions et ce qui sépare
- **Mâche** : rosette trois fois plus petite, plus claire, feuilles en cuillère. L'épinard est plus grand, plus sombre, ses feuilles sont pointues et larges.
- **Blette** : plant haut et dressé, côtes épaisses blanches ou colorées. L'épinard reste bas et n'a pas de côte visible.
- **Laitue** : vert tendre et clair, bord ondulé, cœur pommé plus clair. L'épinard est vert très sombre, luisant, ouvert, sans cœur.

## Couleurs (quatre au plus)
- Sombre : `#1c5530`, les trois feuilles du tour, les plus couchées.
- Moyen : `#3a8a4a`, les trois feuilles intermédiaires, dont la plus haute.
- Clair : `#86b25e`, les deux feuilles du cœur, les plus dressées.

## Sources
- Canadale, [Spinach](https://plants.canadale.ca/11110004/Plant/33102/Spinach) : 30 cm de haut et d'emprise à maturité.
- Terre Promise, [Épinard Matador](https://terrepromise.ca/en_CA/shop/82-epinard-matador-spinacia-oleracea-819) : 15 à 30 cm de haut, 25 cm de large, port en rosette, grandes feuilles triangulaires vert foncé.
- ISHS, [comparaison de quatre cultivars](https://ishs.org/ishs-article/1416_35/) : 9 à 13 feuilles par plant, rosette de 15 à 20 cm de haut au cours de la saison ; un pétiole long donne une rosette semi-étalée.
- Vilmorin-Andrieux, [Les Plantes potagères, Épinard](https://fr.wikisource.org/wiki/Les_Plantes_potag%C3%A8res/%C3%89pinard) : feuilles sagittées chez la forme sauvage, plus amples et arrondies chez les formes cultivées, en rosette.
- Deep Green Permaculture, [Spinach growing guide](https://deepgreenpermaculture.com/2024/06/19/spinach-growing-guide/) : jusqu'à 30 cm de haut et de large.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m).

## Jugement à l'aveugle (version e, remplacée)

Lot 17, contre l'ancien module, la mâche et la laitue : la version e est nommée épinard par 3 juges sur 3, hésitants, deuxième hypothèse la blette. L'ancienne rosette basse n'est nommée par aucun (lue chou ou laitue). La version e comptait 60 triangles, d 0,32, h 0,156.

## Modèle

`epinard.js`, 56 triangles, 3 couleurs, d 0,32, h 0,183 (rapport hauteur sur emprise 0,57). Généré par Blender depuis `epinard.blend` (skill 3d). Huit feuilles de 7 triangles, d'une seule couleur chacune, longues de 17 à 22 cm et larges de 10 à 13 cm : trois au tour relevées de 40°, trois intermédiaires de 57°, deux au cœur de 68°. Ce module remplace la version e, le jugement ci-dessus ne porte pas sur lui.

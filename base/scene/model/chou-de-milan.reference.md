# Chou de Milan · fiche de référence

Plant adulte en milieu et fin de saison, au potager, la pomme formée au centre de sa rosette.

## Proportions
- Plant : 30 à 40 cm de haut, 45 à 60 cm d'emprise (Savoy King et Perfection : 30 cm × 45 cm ; Savoy Ace : 35 cm × 60 cm ; 'Di Piacenza' : 35 à 40 cm de haut). Rapport emprise sur hauteur ≈ 1,5. Écartement en rang 45 à 60 cm, cohérent avec l'emprise.
- Pomme : ronde, un peu aplatie (largeur sur hauteur ≈ 1,1), 15 à 25 cm de diamètre en culture de potager (les catalogues annoncent jusqu'à 30 cm pour les grosses variétés). Elle fait donc à peu près la moitié de la hauteur du plant et 35 à 40 % de son emprise. Elle est posée au ras de la rosette, son sommet dépasse les feuilles extérieures.
- Feuilles extérieures : 8 à 12 visibles, en rosette autour de la pomme, larges et rondes (limbe presque aussi large que long, 25 à 35 cm), courte côte blanc-vert. Elles partent du sol obliquement à 40-60° de la verticale, les plus jeunes relevées contre la pomme, les plus vieilles ouvertes et retombantes au bout. Pas de tige visible : le pied est caché sous la rosette.
- Limbe : entièrement cloqué (gaufré), avec un bord ondulé, frisé en vagues ; une nervure médiane claire, saillante.

## Traits qui font reconnaître, dans l'ordre
1. Le gaufrage : feuilles cloquées et bords ondulés, qui cassent la silhouette en vagues et la surface en bosses claires et creux sombres. Aucun autre chou ne l'a.
2. Une pomme ronde vert-jaune au centre, plus claire que la rosette, elle-même cloquée.
3. Une rosette ample vert sombre, basse et large, qui entoure la pomme sans la cacher.

## Confusions et ce qui sépare
- **Chou blanc** : pomme lisse, pâle, serrée, sur une collerette de feuilles lisses bleutées. Le Milan a des feuilles et une pomme cloquées, vert sombre et vert-jaune, sans reflet bleu.
- **Chou rouge** : même port que le chou blanc mais pourpre. Le Milan est vert.
- **Chou-fleur** : inflorescence blanc crème au centre, feuilles dressées lisses bleu-vert qui l'enferment. Le Milan a une pomme verte et des feuilles ouvertes.
- **Brocoli** : pied haut sur tige, tête vert très sombre granuleuse, feuilles bleutées longues. Le Milan est bas, sans tige, la tête est plus claire que les feuilles.
- **Laitue batavia** : rosette sans pomme dense, plus petite, vert tendre uniforme. Le Milan a une pomme distincte, plus claire, et une rosette vert sombre.

## Couleurs (quatre au plus)
- Sombre : `#2e5e27`, les feuilles extérieures, les creux du gaufrage.
- Moyen : `#5d8f3a`, le dessus des feuilles relevées, les plis.
- Clair : `#c3d77a`, la pomme (vert-jaune), et ses cloques.

## Sources
- Savoy Ace, Savoy King, Savoy Perfection, Savoy Express : fiches pépinières (plants.rogersgardens.com, plants.moananursery.com), hauteur et emprise du plant, diamètre de la pomme.
- 'Di Piacenza' : https://pepiniere.ca/en/products/w-savoy-winter-cabbage-di-piacenza (hauteur 35 à 40 cm, pomme 25 à 30 cm, feuilles vert sombre ridées).

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une douzaine de pixels avant l'exagération de la scène.

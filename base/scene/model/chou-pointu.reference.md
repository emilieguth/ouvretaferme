# Chou pointu · fiche de référence

Chou cabus à pomme pointue (types Cœur de bœuf, Pointu de Châteaurenard, Hispi, Caraflex), plant en pleine saison au potager, de la formation de la pomme à la récolte.

## Proportions
- Plant : 30 à 35 cm de haut à la pointe de la pomme, 40 à 50 cm d'emprise (rapport hauteur sur emprise ≈ 0,7 à 0,8). Les fiches commerciales disent 40 à 50 cm, chiffre de fin de saison, pomme montée comprise ; on garde la hauteur qui se déduit de la pomme et de son pied, pour que les proportions tiennent. L'écartement conseillé (40 cm en tous sens) borne l'emprise adulte : plus étroit et plus haut que le chou blanc, à feuillage plus dressé.
- Pomme : 20 à 23 cm de haut pour 10 à 12 cm de diamètre, soit presque deux fois plus haute que large. Forme d'obus : la plus grande largeur au tiers bas, un dos qui se resserre régulièrement jusqu'à une pointe nette, un pied arrondi. Portée par un trognon court, son pied à 8-10 cm du sol, sa pointe à 30-33 cm. Elle fait le quart de l'emprise et dépasse le feuillage d'une bonne moitié de sa hauteur.
- Feuilles d'enveloppe : deux ou trois, plus claires, appliquées contre la pomme jusqu'à sa mi-hauteur, le bord à peine décollé.
- Feuilles extérieures : 7 à 10 visibles, ovales arrondies (largeur ≈ 0,7 de la longueur), 20 à 25 cm de long dont un pétiole court. Elles partent du trognon, montent raides (55-65° de l'horizontale) puis s'ouvrent en coupe au bout. Ces valeurs tiennent ensemble : une feuille de 22 cm qui part à 3 cm de l'axe et monte à 60° avant de s'ouvrir porte son bout à 17-22 cm de l'axe (emprise 35 à 45 cm) et à 18-22 cm du sol, donc à mi-hauteur de la pomme, dont la moitié haute reste dégagée.
- Limbe : entier, lisse, à peine cireux, bord légèrement ondulé, nervure centrale claire, creusé en cuillère.

## Traits qui font reconnaître, dans l'ordre
1. Une pomme conique et pointue, vert clair lisse, en obus, dressée au centre et qui dépasse nettement du feuillage.
2. Une coupe de feuilles extérieures vert moyen, plus dressées que celles du chou blanc, qui s'ouvrent au bout.
3. Le contraste entre la pomme claire et le feuillage moyen, la pointe se découpant sur le ciel ou le sol.

## Confusions et ce qui sépare
- **Chou blanc** : pomme ronde, à peine plus large que haute, posée bas au creux d'une coupe large et gris-bleu. Le chou pointu a une pomme deux fois plus haute que large, finie en pointe, vert clair franc sans bleu, et un feuillage plus étroit et plus dressé.
- **Pë-tsaï** : pomme en tonneau à sommet plat ou arrondi, côtes blanches larges qui montent du pied, feuilles gaufrées vert tendre. Le chou pointu a une pointe, aucune côte blanche, et une pomme lisse.
- **Laitue romaine** : bouquet ouvert de feuilles dressées sans pomme serrée. Le chou pointu a une pomme fermée et lisse, détachée au centre.

## Couleurs (quatre au plus)
- Clair : `#d6eaa0`, la pomme (vert clair lisse).
- Moyen : `#97bb68`, les feuilles d'enveloppe contre la pomme.
- Sombre : `#5c8a48`, les feuilles extérieures (vert moyen, plus sombre que la pomme pour le contraste).

## Sources
- GRAB, essai de choux pointus 2014-2015 ([grab.fr/1361](https://grab.fr/1361), [grab.fr/316](https://grab.fr/316)) : pommes de 15 à 24 cm de haut pour 8 à 13 cm de diamètre selon les variétés, Pointu de Châteaurenard 20 à 23 cm × 10 à 12 cm, « en obus ».
- Gondian, [Chou pommé Cœur de bœuf moyen](https://www.bricomarche.com/p/chou-pomme-coeur-de-boeuf-moyen-de-la-halle-gondian/3182670012198) : plante de 40 à 60 cm, pomme conique.
- Caillard, [Cœur de bœuf des Vertus](https://www.bricomarche.com/p/chou-cabus-coeur-de-boeuf-des-vertus/3539829804317) : 40 cm entre plants en tous sens.
- King's Seeds, [Caraflex F1](https://www.kingsseeds.com/10940-Cabbage-Caraflex-F1-RHS-Award-of-Garden-Merit) : 40 cm de haut, 50 cm d'emprise ; Coolings, [Hispi](https://www.coolings.co.uk/shop/products/plants/vegetables/cabbage-hispi-multi-pack.html) : 40 cm de haut, 60 cm d'emprise (borne haute) ; Marshalls, [Pointed Hispi](https://marshallsgarden.com/products/cabbage-plant-pointed-hispi) : 40 à 50 cm.
- Wikipedia, [Pointed cabbage](https://en.wikipedia.org/wiki/Pointed_cabbage).

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une vingtaine de pixels. La pointe doit s'y lire.

# Aneth · fiche de référence

Plant adulte au potager, pendant la plus grande partie de sa saison : l'aneth est une annuelle semée en place qui monte vite, et de juin à septembre il se montre en tige dressée coiffée d'ombelles jaunes. Les graines brunes de fin d'été ne sont pas modelées.

## Proportions
- **Hauteur** : 60 à 100 cm (RHS), 50 à 60 cm et jusqu'à 1 m (Jardiner malin), 75 cm en été (Truffaut), jusqu'à 1 m (Flora of Somalia). On retient **80 cm** à la pointe de l'ombelle principale.
- **Emprise** : 0,1 à 0,5 m (RHS), 0,3 à 0,6 m (KPU). Imposée par la scène à **30 cm**. Le rapport hauteur sur emprise est donc d'environ **2,7** : le plant est une tige haute et étroite, pas une touffe.
- **Tige** : **une seule**, dressée, lisse, vert glauque, finement striée de clair. Elle se ramifie dans le tiers haut en **deux ou trois rameaux** qui portent chacun une ombelle plus petite, un peu plus bas que la principale.
- **Feuilles** : 10 à 20 cm (KPU, Flora of Somalia), jusqu'à 35 cm (RHS) ; trois ou quatre fois divisées en **lanières filiformes**, vert bleuté. Elles sont **alternes et espacées le long de la tige**, plus grandes en bas, réduites à une gaine et quelques fils en haut. Le feuillage est **clairsemé** : on voit la tige entre les feuilles, et aucune masse ne se forme au pied.
- **Ombelles** : composées, **5 à 15 cm** de large (KPU), 12 cm au plus (flore des Bahamas), **plates ou à peine bombées**, de 15 à 40 rayons inégaux portant chacun une ombellule de 15 à 25 fleurs **jaunes**. Sans involucre. La principale est la plus large, les secondaires font la moitié ou les deux tiers de son diamètre.

Recoupement : une ombelle principale de 12 cm sur une emprise de 30 cm en couvre les deux cinquièmes ; deux ombelles secondaires de 7 cm, portées par des rameaux ouverts à 30° depuis 55 cm de haut, s'écartent de 8 à 10 cm de l'axe et tiennent dans la demi-emprise de 15 cm. Une feuille basse de 18 cm ouverte à 50° s'écarte de 14 cm : elle donne l'emprise du bas. On exagère les ombelles ×1,3 pour qu'elles restent une tache jaune de deux ou trois pixels à 20 px/m.

## Traits qui font reconnaître, dans l'ordre
1. **Des ombelles jaunes, larges et plates comme des parasols**, au sommet d'une tige haute : la principale, et deux plus petites à côté et un peu plus bas.
2. **Une tige unique, haute et nue entre ses feuilles**, sans touffe au pied : la silhouette est un mât étroit coiffé d'un plateau.
3. Un feuillage **filiforme, clairsemé, vert bleuté**, posé en plumets espacés le long de la tige.

## Confusions et ce qui sépare
- **Fenouil** (`fenouil.js`) : bulbe blanc aplati au pied, plumet vert tendre large et dense sur les deux tiers hauts, pas de fleur en saison. L'aneth n'a pas de bulbe, son feuillage est rare et bleuté, et ce sont les ombelles jaunes qui coiffent le plant ; il est aussi deux fois plus étroit pour sa hauteur.
- **Carotte en fleur** : rosette de fanes au pied, ombelle **blanche**, bombée puis creusée en nid, souvent une fleur pourpre au centre. L'aneth a des ombelles **jaunes** et plates, et rien au pied.
- **Persil** : touffe basse et dense, vert sombre, feuilles à folioles pleines ; il ne fleurit que la deuxième année. L'aneth est trois fois plus haut et ses feuilles sont des fils.
- **Cosmos** : buisson rond et ramifié de feuilles filiformes, capitules isolés **roses, blancs ou orange** à cœur jaune, de profil en marguerite. L'aneth est un mât sans buisson, et ses fleurs sont des parasols plats d'un seul jaune.
- **Coriandre** (`coriandre.n.js`) : touffe basse de feuilles rondes, petites ombelles blanches. L'aneth n'a aucune feuille pleine.

## Couleurs (quatre au plus)
- Clair : `#e2cf3a`, les ombellules, jaune soufre légèrement verdi. Le plus fort contraste du plant, sur le trait qui le fait reconnaître.
- Moyen clair : `#9bb86a`, les rayons des ombelles et les rameaux, vert jaune clair, pour que le parasol se lise d'en dessous.
- Moyen : `#7aa08a`, les feuilles filiformes, vert bleuté (glauque).
- Sombre : `#4f7a52`, la tige principale.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une quinzaine de pixels de haut avant l'exagération de la scène.

## Sources
- RHS, *Anethum graveolens* : annuelle ou bisannuelle dressée de 60 à 100 cm, emprise 0,1 à 0,5 m, feuilles finement découpées bleu-vert jusqu'à 35 cm, ombelles plates de fleurs jaunes. https://www.rhs.org.uk/plants/43298/i-anethum-graveolens-i/details
- KPU Plant Database, *Anethum graveolens* : 0,3 à 0,6 m d'emprise, feuilles de 10 à 20 cm, ombelles composées de 5 à 15 cm, 15 à 25 fleurs jaunes par ombellule. https://plantdatabase.kpu.ca/Plant/angr
- NParks Flora & Fauna Web, *Anethum graveolens* : 0,9 à 1,5 m, emprise 0,6 à 0,9 m (cultures tropicales, plus vigoureuses). https://www.nparks.gov.sg/florafaunaweb/flora/6/4/6400
- POWO (Kew), *Anethum graveolens* : description générale, flore de Somalie, jusqu'à 1 m, feuilles jusqu'à 20 cm. https://powo.science.kew.org/taxon/urn:lsid:ipni.org:names:837530-1/general-information
- Jardiner malin, *Aneth* : 50 à 60 cm, jusqu'à 1 m, feuillage bleuté, ombelles jaunes de juillet à septembre, un pied tous les 20 cm. https://www.jardiner-malin.fr/fiche/aneth-semer-culture.html
- Truffaut, *Aneth* : 75 cm en été, feuillage léger bleuté, ombelles jaunes ; se distingue du fenouil par un feuillage plus bleuté. https://www.truffaut.com/aneth-varietes-plantation-culture.html

## Reprise
Trois juges à l'aveugle ont vu la t4 : un seul l'a nommée aneth, en hésitant, les deux autres ont lu colza ou moutarde en fleur. Les ombellules en losanges plats se lisaient comme des fleurs de crucifère en grappe, et dans le rang la tige nue dominait, le feuillage disparaissait.

Ce que la reprise change (tour r4, 119 triangles sur 120, mêmes quatre couleurs) :
- **Ombelle en parasol.** La principale porte 15 rayons fins (une lame de 2,6 mm) partis du même point, inégaux, les extérieurs plus nombreux et plus couchés, jusqu'à une tête presque plate de 20 cm de large. Chaque rayon porte une ombellule : un petit triangle jaune penché vers le dehors, et non plus un losange de pétales. Vue de profil, on voit les rayons converger sous la tête.
- **Candélabre.** Deux rameaux coudés partent de 58 et 66 cm, ouverts à 35 ou 38° de part et d'autre, et portent des ombelles de 8 et 7 rayons qui s'écartent de 12 à 15 cm de l'axe, sous la principale.
- **Mât monté.** La principale est à 94 cm de modèle au lieu de 78 (+20 %) ; la tige est plus fine (13 mm au pied, 5 mm au col) et en deux tronçons.
- **Feuillage présent.** Six plumets au lieu de cinq : trois feuilles basses couchées au pied, trois le long de la tige jusqu'à mi-hauteur. Chaque plumet est une nervure garnie d'éventails de lanières qui s'ouvrent vers le dehors, plus de surface qu'un fil seul.
- Proportions : 0,30 m d'emprise pour 0,78 m de haut, rapport 2,6.

Voisines à écarter : colza et moutarde (grappes allongées de fleurs à quatre pétales, sans rayons), fenouil (bulbe blanc au pied), carotte en fleur (ombelle blanche bombée, rosette de fanes).

Reste faible : les éventails des feuilles se lisent encore comme des lames vertes en gros plan plutôt que comme des fils, et dans le rang les ombelles secondaires ne sont que quelques points jaunes. Captures : `captures/aneth-n-r1-planche.png` à `aneth-n-r4-planche.png`.

## Jugement à l'aveugle (version r4)
Lot 29, trois juges. Un juge la nomme aneth (sûr, seconde hypothèse fenouil monté). Les deux autres lisent « fenouil monté (ou aneth) », hésitants : les trois réponses nomment l'aneth, et la seule confusion restante est avec le fenouil en fleur, son plus proche voisin. La version précédente était lue colza. Défaut restant : l'absence de bulbe est le seul trait qui la sépare du fenouil.

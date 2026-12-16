# Campanule · fiche de référence

Campanule à grosses fleurs (*Campanula medium*, « Canterbury bells »), campanulacées. Bisannuelle cultivée en fleur coupée : la première année une rosette, la deuxième une tige dressée, raide, ramifiée dans le haut, qui fleurit de mai à juillet. Le modèle montre le pied de deuxième année en fleur, planté en parterre : une touffe, posée par le socle à 0,7 fois l'emprise.

## Proportions
- Hauteur 0,5 à 1 m, emprise 0,1 à 0,5 m, port dressé, rosette basale de feuilles lancéolées jusqu'à 15 cm, tige feuillée qui porte les fleurs ([RHS, Campanula medium](https://www.rhs.org.uk/plants/29191/campanula-medium/details)). 0,7 à 1,3 m sur 0,1 à 0,3 m ([KPU Plant Database](https://plantdatabase.kpu.ca/Plant/came)).
- Feuilles basales pétiolées, lancéolées à elliptiques, 12 à 15 cm, bord denté ; feuilles de tige plus petites, sessiles, presque embrassantes ; tige robuste, hérissée de poils ([Earth.com, Canterbury bells](https://www.earth.com/plant-encyclopedia/Angiosperms/Campanulaceae/campanula-medium/en/)).
- Corolle de 4 à 5 cm sur 2 à 3,5 cm, en cloche ventrue, violette ou pourpre, plus grande en culture ; inflorescence en grappe terminale ([Flora of New Zealand, vol. IV](https://floraseries.landcareresearch.co.nz/taxa/f1b6cf67-427d-486e-bea9-a91fadcf9d24)). Fleurs de 5 à 6 cm, par une ou deux ([eFlora of India](https://efloraofindia.com/efi/campanula-medium/)).
- Unité modélisée, d'après la consigne du chantier : `d` 0,3 m, `h` 0,7 m, soit hauteur / emprise ≈ 2,3.
  - Rosette : 4 feuilles de 14 cm, velues, gris vert, presque couchées : 28 à 30 cm de diamètre, 8 cm de haut. Elle fait l'emprise.
  - Trois tiges dressées du cœur, la maîtresse droite jusqu'à 70 cm, deux latérales inclinées de 10 à 15°, plus courtes (55 et 60 cm), chacune avec une petite feuille sessile.
  - Neuf cloches de 40 à 70 cm de haut, **tout autour** des tiges, ouvertes vers le haut et le dehors (de la verticale à l'horizontale), la plus haute dressée dans l'axe de la tige maîtresse.
- Recoupement : neuf cloches écartées de 3 cm des tiges et longues de 8 cm sortent de 11 cm de chaque côté ; avec l'écart des tiges latérales (4 cm), la couronne fait 28 à 30 cm, le diamètre de la rosette. Hauteur sur emprise reste ≈ 2,3.
- Exagération pour l'écran : à 20 px/m, avec le facteur 2,5 de la scène, une cloche de 4,5 cm ferait 2 px. Les cloches sont portées à 8 cm sur 7 cm d'ouverture, pour rester des coupes violettes séparées et faire, de touffe en touffe, un tapis violet continu.

## Traits qui font reconnaître, dans l'ordre
1. De **grosses cloches** violettes, larges ouvertes, **dressées ou à l'horizontale**, qui montrent leur intérieur plus clair, **tout autour** des tiges.
2. Des **tiges dressées raides**, plusieurs par touffe, qui portent les cloches sur leur moitié haute.
3. Une **rosette basale** de feuilles lancéolées velues, gris vert, sous une tige presque nue.

## Confusions et ce qui sépare
- **Digitale** (`digitale.n.js`) : une seule hampe d'1,2 m, clochettes tubulaires **roses pendantes d'un seul côté**. La campanule : trois tiges, cloches **larges et ouvertes vers le ciel**, tout autour, violettes, moitié moins haute.
- **Delphinium** (`delphinium.n.js`) : épi bleu gentiane de fleurs **plates en étoile** à œil blanc, hampe deux fois plus haute que la touffe de lanières. La campanule : des **coupes creuses** dont on voit le fond clair, moins nombreuses et plus grosses, sur des tiges qui ne dépassent pas une colonne compacte.
- **Phacélie** (`phacelie.n.js`) : couronne de **crosses lavande pâle** serrées au sommet d'une touffe de dentelle vert franc. La campanule : violet soutenu en cloches séparées étagées sur la moitié haute, feuillage gris vert entier, en rosette au sol.

## Couleurs (quatre au plus)
- Accent : `#7b4fc4`, violet, l'extérieur des cloches : le plus fort contraste de la touffe, contre le gris vert.
- Clair : `#d8c6f2`, lilas pâle, le fond des cloches vu d'en haut : ce qui fait lire une coupe ouverte et non une boule.
- Moyen : `#7e9a68`, gris vert velouté, la rosette et les feuilles de tige.
- Sombre : `#4d6a3a`, vert foncé, les tiges.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), en tapis. Les cloches portent la reconnaissance et reçoivent le plus de triangles.

## Jugement à l'aveugle (lots 45 et 46, t5)
Au lot 45, un seul juge sur trois la nomme (les autres lisent un pois de senteur et une pensée). Au lot 46, revue à côté de la phacélie, elle est nommée par deux juges sur trois : le juge exigeant, avec certitude, et un juge Sonnet qui y lit une « campanule en grappe ». La t5 est posée, et une reprise la remplacera si elle la bat. Défauts relevés : des cloches en pyramides à facettes et une hampe maigre, sans feuilles.

## Jugement à l'aveugle (lot 48, r5 face à la t5)
La r5 est nommée campanule par les trois juges, une fois avec certitude, et la t5 par un seul. La r5 remplace la t5 : six cloches en tronc évasé, étagées sur deux tiges feuillées au-dessus d'une rosette pleine en étoile de cinq feuilles. Les trois tiges, les neuf cloches et la rosette de quatre feuilles décrites plus haut sont celles de la t5. Défauts relevés : des cornets tronqués sans corolle à cinq lobes, une silhouette à 64 px réduite à trois taches.

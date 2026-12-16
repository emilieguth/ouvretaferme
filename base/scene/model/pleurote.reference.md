# Pleurote · fiche de référence

Pleurote en huître (*Pleurotus ostreatus*) en pleine pousse sur un petit ballot de paille couché, d'où monte un bouquet. Ce n'est pas une plante : pas de feuille, pas de tige, pas de vert.

## Proportions
- Support : un petit ballot de paille couché, bas, deux fois plus long que large (environ 21 × 10 cm pour 4,5 cm de haut dans le modèle), jaune paille, serré par deux liens. Un bloc de kit mesure 25 × 20 × 20 cm pour 5 kg (lamycosphere.com). Le ballot reste plus bas que le bouquet : dressé et clair, il se lisait comme un tronc ou une colonne (tour t3, 1 juge sur 3).
- Chapeau : 5 à 10 cm de large le plus souvent en culture (étude INECOL sur paille d'orge : classe 5 à 9,9 cm la plus fréquente), jusqu'à 15 cm. Plus large que long, en éventail ou en coquille d'huître, plat à peine creusé, marge ondulée. Épaisseur 1 à 3 cm, la plus forte du côté de l'attache.
- Pied : latéral, très court ou absent. Le chapeau tient au bloc par son côté, les lames blanches descendent sur l'attache (décurrentes).
- Bouquet : 4 à 6 chapeaux soudés par le pied, qui se recouvrent. Les pieds se rejoignent en un faisceau clair, les chapeaux s'ouvrent autour et se relèvent, si bien qu'on voit d'un côté le dessus gris et de l'autre les lames crème.
- Recoupement : ballot de 21 cm de long, bouquet de 20 à 25 cm de large qui le déborde d'un côté, soit 35 cm d'emprise en diagonale pour 18 à 20 cm de haut (hauteur déduite de la forme par le modèle).

## Traits qui font reconnaître, dans l'ordre
1. Un bouquet de coquilles relevées, soudées par le pied, grises dessus et crème dessous : c'est le dessous clair plissé, visible sous le gris, qui dit champignon.
2. Le chapeau en éventail tenu par le côté, sans pied central, plus large que long, bombé.
3. Le ballot de paille bas et jaune, avec ses deux liens, qui ne ressemble ni à une tige ni à un tronc.

## Confusions et ce qui sépare
- **Champignon de Paris** : chapeaux ronds blancs en boule, sur un pied central, posés sur une motte brun noir. Le pleurote est gris, en éventail de travers, crème dessous, sur un ballot jaune.
- **Shiitake** : chapeaux roux ronds liserés de crème, à pied central, sur une bûche brune couchée. Le pleurote est gris taupe sur de la paille jaune, en coquilles relevées et non en parasols.
- **Chou-rave, chou kale** (lus par deux juges sur le tour t3) : des feuilles gris bleu empilées sur un tronc crème. Le gris du pleurote est un taupe chaud, sans bleu ni vert, et il n'y a plus de fût.
- **Cactus, aloès** (lu par un juge sur le tour t3) : une colonne claire à lames. Le support est couché, plus bas que le bouquet.

## Couleurs (quatre au plus)
- Sombre : `#81766e`, le dessus des chapeaux (gris taupe chaud ; le gris bleuté `#6f7a88` se lisait comme une feuille de chou).
- Clair : `#fff8e8`, les lames, sous les chapeaux et jusqu'au pied du bouquet.
- Paille : `#dcb85c`, le ballot.
- Lien : `#8a5a2b`, les deux ficelles du ballot.

## Sources
- Diamètre des chapeaux en culture sur paille : https://publicaciones.inecol.mx/Record/oai:oai.myb.ojs.inecol.mx:article-1715/Description?lng=es
- Format d'un ballot de culture : https://lamycosphere.com/en-de/products/organic-pleurotus-culture-balls
- Culture sur paille au potager : https://edito.seloger.com/materiaux-equipements/autour-jardin/cultiver-champignons-potager-article-23638_3.html

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`). Emprise 0,35 m, hauteur déduite de la forme (0,29 m au tour r5).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m).

## Jugement à l aveugle (lot 57, reprise r5)

3 juges sur 3 : « pleurote sur botte de paille » sûr, « champignon en caisse (pleurote) », « champignon de Paris ou pleurote ». Le ballot ficelé et le dessous crème ont tranché. Défaut nommé : les chapeaux à facettes peuvent passer pour des pierres, la silhouette seule reste un bloc.

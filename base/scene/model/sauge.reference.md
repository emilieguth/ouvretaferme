# Sauge officinale · fiche de référence

Sauge officinale (Salvia officinalis, Lamiacées), pied installé de deuxième ou troisième année, cultivé en ligne sur la planche ou isolé, jamais en parterre. Sous-arbrisseau persistant : la touffe de feuilles grises se voit toute l'année ; les épis fleurissent de juin à août puis sèchent. Le modèle montre la touffe feuillée avec quelques épis, état qui la fait reconnaître et qui dure le plus longtemps hors hiver.

## Proportions
- Espèce : sous-arbrisseau buissonnant et étalé, jusqu'à 75 cm de haut et autant de large, feuilles gris-vert finement veinées, oblongues, jusqu'à 6 cm de long et 2,5 cm de large ; courts épis bleu pâle au début de l'été ([RHS, Salvia officinalis](https://www.rhs.org.uk/plants/16356/common-sage/details)). Cultivars de 30 cm ('Kew Gold') à 60 cm ('Berggarten', [RHS](https://www.rhs.org.uk/plants/68040/berggarten-agm/details)).
- Jardinerie : 45 à 70 cm de haut à maturité ; feuilles pubescentes et bosselées, opposées sur des tiges carrées ; épis lavande de juin à août ([Espace pour la vie](https://espacepourlavie.ca/node/1646), [Truffaut](https://www.truffaut.com/sauge-officinale-vert-pot-de-1l.html), 40 cm entre les plants).
- Unité modélisée : une touffe de 50 cm d'emprise (`d` 0,5 m) et 50 cm de haut épis compris (`h` 0,5 m). Feuillage en dôme irrégulier de 50 cm de large et 38 cm de haut, posé sur le sol, fait de tiges dressées qui s'ouvrent de 15 à 30° de la verticale.
- Feuilles : ovales oblongues, rapport longueur / largeur ≈ 2,4, portées par paires opposées, chaque paire tournée d'un quart de tour sur la suivante (décussées), ascendantes à 30-50° au-dessus de l'horizontale. Une tige en porte quatre à six paires, les plus grandes en bas.
- Épis : quelques-uns par pied, lâches, faits de verticilles espacés, dépassant le feuillage de 10 à 15 cm. Ils sont plus courts, moins nombreux et moins serrés que ceux de la lavande, et ne forment pas de couronne.
- Recoupement : des tiges de 35 cm ouvertes à 25° rayonnent de 15 cm ; des feuilles de 12 cm (exagérées) ouvertes vers le dehors en ajoutent 10, soit 25 cm de rayon, l'emprise annoncée. 38 cm de feuillage et 12 cm d'épis font les 50 cm de haut.
- Exagération pour l'écran : à 20 px/m une feuille de 6 cm fait un pixel. Les feuilles sont portées à 12-15 cm, deux fois et demie la taille réelle, et réduites en nombre à une dizaine : c'est leur largeur qui fait la sauge, pas leur nombre.

## Traits qui font reconnaître, dans l'ordre
1. De grandes feuilles ovales, larges et épaisses, gris argenté, chacune lisible comme une pièce, qui donnent une touffe au contour feuillu et non hérissé.
2. Les feuilles par paires opposées, étagées sur des tiges dressées : la touffe est ajourée, on voit le dedans plus sombre entre les paires.
3. Quelques épis lâches mauves qui dépassent peu, en été.

## Confusions et ce qui sépare
- **Lavande** (`lavande.n.js`) : coussin gris de tiges fines, hérissé, surmonté d'une couronne dense d'épis violets serrés au bout de hampes nues. La sauge a des feuilles larges, pas d'aiguilles ni de lames, et deux ou trois épis mauve pâle seulement, plus bas : le violet n'y fait jamais une couronne. En silhouette : dôme feuillu aux bords arrondis contre coussin hérissé coiffé de piquets.
- **Romarin** (`romarin.n.js`) : vase vert sombre plus haut que large, rameaux hérissés d'aiguilles sur bois brun. La sauge est argentée, presque aussi large que haute, à feuilles larges, sans bois visible.
- **Thym** (`thym.n.js`) : coussin bas et fin, deux fois plus petit, bosselé, sans feuille lisible. La sauge est haute de 50 cm et chaque feuille se voit.
- **Consoude, oseille** : grandes feuilles vertes en rosette au sol. La sauge est grise et ses feuilles montent le long des tiges.

## Couleurs (quatre au plus)
- Clair : `#bcc6b2`, gris argenté, les feuilles du haut et du pourtour.
- Moyen : `#8d9c85`, gris-vert, les feuilles du bas et de l'intérieur.
- Sombre : `#4a5a45`, vert sombre, le cœur de la touffe et les tiges, qui fait l'ombre entre les paires.
- Accent : `#9b82c4`, mauve, les épis.

Le plus fort contraste est entre le gris argenté des feuilles et le cœur sombre.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Plantée en ligne ou isolée, pas en parterre : le modèle est un pied.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le pied fait une vingtaine de pixels. Les feuilles larges et grises portent la reconnaissance, les épis la confirment.

## Jugement à l'aveugle (lot 45, t5)
Nommée par deux juges sur trois, chaque fois avec hésitation : le juge exigeant, et un juge Sonnet qui a répondu « sauge ou menthe ». Le troisième y voit une menthe. Défauts relevés : deux épis seulement, chacun réduit à un cône sur une tige nue, sans verticilles étagés ; des feuilles sans texture gaufrée ; un feuillage pâle qui domine le rang et y cache presque les fleurs.

# Pomme · fiche de référence

Malus domestica, rosacées. Pommier adulte conduit en verger basse tige, en gobelet ou en axe peu contraint, en été, feuillé, au moment où les pommes rougissent.

## Proportions
- Tronc : la basse tige a un tronc de 0,6 à 0,8 m (ProSpecieRara, fiche des distances de plantation ; CRA-W, instructions de plantation : environ 0,60 m). Il est court, trapu, 15 à 20 cm de diamètre, un peu évasé au pied, souvent penché de quelques degrés.
- Hauteur et emprise : la taille finale suit le porte-greffe (CRA-W, choix du porte-greffe : petit buisson sur M9, gros buisson sur M26 et MM106). Le gobelet basse tige se plante à 4 à 5 m (Point Vert, fiches fruitiers) et la basse tige à 3,5 à 4,5 m entre les lignes (ProSpecieRara), ce qui borne l'emprise adulte. Retenu : **d = 3 m, h = 3,5 m**.
- Charpentières : le tronc se divise bas, vers 0,6 à 0,7 m, en trois à cinq charpentières ouvertes à 50 à 70° de la verticale, presque à l'horizontale, que le poids des fruits abaisse encore. On les voit sous le houppier.
- Houppier : de 1,1 m à 3,5 m du sol, soit 2,4 m de haut pour 3 m de large, rapport largeur sur hauteur ≈ 1,25. Le plus grand diamètre est bas, vers 1,7 à 2 m du sol, le sommet est aplati. Le contour est bosselé, en masses de feuillage portées chacune par une charpentière, pas une boule lisse ni une flèche.
- Feuilles : ovales, dentées, 5 à 10 cm, vert moyen dessus, duveteuses et plus pâles dessous. Illisibles une à une en jeu : elles font un feuillage assez dense, mat.
- Écorce : gris brun, écailleuse sur le vieux bois.
- Fruits : pommes rondes un peu aplaties de 6 à 8 cm, rouges ou rouges sur fond jaune, réparties dans tout le houppier, à la surface et sous les masses. Posées par le socle (ligne `FRUITS`), pas dans le modèle.

Les proportions tiennent ensemble : tronc de 0,65 m, charpentières de 1,2 m ouvertes à 55° qui arrivent à 1 m de rayon vers 1,35 m de haut, masses de 0,5 à 0,6 m de rayon posées dessus qui portent l'emprise à 3 m, sommet aplati à 3,5 m.

## Traits qui font reconnaître, dans l'ordre
1. Un houppier rond, bas et étalé, plus large que haut, au sommet aplati.
2. Un tronc court et trapu qui se divise bas en charpentières ouvertes, visibles sous le feuillage.
3. Un contour bosselé, en masses, et en saison de grosses pommes rouges semées dans tout le houppier (socle).

## Confusions et ce qui sépare
- **Poirier** : plus haut que large, pyramidal, branches dressées, sommet en pointe. Le pommier est plus large que haut, à sommet plat.
- **Cerisier** : plus grand, tronc plus long et lisse, charpentières montantes, houppier haut porté. Le pommier est bas, ses charpentières partent à l'horizontale.
- **Prunier** : port plus dressé et plus clair, houppier ovale et aéré, fruits petits et violets ou jaunes. Le pommier est dense, large, à gros fruits rouges.
- **Pêcher** : gobelet très ouvert, creux au centre, feuilles étroites et longues qui pendent, vert clair. Le pommier a le centre plein et un feuillage en masses rondes.
- **Figuier** : pas de tronc net, plusieurs tiges, très grandes feuilles lobées lisibles une à une, plus large encore. Le pommier a un tronc unique et un feuillage fin.
- **Noyer** (`noix.js`) : tronc clair plus long, couronne haute sur le tronc, feuillage plus clair, pas de fruits rouges. Le pommier a le houppier qui descend bas et une écorce gris brun.

## Couleurs (quatre au plus)
- Sombre : `#3f6f2c`, le dessous et le pourtour bas du houppier.
- Moyen : `#5e9a3a`, le dessus des masses, éclairé.
- Clair : `#84705c`, le tronc et les charpentières, gris brun.
- Accent des fruits (socle) : `#d42a22`, rouge pomme.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`), famille de repli `tree`.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où l'arbre fait une soixantaine de pixels.

## Sources
- https://www.prospecierara.ch/fileadmin/user_upload/prospecierara.ch/Pflanzen/Obst/Distances_plantations_arbres.pdf
- https://rwdf.cra.wallonie.be/sites/default/files/linked_docs/Fruits/3-Travaux/Plantation_instructions_Dewitte_Lateur.pdf
- https://rwdf.cra.wallonie.be/sites/default/files/linked_docs/Fruits/1-Choix/Choix_PorteGreffe.pdf
- https://magasin-point-vert.fr/sites/default/files/guides/014285-02_eso_447x210_fiches-conseils_fruitiers.pdf

## Jugement à l'aveugle (lot 53, t5 au banc, avec ses fruits)

3/3. Pommier pour les trois juges, tous hésitants : le fruit est une boule rouge sans forme de pomme, et le houppier se confond avec celui du prunier.

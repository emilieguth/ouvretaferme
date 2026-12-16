# Coquelicot (Papaver rhoeas) · fiche de référence

Touffe d'un pied adulte en pleine floraison, de mai à juillet, dans un parterre ou une bande fleurie. C'est l'état qui fait reconnaître le coquelicot et celui qu'il garde le plus longtemps : les fleurs se succèdent plusieurs semaines sur le même pied. Avant, ce n'est qu'une rosette de feuilles découpées gris-vert, qui se confond avec une jeune chicorée ou une mauvaise herbe.

## Proportions
- Hauteur du pied en fleur : 20 à 50 cm (flore de Crète), 50 à 90 cm pour la plupart des fiches, jusqu'à 1 m en sol riche. On retient **0,5 m**, celui d'une bande fleurie au potager.
- Emprise réelle de la touffe : **d = 0,2 m**, celle de la rosette basale et des tiges légèrement écartées. Rapport hauteur sur emprise environ **2,5** : une touffe haute et étroite, dont la masse est en tête.
- Feuilles : alternes, profondément découpées (pennatifides à pennatiséquées), à lobes dentés tournés vers la pointe, gris-vert et velues. Surtout en rosette basse (10 à 15 cm de long), quelques-unes, plus petites, sur le bas des tiges. Le haut des tiges est nu.
- Tiges : fines, raides, couvertes de poils raides écartés, peu ramifiées. Chaque tige porte une seule fleur au sommet.
- Fleur : solitaire, 5 à 10 cm de diamètre, quatre pétales ronds et froissés de 3 à 4,5 cm qui se recouvrent en coupe largement ouverte, rouge vif, souvent tachés de noir à la base. Au centre, une capsule verte entourée d'étamines noir bleuté : un cœur sombre bien lisible de près.
- Bouton : ovale, velu, vert, **penché vers le bas** en crosse au bout de sa tige, il se redresse à l'ouverture.
- Par pied au jardin : plusieurs fleurs ouvertes à la fois, à des hauteurs différentes, et des boutons penchés. On en dessine trois ouvertes et un bouton.
- Capsule mûre : globuleuse, 1 à 2 cm, couronnée d'un disque. Elle vient après la fleur et n'est pas dessinée.

## Traits qui font reconnaître, dans l'ordre
1. Des coupes rouge vif à quatre pétales, avec un cœur noir, portées en tête au-dessus de tout le reste.
2. De longues tiges nues et fines qui les portent, et un bouton penché en crosse.
3. Une rosette basse de feuilles découpées gris-vert, en dessous, qui ne monte pas.

## Confusions et ce qui sépare
- **Tomate, fraise, piment** (le rouge en jeu) : le rouge y est un fruit rond posé dans le feuillage ou pendu dessous. Le coquelicot porte son rouge en coupes plates ouvertes vers le ciel, au sommet, au-dessus d'un feuillage bas et clairsemé.
- **Safran** : coupes lilas, posées bas dans l'herbe, fils rouges. Le coquelicot est quatre fois plus haut, ses coupes sont rouges à cœur noir et portées sur des tiges nues.
- **Tournesol** : une seule grande fleur jaune sur une tige épaisse et feuillue de 2 m. Le coquelicot a plusieurs petites fleurs rouges sur des tiges fines.
- **Pavot somnifère** : feuilles larges et glauques qui embrassent la tige, fleur mauve ou blanche. Le coquelicot a des feuilles fines découpées et du rouge vif.
- **Anémone, tulipe rouge** : feuilles en lanières ou en rubans, tige courte et épaisse, fleur fermée en gobelet. Le coquelicot ouvre sa coupe à plat et penche ses boutons.

## Couleurs (quatre au plus)
- Accent : `#d8281e`, les pétales, rouge vif : le plus fort contraste, sur le trait qui fait reconnaître.
- Sombre : `#231c22`, le cœur (étamines et tache noire).
- Moyen : `#6f8a4c`, la rosette et le bouton (gris-vert velu).
- Clair : `#9cb36a`, les tiges, plus claires que les feuilles pour se lire fines sur le sol.

## Sources
- Flore de Crète, description (hauteur 20 à 50 cm, pétales de 3 à 4,5 cm, capsule de 1 à 2 cm) : https://www.cretanflora.com/papaver_rhoeas_text.html
- Wikipédia, Papaver rhoeas (fleur de 5 à 10 cm, quatre pétales, tache noire, latex) : https://www.wikipedia.org/wiki/Red_poppy
- NC State Extension, Papaver rhoeas (port, hauteur) : https://plants.ces.ncsu.edu/plants/papaver-rhoeas/
- HerbiGuide, Field Poppy (jusqu'à 1 m, peu ramifié, feuilles pennatiséquées) : https://www.herbiguide.com.au/Descriptions/hg_Field_Poppy.htm
- Naturblick, Papaver rhoeas (poils écartés de la tige, boutons penchés) : https://naturblick.museumfuernaturkunde.berlin/species/portrait/274?lang=en

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d avec un léger désordre. Le modèle est une touffe, et le rang doit se lire en tapis rouge continu piqué de noir, au-dessus d'un sol vert clairsemé.

## Jugement à l'aveugle (version t4)
Lot 34, trois juges. Les trois le nomment coquelicot, sûrs, sur les fleurs rouges à cœur noir au bout de longues tiges grêles ; seconde hypothèse pavot ou anémone rouge. Défaut nommé : le feuillage de base se réduit à trois pointes au lieu de feuilles découpées, et la silhouette est presque vide sous les fleurs.

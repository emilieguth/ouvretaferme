# Bleuet · fiche de référence

*Centaurea cyanus* (syn. *Cyanus segetum*), astéracées. Touffe en pleine floraison, au début de l'été, semée en parterre ou en bande fleurie. C'est l'état qu'elle garde la plus grande partie de sa saison au jardin : la floraison s'étale de juin à août.

## Proportions
- Hauteur : 40 à 80 cm selon la variété, jusqu'à 1 m pour la forme sauvage dans les céréales. Retenu : **60 cm**.
- Emprise d'un pied : **25 cm** (consigne). Rapport hauteur sur emprise ≈ 2,4 : une touffe étroite et haute, en colonne qui s'évase en haut.
- Tige : dressée, raide, anguleuse, ramifiée dans sa moitié supérieure en candélabre lâche. Chaque ramification se termine par un seul capitule. Un pied porte 5 à 10 capitules ouverts en même temps, à des hauteurs étagées sur le dernier tiers.
- Feuilles : grises vertes, cotonneuses. Celles du bas, découpées, ont presque disparu à la floraison ; celles de la tige sont **linéaires**, étroites (3 à 6 mm), longues de 3 à 10 cm, dressées le long de la tige. Le feuillage est maigre : on voit à travers la touffe.
- Capitule : 2 à 3 cm de diamètre chez la forme sauvage, 3 à 4 cm chez les variétés de jardin. Fleurons du bord grands, en entonnoir, étalés et frangés, d'où un **disque plat en étoile dentelée**, tourné vers le haut ou vers l'extérieur. Cœur un peu plus sombre, bleu violacé. Dessous, un involucre ovoïde de bractées vertes bordées de noir.
- Échelle d'écran : à 20 px/m et avec l'exagération ×2,5 de la scène, un capitule réel de 3 cm ferait 1,5 px. Le modèle le porte à 5 cm de diamètre pour qu'il reste un point bleu lisible, sans changer leur nombre ni leur étagement.

## Traits qui font reconnaître, dans l'ordre
1. Un semis de **petits disques bleu vif** nombreux et étagés, chacun au bout de sa tige, au-dessus d'une touffe claire.
2. Une silhouette **haute, étroite et aérée** : des tiges raides, presque nues, qui se ramifient en haut. On voit le sol à travers.
3. Un feuillage **gris vert** (pas vert franc), fait de lanières fines dressées.

## Confusions et ce qui sépare
- **Coquelicot**, son voisin de bande fleurie : peu de fleurs mais grandes (5 à 10 cm), en **coupe** ouverte à quatre pétales, rouge à cœur noir, sur des tiges fines et souples, avec des boutons **penchés** ; feuilles découpées vert franc en rosette basse ; touffe plus basse (30 à 60 cm) et plus ronde. Le bleuet s'en sépare sans la couleur : **beaucoup de petits disques plats** et non quelques grandes coupes, une **colonne raide et étroite** qui dépasse le coquelicot, aucune fleur penchée, et un feuillage gris en lanières sans rosette au pied.
- **Nigelle de Damas** : fleur bleue de même taille, mais feuillage en résille très fin, vert vif, en buisson bas et dense. Le bleuet a des tiges nues et grises, une touffe plus haute et plus claire.
- **Chicorée sauvage** : fleur bleue en étoile, mais plus pâle, posée **le long** des tiges, contre elles, sur une plante d'un mètre et plus. Le bleuet porte chaque fleur seule **au bout** d'une branche.
- **Ciboulette** : pompons ronds mauves sur hampes, brins pleins et verts. Le bleuet a des disques plats bleus, et des tiges ramifiées.

## Couleurs (quatre au plus)
- Clair : `#5b93f7`, les fleurons du bord (bleu bleuet vif, un peu saturé pour tenir en jeu).
- Accent : `#2a2f86`, le cœur de chaque capitule, bleu nuit : le contraste le plus fort de la touffe, sur le trait qui fait reconnaître.
- Moyen : `#9db497`, les lanières des feuilles de tige (gris vert).
- Sombre : `#58744f`, les tiges, qui tracent le V et le candélabre.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d, soit tous les 17,5 cm. Le modèle est une touffe ; le tapis se lit par la répétition, la rotation et le désordre que pose le socle.

## Sources
- [Bleuet, Centaurée bleuet, areq.net](https://areq.net/lang/fr/Cyanus_segetum.html) : tige dressée, anguleuse, ramifiée, jusqu'à un mètre ; feuilles de tige linéaires, celles de la base pennatipartites et disparues à la floraison ; involucre à bordure noirâtre frangée.
- [Fiche Cyanus segetum, Parc national de la Vanoise](https://geonature2.vanoise-parcnational.fr/geonature/api/media/taxhub/93680_75_Cyanus_segetum.pdf) : un capitule par ramification.
- [RHS, Centaurea cyanus 'Blue Boy'](https://www.rhs.org.uk/Plants/344159/Centaurea-cyanus-Blue-Boy/Details), ['Jubilee Gem'](https://www.rhs.org.uk/plants/371879/centaurea-cyanus-jubilee-gem/details) : 45 à 80 cm, feuilles lancéolées gris vert, capitules de 3 à 4 cm.
- [Centaurea cyanus, Museum für Naturkunde Berlin](https://naturblick.museumfuernaturkunde.berlin/species/portrait/286?lang=en) et [UK South West wildflowers](https://uksouthwest.net/wildflowers/asteraceae/centaurea-cyanus.html) : jusqu'à 80 cm à 1 m, capitules jusqu'à 3 cm, feuilles supérieures étroites.

Recoupement : 60 cm de haut pour 25 cm d'emprise et 7 capitules de 5 cm étagés sur le dernier tiers (40 à 60 cm) tiennent ensemble : à cette hauteur, des branches qui s'ouvrent de 15 à 25° depuis une fourche à mi-hauteur s'écartent de 10 à 12 cm de l'axe, ce qui donne l'emprise.

## Jugement à l'aveugle (reprise r5)
Lot 37, trois juges. Les trois le nomment bleuet, sûrs, sur les capitules bleu vif à bord dentelé et cœur sombre au bout de tiges grêles ; seconde hypothèse lin. La t5 n'avait que 1 sur 3 (lin ×2). Défaut nommé par le juge exigeant : dans le rang, la fleur se lit bleue mais plus comme un bleuet, et la silhouette ne sert à rien. Port à 0,50 m, sous la fiche.

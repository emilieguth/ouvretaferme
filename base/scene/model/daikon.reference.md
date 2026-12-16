# Daikon · fiche de référence

Radis d'hiver japonais à longue racine blanche (type aokubi, « cou vert », le plus cultivé), plant en pleine saison au potager, de l'été à la récolte d'automne. Il ne monte à fleur qu'au printemps suivant : la hampe n'est pas celle du potager.

## Proportions
- Racine : cylindre long et épais, 30 à 40 cm de long (20 à 60 cm selon la variété) pour 5 à 10 cm de diamètre, soit un rapport longueur sur diamètre de 4 à 6. Le fût reste presque droit sur toute sa longueur, l'épaule est arrondie et plate, le bout s'effile peu.
- Part hors de terre : un tiers de la racine en général, jusqu'aux deux tiers chez les variétés vigoureuses, soit 10 à 15 cm qui se dressent au-dessus du sol. La partie exposée au soleil verdit : chez l'aokubi le haut de la racine et le collet sont vert pâle, le reste est blanc.
- Feuillage : rosette de 30 à 60 cm de haut, dressée au cœur et un peu ouverte autour, 10 à 15 feuilles. La longueur des feuilles est voisine de celle de la racine (20 à 40 cm). Les feuilles partent du sommet de la racine, sur un pétiole court ; elles s'ouvrent à 20-45° de la verticale et retombent peu au bout. L'emprise est de 40 à 60 cm.
- Ces valeurs tiennent ensemble : une feuille de 35 cm ouverte à 35° monte de 29 cm au-dessus d'une racine qui dépasse de 12 cm, d'où un plant d'environ 40 cm de haut sur 40 cm d'emprise, dans la fourchette des sources.
- Limbe : pennatifide à lyré, découpé jusque près de la nervure en 6 à 10 paires de lobes, le lobe terminal plus grand. Vert moyen, rude.
- Pour le jeu : la racine est exagérée environ deux fois en diamètre, comme les autres racines du chantier, pour que le cylindre blanc tienne plusieurs pixels à 20 px/m.

## Traits qui font reconnaître, dans l'ordre
1. Un gros cylindre blanc dressé qui sort de terre d'une main, plus haut que large, à épaule plate.
2. Un collet vert pâle au sommet du cylindre, sous la rosette.
3. Une rosette dressée de grandes feuilles découpées vert moyen, plus haute que la racine visible.

## Confusions et ce qui sépare
- **Navet** : boule blanche ronde coiffée de violet, rosette basse qui retombe. Le daikon est un cylindre dressé, deux fois plus haut que large, sans violet, sous des feuilles dressées.
- **Panais** : collet crème en cône évasé qui affleure au ras du sol, feuillage penné à folioles sur côtes. Le daikon sort franchement de terre en colonne droite, blanc pur, et son feuillage est une rosette de feuilles découpées sans côte nue.
- **Radis botte** : petite racine rose à bout blanc, touffe de quatre feuilles. Le daikon est blanc et vert, quatre fois plus gros, sous un feuillage ample.
- **Radis rave** : petite boule rouge vif au ras de la terre. Rien de rouge sur le daikon.
- **Poireau** : fût blanc dressé lui aussi, mais coiffé d'un éventail de rubans plats bleu-vert. Le daikon a des feuilles découpées en rosette et un fût plus court et plus gros.

## Couleurs (quatre au plus)
- Clair : `#f5f3ea`, le fût de la racine (blanc).
- Moyen : `#5f9a3e`, les feuilles (vert moyen).
- Pâle : `#c9dc9a`, le collet et le haut de la racine (vert pâle, proche du blanc pour ne pas lui disputer le contraste).
- Sombre : aucun ; le plus fort contraste est entre le blanc du fût et le vert des feuilles, et le sol sombre autour.

## Sources
- Deep Green Permaculture, [Daikon growing guide](https://deepgreenpermaculture.com/2025/08/16/daikon-growing-guide/) : racine de 20 à 60 cm sur 5 à 10 cm, rosette de grandes feuilles profondément lobées de 30 à 60 cm, un tiers de la racine hors de terre, jusqu'aux deux tiers.
- OQLF, [radis](https://vitrinelinguistique.oqlf.gouv.qc.ca/fiche-gdt/fiche/2082624/radis) : daikon de 5 à 10 cm de diamètre, 15 à 50 cm de long.
- Jardiner malin, [Daikon](https://www.jardiner-malin.fr/fiche/daikon.html) : feuillage d'environ 25 cm, longues feuilles découpées en rosette.
- Nippon.com, [catalogue des ingrédients japonais](https://www.nippon.com/es/japan-topics/c15325/) : l'aokubi, plus de 90 % du marché, a le haut de la racine vert ; environ 30 cm.
- Specialty Produce, [Daikon Radish Leaves](https://specialtyproduce.com/produce/Daikon_Radish_Leaves_24156.php) : feuilles très découpées en rosette depuis le sommet de la racine.
- World Crops, [Daikon](https://world-crops.com/daikon/) : racine de 20 à 35 cm, la longueur des feuilles égale celle de la racine.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une dizaine de pixels.

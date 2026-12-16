# Radis rave · fiche de référence

Radis rond rouge de printemps (type « 18 jours », Cherry Belle, Rond écarlate), plant en pleine saison au potager, de la formation de la racine à la récolte, trois à quatre semaines après le semis. Le radis ne monte à fleur que s'il est oublié : la hampe n'est pas celle du potager.

## Proportions
- Racine : une boule rouge vif, lisse, de 2 à 2,5 cm de diamètre à la récolte (jusqu'à 4 cm si on tarde). Ronde, à peine plus large que haute, terminée en dessous par une radicelle fine. Semée en surface, elle affleure : la moitié haute ou les deux tiers sortent de terre, le bas reste dans le sol.
- Feuillage : 15 à 20 cm de haut, en petite rosette dressée qui part du sommet de la boule, 15 cm d'emprise environ. Ces valeurs tiennent ensemble : une feuille de 16 cm ouverte à 25-30° de la verticale monte d'environ 14 cm au-dessus de la boule et porte à 7-8 cm de l'axe, d'où un plant d'environ 17 cm de haut sur 15 cm d'emprise.
- 4 à 6 feuilles par plant à la récolte, de longueurs inégales (les plus jeunes au cœur, plus courtes).
- Limbe : obovale à lyré, un lobe terminal arrondi large et, en dessous, une ou deux paires de petits lobes ; un pétiole court, vert clair. Feuille tendre, vert clair à vert moyen, nettement plus claire et plus petite que celle de la betterave.
- Pour le jeu : la boule est exagérée environ deux fois (organe signature ×2, comme les autres racines du chantier), et reste nettement plus petite que celle du navet. Le feuillage garde sa hauteur : c'est le rapport « petite boule, rosette haute et étroite » qui fait l'espèce.

## Traits qui font reconnaître, dans l'ordre
1. Une petite boule rouge vif, entière, sans blanc ni violet, qui affleure au ras du sol.
2. Une petite rosette dressée et étroite de feuilles vert clair, plus haute que large, qui part du sommet de la boule.
3. La taille : c'est le plus petit plant du potager, serré dans le rang.

## Confusions et ce qui sépare
- **Navet** : racine plus grosse, blanche, coiffée de violet, rosette basse et ouverte qui retombe. Le radis est rouge en entier, plus petit, et ses feuilles se dressent.
- **Betterave** : racine rouge sombre, presque violacée ; grandes feuilles vert sombre, brillantes, aux pétioles et nervures rouges. Le radis est rouge vif et clair, ses feuilles vert clair, sans rouge dans le feuillage.
- **Radis botte** : boule rose prolongée d'une pointe blanche, bien sortie de terre. Le radis rave est rouge écarlate en entier et reste au ras du sol.
- **Fraisier** : touffe basse de feuilles trifoliées, fruits rouges posés autour et pendants. Le radis porte sa boule sous les feuilles, au centre, et ses feuilles montent.

## Couleurs (quatre au plus)
- Clair : `#86c24a`, les feuilles (vert clair tendre).
- Moyen : `#e3203a`, le haut de la boule (rouge vif écarlate).
- Sombre : `#9e1029`, le bas de la boule, dans l'ombre de la terre (rouge foncé), pour que la boule se lise ronde et posée.

## Sources
- GRAB, [CRT 2023, variétés de radis rond sous abris](https://grab.fr/wp-content/uploads/2024/07/CRT2023_Varietes-Radis-rond-sous-abris.pdf) : feuillage des radis ronds rouges de 15 à 21 cm.
- Botanical Interests, [Cherry Belle Radish Seeds](https://www.botanicalinterests.com/products/Cherry-Belle-Radish-Seeds) : fanes de 6 à 8 cm au stade jeune, racine ronde de 2 à 2,5 cm ; récolter avant 4 cm.
- NC State Extension, [Raphanus sativus](https://plants.ces.ncsu.edu/plants/raphanus-raphanistrum-subsp-sativus/common-name/mooli) : Cherry Belle, racine ronde rouge de 2 cm.
- RHS, [Raphanus sativus 'Cherry Belle'](https://www.rhs.org.uk/plants/119402/raphanus-sativus-cherry-belle/details) : feuilles lobées de 15 à 20 cm de haut.
- Pépinière, [Cherry Belle](https://www.pepiniere.ca/en/products/os-radis-cherry-belle) : feuillage compact de 15 à 20 cm.
- Truffaut, [Radis de 18 jours](https://www.truffaut.com/radis-18-jours-en-sachet-726030.html) : racine de 1,5 à 2 cm de diamètre.
- Gondian, [Radis rond écarlate](https://www.bricomarche.com/p/radis-rond-ecarlate-race-loto-gondian/3182670010330) : plant de 10 à 20 cm, semis en surface pour une racine ronde.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait quelques pixels : la boule rouge doit y rester un point vif sous un trait vert clair.

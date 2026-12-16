# Radis botte · fiche de référence

Radis demi-long rose à bout blanc (type « de 18 jours », « French Breakfast »), plant au potager pendant les trois à quatre semaines de sa culture, de la racine formée à la récolte en botte.

## Proportions
- Racine : demi-longue, cylindrique, le bout arrondi puis vite effilé en radicelle. 4 à 6 cm de long (jusqu'à 6-8 cm pour les lignées les plus longues), 1,5 à 2 cm de diamètre : la racine est environ trois fois plus longue que large. Rose vif à rouge rosé sur les deux tiers du haut, blanc net sur le tiers du bas.
- Le haut de la racine affleure : l'épaule rose sort de terre de 1 à 2 cm, le reste est enterré. Pour le jeu, la racine est exagérée environ deux fois, comme les autres racines du chantier, et montrée entière au-dessus du sol pour que le bout blanc se voie.
- Feuillage : 10 à 15 cm de haut dans les essais sous abri, 20 cm au plus sur les fiches commerciales. Port compact et dressé, une petite touffe qui part directement du sommet de la racine. Emprise d'environ 10 à 15 cm. Ces valeurs tiennent ensemble : avec une racine de 5 cm dont 2 hors de terre, le plant monte à 12 à 17 cm, aussi haut que large.
- 5 à 8 feuilles par plant, petites, lyrées comme celles du navet : un lobe terminal arrondi et une ou deux paires de petites oreilles près du pétiole. Vert franc à vert moyen, rudes.

## Traits qui font reconnaître, dans l'ordre
1. Une racine allongée en bâtonnet, rose vif sur le haut, terminée par un bout blanc net : la ligne de partage rose et blanc est le signe.
2. La racine affleure, droite, le rose au-dessus du sol.
3. Une petite touffe de feuilles dressées, pas plus large que haute, qui ne cache pas la racine.

## Confusions et ce qui sépare
- **Radis rave** : racine ronde, rouge vif entière, presque sans blanc. Le radis botte est allongé, deux à trois fois plus long que large, et son bas est blanc.
- **Navet** : racine ronde et large, blanche dessous et violette dessus, rosette basse et ouverte de grandes feuilles. Le radis botte est étroit, rose et non violet, et sa touffe est petite et dressée.
- **Carotte** : racine orange en cône pointu, enterrée, feuillage haut et finement découpé en plumet. Le radis botte est rose et blanc, cylindrique à bout arrondi, et ses feuilles sont pleines, lyrées, courtes.
- **Betterave** : grosse racine ronde rouge sombre, pétioles rouges. Le radis botte est rose vif, étroit, à pétioles verts.

## Couleurs (quatre au plus)
- Clair : `#f6f1ea`, le bout blanc de la racine.
- Moyen : `#ec3f76`, la racine rose vif (proche de l'accent `#e0457b` de `base/scene/model/species.json`, plus saturé).
- Sombre : `#4f8a35`, les feuilles (vert franc plus sombre que la couleur `leaf`, pour que la racine porte le plus fort contraste).

## Sources
- GRAB, [Variétés de radis long sous abris, essai 2019-2020](https://www.grab.fr/wp-content/uploads/2024/07/CRT2020_Varietes-Radis-long-sous-abris.pdf) : racines de 4 à 6 cm, 6 à 8 cm pour « De 18 jours » et « French Breakfast » ; feuillage de 7 à 10 cm, 10 à 12 cm pour ces deux variétés.
- Truffaut, [Radis de 18 jours](https://www.truffaut.com/sachet-graines-radis-de-18-jours-50-gratuit.html) : racine de 3 à 4 cm, 1,5 à 2 cm de diamètre.
- Bricomarché, [Radis de 18 jours, Vilmorin](https://www.bricomarche.com/p/radis-de-18-jours-bio-gm-vilmorin/3182670015236) : 4 à 5 cm de long, 1,5 cm de diamètre, port compact.
- Bricomarché, [Radis de 18 jours, Gondian](https://www.bricomarche.com/p/radis-de-18-jours-gondian/3182670010156) : hauteur totale de 20 cm.
- RHS, [Raphanus sativus 'French Breakfast 3'](https://www.rhs.org.uk/plants/119405/raphanus-sativus-french-breakfast-3/details) : racine d'environ 6 cm sur 2 cm, feuilles d'environ 20 cm.
- Sakata, [French Breakfast](https://sakatavegetables.com/vegetable/french-breakfast/) : racine cylindrique de 5 à 7 cm, rouge à bout blanc.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une dizaine de pixels.

# Bourrache · fiche de référence

*Borago officinalis*, boraginacées. Annuelle semée au printemps en parterre ou en bordure de potager, en fleur de juin aux gelées : c'est l'état qu'elle garde la plus grande partie de sa saison, une grosse touffe velue sur laquelle les fleurs se renouvellent sans cesse.

## Proportions
- Hauteur : 45 à 75 cm selon les sources, jusqu'à 1 m en sol riche. Retenu : **60 cm** (consigne).
- Emprise : 30 à 50 cm. Retenu : **45 cm**. Rapport hauteur sur emprise ≈ 1,3 : une touffe ronde et large, plus massive que haute à l'œil, parce que le feuillage occupe toute la moitié basse.
- Feuilles de la base : en rosette, **larges et ovales**, pointues, 10 à 20 cm de long pour 5 à 7 cm de large, sur un court pétiole ailé. Gris vert, couvertes de poils raides, gaufrées, à nervure médiane marquée. Elles s'étalent à 50 à 70° de la verticale et forment un dôme bas d'environ 25 cm.
- Tiges : creuses, épaisses, velues, 2 à 4 par pied, dressées puis ramifiées au-dessus du dôme. Les feuilles de tige sont plus petites, sans pétiole, embrassantes.
- Inflorescence : des cymes lâches en crosse au bout des branches, sur des pédicelles arqués : les fleurs **penchent**, tournées de côté et vers le bas.
- Fleur : 2 cm de diamètre, **étoile à cinq pétales pointus**, bleu ciel à bleu vif, au centre un **cône noir** d'anthères qui pointe hors de la fleur. Les boutons sont rosés.
- Échelle d'écran : à 20 px/m, avec l'exagération ×2,5 de la scène, une fleur de 2 cm ferait 1 px. Le modèle la porte à 9 cm d'envergure et ne garde que quatre fleurs, pour que chaque étoile reste une tache bleu clair lisible au-dessus du gris.

## Traits qui font reconnaître, dans l'ordre
1. Une **grosse touffe gris vert** de larges feuilles ovales qui couvre le sol : le feuillage est la masse, pas un fond de tiges.
2. Au-dessus, quelques **étoiles bleu ciel penchées**, à cœur noir, portées de côté au bout de tiges qui sortent du dôme.
3. Le gris vert terne et velu du feuillage, plus pâle que le vert franc des légumes voisins.

## Confusions et ce qui sépare
- **Bleuet**, voisin de parterre : colonne étroite et aérée de tiges grêles presque nues, capitules **bleu vif** frangés tournés vers le haut. La bourrache est une **masse large et basse** de grandes feuilles, ses étoiles sont **bleu ciel**, pointues à cinq branches, et penchées de côté.
- **Consoude**, sa cousine : touffe plus haute et plus sombre de feuilles en lance dressées, clochettes violet rose en paquet. La bourrache a des feuilles ovales étalées, gris vert clair, et des étoiles bleues ouvertes.
- **Nigelle** : feuillage en résille fine, aucune feuille large. **Chicorée sauvage** : grande plante maigre d'un mètre, fleurs bleues collées le long des tiges.
- **Laitue, blette** : rosette pleine sans fleurs ; la bourrache porte toujours ses étoiles bleues au-dessus.

## Couleurs (quatre au plus)
- Clair : `#8fbcf0`, les pétales (bleu ciel, un peu saturé pour tenir en jeu).
- Accent : `#1d1b24`, le cône d'anthères, noir : le contraste le plus fort, au cœur de l'étoile.
- Moyen : `#86a07a`, le dessus des grandes feuilles (gris vert velu).
- Sombre : `#56704b`, les tiges et les feuilles de tige.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d, soit tous les 31 cm. Les dômes se touchent et font un tapis gris vert piqué de bleu clair.

## Sources
- [RHS, Borago officinalis](https://www.rhs.org.uk/plants/57301/wd/details) : 0,5 à 1 m de haut, 0,1 à 0,5 m d'emprise, feuilles ovales à poils raides, cymes ramifiées de fleurs étoilées bleu vif de 2 cm.
- [Food Plants International, Borago officinalis](https://echocommunity.org/resources/5516ba16-bdb0-42dd-85f0-e72429c441aa) : 45 à 75 cm de haut, 45 cm d'emprise, fleurs à centre noir en grappes au bout des branches.
- [VicFlora, Borago officinalis](https://vicflora.rbg.vic.gov.au/flora/taxon/8b54b63d-13d2-4ae6-a5bc-d27495df506e) : 30 à 80 cm, feuilles de 4 à 20 cm sur 2 à 7 cm, fleurs de 15 à 25 mm.
- [Cretan Flora, Borago officinalis](https://www.cretanflora.com/borago_officinalis_text.html) : feuilles de base ovales à lancéolées, pétiolées, de 5 à 20 cm.
- [NC State Extension, Borago officinalis](https://plants.ces.ncsu.edu/plants/borago-officinalis) : 48 à 97 cm de haut, 30 à 40 cm de large.
- [Techno-science, Bourrache officinale](https://www.techno-science.net/fr/definitions/bourrache-officinale) : rosette de base, plante très velue, inflorescence en crosse.

Recoupement : six feuilles de 20 cm partant d'un cœur de 3 cm et ouvertes à 60° de la verticale s'écartent de 18 à 20 cm de l'axe, soit l'emprise de 45 cm, et montent à 10 à 15 cm, arquées jusqu'à 25 cm pour les plus dressées. Les tiges florales, partant du cœur et inclinées de 15 à 30°, atteignent 60 cm en restant dans l'emprise.

## Jugement à l'aveugle (version t5)
Lot 40, trois juges. Le juge exigeant la nomme bourrache, sûr, sur les étoiles bleu clair à cône noir et les larges feuilles gris-vert ; les deux autres écrivent « myosotis ou bourrache », la bourrache donnée comme meilleure piste. Comptée comme l'aneth et la marguerite. Défaut nommé : les fleurs sont dressées au bout de tiges nues au lieu de pencher en grappes, et les feuilles sont lisses.

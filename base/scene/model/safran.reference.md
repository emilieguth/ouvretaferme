# Safran (Crocus sativus) · fiche de référence

Touffe d'un bulbe en pleine floraison, en octobre, au potager. C'est l'état qui fait reconnaître le safran et celui où on le récolte. Hors floraison, la touffe n'est qu'une herbe fine qui se confond avec n'importe quel gazon.

## Proportions
- Hauteur de la touffe en fleur : 10 à 15 cm (catalogues de bulbes), jusqu'à 20 à 30 cm pour les feuilles en fin d'hiver (cahier des charges d'une appellation européenne). En floraison, feuilles et fleurs sortent ensemble, les feuilles à peine plus hautes que les fleurs.
- Emprise réelle d'une touffe : d = 0,12 m. Plantation en rangs serrés, bulbes à 8 à 10 cm sur le rang en jardin, 5 à 20 cm dans les essais de plein champ (Mashhad, Maku).
- Rapport hauteur sur emprise de la touffe en fleur : environ 1,1 à 1,3.
- Fleurs : 1 à 3 par bulbe au jardin (1,5 en moyenne dans l'essai de Kaboul, 7 à 8 pour un vieux bulbe vigoureux). On en dessine trois, pour une touffe de bulbe adulte.
- Fleur : une coupe (gobelet) de six tépales mauves, 3 à 4 cm de diamètre ouverte, 4 à 5 cm de haut. Elle part d'un long tube blanchâtre qui sort directement de terre, sans tige feuillée : la fleur est posée bas, à 6 à 10 cm du sol.
- Stigmate : trois filaments rouge vif de 2,5 à 3 cm, qui dépassent de la coupe et retombent souvent par-dessus le bord. Trois étamines jaunes, plus courtes.
- Feuilles : 5 à 11 par bulbe, linéaires, très étroites (2 à 3 mm), vert sombre à nervure blanche, dressées puis arquées vers l'extérieur.

## Traits qui font reconnaître, dans l'ordre
1. Des coupes mauves ouvertes, posées bas parmi l'herbe, avec du rouge vif qui en sort (les stigmates).
2. Un tapis continu de touffes basses le long du rang, plus de mauve que de vert vu de dessus.
3. Des feuilles d'herbe très fines et sombres qui dépassent à peine les fleurs, arquées en gerbe.

## Confusions et ce qui sépare
- **Ciboulette** : pompons mauves ronds et pleins, portés sur des hampes au-dessus d'une brosse haute et dense de brins (25 à 30 cm). Le safran est deux fois plus bas, ses fleurs sont des coupes ouvertes à six pointes posées dans le feuillage, et elles portent du rouge.
- **Colchique** : coupe rose sans aucune feuille à la floraison, étamines jaunes, pas de rouge. Le safran a toujours sa gerbe d'herbe fine et ses fils rouges.
- **Crocus de printemps** : même coupe, mais stigmate orange court qui ne sort pas, et pas de rang au potager. On ne peut pas l'écarter sur la forme, seulement sur le rouge et le rang.
- **Lavande, origan, thym** : sous-arbrisseaux gris-vert à épis ou bouquets de petites fleurs, port en coussin ligneux. Le safran n'a ni bois ni épi.
- **Touffe d'herbe, poireau jeune** : pas de fleur ; c'est le safran hors floraison, d'où le choix de le montrer fleuri.

## Couleurs (quatre au plus)
- Clair : `#b18ad9`, l'intérieur et le haut des tépales (lilas).
- Moyen : `#7c55a8`, le bas de la coupe et le tube (violet plus sourd, les veines).
- Sombre : `#3d6b35`, les feuilles.
- Accent : `#d6301c`, les stigmates, rouge vif : le plus fort contraste, sur le trait qui fait reconnaître.

## Sources
- Commission européenne, registre des indications géographiques, cahier des charges d'un safran (hauteur jusqu'à 20 à 30 cm, fleur à six segments pourpres) : https://ec.europa.eu/geographical-indications-register/eambrosia-public-api/api/v1/attachments/85122
- Peter Nijssen, Crocus sativus (hauteur 10 à 12 cm, feuilles et fleurs simultanées) : https://www.nijssenbulbs.com/crocus-herfstbloeiend/2174-crocus-sativus-2174.html
- Essai de densité à Kaboul (fleur de 2,8 à 3,8 cm, 1,5 fleur par plant) : https://nuijb.nu.edu.af/index.php/nuijb/article/download/121/69/223
- Essais iraniens de distance de plantation (5 à 25 cm) : https://hsc.areeo.ac.ir/article_56259.pdf
- Guide de culture (stigmate en trois fils de 2,5 à 3 cm, feuilles linéaires à bande blanche) : https://spice.alibaba.com/spice-basics/saffron-crocus-plant

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Fleur en parterre : le socle pose les touffes à 0,7 × d avec un léger désordre ; le modèle est une touffe, et le rang doit se lire en tapis mauve continu piqué de rouge.

## Jugement à l'aveugle (version t4)
Lot 32, trois juges. Les trois le nomment safran, sûrs, sur les stigmates rouges dans des coupes mauves ; seconde hypothèse colchique ou crocus d'ornement. Défaut nommé par les trois : dans le rang, ce n'est qu'un pointillé mauve, seul le gros plan tranche.

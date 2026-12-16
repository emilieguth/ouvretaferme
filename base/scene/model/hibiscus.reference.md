# Hibiscus (roselle, bissap) · fiche de référence

*Hibiscus sabdariffa*, type buissonnant cultivé pour ses calices. Plant adulte en fin d'été, au potager, ramifié, en fleurs. Les calices rouges sont posés par le socle (ligne `FRUITS` du compte rendu) : le modèle dessine le plant sans eux et laisse les tiges rouges dégagées pour les recevoir.

## Proportions
- Hauteur : sous-arbrisseau annuel dressé et buissonnant, jusqu'à 2,4 m sous les tropiques (Morton) ; un marchand de semences donne 1,2 à 2,5 m. En saison courte de potager, retenir **1,5 m**.
- Emprise : 60 à 90 cm selon le même marchand, seule valeur trouvée. Retenir **0,8 m**, donc rapport largeur / hauteur ≈ **0,53**.
- Port : une tige centrale et **trois ou quatre branches qui partent près de la base** et montent presque aussi haut qu'elle (Botany Brisbane : tiges dressées, vertes à rouge sombre, ramifiées près de la base). Un faisceau de baguettes dressées, pas une colonne unique, pas un buisson rond.
- Tiges et pétioles : lisses, cylindriques, **rouge sombre**.
- Feuilles : alternes, limbe de 8 à 15 cm sur 6 à 14 cm, pétiole de 4 à 12 cm. Celles du bas et du milieu sont **découpées en trois à cinq lobes étroits** presque jusqu'à l'attache, celles du haut parfois simples. Feuillage clair, qui laisse voir les tiges.
- Recoupement : une branche qui s'écarte de 20 cm de l'axe, un pétiole de 8 cm et un limbe de 15 cm donnent 0,4 m de rayon, ce qui tient avec 0,8 m d'emprise.
- Fleurs : solitaires à l'aisselle des feuilles, en entonnoir, 8 à 10 cm, **jaune pâle à cœur pourpre**, un jour chacune. Deux ou trois ouvertes à la fois en vrai ; le modèle en porte cinq, grossies, parce que deux juges sur trois ne nommaient pas l'espèce sans elles.
- Calices (socle) : charnus, rouge vif, en toupie pointue, 3 à 3,5 cm de large à maturité, un par aisselle, serrés le long des tiges sur les deux tiers hauts.

## Traits qui font reconnaître, dans l'ordre
1. **Les calices rouge vif en chapelet le long des tiges** (socle).
2. **Les tiges et pétioles rouge sombre**, dressés en faisceau depuis la base, visibles à travers le feuillage.
3. **Les feuilles en patte, à trois ou cinq lobes étroits.**
4. Quelques fleurs jaune pâle à cœur pourpre.

## Confusions et ce qui sépare
- **Gombo** : une seule tige verte, de grandes feuilles palmées larges en étages, gousses vertes dressées. L'hibiscus est ramifié dès la base, rouge de tige, à lobes étroits, et porte des toupies rouges.
- **Rose trémière** : hampe unique garnie de grandes fleurs colorées sur toute sa hauteur, feuilles rondes à la base. L'hibiscus n'a que de rares fleurs pâles, et du rouge sur le bois, pas sur les fleurs.
- **Coton** : buisson vert plus bas et plus large, feuilles à lobes larges, capsules blanches. L'hibiscus est plus haut que large, rouge de tige, sans blanc.
- **Piment** : buisson bas (0,6 m) à feuilles entières, fruits rouges allongés et pendants. L'hibiscus est deux fois et demie plus haut, à feuilles découpées, et ses calices sont dressés contre la tige.
- **Aubergine** : buisson en vase aussi large que haut, charpente pourpre, feuilles ovales entières gris vert, gros fruits violets pendants.

## Couleurs (quatre au plus)
- Sombre : `#8a1f2b`, tiges et pétioles, rouge sombre.
- Moyen : `#3f7d34`, les limbes, vert franc.
- Clair : `#f6ecc0`, les pétales crème.
- Accent : `#6e1f45`, le cœur pourpre des fleurs.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`). Famille de repli `tall`.
- Ce qui doit marcher : le rang à 20 px/m, où le plant fait environ 75 pixels de haut avec l'exagération ×2,5.

## Sources
- Julia Morton, *Fruits of Warm Climates*, « Roselle » : sous-arbrisseau annuel dressé et buissonnant jusqu'à 2,4 m, tiges lisses, cylindriques, typiquement rouges, calice à cinq grands sépales et collerette ([lien](https://growables.com/informationVeg/HibiscusJuliaMorton.htm)).
- PROSEA, *Hibiscus sabdariffa* : limbe de 8 à 15 cm sur 6 à 14 cm, pétiole de 4 à 12 cm, feuilles du bas à 3, 5 ou 7 lobes profonds, celles du haut parfois simples ([lien](https://prosea.prota4u.org/view.aspx?id=2173)).
- NC State Extension, roselle : feuilles alternes palmatilobées à 3 ou 5 lobes ([lien](https://plants.ces.ncsu.edu/plants/hibiscus-sabdariffa/common-name/maple-leaf-hibiscus)).
- Botany Brisbane : tiges dressées vertes à rouge sombre, ramifiées près de la base ([lien](https://www.botanybrisbane.com/?p=10873)).
- Pépinière.ca, semences de roselle : hauteur 1,2 à 2,5 m, étalement 60 à 90 cm, seule source pour l'emprise ([lien](https://www.pepiniere.ca/en/products/roselle-seeds)).
- Largeur du calice mûr (3 à 3,5 cm) : source de faible qualité, à tenir pour un ordre de grandeur.

## Jugement à l'aveugle (lot 52, r3 au banc avec ses calices)

3 juges sur 3 nomment la roselle (deux sûrs, un hésitant avec le ricin). Tiges rouges, calices rouges charnus en chapelet, fleurs crème à cœur pourpre et feuilles palmées lobées se lisent de loin. La t3 (lot 50) était à 1 sur 3, lue comme un groseillier ou un piment. Sans les calices du socle, la silhouette du plant seul ne dit pas l'espèce.

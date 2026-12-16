# Physalis (coqueret du Pérou) · fiche de référence

Plant adulte en pleine saison (août à octobre), au potager, cultivé en annuelle sans tuteur. Les lanternes mûres ne sont pas dans le modèle : elles seraient posées par le socle (`FRUITS`), à proposer au codeur (voir plus bas). La planche ne les montre pas.

## Proportions
- Hauteur : 0,7 à 1 m en culture annuelle (Truffaut 80 cm, description française ancienne 0,70 à 1 m, VicFlora « jusqu'à 1 m ») ; 1,5 m et plus seulement en pérenne ou palissé. Retenir **0,8 m**.
- Emprise : 0,8 à 1,5 m (Promesse de Fleurs 80 cm, World Plants 1 à 1,5 m), plantation à 60 × 80 cm qui se referme. Retenir **1,1 m**. Rapport largeur / hauteur ≈ **1,4** : un buisson plus large que haut, le contraire de la tomate (0,35).
- Port : une tige courte qui se ramifie dès le pied en quatre ou cinq branches velues, ouvertes à 50-70° de la verticale, arquées, qui s'étalent et finissent presque à l'horizontale. Le dessus est un dôme bas et aplati, pas une colonne.
- Feuilles : alternes, ovales à **base en cœur** et **pointe effilée**, 6 à 13 cm de long sur 4 à 7 cm de large, bord entier ou à quelques dents larges et ondulées, molles et **duveteuses**, vert grisé. Pétiole de 2 à 3 cm. Portées presque à plat, un peu retombantes, de sorte que le dessus du plant se lit comme un tapis de cœurs.
- Recoupement : cinq branches de 55 cm qui partent à 60° puis s'arquent s'écartent d'environ 45 cm du pied et culminent vers 50 cm ; les feuilles qui se dressent au bout ajoutent 10 à 15 cm de haut et autant d'emprise, ce qui donne 0,75 à 0,8 m de haut sur 1,1 m d'emprise. Les proportions tiennent.
- Fleurs : petites cloches jaunes à cinq taches brunes, pendantes, invisibles en jeu.
- Lanternes : calice accrescent, enflé en papier, 3 à 5 cm, en cœur pointu à cinq arêtes, vert puis **beige orangé**, pendant sous les feuilles, le long des branches, à mi-hauteur du buisson.

## Traits qui font reconnaître, dans l'ordre
1. **Les lanternes de papier beige orangé, pendantes** sous le feuillage (posées par le socle) : le seul signe propre à l'espèce, celui qui doit avoir le plus fort contraste, clair et chaud sur vert gris.
2. **Un buisson bas, large et étalé, sans tuteur**, en dôme aplati, plus large que haut.
3. **Des feuilles en cœur à pointe effilée, vert grisé**, entières et non découpées, sur des tiges ramifiées qui s'écartent du pied.

## Confusions et ce qui sépare
- **Tomate** : colonne haute (1,6 m) et étroite contre un tuteur clair, feuilles composées découpées en folioles dentées, vert franc sombre. Le physalis est deux fois plus bas, plus large que haut, sans tuteur, ses feuilles sont entières et en cœur.
- **Aubergine** : port dressé, plus haut que large, grandes feuilles ovales gris vert, épaisses, en chapeau au sommet, fruits violets. Le physalis est étalé et bas, ses feuilles sont plus petites, en cœur à pointe, plus vertes, et le feuillage couvre le buisson jusqu'au bout des branches.
- **Poivron** : buisson dressé, trapu, feuilles lancéolées lisses et brillantes vert sombre. Le physalis est mat et grisé, plus étalé.
- **Pomme de terre** : touffe basse et étalée aussi, mais feuilles composées vert sombre et fleurs blanches au sommet. Le physalis a des feuilles entières en cœur et vert grisé.

## Couleurs (quatre au plus)
- Clair : `#9cb27f`, le dessus des feuilles hautes, vert grisé duveteux.
- Moyen : `#6f8a59`, les feuilles basses et du pourtour, à l'ombre du dôme.
- Sombre : `#4e5a36`, les tiges, brun vert, qui se voient sous le feuillage là où pendront les lanternes.
- Réservé au socle : `#e0a65a`, les lanternes beige orangé, le plus fort contraste du plant.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le plant fait une cinquantaine de pixels de large et une quarantaine de haut avec l'exagération ×2,5.

## Sources
- VicFlora, *Physalis peruviana* : arbuste éphémère jusqu'à 1 m, densément pubescent, feuilles jusqu'à 6 × 4 cm, pointe acuminée, base cordée, bord entier ou faiblement lobé ([lien](https://vicflora.rbg.vic.gov.au/flora/taxon/8ef5031d-0da3-4cbc-a4a8-2d3db12625dd)).
- Plants of South Eastern New South Wales : feuilles jusqu'à 13 cm sur 4 cm, base cordée, bord entier ou faiblement denté ([lien](https://apps.lucidcentral.org/plants_se_nsw/text/entities/physalis_peruviana.htm)).
- World Plants : hauteur 1 à 1,5 m, emprise 1 à 1,5 m ([lien](https://worldplants.ca/display.php?id=10135)).
- Promesse de Fleurs, *Physalis peruviana* : 80 cm de haut et de large, port buissonnant, grandes feuilles velues, 70 cm entre plants ([lien](https://promessedefleurs.ie/vegetable-gardens/vegetable-garden-a-to-z/physalis-peruviana.html)).
- Wikipedia, *Physalis peruviana* : feuilles veloutées en cœur, calice en lanterne de papier ([lien](https://en.wikipedia.org/wiki/Physalis_peruviana)).
- Truffaut, coqueret du Pérou : 80 cm de haut à maturité ([lien](https://www.truffaut.com/coqueret-du-perou-100-graines-physalis-peruviana.html)).
- Kiepenkerl Physalis (Bloomling) : plantation à 60 × 80 cm ([lien](https://www.bloomling.ch/en-CH/kiepenkerl/physalis-2?sai=334)).

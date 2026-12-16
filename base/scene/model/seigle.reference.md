# Seigle · fiche de référence

*Secale cereale*, poacées. Céréale à paille semée dense en plein champ à l'automne. Le modèle la montre à l'épiaison (mai-juin), quand les chaumes ont fini de monter et que toute la plante est encore gris bleuté : c'est l'état qui la sépare le mieux du blé, par la couleur autant que par la taille.

## Proportions
- Hauteur : chaumes de 40 à 120 cm (Flora of New Zealand), jusqu'à 1,5 m (VicFlora), et les seigles de population cultivés pour la paille montent à 1,5-1,8 m. Retenu : **1,5 m**, la plus haute des céréales à paille.
- Emprise : une touffe de talles serrées (« stems grow close together in compact tufts », Go Botany), qui s'évase à peine. Retenu : **0,3 m** en tête, 6 à 8 cm au pied. Rapport hauteur sur emprise = 5 : une gerbe très étroite.
- Chaumes : 6 à 8 talles visibles, fins, dressés, nus sur leur moitié haute, inclinés de 2 à 6° de la verticale. Bleu vert, couverts d'une pruine blanchâtre (Minnesota Seasons).
- Feuilles : linéaires, peu nombreuses, dans la moitié basse et jusqu'aux deux tiers, cassées en genou et retombantes. Elles ne font pas la silhouette.
- Épi : 5 à 15 cm sans les barbes (VicFlora), 0,7 à 2 cm de large, **mince, aplati**, dressé puis **arqué**, penché à maturité. Il occupe le dernier dixième de la plante.
- Barbes : 2 à 5 cm (VicFlora), moyennes, un peu écartées, sur toute la longueur de l'épi.
- Recoupement : chaume de 1,25 m + épi de 0,2 m arqué = 1,45 à 1,5 m ; un chaume incliné de 6° sur 1,25 m s'écarte de 13 cm, donc l'emprise de 0,3 m en tête tient avec un pied de 6 cm.
- Rapport dessiné : la scène borne l'exagération d'un plant haut, et affiche celui-ci dans 0,75 m × 2,4 m, soit un rapport de 3,2. Le modèle est dessiné dans ce rapport (gerbe de 0,47 m en tête pour 1,5 m), et déclare `d` 0,3 et `h` 1,5.
- Échelle d'écran : à 20 px/m et ×2,5, un épi de 12 cm fait 6 px de long et moins de 1 px de large. Le modèle le porte à 36-41 cm sur 12 cm, barbes en plus, sur quatre talles seulement, et épaissit les chaumes à 3-5 cm : jugé à l'aveugle, un épi plus petit se lisait comme le plumeau d'un roseau.

## Traits qui font reconnaître, dans l'ordre
1. La **hauteur et la finesse** : une gerbe de longs chaumes nus, cinq fois plus haute que large, qui dépasse toutes les autres céréales.
2. L'**épi long, mince, plat, un peu arqué**, à deux rangs de grains, frangé de barbes moyennes parallèles, d'une paille pâle qui tranche sur le chaume : c'est lui qui dit « céréale ».
3. La **teinte glauque** des chaumes et des rares feuilles du bas, sans rien de doré.

## Confusions et ce qui sépare
- **Blé** : 0,9 m, épi dressé, compact, doré, sans barbes. Le seigle est presque deux fois plus haut, bleuté, et son épi est mince, arqué et barbu.
- **Orge** : 0,8 m, épi penché à très longues barbes blondes en pinceau. Le seigle est deux fois plus haut, ses barbes sont courtes (une frange, pas un pinceau) et pâles sur du vert bleu, pas blondes.
- **Avoine** : panicule lâche d'épillets pendants. Le seigle porte un épi plein, d'une seule pièce.
- **Poireau** : fût blanc épais et éventail de feuilles plates bleutées, 0,5 m. Le seigle n'a ni fût ni éventail, et porte des épis.
- **Ciboulette, ail** : touffes basses de brins ou de feuilles, pompons mauves pour la ciboulette. Le seigle est cinq fois plus haut et s'achève en épis.
- **Maïs** : une seule canne épaisse à larges feuilles. Le seigle est une gerbe de fils.
- **Roseau, miscanthus, canne de Provence** (lus à l'aveugle sur la version d'avant) : feuilles nombreuses tout le long de la tige, plumeau au sommet, même vert bleu partout. Le seigle n'a que deux feuilles en bas, des chaumes nus, et un épi net d'une autre couleur.

## Couleurs (quatre au plus)
- Sombre : `#4f8580`, les feuilles (vert bleu profond).
- Moyen : `#7ba7a6`, les chaumes (gris bleuté glauque).
- Clair : `#d7dcae`, les épis (paille pâle tirant sur le gris vert) : le trait qui fait reconnaître, et le seul qui ne soit pas bleuté.
- Accent : `#f0e8b4`, les barbes (paille claire).

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Semé dense : le socle pose les touffes à 0,7 × d, tous les 21 cm, comme une fleur en parterre. Les épis se touchent et font une nappe claire bleutée portée par une paroi de chaumes.
- Pas de fruits posés par le socle : l'épi est dans le plant.

## Sources
- [VicFlora, Secale cereale](https://vicflora.rbg.vic.gov.au/flora/taxon/3af816eb-eda1-4161-ab00-c9d7c8e1f434) : jusqu'à 1,5 m, épi dense de 5 à 15 cm sans les barbes, penché à maturité, barbes de 2 à 5 cm.
- [Flora of New Zealand, Secale cereale](https://www.nzflora.info/factsheet/taxon/Secale-cereale-subsp-cereale.html) : chaumes de 40 à 120 cm, épi de 10 à 30 cm sur 0,7 à 2 cm, barbes de 1,5 à 6,5 cm.
- [Minnesota Seasons, cereal rye](https://minnesotaseasons.com/Plants/cereal_rye.html) : chaume bleu vert couvert d'une pruine blanchâtre.
- [Washington NWCB, cereal rye](https://www.nwcb.wa.gov/weeds/cereal-rye) : épi terminal un peu aplati, 8 à 15 cm.
- [Go Botany, Secale cereale](https://gobotany.nativeplanttrust.org/species/Secale/cereale) : tiges serrées en touffes compactes.

## Jugement à l aveugle (lot 56, reprise r5)

2 juges sur 3 : « seigle ou blé », « seigle » ; le troisième lit orge ou blé, seigle en second. La teinte bleutée du chaume a tranché. Défaut nommé : épi peu contrasté sur le fond.

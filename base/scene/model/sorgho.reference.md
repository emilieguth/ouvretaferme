# Sorgho grain (Sorghum bicolor) · fiche de référence

Sorgho grain de plein champ, semé en rangs, de l'épiaison à la récolte : panicule sortie, grains formés qui roussissent. C'est l'état qui dure d'août à octobre et celui où on le reconnaît.

## Proportions
- Hauteur : les sorghos grain cultivés sont des types nains, autour de 1 m à 1,5 m panicule comprise (Earth@Home : type grain « environ 1 m » ; les flores donnent 1 à 6 m pour l'espèce entière, sorghos fourragers et à balais compris). Retenu h = 1,5 m.
- Tige : une seule, droite, pleine, robuste, 2 à 3 cm de diamètre, sans ramification en peuplement serré.
- Feuilles : 8 à 20 selon le type (Earth@Home), une dizaine sur un type nain, alternées sur deux rangs opposés. Limbe en ruban de 30 à 100 cm sur 5 à 10 cm (Kew), à nervure médiane claire. Sur un type nain, 40 à 60 cm de long : elles partent à 30-40° de la verticale, s'arquent et retombent, plus courtes et plus raides que celles du maïs.
- Emprise : semis à 10 à 13 cm sur le rang, rangs à 40 à 75 cm (Chambres d'agriculture, guide Ecophytopic). Le pied est serré par ses voisins, d = 0,4 m. Rapport hauteur sur emprise de 3,75 : une colonne.
- Panicule : terminale, dressée, compacte, ovoïde à elliptique, 10 à 40 cm de long (flores), 20 à 30 cm sur 8 à 12 cm sur un type grain, portée par un pédoncule qui la sort de 10 à 20 cm au-dessus de la dernière feuille. Grains ronds de 4 mm, serrés, roux à brun rouille à maturité.
- Aucun épi sur la tige, aucune soie.

Recoupement : dix feuilles sur 1 m de tige donnent un nœud tous les 10 à 12 cm ; un pédoncule de 15 cm puis une panicule de 30 cm mènent à 1,5 m ; des feuilles de 45 cm arquées qui retombent s'écartent de 20 cm de chaque côté, soit 0,4 m d'emprise. La panicule fait le cinquième de la hauteur et le tiers de l'emprise en largeur.

## Traits qui font reconnaître, dans l'ordre
1. Une grosse massue rousse, dressée, compacte et ovoïde, en tête de tige, dégagée au-dessus du feuillage.
2. Une tige unique et droite, à feuilles en ruban arquées sur deux rangs, comme un petit maïs.
3. Rien au flanc de la tige : ni épi, ni soies.

## Confusions et ce qui sépare
- **Maïs** : même tige et mêmes rubans, mais un plumet mâle fin et paille au sommet, à branches écartées, et un ou deux épis vert clair collés au flanc. Le sorgho a une seule masse pleine, rousse, au sommet, et une tige nue de tout épi. Il est aussi plus bas et plus étroit.
- **Millet** : panicule dorée, plus lâche ou en chandelle, qui se courbe et retombe. Celle du sorgho est rousse, ovoïde et reste droite dans l'axe de la tige.
- **Amarante** : cordons rouge carmin à pourpre qui pendent, feuilles ovales larges, tige rougeâtre. Le sorgho a des rubans étroits, du brun roux et non du rouge, et rien ne pend.
- **Poireau** : rubans en éventail depuis le sol, sans tige ni tête.

## Couleurs (trois)
- Sombre : `#4a8431`, les rubans.
- Moyen : `#93b552`, la tige et le pédoncule, vert clair.
- Accent : `#ad4b2a`, la panicule, roux rouille, d'une seule teinte, le plus fort contraste avec le feuillage. Un second ton en bande (brun en bas, ou roux clair en haut) a été essayé et retiré : il dessinait un calice ou un gland.

## Sources
- Kew, Plants of the World Online, Sorghum bicolor (limbe de 30 à 100 cm, panicule de 4 à 50 cm, ouverte ou contractée) : https://powo.science.kew.org/taxon/urn:lsid:ipni.org:names:422090-1/general-information
- Earth@Home, morphologie du sorgho (type grain d'environ 1 m, 8 à 20 feuilles, panicule de 10 à 40 cm) : https://evolution.earthathome.org/grasses/andropogoneae/sorghum-morphology/
- Grasses of Africa, Naturalis (limbe de 5 à 10 cm de large) : https://grasses-africa.linnaeus.naturalis.nl/linnaeus_ng/app/views/species/taxon.php?id=54424
- Brevets de variétés de sorgho grain (USPTO), définition des mesures : longueur et largeur de panicule, exsertion du pédoncule au-dessus de la dernière feuille, forme cylindrique, elliptique, ovale ou ronde : https://image-ppubs.uspto.gov/dirsearch-public/print/downloadPdf/8969672
- Chambres d'agriculture des Hauts-de-France, fiche sorgho (rangs à 40 à 75 cm) : https://old-hautsdefrance.chambres-agriculture.fr/fileadmin/user_upload/National/FAL_commun/publications/Hauts-de-France/Fiche_Sorgho_mono-coupe.pdf
- Ecophytopic, guide (10 à 13 cm entre graines, 50 à 75 cm entre rangs) : https://geco.ecophytopic.fr/documents/20182/21720/upload_00004876_pdf.pdf

Aucune source consultée ne chiffre la panicule d'un type grain nain (20 à 30 cm sur 8 à 12 cm) ni la longueur de ses feuilles (40 à 60 cm) : ces valeurs sont prises dans les fourchettes de l'espèce et restent à confirmer sur une fiche variétale.

## Contraintes du chantier
- Contrat `build(THREE, helpers)`, voir `base/scene/CLAUDE.md`. Plafond **300 triangles**, **4 couleurs** (`base/scene/test/ModelSentinel.t.php`).
- Pas de fruit posé par le socle : la panicule est dans le plant, c'est elle qui fait l'espèce.
- Ce qui doit marcher : la vue « jeu » de la planche (rang à 20 px/m), où le rang se lit en haie verte étroite coiffée d'une ligne de massues rousses.

## Jugement à l'aveugle (lot 55, t5)

3/3. Sorgho pour les trois juges (un sûr) : tige de canne, feuilles en ruban, massue rousse dressée. Deuxième hypothèse amarante : la panicule est un ovoïde lisse, sans grain.

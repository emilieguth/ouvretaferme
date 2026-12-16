# external

Complète le `CLAUDE.md` racine pour ce package. Claude Code ne le charge que lorsqu'une session lit
un fichier d'ici : il ne coûte rien aux sessions qui travaillent ailleurs.

## Ce que porte le package

Les ventes faites dans un autre logiciel : un ticket de fin de journée d'une balance poids-prix, une
facture ou un ticket de caisse, déposé en photos ou en PDF, lu par un modèle de langue et importé en une vente
(`Document`). Le package s'appelait `scale` jusqu'au lot 3, renommé le 2026-10-06.

## L'import emprunte « Nouvelle vente »

`ImportLib::import()` n'écrit rien en direct dans `selling` ni dans `payment` : il passe par les
chemins d'une vente saisie à la main (`build()`, `SaleLib`, `ItemLib`, `PaymentTransactionLib`),
donc toute règle nouvelle des ventes s'y applique, et `test/Import.t.php` voit celle qui le
refuserait. La vente porte `imported` et suit ensuite les règles de toute vente livrée
 : la marque ne refuse que la facture, le bon de commande et le bon de livraison, le
document étant déjà émis ailleurs (R-35).

## Les documents vivent dans la base de la structure

`external` est un package de départ (`StructureSetting::getStartPackages()`) : ses quatre tables sont
dans `structure_<id>`, créées par `data\MigrateLib` (do151 à do154, reconstruites à vide par do175 au renommage), et non dans la base commune
. Toute page, tâche ou lecture d'un document appelle d'abord
`StructureLib::connectDatabase()` ; les droits se lisent sur `Structure::getConnected()`, aucune
table ne porte de colonne `structure`. La tâche de lecture connecte la structure de sa `reference`.

Les ventes, clients, produits et moyens de paiement restent dans la base commune : un document les
désigne par leur id (`customer`, `sale`, `product`), jamais par une jointure ni une requête citée,
interdites entre les deux bases. L'import écrit dans les deux sous une seule transaction, les deux
bases étant sur le même serveur (`ImportRollBack.t.php` le vérifie).

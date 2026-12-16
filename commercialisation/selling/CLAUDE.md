# selling

Complète le `CLAUDE.md` racine pour ce package. Claude Code ne le charge que lorsqu'une session lit
un fichier d'ici : il ne coûte rien aux sessions qui travaillent ailleurs.

## `Customer` se fusionne

Deux fiches client d'une même structure se réunissent en une seule (`lib/CustomerMerge.l.php`).
La fiche absorbée reste en base, inactive, et pointe la fiche conservée par `mergedTo`. La fusion
n'est pas réversible.

Conséquence pour tout code qui touche à un client, dans ce package comme ailleurs :

- **Toute colonne qui désigne un client doit être reprise par la fusion**, sinon la ligne reste
  accrochée à une fiche que plus personne ne consulte. Le contrôle est automatique :
  `test/CustomerColumnSentinel.t.php::testEveryCustomerColumnIsDeclared()` lit les `.yml` de tous
  les packages et échoue en nommant toute colonne `selling\Customer` non déclarée. Rien à retenir
  donc, le test le dira. La convention d'écriture est un `XxxLib::updateCustomer($eCustomerFrom,
  $eCustomerTo)` dans le Lib du module concerné, appelé depuis `CustomerMergeLib::merge()`.
- **Les identifiants de client rangés dans une colonne json échappent à ce contrôle** : aucune
  lecture de schéma ne les voit. Il y en a cinq aujourd'hui, reprises à la main par
  `CustomerMergeLib::moveRestrictions()`. En ajouter une demande de l'ajouter là aussi.
- **Une fiche qui a servi une cagnotte n'est pas absorbable** (`merge.wallet`). C'est le seul refus
  qui tient à une table étrangère, les autres portent sur les deux fiches.

Deux colonnes ne sont reprises que sous une vente, `payment\Payment.customer` et `cash\Cash.customer`
(cascade de `SaleLib::updateCustomer()`). Celles qui pendent d'une facture gardent la fiche absorbée.
C'est écrit dans `CUSTOMER_COLUMNS` avec la mesure.

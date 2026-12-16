<?php
namespace journal;

class JournalSetting extends \Settings {

	const JOURNAL_CODE_BANK = 'BAN'; // Journal de banque
	const JOURNAL_CODE_SELL = 'VEN'; // Journal de vente
	const JOURNAL_CODE_BUY = 'ACH'; // Journal d'achat
	const JOURNAL_CODE_CASH = 'CAI'; // Journal de caisse
	const JOURNAL_CODE_OD = 'OD'; // Journal d'opérations diverses
	const JOURNAL_CODE_OD_BILAN = 'ODB'; // Journal d'opérations diverses (pour les bilans)
	const JOURNAL_CODE_STOCK = 'STK'; // Journal de stock
	const JOURNAL_CODE_INV = 'INV'; // Journal d'inventaire
	const JOURNAL_CODE_REVERSABLE = 'EXT'; // Journal des opérations diverses extournables (FNP, FAE de la clôture), créé au premier enregistrement

	const PATTERN_THIRD_PARTY_MAX = 50; // Le plus fourni des comptes mesurés en dev porte 39 tiers distincts
	const PATTERN_THIRD_PARTY_DISPLAY = 3; // Au-delà, la bibliothèque et la liste de trames comptent au lieu de nommer

	const VAT_RATE_PURCHASE_TOLERANCE = 0.5; // Points de taux tolérés au-dessus du plus haut taux pour un achat, dont le taux recalculé depuis la facture s'arrondit (20,25 % pour 20 %)
	// Écart relatif au plus haut taux jusqu'auquel un plein de carburant passe pour déduit en entier (de 19 à 21 % compris pour 20 %).
	// Relatif et non en points comme la tolérance d'achat, qui borne une saisie : il reconnaît un taux plein mal arrondi
	// quel que soit le plus haut taux de la grille. La déduction à 80 % (16 % pour 20 %) reste au-dehors.
	const VAT_RATE_FUEL_FULL_BAND = 0.05;

	const HASH_LETTER_RETAINED = 'n'; // hash des écritures d'à nouveau

	/**
	 * Affectation du résultat, en avant-dernière position : le hash se termine par `rn`.
	 *
	 * La lettre finale reste celle des à-nouveaux, et ce n'est pas négociable — onze endroits du
	 * code lisent ce dernier caractère comme « ceci est une écriture d'ouverture » et l'écartent,
	 * à commencer par FinancialYearLib::isBalanced(). Le marqueur se glisse donc devant, où il
	 * n'est lu que par qui le cherche.
	 *
	 * Il est infalsifiable par le générateur : generateHash() tire sa partie aléatoire de
	 * bin2hex(), donc de [0-9a-f], et `r` n'en fait pas partie. Vérifié sur la copie de
	 * production, 0 hash sur 101 866 écritures se termine par `rn`.
	 */
	const HASH_LETTER_ALLOCATION = 'r';
	const HASH_LETTER_ASSETS = 'i'; // hash des écritures d'inventaire (immos)
	const HASH_LETTER_DEFERRAL = 'd'; // hash des charges et produits constatés d'avance passés par la clôture (point deferral)
	const HASH_LETTER_INVENTORY = 'o'; // hash des écritures d'inventaire (Autres)

	const HASH_LETTER_IMPORT_SELLING = 'f'; // Hash des écritures importées depuis le module de vente (factures, cagnottes)
	const HASH_LETTER_WRITE = 'w'; // Hash de la création d'écriture (base)
	const HASH_LETTER_CASHFLOW = 'c'; // Hash de la création d'écriture (depuis un cashflow)
	const HASH_LETTER_ATTACH = 'a'; // Hash d'un groupe rattaché après coup à une ou plusieurs opérations bancaires
	const HASH_LETTER_FEC_IMPORT = 'e'; // Hash d'un import FEC

	/**
	 * Régularisation d'un écart de rapprochement : cotisations MSA, capital d'emprunt.
	 *
	 * `j` comme les autres marqueurs qui doivent rester reconnaissables : generateHash() tire sa
	 * partie aléatoire de bin2hex(), donc de [0-9a-f], et `j` n'en fait pas partie. Un hash tiré au
	 * sort ne peut donc pas se faire passer pour une régularisation, et la suppression du groupe
	 * précédent ne touchera jamais une écriture qui ne vient pas d'ici.
	 */
	const HASH_LETTER_RECONCILIATION = 'j';

	/**
	 * Factures non parvenues et factures à établir passées par la clôture, dans le journal
	 * extournable. `p` hors de [0-9a-f], comme ses voisines : un hash tiré au sort ne peut pas se faire
	 * passer pour ce groupe, que l'enregistrement suivant remplace.
	 */
	const HASH_LETTER_ACCRUAL = 'p';

	/**
	 * Les groupes de l'autoconsommation passés au point de clôture du même nom
	 * (`financialYear\ClosingSelfConsumptionLib`), et ceux qu'écrivait vente par vente l'ancien import des
	 * ventes, que ce point compte sans les réécrire.
	 *
	 * `s` pour la même raison que ses voisines : generateHash() tire sa partie aléatoire de
	 * bin2hex(), donc de [0-9a-f], et `s` n'en fait pas partie, donc un hash tiré au sort ne peut pas
	 * se faire passer pour une écriture d'autoconsommation.
	 */
	const HASH_LETTER_SELF_CONSUMPTION = 's';

	/**
	 * Opération bancaire écrite par l'import du mois sur le compte que son historique lui propose
	 * (`preaccounting\BankLib`). L'écriture est celle du panneau d'attribution, la lettre seule l'en
	 * distingue : c'est elle que la source compte comme importée. `h` hors de [0-9a-f], comme ses voisines.
	 */
	const HASH_LETTER_BANK_HISTORY = 'h';

	/**
	 * L'écriture qui corrige l'écart entre un cahier de caisse et son compte, ouverte depuis la page du cahier
	 * (`cash\LedgerGapLib::prepareCorrection()`) : la seule saisie que le compte d'un cahier actif reçoit hors du report à
	 * nouveau (`Operation::accountLabel.register`), et que la comparaison du cahier compte avec les à-nouveaux. `k` hors de
	 * [0-9a-f], comme ses voisines : un hash tiré au sort ne peut pas se faire passer pour elle.
	 */
	const HASH_LETTER_CASH_LEDGER = 'k';
}

?>

<?php
namespace overview;

/**
 * Le bilan d'ouverture retient-il les à-nouveaux quelle que soit leur provenance ?
 *
 * `BalanceSheetLib::getOperations()` en connaît deux, et il lui faut les deux.
 *
 *  - Un bilan d'ouverture **importé** : `ImportLib` date ses à-nouveaux du premier jour de
 *    l'exercice, c'est même à cela qu'il les reconnaît dans le fichier (`isANouveau()`), et il leur
 *    donne un hash de groupe d'import (`HASH_LETTER_FEC_IMPORT`), jamais celui des à-nouveaux.
 *  - Un bilan d'ouverture **écrit par le produit** : `OpeningLib` pose `HASH_LETTER_RETAINED`, et
 *    jusqu'au 12/10/2026 il reportait sa date au lendemain de la dernière validation quand le
 *    journal était déjà figé. Ces bilans restent en base, et leur date n'y est pas le premier jour.
 *
 * Un critère qui ne retiendrait qu'une des deux formes rendrait un bilan **vide**, sans erreur ni
 * message : c'est le mode de défaillance que cette suite existe pour rendre bruyant.
 *
 * ⚠️ Mesuré le 22 août 2026 : en neutralisant la branche « date » du critère, `BalanceSheet` (12),
 * `OpenExerciseBalance` (11), `ProvisionalOpening` (13) et `MultiStructureBalance` (158) passaient
 * toutes sans un échec. Les suites existantes ne couvrent que la branche « hash » (neutraliser
 * celle-ci fait bien tomber `BalanceSheetTest::testContinuiteOuvertureCloture()`). La provenance
 * FEC n'était gardée par rien.
 *
 * Lancement : dev/test package=overview file=BalanceSheetOpeningSource
 */
class BalanceSheetOpeningSourceTest extends \account\AccountingTest {

	/** Exercice de référence, celui dont les autres suites du bilan se servent déjà. */
	const YEAR = '2025';

	/**
	 * Deux comptes de bilan et un montant singulier.
	 *
	 * Deux comptes, et non deux jambes sur le même : le bilan somme par classe avec
	 * `SUM(IF(type = "debit", amount, -amount))`, un débit et un crédit de même montant sur une même
	 * classe s'y annulent et la fixture serait invisible tout en étant parfaitement sélectionnée.
	 */
	const ACCOUNT_DEBIT = '512';
	const ACCOUNT_CREDIT = '401';
	const AMOUNT = 4242.42;

	/**
	 * Une écriture d'à-nouveau telle que l'import FEC la produit : datée du premier jour, en journal
	 * de bilan, marquée `isOpening`, mais portant un hash de groupe d'import.
	 */
	private function insertImportedOpening(\financialYear\FinancialYear $eFinancialYear): void {

		// Deux jambes : une écriture seule déséquilibrerait l'exercice et brouillerait les totaux que
		// les autres suites vérifient sur la même base.
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_FEC_IMPORT);

		foreach([self::ACCOUNT_DEBIT => \journal\Operation::DEBIT, self::ACCOUNT_CREDIT => \journal\Operation::CREDIT] as $class => $type) {

			$eAccount = \account\AccountLib::askByClass((string)$class);

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
				'account' => $eAccount,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad((string)$class),
				'date' => $eFinancialYear['startDate'],
				'documentDate' => $eFinancialYear['startDate'],
				'paymentDate' => NULL,
				'description' => 'Fixture à-nouveau importé',
				'document' => 'Fixture à-nouveau importé',
				'amount' => self::AMOUNT,
				'type' => $type,
				'hash' => $hash,
				'isOpening' => TRUE,
			]);

			// Insertion directe : c'est une fixture, et passer par le Lib rejouerait des règles
			// (numérotation, journalisation) que le test ne cherche pas à exercer.
			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

	}

	/**
	 * Le total du poste bouge de la fixture : c'est la preuve que la branche « date » du critère est
	 * bien active, un hash d'import ne pouvant satisfaire l'autre branche.
	 */
	public function testImportedOpeningIsRetained(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		[$before] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$this->insertImportedOpening($eFinancialYear);

		[$after] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$this->assertDiffer(
			json_encode($before),
			json_encode($after),
			'un à-nouveau venu d\'un import FEC entre dans le bilan d\'ouverture'
		);

	}

	/**
	 * Le pendant : un à-nouveau écrit par le produit après une validation, donc daté au-delà du
	 * premier jour. Seule la branche « groupe » peut le retenir.
	 *
	 * Ce cas n'existe pas encore dans les données de dev, aucune structure n'ayant validé son journal
	 * avant d'ouvrir. Il faut donc le poser : neutraliser la branche « groupe » ne fait tomber aucune
	 * suite tant que les deux branches désignent les mêmes lignes.
	 */
	public function testPushedOpeningIsRetained(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		[$before] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_RETAINED);
		$date = date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 31 days'));

		foreach([self::ACCOUNT_DEBIT => \journal\Operation::DEBIT, self::ACCOUNT_CREDIT => \journal\Operation::CREDIT] as $class => $type) {

			$eAccount = \account\AccountLib::askByClass((string)$class);

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN),
				'account' => $eAccount,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad((string)$class),
				'date' => $date,
				'documentDate' => $date,
				'paymentDate' => NULL,
				'description' => 'Fixture à-nouveau repoussé',
				'document' => 'Fixture à-nouveau repoussé',
				'amount' => self::AMOUNT,
				'type' => $type,
				'hash' => $hash,
				'isOpening' => TRUE,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		[$after] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$this->assertDiffer(
			json_encode($before),
			json_encode($after),
			'un à-nouveau daté au-delà du premier jour entre dans le bilan d\'ouverture'
		);

	}

	/**
	 * Contrôle du contrôle : la même fixture datée hors du premier jour et sans hash d'à-nouveau ne
	 * doit rien changer.
	 *
	 * Sans lui, le test précédent passerait aussi avec un critère qui aurait purement et simplement
	 * cessé de filtrer, et qui verserait au bilan d'ouverture toutes les écritures de l'exercice.
	 */
	public function testOrdinaryOperationStaysOut(): void {

		$eFinancialYear = $this->financialYearByYear(self::YEAR);
		$eEmpty = new \financialYear\FinancialYear();

		[$before] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		foreach([self::ACCOUNT_DEBIT => \journal\Operation::DEBIT, self::ACCOUNT_CREDIT => \journal\Operation::CREDIT] as $class => $type) {

			$eAccount = \account\AccountLib::askByClass((string)$class);

			$eOperation = new \journal\Operation([
				'financialYear' => $eFinancialYear,
				'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD),
				'account' => $eAccount,
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad((string)$class),
				'date' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 40 days')),
				'documentDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 40 days')),
				'paymentDate' => NULL,
				'description' => 'Fixture écriture ordinaire',
				'document' => 'Fixture écriture ordinaire',
				'amount' => self::AMOUNT,
				'type' => $type,
				'hash' => $hash,
				'isOpening' => FALSE,
			]);

			$eOperation['occurredAt'] ??= $eOperation['date'];
			\journal\Operation::model()->insert($eOperation);

		}

		[$after] = BalanceSheetLib::getData($eFinancialYear, $eEmpty, isDetailed: FALSE, type: \financialYear\DocumentLib::OPENING);

		$this->assertEquals(
			json_encode($before),
			json_encode($after),
			'une écriture ordinaire de l\'exercice reste hors du bilan d\'ouverture'
		);

	}

}
?>

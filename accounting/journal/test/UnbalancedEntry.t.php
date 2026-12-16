<?php
namespace journal;

/**
 * Saisi au livre journal en comptabilité complète, un groupe d'écritures ne s'enregistre plus déséquilibré
 * (`OperationLib::prepareOperations()`, décision du 2026-11-10). Le refus lit l'écart que le livre journal
 * annonce ensuite (`OperationLib::countUnbalanced()`) : à-nouveaux et groupe tenu tout entier dans un journal
 * de bilan ne sont ni refusés ni annoncés. Chaque cas compare donc les deux, ce qui se voit d'autant mieux
 * qu'un groupe refusé reste écrit dans la transaction du test : seule la page l'annule, et le compte des
 * groupes annoncés monte alors d'un.
 *
 * Un groupe déjà déséquilibré reste modifiable tant que son écart ne grandit pas. Au livre des recettes, une
 * dépense se saisit sans contrepartie.
 *
 * Décor : F5, exercice 2026 ouvert, son régime et l'assujettissement posés tour à tour dans la transaction.
 *
 * Lancement : dev/test package=journal file=UnbalancedEntry
 */
class UnbalancedEntryTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const DATE = '2026-06-15';

	public function testTheEntryRefusesWhatTheJournalAnnounces(): void {

		$eFinancialYear = $this->findFinancialYearByYear('2026');
		$cJournalCodeBilan = JournalCodeLib::getForBilan();

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear->acceptAdd() and $cJournalCodeBilan->notEmpty(), 'l\'exercice 2026 ouvert de F5 et un journal de bilan') === FALSE) {
			return;
		}

		$eJournalCodeBilan = $cJournalCodeBilan->first();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use ($eFinancialYear, $eJournalCodeBilan) {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$this->setRegime($eFinancialYear, $accountingMode, $hasVat);

			$charge = [['6063', Operation::DEBIT, 100.0, $hasVat ? 20.0 : 0.0]];

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertAccepted($label.', dépense sans contrepartie au livre des recettes', $eFinancialYear, $charge, checkCount: FALSE);
				return;
			}

			$this->assertRefused($label.', charge sans contrepartie', $eFinancialYear, 'allocate.unbalanced', 1, $charge);

			$cOperationBalanced = $this->assertAccepted($label.', charge contre le fournisseur', $eFinancialYear, [
				['6063', Operation::DEBIT, 100.0, 0.0],
				['401', Operation::CREDIT, 100.0, 0.0],
			]);

			$this->assertAccepted($label.', groupe déséquilibré tout en journal de bilan', $eFinancialYear, [
				['101', Operation::CREDIT, 1000.0, 0.0],
				['512', Operation::DEBIT, 900.0, 0.0],
			], $eJournalCodeBilan);

			// Le journal de la ligne vient de son compte quand la saisie n'en choisit pas : la banque au journal de
			// bilan, le virement interne sans journal, comme le virement entre deux banques de 22ea2812dc. Le
			// virement vient en premier : une ligne passe son journal aux suivantes qui n'en ont pas.
			// Sans build() : le cas range un compte du décor dans un journal, réglage que l'écran du plan ferait aussi.
			\account\Account::model()
				->whereClass('512')
				->update(['journalCode' => $eJournalCodeBilan['id']]);
			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

			$this->assertAccepted($label.', virement à cheval sur le journal de bilan', $eFinancialYear, [
				['58', Operation::CREDIT, 100.0, 0.0],
				['512', Operation::DEBIT, 100.0, 0.0],
			]);

			$this->assertRefused($label.', le même déséquilibré', $eFinancialYear, 'allocate.unbalanced', 1, [
				['58', Operation::CREDIT, 90.0, 0.0],
				['512', Operation::DEBIT, 100.0, 0.0],
			]);

			\account\Account::model()
				->whereClass('512')
				->update(['journalCode' => NULL]);
			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

			$this->assertRefused($label.', groupe équilibré rendu déséquilibré', $eFinancialYear, 'allocate.unbalanced', 1, [
				['6063', Operation::DEBIT, 120.0, 0.0],
				['401', Operation::CREDIT, 100.0, 0.0],
			], $cOperationBalanced);

			// Un groupe que la saisie refuse désormais, tel que le parc en garde : charge seule, sans contrepartie
			$cOperationLegacy = $this->createGroup($eFinancialYear, JournalSetting::HASH_LETTER_WRITE, '6063', Operation::DEBIT, 100.0);

			$cOperationLegacy = $this->assertAccepted($label.', groupe hérité dont le libellé change', $eFinancialYear, [
				['6063', Operation::DEBIT, 100.0, 0.0],
			], cOperationGroup: $cOperationLegacy, description: 'Libellé corrigé (test)');

			$cOperationLegacy = $this->assertAccepted($label.', groupe hérité dont l\'écart se réduit', $eFinancialYear, [
				['6063', Operation::DEBIT, 100.0, 0.0],
				['401', Operation::CREDIT, 60.0, 0.0],
			], cOperationGroup: $cOperationLegacy);

			$this->assertRefused($label.', groupe hérité dont l\'écart grandit', $eFinancialYear, 'allocate.unbalancedIncreased', 0, [
				['6063', Operation::DEBIT, 150.0, 0.0],
				['401', Operation::CREDIT, 60.0, 0.0],
			], $cOperationLegacy);

			$cOperationRetained = $this->createGroup($eFinancialYear, JournalSetting::HASH_LETTER_RETAINED, '101', Operation::CREDIT, 500.0);

			$this->assertRefused($label.', à-nouveaux modifiés', $eFinancialYear, 'notUpdatable', 0, [
				['101', Operation::CREDIT, 600.0, 0.0],
			], $cOperationRetained);

		});

	}

	/**
	 * Une saisie acceptée n'est pas annoncée déséquilibrée : le compte des groupes annoncés ne bouge pas.
	 */
	private function assertAccepted(string $label, \financialYear\FinancialYear $eFinancialYear, array $lines, JournalCode $eJournalCode = new JournalCode(), bool $checkCount = TRUE, \Collection $cOperationGroup = new \Collection(), string $description = 'Saisie au livre journal (test)'): \Collection {

		$countBefore = OperationLib::countUnbalanced($eFinancialYear);

		[$fw, $cOperation] = $this->enter($eFinancialYear, $lines, $eJournalCode, $cOperationGroup, $description);

		$this->assertTrue($fw->ok() and $cOperation->notEmpty(), $label.' : la saisie est acceptée');

		if($checkCount) {
			$this->assertEquals($countBefore, OperationLib::countUnbalanced($eFinancialYear), $label.' : et le livre journal ne l\'annonce pas déséquilibrée');
		}

		return $cOperation;

	}

	/**
	 * Une saisie refusée est écrite avant le refus, et la transaction du test la garde : le livre journal
	 * l'annonce alors déséquilibrée, exactement comme le refus. Un groupe déjà annoncé ne compte pas deux fois,
	 * d'où `$countAdded` à 0 pour lui.
	 */
	private function assertRefused(string $label, \financialYear\FinancialYear $eFinancialYear, string $fail, int $countAdded, array $lines, \Collection $cOperationGroup = new \Collection()): void {

		$countBefore = OperationLib::countUnbalanced($eFinancialYear);

		[$fw, $cOperation] = $this->enter($eFinancialYear, $lines, new JournalCode(), $cOperationGroup, 'Saisie au livre journal (test)');

		$this->assertTrue($fw->has('Operation::'.$fail) and $cOperation->empty(), $label.' : la saisie est refusée par '.$fail);
		$this->assertEquals($countBefore + $countAdded, OperationLib::countUnbalanced($eFinancialYear), $label.' : et le livre journal annonce ce qu\'elle a écrit');

	}

	private function enter(\financialYear\FinancialYear $eFinancialYear, array $lines, JournalCode $eJournalCode, \Collection $cOperationGroup, string $description): array {

		$input = [
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => $eJournalCode->empty() ? NULL : $eJournalCode['id'],
		];

		$ids = $cOperationGroup->getIds();

		foreach(array_values($lines) as $index => [$class, $type, $amount, $vatValue]) {

			$input['date'][$index] = self::DATE;
			$input['accountNumber'][$index] = $class;
			$input['accountLabel'][$index] = \account\AccountLabelLib::pad($class);
			$input['description'][$index] = $description;
			$input['type'][$index] = $type;
			$input['amount'][$index] = $amount;
			$input['vatValue'][$index] = $vatValue;

			if(isset($ids[$index])) {
				$input['id'][$index] = $ids[$index];
			}

		}

		if($cOperationGroup->notEmpty()) {
			$input['hash'] = $cOperationGroup->first()['hash'];
		}

		$fw = new \FailWatch();

		// Un refus d'une ligne sort par une FailAction, que la page rend sous le champ
		try {
			$cOperation = OperationLib::prepareOperations(\structure\Structure::getConnected(), $input, $cOperationGroup->empty() ? 'create' : 'update', manualFrom: CashReceiptsBookLib::FROM_JOURNAL);
		} catch(\FailAction) {
			$cOperation = new \Collection();
		}

		return [$fw, $cOperation];

	}

	/**
	 * Un groupe d'une ligne, posé comme le produit pose ses écritures calculées (`createFromValues()`), sous la
	 * lettre de hash voulue.
	 */
	private function createGroup(\financialYear\FinancialYear $eFinancialYear, string $hashLetter, string $class, string $type, float $amount): \Collection {

		$eOperation = OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => self::DATE,
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'hash' => OperationLib::generateHash($hashLetter),
			'description' => 'Groupe posé avant la saisie (test)',
			'type' => $type,
			'amount' => $amount,
		]);

		return OperationLib::getByHash($eOperation['hash']);

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		// Sans build() : le cas pose le régime d'un exercice qui a déjà des écritures, ce que l'écran refuserait
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => \financialYear\FinancialYear::CASH,
			]);

		$eFinancialYear['accountingMode'] = $accountingMode;
		$eFinancialYear['accountingType'] = \financialYear\FinancialYear::CASH;

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);
		\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);

	}

}

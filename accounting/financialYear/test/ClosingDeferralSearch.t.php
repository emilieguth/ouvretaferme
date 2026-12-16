<?php
namespace financialYear;

/**
 * La recherche de l'écriture à régulariser, sur une ligne saisie à la main du point des charges et
 * produits constatés d'avance : elle cherche dans l'exercice qu'on clôt, celui que le formulaire
 * transmet, et non dans l'exercice choisi au menu, que le membre a pu laisser sur un autre.
 *
 * La page est jouée comme le navigateur la joue (`journal/operation:queryForDeferral`), le menu sur
 * l'exercice du jour du décor. Le test crée les exercices régularisés, 1930 et 1931, dans la transaction
 * de la méthode, qui les emporte.
 *
 * Lancement : dev/test package=financialYear file=ClosingDeferralSearch
 */
class ClosingDeferralSearchTest extends \preaccounting\FecFixtureTest {

	/**
	 * Le menu sur l'exercice du jour, la régularisation sur 1930 : la recherche ne propose que l'écriture de 1930.
	 */
	public function testSearchesTheClosingFinancialYear(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$eFinancialYearMenu = $this->getFinancialYear();
		$eFinancialYearClosing = $this->createFinancialYear(1930);
		$eFinancialYearOther = $this->createFinancialYear(1931);

		$eOperationMenu = $this->createOperation($eFinancialYearMenu, 'F-TEST-MENU');
		$eOperationClosing = $this->createOperation($eFinancialYearClosing, 'F-TEST-1930');
		$eOperationOther = $this->createOperation($eFinancialYearOther, 'F-TEST-1931');

		// Ce que le navigateur poste : le corps que la ligne saisie donne à son autocomplétion
		$found = preg_match('/data-autocomplete-body="([^"]*)"/', new ClosingDeferralUi()->getManualRow($eFinancialYearClosing, 0, ClosingDeferralLib::FAMILY_CHARGE), $match);

		$this->assertEquals(1, $found, 'la ligne saisie porte le corps de son autocomplétion');
		$this->assertEquals(
			['accountClass' => (int)\account\AccountSetting::CHARGE_ACCOUNT_CLASS, 'financialYear' => $eFinancialYearClosing['id']],
			json_decode(html_entity_decode($match[1]), TRUE),
			'la ligne saisie transmet l\'exercice qu\'on clôt à sa recherche'
		);

		$data = new \stdClass();
		$action = $this->executePageAction('journal/operation:queryForDeferral', $this->getInput($eFinancialYearClosing), data: $data);

		$this->assertEquals(\ViewAction::class, $action, 'la recherche répond');
		$this->assertEquals(
			[TRUE, FALSE, FALSE],
			[$data->cOperation->offsetExists($eOperationClosing['id']), $data->cOperation->offsetExists($eOperationMenu['id']), $data->cOperation->offsetExists($eOperationOther['id'])],
			'l\'écriture de 1930 proposée, ni celle de l\'exercice du menu ni celle de 1931'
		);

		// Le témoin : la même recherche sur 1931, le menu toujours sur l'exercice du jour
		$data = new \stdClass();
		$this->executePageAction('journal/operation:queryForDeferral', $this->getInput($eFinancialYearOther), data: $data);

		$this->assertEquals(
			[FALSE, FALSE, TRUE],
			[$data->cOperation->offsetExists($eOperationClosing['id']), $data->cOperation->offsetExists($eOperationMenu['id']), $data->cOperation->offsetExists($eOperationOther['id'])],
			'sur 1931, l\'écriture de 1931 seule'
		);

	}

	/**
	 * La page relit l'exercice posté : absent, inconnu de la structure, encore en cours ou clos, la
	 * recherche refuse, et ne retombe jamais sur l'exercice du menu.
	 */
	public function testRefusesAnExerciseTheClosingDoesNotAccept(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setRegime(FinancialYear::ACCOUNTING);

		$eFinancialYearClosing = $this->createFinancialYear(1930);

		$input = $this->getInput($eFinancialYearClosing);
		unset($input['financialYear']);

		$this->assertTrue(str_starts_with($this->executePageAction('journal/operation:queryForDeferral', $input), \NotExistsAction::class), 'sans exercice, refusée');

		$unknown = (int)FinancialYear::model()->getValue(new \Sql('MAX(id)')) + 1;

		$this->assertTrue(str_starts_with($this->executePageAction('journal/operation:queryForDeferral', ['financialYear' => $unknown] + $input), \NotExistsAction::class), 'un exercice qui n\'est pas dans la base de la structure, refusé');

		// L'exercice du jour, celui du menu : sa clôture n'est qu'une simulation, sans ligne saisie
		$this->assertTrue(str_starts_with($this->executePageAction('journal/operation:queryForDeferral', $this->getInput($this->getFinancialYear())), \NotExpectedAction::class), 'un exercice en cours, refusé');

		// Écriture directe : un exercice clos est le produit de toute la clôture, qu'aucun Lib ne pose
		// seul, et seul son état compte ici
		FinancialYear::model()->update($eFinancialYearClosing, ['status' => FinancialYear::CLOSE, 'closeDate' => '1931-03-31']);

		$this->assertTrue(str_starts_with($this->executePageAction('journal/operation:queryForDeferral', $this->getInput($eFinancialYearClosing)), \NotExpectedAction::class), 'un exercice clos, refusé');

	}

	private function getInput(FinancialYear $eFinancialYear): array {

		return [
			'query' => '',
			'accountClass' => \account\AccountSetting::CHARGE_ACCOUNT_CLASS,
			'financialYear' => $eFinancialYear['id'],
		];

	}

	/** Un exercice terminé, ouvert, que la clôture accepte, sous l'auteur du décor. */
	private function createFinancialYear(int $year): FinancialYear {

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'taxSystem' => FinancialYear::BA_REEL_SIMPLIFIE,
			'accountingMode' => FinancialYear::ACCOUNTING,
			'accountingType' => FinancialYear::ACCRUAL,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => \structure\StructureSetting::CATEGORIE_GAEC,
		], origin: 'onboarding');

		\user\ConnectionLib::setOnline($eUserInitial);
		FinancialYearLib::deleteCache($this->eStructure);

		return FinancialYearLib::getById($eFinancialYear['id']);

	}

	/** Une écriture de charge de l'exercice, datée de son premier jour, sous une pièce qui l'isole. */
	private function createOperation(FinancialYear $eFinancialYear, string $document): \journal\Operation {

		$eOperation = \journal\OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'accountNumber' => self::ACCOUNT_PURCHASE,
			'accountLabel' => \account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE),
			'date' => $eFinancialYear['startDate'],
			'paymentDate' => NULL,
			'description' => 'TEST '.$document,
			'document' => $document,
			'amount' => 100.00,
			'type' => \journal\Operation::DEBIT,
			'vatRate' => 0,
		]);

		return \journal\OperationLib::getById($eOperation['id']);

	}

}
?>

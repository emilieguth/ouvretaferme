<?php
namespace financialYear;

/**
 * La porte de l'assujettissement à la TVA d'un exercice (lot I16, planche validée le 2026-09-28) :
 * un exercice est « non renseigné » quand l'historique ne dit rien à sa date de début, et chaque
 * écran qui lit la TVA pour écrire s'arrête alors sur la question.
 *
 * L'historique pilote tout : une ligne posée après l'exercice le laisse sans réponse (rien n'est
 * connu avant la première ligne), une ligne posée avant lui y répond. La réponse du jour de la
 * structure n'entre donc jamais en jeu, `AccountingTest::setUp()` ayant vidé son historique.
 *
 * Lancement : dev/test package=financialYear file=HasVatGate
 */
class HasVatGateTest extends \account\AccountingTest {

	private function history(mixed $value, string $effectiveAt): void {

		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => $value],
			'effectiveAt' => $effectiveAt,
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

	}

	private function financialYear(): FinancialYear {

		$eFinancialYear = FinancialYearLib::getAll()->first();

		if($eFinancialYear === NULL) {
			throw new \Exception('La structure de référence #'.static::STRUCTURE.' n\'a aucun exercice');
		}

		return $eFinancialYear;

	}

	private function after(FinancialYear $eFinancialYear): string {
		return date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 DAY'));
	}

	public function testMissingBeforeTheFirstAnswer(): void {

		$eFinancialYear = $this->financialYear();

		$this->history(TRUE, $this->after($eFinancialYear));

		$this->assertTrue(FinancialYearLib::isHasVatMissing($this->eStructure, $eFinancialYear), 'une première réponse postérieure à l\'exercice ne dit rien de lui');

	}

	public function testKnownFromAnEarlierAnswer(): void {

		$eFinancialYear = $this->financialYear();

		foreach([TRUE, FALSE] as $hasVat) {

			\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->delete();
			$this->history($hasVat, $eFinancialYear['startDate']);

			$this->assertFalse(FinancialYearLib::isHasVatMissing($this->eStructure, $eFinancialYear), 'une réponse '.($hasVat ? 'oui' : 'non').' au début de l\'exercice le renseigne');

		}

	}

	public function testAnEmptyFinancialYearIsNeverMissing(): void {

		$this->history(TRUE, '2099-01-01');

		$this->assertFalse(FinancialYearLib::isHasVatMissing($this->eStructure, new FinancialYear()), 'sans exercice, aucune porte');

	}

	public function testPrepare(): void {

		$eFinancialYear = $this->financialYear();

		$data = new \stdClass();
		$data->eStructure = \structure\Structure::getConnected();

		$this->history(FALSE, $eFinancialYear['startDate']);

		$this->assertFalse(HasVatLib::prepare($data, $eFinancialYear, 'operationCreate'), 'exercice renseigné, pas de porte');
		$this->assertFalse(isset($data->gesture), 'rien n\'est posé sur la page quand la porte ne s\'ouvre pas');

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->delete();
		$this->history(TRUE, $this->after($eFinancialYear));

		$this->assertTrue(HasVatLib::prepare($data, $eFinancialYear, 'operationCreate'), 'exercice non renseigné, porte');
		$this->assertEquals('operationCreate', $data->gesture);
		$this->assertEquals($eFinancialYear['id'], $data->eFinancialYearHasVat['id']);
		$this->assertTrue($data->eConfiguration->notEmpty(), 'la configuration qui porte la question');
		$this->assertTrue(is_bool($data->isHasVatWritable));

	}

	/**
	 * Un formulaire qui laisse choisir l'exercice pose la question sur tous ceux qu'il propose. Un
	 * exercice passé, antérieur à la première réponse, est non renseigné même quand l'exercice en
	 * cours l'est : c'est le cas courant d'une reprise FEC.
	 */
	public function testGetMissingCoversEveryFinancialYearOffered(): void {

		$eFinancialYear = $this->financialYear();
		$eFinancialYearPast = new FinancialYear(['id' => -1, 'startDate' => '2000-01-01', 'endDate' => '2000-12-31']);

		$eStructure = clone $this->eStructure;
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$cFinancialYear = new \Collection([
			$eFinancialYear['id'] => $eFinancialYear,
			$eFinancialYearPast['id'] => $eFinancialYearPast,
		]);

		$this->history(TRUE, $eFinancialYear['startDate']);

		$this->assertEquals(-1, HasVatLib::getMissing($eStructure, $cFinancialYear)['id'], 'exercice en cours renseigné, exercice passé non renseigné');

		$this->history(FALSE, '1999-01-01');

		$this->assertTrue(HasVatLib::getMissing($eStructure, $cFinancialYear)->empty(), 'tous renseignés, aucune porte');

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->delete();
		$this->history(TRUE, $this->after($eFinancialYear));

		$this->assertEquals($eFinancialYear['id'], HasVatLib::getMissing($eStructure, $cFinancialYear)['id'], 'les deux non renseignés, l\'exercice en cours d\'abord');

		$this->assertTrue(HasVatLib::getMissing($eStructure, new \Collection())->empty(), 'aucun exercice proposé, aucune porte');

	}

	public function testCheckRefusesAMissingFinancialYear(): void {

		$eFinancialYear = $this->financialYear();

		$this->history(TRUE, $this->after($eFinancialYear));

		$fw = new \FailWatch();
		$this->assertFalse(HasVatLib::check($this->eStructure, $eFinancialYear), 'le refus se rend aussi à l\'appelant');
		$this->assertTrue($fw->has('FinancialYear::hasVatMissing'), 'exercice non renseigné, écriture refusée : '.$fw);

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->delete();
		$this->history(FALSE, $eFinancialYear['startDate']);

		$fw = new \FailWatch();
		$this->assertTrue(HasVatLib::check($this->eStructure, $eFinancialYear));
		$this->assertTrue($fw->ok(), 'exercice renseigné, écriture admise : '.$fw);

	}

	public function testCheckOperationsReadsTheFinancialYearOfEachOperation(): void {

		$eFinancialYear = $this->financialYear();

		// L'exercice n'est porté que par son id, comme sur une écriture qui sort de prepareOperations()
		$cOperation = new \Collection([
			new \journal\Operation(['financialYear' => new FinancialYear(['id' => $eFinancialYear['id']])]),
			new \journal\Operation(['financialYear' => new FinancialYear(['id' => $eFinancialYear['id']])]),
		]);

		$this->history(TRUE, $this->after($eFinancialYear));

		$fw = new \FailWatch();
		HasVatLib::checkOperations($this->eStructure, $cOperation);
		$this->assertEquals(1, $fw->count(), 'un seul refus par exercice : '.$fw);
		$this->assertTrue($fw->has('FinancialYear::hasVatMissing'));

		$fw = new \FailWatch();
		HasVatLib::checkOperations($this->eStructure, new \Collection());
		$this->assertTrue($fw->ok(), 'aucune écriture, aucun refus');

	}

	/**
	 * Au cahier de caisse, seule une facture électronique reçue lit la TVA de la structure : sa TVA se
	 * récupère ou entre dans la charge selon que la structure est redevable. Une facture émise porte
	 * la TVA qu'elle a facturée, comme une vente importée, et n'ouvre donc pas la porte.
	 */
	public function testOnlyAReceivedInvoicingReadsTheStructureVat(): void {

		foreach([TRUE, FALSE] as $hasVat) {

			$eCashSeller = new \cash\Cash([
				'source' => \cash\Cash::INVOICING,
				'date' => '2026-06-15',
				'invoicing' => new \invoicing\Invoicing(['direction' => \invoicing\Invoicing::OUT, 'type' => '380', 'hasVat' => $hasVat]),
			]);

			$this->assertFalse($eCashSeller->isVatSource(), 'facture émise, pas de porte');
			$this->assertEquals($hasVat, $eCashSeller->requireVat(), 'facture émise '.($hasVat ? 'avec' : 'sans').' TVA : le cahier suit la facture');

		}

		$eCashBuyer = new \cash\Cash([
			'source' => \cash\Cash::INVOICING,
			'date' => '2026-06-15',
			'invoicing' => new \invoicing\Invoicing(['direction' => \invoicing\Invoicing::IN, 'type' => '380', 'hasVat' => TRUE]),
		]);

		$this->assertTrue($eCashBuyer->isVatSource(), 'facture reçue, la porte s\'ouvre si l\'exercice est non renseigné');

		$this->assertFalse(new \cash\Cash(['source' => \cash\Cash::SELL_SALE])->isVatSource(), 'vente importée, la TVA vient de la vente');

	}

	/**
	 * Seule la réponse de l'utilisateur dit si l'exercice est redevable, jamais ses écritures de TVA
	 * (décidé le 2026-09-29) : un « non » aux bornes le dit non redevable, là où la clôture le lisait
	 * redevable pendant que la page de TVA le disait non redevable, et un exercice sans réponse
	 * n'est pas redevable tant que la question de la porte n'a pas été posée. L'exercice doit porter
	 * des écritures de TVA, sinon le test ne prouve rien : le cas pose un achat avec sa TVA.
	 */
	public function testVatOperationsNeverAnswerForTheUser(): void {

		$eFinancialYear = $this->financialYear();

		\journal\HistoryFixtureTest::operations($eFinancialYear, [
			['607', \journal\Operation::DEBIT, 100.0],
			['44566', \journal\Operation::DEBIT, 20.0],
			['401', \journal\Operation::CREDIT, 120.0],
		]);

		$nOperation = \journal\Operation::model()
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CLASS.'%')
			->whereFinancialYear($eFinancialYear)
			->count();

		$this->assertTrue($nOperation > 0, 'les écritures de TVA posées se lisent sur l\'exercice '.$eFinancialYear->getLabel());

		$this->history(FALSE, $eFinancialYear['startDate']);

		$this->assertFalse(FinancialYearLib::getHasVatByFinancialYear($this->eStructure, $eFinancialYear), 'non aux bornes, avec '.$nOperation.' écritures de TVA : non redevable');

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->delete();
		$this->history(TRUE, $this->after($eFinancialYear));

		$this->assertFalse(FinancialYearLib::getHasVatByFinancialYear($this->eStructure, $eFinancialYear), 'sans réponse, avec '.$nOperation.' écritures de TVA : non redevable');

	}

	/**
	 * Une borne non renseignée n'est pas un changement d'avis : un exercice commencé avant la première
	 * réponse et fini après une réponse « non » n'a jamais été redevable.
	 */
	public function testAnUnknownStartIsNotAChangeOfMind(): void {

		$eFinancialYear = new FinancialYear(['id' => -1, 'startDate' => '2090-01-01', 'endDate' => '2090-12-31']);

		$this->history(FALSE, '2090-07-01');

		$this->assertFalse(FinancialYearLib::getHasVatByFinancialYear($this->eStructure, $eFinancialYear), 'non renseigné puis non, sans écriture de TVA : non redevable');

		$this->history(TRUE, '2090-12-31');

		$this->assertTrue(FinancialYearLib::getHasVatByFinancialYear($this->eStructure, $eFinancialYear), 'une réponse oui dans l\'exercice le rend redevable');

	}

}
?>

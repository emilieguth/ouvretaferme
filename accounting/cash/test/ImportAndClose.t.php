<?php
namespace cash;

/**
 * « Importer et valider jusqu'au … » : le geste du panneau de validation quand la période attend encore des opérations à
 * importer (`RegisterLib::importAndClose()`, demandé le 01/12/2026).
 *
 * Il importe ce que la validation laisserait derrière elle, puis valide, dans une seule transaction. Le refus de la
 * validation, qui défait l'import, est dans `ImportAndCloseRollBack`.
 *
 * Le mode de règlement du décor est neuf : les seules ventes proposées au cahier sont celles du décor.
 *
 * Lancement : dev/test package=cash file=ImportAndClose
 */
class ImportAndCloseTest extends RegisterFixtureTest {

	const AMOUNT = 18.40;

	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	private function getCashOfSale(\selling\Sale $eSale): Cash {

		return Cash::model()
			->select(['status', 'date', 'amountIncludingVat'])
			->whereSale($eSale)
			->get();

	}

	public function testImportsThenValidates(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();

		$eRegister = $this->createRegisterOpen();
		$eSale = $this->createSale(self::AMOUNT, $date);

		// La validation va au dernier jour du mois de la vente, la seule date que l'écran propose
		$closeDate = date('Y-m-t', strtotime($date));

		$cSuggestion = SuggestionLib::getUntilClose(SuggestionLib::getAllForRegister($eRegister, $date), $closeDate);

		$this->assertEquals(1, $cSuggestion->count(), 'la vente du décor est la seule opération à importer jusqu\'à la date');
		$this->assertTrue($this->getCashOfSale($eSale)->empty(), 'elle n\'est pas encore au cahier');

		RegisterLib::importAndClose(RegisterLib::getById($eRegister['id']), $closeDate);

		$eCash = $this->getCashOfSale($eSale);

		$this->assertTrue($eCash->notEmpty(), 'la vente est importée');
		$this->assertEquals($date, $eCash['date'], 'à sa date, la période n\'étant pas encore close à l\'import');
		$this->assertEquals(Cash::VALID, $eCash['status'], 'et validée avec la période');
		$this->assertEquals($closeDate, RegisterLib::getById($eRegister['id'])['closedAt'], 'le cahier est validé jusqu\'à la fin du mois');

	}

	/**
	 * Un brouillon qui passe sous zéro le lendemain d'une vente encore à importer : la prédiction du panneau
	 * (`CashLib::getDraftAfterImport()`) le dit remonté par l'import, et le serveur, qui relit les soldes en base après
	 * l'import (`RegisterLib::checkClose()`), valide comme elle.
	 */
	public function testANegativeDraftLiftedByTheImportValidates(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();
		$dateNext = date('Y-m-d', strtotime($date.' + 1 day'));

		$eRegister = $this->createRegisterOpen();
		$eSale = $this->createSale(self::AMOUNT, $date);

		// Une sortie le lendemain, plus forte que le solde du cahier et plus faible que la vente. Sans build() : le décor
		// pose la sortie entière, sans formulaire
		CashLib::create(new Cash([
			'register' => $eRegister,
			'date' => $dateNext,
			'type' => Cash::DEBIT,
			'source' => Cash::BUY_MANUAL,
			'amountIncludingVat' => 10.0,
			'amountExcludingVat' => NULL,
			'hasVat' => FALSE,
			'vat' => NULL,
			'vatRate' => NULL,
		]));

		$eRegisterRead = RegisterLib::getById($eRegister['id']);

		$this->assertTrue(CashLib::isBalanceNegativeUntil($eRegisterRead, $dateNext), 'le brouillard seul passe sous zéro');

		$cCashDraft = CashLib::getByRegister($eRegisterRead)[Cash::DRAFT];
		$cSuggestion = SuggestionLib::getUntilClose(SuggestionLib::getAllForRegister($eRegisterRead, $date), $dateNext);

		SuggestionLib::fillCardFee($eRegisterRead, $cSuggestion);

		$importDraft = CashLib::getDraftAfterImport($eRegisterRead, $cCashDraft, $cSuggestion, CashLib::groupByTransaction($eRegisterRead));

		$this->assertEquals(NULL, $importDraft['negative'], 'la prédiction dit la caisse remontée par la vente importée');

		$closeDate = date('Y-m-t', strtotime($date));

		RegisterLib::importAndClose($eRegisterRead, $closeDate);

		$this->assertEquals($closeDate, RegisterLib::getById($eRegister['id'])['closedAt'], 'le serveur valide comme la prédiction');
		$this->assertEquals(Cash::VALID, $this->getCashOfSale($eSale)['status'], 'la vente est importée et validée');

	}

	/**
	 * Le second de deux gestes qui se chevauchent attend le verrou, puis trouve la période validée par le premier : il
	 * n'importe rien, ne valide rien et ne journalise aucune validation. Le cahier passé au geste est celui que la page
	 * avait lu, encore ouvert, quand la base le dit validé à la date.
	 */
	public function testAPeriodClosedMeanwhileWritesNothing(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();

		$eRegister = $this->createRegisterOpen();

		$eRegisterRead = RegisterLib::getById($eRegister['id']);

		$this->assertFalse($eRegisterRead->isClosedByDate($date), 'le cahier lu par la page est ouvert à la date');

		RegisterLib::close(RegisterLib::getById($eRegister['id']), $date);

		// Une vente arrivée après la validation du premier geste : le second ne l'importe pas
		$eSale = $this->createSale(self::AMOUNT, $date);

		$mLog = fn() => \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_CASH_REGISTER_CLOSE);
		$logs = $mLog()->count();

		$this->assertEquals(0, RegisterLib::importAndClose($eRegisterRead, $date), 'le geste ne valide rien');
		$this->assertEquals($logs, $mLog()->count(), 'aucune validation n\'est journalisée');
		$this->assertTrue(Cash::model()->whereSale($eSale)->exists() === FALSE, 'la vente n\'est pas importée');

	}

}
?>

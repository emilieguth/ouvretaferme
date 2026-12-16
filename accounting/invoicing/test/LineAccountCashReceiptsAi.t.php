<?php
namespace invoicing;

/**
 * Le numéro de compte d'une ligne de facture électronique est le mode de la comptabilité complète
 * (`Line::acceptAccountNumberByFinancialYear()`) : au livre des recettes, la fiche n'a pas de colonne Compte.
 * L'exercice qui décide est celui de la date de la facture, à défaut le dernier.
 *
 * Sur F8, dans la transaction du test : l'exercice qui doit décider prend le régime du cas, et tous les autres le
 * régime contraire, pour que le test distingue l'exercice de la date du dernier. Les factures sont des éléments en
 * mémoire : la règle ne lit que leur date.
 *
 * Les routes du compte de ligne lisent aussi les règlements (`Line::acceptAccountNumberByPayments()`) : elles ne
 * refusent que si la date de la facture et tous ses règlements datés tombent dans un exercice au livre.
 *
 * Lancement : dev/test package=invoicing file=LineAccountCashReceiptsAi
 */
class LineAccountCashReceiptsAiTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F8;

	public function testEachRegimeTheFinancialYearOfTheDateDecides(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYear = $this->setRegime($this->financialYearByYear('2026'), $accountingMode, $hasVat);
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			if($this->assertDecorPresent(\financialYear\FinancialYearLib::getAll()->count() > 1, 'un second exercice, de régime contraire, sur la structure') === FALSE) {
				return;
			}

			$eLine = $this->getLine(date('Y-m-d', strtotime($eFinancialYear['startDate'].' + 60 days')));

			$this->assertEquals($isAccounting, $eLine->acceptAccountNumberByFinancialYear(), $regime.' : une facture datée dans l\'exercice suit son régime');
			$this->assertEquals($isAccounting, $this->isValidated($eLine), $regime.' : la garde des routes suit la même règle');

		});

	}

	public function testEachRegimeTheLastFinancialYearDecidesOutsideAnyYear(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYear = $this->setRegime(\financialYear\FinancialYearLib::getLastFinancialYear(), $accountingMode, $hasVat);
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$dateAfter = date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 400 days'));
			$this->assertTrue(\financialYear\FinancialYearLib::getFinancialYearForDate($dateAfter, new \Collection())->empty(), $regime.' : aucun exercice ne couvre '.$dateAfter);

			$this->assertEquals($isAccounting, $this->getLine($dateAfter)->acceptAccountNumberByFinancialYear(), $regime.' : une facture hors de tout exercice suit le dernier');
			$this->assertEquals($isAccounting, $this->getLine(NULL)->acceptAccountNumberByFinancialYear(), $regime.' : une facture sans date suit le dernier');

		});

	}

	public function testEachRegimeTheRoutesFollowTheFinancialYearOfEachPayment(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');

			$eFinancialYearInvoicing = $this->financialYearByYear('2026');
			$eFinancialYearPayment = \financialYear\FinancialYearLib::getAll()->find(fn($eFinancialYear) => $eFinancialYear->is($eFinancialYearInvoicing) === FALSE, limit: 1, default: new \financialYear\FinancialYear());

			if($this->assertDecorPresent($eFinancialYearPayment->notEmpty(), 'un second exercice, où tombe le règlement') === FALSE) {
				return;
			}

			// L'exercice de la facture est au livre quel que soit le cas, celui du règlement prend le régime du cas
			$eFinancialYearPayment = $this->setRegime($eFinancialYearPayment, $accountingMode, $hasVat, otherMode: \financialYear\FinancialYear::CASH_RECEIPTS);
			$isAccounting = ($accountingMode === \financialYear\FinancialYear::ACCOUNTING);

			$dateInvoicing = date('Y-m-d', strtotime($eFinancialYearInvoicing['startDate'].' + 60 days'));
			$datePayment = date('Y-m-d', strtotime($eFinancialYearPayment['startDate'].' + 10 days'));

			$eLine = $this->getLine($dateInvoicing, [$dateInvoicing, $datePayment]);

			$this->assertFalse($eLine->acceptAccountNumberByFinancialYear(), $regime.' : la fiche suit la date de la facture, au livre');
			$this->assertEquals($isAccounting, $eLine->acceptAccountNumberByPayments(), $regime.' : les routes suivent aussi l\'exercice du règlement');
			$this->assertEquals($isAccounting, $this->isValidated($eLine), $regime.' : la garde des routes suit la même règle');

			$this->assertFalse($this->getLine($dateInvoicing, [$dateInvoicing])->acceptAccountNumberByPayments(), $regime.' : réglée dans l\'exercice de sa date, au livre, la facture refuse');
			$this->assertFalse($this->getLine($dateInvoicing, [NULL])->acceptAccountNumberByPayments(), $regime.' : un règlement sans date ne décide de rien');

		});

	}

	/**
	 * Les routes chargent la facture par `Line::getInvoicingSelectionForAccountNumber()`, ses règlements depuis la base
	 * commune : la sélection se joue ici sur une facture et un règlement posés dans la transaction, pas en mémoire.
	 */
	public function testTheRouteSelectionLoadsThePayments(): void {

		$eFinancialYearInvoicing = $this->financialYearByYear('2026');
		$eFinancialYearPayment = $this->setRegime(
			\financialYear\FinancialYearLib::getAll()->find(fn($eFinancialYear) => $eFinancialYear->is($eFinancialYearInvoicing) === FALSE, limit: 1, default: new \financialYear\FinancialYear()),
			\financialYear\FinancialYear::ACCOUNTING, TRUE,
			otherMode: \financialYear\FinancialYear::CASH_RECEIPTS
		);

		$eMethod = \payment\Method::model()
			->select(['id', 'name'])
			->whereStructure($this->eStructure)
			->whereFqn(\payment\MethodLib::TRANSFER)
			->get();

		if($this->assertDecorPresent($eMethod->notEmpty(), 'le moyen de règlement par virement de la structure') === FALSE) {
			return;
		}

		$partnerId = 990000000 + mt_rand(0, 9999999);

		$eInvoicing = new Invoicing([
			'partnerId' => $partnerId,
			'partner' => 1,
			'direction' => Invoicing::IN,
			'profile' => Invoicing::FINAL,
			'number' => 'AI-'.$partnerId,
			'type' => 380,
			'date' => date('Y-m-d', strtotime($eFinancialYearInvoicing['startDate'].' + 60 days')),
			'status' => Invoicing::SYNCHRONIZED,
			'buyer' => new \thirdParty\ThirdParty(),
			'seller' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => 10.0,
			'priceIncludingVat' => 12.0,
			'netPriceIncludingVat' => 12.0,
			'hasVat' => TRUE,
			'vat' => 2.0,
			'pdpStatus' => InvoicingSetting::STATUS_SENT,
			'createdAt' => date('Y-m-d H:i:s'),
		]);

		// Sans build() : une facture reçue naît de la synchronisation de la plateforme, qu'aucun geste ne rejoue ici
		InvoicingLib::create($eInvoicing);

		$ePayment = new \payment\Payment([
			'source' => \payment\Payment::INVOICING,
			'invoicing' => $eInvoicing,
			'structure' => $this->eStructure,
			'amountIncludingVat' => 12.0,
			'method' => $eMethod,
			'methodName' => $eMethod['name'],
			'status' => \payment\Payment::PAID,
			'paidAt' => date('Y-m-d', strtotime($eFinancialYearPayment['startDate'].' + 10 days')),
		]);

		// Sans build() : le règlement d'une facture électronique naît de la synchronisation, comme la facture
		\payment\Payment::model()->insert($ePayment);

		$eLine = new Line([
			'invoicing' => $eInvoicing,
			'identifier' => '1',
			'name' => 'Ligne',
			'description' => '',
			'netPriceExcludingVat' => 10.0,
		]);

		// Sans build() : une ligne reçue naît de la synchronisation, avec sa facture
		Line::model()->insert($eLine);

		// Les deux formes des routes : la sous-sélection de la ligne (`updateAccountNumber`,
		// `doUpdateAccountNumberCollection`) et la facture relue sur l'élément (`applyElement()`, pour `quick`)
		$eLineSelected = LineLib::getByIds([$eLine['id']], ['subtype', 'netPriceExcludingVat', 'invoicing' => Line::getInvoicingSelectionForAccountNumber()])->first();

		$eLineApplied = new Line(['id' => $eLine['id'], 'subtype' => NULL, 'netPriceExcludingVat' => 10.0, 'invoicing' => new Invoicing(['id' => $eInvoicing['id']])]);

		Invoicing::model()
			->select(Line::getInvoicingSelectionForAccountNumber())
			->get($eLineApplied['invoicing']);

		foreach(['sous-sélection' => $eLineSelected, 'élément relu' => $eLineApplied] as $form => $eLineLoaded) {

			$this->assertEquals(1, $eLineLoaded['invoicing']['cPayment']->count(), $form.' : la sélection des routes charge le règlement de la facture');
			$this->assertFalse($eLineLoaded->acceptAccountNumberByFinancialYear(), $form.' : la fiche suit la date de la facture, au livre');
			$this->assertTrue($eLineLoaded->acceptAccountNumberByPayments(), $form.' : les routes suivent le règlement chargé, au réel');

		}

	}

	public function testWithoutFinancialYearTheAccountIsAccepted(): void {

		// Sans build() : la structure qui tient sa précomptabilité sans exercice, posée dans la transaction
		\financialYear\FinancialYear::model()
			->whereId('>', 0)
			->delete();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertTrue(\financialYear\FinancialYearLib::getLastFinancialYear()->empty(), 'la structure n\'a plus d\'exercice');
		$this->assertTrue($this->getLine('2026-03-01')->acceptAccountNumberByFinancialYear(), 'sans exercice, rien ne se tient au livre');
		$this->assertTrue($this->getLine('2026-03-01', ['2026-04-01'])->acceptAccountNumberByPayments(), 'sans exercice, les routes acceptent le compte');

	}

	private function getLine(?string $date, array $paymentDates = []): Line {

		$cPayment = new \Collection();

		foreach($paymentDates as $key => $paymentDate) {
			$cPayment[] = new \payment\Payment(['id' => $key + 1, 'paidAt' => $paymentDate]);
		}

		return new Line([
			'id' => 1,
			'subtype' => NULL,
			'netPriceExcludingVat' => 10.0,
			'invoicing' => new Invoicing(['id' => 1, 'direction' => Invoicing::IN, 'type' => 380, 'profile' => Invoicing::FINAL, 'date' => $date, 'cPayment' => $cPayment]),
		]);

	}

	private function isValidated(Line $eLine): bool {

		try {
			$eLine->validate('acceptUpdateAccountNumber', 'acceptAccountNumberByPayments');
			return TRUE;
		} catch(\NotExpectedAction) {
			return FALSE;
		}

	}

	private function setRegime(\financialYear\FinancialYear $eFinancialYearDecides, string $accountingMode, bool $hasVat, ?string $otherMode = NULL): \financialYear\FinancialYear {

		$otherMode ??= match($accountingMode) {
			\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::CASH_RECEIPTS,
			\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::ACCOUNTING,
		};

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {

			$mode = $eFinancialYear->is($eFinancialYearDecides) ? $accountingMode : $otherMode;

			// Sans build() : l'écran de l'exercice ne change pas la tenue d'un exercice qui porte des écritures
			\financialYear\FinancialYear::model()->update($eFinancialYear, [
				'accountingMode' => $mode,
				'accountingType' => match($mode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		}

		// Sans build() : l'assujettissement se choisit dans la configuration, le cas ne lit que l'exercice
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		return \financialYear\FinancialYearLib::getById($eFinancialYearDecides['id']);

	}

}
?>

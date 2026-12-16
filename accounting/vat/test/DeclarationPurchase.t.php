<?php
namespace vat;

/**
 * La taxe des factures reçues de biens déduite sur la période où le droit est né, avant leur règlement
 * (DeclarationPurchaseLib) : ce que lit la déclaration ouverte, dans quels régimes, et les traces que le dépôt écrit.
 *
 * Seule la trésorerie assujettie est concernée : l'engagement écrit la taxe à la date de la facture, et une structure
 * non assujettie ne déduit rien. La structure de référence porte ses propres factures reçues : tout se mesure en écart,
 * avant et après la facture du cas.
 *
 * Les montants sont posés à la main : une facture de 120 TTC à 20 % porte 20 de taxe.
 *
 * Lancement : dev/test package=vat file=DeclarationPurchase
 */
class DeclarationPurchaseTest extends \preaccounting\FecFixtureTest {

	/** L'assujettissement à toute date du cas, posé par une ligne d'historique : AccountingTest::setUp() a vidé le sien. */
	private function setHasVat(bool $hasVat): void {

		// Écrite sans ConfigurationHistoryLib, comme HasVatGate : le décor ne pose que la réponse à une date
		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => $hasVat],
			'effectiveAt' => '2000-01-01',
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

	}

	/** Une facture de bien reçue aujourd'hui, dont le vendeur dit l'exigibilité à la date du jour (BT-7), rien de réglé. */
	private function createPurchase(array $properties = []): \invoicing\Invoicing {

		return $this->createInvoicingIn(120.00, 20.0, $properties + [
			'vatDueDate' => \Clock::date(),
			'paymentAmount' => 0.0,
		]);

	}

	private function getPeriodSearch(): \Search {

		return VatLib::getSearchForPeriod(date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())));

	}

	private function readPeriod(): float {

		return (float)(DeclarationPurchaseLib::getContext($this->eStructure, $this->getFinancialYear(), $this->getPeriodSearch())['period'][\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT]['all']['amount'] ?? 0.0);

	}

	public function testOnlyCashWithVat(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			// La comptabilité complète se parcourt dans ses deux tenues : la trésorerie déduit à la période du droit
			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();
				$this->setHasVat($hasVat);

				$before = $this->readPeriod();
				$this->createPurchase();
				$after = $this->readPeriod();

				$expected = ($hasVat and $accountingType === \financialYear\FinancialYear::CASH) ? 20.0 : 0.0;

				$this->assertEquals($expected, round($after - $before, 2), $label);

			}

		});

	}

	public function testPaymentChoiceAndPaidInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$before = $this->readPeriod();

		// Laissée au paiement par l'utilisateur
		$this->createPurchase(['vatDeductionChoice' => \invoicing\Invoicing::PAYMENT]);
		$this->assertEquals(0.0, round($this->readPeriod() - $before, 2), 'choix PAYMENT');

		// Réglée à la moitié : la trace prend la moitié de la taxe
		$this->createPurchase(['paymentAmount' => 60.0]);
		$this->assertEquals(10.0, round($this->readPeriod() - $before, 2), 'réglée à moitié');

		// Soldée : plus rien n'est dû, la taxe attend l'écriture du règlement
		$this->createPurchase(['paymentAmount' => 120.0]);
		$this->assertEquals(10.0, round($this->readPeriod() - $before, 2), 'soldée');

		// Une facture de prestation dont le vendeur ne dit rien attend son règlement
		$this->createPurchase(['vatDueDate' => NULL, 'raw' => ['process_control' => ['business_process_type' => 'S1']]]);
		$this->assertEquals(10.0, round($this->readPeriod() - $before, 2), 'prestation S1');

	}

	/** La case des autres biens et services des trois formulaires prend la taxe de la facture, et rien d'autre ne bouge. */
	public function testCases(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$read = function() {

			$context = VatLib::getContext($this->getStructureAccounting(), $this->getFinancialYear(), $this->getPeriodSearch(), 2);

			return [
				'ca3' => Ca3_2026Lib::getCollected($context, 2),
				'ca12' => Ca12_2025Lib::getCollected($context, 2),
				'ca12a' => Ca12a_2025Lib::getCollected($context, 2),
			];

		};

		$before = $read();
		$this->createPurchase();
		$after = $read();

		foreach(['ca3', 'ca12', 'ca12a'] as $cerfa) {

			$this->assertEquals(20.0, round((float)($after[$cerfa]['0702'] ?? 0.0) - (float)($before[$cerfa]['0702'] ?? 0.0), 2), $cerfa.' : 0702');
			$this->assertEquals(0.0, round((float)($after[$cerfa]['0703'] ?? 0.0) - (float)($before[$cerfa]['0703'] ?? 0.0), 2), $cerfa.' : 0703');
			$this->assertEquals(0.0, round((float)($after[$cerfa]['0059'] ?? 0.0) - (float)($before[$cerfa]['0059'] ?? 0.0), 2), $cerfa.' : 0059');

		}

	}

	public function testTracesFollowTheDeclaration(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createPurchase();

		// La déclaration et ses traces portent leur auteur (createdBy)
		$this->setAdminOnline();

		// Une période d'un jour, qu'aucune déclaration de la structure de référence ne porte (UNIQUE from, to) ; posée sans
		// build(), ce cas ne regarde que les traces. La photo ne porte que la liste des factures comptées, que le dépôt
		// trace, prise comme l'enregistrement la prend
		$eDeclaration = new Declaration([
			'from' => \Clock::date(),
			'to' => \Clock::date(),
			'limit' => \Clock::date(),
			'status' => Declaration::DRAFT,
			'cerfa' => Declaration::CA3,
			'cerfaYear' => (int)mb_substr(\Clock::date(), 0, 4),
			'financialYear' => $this->getFinancialYear(),
			'data' => [],
			'collectedData' => DeclarationPurchaseLib::getCollectedTaken($this->eStructure, $this->getFinancialYear(), VatLib::getSearchForPeriod(\Clock::date(), \Clock::date())),
		]);

		DeclarationLib::create($eDeclaration);

		DeclarationPurchaseLib::attachDeclaration($eDeclaration);

		$eDeclarationPurchase = DeclarationPurchase::model()
			->select(DeclarationPurchase::getSelection())
			->whereDeclaration($eDeclaration)
			->whereInvoicing($eInvoicing)
			->get();

		$this->assertTrue($eDeclarationPurchase->notEmpty(), 'la facture est tracée');
		$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE, $eDeclarationPurchase['rightOrigin']);
		$this->assertEquals(\Clock::date(), $eDeclarationPurchase['rightDate']);
		$this->assertEquals(100.0, (float)$eDeclarationPurchase['amountExcludingVat']);
		$this->assertEquals(20.0, (float)$eDeclarationPurchase['vat']);
		$this->assertFalse($eDeclarationPurchase['caughtUp']);

		// Rejouée, la trace ne double pas
		DeclarationPurchaseLib::attachDeclaration($eDeclaration);
		$this->assertEquals(1, DeclarationPurchase::model()->whereDeclaration($eDeclaration)->whereInvoicing($eInvoicing)->count());

		// La déclaration déposée lit ses traces, par la recherche que bâtit VatLib::getSearchForPeriod()
		$search = new \Search(['vatDeclaration' => $eDeclaration, 'financialYear' => new \financialYear\FinancialYear()]);
		$context = DeclarationPurchaseLib::getContext($this->eStructure, $this->getFinancialYear(), $search);
		$this->assertTrue(($context['period'][\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT]['all']['amount'] ?? 0.0) >= 20.0, 'la déclaration déposée lit la trace');

		// Un envoi rejeté d'une déclaration jamais déposée libère ses traces
		DeclarationPurchaseLib::release($eDeclaration);
		$this->assertEquals(0, DeclarationPurchase::model()->whereDeclaration($eDeclaration)->count(), 'libérée au rejet');

		// La suppression de la déclaration emporte ses traces
		DeclarationPurchaseLib::attachDeclaration($eDeclaration);
		DeclarationLib::delete($eDeclaration);
		$this->assertEquals(0, DeclarationPurchase::model()->whereDeclaration($eDeclaration)->count(), 'supprimée avec la déclaration');

	}

	/**
	 * Le dépôt à la main trace ce que le dernier enregistrement a compté : une facture arrivée entre les deux n'est pas
	 * dans les cases déposées, elle n'est donc pas tracée. Encore due, elle est une omission de la période de son droit,
	 * que la déclaration suivante rattrape.
	 */
	public function testDepositTracesTheSave(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setAdminOnline();

		// Écrit sans FinancialYearLib::update() : l'enregistrement tire son formulaire du régime de TVA de l'exercice, que
		// le décor ne pose pas, et ce cas ne regarde que les traces
		\financialYear\FinancialYear::model()
			->whereId($this->getFinancialYear())
			->update(['vatSystem' => \financialYear\FinancialYear::REEL_NORMAL, 'vatFrequency' => \financialYear\FinancialYear::MONTHLY]);

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$eInvoicingSaved = $this->createPurchase();

		// Une période d'un jour, qu'aucune déclaration de la structure de référence ne porte (UNIQUE from, to)
		DeclarationLib::saveCerfa($this->eStructure, $this->getFinancialYear(), \Clock::date(), \Clock::date(), ['0702' => 20], \Clock::date());

		$eDeclaration = DeclarationLib::getByDates(\Clock::date(), \Clock::date());
		$data = $eDeclaration['data'];

		$eInvoicingArrived = $this->createPurchase();

		DeclarationLib::declare($eDeclaration);

		$this->assertEquals(20.0, (float)DeclarationPurchase::model()->select('vat')->whereDeclaration($eDeclaration)->whereInvoicing($eInvoicingSaved)->getValue('vat'), 'la facture comptée à l\'enregistrement est tracée');
		$this->assertEquals(0, DeclarationPurchase::model()->whereInvoicing($eInvoicingArrived)->count(), 'la facture arrivée après l\'enregistrement n\'est pas tracée');
		$this->assertEquals($data, DeclarationLib::getByDates(\Clock::date(), \Clock::date())['data'], 'les cases déposées sont celles de l\'enregistrement');

		// Sans trace, son règlement la déduit en entier, une seule fois
		$this->assertEquals([], DeclarationPurchaseLib::getDeducted($this->eStructure, $eInvoicingArrived), 'aucune part déduite à solder au règlement');

		// Arrivée le jour du dépôt de la période de son droit, que la déclaration déposée n'a pas tracée : la déclaration
		// suivante la rattrape
		$tomorrow = date('Y-m-d', strtotime(\Clock::date().' + 1 DAY'));
		$candidates = DeclarationPurchaseLib::getCandidates($this->eStructure, new Declaration(), $tomorrow, $tomorrow, $tomorrow)['taken'];
		$candidates = array_values(array_filter($candidates, fn(array $candidate) => $candidate['eInvoicing']->is($eInvoicingArrived)));
		$this->assertEquals([[TRUE, 20.0]], array_map(fn(array $candidate) => [$candidate['caughtUp'], $candidate['vat']], $candidates), 'la déclaration suivante la rattrape');

	}


	/**
	 * Garde-fou daté : le délai de l'article 208, I de l'annexe II au CGI n'est pas contrôlé sur le règlement d'une facture
	 * perdue ou laissée à son règlement (DeclarationPurchaseLib::isOmitted()). Rouge six mois avant le premier règlement
	 * qu'il peut atteindre, pour que le contrôle s'écrive à temps.
	 */
	public function testDeadlineUncheckedUntil(): void {

		$limit = DeclarationPurchaseLib::DEADLINE_UNCHECKED_UNTIL;
		$notice = date('Y-m-d', strtotime($limit.' - '.DeclarationPurchaseLib::DEADLINE_NOTICE_IN_MONTHS.' months'));

		$this->assertFalse(DeclarationPurchaseLib::isDeadlineCheckDue(date('Y-m-d', strtotime($notice.' - 1 day'))), 'la veille du préavis : rien');
		$this->assertTrue(DeclarationPurchaseLib::isDeadlineCheckDue($notice), 'au début du préavis : dû');
		$this->assertTrue(DeclarationPurchaseLib::isDeadlineCheckDue($limit), 'à la limite : dû');

		$this->assertFalse(
			DeclarationPurchaseLib::isDeadlineCheckDue(),
			'écrire avant le '.$limit.' le contrôle du délai de l\'article 208, I de l\'annexe II au CGI, qui agit au calcul de la déclaration : une facture laissée à son règlement dont le droit est né en 2025 est prise par une déclaration déposée à partir de cette date'
		);

	}

	/**
	 * Le délai au jour d'aujourd'hui, sans contrôle : une facture de 100 € HT dont le droit est né le 15/02/2026, jamais
	 * prise, est perdue au dépôt de 2029 et n'est pas tracée. Son règlement la déduirait alors en entier, ce que rien ne
	 * retient (DEADLINE_UNCHECKED_UNTIL). Une facture émise le 10/01/2026 pour une livraison du 15/12/2025, que décembre
	 * n'a pas prise ni l'utilisateur laissée à la période, n'est ni rattrapée ni perdue, son droit étant né avant
	 * RIGHT_FROM : elle reste à son règlement (testRightFromChoice() pour le choix de la période).
	 */
	public function testDeadlineToday(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$this->setClock('2026-02-16 10:00:00');

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => '2026-02-15', 'vatDueDate' => '2026-02-15', 'paymentAmount' => 0.0, 'vatDeductionChoice' => \invoicing\Invoicing::PERIOD]);
		$eInvoicingOld = $this->createInvoicingIn(120.00, 20.0, ['date' => '2026-01-10', 'vatDueDate' => '2025-12-15', 'paymentAmount' => 0.0, 'vatDeductionChoice' => NULL]);

		$candidates = DeclarationPurchaseLib::getCandidates($this->eStructure, new Declaration(), '2029-01-01', '2029-01-31', '2029-02-10');

		$find = fn(array $list, \invoicing\Invoicing $e) => array_values(array_map(fn(array $candidate) => (float)$candidate['vat'], array_filter($list, fn(array $candidate) => $candidate['eInvoicing']->is($e))));

		$this->assertEquals([[], [20.0]], [$find($candidates['taken'], $eInvoicing), $find($candidates['lost'], $eInvoicing)], 'droit de 2026 : perdu au dépôt de 2029, non pris');
		$this->assertEquals([[], []], [$find($candidates['taken'], $eInvoicingOld), $find($candidates['lost'], $eInvoicingOld)], 'droit de 2025 : ni pris ni perdu, il reste à son règlement');

		$candidates = DeclarationPurchaseLib::getCandidates($this->eStructure, new Declaration(), '2028-12-01', '2028-12-31', '2029-01-10');

		$this->assertEquals([[], [20.0]], [$find($candidates['taken'], $eInvoicing), $find($candidates['lost'], $eInvoicing)], 'déposée en janvier 2029, décembre 2028 la perd aussi');

		$candidates = DeclarationPurchaseLib::getCandidates($this->eStructure, new Declaration(), '2028-12-01', '2028-12-31', '2028-12-31');

		$this->assertEquals([[20.0], []], [$find($candidates['taken'], $eInvoicing), $find($candidates['lost'], $eInvoicing)], 'déposée le 31/12/2028, encore rattrapée');
		$this->assertEquals([[], []], [$find($candidates['taken'], $eInvoicingOld), $find($candidates['lost'], $eInvoicingOld)], 'déposée le 31/12/2028, le droit de 2025 n\'est ni pris ni perdu');

	}

	/**
	 * Le choix de l'utilisateur l'emporte sur RIGHT_FROM. Trois factures émises le 10/01/2026, encore dues, que la
	 * déclaration de janvier 2026 lit : sans choix, un droit né le 15/12/2025 reste à son règlement, rendu à part ;
	 * laissé à la période, le même droit est rattrapé en 0059 ; laissé à la période, un droit né le 15/12/2023, avant le
	 * délai d'une déclaration déposée en 2026, est perdu.
	 */
	public function testRightFromChoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$this->setClock('2026-01-20 10:00:00');

		$eInvoicingNone = $this->createInvoicingIn(120.00, 20.0, ['date' => '2026-01-10', 'vatDueDate' => '2025-12-15', 'paymentAmount' => 0.0, 'vatDeductionChoice' => NULL]);
		$eInvoicingPeriod = $this->createInvoicingIn(120.00, 20.0, ['date' => '2026-01-10', 'vatDueDate' => '2025-12-15', 'paymentAmount' => 0.0, 'vatDeductionChoice' => \invoicing\Invoicing::PERIOD]);
		$eInvoicingLost = $this->createInvoicingIn(120.00, 20.0, ['date' => '2026-01-10', 'vatDueDate' => '2023-12-15', 'paymentAmount' => 0.0, 'vatDeductionChoice' => \invoicing\Invoicing::PERIOD]);

		$candidates = DeclarationPurchaseLib::getCandidates($this->eStructure, new Declaration(), '2026-01-01', '2026-01-31', '2026-01-20');

		$find = fn(array $list, \invoicing\Invoicing $e) => array_values(array_map(fn(array $candidate) => (float)$candidate['vat'], array_filter($list, fn(array $candidate) => $candidate['eInvoicing']->is($e))));
		$read = fn(\invoicing\Invoicing $e) => [$find($candidates['taken'], $e), $find($candidates['lost'], $e), $find($candidates['rightFrom'], $e)];

		$this->assertEquals([[], [], [20.0]], $read($eInvoicingNone), 'sans choix, le droit de 2025 reste à son règlement, rendu à part');
		$this->assertEquals([[20.0], [], []], $read($eInvoicingPeriod), 'laissé à la période, le droit de 2025 est rattrapé');
		$this->assertEquals([[], [20.0], []], $read($eInvoicingLost), 'laissé à la période, le droit de 2023 est perdu au dépôt de 2026');

	}

}
?>

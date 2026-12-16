<?php
namespace vat;

/**
 * Ce que l'onglet Factures d'achat de la déclaration lit de la déduction avant le règlement (DeclarationPurchaseLib::getForCheck()),
 * le choix de l'utilisateur par facture (invoicing.vatDeductionChoice), et la fréquence qu'une déclaration rouverte garde
 * (étape `reopened` de financialYear\FinancialYear::vatFrequency), et la ligne de l'onglet Contrôle qui y renvoie
 * (DeclarationPurchaseLib::getCheckSummary()).
 *
 * Seule la trésorerie assujettie a une liste : l'engagement écrit la taxe à la date de la facture, et une structure non
 * assujettie ne déduit rien. La structure de référence porte ses propres factures reçues : chaque cas cherche la sienne
 * dans la liste.
 *
 * Lancement : dev/test package=vat file=DeclarationPurchaseCheck
 */
class DeclarationPurchaseCheckTest extends \preaccounting\FecFixtureTest {

	/** L'assujettissement à toute date du cas, posé par une ligne d'historique : AccountingTest::setUp() a vidé le sien. */
	private function setHasVat(bool $hasVat): void {

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();

		// Écrite sans ConfigurationHistoryLib, comme DeclarationPurchase : le décor ne pose que la réponse à une date
		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => $hasVat],
			'effectiveAt' => '2000-01-01',
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

	}

	/** Une facture de bien reçue aujourd'hui, 120 TTC dont 20 de taxe, exigible à la date du jour (BT-7), rien de réglé. */
	private function createPurchase(array $properties = []): \invoicing\Invoicing {

		return $this->createInvoicingIn(120.00, 20.0, $properties + [
			'vatDueDate' => \Clock::date(),
			'paymentAmount' => 0.0,
		]);

	}

	private function getCheck(Declaration $eDeclaration = new Declaration()): array {

		return DeclarationPurchaseLib::getForCheck($this->eStructure, $this->getFinancialYear(), $eDeclaration, date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())));

	}

	/** Les lignes de la facture dans la liste. */
	private function getRows(array $check, \invoicing\Invoicing $eInvoicing): array {

		return array_values(array_filter($check['rows'], fn(array $row) => $row['eInvoicing']->is($eInvoicing)));

	}

	/** La déclaration du mois, posée sans build() : ce cas ne regarde que ce que l'onglet lit de son état. */
	private function createDeclaration(?string $declaredAt): Declaration {

		$this->setAdminOnline();

		$from = date('Y-m-01', strtotime(\Clock::date()));

		Declaration::model()->whereFrom($from)->delete();

		$eDeclaration = new Declaration([
			'from' => $from,
			'to' => date('Y-m-t', strtotime($from)),
			'limit' => date('Y-m-19', strtotime($from.' + 1 MONTH')),
			'status' => ($declaredAt === NULL) ? Declaration::DRAFT : Declaration::DECLARED,
			'declaredAt' => $declaredAt,
			'cerfa' => Declaration::CA3,
			'cerfaYear' => (int)mb_substr($from, 0, 4),
			'financialYear' => $this->getFinancialYear(),
			'data' => [],
		]);

		Declaration::model()->insert($eDeclaration);

		return DeclarationLib::getById($eDeclaration['id']);

	}

	/** La trace de la facture, posée sans attachDeclaration() : ce cas ne regarde que ce que l'onglet lit des traces. */
	private function createTrace(Declaration $eDeclaration, \invoicing\Invoicing $eInvoicing): void {

		$eDeclarationPurchase = new DeclarationPurchase([
			'declaration' => $eDeclaration,
			'invoicing' => $eInvoicing,
			'rightOrigin' => DeclarationPurchase::VAT_DUE_DATE,
			'rightDate' => \Clock::date(),
			'caughtUp' => FALSE,
			'amountExcludingVat' => 100.0,
			'vat' => 20.0,
			'vatAsset' => 0.0,
			'hash' => NULL,
			'createdAt' => \Clock::datetime(),
		]);

		DeclarationPurchase::model()->insert($eDeclarationPurchase);

	}

	/** La facture n'est listée qu'en trésorerie assujettie, en ligne 0702, avec sa roue. */
	public function testListOnlyCashWithVat(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$eInvoicing = $this->createPurchase();
				$check = $this->getCheck();
				$rows = $this->getRows($check, $eInvoicing);

				$this->assertFalse($check['declared'], $label.' : brouillon');

				if($hasVat and $accountingType === \financialYear\FinancialYear::CASH) {

					$this->assertEquals(1, count($rows), $label.' : une ligne');
					$this->assertEquals('0702', $rows[0]['group'], $label.' : ligne 0702');
					$this->assertEquals(20.0, $rows[0]['vat'], $label.' : taxe');
					$this->assertEquals(100.0, $rows[0]['amountExcludingVat'], $label.' : base');
					$this->assertEquals(DeclarationPurchase::VAT_DUE_DATE, $rows[0]['rightOrigin'], $label.' : origine');
					$this->assertTrue($rows[0]['editable'], $label.' : la roue');

				} else {
					$this->assertEquals([], $check['rows'], $label.' : rien');
				}

			}

		});

	}

	/** Le choix de l'utilisateur déplace la facture : au règlement, puis sur la période, puis de nouveau à la règle. */
	public function testChoiceMovesTheInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		// Une prestation : la règle la laisse au règlement, le choix PERIOD la fait déduire
		$eInvoicing = $this->createPurchase(['vatDueDate' => NULL, 'raw' => ['process_control' => ['business_process_type' => 'S1']]]);
		$this->assertEquals([], $this->getRows($this->getCheck(), $eInvoicing), 'prestation : pas listée');

		foreach([
			[\invoicing\Invoicing::PERIOD, '0702', DeclarationPurchase::USER],
			[\invoicing\Invoicing::PAYMENT, 'payment', DeclarationPurchase::USER],
			['', NULL, NULL],
		] as [$choice, $group, $origin]) {

			// Le chemin de la route : build() puis update(), sur ce que la roue poste
			$fw = new \FailWatch();

			$eInvoicing = \invoicing\InvoicingLib::getById($eInvoicing['id']);
			$eInvoicing->build(['vatDeductionChoice'], ['vatDeductionChoice' => $choice]);

			$this->assertTrue($fw->ok(), 'choix '.$choice.' : build accepte');

			\invoicing\InvoicingLib::update($eInvoicing, ['vatDeductionChoice']);

			$this->assertEquals(($choice === '') ? NULL : $choice, \invoicing\InvoicingLib::getById($eInvoicing['id'])['vatDeductionChoice'], 'choix '.$choice.' : écrit');

			$rows = $this->getRows($this->getCheck(), $eInvoicing);

			if($group === NULL) {
				$this->assertEquals([], $rows, 'choix annulé : de nouveau à la règle');
			} else {
				$this->assertEquals($group, $rows[0]['group'] ?? NULL, 'choix '.$choice.' : groupe');
				$this->assertEquals($origin, $rows[0]['rightOrigin'] ?? NULL, 'choix '.$choice.' : origine');
				$this->assertEquals(20.0, $rows[0]['vat'] ?? NULL, 'choix '.$choice.' : taxe');
				$this->assertTrue($rows[0]['editable'] ?? FALSE, 'choix '.$choice.' : la roue reste');
			}

		}

		// Une valeur hors de l'énumération est refusée par le schéma
		$fw = new \FailWatch();
		$eInvoicing->build(['vatDeductionChoice'], ['vatDeductionChoice' => 'toujours']);
		$this->assertTrue($fw->has('Invoicing::vatDeductionChoice.check'), 'valeur inconnue refusée');

	}

	/**
	 * Une facture de bien sans date ni code d'exigibilité, dans chacun des quatre régimes : son cadre de facturation dit où
	 * va sa taxe en trésorerie assujettie. B en 0702, à sa livraison ; S au règlement, sans ligne ; M et l'absence de
	 * cadre reportées au règlement, avec la roue et l'origine de la règle. Sous le code 3 (émission), la facture double
	 * reste en 0702. Choisie sur la période, la facture double passe en 0702 sous le choix de l'utilisateur. Ailleurs
	 * qu'en trésorerie assujettie, rien.
	 */
	public function testFrameRows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$create = fn(?string $businessProcess, ?string $code = NULL) => $this->createPurchase([
				'vatDueDate' => NULL,
				'vatDueDateCode' => $code,
				'raw' => ($businessProcess === NULL) ? [] : ['process_control' => ['business_process_type' => $businessProcess]],
			]);

			$cases = [
				'B1' => [$create('B1'), [['0702', DeclarationPurchase::BUSINESS_PROCESS, 20.0, TRUE]]],
				'S1' => [$create('S1'), []],
				'M1' => [$create('M1'), [['payment', DeclarationPurchase::BUSINESS_PROCESS, 20.0, TRUE]]],
				'sans cadre' => [$create(NULL), [['payment', DeclarationPurchase::LINE_NATURE, 20.0, TRUE]]],
				'M1, code 3' => [$create('M1', \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE), [['0702', DeclarationPurchase::VAT_DUE_DATE_CODE, 20.0, TRUE]]],
				'M2, déjà payée' => [$create('M2'), []],
			];

			$check = $this->getCheck();
			$rows = fn(array $check, \invoicing\Invoicing $e) => array_map(fn(array $row) => [$row['group'], $row['rightOrigin'], $row['vat'], $row['editable']], $this->getRows($check, $e));

			// En trésorerie, la comptabilité complète comme le livre des recettes, seule l'assujettie a une liste
			$concerned = $hasVat;

			foreach($cases as $case => [$eInvoicing, $expected]) {
				$this->assertEquals($concerned ? $expected : [], $rows($check, $eInvoicing), $label.' : '.$case);
			}

			if($concerned === FALSE) {
				return;
			}

			$eInvoicing = \invoicing\InvoicingLib::getById($cases['M1'][0]['id']);
			$eInvoicing['vatDeductionChoice'] = \invoicing\Invoicing::PERIOD;
			\invoicing\InvoicingLib::update($eInvoicing, ['vatDeductionChoice']);

			$this->assertEquals([['0702', DeclarationPurchase::USER, 20.0, TRUE]], $rows($this->getCheck(), $eInvoicing), $label.' : M1 choisie sur la période');

			$text = $this->getText($check, date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())));

			foreach([
				'La TVA de travaux sur un bâtiment est déduite au règlement de la facture, et celle d\'un immeuble à construire à chaque règlement. Pour une facture de cette liste qui porte sur l\'un ou l\'autre, choisissez « Déduire au règlement » dans le menu de la roue, au bout de sa ligne. Ne changez rien pour une facture de travaux qui indique que le fournisseur a opté pour les débits.',
				'La TVA d\'un achat de biens à un fournisseur soumis à la TVA sur les encaissements, comme un exploitant agricole ou un négociant en bestiaux, est déduite au règlement de la facture. Pour un tel fournisseur, choisissez « Toujours déduire au règlement pour ce fournisseur » dans le menu de la roue, au bout de la ligne d\'une de ses factures. Ne changez rien si la facture indique que ce fournisseur a opté pour les débits.',
				'Reportées au règlement',
			] as $expected) {
				$this->assertTrue(str_contains($text, $expected), $label.' : l\'onglet porte « '.mb_substr($expected, 0, 40).' »');
			}

		});

	}

	/** Un fournisseur à la TVA sur les encaissements, créé dans la transaction du cas. */
	private function createSupplierOnPayment(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Fournisseur aux encaissements du décor',
			'hasSupplierVatOnPayment' => TRUE,
		]);

		\thirdParty\ThirdPartyLib::create($eThirdParty, match: FALSE);

		return $eThirdParty;

	}

	/**
	 * La facture de biens (B1) d'un fournisseur à la TVA sur les encaissements est reportée au règlement, sous l'origine
	 * qui le dit, en trésorerie assujettie seulement (article 298 bis du CGI, I, 2°). Ce que la facture dit l'emporte, et
	 * le choix de l'utilisateur garde le dernier mot.
	 */
	public function testSupplierOnPaymentRows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		// Un seul fournisseur pour les quatre régimes : les factures d'un régime restent dans la transaction du cas
		$eThirdParty = $this->createSupplierOnPayment();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eThirdParty) {

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$create = fn(?string $businessProcess, ?string $code = NULL) => $this->createPurchase([
				'seller' => $eThirdParty,
				'vatDueDate' => NULL,
				'vatDueDateCode' => $code,
				'raw' => ($businessProcess === NULL) ? [] : ['process_control' => ['business_process_type' => $businessProcess]],
			]);

			$cases = [
				'B1' => [$create('B1'), [['payment', DeclarationPurchaseLib::SUPPLIER_ON_PAYMENT, 20.0, TRUE]]],
				'B1, code 3' => [$create('B1', \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE), [['0702', DeclarationPurchase::VAT_DUE_DATE_CODE, 20.0, TRUE]]],
				'M1' => [$create('M1'), [['payment', DeclarationPurchase::BUSINESS_PROCESS, 20.0, TRUE]]],
				'S1' => [$create('S1'), []],
			];

			$check = $this->getCheck();
			$rows = fn(array $check, \invoicing\Invoicing $e) => array_map(fn(array $row) => [$row['group'], $row['rightOrigin'], $row['vat'], $row['editable']], $this->getRows($check, $e));

			foreach($cases as $case => [$eInvoicing, $expected]) {
				$this->assertEquals($hasVat ? $expected : [], $rows($check, $eInvoicing), $label.' : '.$case);
			}

			if($hasVat === FALSE) {
				return;
			}

			$eInvoicing = \invoicing\InvoicingLib::getById($cases['B1'][0]['id']);
			$eInvoicing['vatDeductionChoice'] = \invoicing\Invoicing::PERIOD;
			\invoicing\InvoicingLib::update($eInvoicing, ['vatDeductionChoice']);

			$this->assertEquals([['0702', DeclarationPurchase::USER, 20.0, TRUE]], $rows($this->getCheck(), $eInvoicing), $label.' : B1 choisie sur la période');

		});

	}

	/**
	 * La roue d'une facture propose « Toujours déduire au règlement pour ce fournisseur » sur une facture de biens (B) d'un
	 * tiers pas encore marqué, en trésorerie assujettie seulement, la seule où l'onglet a une liste. Ni sur la facture d'un
	 * fournisseur déjà marqué, ni sur une facture double, ni sur une facture qui dit sa taxe exigible à l'émission ou à la
	 * livraison, ni sur un acompte, ni sur un avoir. Un acompte de profil DEPOSIT n'a pas de cas : la liste l'écarte avant
	 * (`whereProfile()` de getCandidates() et de getPostponed()). Le lien porte le tiers que la route marque.
	 */
	public function testSupplierMarkableRows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eThirdPartyMarked = $this->createSupplierOnPayment();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eThirdPartyMarked) {

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			// Un fournisseur par régime : les factures du régime précédent restent dans la transaction du cas
			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Fournisseur à marquer du décor '.$label,
				'hasSupplierVatOnPayment' => FALSE,
			]);

			\thirdParty\ThirdPartyLib::create($eThirdParty, match: FALSE);

			$create = fn(\thirdParty\ThirdParty $eThirdPartySeller, string $businessProcess, array $properties = []) => $this->createPurchase($properties + [
				'seller' => $eThirdPartySeller,
				'vatDueDate' => NULL,
				'raw' => ['process_control' => ['business_process_type' => $businessProcess]],
			]);

			$cases = [
				'B1' => [$create($eThirdParty, 'B1'), [['0702', TRUE]]],
				'B1 avec BT-7' => [$create($eThirdParty, 'B1', ['vatDueDate' => \Clock::date()]), [['0702', TRUE]]],
				'B1 d\'un fournisseur marqué' => [$create($eThirdPartyMarked, 'B1'), [['payment', FALSE]]],
				'B1, code 3' => [$create($eThirdParty, 'B1', ['vatDueDateCode' => \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE]), [['0702', FALSE]]],
				'B1, code 35' => [$create($eThirdParty, 'B1', ['vatDueDateCode' => \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_DELIVERY]), [['0702', FALSE]]],
				'B1, acompte 386' => [$create($eThirdParty, 'B1', ['type' => 386]), [['0702', FALSE]]],
				'M1' => [$create($eThirdParty, 'M1'), [['payment', FALSE]]],
				'B1 citée par un avoir' => [$create($eThirdParty, 'B1'), [['0702', TRUE]]],
			];

			// Un avoir n'entre dans la liste qu'en citant sa facture
			$cases['B1, avoir 381'] = [$create($eThirdParty, 'B1', [
				'type' => 381,
				'raw' => [
					'process_control' => ['business_process_type' => 'B1'],
					'preceding_invoice_references' => [['reference' => $cases['B1 citée par un avoir'][0]['number']]],
				],
			]), [['0702', FALSE]]];

			$check = $this->getCheck();
			$rows = fn(\invoicing\Invoicing $e) => array_map(fn(array $row) => [$row['group'], $row['supplierMarkable']], $this->getRows($check, $e));

			foreach($cases as $case => [$eInvoicing, $expected]) {
				$this->assertEquals($hasVat ? $expected : [], $rows($eInvoicing), $label.' : '.$case);
			}

			// Le lien de la roue, dont la route lit le tiers : un par ligne qui le propose, aucun pour le fournisseur marqué
			$html = new DeclarationPurchaseUi()->getCheck($this->eStructure, $check, ['from' => date('Y-m-01', strtotime(\Clock::date())), 'to' => date('Y-m-t', strtotime(\Clock::date()))], Declaration::CA3, FALSE);
			$link = fn(string $html, \thirdParty\ThirdParty $e) => substr_count($html, 'doUpdateSupplierVatOnPayment?structure='.$this->eStructure['id'].'" post-id="'.$e['id'].'" post-has-supplier-vat-on-payment="1"');

			$this->assertEquals($hasVat ? 3 : 0, $link($html, $eThirdParty), $label.' : la roue propose la marque sur les trois factures de biens, pas sur l\'avoir');
			$this->assertEquals(0, $link($html, $eThirdPartyMarked), $label.' : la roue ne la propose pas pour le fournisseur déjà marqué');

			if($hasVat === FALSE) {
				return;
			}

			// Déposée, la déclaration lit sa trace sans roue, donc sans marque à proposer
			$eDeclaration = $this->createDeclaration(\Clock::datetime());
			$this->createTrace($eDeclaration, $cases['B1'][0]);

			$checkDeclared = $this->getCheck($eDeclaration);
			$this->assertEquals([['0702', FALSE, TRUE]], array_map(fn(array $row) => [$row['group'], $row['editable'], $row['supplierMarkable']], $this->getRows($checkDeclared, $cases['B1'][0])), $label.' : déposée, la ligne n\'a plus de roue');

			$html = new DeclarationPurchaseUi()->getCheck($this->eStructure, $checkDeclared, ['from' => date('Y-m-01', strtotime(\Clock::date())), 'to' => date('Y-m-t', strtotime(\Clock::date()))], Declaration::CA3, FALSE);
			$this->assertEquals(0, $link($html, $eThirdParty), $label.' : déposée, la roue ne propose plus la marque');

		});

	}

	/** Une ligne du tableau, sur une facture montée sans la base : getCheckSummary() ne lit que son groupe, sa taxe et son sens. */
	private function getSummaryRow(string $group, int $invoicingId, float $vat, int $type = 380): array {

		return [
			'group' => $group,
			'vat' => $vat,
			'eInvoicing' => new \invoicing\Invoicing([
				'id' => $invoicingId,
				'direction' => \invoicing\Invoicing::IN,
				'type' => $type,
				'priceIncludingVat' => ($type === 381) ? -12.0 : 12.0,
			]),
		];

	}

	/**
	 * La ligne de l'onglet Contrôle qui renvoie à l'onglet Factures d'achat : la TVA de 0703 et 0702 et le nombre de
	 * factures, un avoir entrant dans la somme et pas dans le compte, une facture à deux lignes comptée une fois ; la TVA
	 * perdue ; les signaux. Une somme nulle ou négative ne se dit pas, 0059, `payment` et `drafted` n'entrent dans aucun
	 * chiffre, et rien à dire ne rend rien.
	 */
	public function testCheckSummary(): void {

		$check = fn(array $rows, int $similar = 0, int $twice = 0, int $charged = 0) => [
			'rows' => $rows,
			'similar' => array_fill(0, $similar, []),
			'twice' => array_fill(0, $twice, []),
			'charged' => array_fill(0, $charged, []),
		];

		$this->assertEquals(
			['deducted' => ['count' => 1, 'vat' => 50.0], 'lost' => NULL, 'signals' => 0],
			DeclarationPurchaseLib::getCheckSummary($check([$this->getSummaryRow('0702', 1, 50.0), $this->getSummaryRow('payment', 2, 20.0)])),
			'une facture, la reportée au règlement n\'y entre pas'
		);

		$this->assertEquals(
			['deducted' => ['count' => 2, 'vat' => 65.0], 'lost' => NULL, 'signals' => 0],
			DeclarationPurchaseLib::getCheckSummary($check([
				$this->getSummaryRow('0703', 1, 40.0),
				$this->getSummaryRow('0702', 1, 10.0),
				$this->getSummaryRow('0702', 2, 20.0),
				$this->getSummaryRow('0702', 3, -5.0, 381),
				$this->getSummaryRow('0059', 4, 30.0),
				$this->getSummaryRow('drafted', 5, 30.0),
			])),
			'plusieurs factures : une facture à deux lignes compte une fois, l\'avoir entre dans la somme et pas dans le compte, 0059 et drafted n\'y entrent pas'
		);

		$this->assertEquals(
			['deducted' => NULL, 'lost' => NULL, 'signals' => 3],
			DeclarationPurchaseLib::getCheckSummary($check([$this->getSummaryRow('0702', 1, 10.0), $this->getSummaryRow('0702', 2, -10.0, 381)], similar: 1, twice: 1, charged: 1)),
			'une somme nulle ne se dit pas, les trois signaux se comptent'
		);

		$this->assertEquals(
			['deducted' => NULL, 'lost' => ['count' => 2, 'vat' => 35.0], 'signals' => 0],
			DeclarationPurchaseLib::getCheckSummary($check([$this->getSummaryRow('lost', 1, 15.0), $this->getSummaryRow('lost', 2, 20.0), $this->getSummaryRow('0702', 3, -8.0, 381)])),
			'la TVA perdue, et une somme négative de 0702 ne se dit pas'
		);

		$this->assertEquals([], DeclarationPurchaseLib::getCheckSummary($check([])), 'rien');
		$this->assertEquals([], DeclarationPurchaseLib::getCheckSummary($check([$this->getSummaryRow('payment', 1, 20.0), $this->getSummaryRow('0059', 2, 30.0), $this->getSummaryRow('drafted', 3, 10.0)])), 'rien à dire : reportée, rattrapée, comptée ailleurs');

	}

	/**
	 * L'onglet Factures d'achat et sa ligne de renvoi n'existent qu'en trésorerie assujettie : la page masque l'onglet là où
	 * isConcerned() est faux, et la ligne lit la facture de la période là où il est vrai.
	 */
	public function testDeductionTabOnlyCashWithVat(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = match($accountingMode) {
				\financialYear\FinancialYear::ACCOUNTING => [\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL],
				\financialYear\FinancialYear::CASH_RECEIPTS => [\financialYear\FinancialYear::CASH],
			};

			foreach($accountingTypes as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingMode($accountingMode);
				$this->setAccountingType($accountingType);
				$this->setHasVat($hasVat);

				$concerned = ($hasVat and $accountingType === \financialYear\FinancialYear::CASH);

				$this->assertEquals($concerned, DeclarationPurchaseLib::isConcerned($this->eStructure, $this->getFinancialYear(), date('Y-m-t', strtotime(\Clock::date()))), $label.' : l\'onglet');

				// La structure de référence porte ses propres factures : la ligne se lit sur celle du cas
				$eInvoicing = $this->createPurchase();
				$check = $this->getCheck();
				$check['rows'] = $this->getRows($check, $eInvoicing);

				$this->assertEquals(
					$concerned ? ['deducted' => ['count' => 1, 'vat' => 20.0], 'lost' => NULL, 'signals' => count($check['similar']) + count($check['twice']) + count($check['charged'])] : [],
					DeclarationPurchaseLib::getCheckSummary($check),
					$label.' : la ligne de renvoi'
				);

			}

		});

	}

	/**
	 * La liste des fournisseurs à la TVA sur les encaissements, sous le tableau de l'onglet : les tiers marqués, et pour
	 * chacun le retrait, qui poste à la route de la case de la fiche (`doQuick`, propriété hasSupplierVatOnPayment à 0,
	 * thirdParty\ThirdPartySupplierVatOnPayment, testListRemovalRoute()). La liste ne dépend pas du régime.
	 */
	public function testSupplierList(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setAdminOnline();

		$eThirdPartyMarked = $this->createSupplierOnPayment();

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Fournisseur non marqué du décor',
			'hasSupplierVatOnPayment' => FALSE,
		]);

		\thirdParty\ThirdPartyLib::create($eThirdParty, match: FALSE);

		$cThirdParty = \thirdParty\ThirdPartyLib::getWithSupplierVatOnPayment();

		$this->assertTrue($cThirdParty->offsetExists($eThirdPartyMarked['id']), 'le fournisseur marqué est listé');
		$this->assertFalse($cThirdParty->offsetExists($eThirdParty['id']), 'le fournisseur non marqué ne l\'est pas');
		$this->assertEquals([], $cThirdParty->find(fn(\thirdParty\ThirdParty $e) => $e['hasSupplierVatOnPayment'] === FALSE)->getIds(), 'aucun tiers non marqué');

		// Le retrait, dont la route lit le tiers, la propriété et la valeur
		$html = new DeclarationPurchaseUi()->getTab($this->eStructure, $this->getCheck(), $cThirdParty, ['from' => date('Y-m-01', strtotime(\Clock::date())), 'to' => date('Y-m-t', strtotime(\Clock::date()))], Declaration::CA3, FALSE);
		$link = fn(\thirdParty\ThirdParty $e) => substr_count($html, 'data-ajax="'.\util\FormUi::getQuickUrl($e).'" post-structure="'.$this->eStructure['id'].'" post-id="'.$e['id'].'" post-property="hasSupplierVatOnPayment" post-has-supplier-vat-on-payment="0"');

		$this->assertEquals(1, $link($eThirdPartyMarked), 'le retrait du fournisseur marqué');
		$this->assertEquals(0, $link($eThirdParty), 'aucun retrait pour le fournisseur non marqué');

	}

	/**
	 * L'onglet Factures d'achat n'est proposé que s'il a quelque chose à montrer (DeclarationPurchaseUi::hasTab()) : une
	 * facture que la période donne à contrôler, un signal, ou un fournisseur à la TVA sur les encaissements. Le cas ne
	 * joue que la règle : ce que la page en fait, l'onglet retiré de la barre et l'adresse qui retombe sur l'onglet
	 * général, se voit à l'écran.
	 */
	public function testTabOfferedOnlyWithContent(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setAdminOnline();

		// La structure de référence porte ses propres factures : la liste vide est celle du cas, sans ligne ni signal
		$eInvoicing = $this->createPurchase();
		$check = $this->getCheck();
		$rows = $this->getRows($check, $eInvoicing);
		$empty = ['rows' => [], 'similar' => [], 'twice' => [], 'charged' => []] + $check;

		$this->assertEquals(1, count($rows), 'la facture du cas est listée');
		$this->assertFalse(DeclarationPurchaseUi::hasTab($empty, new \Collection()), 'ni facture, ni signal, ni fournisseur : pas d\'onglet');
		$this->assertTrue(DeclarationPurchaseUi::hasTab(['rows' => $rows] + $empty, new \Collection()), 'une facture de la période');

		foreach(['similar', 'twice', 'charged'] as $signal) {
			$this->assertTrue(DeclarationPurchaseUi::hasTab([$signal => [[]]] + $empty, new \Collection()), 'un signal seul ('.$signal.')');
		}

		$this->createSupplierOnPayment();

		$this->assertTrue(DeclarationPurchaseUi::hasTab($empty, \thirdParty\ThirdPartyLib::getWithSupplierVatOnPayment()), 'un fournisseur à la TVA sur les encaissements, sans facture');

	}

	/** Déposée, la déclaration lit ses traces, sans roue ; une facture tracée n'est plus choisie. */
	public function testDeclaredReadsTraces(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$eInvoicing = $this->createPurchase();
		$this->assertFalse(DeclarationPurchaseLib::isTraced($eInvoicing), 'pas encore tracée');

		$eDeclaration = $this->createDeclaration(\Clock::datetime());
		$this->createTrace($eDeclaration, $eInvoicing);

		$check = $this->getCheck($eDeclaration);
		$rows = $this->getRows($check, $eInvoicing);

		$this->assertTrue($check['declared'], 'déposée');
		$this->assertEquals($eDeclaration['declaredAt'], $check['declaredAt'], 'date du dépôt');
		$this->assertEquals(1, count($rows), 'la trace est listée');
		$this->assertEquals(20.0, $rows[0]['vat'] ?? NULL, 'taxe de la trace');
		$this->assertFalse($rows[0]['editable'] ?? TRUE, 'plus de roue');
		$this->assertTrue(DeclarationPurchaseLib::isTraced($eInvoicing), 'tracée : la route refuse');

		// Rouverte, la déclaration garde sa trace : la facture reste listée, sans roue, le choix n'y changerait rien
		Declaration::model()->update($eDeclaration, ['status' => Declaration::DRAFT, 'declaredAt' => NULL]);

		$eDeclaration = DeclarationLib::getById($eDeclaration['id']);
		$rows = $this->getRows($this->getCheck($eDeclaration), $eInvoicing);

		$this->assertEquals(1, count($rows), 'rouverte : listée');
		$this->assertFalse($rows[0]['editable'] ?? TRUE, 'rouverte : sans roue');

	}

	/**
	 * Les lignes des trois factures de DeclarationPurchaseTest::testRightFromChoice(), émises le 10/01/2026 et lues en
	 * janvier 2026 : sans choix, un droit né le 15/12/2025 est reporté au règlement avec sa raison, et la roue lui reste ;
	 * laissé à la période, il est rattrapé en 0059 ; laissé à la période, un droit né le 15/12/2023 est perdu.
	 */
	public function testRightFromRows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$this->setClock('2026-01-20 10:00:00');

		$eInvoicingNone = $this->createPurchase(['date' => '2026-01-10', 'vatDueDate' => '2025-12-15', 'vatDeductionChoice' => NULL]);
		$eInvoicingPeriod = $this->createPurchase(['date' => '2026-01-10', 'vatDueDate' => '2025-12-15', 'vatDeductionChoice' => \invoicing\Invoicing::PERIOD]);
		$eInvoicingLost = $this->createPurchase(['date' => '2026-01-10', 'vatDueDate' => '2023-12-15', 'vatDeductionChoice' => \invoicing\Invoicing::PERIOD]);

		$check = DeclarationPurchaseLib::getForCheck($this->eStructure, $this->getFinancialYear(), new Declaration(), '2026-01-01', '2026-01-31');

		$rows = fn(\invoicing\Invoicing $e) => array_map(fn(array $row) => [$row['group'], $row['reason'], $row['vat'], $row['editable']], $this->getRows($check, $e));

		$this->assertEquals([['payment', DeclarationPurchaseLib::POSTPONED_RIGHT_FROM, 20.0, TRUE]], $rows($eInvoicingNone), 'sans choix : reportée au règlement, avec sa raison, et la roue');
		$this->assertEquals([['0059', NULL, 20.0, FALSE]], $rows($eInvoicingPeriod), 'laissée à la période : rattrapée en 0059');
		$this->assertEquals([['lost', NULL, 20.0, FALSE]], $rows($eInvoicingLost), 'laissée à la période, hors délai : perdue');

	}

	/**
	 * L'onglet d'une déclaration rouverte lit ce que lisent ses cases (DeclarationPurchaseLib::getOpenParts()) : une
	 * facture de 100 € HT livrée le 15/02/2026, comptée par l'enregistrement de février du 20/02, déposée le 10/03. Un
	 * règlement daté du 25/02, de 120 € ou de 60 €, est connu et importé le 12/03 ; février est rouvert le 14/03 et
	 * réenregistré. La ligne reste celle de la trace, 0702 de 20, sans roue, au livre des recettes comme en comptabilité
	 * complète. Témoin : sans règlement, la même ligne.
	 */
	public function testReopenedReadsTraces(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate('2026-02-15', \financialYear\FinancialYearLib::getOpenFinancialYears());

		if($this->assertDecorPresent($eFinancialYear->notEmpty() and $eFinancialYear['endDate'] >= '2026-03-31', 'un exercice ouvert de la structure de référence qui porte février et mars 2026') === FALSE) {
			return;
		}

		foreach([\financialYear\FinancialYear::CASH_RECEIPTS, \financialYear\FinancialYear::ACCOUNTING] as $accountingMode) {

			foreach(['règlement de 120 €' => 120.0, 'règlement de 60 €' => 60.0, 'témoin sans règlement' => 0.0] as $kind => $amount) {

				$case = $accountingMode.', '.$kind;

				try {

					$this->setAccountingMode($accountingMode);
					$this->setAccountingType(\financialYear\FinancialYear::CASH);
					$this->setHasVat(TRUE);

					$this->setClock('2026-02-16 10:00:00');
					$eInvoicing = $this->createPurchase(['date' => '2026-02-15', 'vatDueDate' => '2026-02-15']);

					$eDeclaration = $this->saveFebruary('2026-02-20');
					$this->setClock('2026-03-10 10:00:00');
					DeclarationLib::declare($eDeclaration);

					if($amount > 0.0) {

						$this->setClock('2026-03-12 10:00:00');
						$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, $amount, 'Virement fournisseur du décor', '2026-02-25');
						$this->createPaymentOnInvoicing($eInvoicing, $amount, $eCashflow, ['paidAt' => '2026-02-25']);

						\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoicing', '2026-02-01', new \cash\Register(), \invoicing\Invoicing::IN);

					}

					$this->setClock('2026-03-14 10:00:00');
					DeclarationLib::reopen($eDeclaration);
					$eDeclaration = $this->saveFebruary('2026-03-14');

					$check = DeclarationPurchaseLib::getForCheck($this->eStructure, \financialYear\FinancialYearLib::getFinancialYearForDate('2026-02-15', \financialYear\FinancialYearLib::getOpenFinancialYears()), $eDeclaration, '2026-02-01', '2026-02-28');

					$this->assertFalse($check['declared'], $case.' : rouverte');
					$this->assertEquals([['0702', 20.0, FALSE]], array_map(fn(array $row) => [$row['group'], $row['vat'], $row['editable']], $this->getRows($check, $eInvoicing)), $case.' : la ligne de la trace, sans roue');
					$this->assertEquals(20.0, (float)$eDeclaration['collectedData'][DeclarationPurchaseLib::COLLECTED_KEY][0]['vat'], $case.' : la photo, que lisent les cases, compte la même taxe');

				} finally {
					$this->tearDown();
					$this->setUp();
				}

			}

		}

	}

	/**
	 * L'onglet montre la facture qu'un autre brouillon compte, avec ce brouillon, dans les deux sens : une facture de
	 * 100 € HT livrée le 15/02/2026 et laissée à la période, comptée par février en ligne 20 et lue dans l'onglet de mars,
	 * puis comptée par mars en déduction omise et lue dans l'onglet de février. La ligne part quand ce brouillon est remis
	 * à zéro (DeclarationLib::delete()), et la facture redevient une ligne de l'autre période. Un avoir qu'un brouillon
	 * compte a sa ligne de même.
	 */
	public function testDraftedRows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$directions = [
			'février compte, mars lit' => [['2026-02-01', '2026-02-28', '2026-02-20'], ['2026-03-01', '2026-03-31'], FALSE, '0059', 'La TVA de cette facture est comptée par la déclaration du 01/02/2026 au 28/02/2026, qui n\'est pas marquée comme déposée. Si vous l\'avez déposée, indiquez-le sur cette déclaration par « J\'ai déclaré sur le site des impôts ». Pour déduire cette TVA ici, réinitialisez cette autre déclaration, puis enregistrez celle que vous consultez.'],
			'mars compte, février lit' => [['2026-03-01', '2026-03-31', '2026-03-05'], ['2026-02-01', '2026-02-28'], TRUE, '0702', 'La TVA de cette facture est déjà comptée par la déclaration du 01/03/2026 au 31/03/2026. Pour la déduire ici, réinitialisez cette autre déclaration, puis enregistrez celle que vous consultez.'],
		];

		foreach($directions as $direction => [$counting, [$from, $to], $caughtUp, $groupAfter, $sentence]) {

			try {

				$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
				$this->setAccountingType(\financialYear\FinancialYear::CASH);
				$this->setHasVat(TRUE);

				foreach(Declaration::model()->select('id')->whereFrom('>=', '2026-02-01')->whereTo('<=', '2026-03-31')->getCollection() as $eDeclarationExisting) {
					DeclarationLib::delete($eDeclarationExisting);
				}

				$this->setClock('2026-02-16 10:00:00');
				$eInvoicing = $this->createPurchase(['date' => '2026-02-15', 'vatDueDate' => '2026-02-15', 'vatDeductionChoice' => \invoicing\Invoicing::PERIOD]);

				$eDeclarationCounting = $this->saveMonth(...$counting);

				$this->setClock('2026-04-05 10:00:00');
				$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate('2026-02-15', \financialYear\FinancialYearLib::getOpenFinancialYears());

				$rows = fn() => array_map(fn(array $row) => [$row['group'], $row['reason'], ($row['eDeclarationDrafted'] ?? new Declaration())['id'] ?? NULL, $row['caughtUp'] ?? NULL, $row['vat'], $row['editable']], $this->getRows(DeclarationPurchaseLib::getForCheck($this->eStructure, $eFinancialYear, new Declaration(), $from, $to), $eInvoicing));

				$this->assertEquals([['drafted', DeclarationPurchaseLib::COUNTED_BY_DRAFT, $eDeclarationCounting['id'], $caughtUp, 20.0, FALSE]], $rows(), $direction.' : la ligne dit le brouillon qui la compte');

				$text = $this->getText(DeclarationPurchaseLib::getForCheck($this->eStructure, $eFinancialYear, new Declaration(), $from, $to), $from, $to);
				$this->assertTrue(str_contains($text, 'Comptées par une autre déclaration') and str_contains($text, $sentence), $direction.' : la phrase sous le fournisseur');

				DeclarationLib::delete($eDeclarationCounting);

				$this->assertEquals([[$groupAfter, NULL, NULL, NULL, 20.0, $groupAfter === '0702']], $rows(), $direction.' : le brouillon remis à zéro, la facture est une ligne de cette période');

			} finally {
				$this->tearDown();
				$this->setUp();
			}

		}

		// Mars enregistré le premier, puis déposé, a rattrapé la facture de février : février la montre, sans roue
		try {

			$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat(TRUE);

			foreach(Declaration::model()->select('id')->whereFrom('>=', '2026-02-01')->whereTo('<=', '2026-03-31')->getCollection() as $eDeclarationExisting) {
				DeclarationLib::delete($eDeclarationExisting);
			}

			$this->setClock('2026-02-16 10:00:00');
			$eInvoicing = $this->createPurchase(['date' => '2026-02-15', 'vatDueDate' => '2026-02-15', 'vatDeductionChoice' => \invoicing\Invoicing::PERIOD]);

			$eDeclarationMarch = $this->saveMonth('2026-03-01', '2026-03-31', '2026-03-05');
			$this->setClock('2026-04-10 10:00:00');
			DeclarationLib::declare($eDeclarationMarch);

			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate('2026-02-15', \financialYear\FinancialYearLib::getOpenFinancialYears());
			$check = DeclarationPurchaseLib::getForCheck($this->eStructure, $eFinancialYear, new Declaration(), '2026-02-01', '2026-02-28');

			$this->assertEquals([['drafted', DeclarationPurchaseLib::COUNTED_BY_DEPOSIT, $eDeclarationMarch['id'], 20.0, FALSE]], array_map(fn(array $row) => [$row['group'], $row['reason'], $row['eDeclarationDrafted']['id'], $row['vat'], $row['editable']], $this->getRows($check, $eInvoicing)), 'mars déposé : la ligne dit la déclaration qui l\'a déduite');

			$this->assertTrue(str_contains($this->getText($check, '2026-02-01', '2026-02-28'), 'La TVA de cette facture a déjà été déduite par la déclaration du 01/03/2026 au 31/03/2026.'), 'mars déposé : la phrase sous le fournisseur');

			// Mars, déposé, ne la montre pas sous une autre déclaration
			$this->assertEquals([], array_filter($this->getRows(DeclarationPurchaseLib::getForCheck($this->eStructure, $eFinancialYear, DeclarationLib::getById($eDeclarationMarch['id']), '2026-03-01', '2026-03-31'), $eInvoicing), fn(array $row) => $row['group'] === 'drafted'), 'mars ne la montre pas comme comptée ailleurs');

		} finally {
			$this->tearDown();
			$this->setUp();
		}

		// Un avoir de 50 € HT du 25/02 qui cite une facture de 100 € HT livrée le 15/01, que janvier déposé trace : février
		// enregistré compte l'avoir, et l'onglet de mars le montre avec février
		try {

			$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat(TRUE);

			foreach(Declaration::model()->select('id')->whereFrom('>=', '2026-01-01')->whereTo('<=', '2026-03-31')->getCollection() as $eDeclarationExisting) {
				DeclarationLib::delete($eDeclarationExisting);
			}

			$this->setClock('2026-02-16 10:00:00');
			$eInvoicing = $this->createPurchase(['date' => '2026-01-15', 'vatDueDate' => '2026-01-15']);

			$eDeclarationJanuary = $this->saveMonth('2026-01-01', '2026-01-31', '2026-02-17');
			$this->setClock('2026-02-18 10:00:00');
			DeclarationLib::declare($eDeclarationJanuary);

			$this->setClock('2026-02-25 10:00:00');
			$eInvoicingCreditNote = $this->createInvoicingIn(60.00, 20.0, [
				'type' => 381,
				'date' => '2026-02-25',
				'vatDueDate' => '2026-02-25',
				'paymentAmount' => 0.0,
				'raw' => ['preceding_invoice_references' => [['reference' => $eInvoicing['number']]]],
			]);

			$eDeclarationFebruary = $this->saveFebruary('2026-02-26');

			$this->setClock('2026-04-05 10:00:00');
			$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate('2026-03-01', \financialYear\FinancialYearLib::getOpenFinancialYears());

			$rows = fn() => array_map(fn(array $row) => [$row['group'], $row['reason'], ($row['eDeclarationDrafted'] ?? new Declaration())['id'] ?? NULL, $row['vat'], $row['editable']], $this->getRows(DeclarationPurchaseLib::getForCheck($this->eStructure, $eFinancialYear, new Declaration(), '2026-03-01', '2026-03-31'), $eInvoicingCreditNote));

			$this->assertEquals([['drafted', DeclarationPurchaseLib::COUNTED_BY_DRAFT, $eDeclarationFebruary['id'], -10.0, FALSE]], $rows(), 'avoir : la ligne dit le brouillon qui le compte');

			DeclarationLib::delete($eDeclarationFebruary);

			$this->assertEquals([['0702', NULL, NULL, -10.0, FALSE]], $rows(), 'avoir : février remis à zéro, l\'avoir est une ligne de mars');

		} finally {
			$this->tearDown();
			$this->setUp();
		}

	}

	/**
	 * L'onglet montre la part qu'écarte la limite d'un avoir : une facture de 200 € HT livrée le 15/01, tracée par janvier
	 * pour 40 €, et trois avoirs de 150 € HT (30 €) reçus le 25/02. Février retranche 30, puis 10 en écartant 20, puis
	 * rien en écartant 30 : les deux derniers portent la raison CREDIT_NOTE_LIMITED et la part écartée, le dernier sur
	 * une ligne à zéro.
	 */
	public function testCreditNoteLimitedRows(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		foreach(Declaration::model()->select('id')->whereFrom('>=', '2026-01-01')->whereTo('<=', '2026-03-31')->getCollection() as $eDeclarationExisting) {
			DeclarationLib::delete($eDeclarationExisting);
		}

		$this->setClock('2026-02-16 10:00:00');
		$eInvoicing = $this->createInvoicingIn(240.00, 20.0, ['date' => '2026-01-15', 'vatDueDate' => '2026-01-15', 'paymentAmount' => 0.0]);

		$eDeclarationJanuary = $this->saveMonth('2026-01-01', '2026-01-31', '2026-02-17');
		$this->setClock('2026-02-18 10:00:00');
		DeclarationLib::declare($eDeclarationJanuary);

		$this->setClock('2026-02-25 10:00:00');

		$cInvoicingCreditNote = [];

		foreach([1, 2, 3] as $position) {
			$cInvoicingCreditNote[] = $this->createInvoicingIn(180.00, 20.0, [
				'type' => 381,
				'date' => '2026-02-25',
				'vatDueDate' => '2026-02-25',
				'paymentAmount' => 0.0,
				'raw' => ['preceding_invoice_references' => [['reference' => $eInvoicing['number']]]],
			]);
		}

		$this->setClock('2026-02-26 10:00:00');
		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate('2026-02-01', \financialYear\FinancialYearLib::getOpenFinancialYears());
		$check = DeclarationPurchaseLib::getForCheck($this->eStructure, $eFinancialYear, new Declaration(), '2026-02-01', '2026-02-28');

		$rows = array_map(fn(\invoicing\Invoicing $eInvoicingCreditNote) => array_map(fn(array $row) => [$row['group'], $row['reason'], $row['vat'], $row['vatBeyondDeduction'] ?? NULL], $this->getRows($check, $eInvoicingCreditNote)), $cInvoicingCreditNote);

		$this->assertEquals([
			[['0702', NULL, -30.0, NULL]],
			[['0702', DeclarationPurchaseLib::CREDIT_NOTE_LIMITED, -10.0, -20.0]],
			[['0702', DeclarationPurchaseLib::CREDIT_NOTE_LIMITED, 0.0, -30.0]],
		], $rows, 'la part écartée sur la ligne de chaque avoir');

		// La facture a fait déduire 40 ; les autres avoirs en avaient retiré 30 avant le deuxième, 40 avant le troisième ; les
		// trois avoirs portent 90 de taxe, plus que les 40 de la facture
		$limits = array_map(fn(\invoicing\Invoicing $eInvoicingCreditNote) => array_map(fn(array $row) => (($row['creditNoteLimit'] ?? NULL) === NULL) ? NULL : [$row['creditNoteLimit']['eInvoicingCited']['id'], $row['creditNoteLimit']['deducted'], $row['creditNoteLimit']['withdrawn'], $row['creditNoteLimit']['beyond']], $this->getRows($check, $eInvoicingCreditNote)), $cInvoicingCreditNote);

		$this->assertEquals([
			[NULL],
			[[$eInvoicing['id'], 40.0, 30.0, TRUE]],
			[[$eInvoicing['id'], 40.0, 40.0, TRUE]],
		], $limits, 'ce que l\'onglet dit de la limite de chaque avoir');

		$text = $this->getText($check, '2026-02-01', '2026-02-28');

		foreach([
			'Cet avoir porte 30,00 € de TVA. La déclaration en retire 10,00 € de votre TVA déductible. La facture '.$eInvoicing['number'].' qu\'il rectifie vous a fait déduire 40,00 € avant son règlement, et ses autres avoirs en ont déjà retiré 30,00 €. Les 20,00 € restants seront retirés quand le fournisseur vous remboursera cet avoir.',
			'Le total de la TVA des avoirs reçus pour cette facture est supérieur au montant de TVA de la facture. Vérifiez que le même avoir n\'est pas enregistré deux fois et que la facture indiquée sur cet avoir est la bonne.',
		] as $expected) {
			$this->assertTrue(str_contains($text, $expected), 'l\'onglet porte : '.$expected);
		}

	}

	/**
	 * Une facture de 200 € HT (40 €) livrée le 15/01, réglée de moitié le 20/01 : janvier, déposé, en trace 20. Un avoir
	 * de 150 € HT (30 €) reçu le 25/02 ne retire que 20 : aucun autre avoir, et ses 30 ne dépassent pas les 40 de la
	 * facture.
	 */
	public function testCreditNoteLimitedWithoutOtherCreditNote(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		foreach(Declaration::model()->select('id')->whereFrom('>=', '2026-01-01')->whereTo('<=', '2026-03-31')->getCollection() as $eDeclarationExisting) {
			DeclarationLib::delete($eDeclarationExisting);
		}

		$this->setClock('2026-01-16 10:00:00');
		$eInvoicing = $this->createInvoicingIn(240.00, 20.0, ['date' => '2026-01-15', 'vatDueDate' => '2026-01-15', 'paymentAmount' => 0.0]);

		$this->setClock('2026-01-20 10:00:00');
		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::DEBIT, 120.00, 'Virement fournisseur du décor', '2026-01-20');
		$this->createPaymentOnInvoicing($eInvoicing, 120.00, $eCashflow, ['paidAt' => '2026-01-20']);

		$eDeclarationJanuary = $this->saveMonth('2026-01-01', '2026-01-31', '2026-02-17');
		$this->setClock('2026-02-18 10:00:00');
		DeclarationLib::declare($eDeclarationJanuary);

		if($this->assertEquals(20.0, (float)DeclarationPurchase::model()->select('vat')->whereInvoicing($eInvoicing)->getValue('vat'), 'janvier trace la moitié due') === FALSE) {
			return;
		}

		$this->setClock('2026-02-25 10:00:00');
		$eInvoicingCreditNote = $this->createInvoicingIn(180.00, 20.0, [
			'type' => 381,
			'date' => '2026-02-25',
			'vatDueDate' => '2026-02-25',
			'paymentAmount' => 0.0,
			'raw' => ['preceding_invoice_references' => [['reference' => $eInvoicing['number']]]],
		]);

		$this->setClock('2026-02-26 10:00:00');
		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate('2026-02-01', \financialYear\FinancialYearLib::getOpenFinancialYears());
		$check = DeclarationPurchaseLib::getForCheck($this->eStructure, $eFinancialYear, new Declaration(), '2026-02-01', '2026-02-28');

		$this->assertEquals([[-20.0, -10.0, [$eInvoicing['id'], 20.0, 0.0, FALSE]]], array_map(fn(array $row) => [$row['vat'], $row['vatBeyondDeduction'], [$row['creditNoteLimit']['eInvoicingCited']['id'], $row['creditNoteLimit']['deducted'], $row['creditNoteLimit']['withdrawn'], $row['creditNoteLimit']['beyond']]], $this->getRows($check, $eInvoicingCreditNote)), 'l\'avoir retire ce que la facture a fait déduire');

		$text = $this->getText($check, '2026-02-01', '2026-02-28');

		$this->assertTrue(str_contains($text, 'Cet avoir porte 30,00 € de TVA. La déclaration en retire 20,00 € de votre TVA déductible. La facture '.$eInvoicing['number'].' qu\'il rectifie ne vous a fait déduire que 20,00 € avant son règlement. Les 10,00 € restants seront retirés quand le fournisseur vous remboursera cet avoir.'), 'la phrase sans autre avoir');
		$this->assertFalse(str_contains($text, 'Le total de la TVA des avoirs reçus'), 'les avoirs ne dépassent pas la facture');

	}

	/** Le texte de la section, sans balise, les espaces insécables rendus en espaces. */
	private function getText(array $check, string $from, string $to): string {

		$html = new DeclarationPurchaseUi()->getCheck($this->eStructure, $check, ['from' => $from, 'to' => $to], Declaration::CA3, FALSE);

		return str_replace(["\u{00A0}", "\u{202F}"], ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));

	}

	/** Février enregistré comme saveCerfa() l'enregistre, au jour dit, sous le régime de TVA mensuel du réel normal. */
	private function saveFebruary(string $savedAt): Declaration {
		return $this->saveMonth('2026-02-01', '2026-02-28', $savedAt);
	}

	/** Le mois de `$from` à `$to` enregistré comme saveFebruary(). */
	private function saveMonth(string $from, string $to, string $savedAt): Declaration {

		$this->setClock($savedAt.' 10:00:00');
		$this->setAdminOnline();

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($from, \financialYear\FinancialYearLib::getAll());

		// Écrit sans FinancialYearLib::update(), comme DeclarationPurchaseEntryTest : l'enregistrement tire son formulaire du
		// régime de TVA de l'exercice, que le décor ne pose pas
		\financialYear\FinancialYear::model()
			->whereId($eFinancialYear)
			->update(['vatSystem' => \financialYear\FinancialYear::REEL_NORMAL, 'vatFrequency' => \financialYear\FinancialYear::MONTHLY]);

		\financialYear\FinancialYearLib::deleteCache(\structure\Structure::getConnected());

		$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($from, \financialYear\FinancialYearLib::getAll());

		DeclarationLib::saveCerfa($this->eStructure, $eFinancialYear, $from, $to, [], date('Y-m-19', strtotime($to.' + 1 DAY')));

		return Declaration::model()
			->select(Declaration::getSelection())
			->whereFrom($from)
			->whereTo($to)
			->get();

	}

	/**
	 * Le délai de la déduction omise prend fin le 31 décembre de la deuxième année qui suit l'omission (CGI, annexe II,
	 * art. 208) : à un dépôt de 2026, une facture de 2023 est perdue depuis le 31 décembre 2025, celle de 2024 se rattrape
	 * encore. La date affichée est donc le 31 décembre de l'année du dépôt moins un.
	 */
	public function testLostDeadline(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->setAccountingMode(\financialYear\FinancialYear::ACCOUNTING);
		$this->setAccountingType(\financialYear\FinancialYear::CASH);
		$this->setHasVat(TRUE);

		$depositYear = (int)mb_substr(\Clock::date(), 0, 4);
		$lostYear = $depositYear - 3;

		$this->assertEquals(($lostYear + 2).'-12-31', $this->getCheck()['lostDeadline'], 'fin du délai de la facture perdue la plus récente');

	}

	/**
	 * Une déclaration rouverte qui compte des traces garde la fréquence de l'exercice : une autre est refusée par l'étape
	 * `reopened`, la même passe. Sans trace, la réouverture ne ferme rien.
	 */
	public function testReopenedKeepsTheFrequency(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$eDeclaration = $this->createDeclaration(NULL);
			$eFinancialYear = $this->getFinancialYear();

			$this->assertTrue(DeclarationPurchaseLib::getReopenedBetween($eFinancialYear['startDate'], $eFinancialYear['endDate'])->empty(), $label.' : sans trace, rien ne ferme');

			$this->createTrace($eDeclaration, $this->createPurchase());

			$eDeclarationReopened = DeclarationPurchaseLib::getReopenedBetween($eFinancialYear['startDate'], $eFinancialYear['endDate']);
			$this->assertTrue($eDeclarationReopened->is($eDeclaration), $label.' : la rouverte est trouvée');

			\financialYear\FinancialYear::model()->update($eFinancialYear, ['vatFrequency' => \financialYear\FinancialYear::MONTHLY]);
			$eFinancialYear['vatFrequency'] = \financialYear\FinancialYear::MONTHLY;

			\financialYear\FinancialYearLib::prepareForVatSettings($this->eStructure, $eFinancialYear);

			$this->assertTrue($eFinancialYear['eDeclarationVatReopened']->is($eDeclaration), $label.' : posée sur l\'exercice');
			$this->assertEquals(\financialYear\FinancialYear::MONTHLY, $eFinancialYear['vatFrequencyLocked'], $label.' : fréquence gardée');

			foreach([
				[\financialYear\FinancialYear::QUARTERLY, TRUE],
				[\financialYear\FinancialYear::MONTHLY, FALSE],
			] as [$vatFrequency, $refused]) {

				$fw = new \FailWatch();

				// L'étape seule, sur l'exercice que prepareForVatSettings() aurait préparé : le reste du formulaire est
				// éprouvé par financialYear/VatSettingsFreeze
				$eFinancialYear['vatFrequenciesUncut'] = \financialYear\FinancialYear::model()->getPropertyEnum('vatFrequency');
				$eFinancialYear->build(['vatFrequency'], ['vatFrequency' => $vatFrequency]);

				$this->assertEquals($refused, $fw->has('FinancialYear::vatFrequency.reopened'), $label.' : '.$vatFrequency);

			}

			DeclarationPurchase::model()->whereDeclaration($eDeclaration)->delete();

		});

	}

}
?>

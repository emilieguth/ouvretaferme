<?php
namespace financialYear;

/**
 * Les créances et les dettes que la clôture propose à un exercice de comptabilité complète tenu en
 * trésorerie (lot créances et dettes) : ClosingAccrualLib::getCandidates() sur le décor FEC, les
 * comptes de l'écriture, puis le point `accrual` du registre de clôture.
 *
 * L'exercice du décor est celui du jour et la structure de référence porte ses propres pièces : chaque
 * cas lit les candidates qu'il a posées, par leur source et leur identifiant, et jamais leur nombre.
 * Les règlements d'après la clôture sont datés dans l'exercice suivant, qui n'a pas à exister : la
 * lecture ne regarde que les dates.
 *
 * Lancement : dev/test package=financialYear file=ClosingAccrualCash
 */
class ClosingAccrualCashTest extends \preaccounting\FecFixtureTest {

	// NULL dans la copie publique du dépôt, qui vide la liste (`#[\ClosedSource]`)
	const STRUCTURE_OUTSIDE = FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED[0] ?? NULL;

	/**
	 * Les quatre régimes sur une vente et une facture reçue de l'exercice, ni l'une ni l'autre réglée :
	 * proposées en comptabilité complète tenue en trésorerie, absentes au livre des recettes, qui n'a
	 * pas le point, et absentes à l'engagement, où la pièce est déjà entrée par l'import.
	 */
	public function testAcrossRegimes(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');

			$this->setRegime($accountingMode);
			$this->setHasVat($hasVat);
			$this->setVatChargeability(\structure\Configuration::DEBIT);

			// Une structure qui n'est pas assujettie vend sans TVA : la vente le porte, et l'import la lit telle quelle
			$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10), 'hasVat' => $hasVat], withPayment: FALSE);
			$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => $this->dayAfterEnd(-5)]);

			if($accountingMode === FinancialYear::CASH_RECEIPTS) {
				$this->assertEquals([], $this->getCandidates(), $label.' : le livre des recettes n\'a pas le point');
				return;
			}

			$this->assertEquals([NULL, NULL], [$this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']), $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id'])], $label.' : à l\'engagement, rien n\'est proposé de ce qui est dû');

			$this->setAccountingType(FinancialYear::CASH);

			$vat = $hasVat ? 20.00 : 0.0;

			$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']);

			$this->assertEquals([ClosingAccrualLib::FAMILY_CUSTOMER, $eSale['id'], $this->dayAfterEnd(-10)], [$candidate['family'], $candidate['eSale']['id'], $candidate['documentDate']], $label.' : la vente en créance, datée de sa livraison');
			$this->assertEquals([120.00 - $vat, $vat, 120.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $label.' : le produit vaut le HT pour qui collecte la TVA, le TTC sinon');
			$this->assertEquals([\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => ['amountExcludingVat' => 120.00 - $vat, 'vat' => $vat]], $candidate['accounts'], $label.' : sur le compte de l\'article');
			$this->assertEquals([\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), [\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS)]], [$candidate['counterpartLabel'], $candidate['vatLabels']], $label.' : au client collectif, la TVA à établir');
			$this->assertEquals(FALSE, $candidate['isChecked'], $label.' : sans règlement, la vente arrive décochée');

			$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

			$this->assertEquals([ClosingAccrualLib::FAMILY_SUPPLIER, $eInvoicing['number'], $this->dayAfterEnd(-5)], [$candidate['family'], $candidate['document'], $candidate['documentDate']], $label.' : la facture reçue en dette');
			$this->assertEquals([120.00 - $vat, $vat, 120.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $label.' : la charge vaut le HT pour qui déduit la TVA, le TTC sinon');
			$this->assertEquals([\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS), [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS)]], [$candidate['counterpartLabel'], $candidate['vatLabels']], $label.' : au fournisseur collectif, la TVA d\'un bien déductible dès la facture');
			$this->assertEquals(FALSE, $candidate['isChecked'], $label.' : une dette arrive décochée');

			$check = $this->getAccrualCheck();

			$this->assertEquals(ClosingLib::STATUS_WATCH, $check['status'], $label.' : le point est à surveiller tant que rien n\'est écrit');

			// Les pièces de ce tour sortent du décor des tours suivants, sans `build()` : le retrait n'est pas
			// le geste éprouvé.
			\selling\Sale::model()->update($eSale, ['accountingIgnoredAt' => \Clock::datetime()]);
			\invoicing\Invoicing::model()->update($eInvoicing, ['date' => $this->dayBeforeStart(1)]);

		});

	}

	/**
	 * Une vente réglée en partie avant la clôture et pour le reste après : seule la part encore due au
	 * dernier jour est proposée, HT et TVA au prorata. Elle n'arrive cochée que si ce règlement est
	 * rapproché d'une opération bancaire datée après la clôture, seule preuve que la vente était due.
	 * Réglée en entier avant, elle n'est plus proposée.
	 */
	public function testPartialPayment(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);

		$this->createPayment($eSale, 30.00);
		$ePaymentAfter = $this->createPayment($eSale, 90.00);

		// Un règlement se date au jour par le décor ; le reporter après la clôture, c'est le cas que la
		// lecture doit trancher. `build()` n'aurait rien à vérifier sur une date déjà acceptée
		\payment\Payment::model()->update($ePaymentAfter, ['paidAt' => $this->dayAfterEnd(5)]);

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']);

		$this->assertEquals([75.00, 15.00, 90.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'les trois quarts restent dus');
		$this->assertEquals(['amountExcludingVat' => 75.00, 'vat' => 15.00], $candidate['accounts'][\account\AccountLabelLib::pad(self::ACCOUNT_SALE)], 'jusque sur le compte');
		$this->assertEquals(FALSE, $candidate['isChecked'], 'un règlement saisi après la clôture, sans opération bancaire, ne prouve rien : décochée');

		$eCashflowAfter = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 90.00, 'Règlement du décor', $this->dayAfterEnd(5));
		// Sans `build()` : le rapprochement d'un règlement à son mouvement ne passe par aucun formulaire de
		// règlement, et le décor ne veut que le lien qui fait de la pièce une créance sûre.
		\payment\Payment::model()->update($ePaymentAfter, ['cashflow' => $eCashflowAfter]);

		$this->assertEquals(TRUE, $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id'])['isChecked'], 'encaissé en banque après la clôture, la créance est sûre : cochée');

		// Un règlement rapproché d'un mouvement bancaire se date par le mouvement, non par sa date de paiement
		$eCashflow = $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 90.00, 'Règlement du décor', $this->dayAfterEnd(-1));
		// Sans `build()`, comme au-dessus : seul compte le lien au mouvement, daté cette fois avant le dernier jour.
		\payment\Payment::model()->update($ePaymentAfter, ['cashflow' => $eCashflow]);

		$this->assertEquals(NULL, $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']), 'encaissé en banque avant la clôture, rien ne reste dû');

	}

	/** Un avoir reçu vaut en négatif, sur chaque montant et sur le compte. */
	public function testCreditNote(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicingIn(60.00, 20.0, [
			'type' => 381,
			'date' => $this->dayAfterEnd(-5),
		]);

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals([-50.00, -10.00, -60.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'l\'avoir en négatif');
		$this->assertEquals(['amountExcludingVat' => -50.00, 'vat' => -10.00], $candidate['accounts'][\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE)], 'jusque sur le compte');

	}

	/**
	 * Une vente facturée : la facture est la pièce, la vente n'est plus proposée. Une facture datée
	 * après la clôture n'est pas de l'exercice, et la vente qu'elle porte non plus : elle entrera là
	 * où sa facture est datée.
	 */
	public function testInvoice(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		// Sans `build()` : une facture se date au jour de sa création, et le décor la veut avant le dernier jour,
		// ce qu'aucun formulaire ne laisse changer.
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(-8)]);

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICE, $eInvoice['id']);

		$this->assertEquals([ClosingAccrualLib::FAMILY_CUSTOMER, $eInvoice['id'], $eInvoice['number']], [$candidate['family'], $candidate['eInvoice']['id'], $candidate['document']], 'la facture en créance, par son numéro');
		$this->assertEquals([100.00, 10.00, 110.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'les montants de la facture');
		$this->assertEquals(NULL, $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']), 'la vente facturée n\'est plus sa propre pièce');

		// Seule de son groupe, la facture n'a pas de livraison à dater : l'écriture se nomme par son numéro
		$lines = ClosingAccrualLib::getEntryLines([$candidate], $this->getAccounts(), $this->getFinancialYear());

		$this->assertEquals(['Créance '.$eInvoice['number']], array_values(array_unique(array_column($lines, 'description'))), 'la facture seule nomme son écriture, en créance au compte du client');

		// Sans `build()`, pour la même raison qu'au-dessus : la date éprouvée est ici après le dernier jour.
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(7)]);

		$this->assertEquals([NULL, NULL], [$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICE, $eInvoice['id']), $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id'])], 'facturée après la clôture, ni la facture ni la vente ne sont de l\'exercice');

	}

	/**
	 * Le point se rend dans la page de clôture avec des pièces qui n'ont ni livraison ni période : une
	 * facture et une facture reçue. Chacune mène à son écran, la facture à la sienne et non à sa vente.
	 * Une facture reçue qui porte une période la garde, sans en tirer de part.
	 */
	public function testRenderedWithoutDelivery(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[110.00, 10.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eInvoice = $this->createInvoice($eSale);

		// Sans `build()` : une facture se date au jour de sa création, et le décor la veut avant le dernier jour.
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(-8)]);

		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => $this->dayAfterEnd(-5)]);

		$check = $this->getAccrualCheck();
		$sources = array_map(fn(array $candidate) => $candidate['source'].' '.$candidate['id'], $check['candidates']);

		$this->assertEquals([TRUE, TRUE], [in_array(ClosingAccrualLib::SOURCE_INVOICE.' '.$eInvoice['id'], $sources), in_array(ClosingAccrualLib::SOURCE_INVOICING.' '.$eInvoicing['id'], $sources)], 'la facture et la facture reçue sont au point');

		$html = new ClosingAccrualUi()->closeCheckDetail($this->getStructureAccounting(), $this->getFinancialYear(), $check);

		$this->assertEquals([TRUE, TRUE], [str_contains($html, '"'.\selling\InvoiceUi::url($eInvoice).'"'), str_contains($html, '"'.\invoicing\InvoicingUi::url($eInvoicing).'"')], 'chaque pièce mène à son écran');

		// Une période qui déborde sur l'exercice suivant se montre, mais tout ce qui reste dû au dernier jour est de l'exercice
		$eInvoicingPeriod = $this->createInvoicingIn(120.00, 20.0, ['date' => $this->dayAfterEnd(-5), 'periodStartDate' => $this->dayAfterEnd(-30), 'periodEndDate' => $this->dayAfterEnd(30)]);

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicingPeriod['id']);

		$this->assertEquals([$this->dayAfterEnd(-30), $this->dayAfterEnd(30), NULL, 120.00], [$candidate['periodStartDate'], $candidate['periodEndDate'], $candidate['daysTotal'], $candidate['amountIncludingVat']], 'la période de la facture reçue, sans part');

	}

	/**
	 * Une vente avec acompte : la facture d'acompte n'est pas une créance, et ce qu'elle a reçu compte
	 * sur la facture finale, qui ne reste due que du solde.
	 */
	public function testDeposit(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eInvoiceDeposit = $this->setInvoiceGenerated($this->createInvoiceDeposit($eSale, $this->createPayment($eSale, 30.00)));
		$eInvoice = $this->createInvoice($eSale);

		// Sans `build()` : l'acompte et la finale se datent au jour de leur création, et le décor les veut
		// avant le dernier jour, ce qu'aucun formulaire ne laisse changer.
		\selling\Invoice::model()->update($eInvoiceDeposit, ['date' => $this->dayAfterEnd(-20)]);
		\selling\Invoice::model()->update($eInvoice, ['date' => $this->dayAfterEnd(-8)]);

		$this->assertEquals(NULL, $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICE, $eInvoiceDeposit['id']), 'la facture d\'acompte n\'est pas proposée');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICE, $eInvoice['id']);

		$this->assertEquals([75.00, 15.00, 90.00], [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], 'la finale reste due de ce que l\'acompte n\'a pas reçu');

	}

	/**
	 * Les pièces que la trésorerie ne constate pas : une vente aux professionnels attend sa facture,
	 * une vente que le client ne paiera pas n'est pas une créance, une vente à zéro ne doit rien.
	 */
	public function testExcluded(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSalePro = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10), 'type' => \selling\Customer::PRO], withPayment: FALSE);
		$eSaleNever = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eSaleBefore = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayBeforeStart(1)], withPayment: FALSE);

		// Un état que le module de vente pose par son propre geste ; il suffit ici qu'il soit lu
		\selling\Sale::model()->update($eSaleNever, ['paymentStatus' => \selling\Sale::NEVER_PAID]);

		$this->assertEquals([NULL, NULL, NULL], [
			$this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSalePro['id']),
			$this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSaleNever['id']),
			$this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSaleBefore['id']),
		], 'ni la vente aux professionnels, ni celle qui ne sera pas payée, ni celle d\'un autre exercice');

	}

	/**
	 * Le compte propre du tiers remplace le collectif, et la TVA d'attente remplace la TVA à établir quand
	 * l'import l'y aurait mise : exigibilité sur les encaissements pour une vente, facture reçue dont la
	 * TVA attend le paiement.
	 */
	public function testThirdPartyAccountAndPendingVat(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$this->setVatChargeability(\structure\Configuration::CASH);

		$eCustomer = $this->createCustomerWithThirdParty();

		// Le compte propre se pose par le geste du plan de comptes, que le cas n'éprouve pas
		\thirdParty\ThirdParty::model()->update($eCustomer['thirdParty'], ['customerAccountNumber' => '411DECOR']);

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10), 'customer' => $eCustomer], withPayment: FALSE);
		$eInvoicing = $this->createInvoicingIn(120.00, 20.0, ['date' => $this->dayAfterEnd(-5)] + self::VAT_DUE_ON_PAYMENT);

		// Le compte propre se pose par le geste du plan de comptes, que le cas n'éprouve pas
		\thirdParty\ThirdParty::model()->update($this->getThirdParty(), ['supplierAccountNumber' => '401DECOR']);

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']);

		$this->assertEquals(['411DECOR', [\account\AccountLabelLib::pad(self::ACCOUNT_SALE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_PENDING_CLASS)]], [$candidate['counterpartLabel'], $candidate['vatLabels']], 'la vente au compte du client, sa TVA en attente d\'encaissement');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);

		$this->assertEquals(['401DECOR', [\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE) => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_PENDING_CLASS)]], [$candidate['counterpartLabel'], $candidate['vatLabels']], 'la facture au compte du fournisseur, sa TVA en attente de paiement');

	}

	/**
	 * L'écriture d'une créance et d'une dette : chacune sur ses comptes, équilibrée, la TVA sur son
	 * compte. Puis le point de clôture écrit passe à « fait ».
	 */
	public function testEntryLines(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$eInvoicing = $this->createInvoicingIn(60.00, 20.0, ['date' => $this->dayAfterEnd(-5)]);

		$candidates = [
			$this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']),
			$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']),
		];

		$lines = ClosingAccrualLib::getEntryLines($candidates, $this->getAccounts(), $this->getFinancialYear());

		$this->assertEquals([
			\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS).' D 120',
			\account\AccountLabelLib::pad(self::ACCOUNT_SALE).' C 100',
			\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_COLLECT_CLASS).' C 20',
			\account\AccountLabelLib::pad(self::ACCOUNT_PURCHASE).' D 50',
			\account\AccountLabelLib::pad(\account\AccountSetting::VAT_CHARGES_TO_PAY_CLASS).' D 10',
			\account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_SUPPLIER_DEBT_CLASS).' C 60',
		], $this->summarizeLines($lines), 'le client au débit contre le produit et la TVA à établir, la charge et la TVA à payer contre le fournisseur');

	}

	/**
	 * La constatation ne change pas la déclaration de TVA du mois de la clôture, que la TVA soit
	 * exigible aux débits (44587 / 44586) ou aux encaissements (44588 pour la vente) : ses lignes ne
	 * portent aucune règle de TVA et ses comptes d'attente ne sont lus ni comme taxe ni comme bascule.
	 * La TVA entre avec le règlement, comme sans constatation. L'extourne du mois suivant est
	 * éprouvée par OpeningReversalSwitch.
	 */
	public function testVatDeclarationUnchanged(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		foreach([\structure\Configuration::DEBIT, \structure\Configuration::CASH] as $chargeability) {

			$this->setVatChargeability($chargeability);

			$eSale = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
			$eInvoicing = $this->createInvoicingIn(60.00, 20.0, ['date' => $this->dayAfterEnd(-5)]);

			$candidates = [
				$this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']),
				$this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']),
			];

			$before = $this->measureVat();

			$eFinancialYear = $this->getFinancialYear();

			ReconciliationLib::writeEntry(
				$eFinancialYear,
				ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
				ClosingAccrualLib::getEntryLines($candidates, $this->getAccounts(), $eFinancialYear),
				FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_ACCRUAL, $eFinancialYear)
			);

			$this->assertEquals($before, $this->measureVat(), $chargeability.' : contrôle, CA3 et CA12 du mois de la clôture identiques avec et sans constatation');

			// Les pièces de ce tour sortent du décor des tours suivants, sans `build()` : le retrait n'est pas
			// le geste éprouvé.
			\selling\Sale::model()->update($eSale, ['accountingIgnoredAt' => \Clock::datetime()]);
			\invoicing\Invoicing::model()->update($eInvoicing, ['date' => $this->dayBeforeStart(1)]);

		}

	}

	/**
	 * Un exercice de type engagement dont la structure n'a pas passé la porte garde le point tel
	 * qu'avant le lot : aucune pièce proposée, ni à l'engagement ni en trésorerie, la saisie à la
	 * main seule, et un point informatif. La structure connectée est remplacée par une structure hors
	 * liste, comme dans OpeningReversalSwitch : la porte ne lit que l'identifiant.
	 */
	public function testAccrualGateClosed(): void {

		// La copie publique du dépôt reçoit la liste vide (`#[\ClosedSource]`) : sans structure exclue, la porte n'a pas de côté fermé
		if(
			self::STRUCTURE_OUTSIDE === NULL or
			$this->requireCashAccounting() === FALSE
		) {
			return;
		}

		$this->setAccountingType(FinancialYear::ACCRUAL);

		$this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$this->createInvoicingIn(60.00, 20.0, ['date' => $this->dayAfterEnd(-5)]);

		$eStructureConnected = \structure\Structure::getConnected();

		// Les fonctionnalités se chargent par identifiant, et le témoin n'est pas une structure du décor : il porte celles du décor.
		$eStructureOutside = clone $eStructureConnected;
		$eStructureOutside['id'] = self::STRUCTURE_OUTSIDE;
		$eStructureOutside->conf(\structure\Feature::class)->merge(array_diff_key($eStructureConnected->conf(\structure\Feature::class)->getArrayCopy(), ['id' => TRUE, 'structure' => TRUE]));

		// Le point lit la configuration comptable du décor, qui ne se lit que depuis sa base : elle entre
		// dans le mémo avant que le témoin prenne la connexion.
		$eStructureConnected->conf(\account\Configuration::class);

		\structure\Structure::setConnected($eStructureOutside);

		try {

			$this->assertFalse($eStructureOutside->acceptAccrual(), 'la structure témoin est hors de la porte');
			$this->assertEquals([], $this->getCandidates(), 'aucune pièce proposée');

			$check = $this->getAccrualCheck();

			$this->assertEquals([ClosingLib::STATUS_INFO, [], []], [$check['status'], $check['candidates'], $check['manualCandidates']], 'le point reste informatif, sans candidate');

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

	}

	/**
	 * L'écran range chaque pièce par ce qui la prouve due : une dette, une vente encaissée en banque
	 * après la clôture, réglée après sans opération bancaire, ou sans règlement. Le règlement qui
	 * décide est le plus récent des rapprochés, à défaut le plus récent, et les autres se comptent.
	 * Une facture reçue s'écrit en dette, une vente en créance, à leur compte de tiers.
	 */
	public function testGroups(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$eSaleNone = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);

		$eSaleBank = $this->createSaleWithItems([[240.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$ePaymentBank = $this->createPayment($eSaleBank, 240.00);

		// Un règlement se date au jour par le décor ; le rapprocher d'un mouvement d'après la clôture
		// est le cas que l'écran doit ranger. `build()` n'aurait rien à vérifier sur une date déjà acceptée
		\payment\Payment::model()->update($ePaymentBank, ['paidAt' => $this->dayAfterEnd(4), 'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 240.00, 'Règlement du décor', $this->dayAfterEnd(5))]);

		$eSaleLate = $this->createSaleWithItems([[60.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$ePaymentLateFirst = $this->createPayment($eSaleLate, 20.00);
		$ePaymentLateLast = $this->createPayment($eSaleLate, 40.00);

		// Sans `build()` : un règlement se date au jour de sa création, le décor les veut tous deux après
		// le dernier jour, et aucun formulaire de règlement ne laisse changer cette date.
		\payment\Payment::model()->update($ePaymentLateFirst, ['paidAt' => $this->dayAfterEnd(3)]);
		\payment\Payment::model()->update($ePaymentLateLast, ['paidAt' => $this->dayAfterEnd(9)]);

		$eInvoicing = $this->createInvoicingIn(60.00, 20.0, ['date' => $this->dayAfterEnd(-5)]);

		$check = $this->getScreenCheck();

		$this->assertEquals(ClosingAccrualLib::GROUPS, array_keys($check['groups']), 'les huit groupes, dans l\'ordre de l\'écran');

		$this->assertEquals([
			ClosingAccrualLib::GROUP_CUSTOMER_NONE,
			ClosingAccrualLib::GROUP_CUSTOMER_BANK,
			ClosingAccrualLib::GROUP_CUSTOMER_LATE,
			ClosingAccrualLib::GROUP_SUPPLIER,
		], [
			$this->getGroupOf($check, ClosingAccrualLib::SOURCE_SALE, $eSaleNone['id']),
			$this->getGroupOf($check, ClosingAccrualLib::SOURCE_SALE, $eSaleBank['id']),
			$this->getGroupOf($check, ClosingAccrualLib::SOURCE_SALE, $eSaleLate['id']),
			$this->getGroupOf($check, ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']),
		], 'chaque pièce dans le groupe de ce qui la prouve due');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSaleBank['id']);

		$this->assertEquals([$ePaymentBank['id'], $this->dayAfterEnd(5), 0], [$candidate['ePaymentDeciding']['id'], $candidate['paymentDate'], $candidate['paymentsOther']], 'en banque, le règlement se date par son mouvement');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSaleLate['id']);

		$this->assertEquals([$ePaymentLateLast['id'], $this->dayAfterEnd(9), 1], [$candidate['ePaymentDeciding']['id'], $candidate['paymentDate'], $candidate['paymentsOther']], 'sans banque, le plus récent décide et l\'autre se compte');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSaleNone['id']);

		$this->assertEquals([TRUE, NULL, 0], [$candidate['ePaymentDeciding']->empty(), $candidate['paymentDate'], $candidate['paymentsOther']], 'sans règlement, rien ne décide');

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_INVOICING, $eInvoicing['id']);
		$lines = ClosingAccrualLib::getEntryLines([$candidate], $this->getAccounts(), $this->getFinancialYear());

		$this->assertEquals(['Dette '.$eInvoicing['number']], array_values(array_unique(array_column($lines, 'description'))), 'la facture reçue s\'écrit en dette, à son compte de fournisseur');

		// Un groupe s'ouvre sous cinq pièces, comme une pile de cahier
		$group = $check['groups'][ClosingAccrualLib::GROUP_CUSTOMER_LATE];

		$this->assertEquals(\cash\RegisterLib::isSummaryStackOpen($group['count']), $group['isOpen'], 'l\'ouverture suit le seuil du cahier');

		$html = new ClosingAccrualUi()->closeCheckDetail($this->getStructureAccounting(), $this->getFinancialYear(), $check);
		$blockId = new ClosingAccrualUi()->getBlockId();

		$this->assertEquals([TRUE, TRUE, TRUE], [
			str_contains($html, 'id="'.$blockId.'-group-'.ClosingAccrualLib::GROUP_CUSTOMER_NONE.'"'),
			str_contains($html, 'id="'.$blockId.'-group-'.ClosingAccrualLib::GROUP_SUPPLIER.'-lines"'),
			str_contains($html, 'tbody-group-fold'),
		], 'l\'écran rend chaque groupe sous une tête repliable');

	}

	/**
	 * La pesée chiffre ce que le geste fait du résultat de l'exercice : une vente cochée l'augmente de
	 * son HT, une vente décochée reste hors du bilan pour son TTC. Les autres pièces de la structure
	 * de référence pèsent aussi : chaque montant se lit par l'écart que la pièce du cas y apporte.
	 */
	public function testWeigh(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$before = $this->getScreenCheck()['weigh'];

		$this->assertEquals(round(\overview\IncomeStatementLib::computeResult($this->getFinancialYear()), 2), $before['resultBefore'], 'le résultat d\'avant est celui du compte de résultat');

		$eSaleNone = $this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);

		$eSaleBank = $this->createSaleWithItems([[240.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$ePaymentBank = $this->createPayment($eSaleBank, 240.00);

		// Sans `build()`, comme dans testGroups() : la date du règlement et son rapprochement sont le décor éprouvé.
		\payment\Payment::model()->update($ePaymentBank, ['paidAt' => $this->dayAfterEnd(5), 'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 240.00, 'Règlement du décor', $this->dayAfterEnd(5))]);

		$check = $this->getScreenCheck();
		$after = $check['weigh'];

		$this->assertEquals([TRUE, FALSE], [$this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSaleBank['id'])['isChecked'], $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSaleNone['id'])['isChecked']], 'la vente encaissée en banque arrive cochée, l\'autre non');
		$this->assertEquals(FALSE, $after['isVerify'], 'une écriture est proposée');
		$this->assertEquals(200.00, round($after['salesExcludingVat'] - $before['salesExcludingVat'], 2), 'la vente cochée ajoute son HT aux ventes constatées');
		$this->assertEquals(120.00, round($after['salesLeftIncludingVat'] - $before['salesLeftIncludingVat'], 2), 'la vente décochée reste hors du bilan pour son TTC');
		$this->assertEquals(round($after['salesExcludingVat'] - $after['purchasesExcludingVat'], 2), round($after['resultAfter'] - $after['resultBefore'], 2), 'le résultat bouge des ventes constatées moins les achats');
		$this->assertEquals(FALSE, $after['hasIncomeBook'], 'aucune année du livre des recettes servie par cet exercice');

		$html = new ClosingAccrualUi()->entryForClosing($this->getStructureAccounting(), $this->getFinancialYear(), $check, showWritten: FALSE);

		// Un groupe déjà écrit n'a plus de pesée.
		$check['weigh'] = [];

		$this->assertDiffer($html, new ClosingAccrualUi()->entryForClosing($this->getStructureAccounting(), $this->getFinancialYear(), $check, showWritten: FALSE), 'la pesée est rendue sous l\'écriture proposée');

	}

	/**
	 * G4-4 : une ligne saisie cochée encore incomplète compte à l'aperçu par son montant, au total de
	 * son groupe et au total coché, sans entrer dans l'écriture. Un montant que `build()` refuse compte
	 * pour zéro. Seule cochée, même à ce montant refusé, elle n'est plus « rien de coché » : la pesée ne
	 * propose plus de vérifier.
	 */
	public function testManualPartialCountsInPreview(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$manualPartials = ClosingAccrualLib::getManualPartials(TRUE, [
			'partial' => ['0', '1'],
			'family' => [ClosingAccrualLib::FAMILY_SUPPLIER, ClosingAccrualLib::FAMILY_SUPPLIER],
			'amount' => ['100.00', 'cent'],
			'vat' => ['20.00', ''],
		]);

		$this->assertEquals([[100.0, 20.0, 120.0], [0.0, 0.0, 0.0]], array_map(fn($candidate) => [$candidate['amountExcludingVat'], $candidate['vat'], $candidate['amountIncludingVat']], $manualPartials), 'seule la ligne au montant accepté compte, TVA comprise, l\'autre reste sélectionnée pour zéro');

		$check = $this->getAccrualCheck();

		$before = ClosingAccrualLib::getScreenData($this->getFinancialYear(), $check) + $check;
		$after = ClosingAccrualLib::getScreenData($this->getFinancialYear(), $check, $manualPartials) + $check;

		$this->assertEquals(120.0, round($after['groups'][ClosingAccrualLib::GROUP_SUPPLIER_MANUAL]['amountIncludingVat'] - $before['groups'][ClosingAccrualLib::GROUP_SUPPLIER_MANUAL]['amountIncludingVat'], 2), 'son TTC compte au total des dettes saisies');
		$this->assertEquals($before['groups'][ClosingAccrualLib::GROUP_SUPPLIER_MANUAL]['count'], $after['groups'][ClosingAccrualLib::GROUP_SUPPLIER_MANUAL]['count'], 'sans devenir une candidate du groupe');

		$this->assertEquals(120.0, round(array_sum(array_column($after['manualPartials'], 'amountIncludingVat')), 2), 'et au total coché');

		if($this->assertDecorPresent($check['cOperationWritten']->empty(), 'un point de clôture sans écriture passée, pour la pesée seule') === FALSE) {
			return;
		}

		$checkAlone = ['candidates' => array_map(fn($candidate) => ['isChecked' => FALSE] + $candidate, $check['candidates']), 'entry' => []] + $check;

		$this->assertEquals([TRUE, FALSE, FALSE], [
			(ClosingAccrualLib::getScreenData($this->getFinancialYear(), $checkAlone) + $checkAlone)['weigh']['isVerify'],
			(ClosingAccrualLib::getScreenData($this->getFinancialYear(), $checkAlone, $manualPartials) + $checkAlone)['weigh']['isVerify'],
			(ClosingAccrualLib::getScreenData($this->getFinancialYear(), $checkAlone, [$manualPartials[1]]) + $checkAlone)['weigh']['isVerify'],
		], 'rien de coché se vérifie, une ligne incomplète cochée ne se vérifie pas, même à un montant refusé');

		$checkAlone = ClosingAccrualLib::getScreenData($this->getFinancialYear(), $checkAlone, $manualPartials) + $checkAlone;

		$this->assertEquals([100.0, -100.0], [$checkAlone['weigh']['purchasesExcludingVat'], round($checkAlone['weigh']['resultAfter'] - $checkAlone['weigh']['resultBefore'], 2)], 'la pesée compte son HT en charge, comme son écriture le fera');

	}

	/**
	 * Une vente dont l'article n'a pas de compte ne se constate pas, comme l'import la laisse de côté :
	 * elle arrive décochée même encaissée en banque après la clôture, sa clé postée est refusée, un
	 * groupe passé qui cite son numéro ne la relit pas cochée, et elle
	 * reste hors du bilan pour son TTC.
	 */
	public function testAccountMissing(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$before = $this->getScreenCheck()['weigh'];

		$eSale = $this->createSaleWithItems([[66.24, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);
		$ePayment = $this->createPayment($eSale, 66.24);

		// Sans `build()`, comme dans testGroups() : la date du règlement et son rapprochement sont le
		// décor éprouvé, et l'article sans compte est celui d'une vente saisie sans produit, que le
		// formulaire de vente ne laisse pas choisir.
		\payment\Payment::model()->update($ePayment, ['paidAt' => $this->dayAfterEnd(5), 'cashflow' => $this->createCashflowOnBankAccount(\bank\Cashflow::CREDIT, 66.24, 'Règlement du décor', $this->dayAfterEnd(5))]);
		\selling\Item::model()->whereSale($eSale)->update(['accountNumber' => NULL]);

		$candidate = $this->getCandidate(ClosingAccrualLib::SOURCE_SALE, $eSale['id']);

		$this->assertEquals([TRUE, FALSE], [$candidate['isAccountMissing'], $candidate['isChecked']], 'encaissée en banque mais sans compte, la vente arrive décochée');

		$fw = new \FailWatch();
		$candidates = ClosingAccrualLib::applySelection([$candidate], [$candidate['key']]);

		$this->assertEquals([TRUE, FALSE], [$fw->has('Reconciliation::candidateAccountMissing'), $candidates[0]['isChecked']], 'sa clé postée est refusée, et la vente reste décochée');

		// Un groupe passé qui cite son numéro, comme une autre pièce du même numéro l'aurait écrit
		$cOperationWritten = new \Collection([new \journal\Operation(['document' => ClosingAccrualUi::getEntryDocument(['candidates' => [$candidate]]), 'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::THIRD_ACCOUNT_RECEIVABLE_DEBT_CLASS), 'createdAt' => \Clock::datetime()])]);

		$this->assertEquals(FALSE, ClosingAccrualLib::applyWritten([$candidate], $cOperationWritten)[0]['isChecked'], 'relue d\'un groupe passé qui cite son numéro, elle reste décochée');

		$check = $this->getScreenCheck();

		$this->assertEquals(66.24, round($check['weigh']['salesLeftIncludingVat'] - $before['salesLeftIncludingVat'], 2), 'elle reste hors du bilan pour son TTC');
		$this->assertEquals(0.0, round($check['weigh']['salesExcludingVat'] - $before['salesExcludingVat'], 2), 'elle n\'ajoute rien aux ventes constatées');

	}

	/**
	 * Un point conforme qui a écrit se rouvre. Le livre journal y renvoie par le groupe
	 * de l'écriture, qui ouvre l'étape du point et la pile qui le contient, même quand l'URL demande
	 * un autre onglet.
	 */
	public function testWrittenReopensFromJournal(): void {

		if($this->requireCashAccounting() === FALSE) {
			return;
		}

		$this->createSaleWithItems([[120.00, 20.0]], ['deliveredAt' => $this->dayAfterEnd(-10)], withPayment: FALSE);

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		ReconciliationLib::writeEntry(
			$eFinancialYear,
			ReconciliationLib::getEntryHolder($eFinancialYear, ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::CHECK_ACCRUAL),
			ClosingAccrualLib::getEntryLines($this->getCandidates(), $this->getAccounts(), $eFinancialYear),
			FinancialYearUi::getReconciliationDescription(ReconciliationLib::CHECK_ACCRUAL, $eFinancialYear)
		);

		// Les points comme la page les prépare
		$checksData = ClosingLib::getChecksData($eStructure, $eFinancialYear);
		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, $checksData);

		foreach($checks as &$check) {
			if($check['key'] === ReconciliationLib::CHECK_ACCRUAL) {
				$check = ClosingAccrualLib::getScreenData($eFinancialYear, $check) + $check;
			}
		}
		unset($check);

		$checks = array_map(fn(array $check) => ClosingLib::withCheck($check, new \Collection()), $checks);
		$summary = ClosingLib::summarizeChecks($checks);

		$check = array_values(array_filter($checks, fn($check) => $check['key'] === ReconciliationLib::CHECK_ACCRUAL))[0];

		$this->assertEquals([ClosingLib::STATUS_OK, TRUE], [$check['status'], $check['isWritten']], 'le point écrit sans écart est conforme');

		$hash = $check['writtenHash'];

		$this->assertEquals(ReconciliationLib::CHECK_ACCRUAL, ReconciliationLib::getByHash($eFinancialYear, $hash)['checkKey'], 'le groupe de l\'écriture retrouve le point qui l\'a écrit');
		$this->assertEquals(TRUE, ReconciliationLib::getByHash($eFinancialYear, \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE))->empty(), 'un groupe qu\'aucun point ne revendique ne retrouve rien');

		$render = fn(?string $checkRequested) => new FinancialYearUi()->close($eStructure, $eFinancialYear, $checksData['cAssetGrant'], $checksData['cAsset'], $checksData['accountsToSettle'], $checks, $summary, FALSE, FinancialYearUi::TAB_CLOSE, $checkRequested);

		$html = $render(NULL);

		$this->assertEquals([0, FALSE], [preg_match('/class="util-deck [^"]*util-deck-open/', $html), str_contains($html, FinancialYearUi::CHECK_REQUESTED_ANCHOR)], 'sans renvoi, aucune pile ne s\'ouvre');
		$this->assertEquals(TRUE, str_contains($html, '<div class="financial-year-tab" data-tab="'.FinancialYearUi::TAB_CLOSE.'">'), 'l\'onglet demandé par l\'URL est ouvert');

		$html = $render(ReconciliationLib::CHECK_ACCRUAL);

		$this->assertEquals(TRUE, str_contains($html, '<div class="financial-year-tab" data-tab="'.ClosingLib::PHASE_ENTRY.'">'), 'le renvoi ouvre l\'étape du point plutôt que l\'onglet demandé');
		$this->assertEquals(1, preg_match_all('/class="util-deck [^"]*util-deck-open/', $html), 'une seule pile ouverte, celle du point');
		$this->assertEquals(1, preg_match('/class="util-deck [^"]*util-deck-open[^"]*">(?:(?!class="util-deck ).)*id="'.FinancialYearUi::CHECK_REQUESTED_ANCHOR.'"/s', $html), 'la carte du point est dans la pile ouverte, et porte l\'ancre');

		$this->assertEquals(TRUE, str_ends_with(FinancialYearUi::urlCheckByHash($eFinancialYear, $hash), '&id='.$eFinancialYear['id'].'&hash='.$hash.'#'.FinancialYearUi::CHECK_REQUESTED_ANCHOR), 'le livre journal renvoie à la clôture par le groupe de l\'écriture');

	}

	private function requireCashAccounting(): bool {

		if($this->requireFinancialYear() === FALSE) {
			return FALSE;
		}

		$this->setAccountingMode(FinancialYear::ACCOUNTING);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat(TRUE);
		$this->setVatChargeability(\structure\Configuration::DEBIT);

		return TRUE;

	}

	/** Ce que la déclaration lit du mois de la clôture : le contrôle de la période, la CA3 et la CA12. */
	private function measureVat(): array {

		$eFinancialYear = $this->getFinancialYear();
		$search = \vat\VatLib::getSearchForPeriod(substr($eFinancialYear['endDate'], 0, 7).'-01', $eFinancialYear['endDate']);
		$context = \vat\VatLib::getContext($this->getStructureAccounting(), $eFinancialYear, $search, 2);

		return [
			'sales' => $context['sales'],
			'taxes' => $context['taxes'],
			'ca3' => \vat\Ca3_2026Lib::getCollected($context, 2),
			'ca12' => \vat\Ca12_2025Lib::getCollected($context, 2),
		];

	}

	/** Les lignes d'écriture lues compte, sens et montant, dans leur ordre. */
	private function summarizeLines(array $lines): array {

		return array_map(fn(array $line) => $line['accountLabel'].' '.match($line['type']) {
			\journal\Operation::DEBIT => 'D',
			\journal\Operation::CREDIT => 'C',
		}.' '.(float)$line['amount'], $lines);

	}

	private function getAccrualCheck(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		$checks = ClosingLib::getChecks($eStructure, $eFinancialYear, ClosingLib::getChecksData($eStructure, $eFinancialYear));

		return array_values(array_filter($checks, fn($check) => $check['key'] === 'accrual'))[0];

	}

	/** Le point tel que l'écran le rend, groupes et pesée compris, comme la page le prépare. */
	private function getScreenCheck(): array {

		$check = $this->getAccrualCheck();

		return ClosingAccrualLib::getScreenData($this->getFinancialYear(), $check) + $check;

	}

	private function getGroupOf(array $check, string $source, int $id): ?string {

		foreach($check['groups'] as $group) {

			foreach($group['candidates'] as $candidate) {

				if($candidate['source'] === $source and $candidate['id'] === $id) {
					return $group['key'];
				}

			}

		}

		return NULL;

	}

	private function getCandidates(): array {

		$eStructure = $this->getStructureAccounting();
		$eFinancialYear = $this->getFinancialYear();

		return ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, \account\AccountLib::deferred($eStructure, $eFinancialYear));

	}

	/** La candidate posée par le cas, retrouvée par sa source et sa pièce, ou NULL quand elle n'est pas proposée. */
	private function getCandidate(string $source, int $id): ?array {

		foreach($this->getCandidates() as $candidate) {

			if($candidate['source'] === $source and $candidate['id'] === $id) {
				return $candidate;
			}

		}

		return NULL;

	}

	/** Un jour compté depuis le dernier de l'exercice : 0 est ce dernier jour, 1 le premier de l'exercice suivant. */
	private function dayAfterEnd(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['endDate'].' +'.$days.' days'));

	}

	private function dayBeforeStart(int $days): string {

		return date('Y-m-d', strtotime($this->getFinancialYear()['startDate'].' -'.$days.' days'));

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		// Sans `build()` : le décor bascule l'assujettissement pour chaque régime de la boucle, sans
		// la date d'effet que le formulaire de configuration exigerait et que le cas n'éprouve pas.
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>

<?php
namespace thirdParty;

/**
 * Le retrait de la marque « TVA sur les encaissements » d'un fournisseur (ThirdPartyLib::update()) : les factures que la
 * marque laissait au paiement, ni réglées, ni tracées par une déclaration, ni choisies, passent « au règlement »
 * (invoicing.vatDeductionChoice), et rien d'autre ne bouge. La taxe des livraisons de biens d'un exploitant au régime
 * simplifié agricole est exigible à l'encaissement (article 298 bis du CGI, I, 2°) : retirer la marque ne fait pas naître
 * un droit à la livraison sur une facture déjà reçue.
 *
 * Le retrait ne lit pas le régime de la structure : la règle qu'il fige n'en dépend pas, et le choix n'est lu qu'en
 * trésorerie assujettie (vat\DeclarationPurchaseLib::getForCheck()). Les quatre régimes sont parcourus pour le prouver,
 * chacun avec son mode de tenue et son assujettissement.
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartySupplierVatOnPayment
 */
class ThirdPartySupplierVatOnPaymentTest extends \preaccounting\FecFixtureTest {

	/** L'assujettissement à toute date du cas, posé par une ligne d'historique : AccountingTest::setUp() a vidé le sien. */
	private function setHasVat(bool $hasVat): void {

		\structure\ConfigurationHistory::model()->whereStructure($this->eStructure)->whereField('hasVat')->delete();

		// Écrite sans ConfigurationHistoryLib, comme vat\DeclarationPurchaseCheck : le décor ne pose que la réponse à une date
		$eConfigurationHistory = new \structure\ConfigurationHistory([
			'structure' => $this->eStructure,
			'field' => 'hasVat',
			'value' => ['hasVat' => $hasVat],
			'effectiveAt' => '2000-01-01',
		]);

		\structure\ConfigurationHistory::model()->insert($eConfigurationHistory);

	}

	private function createSupplier(string $name, bool $hasSupplierVatOnPayment): ThirdParty {

		$eThirdParty = new ThirdParty([
			'name' => $name,
			'hasSupplierVatOnPayment' => $hasSupplierVatOnPayment,
		]);

		ThirdPartyLib::create($eThirdParty, match: FALSE);

		return $eThirdParty;

	}

	private function createGoods(ThirdParty $eThirdParty, string $businessProcess = 'B1', array $properties = []): \invoicing\Invoicing {

		return $this->createInvoicingIn(120.00, 20.0, $properties + [
			'seller' => $eThirdParty,
			'vatDueDate' => NULL,
			'vatDueDateCode' => NULL,
			'raw' => ['process_control' => ['business_process_type' => $businessProcess]],
			'paymentAmount' => 0.0,
		]);

	}

	/** La trace d'une déclaration, posée sans attachDeclaration() : ce cas ne regarde que ce que le retrait lit des traces. */
	private function createTrace(\invoicing\Invoicing $eInvoicing): void {

		$this->setAdminOnline();

		$from = date('Y-m-01', strtotime(\Clock::date()));

		// Une seule déclaration par période : celle du régime précédent, ou de la structure de référence, part d'abord
		\vat\Declaration::model()->whereFrom($from)->delete();

		$eDeclaration = new \vat\Declaration([
			'from' => $from,
			'to' => date('Y-m-t', strtotime($from)),
			'limit' => date('Y-m-19', strtotime($from.' + 1 MONTH')),
			'status' => \vat\Declaration::DECLARED,
			'declaredAt' => \Clock::datetime(),
			'cerfa' => \vat\Declaration::CA3,
			'cerfaYear' => (int)mb_substr($from, 0, 4),
			'financialYear' => $this->getFinancialYear(),
			'data' => [],
		]);

		// Posées sans build() : le décor ne pose qu'une déclaration déposée et sa trace
		\vat\Declaration::model()->insert($eDeclaration);

		$eDeclarationPurchase = new \vat\DeclarationPurchase([
			'declaration' => $eDeclaration,
			'invoicing' => $eInvoicing,
			'rightOrigin' => \vat\DeclarationPurchase::USER,
			'rightDate' => \Clock::date(),
			'caughtUp' => FALSE,
			'amountExcludingVat' => 100.0,
			'vat' => 20.0,
			'vatAsset' => 0.0,
			'hash' => NULL,
			'createdAt' => \Clock::datetime(),
		]);

		\vat\DeclarationPurchase::model()->insert($eDeclarationPurchase);

	}

	private function getChoice(\invoicing\Invoicing $eInvoicing): ?string {

		return \invoicing\Invoicing::model()
			->select('vatDeductionChoice')
			->whereId($eInvoicing)
			->getValue('vatDeductionChoice');

	}

	private function setMark(ThirdParty $eThirdParty, bool $hasSupplierVatOnPayment): void {

		$eThirdParty['hasSupplierVatOnPayment'] = $hasSupplierVatOnPayment;
		ThirdPartyLib::update($eThirdParty, ['hasSupplierVatOnPayment']);

	}

	public function testRemovalFreezesUnpaidGoods(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$this->assertEquals($hasVat, \structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', \Clock::date()), $label.' : l\'assujettissement du tour est posé');

			$eThirdParty = $this->createSupplier('Fournisseur marqué du décor '.$label, TRUE);
			$eThirdPartyOther = $this->createSupplier('Autre fournisseur marqué du décor '.$label, TRUE);

			$eInvoicingTraced = $this->createGoods($eThirdParty);
			$this->createTrace($eInvoicingTraced);

			$cases = [
				'B1 ni réglée ni tracée' => [$this->createGoods($eThirdParty), \invoicing\Invoicing::PAYMENT],
				'B4 ni réglée ni tracée' => [$this->createGoods($eThirdParty, 'B4'), \invoicing\Invoicing::PAYMENT],
				'B1 réglée' => [$this->createGoods($eThirdParty, properties: ['paymentStatus' => \invoicing\Invoicing::PAID, 'paymentAmount' => 120.0]), NULL],
				'B1 tracée' => [$eInvoicingTraced, NULL],
				'B1 choisie sur la période' => [$this->createGoods($eThirdParty, properties: ['vatDeductionChoice' => \invoicing\Invoicing::PERIOD]), \invoicing\Invoicing::PERIOD],
				'B1, option pour les débits (code 3)' => [$this->createGoods($eThirdParty, properties: ['vatDueDateCode' => \invoicing\InvoicingSetting::VAT_DUE_DATE_UBL_INVOICE_ISSUE]), NULL],
				'B1 avec BT-7' => [$this->createGoods($eThirdParty, properties: ['vatDueDate' => \Clock::date()]), NULL],
				'S1, des prestations' => [$this->createGoods($eThirdParty, 'S1'), NULL],
				'M1, facture double' => [$this->createGoods($eThirdParty, 'M1'), NULL],
				'B1 d\'un autre fournisseur' => [$this->createGoods($eThirdPartyOther), NULL],
			];

			$this->setMark($eThirdParty, FALSE);

			foreach($cases as $case => [$eInvoicing, $expected]) {
				$this->assertEquals($expected, $this->getChoice($eInvoicing), $label.' : '.$case);
			}

			$this->assertFalse(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], $label.' : la marque est retirée');
			$this->assertTrue(ThirdPartyLib::getById($eThirdPartyOther['id'])['hasSupplierVatOnPayment'], $label.' : l\'autre fournisseur garde la sienne');

			// Un second retrait, la marque déjà retirée, ne lit rien de nouveau
			$eInvoicingAfter = $this->createGoods($eThirdParty);
			$this->setMark($eThirdParty, FALSE);
			$this->assertEquals(NULL, $this->getChoice($eInvoicingAfter), $label.' : une facture reçue après le retrait n\'est pas figée');

		});

	}

	public function testMarkingChangesNoInvoice(): void {

		if($this->requireFinancialYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setAccountingMode($accountingMode);
			$this->setAccountingType(\financialYear\FinancialYear::CASH);
			$this->setHasVat($hasVat);

			$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA');
			$this->assertEquals($hasVat, \structure\ConfigurationLib::getConfigurationForDate($this->eStructure, 'hasVat', \Clock::date()), $label.' : l\'assujettissement du tour est posé');

			$eThirdParty = $this->createSupplier('Fournisseur à marquer du décor '.$label, FALSE);
			$eInvoicing = $this->createGoods($eThirdParty);

			$this->setMark($eThirdParty, TRUE);

			$this->assertEquals(NULL, $this->getChoice($eInvoicing), $label.' : la marque posée ne fige rien');
			$this->assertTrue(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], $label.' : la marque est posée');

			// La marque enregistrée de nouveau, sans changer, ne fige rien non plus
			$this->setMark($eThirdParty, TRUE);
			$this->assertEquals(NULL, $this->getChoice($eInvoicing), $label.' : la marque enregistrée deux fois ne fige rien');

		});

	}

	/**
	 * La route de la roue de l'onglet Factures d'achat (`thirdParty/:doUpdateSupplierVatOnPayment`) pose la marque sous le droit de
	 * l'édition de la fiche (`ThirdParty::canWrite()`, `canManageAccounting()`), et ne la retire jamais : un tiers déjà
	 * marqué est refusé, quelle que soit la valeur postée, puisque le retrait fige des factures et passe par la fiche, et
	 * une valeur autre que 1 est refusée sur tout tiers, ce que l'accept, lu hors du verrou de l'écriture, ne garantit pas. Ni
	 * un membre sans droit sur la comptabilité, ni l'administrateur d'une autre structure n'y écrivent.
	 *
	 * La route ne lit pas le régime : la marque se pose dans tous, et la règle ne la lit qu'en trésorerie assujettie
	 * (vat\DeclarationPurchaseCheck, testSupplierMarkableRows()).
	 */
	public function testGearRouteMarksOnly(): void {

		$path = 'thirdParty/:doUpdateSupplierVatOnPayment';

		$eThirdParty = $this->createSupplier('Fournisseur de la roue du décor', FALSE);
		$eInvoicing = $this->createGoods($eThirdParty);

		$input = ['id' => $eThirdParty['id'], 'hasSupplierVatOnPayment' => 1];

		$this->assertTrue(str_starts_with($this->executePage($path, $input, 'decor.f1.planning@example.org'), \NotAllowedAction::class), 'un membre sans droit sur la comptabilité est refusé');
		$this->assertFalse(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], 'refusée au membre, la marque n\'est pas posée');

		$this->assertTrue(str_starts_with($this->executePage($path, $input, 'decor.f2.admin@example.org'), \NotAllowedAction::class), 'l\'administrateur d\'une autre structure est refusé');
		$this->assertFalse(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], 'refusée à l\'autre structure, la marque n\'est pas posée');

		// Sur un tiers pas encore marqué, l'accept laisse passer : c'est la valeur postée qui refuse
		$logs = fn() => \securing\Log::model()->whereEvent(\securing\LogSetting::EVENT_THIRD_PARTY_UPDATE)->count();
		$logsBefore = $logs();

		$this->assertEquals(\FailAction::class.' '.ThirdParty::class.'::hasSupplierVatOnPayment.marked', $this->executePage($path, ['hasSupplierVatOnPayment' => 0] + $input), 'une valeur 0 postée sur un tiers non marqué est refusée');
		$this->assertFalse(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], 'refusée, la valeur 0 n\'écrit rien');
		$this->assertEquals($logsBefore, $logs(), 'refusée, la valeur 0 n\'écrit aucun journal');

		$this->assertEquals(\ReloadAction::class, $this->executePage($path, $input), 'l\'administrateur de la structure pose la marque');
		$this->assertTrue(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], 'la marque est posée');
		$this->assertEquals(NULL, $this->getChoice($eInvoicing), 'la pose ne fige aucune facture');

		foreach([1, 0] as $value) {
			$this->assertEquals(\NotExpectedAction::class, $this->executePage($path, ['hasSupplierVatOnPayment' => $value] + $input), 'un tiers déjà marqué est refusé, valeur postée '.$value);
			$this->assertTrue(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], 'refusée, la route ne retire pas la marque, valeur postée '.$value);
		}

		$this->assertEquals(NULL, $this->getChoice($eInvoicing), 'aucun retrait n\'a figé la facture');

	}

	/**
	 * Le retrait de la liste des fournisseurs de l'onglet Factures d'achat (`vat\DeclarationPurchaseUi::getSuppliers()`)
	 * poste à la route de la case de la fiche (`doQuick`), qui passe par ThirdPartyLib::update() : la marque est retirée et la
	 * facture non réglée reste au règlement. Ni un membre sans droit sur la comptabilité, ni l'administrateur d'une autre
	 * structure n'y écrivent.
	 */
	public function testListRemovalRoute(): void {

		// L'adresse du lien, sans la barre de tête que getPages() ne lit pas
		$path = ltrim(\util\FormUi::getQuickUrl(new ThirdParty()), '/');

		$eThirdParty = $this->createSupplier('Fournisseur de la liste du décor', TRUE);
		$eInvoicing = $this->createGoods($eThirdParty);

		$input = ['id' => $eThirdParty['id'], 'property' => 'hasSupplierVatOnPayment', 'hasSupplierVatOnPayment' => 0];

		$this->assertTrue(str_starts_with($this->executePage($path, $input, 'decor.f1.planning@example.org'), \NotAllowedAction::class), 'un membre sans droit sur la comptabilité est refusé');
		$this->assertTrue(str_starts_with($this->executePage($path, $input, 'decor.f2.admin@example.org'), \NotAllowedAction::class), 'l\'administrateur d\'une autre structure est refusé');
		$this->assertTrue(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], 'refusé, le retrait ne retire rien');
		$this->assertEquals(NULL, $this->getChoice($eInvoicing), 'refusé, le retrait ne fige rien');

		$this->assertEquals(\ReloadLayerAction::class, $this->executePage($path, $input), 'l\'administrateur de la structure retire la marque');
		$this->assertFalse(ThirdPartyLib::getById($eThirdParty['id'])['hasSupplierVatOnPayment'], 'la marque est retirée');
		$this->assertEquals(\invoicing\Invoicing::PAYMENT, $this->getChoice($eInvoicing), 'la facture non réglée reste au règlement');

	}

	/**
	 * La route jouée comme le navigateur, sous `$email`, sur F1, sur le modèle de `account/test/AncillaryRoute.t.php`. Rend
	 * la classe de ce qu'elle lève.
	 */
	private function executePage(string $path, array $input, string $email = \structure\FixtureLib::AUTHOR): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail($email)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input = array_map(fn($value) => (string)$value, $input);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input + ['structure' => (string)static::STRUCTURE]];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\FailAction $action) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($action);
			return \FailAction::class.' '.(is_string($fail) ? $fail : $fail->getLast());
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}

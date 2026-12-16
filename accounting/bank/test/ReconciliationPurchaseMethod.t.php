<?php
namespace bank;

/**
 * Le mode de règlement d'un achat rapproché dans le panneau d'une opération bancaire (décidé le
 * 2026-11-24).
 *
 * Le panneau proposait les modes actifs de la structure, ceux qu'elle offre à ses clients : un mode
 * personnalisé s'enregistrait sur un achat, et une carte désactivée pour les ventes, avec laquelle la
 * structure paie pourtant ses fournisseurs, était remplacée sans le dire par le mode que l'opération
 * avait appris. Un achat se règle désormais avec l'un des six modes fournis par défaut
 * (`\payment\MethodLib::PURCHASE`), même désactivé, et un mode posté qui n'en est pas est refusé, sans
 * repli. Une vente garde les modes de ventes dont l'argent arrive sur le relevé (décidé le 2026-12-12,
 * `ReconciliationSaleMethod`).
 *
 * Chaque cas se joue dans les quatre régimes : le mode ne dépend pas de la tenue, et le cas le prouve.
 *
 * Lancement : dev/test package=bank file=ReconciliationPurchaseMethod
 */
class ReconciliationPurchaseMethodTest extends ReconciliationFixtureTest {

	/** La carte, désactivée : la structure ne la propose plus à ses clients. */
	private function getMethodCardInactive(): \payment\Method {

		return $this->once('methodCard', function() {

			$eMethod = self::createMethodByFqn($this->eStructure, \payment\MethodLib::CARD, 'Carte bancaire');
			$eMethod['status'] = \payment\Method::INACTIVE;

			\payment\MethodLib::update($eMethod, ['status']);

			return $eMethod;

		});

	}

	/** Un mode que la structure a créé elle-même, actif. */
	private function getMethodCustom(): \payment\Method {

		return $this->once('methodCustom', function() {

			$eMethod = new \payment\Method([
				'structure' => $this->eStructure,
				'fqn' => NULL,
				'name' => 'Mode du test des achats',
				'online' => FALSE,
				'status' => \payment\Method::ACTIVE,
			]);

			\payment\MethodLib::create($eMethod);

			return $eMethod;

		});

	}

	/** Wero, qui règle une vente et ne paie pas un fournisseur. */
	private function getMethodWero(): \payment\Method {
		return $this->once('methodWero', fn() => self::createMethodByFqn($this->eStructure, \payment\MethodLib::WERO, 'Wero'));
	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		\financialYear\FinancialYear::model()
			->whereId($this->getFinancialYear())
			->update(['accountingMode' => $accountingMode]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Une opération bancaire qui a appris un mode, celui que `known` reprend quand rien n'est posté. */
	private function createCashflowWithSuggestedMethod(string $type, float $amount, \payment\Method $eMethodSuggested): Cashflow {

		$eCashflow = $this->createBankCashflow($type, $amount, 'Opération du test des achats');

		Cashflow::model()
			->whereId($eCashflow['id'])
			->update(['suggestedMethod' => $eMethodSuggested->empty() ? NULL : $eMethodSuggested['id']]);

		return CashflowLib::getById($eCashflow['id']);

	}

	/**
	 * Le formulaire tel que le panneau le poste, et le rapprochement qu'il construit.
	 *
	 * @return array{0: \FailWatch, 1: Reconciliation}
	 */
	private function post(\invoicing\Invoicing $eInvoicing, Cashflow $eCashflow, \payment\Method $eMethod, float $amount, array $input = []): array {

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => Reconciliation::INVOICING]);
		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), $input + [
			'source' => Reconciliation::INVOICING,
			'cashflow' => $eCashflow['id'],
			'invoicing' => $eInvoicing['id'],
			'paymentMethod' => $eMethod->empty() ? '' : $eMethod['id'],
			'amount' => $amount,
		]);

		return [$fw, $eReconciliation];

	}

	private function getMethodId(Reconciliation $eReconciliation): ?int {
		return $eReconciliation['paymentMethod']->empty() ? NULL : $eReconciliation['paymentMethod']['id'];
	}

	/** Une facture d'achat et un avoir d'achat, chacun en face de l'opération de son sens. */
	private function getPurchases(): array {

		return [
			'facture d\'achat' => fn() => [$this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT), Cashflow::DEBIT],
			'avoir d\'achat' => fn() => [$this->createInvoicing(\invoicing\Invoicing::IN, 381, self::AMOUNT), Cashflow::CREDIT],
		];

	}

	public function testPurchaseMethods(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode, $hasVat);
			$regime = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			foreach($this->getPurchases() as $label => $decor) {

				$label = $regime.', '.$label;

				[$eInvoicing, $type] = $decor();
				$eCashflow = $this->createCashflowWithSuggestedMethod($type, self::AMOUNT, $this->getMethod());

				[$fw, $eReconciliation] = $this->post($eInvoicing, $eCashflow, $this->getMethodCardInactive(), self::AMOUNT);
				$this->assertTrue($fw->ok(), $label.', la carte désactivée est refusée');
				$this->assertEquals($this->getMethodCardInactive()['id'], $this->getMethodId($eReconciliation), $label.', la carte désactivée cède la place au mode appris');

				[$fw] = $this->post($eInvoicing, $eCashflow, $this->getMethodCustom(), self::AMOUNT);
				$this->assertEquals(['Reconciliation::paymentMethod.known'], array_column($fw->get(), 1), $label.', le mode personnalisé posté est accepté');

				$eCashflow = $this->createCashflowWithSuggestedMethod($type, self::AMOUNT, $this->getMethodCustom());

				[$fw] = $this->post($eInvoicing, $eCashflow, new \payment\Method(), self::AMOUNT);
				$this->assertEquals(['Reconciliation::paymentMethod.known'], array_column($fw->get(), 1), $label.', le mode personnalisé appris par l\'opération est enregistré');

				$eCashflow = $this->createCashflowWithSuggestedMethod($type, self::AMOUNT, $this->getMethodCardInactive());

				[$fw, $eReconciliation] = $this->post($eInvoicing, $eCashflow, new \payment\Method(), self::AMOUNT);
				$this->assertTrue($fw->ok() and $this->getMethodId($eReconciliation) === $this->getMethodCardInactive()['id'], $label.', la carte désactivée apprise par l\'opération n\'est pas reprise');

			}

		});

	}

	/** Un achat réglé à la main se rapproche avec le mode de son règlement, quel qu'il soit. */
	public function testRecordedPaymentKeepsItsMethod(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);

		$ePayment = $this->createPayment($eInvoicing);
		\payment\Payment::model()->update($ePayment, ['method' => $this->getMethodCustom(), 'methodName' => $this->getMethodCustom()['name']]);

		$eCashflow = $this->createCashflowWithSuggestedMethod(Cashflow::DEBIT, self::AMOUNT, $this->getMethod());

		$fw = new \FailWatch();

		$eReconciliation = new Reconciliation(['source' => Reconciliation::INVOICING, 'payment' => \payment\PaymentLib::getById($ePayment['id'])]);
		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::INVOICING,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => self::AMOUNT,
		]);

		$this->assertTrue($fw->ok(), 'le règlement saisi à la main est refusé');
		$this->assertEquals($this->getMethodCustom()['id'], $this->getMethodId($eReconciliation), 'le rapprochement prend un autre mode que celui du règlement');

	}

	/** Les avoirs compensés et les autres documents cochés reçoivent le mode posté, contrôlé de la même façon. */
	public function testCreditNotesAndOthers(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$this->setRegime($accountingMode, $hasVat);
			$regime = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			// La facture et son avoir, compensés sur un débit du solde
			$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, round(3 * self::AMOUNT, 2));
			$eInvoicingCreditNote = $this->createInvoicing(\invoicing\Invoicing::IN, 381, self::AMOUNT);
			$eCashflow = $this->createCashflowWithSuggestedMethod(Cashflow::DEBIT, round(2 * self::AMOUNT, 2), $this->getMethod());

			$creditNotes = ['creditNotes' => [Reconciliation::INVOICING.'-'.$eInvoicingCreditNote['id']]];

			[$fw] = $this->post($eInvoicing, $eCashflow, $this->getMethodCustom(), round(2 * self::AMOUNT, 2), $creditNotes);
			$this->assertFalse($fw->ok(), $regime.', avoir compensé, le mode personnalisé est accepté');

			[$fw, $eReconciliation] = $this->post($eInvoicing, $eCashflow, $this->getMethodCardInactive(), round(2 * self::AMOUNT, 2), $creditNotes);

			if($this->assertTrue($fw->ok(), $regime.', avoir compensé, la carte désactivée est refusée')) {
				$this->assertEquals([$this->getMethodCardInactive()['id']], $eReconciliation['cReconciliationCreditNote']->makeArray(fn($e) => $this->getMethodId($e)), $regime.', l\'avoir compensé prend un autre mode');
			}

			// Deux factures d'achat cochées pour un seul débit
			$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
			$eInvoicingOther = $this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT);
			$eCashflow = $this->createCashflowWithSuggestedMethod(Cashflow::DEBIT, round(2 * self::AMOUNT, 2), $this->getMethod());

			$others = ['others' => [Reconciliation::INVOICING.'-'.$eInvoicingOther['id']]];

			[$fw] = $this->post($eInvoicing, $eCashflow, $this->getMethodCustom(), self::AMOUNT, $others);
			$this->assertFalse($fw->ok(), $regime.', documents cochés, le mode personnalisé est accepté');

			[$fw, $eReconciliation] = $this->post($eInvoicing, $eCashflow, $this->getMethodCardInactive(), self::AMOUNT, $others);

			if($this->assertTrue($fw->ok(), $regime.', documents cochés, la carte désactivée est refusée')) {
				$this->assertEquals([$this->getMethodCardInactive()['id']], $eReconciliation['cReconciliationOther']->makeArray(fn($e) => $this->getMethodId($e)), $regime.', l\'autre document prend un autre mode');
			}

		});

	}

	/** Ce que le lot ne devait pas changer : une vente garde les modes de ventes qui arrivent sur le relevé, un mode personnalisé n'en étant pas. */
	public function testSaleIsUnchanged(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eInvoicing = $this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT);
		$eCashflow = $this->createCashflowWithSuggestedMethod(Cashflow::CREDIT, self::AMOUNT, $this->getMethod());

		[$fw, $eReconciliation] = $this->post($eInvoicing, $eCashflow, $this->getMethodWero(), self::AMOUNT);
		$this->assertTrue($fw->ok() and $this->getMethodId($eReconciliation) === $this->getMethodWero()['id'], 'vente, Wero n\'est plus enregistré');

		[$fw] = $this->post($eInvoicing, $eCashflow, $this->getMethodCustom(), self::AMOUNT);
		$this->assertEquals(['Reconciliation::paymentMethod.known'], array_column($fw->get(), 1), 'vente, le mode personnalisé posté est accepté');

		[$fw, $eReconciliation] = $this->post($eInvoicing, $eCashflow, $this->getMethodCardInactive(), self::AMOUNT);
		$this->assertTrue($fw->ok() and $this->getMethodId($eReconciliation) === $this->getMethod()['id'], 'vente, la carte désactivée ne cède plus la place au mode appris');

	}

	/**
	 * Les modes du panneau : ceux qui paient un fournisseur pour un achat, ceux des ventes pour une
	 * vente, les deux réunis pour un panneau mêlé, dont un document sort quand le mode choisi ne lui va pas.
	 * Le panneau d'une opération déjà comptabilisée lit la même liste.
	 */
	public function testPanelMethods(): void {

		if($this->requirePartner() === FALSE) {
			return;
		}

		$eMethodCardInactive = $this->getMethodCardInactive();
		$eMethodCustom = $this->getMethodCustom();
		$eMethodWero = $this->getMethodWero();

		$eInvoicingPurchase = \invoicing\InvoicingLib::getById($this->createInvoicing(\invoicing\Invoicing::IN, 380, self::AMOUNT)['id']);
		$eInvoicingSale = \invoicing\InvoicingLib::getById($this->createInvoicing(\invoicing\Invoicing::OUT, 380, self::AMOUNT)['id']);

		$cMethod = ReconciliationLib::getMethodsForElements(new \Collection([$eInvoicingPurchase]));
		$this->assertTrue($cMethod->offsetExists($eMethodCardInactive['id']) and $cMethod->offsetExists($eMethodCustom['id']) === FALSE, 'achat seul, la liste n\'est pas celle des modes qui paient un fournisseur');

		$cMethod = ReconciliationLib::getMethodsForElements(new \Collection([$eInvoicingSale]));
		$this->assertTrue($cMethod->offsetExists($eMethodCardInactive['id']) === FALSE and $cMethod->offsetExists($eMethodWero['id']), 'vente seule, la liste n\'est plus celle des ventes');

		$cMethod = ReconciliationLib::getMethodsForElements(new \Collection([$eInvoicingPurchase, $eInvoicingSale]));
		$this->assertTrue($cMethod->offsetExists($eMethodCardInactive['id']) and $cMethod->offsetExists($eMethodWero['id']) and $cMethod->offsetExists($eMethodCustom['id']) === FALSE, 'panneau mêlé, les deux listes ne sont pas réunies');

		$cElement = new \Collection([$eInvoicingPurchase, $eInvoicingSale]);

		$this->assertEquals([$eInvoicingSale['id']], ReconciliationLib::getElementsForMethod($cElement, $eMethodWero)->getIds(), 'panneau mêlé, sous Wero, l\'achat reste proposé');
		$this->assertEquals([$eInvoicingPurchase['id']], ReconciliationLib::getElementsForMethod($cElement, $eMethodCardInactive)->getIds(), 'panneau mêlé, sous la carte désactivée, la vente reste proposée');
		$this->assertEquals([$eInvoicingPurchase['id'], $eInvoicingSale['id']], ReconciliationLib::getElementsForMethod($cElement, $this->getMethod())->getIds(), 'panneau mêlé, sous le virement, un document sort');

		$this->assertTrue(ReconciliationLib::hasPurchaseElement($cElement), 'le panneau mêlé ne porte pas d\'achat');
		$this->assertFalse(ReconciliationLib::hasPurchaseElement(new \Collection([$eInvoicingSale])), 'le panneau d\'une vente porte un achat');

	}

}
?>

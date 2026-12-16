<?php
namespace bank;

/**
 * L'éclatement d'un marché par le rapprochement bancaire.
 *
 * Un marché clos porte deux fois le même argent : un règlement groupé par mode, et le règlement de
 * chacune de ses ventes de caisse. `PaymentMarketLib::getSplit()` décide lequel des deux compte, et
 * ne connaissait qu'un déclencheur, la ligne au cahier de caisse. Or `MethodLib::getForCash()` écarte
 * du cahier les modes de `MethodLib::BANK` : un virement de marché n'avait donc aucun moyen de
 * s'éclater, et rapprocher une de ses ventes de caisse aurait sorti l'encaissement deux fois à
 * l'export, une fois par le groupé et une fois par la vente rapprochée.
 *
 * La règle du 23/09 : un groupé d'un mode de `MethodLib::BANK` est éclaté d'office, chaque virement
 * se rapprochant vente par vente, sauf s'il est déjà traité, auquel cas il reste un groupé et ses
 * ventes de caisse ne se rapprochent plus. Le garde `reconcilable` tient l'autre bout : un marché et
 * un mode se traitent d'un seul côté, jamais des deux.
 *
 * Lancement : dev/test package=bank file=ReconciliationMarketSplit
 */
class ReconciliationMarketSplitTest extends BankFixtureTest {

	const FIRST = 12.00;
	const SECOND = 8.00;

	public function init(): void {

		parent::init();

		// Le rapprochement lit la structure connectée, dont la base de test ne charge que id et version
		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		\structure\Structure::setConnected($this->eStructure);

	}

	/** Un marché clos de deux ventes de caisse, réglées par le virement du décor. */
	private function createMarketOfTwo(): \selling\Sale {

		return $this->createMarket([self::FIRST, self::SECOND], \Clock::date());

	}

	private function getSplit(): array {

		return \payment\PaymentMarketLib::getSplit($this->eStructure, \Clock::date(), \Clock::date());

	}

	private function getSaleMarketPayment(\selling\Sale $eSaleMarket, int $rank): \payment\Payment {

		return $this->loadPayment($this->getMarketSalePayments($eSaleMarket)[$rank]);

	}

	private function getGroup(\selling\Sale $eSaleMarket): \payment\Payment {

		return $this->loadPayment($this->getMarketPaymentGroup($eSaleMarket)['id']);

	}

	/**
	 * La vente entière avec le règlement : `PaymentTransactionLib::recalculate()`, que tout
	 * rattachement traverse, lit `profile`, `secured` et `closed` sur la vente du règlement.
	 */
	private function loadPayment(int $id): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection() + ['sale' => \selling\Sale::getSelection()])
			->whereId($id)
			->get();

	}

	/**
	 * Le rapprochement par le chemin du produit, sur un mouvement du montant du règlement : `build()`
	 * puis `create()` sur le même élément, comme `Reconciliation.e.php` le fait pour les avoirs. C'est
	 * `build()` qui traverse l'étape `reconcilable` ; un `create()` posé directement l'aurait contournée,
	 * et l'éclatement aurait été prouvé sans son garde.
	 */
	private function reconciliate(\payment\Payment $ePayment): Reconciliation {

		$fw = new \FailWatch();

		$eReconciliation = $this->buildReconciliation($ePayment);

		if($this->assertTrue($fw->ok(), 'le rapprochement du décor passe build()') === FALSE) {
			return $eReconciliation;
		}

		ReconciliationLib::create($eReconciliation);

		return $eReconciliation;

	}

	/** Le rapprochement tel que le panneau le poste, sur un mouvement du montant du règlement. */
	private function buildReconciliation(\payment\Payment $ePayment): Reconciliation {

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Virement du marché du décor');

		$eReconciliation = new Reconciliation(['source' => Reconciliation::SALE, 'payment' => $ePayment]);

		$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'payment' => $ePayment['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => $ePayment['amountIncludingVat'],
		]);

		return $eReconciliation;

	}

	/** Les règlements que le panneau propose pour le point de vente du marché. */
	private function listPayments(): array {

		return ReconciliationLib::getPaymentCollectionForReconciliation(
			\selling\CustomerLib::getById($this->getCustomerCollective()['id']),
			new \thirdParty\ThirdParty(),
			new Reconciliation([
				'cashflow' => $this->buildCashflow(Cashflow::CREDIT, self::FIRST + self::SECOND),
				'amount' => self::FIRST + self::SECOND,
				'source' => Reconciliation::SALE,
			]),
		)->getIds();

	}

	/** Ce que le panneau ferait du règlement désigné : le garde `reconcilable` l'accepte-t-il ? */
	private function acceptsPayment(\payment\Payment $ePayment): bool {

		$fw = new \FailWatch();

		$this->buildReconciliation($ePayment);

		return ($fw->has('Reconciliation::payment.reconcilable') === FALSE);

	}

	/** Le groupé parti en compta par l'export des ventes, comme `Import.l.php` le marque. */
	private function setGroupImported(\selling\Sale $eSaleMarket): void {

		\payment\PaymentAccountingLib::setImported($this->getGroup($eSaleMarket), 'decor-'.$eSaleMarket['id']);

	}

	/** La règle : un marché réglé par virement est éclaté avant tout rapprochement. */
	public function testBankMarketIsSplitFromTheStart(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$split = $this->getSplit();

		$this->assertTrue(\payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $this->getMethod()), 'le marché est éclaté sur le virement');

		$this->assertTrue(
			in_array($this->getGroup($eSaleMarket)['id'], $split['groups'], TRUE),
			'le groupé d\'un marché neuf ne compte pas',
		);

		$this->assertEquals(
			$this->getMarketSalePayments($eSaleMarket),
			array_values(array_intersect($this->getMarketSalePayments($eSaleMarket), $split['remaining'])),
			'et ses ventes de caisse comptent à sa place',
		);

	}

	/**
	 * Contrôle du contrôle, et l'exception de la règle : un groupé bancaire déjà traité reste un groupé.
	 * Sans lui, un marché déclaré éclaté ne prouverait rien, le décor pouvant l'être pour une autre
	 * raison que son mode.
	 */
	public function testHandledBankGroupStaysWhole(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$this->setGroupImported($eSaleMarket);

		$this->assertFalse(\payment\PaymentMarketLib::isMarketSplit($eSaleMarket, $this->getMethod()), 'et le marché n\'est pas éclaté');
		$this->assertTrue(\payment\PaymentMarketLib::isGroupHandled($eSaleMarket, $this->getMethod()), 'le groupé est traité');

		$split = $this->getSplit();

		$this->assertTrue(
			in_array($this->getGroup($eSaleMarket)['id'], $split['groups'], TRUE) === FALSE,
			'le groupé traité compte toujours',
		);

		$this->assertEquals([], array_intersect($this->getMarketSalePayments($eSaleMarket), $split['remaining']), 'et ses ventes de caisse ne comptent pas');

		$this->assertFalse($this->acceptsPayment($this->getSaleMarketPayment($eSaleMarket, 0)), 'une vente de caisse ne se rapproche plus');

	}

	/** Rapprocher une vente de caisse ne change rien au partage, acquis par le mode : le marché reste éclaté. */
	public function testBankReconciliationKeepsTheMarketSplit(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$this->reconciliate($this->getSaleMarketPayment($eSaleMarket, 0));

		$split = $this->getSplit();

		$this->assertTrue(
			in_array($this->getGroup($eSaleMarket)['id'], $split['groups'], TRUE),
			'le groupé ne compte plus',
		);

		$this->assertEquals(
			$this->getMarketSalePayments($eSaleMarket),
			array_values(array_intersect($this->getMarketSalePayments($eSaleMarket), $split['remaining'])),
			'et les deux ventes de caisse comptent à sa place, celle qui reste à rapprocher comprise',
		);

	}

	/**
	 * Rien ne se marque : défaire le rapprochement ne ramène pas le groupé, le marché reste éclaté par
	 * son mode. C'est ce que `getSplit()` promet dans son docblock, et ce qui permet d'annuler une
	 * erreur de saisie sans rien reprendre.
	 */
	public function testUndoingTheReconciliationKeepsTheMarketSplit(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$eReconciliation = $this->reconciliate($this->getSaleMarketPayment($eSaleMarket, 0));

		ReconciliationLib::delete(ReconciliationLib::getById($eReconciliation['id']));

		$this->assertTrue(
			in_array($this->getGroup($eSaleMarket)['id'], $this->getSplit()['groups'], TRUE),
			'le groupé ne compte toujours pas',
		);

	}

	/** Le groupé d'un virement ne se rapproche jamais : ni avant qu'une vente de caisse soit prise, ni après. */
	public function testBankGroupIsRefused(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$this->assertFalse($this->acceptsPayment($this->getGroup($eSaleMarket)), 'le groupé est refusé sur un marché neuf');

		$this->reconciliate($this->getSaleMarketPayment($eSaleMarket, 0));

		$this->assertFalse($this->acceptsPayment($this->getGroup($eSaleMarket)), 'et toujours une fois une vente de caisse prise');

	}

	/**
	 * Le refus est un message, jamais un avertissement PHP. `build()` joue les étapes de `sale` après
	 * celle de `payment`, et `sale.direction` lit `priceIncludingVat` sur la vente que `sale.source`
	 * relit sur le règlement : tant que `reconcilable` ne posait la vente entière qu'après ses refus, un
	 * règlement refusé ne portait que la vente partielle de `Payment::getSelection()`, et le panneau
	 * rendait « Undefined array key "priceIncludingVat" » au lieu du message d'`Alert.u.php` (mesuré sur
	 * une structure le 22/09, mouvement 238, `payment=337945`, `source=sale`). Les quatre refus de l'étape sont
	 * rejoués, les deux du lot et les deux d'avant lui, et l'avertissement se guette par un gestionnaire
	 * d'erreur posé le temps du `build()`, la suite de tests ne comptant pas les avertissements.
	 */
	public function testTheRefusalIsAMessageNotAPhpWarning(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$eSaleMarketHandled = $this->createMarketOfTwo();
		$this->setGroupImported($eSaleMarketHandled);

		$eSaleMarketOpen = $this->createMarketOpen([self::FIRST, self::SECOND], \Clock::date());

		$eSaleDraft = $this->createSale(self::FIRST, \Clock::date(), \selling\Sale::SALE, ['preparationStatus' => \selling\Sale::DRAFT]);
		$ePaymentDraft = \payment\Payment::model()->select('id')->whereSale($eSaleDraft)->get();

		$refused = [
			'le groupé du marché éclaté' => $this->getGroup($eSaleMarket),
			'la vente de caisse dont le groupé est traité' => $this->getSaleMarketPayment($eSaleMarketHandled, 0),
			'la vente de caisse du marché encore ouvert' => $this->getSaleMarketPayment($eSaleMarketOpen, 0),
			'la vente non livrée' => $this->loadPayment($ePaymentDraft['id']),
		];

		foreach($refused as $case => $ePayment) {

			$warnings = [];

			set_error_handler(function(int $code, string $message, string $file, int $line) use(&$warnings): bool {
				$warnings[] = $message.' ('.basename($file).':'.$line.')';
				return TRUE;
			});

			// L'élément tel que la page le pose (`reconciliation.p.php`, `post_exists('payment')`) : le
			// règlement de `PaymentLib::getById()`, dont la vente n'est chargée qu'en partie, et non
			// celui de buildReconciliation(), chargé entier, qui ne montrerait pas l'avertissement.
			$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, $ePayment['amountIncludingVat'], 'Virement refusé du décor');
			$eReconciliation = new Reconciliation(['source' => Reconciliation::SALE, 'payment' => \payment\PaymentLib::getById($ePayment['id'])]);

			$fw = new \FailWatch();

			try {

				$eReconciliation->build(ReconciliationLib::getPropertiesCreate(), [
					'source' => Reconciliation::SALE,
					'cashflow' => $eCashflow['id'],
					'payment' => $ePayment['id'],
					'paymentMethod' => $this->getMethod()['id'],
					'amount' => $ePayment['amountIncludingVat'],
				]);

			} finally {
				restore_error_handler();
			}

			$this->assertTrue($fw->has('Reconciliation::payment.reconcilable'), $case.' est refusé par reconcilable');
			$this->assertFalse($fw->has('Reconciliation::sale.direction'), $case.' : aucun second message sur le sens');
			$this->assertEquals([], $warnings, $case.' : aucun avertissement PHP · '.implode(' · ', $warnings));
			$this->assertTrue($eReconciliation['sale']->offsetExists('priceIncludingVat'), $case.' : la vente posée sur le rapprochement est entière');

		}

	}

	/**
	 * Et le refus lui-même a un message. Un fail sans entrée dans `Alert.u.php` remonte un message NULL
	 * que `FailAction` n'affiche pas : le panneau refusait sans rien dire. `sale.source` n'en avait pas,
	 * ni ses voisines de `invoicing`, `cashflow` et `paymentMethod`. Le cas forge ce que le panneau ne
	 * propose jamais, `source=sale` sur une vente d'une autre structure, que
	 * `ReconciliationLib::getSaleForStructure()` ne relit pas, et lit les messages par `format()`, le
	 * chemin qu'emprunte l'action. La vente se déplace par le modèle, comme dans
	 * `ReconciliationCrossTenant` : aucun Lib ne pose une structure qui n'est pas la sienne, et la
	 * transaction de la méthode l'emporte. Elle part chez G3, un réseau que `Structure::acceptCommercialisation()`
	 * tient hors de la vente : elle y garde son numéro, que la clé unique `(structure, document)`
	 * refuserait chez une structure qui l'a déjà.
	 */
	public function testTheRefusedSaleOfAnotherStructureHasAMessage(): void {

		$eSale = $this->createSale(self::FIRST, \Clock::date(), \selling\Sale::SALE, withPayment: FALSE);

		$eStructureOther = new \structure\Structure(['id' => \structure\FixtureLib::G3]);

		\selling\Sale::model()
			->whereId($eSale['id'])
			->update(['structure' => $eStructureOther]);

		$eCashflow = $this->createBankCashflow(Cashflow::CREDIT, self::FIRST, 'Virement forgé du décor');

		$fw = new \FailWatch();

		new Reconciliation(['source' => Reconciliation::SALE])->build(ReconciliationLib::getPropertiesCreate(), [
			'source' => Reconciliation::SALE,
			'cashflow' => $eCashflow['id'],
			'sale' => $eSale['id'],
			'paymentMethod' => $this->getMethod()['id'],
			'amount' => self::FIRST,
		]);

		if($this->assertTrue($fw->has('Reconciliation::sale.source'), 'la vente d\'une autre structure est refusée par sale.source') === FALSE) {
			return;
		}

		$messages = [];

		foreach($fw->format() as [$failName, $message]) {
			$messages[$failName] = $message;
		}

		$this->assertTrue($messages['Reconciliation::sale.source'] !== NULL, 'et le refus a un message');
		$this->assertEquals([], array_keys($messages, NULL, TRUE), 'aucun refus sans message : '.implode(', ', array_keys($messages, NULL, TRUE)));

	}

	/**
	 * Le garde ne doit pas fermer le marché éclaté sur lui-même : une fois la première vente de caisse
	 * rapprochée, les suivantes se rapprochent une à une, c'est tout l'objet de l'éclatement.
	 */
	public function testASecondSaleMarketPaymentStaysReconciliable(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$this->reconciliate($this->getSaleMarketPayment($eSaleMarket, 0));

		$this->assertTrue($this->acceptsPayment($this->getSaleMarketPayment($eSaleMarket, 1)), 'la seconde vente de caisse reste rapprochable');

	}

	/**
	 * Ce que le garde refuse, le panneau ne doit pas le proposer : un échec sur un règlement qu'un
	 * écran vient d'offrir se lit comme une panne, et non comme une règle. Le groupé d'un virement
	 * n'est donc jamais proposé, ses ventes de caisse le sont à sa place.
	 */
	public function testTheListOffersTheSalesAndNotTheBankGroup(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$this->assertTrue(in_array($this->getGroup($eSaleMarket)['id'], $this->listPayments(), TRUE) === FALSE, 'le groupé n\'est pas proposé');

		$this->assertEquals(
			$this->getMarketSalePayments($eSaleMarket),
			array_values(array_intersect($this->getMarketSalePayments($eSaleMarket), $this->listPayments())),
			'ses ventes de caisse le sont',
		);

	}

	/** Et l'inverse sur un marché dont le groupé est déjà traité : ses ventes de caisse sortent de la liste. */
	public function testTheListDropsSaleMarketPaymentsOnceTheGroupIsHandled(): void {

		$eSaleMarket = $this->createMarketOfTwo();

		$paymentId = $this->getMarketSalePayments($eSaleMarket)[0];

		$this->assertTrue(in_array($paymentId, $this->listPayments(), TRUE), 'la vente de caisse est proposée tant que le groupé n\'est pas traité');

		$this->setGroupImported($eSaleMarket);

		$this->assertTrue(in_array($paymentId, $this->listPayments(), TRUE) === FALSE, 'et sort de la liste une fois le groupé en compta');

	}

}
?>

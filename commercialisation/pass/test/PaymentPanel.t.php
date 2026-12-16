<?php
namespace pass;

/**
 * Réglée en entier depuis son panneau, une souscription d'abonnement est facturée (`PassLib::invoiceOnPayment()`), et le
 * panneau de règlement de la vente ne s'ouvre plus (`\selling\Sale::acceptUpdatePayment()`). La réponse ouvre donc la
 * vente au lieu de recharger : un panneau rendu seul (adresse directe, F5) se recharge comme une couche (`ajax.js`,
 * `ajaxReload`), et sa page aurait été refusée en « can not validate acceptUpdatePayment ».
 *
 * Lancement : dev/test package=pass file=PaymentPanel
 */
class PaymentPanelTest extends PassFixtureTest {

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		// `doUpdatePaymentCollection()` signe ses lignes de l'utilisateur connecté
		$this->eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select('id')->whereEmail(\structure\FixtureLib::AUTHOR)->get());

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

	}

	public function testPaidOpensSale(): void {

		$eSale = \selling\SaleLib::getById($this->subscribe($this->createOffer())['sale']['id']);

		$action = $this->post($eSale, 10.0);

		$this->assertTrue($action instanceof \FailAction, 'le règlement partiel est refusé');
		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->empty(), 'refusée, la souscription reste sans facture');

		$action = $this->post($eSale, $eSale['priceIncludingVat']);

		$this->assertTrue(\selling\SaleLib::getById($eSale['id'])['invoice']->notEmpty(), 'réglée, la souscription est facturée');
		$this->assertTrue($action instanceof \RedirectAction, 'la réponse ouvre la vente au lieu de recharger le panneau');
		// Une réponse d'une autre classe n'a pas d'adresse à lire : le rouge de la ligne au-dessus suffit à la dire
		$url = ($action instanceof \RedirectAction) ? new \ReflectionProperty($action, 'url')->getValue($action) : NULL;
		$this->assertEquals(\selling\SaleUi::url($eSale).'?success=selling\\Sale::updatedPayment', $url, 'la réponse ouvre la vente elle-même');

	}

	/** Contrôle du contrôle : une vente ordinaire réglée garde son panneau, qui se recharge. */
	public function testOrdinaryReloads(): void {

		$eSale = $this->createSaleOrdinary();

		$this->assertTrue($this->post($eSale, $eSale['priceIncludingVat']) instanceof \ReloadAction, 'la vente ordinaire se recharge');

	}

	private function createSaleOrdinary(): \selling\Sale {

		$eSale = \selling\SaleLib::getById($this->subscribe($this->createOffer())['sale']['id']);

		// Sans le Lib : `pass` ne se retire pas d'une souscription, et la garde de ce cas ne lit que lui
		\selling\Sale::model()->update($eSale, ['pass' => NULL]);

		return \selling\SaleLib::getById($eSale['id']);

	}

	// Le formulaire des règlements tel qu'il se poste, une ligne payée, joué par l'action de la page
	private function post(\selling\Sale $eSale, float $amount): \Action {

		$eMethod = \payment\MethodLib::getForManualPayment($this->eStructure, new \selling\Customer())->first();

		$_POST = [
			'id' => $eSale['id'],
			// La seconde ligne vide sert de gabarit au navigateur
			'payment' => ['', ''],
			'method' => [$eMethod['id']],
			'status' => [\payment\Payment::PAID],
			'amountIncludingVat' => [$amount],
			'paidAt' => [\Clock::date()],
		];

		$data = new \stdClass();
		$data->e = \selling\SaleLib::getById($eSale['id']);

		// La page lie l'action à sa propre classe, où `self` ne désigne plus PaymentPageLib
		try {
			\payment\PaymentPageLib::doUpdatePaymentCollection()->call(new class {}, $data);
		} catch(\Action $action) {
			return $action;
		} finally {
			$_POST = [];
		}

		throw new \Exception('No action');

	}

}
?>

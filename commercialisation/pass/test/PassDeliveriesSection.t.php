<?php
namespace pass;

/**
 * La section « Livraisons » de la fiche d'un abonnement (`PassUi::getOne()`) ne parait que si elle a quelque chose à
 * dire (lot S4-a4) : un carnet sans livraison faite ni annulée n'a ni titre ni cadre, son nombre à livrer se lisant
 * dans « À venir ». Un carnet entamé et une offre à dates gardent leur liste, et la commande du client garde sa rangée
 * « À livrer » (`PassUi::getCountDeliveries()`).
 *
 * `getDeliveries()` rend une chaîne vide quand elle n'a rien à dire, et c'est ce que `getOne()` lit. L'absence du titre et
 * du cadre se lit en plus dans le rendu de la fiche, par décision du 2026-12-08 : sans elle, aucun test ne garde la
 * garde de `getOne()`. Les libellés des rangées se jugent dans Chrome.
 *
 * Lancement : dev/test package=pass file=PassDeliveriesSection
 */
class PassDeliveriesSectionTest extends PassFixtureTest {

	const TITLE = '<h3>Livraisons</h3>';
	const EMPTY = '<ul class="util-record-list"></ul>';

	public function testCountUntouchedHasNoSection(): void {

		$html = $this->renderRecord($this->subscribeCount(), $data);

		$this->assertEquals('', new PassUi()->getDeliveries($data->e, $data->calendar, $data->canWrite), 'les livraisons n\'ont rien à dire');
		$this->assertFalse(str_contains($html, self::TITLE), 'pas de titre « Livraisons »');
		$this->assertFalse(str_contains($html, self::EMPTY), 'pas de cadre vide');

	}

	public function testCountDoneKeepsList(): void {

		$ePass = $this->subscribeCount();

		$this->assertTrue(DeliveryLib::done($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()), 'témoin : la 1re livrée');

		$html = $this->renderRecord($ePass, $data);

		$this->assertTrue(new PassUi()->getDeliveries($data->e, $data->calendar, $data->canWrite) !== '', 'les livraisons ont à dire');
		$this->assertTrue(str_contains($html, self::TITLE), 'le titre « Livraisons »');
		$this->assertFalse(str_contains($html, self::EMPTY), 'pas de cadre vide');

	}

	public function testCountCanceledKeepsList(): void {

		$ePass = $this->subscribeCount();

		$this->assertTrue(DeliveryLib::cancel(DeliveryLib::getById($this->getDeliveries($ePass)->find(fn(Delivery $e) => $e['position'] === 1)->first()['id'])), 'témoin : la 1re annulée');

		$html = $this->renderRecord($ePass, $data);

		$this->assertTrue(new PassUi()->getDeliveries($data->e, $data->calendar, $data->canWrite) !== '', 'les livraisons ont à dire');
		$this->assertTrue(str_contains($html, self::TITLE), 'le titre « Livraisons »');
		$this->assertFalse(str_contains($html, self::EMPTY), 'pas de cadre vide');

	}

	// Une offre à dates liste chacune de ses livraisons à faire, même sans aucune faite
	public function testDatesUntouchedKeepsList(): void {

		$html = $this->renderRecord($this->subscribe($this->createOffer(), $this->getPaid(\Clock::date())), $data);

		$this->assertTrue(new PassUi()->getDeliveries($data->e, $data->calendar, $data->canWrite) !== '', 'les livraisons ont à dire');

		$this->assertTrue(str_contains($html, self::TITLE), 'le titre « Livraisons »');
		$this->assertFalse(str_contains($html, self::EMPTY), 'pas de cadre vide');

	}

	// Le client lit sur sa commande le nombre à livrer de son carnet, dans la rangée « À livrer »
	public function testCustomerKeepsToDeliver(): void {

		$ePass = $this->subscribeCount();

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline($this->getUser());

		try {
			[, $html] = $this->renderView('selling/order', '/commande/{id}', ['id' => (string)$ePass['sale']['id']]);
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		$this->assertTrue(str_contains($html, 'À livrer'), 'la rangée « À livrer »');

	}

	private function subscribeCount(): Pass {
		return $this->subscribe($this->createOffer(['type' => Offer::COUNT, 'deliveries' => 4]), ['startAt' => NULL] + $this->getPaid(\Clock::date()));
	}

	// La fiche de l'abonnement rendue par sa vraie vue pour le producteur
	private function renderRecord(Pass $ePass, ?\stdClass &$data = NULL): string {

		$eUserOnline = \user\ConnectionLib::getOnline();
		$this->setAdminOnline();

		try {
			[$data, $html] = $this->renderView('pass/pass', '/abonnement/{id}', ['id' => (string)$ePass['id']]);
			return $html;
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

}
?>

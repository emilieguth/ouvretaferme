<?php
namespace selling;

/**
 * Le ticket qu'un appareil demande par e-mail, hors ligne peut-être (chantier caisse, lot ticket-differe). L'appareil
 * garde la demande et la poste par `doTicketEmail` une fois la vente reçue, avec l'adresse tapée ou, pour le client de
 * la vente, sans adresse : le serveur lit alors celle de la fiche, qui ne passe pas par l'appareil. La réponse dit à
 * l'appareil s'il garde la demande (`keep`), la tient pour envoyée (`taken`) ou pour refusée (`refused`), et si c'est
 * l'adresse qu'il propose de corriger (`reason`).
 *
 * L'envoi lui-même passe par `MarketLib::sendTicket()`, dont le PDF réclame un navigateur qu'un test n'a pas : seules
 * les gardes et le rejeu s'éprouvent ici.
 *
 * Lancement : dev/test package=selling file=MarketDeviceTicketEmail
 */
class MarketDeviceTicketEmailTest extends MarketDeviceFixtureTest {

	const KEY = '4f8b2d16-3c5e-4a7f-9b2d-6e8f0a1c3d57';
	const KEY_OTHER = '7c2e4a68-9f1b-4d3c-8e5f-1a3b5c7d9e02';
	const KEY_UNKNOWN = '0d3f5b79-2a4c-4e6d-9f7a-1b3c5d7e9f13';

	const SELLER = 'decor.f1.planning@example.org';

	const EMAIL = 'zztest.ticket.differe@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	protected function openMarket(): array {

		$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING]);
		$eMarketDevice = $this->takeService($eSaleMarket, self::KEY);

		return [$eSaleMarket, $eMarketDevice];

	}

	protected function getInput(int $sequence, array $input = []): array {

		return $input + [
			'key' => self::KEY,
			'pending' => 0,
			'marketSequence' => $sequence,
			'marketChainHash' => NULL,
			'soldAt' => \Clock::date().' 11:00:00',
		];

	}

	protected function postSale(Sale $eSaleMarket, array $sale): void {

		$action = $this->executePage('doSend', [
			'market' => $eSaleMarket['id'],
			'sale' => json_encode($this->seal($eSaleMarket, $sale)),
		], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, 'doSend rend sa réponse : '.get_class($action));

	}

	/**
	 * `doTicketEmail` posté comme l'appareil le poste, rendu par sa vue, ou l'action levée par la route. Rien ne doit
	 * sortir devant la réponse, que l'appareil lit en JSON.
	 */
	protected function postTicketEmail(Sale $eSaleMarket, array $input, \user\User $eUser): array|\Action {

		$input += [
			'market' => $eSaleMarket['id'],
			'key' => self::KEY,
			'sequence' => 1,
			'requestedAt' => '1762430400000',
		];

		ob_start();

		try {
			$action = $this->executePage('doTicketEmail', $input, $eUser);
			$response = ($action instanceof \ViewAction) ? $this->renderAct('doTicketEmail', $action) : $action;
		} finally {
			$output = ob_get_clean();
		}

		$this->assertEquals('', $output, 'doTicketEmail ne sort rien devant sa réponse');

		return $response;

	}


	protected function countEmails(): int {
		return \mail\Email::model()->whereStructure($this->eStructure)->count();
	}

	/**
	 * Chaque refus rend sa réponse sans bandeau, la demande partant sans geste du vendeur, et n'écrit rien : ni e-mail,
	 * ni fermeture de la vente. Un refus qui tient à l'adresse le dit, l'appareil proposant alors de la corriger ; un
	 * refus qui tient au compte (session perdue, service d'un autre) garde la demande.
	 */
	public function testTicketEmailGuards(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$eCustomer = $this->createCustomerIndividual(['email' => NULL]);

		$this->postSale($eSaleMarket, $this->getInput(1));
		$this->postSale($eSaleMarket, $this->getInput(2, ['customer' => $eCustomer['id']]));

		$this->takeService($eSaleMarket, self::KEY_OTHER, NULL, \user\UserLib::getByEmail(self::SELLER));

		$emails = $this->countEmails();

		$response = $this->postTicketEmail($eSaleMarket, ['email' => self::EMAIL], new \user\User());

		$this->assertEquals(['verdict' => 'keep', 'reason' => NULL, 'disconnected' => TRUE, 'denied' => FALSE], $response, 'une session perdue garde la demande');

		$response = $this->postTicketEmail($eSaleMarket, ['email' => self::EMAIL], \user\UserLib::getByEmail(self::SELLER));

		$this->assertEquals(['verdict' => 'keep', 'reason' => NULL, 'disconnected' => FALSE, 'denied' => TRUE], $response, 'un membre qui n\'écrit pas dans la caisse garde la demande, et l\'appareil lit le rôle retiré');

		$cases = [
			'le service d\'un autre compte' => [['key' => self::KEY_OTHER, 'email' => self::EMAIL], 'MarketDevice::owner', 'keep', NULL],
			'une clé invalide' => [['key' => 'pas une clé', 'email' => self::EMAIL], 'MarketDevice::key.check', 'refused', NULL],
			'une clé sans service' => [['key' => self::KEY_UNKNOWN, 'email' => self::EMAIL], 'MarketDevice::service.required', 'refused', NULL],
			'un numéro invalide' => [['sequence' => 'abc', 'email' => self::EMAIL], 'Sale::marketSequence.check', 'refused', NULL],
			'un numéro inconnu' => [['sequence' => 99, 'email' => self::EMAIL], 'MarketDevice::ticketUnknown', 'refused', NULL],
			'une adresse fausse' => [['email' => 'zztest.ticket@example'], 'Sale::ticket.email', 'refused', 'email'],
			'aucune adresse' => [[], 'Sale::ticket.email', 'refused', 'email'],
			'le client d\'une vente anonyme' => [['customer' => '1'], 'Sale::ticket.email', 'refused', 'email'],
			'le client d\'une fiche sans adresse' => [['sequence' => 2, 'customer' => '1'], 'Sale::ticket.email', 'refused', 'email'],
			'une demande sans heure' => [['email' => self::EMAIL, 'requestedAt' => ''], 'MarketDevice::ticketEmailRequest', 'refused', NULL],
			'une heure en texte' => [['email' => self::EMAIL, 'requestedAt' => '12h05'], 'MarketDevice::ticketEmailRequest', 'refused', NULL],
		];

		foreach($cases as $case => [$input, $fail, $verdict, $reason]) {

			$fw = new \FailWatch();

			$response = $this->postTicketEmail($eSaleMarket, $input, $this->getAdmin());

			$this->assertTrue(is_array($response), $case.' : la réponse est rendue, sans bandeau');
			$this->assertTrue($fw->has($fail), $case.' : '.json_encode($fw->get()));
			$this->assertEquals(['verdict' => $verdict, 'reason' => $reason, 'disconnected' => FALSE, 'denied' => FALSE], $response, $case);

		}

		$this->assertEquals($emails, $this->countEmails(), 'aucun refus n\'envoie d\'e-mail');
		$this->assertFalse($this->getByMarketSequence($eMarketDevice, 1)['closed'], 'ni ne ferme la vente');
		$this->assertFalse($this->getByMarketSequence($eMarketDevice, 2)['closed']);

	}

	/** Une vente annulée sur le serveur ne part plus par e-mail, et l'appareil oublie la demande. */
	public function testCanceledSaleRefusesTheTicketEmail(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$this->postSale($eSaleMarket, $this->getInput(1));

		$this->assertTrue(SaleLib::updatePreparationStatus($this->getByMarketSequence($eMarketDevice, 1), Sale::CANCELED));

		$fw = new \FailWatch();

		$response = $this->postTicketEmail($eSaleMarket, ['email' => self::EMAIL], $this->getAdmin());

		$this->assertTrue($fw->has('MarketDevice::ticketEmailRefused'), json_encode($fw->get()));
		$this->assertEquals(['verdict' => 'refused', 'reason' => NULL, 'disconnected' => FALSE, 'denied' => FALSE], $response);

	}

	/**
	 * Une demande déjà envoyée, que l'appareil rejoue faute d'avoir lu la réponse, est prise sans second e-mail :
	 * elle se reconnait à la vente et à l'heure de la demande (MarketLib::sendTicketOnce()). Une autre heure est une
	 * autre demande, que le client a pu faire après avoir corrigé son adresse.
	 */
	public function testReplayedRequestSendsNoSecondEmail(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$this->postSale($eSaleMarket, $this->getInput(1));

		$eSale = $this->getByMarketSequence($eMarketDevice, 1);

		$sentKey = 'selling-market-ticket-email-'.$eSale['id'].'-'.MarketLib::TICKET_DEVICE.'-1762430400000';

		// La clé que pose un premier envoi réussi : l'envoi lui-même réclame le PDF, qu'un test ne rend pas
		\Cache::redis()->set($sentKey, 1, 60);

		try {

			$emails = $this->countEmails();

			$response = $this->postTicketEmail($eSaleMarket, ['email' => self::EMAIL], $this->getAdmin());

			$this->assertEquals(['verdict' => 'taken', 'reason' => NULL, 'disconnected' => FALSE, 'denied' => FALSE], $response, 'le rejeu est pris');
			$this->assertEquals($emails, $this->countEmails(), 'sans second e-mail');
			$this->assertFalse($this->getByMarketSequence($eMarketDevice, 1)['closed'], 'ni nouvelle écriture');

			$fw = new \FailWatch();

			$response = $this->postTicketEmail($eSaleMarket, ['email' => 'zztest.ticket@example', 'requestedAt' => '1762430500000'], $this->getAdmin());

			$this->assertEquals('refused', $response['verdict'], 'une autre heure est une autre demande, gardée comme la première');
			$this->assertTrue($fw->has('Sale::ticket.email'));

		} finally {
			\Cache::redis()->delete($sentKey);
		}

		$this->assertEquals($eSale['id'], $this->getByMarketSequence($eMarketDevice, 1)['id']);

	}

	/**
	 * Un ticket parti par e-mail se relit sur la vente : l'appareil oublie la demande une fois la vente reçue et
	 * l'envoi pris, et la vente rouverte depuis le serveur dit encore que le ticket est parti, sans l'adresse. Signalé
	 * le 06/11, la ligne disparaissait après réouverture. L'envoi part ici sans son PDF, qu'un test ne rend pas.
	 */
	public function testSentTicketIsReadOnTheSale(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$this->postSale($eSaleMarket, $this->getInput(1));

		$eSale = $this->getByMarketSequence($eMarketDevice, 1);

		$this->assertTrue(HistoryLib::getTicketSentBySale($eSale)->empty(), 'aucun envoi avant');

		$this->assertTrue(MarketLib::sendTicketContent(SaleLib::getById($eSale['id']), self::EMAIL, NULL), 'le ticket part');

		$eSaleShown = Sale::model()
			->select(Sale::getSelection() + ['cPayment' => \payment\PaymentTransactionLib::delegateBySale()])
			->whereId($eSale['id'])
			->get();

		MarketLib::applyReplace($eSaleShown, TRUE);

		$this->assertTrue($eSaleShown['eHistoryTicketSent']->notEmpty(), 'la vente rouverte porte son envoi');
		$this->assertTrue($eSaleShown['eHistoryTicketSent']['date'] !== NULL, 'avec son heure');

	}

	/**
	 * La grille d'un client dit à l'appareil si sa fiche porte une adresse, sans la lui donner : le panneau propose
	 * alors d'envoyer au client, et le serveur lit l'adresse au moment de l'envoi.
	 */
	public function testGridSaysWhetherTheCustomerHasAnEmail(): void {

		[$eSaleMarket] = $this->openMarket();

		$eCustomerWith = $this->createCustomerIndividual(['email' => self::EMAIL]);
		$eCustomerWithout = $this->createCustomerIndividual(['email' => NULL]);

		foreach([[$eCustomerWith, TRUE], [$eCustomerWithout, FALSE]] as [$eCustomer, $expected]) {

			$action = $this->executePage('grid', [
				'market' => $eSaleMarket['id'],
				'customer' => $eCustomer['id'],
			], $this->getAdmin(), 'GET');

			$this->assertTrue($action instanceof \ViewAction, get_class($action));

			$output = $this->renderAct('grid', $action);

			$this->assertEquals($expected, $output['customerEmail']);
			$this->assertFalse(str_contains(json_encode($output), self::EMAIL), 'l\'adresse ne part pas vers l\'appareil');

			// Lot caisse-sans-remontage : la vente en cours reprend le nom d'une fiche modifiée depuis la caisse
			$this->assertEquals(\selling\CustomerLib::getById($eCustomer['id'])['name'], $output['customerName'], 'la grille porte le nom du client');

		}

	}

	protected function getByMarketSequence(MarketDevice $eMarketDevice, int $sequence): Sale {
		return MarketLib::getByMarketSequence($eMarketDevice, $sequence);
	}

}
?>

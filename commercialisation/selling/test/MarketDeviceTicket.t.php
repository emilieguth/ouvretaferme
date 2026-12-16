<?php
namespace selling;

/**
 * Le ticket qu'un appareil imprime hors ligne (chantier caisse, lot L5a). L'appareil scelle un acte à part de la vente,
 * `{action: 'ticket', key, sequence}`, qu'il joint à l'envoi sous `ticketSeal` ou envoie après coup par `doTicket`.
 * L'acte est à sens unique : il ferme la vente, comme la première impression en ligne, et rien ne la rouvre. Une
 * vente mise de côté garde l'acte, et sa reprise nait fermée.
 *
 * Les routes sont jouées par le routeur, au nom du compte posé en ligne, comme l'appareil les poste : la vente en json
 * dans le champ `sale`, l'acte en champs de formulaire.
 *
 * Lancement : dev/test package=selling file=MarketDeviceTicket
 */
class MarketDeviceTicketTest extends MarketDeviceFixtureTest {

	const KEY = '3e7a9c15-2b4d-4f6e-8a1c-5d7e9f0b2c46';
	const KEY_OTHER = '6b1d3f57-8e9a-4c2b-9d4e-7f1a3c5e7b98';
	const KEY_UNKNOWN = '9c2e4a68-1f3b-4d5c-8e6f-0a2b4c6d8e1f';

	const SELLER = 'decor.f1.planning@example.org';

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

	/** L'acte que l'appareil du décor scelle pour la vente `$sequence` de son service. */
	protected function sealTicket(MarketDevice $eMarketDevice, int $sequence): string {
		return MarketDeviceLib::sealTicket($this->getSecret($eMarketDevice['key']), $eMarketDevice, $sequence);
	}

	/** `$route` postée avec la vente en json, et rendue par sa vue, sous la forme que l'appareil reçoit. */
	protected function postSale(string $route, Sale $eSaleMarket, array $sale): array {

		$action = $this->executePage($route, [
			'market' => $eSaleMarket['id'],
			'sale' => json_encode($sale),
		], $this->getAdmin());

		$this->assertTrue($action instanceof \ViewAction, $route.' rend toujours sa réponse : '.get_class($action));

		return $this->renderAct($route, $action);

	}

	/**
	 * `doTicket` posté comme l'appareil le poste. Rend la réponse de la vue, ou l'action levée par la route. Rien ne
	 * doit sortir pendant la route : l'appareil lit la réponse en JSON, et une sortie devant lui, une erreur affichée
	 * en dev par exemple, lui ferait garder l'acte et bloquer le suivant.
	 */
	protected function postTicket(Sale $eSaleMarket, string $key, int|string $sequence, ?string $seal, \user\User $eUser = new \user\User()): array|\Action {

		$input = [
			'market' => $eSaleMarket['id'],
			'key' => $key,
			'sequence' => $sequence,
		];

		if($seal !== NULL) {
			$input['ticketSeal'] = $seal;
		}

		ob_start();

		try {
			$action = $this->executePage('doTicket', $input, $eUser);
			$response = ($action instanceof \ViewAction) ? $this->renderAct('doTicket', $action) : $action;
		} finally {
			$output = ob_get_clean();
		}

		$this->assertEquals('', $output, 'doTicket ne sort rien devant sa réponse');

		return $response;

	}


	protected function getSale(int $id): Sale {
		return SaleLib::getById($id);
	}

	protected function getSaleBySequence(MarketDevice $eMarketDevice, int $sequence): Sale {
		return MarketLib::getByMarketSequence($eMarketDevice, $sequence);
	}

	protected function getSetAsides(Sale $eSaleMarket): \Collection {

		return MarketDeviceSetAside::model()
			->select(MarketDeviceSetAside::getSelection())
			->whereMarket($eSaleMarket)
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	protected function countAlerts(Sale $eSaleMarket): int {
		return MarketDeviceAlert::model()->whereMarket($eSaleMarket)->count();
	}

	protected function resume(MarketDeviceSetAside $e): Sale {

		$fw = new \FailWatch();

		$eSale = MarketLib::resumeFromMarket(new MarketDeviceSetAside(['id' => $e['id']]), $this->getAdmin());

		$this->assertTrue($fw->ok(), 'la reprise est faite : '.json_encode($fw->get()));

		return $eSale;

	}

	/**
	 * La première impression en ligne d'une vente, `doCloseTicket` puis `printTicket`, et ce que l'écran en ligne
	 * imprime : vrai pour un duplicata. Le drapeau d'original que pose `doCloseTicket` est relu entre les deux. Avec
	 * `$closedAt`, l'horloge est figée à cette heure pour la fermeture, puis `$delay` secondes plus tard pour l'impression.
	 */
	protected function printOnline(Sale $eSale, ?string $closedAt = NULL, int $delay = 0): array {

		if($closedAt !== NULL) {
			$this->setClock($closedAt);
		}

		$this->executePage('doCloseTicket', ['id' => $eSale['id']], $this->getAdmin(), 'POST', 'selling/market');

		$original = \session\SessionLib::exists('sellingTicketOriginal-'.$eSale['id']);

		if($closedAt !== NULL) {
			$this->setClock(date('Y-m-d H:i:s', \Clock::shift('+'.$delay.' seconds')));
		}

		$action = $this->executePage('printTicket', ['id' => $eSale['id']], $this->getAdmin(), 'GET', 'selling/market');

		$this->assertTrue($action instanceof \ViewAction, 'printTicket rend le ticket : '.get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return [$data->isDuplicate, $original];

	}

	/** Les signatures de la vente se recalculent : `SaleLib::controlSignatures()` marque d'une étoile celle qui ne le fait plus. */
	protected function assertSaleSignature(Sale $eSale, string $case): void {

		ob_start();
		SaleLib::controlSignatures($this->eStructure, $eSale);
		$output = ob_get_clean();

		$this->assertFalse(str_contains($output, '*'), $case.' : la signature de la vente se recalcule : '.$output);

	}

	protected function assertSetAsideSignatures(string $case): void {
		$this->assertEquals([], MarketDeviceSetAsideLib::controlSignatures($this->eStructure), $case.' : les mises de côté gardent leur signature');
	}

	/**
	 * Sens unique, fermeture : la vente envoyée sans acte est reçue ouverte ; le même corps renvoyé avec l'acte est un
	 * renvoi, sans alerte ni mise de côté, et la ferme.
	 */
	public function testTicketClosesTheReplayedSale(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$input = $this->seal($eSaleMarket, $this->getInput(1));

		$response = $this->postSale('doSend', $eSaleMarket, $input);

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertFalse($response['ticket'], 'sans acte');
		$this->assertFalse($this->getSale($response['sale'])['closed']);

		$response = $this->postSale('doSend', $eSaleMarket, $input + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertTrue($response['ticket']);

		$eSale = $this->getSale($response['sale']);

		$this->assertTrue($eSale['closed'], 'l\'acte ferme la vente reçue');
		$this->assertEquals(0, $this->countAlerts($eSaleMarket), 'le corps n\'a pas changé : aucune alerte');
		$this->assertEquals(0, $this->getSetAsides($eSaleMarket)->count(), 'ni mise de côté');
		$this->assertSaleSignature($eSale, 'fermeture');

	}

	/** Sens unique, rien ne rouvre : la vente envoyée avec l'acte, renvoyée sans, reste fermée. */
	public function testNothingReopensTheSale(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$input = $this->seal($eSaleMarket, $this->getInput(1));

		$response = $this->postSale('doSend', $eSaleMarket, $input + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertTrue($response['ticket']);
		$this->assertTrue($this->getSale($response['sale'])['closed']);

		$response = $this->postSale('doSend', $eSaleMarket, $input);

		$this->assertEquals('received', $response['verdict'], 'un renvoi');
		$this->assertFalse($response['ticket']);
		$this->assertTrue($this->getSale($response['sale'])['closed'], 'un corps sans acte ne rouvre rien');

	}

	/**
	 * Une vente reçue avec l'acte s'imprime en ligne en duplicata : `doCloseTicket` ne pose pas le drapeau d'original
	 * sur une vente déjà fermée, et elle ne s'annule plus. Une vente reçue sans acte s'imprime en original, le témoin.
	 */
	public function testTicketPrintsADuplicateOnline(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)) + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);
		$eSale = $this->getSale($response['sale']);

		[$isDuplicate, $original] = $this->printOnline($eSale);

		$this->assertTrue($isDuplicate, 'le ticket en ligne est un duplicata');
		$this->assertFalse($original, 'aucun drapeau d\'original');
		$this->assertFalse($this->getSale($eSale['id'])->acceptStatusCanceled(), 'la vente ne s\'annule plus');

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2)));

		[$isDuplicate] = $this->printOnline($this->getSale($response['sale']));

		$this->assertFalse($isDuplicate, 'témoin : sa première impression en ligne est un original');

	}

	/**
	 * Le drapeau d'original n'est honoré que dans le délai d'envoi de l'appareil : passé ce délai, l'appareil qui a
	 * demandé la fermeture a imprimé le sien, et l'impression en ligne qui arrive ensuite dans le même navigateur est
	 * un duplicata. Le drapeau est consommé dans les deux cas.
	 */
	public function testOriginalExpiresWithTheSendTimeout(): void {

		[$eSaleMarket] = $this->openMarket();

		$closedAt = \Clock::date().' 10:00:00';

		$cases = [
			'dans le délai' => [1, MarketDeviceLib::SEND_TIMEOUT, FALSE],
			'passé le délai' => [2, MarketDeviceLib::SEND_TIMEOUT + 1, TRUE],
		];

		foreach($cases as $case => [$sequence, $delay, $isDuplicateExpected]) {

			$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput($sequence)));

			[$isDuplicate, $original] = $this->printOnline($this->getSale($response['sale']), $closedAt, $delay);

			$this->assertTrue($original, $case.' : doCloseTicket pose le drapeau d\'original');
			$this->assertEquals($isDuplicateExpected, $isDuplicate, $case.' : '.($isDuplicateExpected ? 'duplicata' : 'original'));
			$this->assertFalse(\session\SessionLib::exists('sellingTicketOriginal-'.$response['sale']), $case.' : le drapeau est consommé');

		}

	}

	/**
	 * Un acte faux joint à l'envoi ne change pas le verdict : la vente est reçue, ouverte. Par `doTicket`, il est
	 * refusé sans rien écrire, et un numéro inconnu sous un acte faux rend le même refus : sans le secret, rien ne dit
	 * si un numéro existe.
	 */
	public function testFalseTicketWritesNothing(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$sealFalse = hash_hmac('sha256', 'autre chose', $this->getSecret(self::KEY));

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)) + ['ticketSeal' => $sealFalse]);

		$this->assertEquals('received', $response['verdict'], 'l\'acte faux ne change pas le verdict');
		$this->assertFalse($response['ticket']);
		$this->assertFalse($this->getSale($response['sale'])['closed']);

		$cases = [
			'un acte faux' => [1, $sealFalse],
			'un acte qui n\'est pas une chaîne' => [1, NULL],
			'un numéro inconnu sous un acte faux' => [99, $sealFalse],
		];

		foreach($cases as $case => [$sequence, $seal]) {

			$fw = new \FailWatch();

			$response = $this->postTicket($eSaleMarket, self::KEY, $sequence, $seal, $this->getAdmin());

			$this->assertEquals('refused', $response['verdict'] ?? NULL, $case.' : refusé');
			$this->assertTrue($fw->has('MarketDevice::ticketSeal'), $case.' : '.json_encode($fw->get()));
			$this->assertFalse($fw->has('MarketDevice::ticketUnknown'), $case.' : le numéro ne se dévoile pas');

		}

		$this->assertFalse($this->getSaleBySequence($eMarketDevice, 1)['closed'], 'rien n\'est écrit');

	}

	/**
	 * L'acte d'une vente ne vaut pas pour une autre : celui de N joint à l'envoi de N+1, ou posté pour N+1, et celui
	 * d'un autre service du même vendeur, sont refusés.
	 */
	public function testTicketDoesNotMove(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();
		$eMarketDeviceOther = $this->takeService($eSaleMarket, self::KEY_OTHER);

		$this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2)) + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);

		$this->assertEquals('received', $response['verdict']);
		$this->assertFalse($response['ticket'], 'l\'acte de N joint à N+1');
		$this->assertFalse($this->getSale($response['sale'])['closed']);

		$cases = [
			'l\'acte de N posté pour N+1' => [self::KEY, 2, $this->sealTicket($eMarketDevice, 1), 'MarketDevice::ticketSeal'],
			'l\'acte d\'un autre service, posté sous cette clé' => [self::KEY, 1, $this->sealTicket($eMarketDeviceOther, 1), 'MarketDevice::ticketSeal'],
			'l\'acte d\'un autre service, posté sous la sienne' => [self::KEY_OTHER, 1, $this->sealTicket($eMarketDeviceOther, 1), 'MarketDevice::ticketUnknown'],
		];

		foreach($cases as $case => [$key, $sequence, $seal, $fail]) {

			$fw = new \FailWatch();

			$response = $this->postTicket($eSaleMarket, $key, $sequence, $seal, $this->getAdmin());

			$this->assertEquals('refused', $response['verdict'] ?? NULL, $case.' : refusé');
			$this->assertTrue($fw->has($fail), $case.' : '.json_encode($fw->get()));

		}

		$this->assertFalse($this->getSaleBySequence($eMarketDevice, 1)['closed'], 'N reste ouverte');
		$this->assertFalse($this->getSaleBySequence($eMarketDevice, 2)['closed'], 'N+1 reste ouverte');

	}

	/**
	 * Les gardes de `doTicket` : la session, le service, son preneur, le numéro et son sceau. Un marché clos et un
	 * service rendu acceptent l'acte, qui ne fait que fermer.
	 */
	public function testTicketGuards(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));
		$this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2)));

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), new \user\User());

		$this->assertTrue(is_array($response), 'une session perdue rend sa réponse, sans bandeau');
		$this->assertTrue($response['disconnected']);
		$this->assertEquals('keep', $response['verdict'], 'une session perdue garde l\'acte');
		$this->assertFalse($response['ticket']);

		$logs = $this->countTicketRefusedLogs();

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), \user\UserLib::getByEmail(self::SELLER));

		$this->assertEquals(['verdict' => 'keep', 'ticket' => FALSE, 'disconnected' => FALSE, 'denied' => TRUE], $response, 'un membre qui n\'écrit pas dans la caisse garde l\'acte, et l\'appareil lit le rôle retiré');
		$this->assertEquals($logs, $this->countTicketRefusedLogs(), 'le rôle retiré ne journalise rien');

		// Le service d'un autre vendeur, pris sous sa clé : l'acte posté au nom de l'administrateur n'est pas le sien
		$this->takeService($eSaleMarket, self::KEY_OTHER, NULL, \user\UserLib::getByEmail(self::SELLER));

		$cases = [
			'le service d\'un autre vendeur' => [self::KEY_OTHER, 1, $this->getAdmin(), 'MarketDevice::owner', 'keep'],
			'une clé sans service' => [self::KEY_UNKNOWN, 1, $this->getAdmin(), 'MarketDevice::service.required', 'refused'],
			'un numéro invalide' => [self::KEY, 0, $this->getAdmin(), 'Sale::marketSequence.check', 'refused'],
			'un numéro inconnu' => [self::KEY, 99, $this->getAdmin(), 'MarketDevice::ticketUnknown', 'refused'],
		];

		foreach($cases as $case => [$key, $sequence, $eUser, $fail, $verdict]) {

			$fw = new \FailWatch();

			$response = $this->postTicket($eSaleMarket, $key, $sequence, $this->sealTicket(new MarketDevice(['key' => $key]), $sequence), $eUser);

			$this->assertEquals($verdict, $response['verdict'] ?? NULL, $case.' : '.json_encode($response));
			$this->assertTrue($fw->has($fail), $case.' : '.json_encode($fw->get()));

		}

		$this->assertFalse($this->getSaleBySequence($eMarketDevice, 1)['closed'], 'aucun refus n\'écrit');

		$this->returnService($eMarketDevice, 2);

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], 'un service rendu accepte l\'acte');
		$this->assertTrue($this->getSaleBySequence($eMarketDevice, 1)['closed']);

		$close = $this->closeFromApi($eSaleMarket);

		$this->assertEquals(200, $close['status'], json_encode($close['body']));

		$response = $this->postTicket($eSaleMarket, self::KEY, 2, $this->sealTicket($eMarketDevice, 2), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], 'un marché clos accepte l\'acte');
		$this->assertTrue($this->getSaleBySequence($eMarketDevice, 2)['closed']);

		$response = $this->postTicket($eSaleMarket, self::KEY, 2, $this->sealTicket($eMarketDevice, 2), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], 'un acte renvoyé rend vrai sans rien écrire');

	}

	/**
	 * Le verdict de `doTicket` (lot R7), seul ce que l'appareil lit : `refused` pour les seuls refus que le même acte
	 * rejoué rendrait toujours, chacun avec sa ligne au journal de la structure, qui porte la clé postée puisque le
	 * numéro de vente est propre à chaque poste, l'appareil oubliant alors l'acte ; `keep` pour tout
	 * autre refus, le service d'un autre compte compris, sans journal ; `taken` pour un acte pris. Aucun ne rend le
	 * bandeau, l'acte partant sans geste du vendeur, et `ticket` reste pour le script d'un appareil d'avant R7.
	 */
	public function testTicketVerdicts(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$this->takeService($eSaleMarket, self::KEY_OTHER, NULL, \user\UserLib::getByEmail(self::SELLER));

		$sealFalse = hash_hmac('sha256', 'autre chose', $this->getSecret(self::KEY));

		$cases = [
			'une clé invalide' => ['pas une clé', 1, 'acte', 'MarketDevice::key.check', 'refused'],
			'un numéro invalide' => [self::KEY, 'abc', 'acte', 'Sale::marketSequence.check', 'refused'],
			'une clé sans service' => [self::KEY_UNKNOWN, 1, 'acte', 'MarketDevice::service.required', 'refused'],
			'un sceau faux' => [self::KEY, 1, $sealFalse, 'MarketDevice::ticketSeal', 'refused'],
			'un numéro inconnu' => [self::KEY, 99, $this->sealTicket($eMarketDevice, 99), 'MarketDevice::ticketUnknown', 'refused'],
			'le service d\'un autre compte' => [self::KEY_OTHER, 1, 'acte', 'MarketDevice::owner', 'keep'],
		];

		foreach($cases as $case => [$key, $sequence, $seal, $fail, $verdict]) {

			$fw = new \FailWatch();

			$logs = $this->countTicketRefusedLogs();

			$response = $this->postTicket($eSaleMarket, $key, $sequence, $seal, $this->getAdmin());

			$this->assertTrue(is_array($response), $case.' : la réponse est rendue, sans bandeau');
			$this->assertTrue($fw->has($fail), $case.' : '.json_encode($fw->get()));
			$this->assertEquals(['verdict' => $verdict, 'ticket' => FALSE, 'disconnected' => FALSE, 'denied' => FALSE], $response, $case);

			if($verdict === 'refused') {

				$this->assertEquals($logs + 1, $this->countTicketRefusedLogs(), $case.' : une ligne de journal');

				// La colonne json rend ses clés dans l'ordre où MySQL les range, pas dans celui de l'écriture
				$logData = $this->getLastTicketRefusedLog()['data'];
				ksort($logData);

				$this->assertEquals([
					'fail' => 'selling\\'.$fail,
					'key' => $key,
					'market' => $eSaleMarket['id'],
					'sequence' => (int)$sequence,
				], $logData, $case.' : la ligne porte le marché, la clé et le numéro postés, et le refus');

			} else {
				$this->assertEquals($logs, $this->countTicketRefusedLogs(), $case.' : rien au journal');
			}

		}

		$this->assertFalse($this->getSaleBySequence($eMarketDevice, 1)['closed'], 'aucun refus n\'écrit');

		$logs = $this->countTicketRefusedLogs();

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), $this->getAdmin());

		$this->assertEquals(['verdict' => 'taken', 'ticket' => TRUE, 'disconnected' => FALSE, 'denied' => FALSE], $response, 'un acte pris');
		$this->assertEquals($logs, $this->countTicketRefusedLogs(), 'un acte pris ne journalise rien');

	}

	protected function countTicketRefusedLogs(): int {

		return \securing\Log::model()
			->whereEvent(\securing\LogSetting::EVENT_SELLING_MARKET_DEVICE_TICKET_REFUSED)
			->count();

	}

	protected function getLastTicketRefusedLog(): \securing\Log {

		return \securing\Log::model()
			->select(['data'])
			->whereEvent(\securing\LogSetting::EVENT_SELLING_MARKET_DEVICE_TICKET_REFUSED)
			->sort(['id' => SORT_DESC])
			->get();

	}

	/**
	 * Une vente mise de côté garde l'acte reçu par `doTicket`, et sa reprise nait fermée, imprimée en duplicata. La
	 * donnée signée de la mise de côté ne change pas. Une mise de côté déjà reprise fait fermer la vente reprise.
	 */
	public function testSetAsideKeepsTheTicket(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();
		$this->returnService($eMarketDevice, 0);

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));

		$eMarketDeviceSetAside = $this->getSetAsides($eSaleMarket)->first();
		$signature = MarketDeviceSetAsideLib::getSignatureData($eMarketDeviceSetAside);

		$this->assertFalse($eMarketDeviceSetAside['ticket']);

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], json_encode($response));

		$eMarketDeviceSetAside = $this->getSetAsides($eSaleMarket)->first();

		$this->assertTrue($eMarketDeviceSetAside['ticket'], 'la mise de côté garde l\'acte');
		$this->assertEquals($signature, MarketDeviceSetAsideLib::getSignatureData($eMarketDeviceSetAside), 'la donnée signée ne change pas');
		$this->assertSetAsideSignatures('acte');

		$eSale = $this->getSale($this->resume($eMarketDeviceSetAside)['id']);

		$this->assertTrue($eSale['closed'], 'la reprise nait fermée');
		$this->assertSaleSignature($eSale, 'reprise fermée');
		$this->assertSetAsideSignatures('reprise');

		[$isDuplicate] = $this->printOnline($eSale);

		$this->assertTrue($isDuplicate, 'la vente reprise s\'imprime en duplicata');

		// Une autre vente mise de côté, reprise avant que l'acte n'arrive
		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2)));

		$this->assertEquals('setAside', $response['verdict']);

		$eSaleResumed = $this->resume($this->getSetAsides($eSaleMarket)->last());

		$this->assertFalse($this->getSale($eSaleResumed['id'])['closed'], 'reprise sans acte : ouverte');

		$response = $this->postTicket($eSaleMarket, self::KEY, 2, $this->sealTicket($eMarketDevice, 2), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], json_encode($response));
		$this->assertTrue($this->getSale($eSaleResumed['id'])['closed'], 'l\'acte ferme la vente reprise');

	}

	/** L'acte joint à la mise de côté d'une vente refusée se garde de même, et la reprise nait fermée. */
	public function testSetAsideRefusedKeepsTheTicket(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		// Sans SaleLib::update() ni build() : le test pose directement l'état qu'il éprouve, un marché ni en vente ni
		// fini, sans rejouer les gestes qui y mènent
		Sale::model()->update($eSaleMarket, ['preparationStatus' => Sale::CONFIRMED]);

		$input = $this->seal($eSaleMarket, $this->getInput(1));

		$response = $this->postSale('doSend', $eSaleMarket, $input + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);

		$this->assertEquals('show', $response['verdict'], json_encode($response));
		$this->assertFalse($response['ticket'], 'une vente refusée ne reçoit pas d\'acte');

		$response = $this->postSale('doSetAsideRefused', $eSaleMarket, $input + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertTrue($response['ticket']);

		$eMarketDeviceSetAside = $this->getSetAsides($eSaleMarket)->first();

		$this->assertTrue($eMarketDeviceSetAside['ticket']);

		// Sans SaleLib::update() ni build() : le test rouvre directement la vente du marché pour la reprise, sans
		// rejouer les gestes qui y mènent, que d'autres paquets éprouvent
		Sale::model()->update($eSaleMarket, ['preparationStatus' => Sale::SELLING]);

		$this->assertTrue($this->getSale($this->resume($eMarketDeviceSetAside)['id'])['closed'], 'la reprise nait fermée');

	}

	/**
	 * Sous SEQUENCE_REUSED, l'acte joint à l'envoi va à la seconde vente, mise de côté, celle de l'envoi. Par
	 * `doTicket`, l'acte vise tout ce que l'appareil a envoyé sous ce numéro : la vente reçue et la mise de côté.
	 */
	public function testSequenceReusedTicket(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1, ['soldAt' => \Clock::date().' 11:05:00'])) + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertTrue($response['ticket']);
		$this->assertEquals(MarketDeviceSetAside::SEQUENCE_REUSED, $this->getSetAsides($eSaleMarket)->first()['reason']);
		$this->assertTrue($this->getSetAsides($eSaleMarket)->first()['ticket'], 'l\'acte joint va à la mise de côté');
		$this->assertFalse($this->getSaleBySequence($eMarketDevice, 1)['closed'], 'et pas à la vente reçue');

		$this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2)));
		$this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(2, ['soldAt' => \Clock::date().' 11:10:00'])));

		$response = $this->postTicket($eSaleMarket, self::KEY, 2, $this->sealTicket($eMarketDevice, 2), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], json_encode($response));
		$this->assertTrue($this->getSaleBySequence($eMarketDevice, 2)['closed'], 'doTicket ferme la vente reçue');
		$this->assertTrue($this->getSetAsides($eSaleMarket)->last()['ticket'], 'et marque la mise de côté');

	}

	/**
	 * Une exception pendant l'acte joint à l'envoi rend `ticket: false` sans interrompre la réponse : la vente reçue
	 * quitte la file, et l'acte repartira par doTicket. L'acte vise ici une vente que l'envoi n'a pas pu produire,
	 * absente de la base : ticketFromMarket() la relit vide, et l'élément vide lève sur la colonne qui lui manque.
	 */
	public function testFailingTicketKeepsTheSaleReceived(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals('received', $response['verdict'], json_encode($response));

		$eSaleAbsent = new Sale([
			'id' => 2147483000,
			'marketDevice' => $eMarketDevice,
			'marketSequence' => 1,
		]);

		$this->assertTrue(Sale::model()->whereId(2147483000)->exists() === FALSE, 'la vente visée est absente');

		$warnings = [];

		set_error_handler(function(int $level, string $message) use(&$warnings): bool {
			$warnings[] = $message;
			return TRUE;
		}, E_USER_WARNING);

		try {
			$ticket = MarketLib::ticketFromMarketDeviceSent($eSaleAbsent, 'received', $eMarketDevice, ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);
		} finally {
			restore_error_handler();
		}

		$this->assertFalse($ticket, 'l\'acte qui lève rend faux, sans exception');
		$this->assertEquals(1, count($warnings), 'l\'erreur est signalée : '.json_encode($warnings));
		$this->assertTrue(Sale::model()->inTransaction(), 'la transaction de l\'appelant n\'est pas défaite');
		$this->assertFalse($this->getSale($response['sale'])['closed'], 'la vente reçue reste telle quelle');

	}

	/** Une vente annulée en ligne avant l'arrivée de l'acte reste annulée, ouverte, et l'acte est reçu. */
	public function testCanceledSaleIsNotClosed(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));
		$eSale = $this->getSale($response['sale']);

		$this->assertTrue(SaleLib::updatePreparationStatus($eSale, Sale::CANCELED));

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], 'l\'acte est reçu, l\'appareil ne le renvoie plus');

		$eSale = $this->getSale($eSale['id']);

		$this->assertEquals(Sale::CANCELED, $eSale['preparationStatus']);
		$this->assertFalse($eSale['closed'], 'une vente annulée ne se ferme pas');
		$this->assertEquals(1, $this->countAlerts($eSaleMarket), 'le ticket d\'une vente annulée se signale au gérant');

	}

	/** L'alerte qu'un acte de ticket lève sur une vente annulée, sous le numéro de l'envoi `$sequence`. */
	protected function assertTicketCanceledAlert(Sale $eSaleMarket, MarketDevice $eMarketDevice, int $sequence, string $case): void {

		$cMarketDeviceAlert = MarketDeviceAlert::model()
			->select(['marketDevice', 'reason', 'sequenceExpected', 'sequenceReceived', 'chainHashExpected'])
			->whereMarket($eSaleMarket)
			->getCollection();

		$this->assertEquals(1, $cMarketDeviceAlert->count(), $case.' : une seule alerte');
		$this->assertEquals([
			'marketDevice' => $eMarketDevice['id'],
			'reason' => MarketDeviceAlert::TICKET_CANCELED,
			'sequenceExpected' => $sequence,
			'sequenceReceived' => $sequence,
			'chainHashExpected' => NULL,
		], [
			'marketDevice' => $cMarketDeviceAlert->first()['marketDevice']['id'],
		] + $cMarketDeviceAlert->first()->extracts(['reason', 'sequenceExpected', 'sequenceReceived', 'chainHashExpected']), $case);

	}

	/**
	 * Une vente annulée sur le poste de caisse (lot R16) n'a pas de ticket : l'acte joint à son envoi, puis renvoyé
	 * par doTicket, est reçu sans la fermer, et lève une seule alerte TICKET_CANCELED.
	 */
	public function testTicketOnCanceledSaleRaisesAnAlert(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$input = $this->seal($eSaleMarket, $this->getInput(1, ['canceled' => TRUE]));

		$response = $this->postSale('doSend', $eSaleMarket, $input + ['ticketSeal' => $this->sealTicket($eMarketDevice, 1)]);

		$this->assertEquals('received', $response['verdict'], json_encode($response));
		$this->assertTrue($response['ticket'], 'l\'acte est reçu, l\'appareil ne le renvoie plus');

		$eSale = $this->getSale($response['sale']);

		$this->assertEquals(Sale::CANCELED, $eSale['preparationStatus']);
		$this->assertFalse($eSale['closed'], 'la vente annulée ne se ferme pas');
		$this->assertTicketCanceledAlert($eSaleMarket, $eMarketDevice, 1, 'acte joint à l\'envoi');

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], json_encode($response));
		$this->assertFalse($this->getSale($eSale['id'])['closed']);
		$this->assertTicketCanceledAlert($eSaleMarket, $eMarketDevice, 1, 'acte renvoyé');

	}

	/**
	 * Une vente annulée mise de côté avec son acte de ticket se reprend annulée et ouverte, sous une alerte qui porte
	 * le numéro de la mise de côté, la vente reprise n'en ayant pas.
	 */
	public function testResumedCanceledSaleWithTicketRaisesAnAlert(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();
		$this->returnService($eMarketDevice, 0);

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1, ['canceled' => TRUE])));

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));

		$response = $this->postTicket($eSaleMarket, self::KEY, 1, $this->sealTicket($eMarketDevice, 1), $this->getAdmin());

		$this->assertTrue(is_array($response) and $response['ticket'], json_encode($response));
		$this->assertEquals(0, $this->countAlerts($eSaleMarket), 'la mise de côté garde l\'acte sans alerte');

		$eMarketDeviceSetAside = $this->getSetAsides($eSaleMarket)->first();

		$this->assertTrue($eMarketDeviceSetAside['ticket']);

		$eSale = $this->getSale($this->resume($eMarketDeviceSetAside)['id']);

		$this->assertEquals(Sale::CANCELED, $eSale['preparationStatus'], 'la reprise est annulée');
		$this->assertFalse($eSale['closed'], 'et ne nait pas fermée');
		$this->assertEquals(MarketDeviceSetAside::RESUMED, $this->getSetAsides($eSaleMarket)->first()['status']);
		$this->assertTicketCanceledAlert($eSaleMarket, $eMarketDevice, 1, 'reprise');

	}

	/**
	 * Le ticket d'une vente de l'appareil, remis au client, porte les numéros et l'heure que la base garde (chantier
	 * caisse, lot L5c) : « Ticket n° » pour le seul numéro du document, le poste et le numéro de la vente sur l'appareil,
	 * et l'heure de son paiement sur l'appareil, et non celle de sa réception. Les mêmes numéros passés dans l'adresse ne
	 * changent rien : rien de ce qui s'imprime ne vient de la requête. C'est un texte-contrat, celui du document remis.
	 */
	public function testTicketCarriesTheNumbersOfTheDevice(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();

		$this->setClock(\Clock::date().' 14:30:00');

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));
		$eSale = $this->getSale($response['sale']);

		$this->executePage('doCloseTicket', ['id' => $eSale['id']], $this->getAdmin(), 'POST', 'selling/market');

		$action = $this->executePage('printTicket', ['id' => $eSale['id'], 'document' => 1, 'poste' => 1, 'sequence' => 9], $this->getAdmin(), 'GET', 'selling/market');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$html = new MarketUi()->getTicketContent($data->eSale, $data->size, $data->isDuplicate);

		$this->assertTrue(str_contains($html, s("Ticket n°{value}", $eSale['document'])), 'le numéro du document');
		$this->assertTrue(str_contains($html, s("Caisse {poste} · n°{sequence}", ['poste' => $eMarketDevice['id'], 'sequence' => 1])), 'le poste et le numéro de la vente sur l\'appareil');
		$this->assertTrue(str_contains($html, \util\DateUi::numeric(\Clock::date().' 11:00:00', \util\DateUi::DATE_HOUR_MINUTE)), 'l\'heure du paiement sur l\'appareil');
		$this->assertFalse(str_contains($html, \util\DateUi::numeric(\Clock::date().' 14:30:00', \util\DateUi::DATE_HOUR_MINUTE)), 'témoin : pas l\'heure de la réception');
		$this->assertFalse(str_contains($html, s("Caisse {poste} · n°{sequence}", ['poste' => 1, 'sequence' => 9])), 'des numéros passés dans l\'adresse ne s\'impriment pas');

	}

	/**
	 * Une vente reprise d'une mise de côté n'a pas de numéro sur l'appareil (MarketLib::resumeFromMarket()), mais le
	 * ticket que l'appareil a remis au client en porte un, que garde la mise de côté reprise : la page du ticket la pose
	 * sur la vente, et le duplicata imprime le même numéro que l'original (avis compta Q7, chantier caisse, lot R10).
	 * C'est un texte-contrat, celui du document remis ; l'écran de la vente ne le répète pas. L'appareil apprend la
	 * reprise par la lecture de son poste, qui rend sous chaque numéro repris l'empreinte de la mise de côté et la vente
	 * née de sa reprise.
	 */
	public function testResumedSaleCarriesTheNumberOfItsSetAside(): void {

		[$eSaleMarket, $eMarketDevice] = $this->openMarket();
		$this->returnService($eMarketDevice, 0);

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));

		$this->assertEquals('setAside', $response['verdict'], json_encode($response));
		$this->assertEquals([], MarketDeviceSetAsideLib::getResumedByMarketDevice($eMarketDevice), 'une mise de côté qui attend n\'est pas reprise');

		$eMarketDeviceSetAside = $this->getSetAsides($eSaleMarket)->first();
		$eSale = $this->getSale($this->resume($eMarketDeviceSetAside)['id']);

		$this->assertEquals(NULL, $eSale['marketSequence'], 'la vente reprise n\'a pas de numéro');
		$this->assertEquals([['sequence' => 1, 'sha256' => $eMarketDeviceSetAside['sha256'], 'sale' => $eSale['id']]], MarketDeviceSetAsideLib::getResumedByMarketDevice($eMarketDevice), 'la reprise se lit sous le numéro et l\'empreinte de l\'appareil');

		$this->printOnline($eSale);

		$action = $this->executePage('printTicket', ['id' => $eSale['id']], $this->getAdmin(), 'GET', 'selling/market');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(1, $data->eSale['eMarketDeviceSetAside']['sequence'], 'la page pose sur la vente le numéro du ticket de l\'appareil, lu sur la mise de côté reprise');

		$html = new MarketUi()->getTicketContent($data->eSale, $data->size, $data->isDuplicate);

		$this->assertTrue(str_contains($html, s("Caisse {poste} · n°{sequence}", ['poste' => $eMarketDevice['id'], 'sequence' => 1])), 'le duplicata porte le numéro de l\'original');

	}

	/**
	 * Sur une instance coupée, le ticket que l'appareil imprime lui-même dit qu'il ne vaut rien : il ne passe pas par le
	 * générateur de PDF, qui pose la marque de tous les autres documents. La page prépare le verrou sur la vente modèle.
	 */
	public function testTicketTemplateOfCutOffInstanceIsMarked(): void {

		[$eSaleMarket] = $this->openMarket();

		$action = $this->executePage('/caisse/'.$eSaleMarket['id'], ['id' => $eSaleMarket['id']], $this->getAdmin(), 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'l\'écran de la caisse se rend : '.get_class($action));

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(\main\MainSetting::isCutOff(), $data->eSaleTemplate['cutOff'], 'la page pose sur la vente modèle le verrou de l\'instance');
		$this->assertFalse(str_contains(new MarketUi()->getTicketTemplate($data->eSaleTemplate, $data->cItemMarket), 'SANS VALEUR LÉGALE'), 'sans verrou, le ticket ne porte pas la marque');

		$data->eSaleTemplate['cutOff'] = TRUE;

		$this->assertTrue(str_contains(new MarketUi()->getTicketTemplate($data->eSaleTemplate, $data->cItemMarket), 'SANS VALEUR LÉGALE'), 'sous le verrou, le ticket porte la marque');

	}

	/**
	 * Le ticket imprimé en ligne sort du navigateur, sans passer par le générateur de PDF : sous le verrou que la page
	 * pose sur la vente, il porte la marque. Le même contenu rendu pour le PDF ne la porte pas, le générateur la pose.
	 */
	public function testOnlineTicketOfCutOffInstanceIsMarked(): void {

		[$eSaleMarket] = $this->openMarket();

		$response = $this->postSale('doSend', $eSaleMarket, $this->seal($eSaleMarket, $this->getInput(1)));
		$eSale = $this->getSale($response['sale']);

		$this->printOnline($eSale);

		$action = $this->executePage('printTicket', ['id' => $eSale['id']], $this->getAdmin(), 'GET', 'selling/market');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$this->assertEquals(\main\MainSetting::isCutOff(), $data->eSale['cutOff'], 'la page pose sur la vente le verrou de l\'instance');
		$this->assertFalse(str_contains(new MarketUi()->getTicketContent($data->eSale, $data->size, $data->isDuplicate), 'SANS VALEUR LÉGALE'), 'sans verrou, le ticket ne porte pas la marque');

		$data->eSale['cutOff'] = TRUE;

		$this->assertTrue(str_contains(new MarketUi()->getTicketContent($data->eSale, $data->size, $data->isDuplicate), 'SANS VALEUR LÉGALE'), 'sous le verrou, le ticket porte la marque');

	}

	/**
	 * Le ticket que l'appareil imprime sans réseau se remplit dans le gabarit que l'écran de la caisse rend : chaque
	 * champ que SellingMarketDeviceTicket.fill() remplit y est, chaque article du marché y porte son nom, et la mention
	 * « Duplicata » est cachée par `hidden`, la seule règle que l'impression lit hors de sa feuille. Le gabarit ne porte
	 * pas « Ticket n° », réservé au numéro du document que seul le serveur donne.
	 */
	public function testTicketTemplateCarriesItsFields(): void {

		[$eSaleMarket] = $this->openMarket();

		$eSaleTemplate = MarketDeviceLib::getSaleTemplate($eSaleMarket);
		$cItemMarket = ItemLib::getBySaleForMarketDisplay($eSaleMarket);

		$html = new MarketUi()->getTicketTemplate($eSaleTemplate, $cItemMarket);

		$document = new \DOMDocument();
		@$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
		$xpath = new \DOMXPath($document);

		$fields = ['duplicate', 'poste', 'sequence', 'soldAt', 'items', 'includingVat', 'name', 'quantity', 'price'];

		foreach($fields as $field) {
			$this->assertEquals(1, $xpath->query('//*[@data-market-device-ticket="'.$field.'"]')->length, 'le champ '.$field);
		}

		$this->assertTrue($xpath->query('//*[@data-market-device-ticket="duplicate"]')->item(0)->hasAttribute('hidden'), 'la mention « Duplicata » est cachée par hidden');
		$this->assertEquals(1, $xpath->query('//template[@data-market-device-ticket-item]')->length, 'le gabarit d\'une ligne');

		foreach($cItemMarket as $eItemMarket) {
			$node = $xpath->query('//*[@data-market-device-ticket-article="'.$eItemMarket['id'].'"]')->item(0);
			$this->assertTrue($node !== NULL and $node->getAttribute('data-name') === $eItemMarket['name'], 'l\'article '.$eItemMarket['id'].' et son nom');
		}

		$format = $xpath->query('//*[@data-market-device-ticket="soldAt"]')->item(0)->getAttribute('data-market-device-ticket-format');
		$this->assertEquals(\util\DateUi::numeric('2026-10-23 12:31', \util\DateUi::DATE_HOUR_MINUTE), strtr($format, ['{d}' => '23', '{m}' => '10', '{Y}' => '2026', '{H}' => '12', '{i}' => '31']), 'la forme de l\'heure est celle du ticket du serveur');

		$this->assertFalse(str_contains($html, s("Ticket n°{value}", '')), 'pas de « Ticket n° » sans document');

		// Un ticket qui ne sort pas se dit sans réseau : l'écran porte ses messages dès son rendu
		$refusals = new \ReflectionMethod(MarketDeviceUi::class, 'getRefusals')->invoke(new MarketDeviceUi());

		foreach(['MarketDevice::ticketRefused', 'MarketDevice::ticketSealFailed'] as $refusal) {
			$this->assertTrue(($refusals[$refusal] ?? '') !== '', $refusal.' a son message à l\'écran');
		}

	}

}
?>
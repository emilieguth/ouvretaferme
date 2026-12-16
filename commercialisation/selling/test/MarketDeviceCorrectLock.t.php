<?php
namespace selling;

/**
 * L'ordre des verrous d'un avoir de poste de caisse : il prend sa vente d'origine en première lecture de sa transaction,
 * avant le marché, et la clôture du marché, qui verrouille les ventes avant d'écrire le marché, l'attend sans le
 * croiser. Une lecture verrouillante sur les avoirs de l'origine poserait de plus un verrou d'intervalle sur l'index de
 * `duplicateOf`, que toutes les structures partagent.
 *
 * Rien de cela ne se voit dans un seul processus : le cas envoie son geste dans une transaction qu'il garde ouverte, un
 * `commit()` imbriqué ne rendant aucun verrou, lance l'autre geste dans un second processus, guette dans
 * `information_schema.PROCESSLIST` qu'il attende, puis valide. Le décor est validé pour de bon, le second processus ne
 * voyant rien de la transaction de `setUp()`, et retiré dans un `finally`, comme `MarketDeviceChargeLock`.
 *
 * Lancement : dev/test package=selling file=MarketDeviceCorrectLock
 */
class MarketDeviceCorrectLockTest extends MarketDeviceCorrectFixtureTest {

	const CLOSED_BY_TEST = TRUE;

	const SOURCES = [\securing\Signature::SALE, \securing\Signature::MARKET_DEVICE, \securing\Signature::MARKET_DEVICE_SET_ASIDE];

	// Le temps que le second processus a pour se mettre à attendre, et celui qu'on laisse à une écriture avant d'y voir
	// un verrou tenu
	const WAIT = 10;
	const LOCK_TIMEOUT = 2;

	protected array $started = [];

	/** Un marché qui vend, un poste ouvert et sa vente d'origine, validés pour de bon, puis le cas, puis leur retrait. */
	protected function runOnDecor(\Closure $case): void {

		$this->getTransactionModel()->rollBack();

		$documentSales = Configuration::model()->whereStructure($this->eStructure)->getValue('documentSales');
		$market = NULL;

		$signatureLast = \securing\Signature::model()
			->sort(['id' => SORT_DESC])
			->getValue('id') ?? 0;

		try {

			$eSaleMarket = $this->createMarket(['preparationStatus' => Sale::SELLING], $market);

			// Écrit sans le Lib : la prise de service signe, et le cas ne cherche pas à prouver la chaine du poste. Seul
			// compte ici un service ouvert, que build() n'aurait rien à refuser
			$eMarketDevice = new MarketDevice([
				'structure' => $this->eStructure,
				'market' => $eSaleMarket,
				'key' => self::KEY,
				'secret' => $this->getSecret(self::KEY),
				'user' => $this->getAdmin(),
			]);

			MarketDevice::model()->insert($eMarketDevice);

			$case($eSaleMarket, $this->receive($eSaleMarket, 1));

		} finally {

			if(Sale::model()->inTransaction()) {
				Sale::model()->rollBack();
			}

			if($this->started !== []) {
				$this->stopWaiting();
			}

			if($market !== NULL) {
				$this->cleanDecor($market);
			}

			ConfigurationLib::updateProperty($this->eStructure, 'documentSales', $documentSales);

			$this->cleanProducts();

		}

		$this->assertEquals(0, Sale::model()->whereId($market)->count(), 'le marché est retiré');
		$this->assertEquals(0, Sale::model()->whereMarketParent($market)->count(), 'ses ventes aussi');
		$this->assertEquals(0, MarketDevice::model()->whereMarket($market)->count(), 'et son poste');

		foreach(self::SOURCES as $source) {
			$this->assertEquals([], $this->controlChain($source, $signatureLast), 'la chaîne '.$source.' tient après le retrait du décor');
		}

	}

	/**
	 * Retirés par le modèle : ni une vente de poste, ni un marché, ni un poste, ni une mise de côté n'ont de suppression.
	 * Leurs maillons restent, comme en production : la chaîne d'une source ne fait que s'allonger, et en retirer un
	 * pendant qu'une autre session signe sur la même structure la romprait pour la suite.
	 */
	protected function cleanDecor(int $market): void {

		$sales = array_merge([$market], Sale::model()->whereMarketParent($market)->getColumn('id'));

		$cTask = \queue\Task::model()
			->select('id')
			->whereReference($this->eStructure['id'])
			->whereAction(\notification\NotificationLib::getAction(NotificationLib::MARKET_DEVICE_SET_ASIDE))
			->whereElement($market)
			->getCollection();

		foreach($cTask as $eTask) {
			\queue\TaskLib::delete($eTask);
		}

		MarketDeviceSetAside::model()->whereMarket($market)->delete();
		History::model()->whereSale('IN', $sales)->delete();
		Item::model()->whereSale('IN', $sales)->delete();
		\payment\Payment::model()->whereSale('IN', $sales)->delete();
		MarketDeviceAlert::model()->whereMarket($market)->delete();
		MarketDevice::model()->whereMarket($market)->delete();
		Sale::model()->whereId('IN', $sales)->delete();

	}

	/** Le code du second processus, qui écrit d'abord sa connexion puis, à la fin, ses refus. */
	protected function start(string $code): int {

		$code = '\user\ConnectionLib::setOnline(\user\UserLib::getById('.(int)$this->getAdmin()['id'].'));
			fwrite(STDOUT, \selling\Sale::model()->pdo()->query("SELECT CONNECTION_ID()")->fetchColumn()."\n");
			$fw = new \FailWatch();
			'.$code.'
			fwrite(STDOUT, implode(",", array_map(fn(array $fail) => $fail[0]."\\\\".$fail[1], $fw->get()))."\n");';

		$process = proc_open([PHP_BINARY, LIME_DIRECTORY.'/framework/lime.php', '-e', LIME_ENV, '-r', $code], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

		$this->started = [$process, $pipes];

		$connection = (int)fgets($pipes[1]);

		$this->assertTrue($connection > 0, 'le second processus démarre');

		return $connection;

	}

	/** Attend que la requête en cours du second processus soit celle que `$waiting` reconnait. */
	protected function startWaiting(string $code, string $waiting): void {

		$connection = $this->start($code);

		$deadline = microtime(TRUE) + self::WAIT;
		$query = NULL;

		while(
			microtime(TRUE) < $deadline and
			preg_match($waiting, (string)$query) === 0
		) {

			usleep(10000);

			$query = Sale::model()->pdo()->query('SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = '.$connection)->fetchColumn();

		}

		$this->assertEquals(1, preg_match($waiting, (string)$query), 'le second processus attend : '.var_export($query, TRUE));

	}

	protected function stopWaiting(): array {

		[$process, $pipes] = $this->started;

		$this->started = [];

		$output = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);

		fclose($pipes[1]);
		fclose($pipes[2]);

		proc_close($process);

		return [trim($output), $errors];

	}

	/** Le code qui envoie `$input` depuis le second processus, par la route de l'appareil. */
	protected function getSendCode(Sale $eSaleMarket, array $input): string {
		return '\selling\MarketLib::sendFromMarketDevice(\selling\SaleLib::getById('.(int)$eSaleMarket['id'].'), '.var_export($this->seal($eSaleMarket, $input), TRUE).', \user\UserLib::getById('.(int)$this->getAdmin()['id'].'), new \selling\MarketDevice());';
	}

	/**
	 * La lecture verrouillante de l'origine par son id, reconnue sans être écrite : un verrou en clair se lirait comme
	 * pris à la main. C'est celle de l'avoir manuel, du ticket, et de l'avoir du poste, qui retrouve l'origine par son
	 * sceau avant sa transaction (lot G2i).
	 */
	protected function getOriginLockWaiting(Sale $eSale): string {
		return '/`sellingSale` AS `m1` WHERE .*`id` = '.(int)$eSale['id'].'\b.* LIMIT 1 FOR\sUPDATE$/s';
	}

	/**
	 * La clôture refuse un service ouvert : elle ne croise un avoir que rendu entre la lecture de l'avoir et sa transaction.
	 * Sans le Lib : seul l'état du service compte ici, dans la transaction que le cas garde ouverte, et le rendu signerait
	 * une déclaration de file que le cas n'éprouve pas.
	 */
	protected function returnDeviceInTransaction(Sale $eSaleMarket): void {

		MarketDevice::model()
			->whereMarket($eSaleMarket)
			->update(['status' => MarketDevice::RETURNED]);

	}

	protected function countCorrections(Sale $eSale): int {
		return Sale::model()->whereDuplicateOf($eSale)->count();
	}

	protected function countRefused(Sale $eSaleMarket): int {

		return MarketDeviceSetAside::model()
			->whereMarket($eSaleMarket)
			->whereReason(MarketDeviceSetAside::CORRECTION_REFUSED)
			->count();

	}

	/** Le marché reste libre tant que l'avoir attend l'origine : il ne tiendra le marché qu'une fois l'origine obtenue. */
	public function testCorrectionTakesTheOriginBeforeTheMarket(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			Sale::model()->select('id')->whereId($eSale['id'])->getForUpdate();

			$this->startWaiting($this->getSendCode($eSaleMarket, $this->getCorrection($eSale, 2)), $this->getOriginLockWaiting($eSale));

			Sale::model()->pdo()->exec('SET SESSION innodb_lock_wait_timeout = '.self::LOCK_TIMEOUT);

			$failure = NULL;

			try {

				Sale::model()->select('id')->whereId($eSaleMarket['id'])->getForUpdate();
				MarketDevice::model()->select('id')->whereMarket($eSaleMarket)->getForUpdate();

			} catch(\Throwable $e) {
				$failure = get_class($e).' '.$e->getMessage();
				Sale::model()->rollBack();
			}

			Sale::model()->pdo()->exec('SET SESSION innodb_lock_wait_timeout = 50');

			if(Sale::model()->inTransaction()) {
				Sale::model()->commit();
			}

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals(NULL, $failure, 'ni le marché ni le poste ne sont tenus pendant que l\'avoir attend');
			$this->assertEquals('', $fails.$errors, 'l\'avoir passe une fois l\'origine rendue');
			$this->assertEquals(1, $this->countCorrections($eSale), 'il est reçu');

		});

	}

	/** L'avoir d'abord : il tient l'origine, la clôture qui balaie les ventes du marché l'attend, puis passe. */
	public function testCloseWaitsForTheCorrection(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			$eSaleCredit = $this->send($eSaleMarket, $this->getCorrection($eSale, 2));

			$this->assertTrue($eSaleCredit->notEmpty() and $eSaleCredit->exists(), 'l\'avoir est reçu');

			$this->returnDeviceInTransaction($eSaleMarket);

			$this->startWaiting('\selling\MarketLib::close(\selling\SaleLib::getById('.(int)$eSaleMarket['id'].'), []);', '/`marketParent` = '.(int)$eSaleMarket['id'].'.*FOR\sUPDATE$/s');

			Sale::model()->commit();

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals('', $fails.$errors, 'la clôture passe une fois l\'avoir validé');
			$this->assertEquals(Sale::DELIVERED, Sale::model()->whereId($eSaleMarket)->getValue('preparationStatus'), 'le marché est clos');
			$this->assertEquals(1, $this->countCorrections($eSale), 'l\'avoir y est');

		});

	}

	/** La clôture d'abord : l'avoir attend l'origine, puis la juge sur un marché clos, et se met de côté sans interblocage. */
	public function testCorrectionWaitsForTheClose(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			$this->returnDeviceInTransaction($eSaleMarket);

			$fw = new \FailWatch();

			MarketLib::close(SaleLib::getById($eSaleMarket['id']), []);

			$this->assertTrue($fw->ok(), 'la clôture passe : '.json_encode($fw->get()));

			$this->startWaiting($this->getSendCode($eSaleMarket, $this->getCorrection($eSale, 2)), $this->getOriginLockWaiting($eSale));

			Sale::model()->commit();

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals('', $fails.$errors, 'aucune exception, l\'interblocage compris');
			$this->assertEquals(0, $this->countCorrections($eSale), 'l\'avoir n\'entre pas dans un marché clos');
			$this->assertEquals(1, $this->countRefused($eSaleMarket), 'il est mis de côté');

		});

	}

	/** Deux avoirs pour la même origine : le second attend le verrou, puis voit le premier en lecture simple. */
	public function testSecondCorrectionSeesTheFirstWhileItWaits(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			$this->send($eSaleMarket, $this->getCorrection($eSale, 2));

			$this->startWaiting($this->getSendCode($eSaleMarket, $this->getCorrection($eSale, 3)), $this->getOriginLockWaiting($eSale));

			Sale::model()->commit();

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals('', $fails.$errors, 'aucune exception');
			$this->assertEquals(1, $this->countCorrections($eSale), 'un seul avoir');
			$this->assertEquals(1, $this->countRefused($eSaleMarket), 'le second est mis de côté');

		});

	}

	/** L'avoir manuel d'abord : il tient l'origine, l'avoir du poste l'attend, le voit, et se met de côté. */
	public function testCorrectionWaitsForTheManualCreditNote(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			$fw = new \FailWatch();

			SaleLib::creditNote(SaleLib::buildCreditNote($eSale, $this->getCreditNoteInput($eSale, 3.0)));

			$this->assertTrue($fw->ok(), 'l\'avoir manuel passe : '.json_encode($fw->get()));

			$this->startWaiting($this->getSendCode($eSaleMarket, $this->getCorrection($eSale, 2)), $this->getOriginLockWaiting($eSale));

			Sale::model()->commit();

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals('', $fails.$errors, 'aucune exception');
			$this->assertEquals(1, $this->countCorrections($eSale), 'un seul avoir');
			$this->assertEquals(1, $this->countRefused($eSaleMarket), 'celui du poste est mis de côté');

		});

	}

	/** L'avoir du poste d'abord : l'avoir manuel l'attend sur l'origine, le voit, et se refuse. */
	public function testManualCreditNoteWaitsForTheCorrection(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			$this->send($eSaleMarket, $this->getCorrection($eSale, 2));

			$this->startWaiting('$eSale = \selling\SaleLib::getById('.(int)$eSale['id'].');
				\selling\SaleLib::creditNote(\selling\SaleLib::buildCreditNote($eSale, '.var_export($this->getCreditNoteInput($eSale, 3.0), TRUE).'));', $this->getOriginLockWaiting($eSale));

			Sale::model()->commit();

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals('selling\\Sale::creditNote.exists', $fails, 'le second avoir est refusé '.$errors);
			$this->assertEquals(1, $this->countCorrections($eSale), 'un seul avoir');

		});

	}

	/** L'avoir d'abord : le ticket l'attend sur l'origine, le voit, et ne ferme rien. */
	public function testTicketWaitsForTheCorrection(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			$this->send($eSaleMarket, $this->getCorrection($eSale, 2));

			$this->startWaiting('\selling\MarketLib::closeTicket(\selling\SaleLib::getById('.(int)$eSale['id'].'));', $this->getOriginLockWaiting($eSale));

			Sale::model()->commit();

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals('selling\\Sale::marketCorrected', $fails, 'le ticket est refusé '.$errors);
			$this->assertFalse(Sale::model()->whereId($eSale)->getValue('closed'), 'la vente ne se ferme pas');

		});

	}

	/** Le ticket d'abord : l'avoir l'attend sur l'origine, la trouve fermée, et l'annule quand même, la vente restant fermée (décidé le 2026-11-06). */
	public function testCorrectionWaitsForTheTicket(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			Sale::model()->beginTransaction();

			$this->assertTrue(MarketLib::closeTicket($eSale), 'le ticket ferme');

			$this->startWaiting($this->getSendCode($eSaleMarket, $this->getCorrection($eSale, 2)), $this->getOriginLockWaiting($eSale));

			Sale::model()->commit();

			[$fails, $errors] = $this->stopWaiting();

			$this->assertEquals('', $fails.$errors, 'aucune exception');
			$this->assertEquals(1, $this->countCorrections($eSale), 'l\'avoir annule la vente fermée');
			$this->assertEquals(0, $this->countRefused($eSaleMarket), 'rien n\'est mis de côté');
			$this->assertTrue(Sale::model()->whereId($eSale)->getValue('closed'), 'la vente reste fermée');

		});

	}

	/**
	 * L'avoir en cours ne pose aucun verrou d'intervalle sur l'index de `duplicateOf` : une écriture de ce même index, sur
	 * une ligne d'une autre structure, passe sans attendre. L'autre structure n'existe pas : seule compte la position
	 * de la ligne dans l'index.
	 */
	public function testCorrectionLeavesNoGapLockOnTheOtherStructures(): void {

		$this->runOnDecor(function(Sale $eSaleMarket, Sale $eSale) {

			// Sans le Lib : la ligne ne sert qu'à occuper une position dans l'index, build() n'y vérifierait rien
			$eSaleOther = new Sale([
				'structure' => new \structure\Structure(['id' => 999999999]),
				'customer' => new Customer(),
				'marketParent' => $eSaleMarket,
				'profile' => Sale::SALE,
				'type' => Customer::PRIVATE,
				'taxes' => Sale::INCLUDING,
				'hasVat' => FALSE,
				'deliveredAt' => \Clock::date(),
			]);

			$this->inStructure($eSaleOther['structure'], fn() => Sale::model()->insert($eSaleOther));

			Sale::model()->beginTransaction();

			$eSaleCredit = $this->send($eSaleMarket, $this->getCorrection($eSale, 2));

			$this->assertTrue($eSaleCredit->notEmpty() and $eSaleCredit->exists(), 'l\'avoir est reçu');

			$this->start('\selling\Sale::model()->pdo()->exec("SET SESSION innodb_lock_wait_timeout = '.self::LOCK_TIMEOUT.'");
				\selling\Sale::model()->beginTransaction();
				try {
					\selling\Sale::model()->update(new \selling\Sale(["id" => '.(int)$eSaleOther['id'].']), ["duplicateOf" => new \selling\Sale(["id" => '.(int)$eSale['id'].'])]);
					fwrite(STDOUT, "libre\n");
				} catch(\Throwable $e) {
					fwrite(STDOUT, "tenu ".$e->getMessage()."\n");
				}
				\selling\Sale::model()->rollBack();');

			[$output, $errors] = $this->stopWaiting();

			Sale::model()->commit();

			$this->assertEquals('libre', $output, 'l\'index reste libre '.$errors);

		});

	}

}
?>

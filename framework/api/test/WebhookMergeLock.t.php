<?php
namespace api;

/**
 * La fusion d'un fait dans l'envoi qui attend encore (`WebhookEventLib::emitByElements()`) tient cet envoi et sa
 * tâche sous un verrou réellement pris par le moteur, jusqu'à la fin du geste : le runner ne peut ni réserver la
 * tâche ni écrire un essai de l'envoi avant que le geste soit validé, et lit donc l'état final. Ce qu'un runner a
 * pris ou essayé après l'instantané du geste n'est pas fusionné, et une attente de verrou dépassée écrit le fait à
 * part au lieu de le perdre.
 *
 * Chaque cas se joue sur une seconde connexion, à laquelle on donne une seconde d'attente, et sur un premier envoi
 * validé en base : dans la transaction d'un `TransactionTest`, la ligne serait déjà tenue par son insertion et le cas
 * resterait vert sans le verrou (modèle : `WebhookIssueLock.t.php`). Le décor s'efface donc à la main, avant et
 * après.
 *
 * Lancement : dev/test package=api file=WebhookMergeLock
 */
class WebhookMergeLockTest extends \Test {

	/** Un entier sans structure derrière, propre à ce fichier : son décor est validé en base. */
	const REFERENCE = 999999979;

	const TYPE = 'api.test.merge.created';
	const TYPE_OTHER = 'api.test.merge.canceled';
	const RESOURCE = 'gauge';
	const ELEMENT = 4242;

	/** Le code MySQL de « Lock wait timeout exceeded ». */
	const LOCK_WAIT_TIMEOUT = 1205;

	private Webhook $eWebhook;

	public function init(): void {
		WebhookLib::autoload(fn() => [self::TYPE => self::RESOURCE, self::TYPE_OTHER => self::RESOURCE]);
	}

	public function setUp(): void {

		$this->clean();

		$eUser = \user\User::model()->select('id')->sort(['id' => SORT_ASC])->get();

		$eAccessToken = new AccessToken([
			'tokenId' => str_pad(bin2hex(random_bytes(16)), 128, '0'),
			'client' => ClientLib::getPersonalClient(),
			'user' => $eUser,
			'reference' => self::REFERENCE,
			'name' => 'zzTest clé',
			'scopes' => ApiSetting::PERSONAL_SCOPE_NAMES,
			'expiryDateTime' => '2036-01-01 00:00:00',
			'revoked' => FALSE,
		]);

		// Insertion directe : une clé nait d'un jeton signé que build() ne construit pas
		AccessToken::model()->insert($eAccessToken);

		$this->eWebhook = new Webhook([
			'reference' => self::REFERENCE,
			'token' => $eAccessToken,
			'url' => WebhookFixtureTest::URL,
			'version' => ApiSetting::getVersionLatest(),
			'types' => [self::TYPE],
			'secret' => 'chiffre-de-test',
			'status' => Webhook::ACTIVE,
			'statusAt' => \Clock::datetime(),
			'createdBy' => $eUser,
		]);

		// Insertion directe : WebhookLib::issue() ferait partir un défi, et rien de ce que le cas mesure n'en dépend
		Webhook::model()->insert($this->eWebhook);

		// Le premier fait, validé : son envoi et sa tâche sont ceux que le second fait trouve en attente
		WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

	}

	public function tearDown(): void {

		$this->clean();

	}

	/**
	 * Suppressions directes, par la référence du fichier : le décor validé comprend une clé, que
	 * `AccessTokenLib` ne supprime pas, des envois, qu'aucun geste ne retire avant la purge, et une tâche que le cas
	 * a passée en cours, que `\queue\TaskLib::deleteByReference()` laisse au runner.
	 */
	private function clean(): void {

		\queue\Task::model()
			->whereReference(self::REFERENCE)
			->whereAction(WebhookDeliveryLib::ACTION)
			->delete();

		WebhookDelivery::model()->whereReference(self::REFERENCE)->delete();
		WebhookEvent::model()->whereReference(self::REFERENCE)->delete();
		Webhook::model()->whereReference(self::REFERENCE)->delete();
		AccessToken::model()->whereReference(self::REFERENCE)->delete();

	}

	public function testMergeHoldsTheDeliveryAndItsTask(): void {

		$eWebhookDelivery = $this->getDeliveryFirst();

		$this->assertEquals([NULL, NULL], [$this->lockDeliveryConcurrently($eWebhookDelivery), $this->lockTaskConcurrently($eWebhookDelivery)], 'validés, l\'envoi et sa tâche s\'écrivent d\'une autre connexion : la sonde sait écrire');

		WebhookDelivery::model()->beginTransaction();

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

			$this->assertEquals(1, $this->countDeliveries(), 'le second fait est fusionné');
			$this->assertEquals(self::LOCK_WAIT_TIMEOUT, $this->lockDeliveryConcurrently($eWebhookDelivery), 'tant que le geste n\'est pas validé, aucun essai ne s\'écrit sur l\'envoi');
			$this->assertEquals(self::LOCK_WAIT_TIMEOUT, $this->lockTaskConcurrently($eWebhookDelivery), 'ni aucune réservation sur sa tâche');
			$this->assertEquals([], $this->reserveConcurrently($eWebhookDelivery), 'et le runner, qui saute une tâche tenue, ne la prend pas');
			$this->assertEquals(NULL, $this->pushConcurrently($eWebhookDelivery['id'] + 1000000), 'une mise en file voisine sur la même structure n\'attend pas');

		WebhookDelivery::model()->rollBack();

		$this->assertEquals([NULL, NULL], [$this->lockDeliveryConcurrently($eWebhookDelivery), $this->lockTaskConcurrently($eWebhookDelivery)], 'le geste annulé, les verrous sont rendus');
		$this->assertEquals([$eWebhookDelivery['id']], $this->reserveConcurrently($eWebhookDelivery), 'et le runner prend la tâche');

	}

	/**
	 * L'envoi en attente d'un abonnement qui ne reçoit plus le fait n'est ni fusionné ni tenu : le runner le prend
	 * pendant le geste de l'abonnement qui le reçoit.
	 */
	public function testOtherSubscriptionIsNotHeld(): void {

		$eWebhookDelivery = $this->getDeliveryFirst();

		// Écritures directes : un abonnement coupé après son premier envoi, et un second, sans le défi que
		// WebhookLib::issue() ferait partir
		Webhook::model()->update($this->eWebhook, ['status' => Webhook::DISABLED]);

		$eWebhookOther = new Webhook($this->eWebhook->getArrayCopy());
		unset($eWebhookOther['id']);

		Webhook::model()->insert($eWebhookOther);

		WebhookDelivery::model()->beginTransaction();

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

			$this->assertEquals(2, $this->countDeliveries(), 'le second abonnement reçoit son envoi');
			$this->assertEquals([NULL, NULL], [$this->lockDeliveryConcurrently($eWebhookDelivery), $this->lockTaskConcurrently($eWebhookDelivery)], 'l\'envoi du premier n\'est pas tenu par le geste');

		WebhookDelivery::model()->rollBack();

	}

	/**
	 * Le runner réserve la tâche après l'instantané du geste, et avant sa fusion : la lecture courante de la tâche
	 * la voit prise, un envoi neuf s'écrit.
	 */
	public function testTaskTakenAfterTheSnapshotIsNotMerged(): void {

		$eWebhookDelivery = $this->getDeliveryFirst();

		WebhookDelivery::model()->beginTransaction();

			$this->assertEquals(1, $this->countDeliveries(), 'témoin : l\'instantané du geste est pris, sur le premier envoi');

			$this->writeConcurrently('UPDATE '.$this->getTableConcurrently(\queue\Task::model()).' SET status = \''.\queue\Task::RUNNING.'\' WHERE reference = '.self::REFERENCE.' AND element = '.(int)$eWebhookDelivery['id'], FALSE);

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

			$this->assertEquals(2, $this->countDeliveries(), 'la tâche prise après l\'instantané, le second fait écrit son envoi');

		WebhookDelivery::model()->rollBack();

	}

	/**
	 * Le runner écrit un essai de l'envoi après l'instantané du geste : la lecture courante de l'envoi le voit
	 * essayé, un envoi neuf s'écrit.
	 */
	public function testTriedAfterTheSnapshotIsNotMerged(): void {

		$eWebhookDelivery = $this->getDeliveryFirst();

		WebhookDelivery::model()->beginTransaction();

			$this->assertEquals(1, $this->countDeliveries(), 'témoin : l\'instantané du geste est pris, sur le premier envoi');

			$this->writeConcurrently('UPDATE '.$this->getTableConcurrently(WebhookDelivery::model()).' SET tries = 1 WHERE id = '.(int)$eWebhookDelivery['id'], FALSE);

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

			$this->assertEquals(2, $this->countDeliveries(), 'l\'envoi essayé après l\'instantané, le second fait écrit le sien');

		WebhookDelivery::model()->rollBack();

	}

	/**
	 * Une autre connexion tient l'envoi : l'attente de la fusion dépasse son délai, et le fait s'écrit à part au lieu
	 * de se perdre, la levée partant au journal. Le délai de la connexion du cas est ramené à une seconde, puis
	 * remis.
	 */
	public function testLockWaitWritesTheFact(): void {

		$eWebhookDelivery = $this->getDeliveryFirst();

		$database = new \Database('api');
		$database->beginTransaction();

		$rs = $database->select('SELECT id FROM '.$this->getTableConcurrently(WebhookDelivery::model()).' WHERE id = '.(int)$eWebhookDelivery['id'].' FOR UPDATE');
		$rs->closeCursor();

		$pdo = WebhookDelivery::model()->pdo();
		$timeout = (int)$pdo->selectUnique('SELECT @@SESSION.innodb_lock_wait_timeout');
		$pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');

		$messages = [];

		set_error_handler(function(int $code, string $message) use (&$messages): bool {
			$messages[] = $message;
			return TRUE;
		});

		WebhookDelivery::model()->beginTransaction();

		try {

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

			$this->assertEquals(2, $this->countDeliveries(), 'l\'envoi tenu ailleurs, le second fait écrit le sien');
			$this->assertEquals(2, \queue\Task::model()->whereReference(self::REFERENCE)->whereAction(WebhookDeliveryLib::ACTION)->count(), 'et sa tâche');

		} finally {

			WebhookDelivery::model()->rollBack();
			restore_error_handler();
			$pdo->exec('SET SESSION innodb_lock_wait_timeout = '.$timeout);
			$database->rollBack();

		}

		$this->assertEquals(1, count($messages), 'l\'attente dépassée part une fois au journal');
		$this->assertTrue(str_contains($messages[0] ?? '', 'could not merge into a pending delivery') and str_contains($messages[0] ?? '', 'Lock wait timeout exceeded'), 'en disant qu\'elle n\'a pas fusionné, et pourquoi : '.($messages[0] ?? ''));

	}

	/**
	 * Un envoi déjà essayé, qui attend le suivant, ne reçoit pas le fait et n'est pas tenu : son essai suivant
	 * s'écrit pendant le geste. La relecture sous verrou l'écarterait aussi, mais en gardant son verrou jusqu'à la
	 * fin du geste (`WebhookDeliveryLib::lockUntried()`) : c'est `acceptMerge()` qui l'écarte avant.
	 */
	public function testRetriedIsNotHeld(): void {

		$eWebhookDelivery = $this->getDeliveryFirst();

		// Écriture directe : un essai échoué, que seul le runner écrit
		WebhookDelivery::model()->update($eWebhookDelivery, ['tries' => 1]);

		WebhookDelivery::model()->beginTransaction();

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

			$this->assertEquals(2, $this->countDeliveries(), 'le fait suivant un essai écrit son envoi');
			$this->assertEquals(NULL, $this->lockDeliveryConcurrently($eWebhookDelivery), 'et l\'envoi déjà essayé n\'est pas tenu par le geste');

		WebhookDelivery::model()->rollBack();

	}

	/**
	 * Limite admise de la fusion (`WebhookEventLib::getMerged()`) : « dernier envoi » se lit dans l'instantané du
	 * geste. Un envoi d'un autre type qu'un geste concurrent valide après cet instantané n'est pas vu, et le fait
	 * fusionne dans l'envoi qui le précède. Les deux messages relisent la ressource à l'envoi.
	 */
	public function testOtherTypeAfterTheSnapshotIsNotSeen(): void {

		WebhookDelivery::model()->beginTransaction();

			$this->assertEquals(1, $this->countDeliveries(), 'témoin : l\'instantané du geste est pris, sur le premier envoi');

			$this->commitOtherTypeConcurrently();

			WebhookEventLib::emit(self::REFERENCE, self::TYPE, self::RESOURCE, self::ELEMENT);

			$this->assertEquals(2, WebhookDelivery::model()->whereReference(self::REFERENCE)->option('for-update')->count(), 'le fait a fusionné dans le premier envoi, sans voir celui de l\'autre type validé après l\'instantané');

		WebhookDelivery::model()->rollBack();

	}

	// ---- Décor

	/** Un envoi de l'autre type sur le même élément, validé par une autre connexion, comme un geste concurrent. */
	private function commitOtherTypeConcurrently(): void {

		$database = new \Database('api');
		$database->beginTransaction();

		$database->exec('INSERT INTO '.$this->getTableConcurrently(WebhookEvent::model()).' (reference, type, resource, element, createdAt) VALUES ('.self::REFERENCE.', \''.self::TYPE_OTHER.'\', \''.self::RESOURCE.'\', '.self::ELEMENT.', NOW())');
		$database->exec('INSERT INTO '.$this->getTableConcurrently(WebhookDelivery::model()).' (webhook, event, reference, kind, messageId, status, tries, createdAt) VALUES ('.(int)$this->eWebhook['id'].', LAST_INSERT_ID(), '.self::REFERENCE.', \''.WebhookDelivery::EVENT.'\', \''.bin2hex(random_bytes(16)).'\', \''.WebhookDelivery::PENDING.'\', 0, NOW())');

		$database->commit();

	}

	private function getDeliveryFirst(): WebhookDelivery {

		return WebhookDelivery::model()
			->select('id')
			->whereReference(self::REFERENCE)
			->sort(['id' => SORT_ASC])
			->get();

	}

	private function countDeliveries(): int {

		return WebhookDelivery::model()
			->whereReference(self::REFERENCE)
			->count();

	}

	/** Le code d'erreur MySQL que rencontre une autre connexion qui veut écrire l'envoi, ou NULL si elle y parvient. */
	private function lockDeliveryConcurrently(WebhookDelivery $e): ?int {

		return $this->writeConcurrently('UPDATE '.$this->getTableConcurrently(WebhookDelivery::model()).' SET tries = tries WHERE id = '.(int)$e['id']);

	}

	/** La même chose pour la tâche de l'envoi. */
	private function lockTaskConcurrently(WebhookDelivery $e): ?int {

		return $this->writeConcurrently('UPDATE '.$this->getTableConcurrently(\queue\Task::model()).' SET tries = tries WHERE reference = '.self::REFERENCE.' AND action = \''.WebhookDeliveryLib::ACTION.'\' AND element = '.(int)$e['id']);

	}

	/** Ce que lit d'une autre connexion la réservation du runner, qui saute une ligne tenue : les éléments pris. */
	private function reserveConcurrently(WebhookDelivery $e): array {

		$database = new \Database('queue');
		$database->beginTransaction();

		try {

			$rs = $database->select('SELECT element FROM '.$this->getTableConcurrently(\queue\Task::model()).' WHERE reference = '.self::REFERENCE.' AND action = \''.WebhookDeliveryLib::ACTION.'\' AND element = '.(int)$e['id'].' FOR UPDATE SKIP LOCKED');
			$elements = array_map(intval(...), $rs->fetchAll(\PDO::FETCH_COLUMN));
			$rs->closeCursor();

			return $elements;

		} finally {
			$database->rollBack();
		}

	}

	/** La mise en file d'un autre envoi de la même structure, annulée dans tous les cas. */
	private function pushConcurrently(int $element): ?int {

		return $this->writeConcurrently('INSERT INTO '.$this->getTableConcurrently(\queue\Task::model()).' (reference, action, element, payload, status, tries, runAt, createdAt) VALUES ('.self::REFERENCE.', \''.WebhookDeliveryLib::ACTION.'\', '.$element.', \'[]\', \''.\queue\Task::PENDING.'\', 0, NOW(), NOW())');

	}

	/**
	 * Une écriture d'une autre connexion, avec une seconde d'attente, annulée sauf `$rollBack` à FALSE : elle se
	 * valide alors, comme le runner qui réserve ou écrit un essai.
	 */
	private function writeConcurrently(string $sql, bool $rollBack = TRUE): ?int {

		$database = new \Database('api');
		$database->exec('SET SESSION innodb_lock_wait_timeout = 1');
		$database->beginTransaction();

		try {

			$database->exec($sql);

			if($rollBack) {
				$database->rollBack();
			} else {
				$database->commit();
			}

			return NULL;

		} catch(\Exception $exception) {

			$database->rollBack();

			if(str_contains($exception->getMessage(), 'Lock wait timeout exceeded') === FALSE) {
				throw $exception;
			}

			return self::LOCK_WAIT_TIMEOUT;

		}

	}

	private function getTableConcurrently(\ModuleModel $m): string {

		return '`'.$m->getDatabase().'`.`'.$m->getTable().'`';

	}

}
?>

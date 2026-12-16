<?php
namespace api;

/**
 * Les événements survenus dans une structure qui a au moins un abonné, d'où partent les envois.
 */
class WebhookEventLib extends WebhookEventCrud {

	/**
	 * `emitByElements()` pour un seul élément.
	 */
	public static function emit(int $reference, string $type, string $resource, int $element): void {

		self::emitByElements($reference, $type, $resource, [$element]);

	}

	/**
	 * Enregistre que des éléments d'une ressource viennent de changer, et pour chacun prépare un envoi par
	 * abonnement actif qui a souscrit ce type, mis en file. Les abonnements se lisent une fois pour tout le geste.
	 * Sans abonné, n'écrit rien.
	 *
	 * Un abonnement dont l'envoi du fait précédent attend encore son premier essai ne reçoit pas d'envoi de plus
	 * (`getMerged()`) : cet envoi partira avec l'état relu au moment de l'envoi, daté du premier fait. Un événement
	 * ne s'écrit que pour un élément dont un abonnement au moins reçoit un envoi neuf.
	 *
	 * ⚠️ S'appelle dans la transaction du geste métier et n'en ouvre ni n'en valide aucune : les événements, leurs
	 * envois et leurs tâches se valident ou s'annulent avec le geste, jamais sans lui. `$reference` est la structure
	 * des éléments, jamais la structure connectée. La fusion verrouille les envois et les tâches qu'elle retient
	 * jusqu'à la fin du geste, et le runner saute ces tâches jusque-là : l'appelant émet le plus tard possible, sans
	 * appel extérieur après.
	 *
	 * Un type hors du catalogue, ou une ressource qui n'est pas celle de son type (`WebhookLib::getTypes()`), lève
	 * avant toute lecture et fait échouer le geste, comme toute autre levée de celui-ci : le couple est écrit en dur
	 * chez l'appelant, et un refus retenu donnerait un type que personne ne reçoit sans que personne le voie.
	 *
	 * Toute autre levée ne fait pas échouer le geste : elle part au journal d'erreurs. Il ne reste alors rien, ou des
	 * événements seuls, que la purge emporte, jamais une partie des envois (`createByEvents()`) ni des envois sans
	 * tâche, ceux-ci partant en file par une seule instruction. Une action que la file ne connait pas laisse les
	 * envois sans tâche, que le contrôle d'intégrité nomme (`WebhookDeliveryLib::getOrphans()`).
	 *
	 * Sauf la levée qui dit que MySQL a défait la transaction du geste (`losesTransaction()`) : celle-là remonte
	 * telle quelle, le geste n'ayant plus rien à valider.
	 *
	 * @param int[] $elements Les doublons sont retirés ; une liste vide n'écrit ni ne lit rien.
	 */
	public static function emitByElements(int $reference, string $type, string $resource, array $elements): void {

		$types = WebhookLib::getTypes();

		if(array_key_exists($type, $types) === FALSE) {
			throw new \Exception('Webhook type '.$type.' is not declared');
		}

		if($types[$type] !== $resource) {
			throw new \Exception('Webhook type '.$type.' sends resource '.$types[$type].', not '.$resource);
		}

		$elements = array_values(array_unique($elements));

		if($elements === []) {
			return;
		}

		try {

			$cWebhook = WebhookLib::getActiveByReference($reference)
				->find(fn(Webhook $eWebhook) => in_array($type, $eWebhook['types'], TRUE));

			if($cWebhook->empty()) {
				return;
			}

			$merged = self::getMerged($reference, $type, $resource, $elements, $cWebhook->getIds());

			$cWebhookEvent = new \Collection();

			foreach($elements as $element) {

				$cWebhookNew = $cWebhook->find(fn(Webhook $eWebhook) => in_array($eWebhook['id'], $merged[$element], TRUE) === FALSE);

				if($cWebhookNew->empty()) {
					continue;
				}

				$eWebhookEvent = new WebhookEvent([
					'reference' => $reference,
					'type' => $type,
					'resource' => $resource,
					'element' => $element
				]);

				self::create($eWebhookEvent);

				$eWebhookEvent['cWebhook'] = $cWebhookNew;

				$cWebhookEvent[] = $eWebhookEvent;

			}

			if($cWebhookEvent->empty()) {
				return;
			}

			$messageIds = WebhookDeliveryLib::createByEvents($cWebhookEvent);

			\queue\QueueLib::pushByElements($reference, WebhookDeliveryLib::ACTION, WebhookDeliveryLib::getByMessageIds($messageIds)->getIds());

		} catch(\Throwable $throwable) {

			if(self::losesTransaction($throwable)) {
				throw $throwable;
			}

			trigger_error('Webhook event '.$type.' of reference '.$reference.' could not be recorded: '.get_class($throwable).' '.$throwable->getMessage(), E_USER_WARNING);
		}

	}

	/**
	 * Pour chaque élément, les abonnements dont l'envoi en attente reçoit ce fait au lieu d'un envoi neuf.
	 *
	 * Seul le dernier envoi en attente d'un abonnement pour un élément peut recevoir le fait, tous types
	 * confondus, et s'il porte le type émis : une commande confirmée, annulée puis confirmée de nouveau avant
	 * tout envoi doit finir sur un message de confirmation, que la fusion dans le premier envoi ferait partir avant
	 * l'annulation. « Dernier » se lit dans l'instantané du geste : un envoi d'un autre type validé par un geste
	 * concurrent après cet instantané n'est pas vu, et le fait peut fusionner dans l'envoi qui le précède. Les deux
	 * messages relisent la ressource à l'envoi et portent son état final ; seul l'ordre de leurs types peut alors
	 * ne pas suivre celui des faits (`WebhookMergeLockTest::testOtherTypeAfterTheSnapshotIsNotSeen()`).
	 *
	 * Trois lectures, dans l'ordre des verrous de `WebhookDeliveryLib::resend()` : les envois en attente sans
	 * verrou, puis ceux que l'appelant retient, relus sous verrou pour voir un essai validé depuis son instantané,
	 * puis leurs tâches sous verrou : le runner qui réserve une tâche tenue la saute, et la prendra après le geste,
	 * pour lire l'état final. Une tâche que le runner a déjà prise n'est plus en attente : son abonnement reçoit
	 * donc un envoi neuf à côté d'elle.
	 *
	 * Une levée dans ces lectures, une attente de verrou dépassée surtout, ne fait perdre aucun fait : elle part au
	 * journal, rien ne fusionne et chaque abonnement reçoit son envoi. Sauf `losesTransaction()`, qui remonte.
	 *
	 * @param int[] $webhooks Les abonnements qui reçoivent ce fait : l'envoi d'un autre ne se verrouille pas.
	 * @return array<int, int[]> Les ids des abonnements, par élément, chaque élément présent.
	 */
	private static function getMerged(int $reference, string $type, string $resource, array $elements, array $webhooks): array {

		$merged = array_fill_keys($elements, []);

		try {

			$deliveriesLast = [];

			// Par id croissant : le dernier lu est le dernier écrit
			foreach(WebhookDeliveryLib::getPendingByElements($reference, $resource, $elements) as $eWebhookDelivery) {
				$deliveriesLast[$eWebhookDelivery['element']][$eWebhookDelivery['webhook']['id']] = $eWebhookDelivery;
			}

			$candidates = [];

			foreach($deliveriesLast as $element => $deliveries) {

				foreach($deliveries as $webhookId => $eWebhookDelivery) {

					if(
						in_array($webhookId, $webhooks, TRUE) and
						$eWebhookDelivery['type'] === $type and
						$eWebhookDelivery->acceptMerge()
					) {
						$candidates[$eWebhookDelivery['id']] = [$element, $webhookId];
					}

				}

			}

			if($candidates === []) {
				return $merged;
			}

			$deliveriesLocked = \queue\TaskLib::lockPendingByElements($reference, WebhookDeliveryLib::ACTION, WebhookDeliveryLib::lockUntried(array_keys($candidates)));

			foreach($deliveriesLocked as $deliveryId) {

				[$element, $webhookId] = $candidates[$deliveryId];
				$merged[$element][] = $webhookId;

			}

		} catch(\Throwable $throwable) {

			if(self::losesTransaction($throwable)) {
				throw $throwable;
			}

			trigger_error('Webhook event '.$type.' of reference '.$reference.' could not merge into a pending delivery and is written apart: '.get_class($throwable).' '.$throwable->getMessage(), E_USER_WARNING);

			return array_fill_keys($elements, []);

		}

		return $merged;

	}

	/**
	 * Vrai pour une levée de la base après laquelle la transaction en cours n'existe plus : un interblocage
	 * (1213) ou une connexion perdue (2006, 2013), que `Database` rend en `\DeadLockException` et
	 * `\LostServerException` pour une écriture et en `\PDOException` pour une lecture, et le refus
	 * `\TransactionAbortedException` de toute requête qui suit. Une connexion perdue qui ne se rouvre pas
	 * sort en `\ConnectionDatabaseException`. La connexion refuse déjà la suite du geste
	 * et sa validation (`Database::checkTransaction()`) : remonter la levée d'origine dit la cause là où
	 * elle survient, au lieu de ce refus plus loin.
	 */
	public static function losesTransaction(\Throwable $throwable): bool {

		return (
			$throwable instanceof \DeadLockException or
			$throwable instanceof \LostServerException or
			$throwable instanceof \TransactionAbortedException or
			// Une connexion perdue que `Database::handleFailure()` n'a pas pu rouvrir
			$throwable instanceof \ConnectionDatabaseException or
			(
				$throwable instanceof \PDOException and
				// Les codes de `Database::losesTransaction()`, privée (framework/core/Database/Database.php)
				in_array($throwable->errorInfo[1] ?? NULL, [1213, 2006, 2013], TRUE)
			)
		);

	}

	/**
	 * Retire les événements d'avant `$limit`. Aucun index ne porte `createdAt` : la purge de nuit lit la
	 * table en entier, une fois, et retire au plus les événements d'une journée, ceux que la veille a fait
	 * passer la borne.
	 */
	public static function clean(string $limit): void {

		WebhookEvent::model()
			->whereCreatedAt('<', $limit)
			->delete();

	}

}
?>

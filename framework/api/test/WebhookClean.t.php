<?php
namespace api;

/**
 * La purge de nuit retire les envois et les événements de plus de `WEBHOOK_RETENTION_DAYS` jours et vide
 * les secrets précédents dont la double signature est finie.
 *
 * Lancement : dev/test package=api file=WebhookClean
 */
class WebhookCleanTest extends WebhookFixtureTest {

	const TYPE = 'api.test.clean.created';

	const TYPES = [self::TYPE];

	private function createEvent(string $createdAt): WebhookEvent {

		$eWebhookEvent = new WebhookEvent([
			'reference' => self::REFERENCE,
			'type' => self::TYPE,
			'resource' => 'testResource',
			'element' => 1,
			'createdAt' => $createdAt
		]);

		// Insertion directe : le décor veut la date de création, que le Lib pose à l'heure courante
		WebhookEvent::model()->insert($eWebhookEvent);

		return $eWebhookEvent;

	}

	public function testRetention(): void {

		$this->setClock('2026-12-15 10:00:00');

		$this->assertEquals(14, ApiSetting::WEBHOOK_RETENTION_DAYS, 'les dates du cas sont écrites pour quatorze jours');

		$eWebhook = $this->createWebhook(Webhook::ACTIVE);

		$dates = [
			'kept' => '2026-12-02 10:00:00',
			'limit' => '2026-12-01 10:00:00',
			'gone' => '2026-11-30 10:00:00',
		];

		$ids = [];

		foreach($dates as $case => $createdAt) {

			$eWebhookEvent = $this->createEvent($createdAt);

			$ids[$case] = [
				'event' => $eWebhookEvent['id'],
				'delivery' => $this->createDelivery($eWebhook, WebhookDelivery::EVENT, ['event' => $eWebhookEvent, 'createdAt' => $createdAt])['id'],
				'verify' => $this->createDelivery($eWebhook, WebhookDelivery::VERIFY, ['createdAt' => $createdAt])['id'],
			];

		}

		$this->assertEquals([3, 6], [$this->countEvents(self::REFERENCE), $this->countDeliveries(self::REFERENCE)], 'le décor est posé à ses dates');

		$limit = date('Y-m-d H:i:s', \Clock::shift('-'.ApiSetting::WEBHOOK_RETENTION_DAYS.' days'));

		WebhookDeliveryLib::clean($limit);
		WebhookEventLib::clean($limit);

		$this->assertEquals(
			[$ids['kept']['event'], $ids['limit']['event']],
			WebhookEvent::model()->whereReference(self::REFERENCE)->sort(['id' => SORT_ASC])->getColumn('id'),
			'un événement de treize jours reste, celui de quatorze jours juste aussi, celui de quinze part'
		);

		$this->assertEquals(
			[$ids['kept']['delivery'], $ids['kept']['verify'], $ids['limit']['delivery'], $ids['limit']['verify']],
			WebhookDelivery::model()->whereReference(self::REFERENCE)->sort(['id' => SORT_ASC])->getColumn('id'),
			'les envois suivent la même borne, défis compris'
		);

	}

	public function testSecretPrevious(): void {

		$this->setClock('2026-12-01 10:00:00');

		$e = $this->createWebhook(Webhook::ACTIVE);
		$eOther = $this->createWebhook(Webhook::ACTIVE);

		WebhookLib::rotate(WebhookLib::getById($e['id']));

		$this->setClock('2026-12-02 10:00:00');

		WebhookLib::clean();

		$eStored = WebhookLib::getById($e['id']);

		$this->assertDiffer(NULL, $eStored['secretPrevious'], 'à l\'heure juste de sa fin, le secret précédent signe encore');

		$this->setClock('2026-12-02 10:00:01');

		WebhookLib::clean();

		$eCleaned = WebhookLib::getById($e['id']);

		$this->assertEquals([NULL, NULL], [$eCleaned['secretPrevious'], $eCleaned['secretPreviousUntil']], 'passé sa fin, le secret précédent est vidé');
		$this->assertEquals($eStored['secret'], $eCleaned['secret'], 'le secret courant ne bouge pas');
		$this->assertEquals(2, Webhook::model()->whereReference(self::REFERENCE)->count(), 'aucun abonnement n\'est retiré');
		$this->assertEquals($eOther['secret'], WebhookLib::getById($eOther['id'])['secret'], 'ni un abonnement sans rotation touché');

	}

}
?>

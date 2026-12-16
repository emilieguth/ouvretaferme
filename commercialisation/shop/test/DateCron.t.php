<?php
namespace shop;

/**
 * Le cron de clôture des créneaux, DateLib::finish(), tourne toutes les deux secondes
 * (`cron/delivery.p.php`, `permanent@2`). Il ferme les créneaux dont la livraison est passée.
 *
 * Sa requête filtre le statut par `IN (ACTIVE, INACTIVE)` et non par `!= CLOSED` : sur un ENUM,
 * MySQL n'ouvre aucun intervalle d'index pour un `!=`, même forcé, et le cron balayait toute la
 * table (lot commercialisation/3-index-shopdate). Les deux formes ne sont équivalentes que tant
 * que chaque statut de l'enum est rangé : d'où la sentinelle STATUS_FINISH, que le test de
 * comportement confronte à la requête réelle, un créneau passé par statut déclaré.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). finish() ne prend pas
 * d'argument et parcourt toute la base : les créneaux passés non clos que la dev emprunte à la
 * production (le cron n'y tourne pas) sont clos en direct dans la transaction avant de monter
 * les fixtures. Sans cela, finish() annulerait en cascade leurs ventes panier, et un lien de
 * paiement actif sur l'une d'elles appellerait Stripe, ce qu'aucune annulation ne rattrape.
 *
 * Lancement : dev/test package=shop file=DateCron
 */
class DateCronTest extends \dev\ApiTest {

	/**
	 * Chaque statut de Date et si finish() ferme un créneau passé qui le porte. Toute valeur
	 * ajoutée à l'enum doit être rangée ici, et la requête de finish() doit suivre.
	 */
	const STATUS_FINISH = [
		Date::ACTIVE => TRUE, // la livraison est passée, les commandes ne sont plus possibles
		Date::INACTIVE => TRUE, // un créneau hors ligne dont la livraison est passée ne rouvrira pas
		Date::CLOSED => FALSE, // déjà fermé
	];

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function setUp(): void {

		parent::setUp();

		$statusesClosed = array_keys(array_filter(self::STATUS_FINISH));

		// Écriture de masse de fixture, dans la transaction du test : un tableau et non un élément,
		// select()->update($e) bornerait la mise à jour à une seule ligne.
		Date::model()
			->whereDeliveryDate('<', new \Sql('CURRENT_DATE'))
			->whereStatus('IN', $statusesClosed)
			->update(['status' => Date::CLOSED]);

	}

	private function createShop(): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique '.uniqid(),
			'fqn' => 'test-date-cron-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE
		]);

		ShopLib::create($eShop);

		return $eShop;

	}

	private function createDate(Shop $eShop, string $status, ?string $deliveryDate): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => $status,
			'orderStartAt' => NULL,
			'orderEndAt' => NULL,
			'deliveryDate' => $deliveryDate,
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	private function getStatus(Date $eDate): string {

		return Date::model()
			->select(['status'])
			->whereId($eDate)
			->get()['status'];

	}

	public function testStatusEnumIsDeclared(): void {

		$statuses = Date::model()->getPropertyEnum('status');

		foreach($statuses as $status) {
			$this->assertTrue(array_key_exists($status, self::STATUS_FINISH), 'Date::status « '.$status.' » absent de STATUS_FINISH : dire si DateLib::finish() le ferme, et aligner sa requête');
		}

		foreach(array_keys(self::STATUS_FINISH) as $status) {
			$this->assertTrue(in_array($status, $statuses, TRUE), 'STATUS_FINISH déclare « '.$status.' », qui n\'est plus une valeur de Date::status');
		}

	}

	public function testFinishFollowsDeclaration(): void {

		$eShop = $this->createShop();

		$past = date('Y-m-d', strtotime('-2 day'));

		$datesPast = [];

		foreach(array_keys(self::STATUS_FINISH) as $status) {
			$datesPast[$status] = $this->createDate($eShop, $status, $past);
		}

		$eDateToday = $this->createDate($eShop, Date::ACTIVE, date('Y-m-d'));
		$eDateFuture = $this->createDate($eShop, Date::ACTIVE, date('Y-m-d', strtotime('+3 day')));
		$eDateAlways = $this->createDate($eShop, Date::ACTIVE, NULL);

		DateLib::finish();

		foreach(self::STATUS_FINISH as $status => $closed) {

			$expected = $closed ? Date::CLOSED : $status;

			$this->assertEquals($expected, $this->getStatus($datesPast[$status]), 'créneau passé au statut « '.$status.' » : STATUS_FINISH le dit '.($closed ? 'fermé' : 'laissé tel quel').' par finish()');

		}

		$this->assertEquals(Date::ACTIVE, $this->getStatus($eDateToday), 'créneau livré aujourd\'hui');
		$this->assertEquals(Date::ACTIVE, $this->getStatus($eDateFuture), 'créneau à venir');
		$this->assertEquals(Date::ACTIVE, $this->getStatus($eDateAlways), 'créneau en continu, sans date de livraison');

	}

}
?>

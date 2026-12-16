<?php
namespace shop;

/**
 * L'interrupteur d'un mode de livraison sur une date : DateLib::updatePoint().
 *
 * Une date garde au moins un mode actif. Les ids des modes supprimés restent enregistrés sur la date
 * (les ventes passées les citent), mais ils ne comptent plus : une date qui ne garderait qu'eux ne
 * proposerait plus rien au client. Le contrôle compte donc les modes actifs de la structure, et non
 * la longueur de la liste. 137 dates de 2026 portaient déjà ce cas le 16/09 et restent telles quelles.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=DatePoint
 */
class DatePointTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	private function createShop(): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique '.uniqid(),
			'fqn' => 'test-date-point-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => TRUE
		]);

		ShopLib::create($eShop);

		return $eShop;

	}

	private function createPoint(string $name): Point {

		$ePoint = new Point([
			'name' => $name.' '.uniqid(),
			'structure' => $this->eStructure,
			'type' => Point::PLACE,
			'place' => $name
		]);

		PointLib::create($ePoint);

		return $ePoint;

	}

	private function createDate(Shop $eShop, array $points): Date {

		$deliveryDate = date('Y-m-d', strtotime('+10 days'));

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime($deliveryDate.' -3 days')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime($deliveryDate.' -1 day')),
			'deliveryDate' => $deliveryDate,
			'points' => $points,
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	private function getPoints(Date $eDate): array {

		$points = Date::model()
			->select(['points'])
			->whereId($eDate['id'])
			->get()['points'];

		sort($points);

		return $points;

	}

	/** Couper le dernier mode actif est refusé, même si la date garde l'id d'un mode supprimé. */
	public function testLastActiveRefusedDespiteDeleted(): void {

		$eShop = $this->createShop();
		$ePointActive = $this->createPoint('Marché');
		$ePointDeleted = $this->createPoint('Ferme');

		$eDate = $this->createDate($eShop, [$ePointActive['id'], $ePointDeleted['id']]);

		// La date cite le mode : il passe en statut supprimé au lieu de disparaître
		PointLib::delete($ePointDeleted);

		$this->assertEquals(Point::DELETED, PointLib::getById($ePointDeleted['id'])['status'], 'le mode cité par une date a disparu au lieu de passer en supprimé : le cas ne se monte pas');

		$pointsBefore = $this->getPoints($eDate);

		$fw = new \FailWatch();
		DateLib::updatePoint($eDate, $ePointActive, FALSE, PointLib::getByStructure($this->eStructure));

		$this->assertTrue($fw->has('Date::points.check'), 'le dernier mode actif a été retiré alors que la date ne gardait qu\'un mode supprimé');
		$this->assertEquals($pointsBefore, $this->getPoints($eDate), 'le refus a tout de même écrit la date');
		$this->assertTrue(AlertUi::getError('Date::points.check') !== NULL, 'le refus n\'a pas de message à afficher');

	}

	/** Couper un mode est accepté tant qu'un autre mode actif reste, et l'id supprimé reste enregistré. */
	public function testRemovalAcceptedWithActiveLeft(): void {

		$eShop = $this->createShop();
		$ePointKept = $this->createPoint('Marché');
		$ePointRemoved = $this->createPoint('Épicerie');
		$ePointDeleted = $this->createPoint('Ferme');

		$eDate = $this->createDate($eShop, [$ePointKept['id'], $ePointRemoved['id'], $ePointDeleted['id']]);

		PointLib::delete($ePointDeleted);

		$fw = new \FailWatch();
		DateLib::updatePoint($eDate, $ePointRemoved, FALSE, PointLib::getByStructure($this->eStructure));

		$this->assertTrue($fw->ok(), (string)$fw);

		$expected = [$ePointKept['id'], $ePointDeleted['id']];
		sort($expected);

		$this->assertEquals($expected, $this->getPoints($eDate), 'la date n\'a pas perdu le seul mode coupé');

	}

}
?>

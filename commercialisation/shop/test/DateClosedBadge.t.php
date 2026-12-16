<?php
namespace shop;

/**
 * La marque d'une livraison dont les ventes sont fermées, sur la liste des livraisons : « Fermées
 * depuis le <jour> » quand la date se connaît, « Fermées » seule sinon.
 *
 * La date ne peut venir que de la fin annoncée (`orderEndAt`, ou sur la date d'une AMAP la dernière
 * fermeture de ses contrats) : `shopDate` n'enregistre aucune date de changement d'état, donc un
 * créneau que le cron a clos après sa livraison porte « Fermées » sans date.
 *
 * Isolation : une transaction par méthode, annulée en tearDown(). Les écritures du Lib ouvrent leur
 * propre transaction, que le compteur imbrique dans celle du test.
 *
 * Lancement : dev/test package=shop file=DateClosedBadge
 */
class DateClosedBadgeTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new DateModel();
	}

	public function testClosedAtOnlyFromWindow(): void {

		$eShop = $this->createShop();

		$eDateExpired = $this->createDate($eShop, 'expired');
		$eDateClosed = $this->createDate($eShop, 'closedExpired');
		$eDateOpen = $this->createDate($eShop, 'open');

		$this->assertEquals($eDateExpired['orderEndAt'], $eDateExpired->getClosedAt(), 'une fenêtre passée dit quand la fermeture a eu lieu');

		// La fenêtre de celle-ci est passée elle aussi : sans quoi le NULL attendu viendrait de la
		// fenêtre encore ouverte et non du statut, et ne prouverait rien
		$this->assertEquals(NULL, $eDateClosed->getClosedAt(), 'un créneau clos par un geste ne le dit pas');

		$this->assertEquals(NULL, $eDateOpen->getClosedAt(), 'des ventes ouvertes ne sont pas fermées');

	}

	/**
	 * Sur la date d'une AMAP, la fin annoncée est la plus tardive des fermetures de ses contrats en
	 * commande par date (`ordersDeadline`), que les pages posent avant l'écran : le jour dit est le
	 * sien, et une date dont la fenêtre est passée n'est pas fermée tant qu'un contrat prend encore des
	 * commandes. `ordersDeadline` est posé à la main comme `\amap\ContractLib::fillOrdersDeadline()`
	 * le pose : seules les lectures de la date sont éprouvées ici, `getClosedAt()` et les deux qui
	 * disent la vente terminée ou dans ses dernières minutes (`isExpiredShown()`,
	 * `isOrderSoonExpiredShown()`).
	 */
	public function testClosedAtFollowsTheLastContractClosing(): void {

		$eShop = $this->createShop();

		$eDateLater = $this->createDate($eShop, 'expired');
		$eDateLater['ordersDeadline'] = date('Y-m-d H:i:s', strtotime($eDateLater['orderEndAt'].' + 1 day'));

		$this->assertEquals($eDateLater['ordersDeadline'], $eDateLater->getClosedAt(), 'la fermeture dite n\'est pas celle du dernier contrat');

		$eDateOpen = $this->createDate($eShop, 'expired');
		$eDateOpen['ordersDeadline'] = date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 1 day'));

		$this->assertEquals(NULL, $eDateOpen->getClosedAt(), 'une date dont un contrat prend encore des commandes est dite fermée');
		$this->assertEquals([TRUE, FALSE], [$eDateOpen->isExpired(), $eDateOpen->isExpiredShown()], 'la vente est dite terminée alors qu\'un contrat prend encore des commandes');

		$eDateSoon = $this->createDate($eShop, 'expired');
		$eDateSoon['ordersDeadline'] = date('Y-m-d H:i:s', strtotime(\Clock::datetime().' + 10 minutes'));

		$this->assertEquals([FALSE, TRUE], [$eDateSoon->isOrderSoonExpired(), $eDateSoon->isOrderSoonExpiredShown()], 'les dernières minutes ne suivent pas la fermeture du dernier contrat');

	}

	public function testBadgeCarriesTheDateOnlyWhenItIsKnown(): void {

		$eShop = $this->createShop();

		$eDateExpired = $this->createDate($eShop, 'expired');
		$eDateClosed = $this->createDate($eShop, 'closedExpired');

		$expired = $this->getRowMark($eShop, $eDateExpired);
		$closed = $this->getRowMark($eShop, $eDateClosed);

		$day = \util\DateUi::textual(substr($eDateExpired['orderEndAt'], 0, 10), \util\DateUi::DAY_MONTH);

		$this->assertTrue(str_contains($expired, $day), 'la fenêtre passée date le badge : '.$expired);
		$this->assertTrue($closed !== '' and str_contains($closed, $day) === FALSE, 'le créneau clos par un geste garde le badge sans date : '.$closed);

	}

	private function getRowMark(Shop $eShop, Date $eDate): string {

		$method = new \ReflectionMethod(DateUi::class, 'getDeckRowMark');

		return $method->invoke(new DateUi(), $eShop, $eDate);

	}

	private function createShop(): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique prolongée '.uniqid(),
			'fqn' => 'test-extend-'.uniqid(),
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE,
			'hasPoint' => FALSE,
			'customDisplay' => Shop::LINE,
			'productInput' => Shop::PLUS_MINUS
		]);

		ShopLib::create($eShop);

		// Les routes exigent un membre qui gère la structure, pas l'utilisateur de l'API
		\user\ConnectionLib::setOnline($this->getAdmin());

		$eShop = ShopLib::getById($eShop['id']);

		// La structure telle que l'écran des livraisons la charge (`ShopLib::getList()`) : la marque d'une livraison
		// demande son type, pour savoir si l'AMAP a éteint sa boutique (`Shop::isClosedToCustomers()`).
		$eShop['structure'] = \structure\StructureLib::getById($eShop['structure']['id']);

		return $eShop;

	}

	/**
	 * Une livraison dans l'un des états d'EXTENDABLE, livrée dans `$week` semaines. La fenêtre est
	 * posée en direct sur le modèle : `build()` refuse une fermeture passée, que trois de ces états
	 * demandent.
	 */
	private function createDate(Shop $eShop, string $state, int $deliveryIn = 14): Date {

		$deliveryDate = date('Y-m-d', strtotime(\Clock::date().' + '.$deliveryIn.' days'));

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d', strtotime($deliveryDate.' - 3 days')).' 08:00:00',
			'orderEndAt' => date('Y-m-d', strtotime($deliveryDate.' - 1 day')).' 23:59:00',
			'deliveryDate' => $deliveryDate,
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		$values = match($state) {
			'open' => ['orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 day'))],
			'expired' => [
				'orderStartAt' => date('Y-m-d H:i:s', strtotime('-10 days')),
				'orderEndAt' => date('Y-m-d H:i:s', strtotime('-2 days'))
			],
			'closedExpired' => [
				'status' => Date::CLOSED,
				'orderStartAt' => date('Y-m-d H:i:s', strtotime('-10 days')),
				'orderEndAt' => date('Y-m-d H:i:s', strtotime('-2 days'))
			]
		};

		if($values !== []) {

			Date::model()
				->select(array_keys($values))
				->update($eDate->merge($values));

		}

		return DateLib::getById($eDate['id']);

	}

}

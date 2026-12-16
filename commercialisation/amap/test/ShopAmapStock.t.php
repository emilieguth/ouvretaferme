<?php
namespace amap;

/**
 * Le stock d'une offre sur la boutique d'une AMAP se dit à qui lit la date, qu'il puisse y commander
 * ou non. Avant, `OfferUi::getBuyInfos()` ne le disait que sous un panier : le bureau et les
 * producteurs, qui lisent la boutique sans y commander (`Sale::canBasket()`), ne voyaient pas
 * « Rupture de stock » sur une offre à zéro.
 *
 * Ce qui se prouve, sous le bureau, le producteur qui participe et l'adhérent actif, la date lue par
 * sa route :
 * - boutique qui montre les ruptures (`outOfStock` à `SHOW`), l'offre à zéro est sur la date, en
 *   rupture (`Offer::getStockState()`), et ses informations d'achat ne sont pas vides, panier ou non ;
 * - boutique qui les masque (`HIDE`), l'offre à zéro n'est pas sur la date.
 *
 * Lancement : dev/test package=amap file=ShopAmapStock
 */
class ShopAmapStockTest extends SubscriptionFixtureTest {

	const PROFILES = [
		'bureau' => 'le bureau',
		'producer' => 'le producteur qui participe',
		'member' => 'l\'adhérent actif'
	];

	public function testOutOfStockIsToldWhenTheShopShowsIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage(\shop\Shop::SHOW);

		foreach(self::PROFILES as $profile => $label) {

			$this->play($profile, $scene);

			$data = $this->readDate($scene);

			if($this->assertDecorPresent(isset($data->eDateSelected), $label.' lit la date') === FALSE) {
				return;
			}

			$eOffer = $this->findOffer($data->eDateSelected, $scene['eProduct']);

			$this->assertTrue($eOffer->notEmpty(), $label.' ne voit pas l\'offre en rupture sur une boutique qui montre les ruptures');

			if($eOffer->empty()) {
				continue;
			}

			$this->assertEquals(\catalog\Offer::STOCK_STATE_OUT, $eOffer->getStockState($data->eShop), $label.' ne lit pas la rupture de l\'offre');
			$this->assertTrue(new \catalog\OfferUi()->getBuyInfos($data->eShop, $data->eDateSelected, $eOffer, $data->canBasket) !== '', $label.' n\'a aucune information d\'achat sur l\'offre en rupture');

		}

	}

	public function testOutOfStockIsHiddenWhenTheShopHidesIt(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$scene = $this->stage(\shop\Shop::HIDE);

		foreach(self::PROFILES as $profile => $label) {

			$this->play($profile, $scene);

			$data = $this->readDate($scene);

			if($this->assertDecorPresent(isset($data->eDateSelected), $label.' lit la date') === FALSE) {
				return;
			}

			$this->assertTrue($this->findOffer($data->eDateSelected, $scene['eProductInStock'])->notEmpty(), 'témoin : '.$label.' ne voit pas l\'offre en stock');
			$this->assertTrue($this->findOffer($data->eDateSelected, $scene['eProduct'])->empty(), $label.' voit l\'offre en rupture sur une boutique qui masque les ruptures');

		}

	}

	// ---- Décor

	/** La scène de la souscription, la boutique de l'AMAP réglée sur `$outOfStock`, une offre à zéro et une offre en stock sur la première date. */
	private function stage(string $outOfStock): array {

		$this->connect($this->userProducer);

		[$eStructureAmap, , , , $cDistribution] = $this->scene();

		$this->enableShop($eStructureAmap);

		$eShop = \shop\ShopLib::getById($this->shop($eStructureAmap)['id']);
		$eShop['outOfStock'] = $outOfStock;

		$this->inStructure($eStructureAmap, fn() => \shop\ShopLib::update($eShop, ['outOfStock']));

		$eDate = \shop\DateLib::getById($this->nth($cDistribution, 0)['shopDate']['id']);

		return [
			'eStructureAmap' => $eStructureAmap,
			'eShop' => $eShop,
			'eDate' => $eDate,
			'eProduct' => $this->offerOnDate($eDate, 0.0),
			'eProductInStock' => $this->offerOnDate($eDate, 20.0)
		];

	}

	/**
	 * Un produit du producteur offert en direct sur la date avec le stock `$available`, comme
	 * `ShopAmapAccessTest::offerOnDate()` : une offre de date sans catalogue lit son propre `available`.
	 */
	private function offerOnDate(\shop\Date $eDate, float $available): \product\Product {

		$eProductCreated = $this->product(5.0);

		return $this->inStructure($eProductCreated['structure'], function() use($eProductCreated, $eDate, $available) {

			$eProduct = \product\ProductLib::getById($eProductCreated['id']);

			// Sans build(), qui vérifierait le prix et le stock saisis : une offre de date n'a pas de liste de propriétés hors API (`OfferLib::getPropertiesCreate()`), et le cas éprouve la lecture de la date, pas la saisie.
			\catalog\OfferLib::create(new \catalog\Offer([
				'structure' => $eProduct['structure'],
				'type' => $eDate['type'],
				'date' => $eDate,
				'catalog' => new \catalog\Catalog(),
				'product' => $eProduct,
				'packaging' => NULL,
				'price' => 5.0,
				'priceInitial' => NULL,
				'priceSteps' => [],
				'available' => $available
			]));

			return $eProduct;

		});

	}

	/** Le compte `userEmployee` dans un profil, chacun retirant d'abord ce que le précédent a posé. */
	private function play(string $profile, array $scene): void {

		$eUser = $this->getUser($this->userEmployee);
		$eStructureAmap = $scene['eStructureAmap'];

		$cMember = \structure\Member::model()
			->select(\structure\Member::getSelection())
			->whereUser($eUser)
			->whereStructure('IN', [$this->amap, $this->structureFirst])
			->getCollection();

		foreach($cMember as $eMember) {
			\structure\MemberLib::delete($eMember);
		}

		$eCustomerExisting = \selling\CustomerLib::getByUserAndStructure($eUser, $eStructureAmap);

		if($eCustomerExisting->notEmpty()) {
			$eCustomerExisting['user'] = new \user\User();
			\selling\CustomerLib::update($eCustomerExisting, ['user']);
		}

		switch($profile) {

			case 'bureau' :
				$this->addMember($eStructureAmap, $eUser);
				break;

			case 'producer' :
				$this->addMember($this->getStructure($this->structureFirst), $eUser);
				break;

			case 'member' :
				$this->customer($eStructureAmap, 'Adhérent', $eUser, 'zzstock.adherent@example.org');
				break;

		}

		$this->connect($this->userEmployee);

	}

	private function addMember(\structure\Structure $eStructure, \user\User $eUser): void {

		$this->inStructure($eStructure, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getOne($eStructure, 'admin'),
			'status' => \structure\Member::IN
		])));

	}

	/** Ce que la route de la date prépare, à l'ouverture de ses commandes. */
	private function readDate(array $scene): \stdClass {

		$this->setClock($scene['eDate']['orderStartAt']);
		$this->forgetSeed();

		$data = new \stdClass();
		$data->isLogged = TRUE;

		$action = $this->executePageAction('shop/public/'.$scene['eShop']['fqn'].'/'.$scene['eDate']['id'], [], 'GET', $data);

		if(($action instanceof \ViewAction) === FALSE) {
			return new \stdClass();
		}

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** L'offre du produit sur la date, quel que soit l'index que la boutique lui donne (`OfferLib::applyIndexing()`). */
	private function findOffer(\shop\Date $eDate, \product\Product $eProduct): \catalog\Offer {

		$search = function(\Collection $c) use(&$search, $eProduct): \catalog\Offer {

			foreach($c as $value) {

				if($value instanceof \Collection) {

					$eOffer = $search($value);

					if($eOffer->notEmpty()) {
						return $eOffer;
					}

				} else if($value['product']->is($eProduct)) {
					return $value;
				}

			}

			return new \catalog\Offer();

		};

		return $search(match($eDate['productsIndex']) {
			'product' => $eDate['cOffer'],
			'category', 'structure', 'department' => $eDate['ccOffer']
		});

	}

}
?>

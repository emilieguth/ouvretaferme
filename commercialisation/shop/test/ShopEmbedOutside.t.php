<?php
namespace shop;

/**
 * La boutique réservée au site de sa structure mène à ce site, d'un renvoi que le navigateur ne garde pas. Juste après une
 * connexion, elle le nomme d'abord (`\main\OutsideLib`), et une boutique ordinaire s'ouvre dans les deux cas.
 *
 * Lancement : dev/test package=shop file=ShopEmbedOutside
 */
class ShopEmbedOutsideTest extends ShopPageFixtureTest {

	const URL = 'https://site.example.org/boutique';

	public function tearDown(): void {

		\session\SessionLib::clean();

		parent::tearDown();

	}

	public function testEmbeddedShop(): void {

		$eShop = $this->createShop();
		$eUser = $this->createCustomerUser();

		ShopLib::update($this->buildEmbed($eShop), ['embedUrl', 'embedOnly']);

		foreach(['', ':dates'] as $route) {

			\main\OutsideLib::close();
			$this->assertEquals([\RedirectAction::class, self::URL, 'HTTP/1.1 302 Found'], $this->open($eShop, $route, $eUser), 'la page '.$route.' mène au site');

			\main\OutsideLib::open();
			$this->assertEquals([\ViewAction::class, self::URL, NULL], $this->open($eShop, $route, $eUser), 'juste après une connexion, la page '.$route.' nomme le site');

		}

	}

	/** Ouverte dans le site de sa structure, ou ses dates par qui la gère, la boutique s'affiche. */
	public function testEmbeddedShopIsReadInPlace(): void {

		$eShop = $this->createShop();

		ShopLib::update($this->buildEmbed($eShop), ['embedUrl', 'embedOnly']);

		foreach([
			['', ['embed' => ''], $this->createCustomerUser(), 'la page dans le site'],
			[':dates', ['embed' => ''], $this->createCustomerUser(), 'les dates dans le site'],
			[':dates', [], new \user\User(), 'les dates pour qui gère la boutique'],
		] as [$route, $get, $eUser, $case]) {

			\main\OutsideLib::close();
			$this->assertEquals([\ViewAction::class, NULL, NULL], $this->open($eShop, $route, $eUser, $get), $case);

			\main\OutsideLib::open();
			$this->assertEquals([\ViewAction::class, NULL, NULL], $this->open($eShop, $route, $eUser, $get), $case.', juste après une connexion');

		}

	}

	public function testOrdinaryShop(): void {

		$eShop = $this->createShop();
		$eUser = $this->createCustomerUser();

		foreach(['', ':dates'] as $route) {

			\main\OutsideLib::open();
			$this->assertEquals([\ViewAction::class, NULL, NULL], $this->open($eShop, $route, $eUser), 'juste après une connexion, la page '.$route.' s\'ouvre');

		}

	}

	private function buildEmbed(Shop $eShop): Shop {

		$eShop = ShopLib::getById($eShop['id']);

		$fw = new \FailWatch();

		$eShop->build(['embedUrl', 'embedOnly'], ['embedUrl' => self::URL, 'embedOnly' => '1'], new \PropertyList('update'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('boutique refusée : '.json_encode($fw->get())));

		return $eShop;

	}

	/** Un compte vide est celui de l'administrateur (`executePage()`). Rend l'action levée, le site où elle mène ou qu'elle nomme, et son statut. */
	private function open(Shop $eShop, string $route, \user\User $eUser, array $get = []): array {

		[$data, $action] = $this->executePage('shop/public/'.$eShop['fqn'].$route, $get, $eUser);

		if($action instanceof \RedirectAction) {
			return [\RedirectAction::class, new \ReflectionProperty($action, 'url')->getValue($action), new \ReflectionProperty($action, 'httpStatus')->getValue($action)];
		}

		return [($action === NULL) ? 'aucune action' : get_class($action), $data->outsideUrl ?? NULL, NULL];

	}

	/** Un compte sans droit sur la structure, à qui la page de la boutique répond comme à un client. */
	private function createCustomerUser(): \user\User {

		// Sans build(), qui contrôlerait la forme et l'unicité de l'adresse : neuve, dans un domaine réservé
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Boutique',
			'email' => 'zztest.embed.'.uniqid().'@example.org',
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE,
			'status' => \user\User::ACTIVE
		]);

		\user\UserLib::create($eUser);

		return \user\UserLib::getById($eUser['id']);

	}

}
?>

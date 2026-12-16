<?php
namespace shop;

/**
 * L'adresse d'une boutique (Shop.fqn) est une URL et une clé unique en ascii_bin.
 *
 * Deux règles s'y prouvent, nées d'un signalement Discord du 08/09/2026 : une boutique créée
 * « GaiarAmapei » ne pouvait plus être renommée « gaiaramapei », l'adresse étant tenue par une
 * boutique supprimée, tandis que l'URL en minuscules ne menait nulle part.
 *
 * 1. build() ramène l'adresse en minuscules, à la création comme à la modification ;
 * 2. une boutique supprimée qui garde sa ligne pour ses créneaux rend son adresse.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=shop file=ShopFqn
 */
class ShopFqnTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ShopModel();
	}

	/** Le nom est unique par structure et la suppression ne le rend pas : chaque boutique a le sien. */
	private function createShop(string $fqn): Shop {

		\user\ConnectionLib::setOnline(\user\UserLib::getById(\user\UserSetting::$apiUserId));

		$eShop = new Shop([
			'name' => 'Boutique '.uniqid(),
			'fqn' => $fqn,
			'structure' => $this->eStructure,
			'type' => Shop::PRIVATE,
			'shared' => FALSE
		]);

		ShopLib::create($eShop);

		return $eShop;

	}

	private function createDate(Shop $eShop): Date {

		$eDate = new Date([
			'shop' => $eShop,
			'type' => Date::PRIVATE,
			'structure' => $this->eStructure,
			'status' => Date::ACTIVE,
			'orderStartAt' => date('Y-m-d H:i:s', strtotime('-1 hour')),
			'orderEndAt' => date('Y-m-d H:i:s', strtotime('+2 day')),
			'deliveryDate' => date('Y-m-d', strtotime('+3 day')),
			'points' => [],
			'catalogs' => [],
			'source' => 'date-catalog'
		]);

		DateLib::create($eDate);

		return $eDate;

	}

	public function testBuildLowercasesFqnOnCreate(): void {

		$eShop = new Shop(['structure' => $this->eStructure]);

		$fw = new \FailWatch();
		$eShop->build(['fqn'], ['fqn' => 'Test-Fqn-MAJUSCULES'], new \PropertyList('create'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals('test-fqn-majuscules', $eShop['fqn']);

	}

	public function testBuildLowercasesFqnOnUpdateAndKeepsOldFqn(): void {

		$eShop = new Shop(['structure' => $this->eStructure, 'fqn' => 'test-fqn-ancienne']);

		$fw = new \FailWatch();
		$eShop->build(['fqn'], ['fqn' => 'Test-Fqn-Nouvelle'], new \PropertyList('update'));
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertEquals('test-fqn-nouvelle', $eShop['fqn']);
		$this->assertEquals('test-fqn-ancienne', $eShop['oldFqn']);

	}

	/** Sans créneau, la ligne disparaît : l'adresse est libre par construction. */
	public function testDeleteWithoutDateRemovesRow(): void {

		$eShop = $this->createShop('test-fqn-sans-creneau');

		ShopLib::delete($eShop);

		$this->assertTrue(ShopLib::getById($eShop['id'])->empty());

	}

	/** Avec un créneau, la ligne reste en DELETED et l'adresse est rendue. */
	public function testDeleteWithDateReleasesFqn(): void {

		$eShop = $this->createShop('test-fqn-avec-creneau');
		$this->createDate($eShop);

		ShopLib::delete($eShop);

		$eShopDeleted = ShopLib::getById($eShop['id']);
		$this->assertEquals(Shop::DELETED, $eShopDeleted['status']);
		$this->assertEquals('deleted-'.$eShop['id'], $eShopDeleted['fqn']);

		$this->assertTrue(ShopLib::getByFqn('test-fqn-avec-creneau')->empty());

	}

	/** Le cas du signalement : l'adresse d'une boutique supprimée se réutilise. */
	public function testFqnOfDeletedShopCanBeReused(): void {

		$eShop = $this->createShop('test-fqn-reutilisee');
		$this->createDate($eShop);
		ShopLib::delete($eShop);

		$fw = new \FailWatch();
		$eShopNew = $this->createShop('test-fqn-reutilisee');
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		$this->assertDiffer($eShop['id'], $eShopNew['id']);
		$this->assertEquals($eShopNew['id'], ShopLib::getByFqn('test-fqn-reutilisee')['id']);

	}

	/**
	 * L'adresse d'administration d'une boutique porte le message de succès qu'on lui confie.
	 *
	 * Deux messages n'arrivaient jamais : `/ferme/{id}/boutiques` redirige vers la boutique quand la
	 * structure n'en a qu'une, et la redirection ne reportait pas `?success=`. Quitter une boutique
	 * collective (`Share::deletedSelf`) ou supprimer une boutique (`Shop::deleted`) laissait donc la
	 * structure sur sa dernière boutique, sans un mot. Un troisième, `Date::deleted`, était perdu par
	 * un séparateur : `&success=` posé sur une adresse qui ne portait pas encore de `?`.
	 */
	public function testAdminUrlKeepsSuccess(): void {

		$eStructure = new \structure\Structure(['id' => 11]);
		$eShop = new Shop(['id' => 21]);

		$this->assertEquals('/ferme/11/boutique/21?success=shop%5CShare%3A%3AdeletedSelf', ShopUi::adminUrl($eStructure, $eShop, 'shop\\Share::deletedSelf'), 'le message du départ vient avec l\'adresse');
		$this->assertEquals('/ferme/11/boutique/21', ShopUi::adminUrl($eStructure, $eShop), 'sans message à porter, l\'adresse reste nue');
		$this->assertEquals('/ferme/11/boutique/21?success=a%26b%3Dc', ShopUi::adminUrl($eStructure, $eShop, 'a&b=c'), 'et une valeur ne peut pas injecter un second paramètre');

		// Le séparateur : l'adresse ne porte pas de « ? », un « & » posé derrière tombait dans le chemin
		$this->assertEquals(NULL, parse_url(ShopUi::adminUrl($eStructure, $eShop), PHP_URL_QUERY), 'l\'adresse nue n\'a pas de requête, donc un « & » concaténé ne peut pas en ouvrir une');
		$this->assertEquals('success=shop%5CDate%3A%3Adeleted', parse_url(ShopUi::adminUrl($eStructure, $eShop, 'shop\\Date::deleted'), PHP_URL_QUERY), 'le message de la suppression d\'une date arrive bien en requête');

	}

	/**
	 * La route /ferme/{id}/boutiques reporte le message de succès quand elle redirige vers l'unique
	 * boutique d'une structure.
	 *
	 * testAdminUrlKeepsSuccess() éprouve l'adresse ; celui-ci éprouve la route, parce qu'un retrait
	 * de GET('success') dans la route laisserait le premier vert. La vraie closure est exécutée par
	 * Page::execute(), qui laisse remonter la redirection au lieu de la jouer.
	 *
	 * Le décor pose une boutique personnelle et ramène la structure de référence à celle-là seule dans
	 * la transaction : statuts posés en direct, parce que c'est l'état « une seule boutique restante »
	 * qu'on veut, et non les effets de bord d'une suppression par ShopLib.
	 */
	public function testSellingShopRouteKeepsSuccess(): void {

		$this->createShop('test-fqn-route-'.uniqid());

		// La route lit la structure par StructureLib::load(), qui exige un membre : le porteur du
		// jeton de dev l'est de la structure de référence
		\user\ConnectionLib::setOnline($this->getAdmin());

		$cShop = Shop::model()
			->select('id')
			->whereStructure($this->eStructure)
			->whereShared(FALSE)
			->whereStatus('!=', Shop::DELETED)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$this->assertTrue($cShop->count() >= 1, 'la structure de référence n\'a aucune boutique personnelle : le décor de la route ne peut pas se monter');

		$eShopKept = $cShop->first();

		Shop::model()
			->whereStructure($this->eStructure)
			->whereId('!=', $eShopKept)
			->update(['status' => Shop::DELETED]);

		Share::model()
			->whereStructure($this->eStructure)
			->delete();

		$ccShop = ShopLib::getList($this->eStructure);
		$this->assertTrue($ccShop['admin']->empty() and $ccShop['selling']->count() === 1, 'le décor ramène bien la structure à une seule boutique');

		$expected = ShopUi::adminUrl($this->eStructure, $eShopKept);

		$this->assertEquals($expected.'?success=shop%5CShare%3A%3AdeletedSelf', $this->runSellingShopRoute(['success' => 'shop\\Share::deletedSelf']), 'le message du départ traverse la redirection');
		$this->assertEquals($expected, $this->runSellingShopRoute([]), 'sans message, la redirection reste nue');

	}

	/** Exécute la route comme HttpRoute le ferait, et rend l'adresse vers laquelle elle redirige. */
	private function runSellingShopRoute(array $get): string {

		// Le lanceur exécute tous les fichiers du package dans un seul processus : la méthode est
		// reposée à la sortie, sinon les fichiers suivants en héritent
		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'GET');

		$_GET = $get;

		// HttpRoute pose LIME_URL, pas le lanceur de tests : ConnectionLib::checkLogged() la lit en
		// valeur par défaut d'argument, qui s'évalue même quand l'utilisateur est connecté
		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		try {
			\Page::execute(\Route::getCompatiblePages('ferme/'.$this->eStructure['id'].'/boutiques'), new \stdClass());
		} catch(\RedirectAction $action) {
			return $this->getRedirectUrl($action);
		} catch(\Action $action) {
			// L'autre branche de la même route rend la liste au lieu de rediriger : c'est la régression
			// la plus probable, et une ViewAction ne porte aucun message que le rapport afficherait
			$this->assertFail('la route n\'a pas redirigé vers l\'unique boutique, elle a rendu '.get_class($action));
			return '';
		} finally {
			$_GET = [];
			$method->setValue(NULL, $methodBefore);
		}

		$this->assertFail('la route n\'a levé aucune action');
		return '';

	}

	/**
	 * Le message de succès d'une création de date dit « copiée » pour une copie et « créée » sinon.
	 *
	 * Il disait « copiée » à chaque fois : la page lisait `copied` dans GET() alors que le formulaire le
	 * poste en champ caché, et le ternaire était inversé. Les deux défauts se compensaient sur une vraie
	 * copie ; en corriger un seul rendait le message faux dans les deux cas. Le vrai `doCreate` est
	 * exécuté, sur une boutique neuve et une ligne En continu, pour que le formulaire ne réclame que les
	 * clés qu'on lui donne.
	 */
	public function testDateCreateSuccessSaysCopiedOrCreated(): void {

		$eShop = $this->createShop('test-fqn-copie-'.uniqid());
		$eShop['hasPoint'] = FALSE;
		Shop::model()->select(['hasPoint'])->update($eShop);

		// createShop() se connecte avec l'utilisateur de l'API ; la page de création exige un membre
		// qui gère la structure
		\user\ConnectionLib::setOnline($this->getAdmin());

		$eCatalog = new \catalog\Catalog(['structure' => $this->eStructure]);
		$eCatalog->build(\catalog\CatalogLib::getPropertiesCreate(), ['name' => 'Catalogue création '.uniqid(), 'type' => \catalog\Catalog::PRIVATE, 'availability' => \catalog\Catalog::CUSTOM], new \PropertyList('create'));
		\catalog\CatalogLib::create($eCatalog);
		// CatalogLib::getByStructure() passe par le cache par structure de CatalogCrud : vidé pour voir le catalogue créé
		new \ReflectionProperty(\catalog\CatalogCrud::class, 'cache')->setValue(NULL, []);

		$cCatalog = \catalog\CatalogLib::getForShop($eShop, $eShop['type']);
		$this->assertTrue($cCatalog->notEmpty(), 'le catalogue du décor n\'est pas proposé à la boutique : la création de date ne peut pas se monter');

		$this->assertEquals('shop\\Date::copied', $this->runDateCreate($eShop, $cCatalog->first(), copied: TRUE), 'une copie dit « copiée »');

		Date::model()->whereShop($eShop)->whereDeliveryDate(NULL)->delete();

		$this->assertEquals('shop\\Date::created', $this->runDateCreate($eShop, $cCatalog->first(), copied: FALSE), 'une création de zéro dit « créée »');

	}

	/** Exécute le vrai `shop/date:doCreate` et rend le message de succès porté par la redirection. */
	private function runDateCreate(Shop $eShop, \catalog\Catalog $eCatalog, bool $copied): string {

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, 'POST');

		// `shop/date:doCreate` suit la convention package/page:action et ne figure pas dans les routes
		// déclarées : getCompatiblePages() ne la trouve pas, getPages() la résout
		$getPages = new \ReflectionMethod(\Page::class, 'getPages');

		$_POST = [
			'shop' => $eShop['id'],
			'structure' => $this->eStructure['id'],
			'continuous' => '1',
			'source' => 'date-catalog',
			'catalogs' => [$eCatalog['id']],
			'copied' => $copied ? '1' : '0'
		];
		$_REQUEST = $_POST;

		try {
			\Page::execute($getPages->invoke(NULL, 'shop/date:doCreate'), new \stdClass());
		} catch(\RedirectAction $action) {
			parse_str((string)parse_url($this->getRedirectUrl($action), PHP_URL_QUERY), $query);
			return $query['success'] ?? '';
		} catch(\Action $action) {
			$this->assertFail('la création n\'a pas redirigé, elle a rendu '.get_class($action));
			return '';
		} finally {
			$_POST = [];
			$_REQUEST = [];
			$method->setValue(NULL, $methodBefore);
		}

		$this->assertFail('la création n\'a levé aucune action');
		return '';

	}

	private function getRedirectUrl(\RedirectAction $action): string {

		$url = new \ReflectionProperty($action, 'url');

		return $url->getValue($action);

	}

}
?>

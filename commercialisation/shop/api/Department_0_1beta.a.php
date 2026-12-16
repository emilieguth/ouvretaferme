<?php
namespace shop;

/**
 * Les rayons d'une boutique collective : ils regroupent les catalogues des producteurs sous un même
 * intitulé, quand l'animateur choisit de présenter son étal par rayon plutôt que par producteur ou
 * par produit (shop\Shop.sharedGroup).
 *
 * Ils n'existent donc que sur une boutique collective, et ne relèvent que de l'animateur :
 * Department::canRead() renvoie au canWrite() de la boutique. Un producteur qui participe ne les voit
 * pas, alors qu'il voit la boutique, d'où le cadrage sur les boutiques possédées et non sur celles
 * que rend shopList.
 *
 * La position se calcule à la création (DepartmentLib::create()) et se réordonne depuis l'écran ;
 * l'API la rend sans permettre de la changer.
 */
class Department_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->create('shopDepartment');
		$this->read('shopDepartment/{id}');
		$this->update('shopDepartment/{id}');

		/**
		 * DepartmentLib::delete() replace les catalogues du rayon supprimé hors rayon et renumérote
		 * les suivants : la suppression n'est pas un simple effacement de ligne.
		 */
		$this->delete('shopDepartment/{id}');

		$this->element(
			'shop\Department',
			fn() => [
				'id', 'name', 'icon', 'shop', 'catalogs', 'position'
			]
		);

	}

	/**
	 * La boutique n'est pas dans les propriétés construites : elle est posée ici depuis le corps, comme
	 * l'écran web la lit dans l'URL avant de valider canWrite(). Le contrôle porte sur la propriété de
	 * la boutique, pas sur sa lecture : un rayon ne s'ajoute qu'à une boutique que l'on anime. Qu'elle
	 * soit collective relève de l'état du rayon à naître, et vit donc dans Department::acceptCreate(),
	 * que le socle appelle ensuite, après le droit, `Department::canWrite()`, qui se lit sur cette boutique.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		if(array_key_exists('shop', $data->body) === FALSE) {
			throw new \ApiException('Missing shop', 'missing_shop', 400);
		}

		$eShop = self::getOwnedShopModel($data)
			->select(Shop::getSelection())
			->whereId($data->body['shop'])
			->get();

		if($eShop->empty()) {
			throw new \ApiException('Unknown shop', 'unknown_shop', 404);
		}

		$data->e['shop'] = $eShop;

	}

	public function getNewModel(\ApiData $data): DepartmentModel {

		return new DepartmentModel()
			->whereShop('IN', self::getOwnedShopModel($data)->getColumn('id'));

	}

	public function getNewElement(\ApiData $data): Department {

		return new Department([
			'shop' => new Shop()
		]);

	}

	/** Les boutiques que la structure du jeton anime, à l'exclusion de celles où elle ne fait que vendre. */
	private static function getOwnedShopModel(\ApiData $data): ShopModel {

		return new ShopModel()
			->whereStructure($data->eStructure)
			->whereStatus('!=', Shop::DELETED);

	}

}
?>

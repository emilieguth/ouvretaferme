<?php
namespace shop;

/**
 * Le rattachement d'un catalogue à une boutique collective. C'est par là qu'un producteur qui
 * participe met ses produits sur l'étal commun : les 279 rattachements de la base de développement
 * portent tous sur une boutique collective, aucun sur une boutique personnelle, où le catalogue se
 * choisit créneau par créneau.
 *
 * Deux structures y ont affaire, et l'API les sert toutes deux : le producteur, pour ses propres
 * catalogues, et l'animateur, pour ceux de tous ses participants. C'est le partage que fait déjà
 * Range::canWrite(), qui accepte la structure du rattachement comme celle de la boutique.
 *
 * Le statut décide de la suite : un rattachement automatique suit les créneaux à venir, un
 * rattachement manuel ne vaut que pour ceux qui ont été désignés à la création.
 */
class Range_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->create('shopRange');
		$this->read('shopRange/{id}');
		$this->update('shopRange/{id}');

		/**
		 * La suppression laisse le catalogue sur les créneaux qui le portent déjà. Les en retirer est
		 * l'autre geste de l'écran (RangeLib::dissociate(), qui demande à l'utilisateur de trancher) :
		 * il ne se déduit pas d'un DELETE, et n'est donc pas exposé sous ce verbe.
		 */
		$this->delete('shopRange/{id}');

		$this->element(
			'shop\Range',
			fn() => [
				'id', 'shop', 'structure', 'catalog', 'department', 'status'
			]
		);

	}

	/**
	 * La boutique, la structure et les deux collections que build() interroge sont posées avant lui.
	 * ModuleApi::load() appelle getNewElement() sans connaître le corps, et les callbacks de Range
	 * vérifient le catalogue contre ceux que la structure peut proposer, et les créneaux contre ceux
	 * qui restent à venir : sans ces collections, la construction lèverait sur une propriété absente.
	 *
	 * Une boutique où la structure du jeton ne vend pas se refuse ici comme inconnue, ce que dit
	 * ShareLib::match(). `ModuleApi` juge ensuite Range::canCreate() sur la boutique posée : gérer la structure
	 * du jeton, qui y participe (Shop::canShareRead()). Range::canWrite() accepte qui gère la boutique ou la
	 * structure du rattachement, et sous un jeton la personne ne gère que la structure du jeton.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		if(array_key_exists('shop', $data->body) === FALSE) {
			throw new \ApiException('Missing shop', 'missing_shop', 400);
		}

		$eShop = new ShopModel()
			->select(Shop::getSelection())
			->whereStatus('!=', Shop::DELETED)
			->whereId($data->body['shop'])
			->get();

		if(
			$eShop->empty() or
			$eShop->isShared() === FALSE or
			ShareLib::match($eShop, $data->eStructure) === FALSE
		) {
			throw new \ApiException('Unknown shop', 'unknown_shop', 404);
		}

		$data->e['shop'] = $eShop;
		$data->e['cCatalog'] = \catalog\CatalogLib::getForRange($data->eStructure, $eShop);
		$data->e['cDateAvailable'] = DateLib::getFutureByShop($eShop);

	}

	/**
	 * Le rayon visé est vérifié par le callback de Range contre ceux de la boutique : celle-ci doit
	 * donc être chargée, et pas seulement référencée par son identifiant.
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'shop' => Shop::getSelection()
		];

	}

	/**
	 * Les rattachements que la structure du jeton porte, et ceux que portent les producteurs des
	 * boutiques qu'elle anime.
	 */
	public function getNewModel(\ApiData $data): RangeModel {

		$cShopOwned = new ShopModel()
			->whereStructure($data->eStructure)
			->whereStatus('!=', Shop::DELETED)
			->getColumn('id');

		return new RangeModel()
			->or(
				fn() => $this->whereStructure($data->eStructure),
				fn() => $this->whereShop('IN', $cShopOwned)
			);

	}

	public function getNewElement(\ApiData $data): Range {

		return new Range([
			'structure' => $data->eStructure,
			'shop' => new Shop(),
			'department' => new Department()
		]);

	}

}
?>

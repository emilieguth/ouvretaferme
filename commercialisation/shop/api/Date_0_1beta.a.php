<?php
namespace shop;

/**
 * Les dates de vente d'une boutique : la période pendant laquelle les clients commandent, et la date
 * à laquelle ils sont livrés. Une date de vente qui ne porte pas de date de livraison est dite « En
 * continu » : ses commandes sont toujours ouvertes, et une boutique ne peut en avoir qu'une.
 *
 * ⚠️ Le champ 'continuous' de la création dit laquelle des deux on ouvre, et il commande les champs
 * attendus : à TRUE, deliveryDate, orderStartAt et orderEndAt ne sont ni demandés ni acceptés ; à
 * FALSE (le défaut), les trois sont exigés. Avant le 2026-09-12, c'était le mode de la boutique
 * (Shop.opening, supprimé) qui en décidait, et la date En continu se créait en omettant ces clés.
 *
 * Une date de vente appartient toujours à la structure qui tient la boutique (DateLib, où elle
 * reçoit la structure de la boutique), y compris sur une boutique collective : c'est l'animateur qui
 * ouvre les commandes, les producteurs qui les servent. Ces derniers lisent donc les dates de vente
 * sans pouvoir les écrire, ce que reproduit le cadrage ci-dessous.
 *
 * L'API ne crée que des dates de vente sur catalogue. L'autre mode, où l'on compose la date produit
 * par produit, s'appuie sur Date::build() qui va lire les quantités directement dans $_POST : rien
 * de ce qu'une requête JSON transporte ne lui parvient. Le mode catalogue est de toute façon le seul
 * possible sur une boutique collective, où chaque producteur apporte le sien.
 */
class Date_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	const SOURCE_CATALOG = 'date-catalog';

	public function __construct() {

		$this->list(
			'shopDateList',
			[
				'?shop' => Date::getValidator('shop'),
				'?status' => Date::getValidator('status')
			]
		);

		$this->create('shopDate');
		$this->read('shopDate/{id}');
		$this->update('shopDate/{id}');

		/**
		 * Pas de suppression : une date de vente porte les commandes qui y ont été passées. Fermer la
		 * date (status) est le geste réversible que l'écran propose (doUpdateStatus de la page des
		 * dates), et l'API ne l'ouvre pas : DateLib::getPropertiesUpdate() ne construit pas 'status'.
		 */

		/**
		 * Toutes les ventes livrées à cette date, celles passées sur la boutique comme celles qu'un
		 * producteur saisit lui-même pour la date. Les secondes n'ont pas de commande groupée
		 * (selling\SaleLib::fillForCreate() ne pose que la date), donc sharedSale/{id}/salesList ne les
		 * atteint pas, alors que la page de la date les montre à qui tient la boutique
		 * (selling\SaleLib::getByDate(), dont le filtre de structure est facultatif).
		 *
		 * Sur une boutique collective, ces ventes appartiennent aux producteurs. Seule la structure qui
		 * tient la boutique les lit, comme sur le web : un producteur voit la date de vente sans voir ce
		 * que vendent les autres (validateSalesReader()).
		 */
		$this->requestGet('shopDate/{id}/salesList', $this->getPageArguments(), function(\ApiData $data) {

			$this->validateSalesReader($data);

			[$count, $cSale] = \selling\SaleLib::getPageByShopDate($data->e, ...$this->getPage($data));

			$data->push('count', $count);
			$data->pushCollection('list', $cSale);

		});

		/**
		 * Les articles de ces mêmes ventes, que salesList ne porte pas, pour compter ce que l'on
		 * distribue. Mêmes ventes, même cadrage, et sans les ingrédients d'une composition, qui
		 * restent sous l'article qui les porte.
		 */
		$this->requestGet('shopDate/{id}/itemsList', $this->getPageArguments(), function(\ApiData $data) {

			$this->validateSalesReader($data);

			[$count, $cItem] = \selling\ItemLib::getPageByShopDate($data->e, ...$this->getPage($data));

			$data->push('count', $count);
			$data->pushCollection('list', $cItem);

		});

		$this->element(
			'shop\Date',
			fn() => [
				'id', 'shop', 'structure', 'type', 'status',
				'orderStartAt', 'orderEndAt', 'deliveryDate', 'description',
				'points', 'catalogs',
				'isOrderable'
			]
		);

	}

	/**
	 * La boutique et 'continuous' sont posés avant build(), que DateLib::getPropertiesCreate()
	 * interroge pour savoir quels champs il attend : ils ne sont pas les mêmes selon qu'on ouvre une
	 * date de vente datée ou la ligne En continu, et selon que la boutique propose des points de
	 * retrait. 'continuous' est posé sans condition, comme 'source' : convertProperties() refuse toute
	 * propriété attendue que le corps ne porte pas.
	 *
	 * Seule une boutique que la structure du jeton possède reçoit une date de vente : `ModuleApi` juge ensuite
	 * `Date::canCreate()` sur la structure qui la tient, posée ici.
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
			->whereStructure($data->eStructure)
			->whereStatus('!=', Shop::DELETED)
			->whereId($data->body['shop'])
			->get();

		if($eShop->empty()) {
			throw new \ApiException('Unknown shop', 'unknown_shop', 404);
		}

		if(
			array_key_exists('source', $data->body) and
			$data->body['source'] !== self::SOURCE_CATALOG
		) {
			throw new \ApiException('Only catalog based dates can be created through the API', 'source_not_allowed', 412);
		}

		$data->body['source'] = self::SOURCE_CATALOG;
		$data->body['continuous'] = (bool)($data->body['continuous'] ?? FALSE);

		$data->e['continuous'] = $data->body['continuous'];
		$data->e['shop'] = $eShop;
		$data->e['structure'] = $eShop['structure'];
		$data->e['type'] = $eShop['type'];

	}

	/**
	 * 'productsList' est retiré : il ne sert qu'au mode produit par produit, que l'API n'ouvre pas, et
	 * l'exiger obligerait le client à poster une clé qui ne serait jamais lue. 'source' reste, lui, car
	 * les catalogues attendent qu'il ait été construit avant de se valider. 'continuous' reste aussi :
	 * c'est lui qui porte l'unicité de la ligne En continu (Date::properties()).
	 */
	public function getPropertiesCreate(\ApiData $data): \Closure {

		return function(Date $eDate) {

			$properties = DateLib::getPropertiesCreate('api')->call($this, $eDate);

			array_delete($properties, 'productsList');

			return $properties;

		};

	}

	/**
	 * Seul le cadrage par le jeton reste ici : il tient à la structure qui l'a émis, que le module ne
	 * connaît pas. Qu'une date de vente close ne se modifie plus est une règle de la date elle-même,
	 * portée par Date::acceptUpdate() que le socle appelle avant d'arriver ici.
	 *
	 * Sous un jeton, `Date::canWrite()` refuse déjà la date d'une boutique rejointe, la personne ne gérant
	 * que la structure du jeton ; une clé personnelle agit au nom d'un administrateur, que `ModuleApi` ne
	 * juge pas, et ne se refuse qu'ici.
	 */
	public function getPropertiesUpdate(\ApiData $data): \Closure {

		return function(Date $eDate) use ($data) {

			if($eDate['structure']['id'] !== $data->eStructure['id']) {
				throw new \ApiException('This date belongs to another structure', 'accept_update', 403);
			}

			return DateLib::getPropertiesUpdate('api')->call($this, $eDate);

		};

	}

	/**
	 * La boutique est chargée avec ses propriétés : les jeux de propriétés comme les callbacks de
	 * construction l'interrogent (ouverture, points de retrait, boutique personnelle ou collective).
	 */
	public function getSelection(\ModuleModel $m): array {

		return parent::getSelection($m) + [
			'shop' => Shop::getSelection()
		];

	}

	/**
	 * getNewModel() ouvre aussi les dates des boutiques auxquelles la structure participe : le refus
	 * se pose donc ici, sur la date chargée, et non dans le cadrage de la date elle-même.
	 */
	private function validateSalesReader(\ApiData $data): void {

		if($data->e['structure']['id'] !== $data->eStructure['id']) {
			throw new \ApiException('Only the structure that holds the shop can list the sales of a date', 'accept_read', 403);
		}

	}

	/**
	 * Les arguments d'une page des ventes ou des articles d'une date, ceux de `listBy()` : la route s'écrit à la main,
	 * sa lecture bornée à la date, et reste rangée parmi les listes par la doc, qui les reconnaît à `?start`.
	 */
	private function getPageArguments(): array {

		return [
			'?start' => new \FilterValidator(['int32', 'min' => 1]),
			'?limit' => new \FilterValidator(['int32', 'min' => 0, 'max' => 500]),
			'?preparationStatus' => \selling\Sale::getValidator('preparationStatus'),
		];

	}

	/**
	 * L'état demandé, puis la position et le nombre de la page, comme `listBy()` les lit.
	 */
	private function getPage(\ApiData $data): array {

		return [
			$data->exists('preparationStatus') ? $data->get('preparationStatus') : NULL,
			$data->get('?start', 1) - 1,
			$data->get('?limit', 100),
		];

	}

	public function getList(\ApiData $data): DateModel {

		return $this->getNewModel($data)
			->whereShop(fn() => $data->get('shop'), if: $data->exists('shop'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	/**
	 * Les dates de vente des boutiques que la structure du jeton voit : les siennes, et celles
	 * auxquelles elle participe. Un producteur a besoin de lire les dates de vente d'une boutique
	 * collective pour savoir quand ses catalogues y sont attendus, alors qu'il n'en ouvre aucune.
	 */
	public function getNewModel(\ApiData $data): DateModel {

		return new DateModel()
			->whereShop('IN', ShopLib::getVisibleIdsByStructure($data->eStructure));

	}

	public function getNewElement(\ApiData $data): Date {

		return new Date([
			'structure' => $data->eStructure,
			'shop' => new Shop()
		]);

	}

}
?>

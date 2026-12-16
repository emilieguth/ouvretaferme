<?php
namespace shop;

/**
 * Les boutiques en ligne. Le champ 'shared' en sépare deux usages que tout distingue ensuite.
 *
 * Une boutique personnelle appartient à un producteur, qui y vend ses propres produits. Une boutique
 * collective est tenue par une structure qui, elle, ne vend pas : elle réunit les produits de
 * plusieurs producteurs, chacun l'ayant rejointe avec une clé d'invitation (shop\Share). L'animateur
 * ne figure pas parmi les participations de sa propre boutique, ce qui suffit à distinguer les deux
 * rôles partout.
 *
 * La liste rend donc les deux ensembles, comme l'écran d'accueil des boutiques (ShopLib::getList()) :
 * celles que la structure possède et celles qu'elle a rejointes. Le champ 'role' dit lequel des deux
 * on regarde, et il commande tout le reste : seule la structure propriétaire écrit une boutique, un
 * participant la lit.
 *
 * Ni création ni suppression. L'adresse d'une boutique (fqn) est unique sur tout le site et se
 * négocie une fois pour toutes ; la supprimer emporte ses dates de vente et les commandes qui s'y
 * rattachent. Les deux gestes restent à l'écran, qui les accompagne.
 */
class Shop_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->list(
			'shopList',
			[
				'?shared' => new \FilterValidator('bool'),
				'?status' => Shop::getValidator('status')
			]
		);

		$this->read('shop/{id}');
		$this->update('shop/{id}');

		/**
		 * Les dates de vente de la boutique. Un participant les lit comme l'animateur : il a besoin
		 * de savoir quand ses produits sont attendus, même s'il n'en ouvre aucune.
		 */
		$this->listBy(
			'shop/{id}/datesList',
			fn(\ApiData $data) => new DateModel()
				->whereShop($data->e)
				->whereStatus(fn() => $data->get('status'), if: $data->exists('status')),
			[
				'?status' => Date::getValidator('status')
			]
		);

		/**
		 * Les catalogues rattachés à la boutique. Le producteur y trouve les siens comme ceux des
		 * autres : l'étal est commun, et l'écran de la boutique les montre déjà tous.
		 */
		$this->listBy(
			'shop/{id}/rangesList',
			fn(\ApiData $data) => new RangeModel()->whereShop($data->e)
		);

		/**
		 * Les rayons n'existent que sur une boutique collective, et ne regardent que l'animateur :
		 * Department::canRead() renvoie au canWrite() de la boutique.
		 */
		$this->listBy(
			'shop/{id}/departmentsList',
			function(\ApiData $data) {

				self::validateOwner($data);

				return new DepartmentModel()->whereShop($data->e);

			}
		);

		/**
		 * Les participants d'une boutique collective. Réservé à l'animateur, comme Share::canRead() :
		 * un producteur voit la boutique et son étal, pas la liste de ceux qui la partagent avec lui.
		 * Sa propre participation lui reste accessible par shopShare/{id}.
		 */
		$this->listBy(
			'shop/{id}/sharesList',
			function(\ApiData $data) {

				self::validateOwner($data);

				return new ShareModel()
					->whereShop($data->e)
					->sort(['position' => SORT_ASC]);

			}
		);

		// Un participant lit la boutique comme son écran la lui montre, sans les réglages de l'animateur :
		// ni ses e-mails de suivi, ni le partage de la vente, ni les clients autorisés. Ceux-ci sont des
		// identifiants de clients et de groupes de l'animateur, qu'aucune route ne résout pour une autre
		// structure, quand l'écran du participant n'en montre que les noms.
		$this->element(
			'shop\Shop',
			fn(\ApiData $data, Shop $e) => [
				'id', 'name', 'fqn', 'structure', 'role',
				'type', 'shared', 'status',
				'logo', 'banner', 'email',
				'description', 'terms', 'termsField',
				'openingFrequencySeveral', 'openingDelivery',
				'hasPoint', 'hasPayment',
				'paymentCard', 'paymentTransfer', 'paymentTransferHow',
				'paymentOffline', 'paymentOfflineHow', 'paymentWallet',
				'orderMin', 'shipping', 'shippingUntil',
				'anonymous', 'approximate', 'productInput', 'outOfStock', 'datesNotOpen', 'accurateStock', 'preserveCategory',
				'comment', 'commentCaption',
				'embedOnly', 'embedUrl',
				'customColor', 'customBackground', 'customTitleFont', 'customFont',
				'customTabs', 'customDisplay', 'customDesign',
				...(self::isOwner($data, $e) ? ['limitCustomers', 'limitGroups', 'emailNewSale', 'emailEndDate'] : []),
				...(($e['shared'] and self::isOwner($data, $e)) ? ['sharedGroup', 'sharedExport'] : [])
			],
			[
				'role' => fn(\ApiData $data, Shop $e) => self::getRole($data, $e),
				'logo' => fn(\ApiData $data, Shop $e) => new ShopLogoUi()->getUrlByHash($e['logo'], 'm'),
				// La bannière n'existe qu'en deux tailles, sans intermédiaire (Media.s.php)
				'banner' => fn(\ApiData $data, Shop $e) => new ShopBannerUi()->getUrlByHash($e['banner'], 'l')
			]
		);

	}

	/**
	 * Les valeurs sont ici et non dans la closure des propriétés : ApiDocLib::getObjectFields() lit le
	 * source de celle-ci et prend toute chaîne entre apostrophes pour un nom de champ, si bien qu'elles
	 * finiraient publiées comme propriétés du schéma.
	 */
	private static function getRole(\ApiData $data, Shop $eShop): string {

		if(self::isOwner($data, $eShop)) {
			return 'owner';
		} else {
			return 'participant';
		}

	}

	/** La boutique appartient à la structure du jeton : seule celle-ci l'anime et l'écrit. */
	private static function isOwner(\ApiData $data, Shop $eShop): bool {
		return ($eShop['structure']['id'] === $data->eStructure['id']);
	}

	/** La ressource est atteignable par un participant : les sous-ressources de l'animateur ne le sont pas. */
	private static function validateOwner(\ApiData $data): void {

		if(self::isOwner($data, $data->e) === FALSE) {
			throw new \ApiException('This shop belongs to another structure', 'accept_read', 403);
		}

	}

	/**
	 * Une boutique rejointe se lit mais ne s'écrit pas : Shop::canWrite() la réserve à la structure
	 * propriétaire, et le modèle de lecture est ici plus large que celui d'écriture. La vérification est
	 * placée au seul point que toute mise à jour traverse.
	 *
	 * Sous un jeton, `ModuleApi` refuse déjà la boutique rejointe par `Shop::canWrite()`, la personne ne gérant
	 * que la structure du jeton ; une clé personnelle agit au nom d'un administrateur, que `ModuleApi` ne juge
	 * pas, et ne se refuse qu'ici.
	 */
	public function getPropertiesUpdate(\ApiData $data): \Closure {

		return function(Shop $eShop) use ($data) {

			if(self::isOwner($data, $eShop) === FALSE) {
				throw new \ApiException('This shop belongs to another structure', 'accept_update', 403);
			}

			return ShopLib::getPropertiesUpdate('api')->call($this, $eShop);

		};

	}

	public function getList(\ApiData $data): ShopModel {

		return $this->getNewModel($data)
			->whereShared(fn() => $data->get('shared'), if: $data->exists('shared'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	/**
	 * Les boutiques possédées et les boutiques rejointes, comme l'écran d'accueil. Les supprimées
	 * restent en base pour les commandes qui les citent, mais ne sont plus des boutiques.
	 */
	public function getNewModel(\ApiData $data): ShopModel {

		return new ShopModel()
			->whereId('IN', ShopLib::getVisibleIdsByStructure($data->eStructure));

	}

	public function getNewElement(\ApiData $data): Shop {

		return new Shop([
			'structure' => $data->eStructure
		]);

	}

}
?>

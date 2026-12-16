<?php
namespace shop;

/**
 * Les points de retrait. Ils appartiennent à la structure et non à une boutique : le même point sert
 * à plusieurs boutiques, et chaque créneau de commande choisit ceux qu'il propose (shop\Date.points).
 *
 * Le type commande tout le reste. Un point sur place porte un lieu et une adresse ; une livraison à
 * domicile porte une zone quand elle se fait en tournée, rien de plus quand elle est expédiée. Type
 * et mode ne sont donc pas construits par build() mais posés avant lui, comme le fait l'écran web
 * (point.p.php) : PointLib::getPropertiesCreate() s'en sert pour décider quels champs il attend, et
 * les interroge donc avant que le corps de la requête ait servi à quoi que ce soit.
 */
class Point_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'shops';

	public function __construct() {

		$this->list(
			'pointList',
			[
				'?type' => Point::getValidator('type')
			]
		);

		$this->create('point');
		$this->read('point/{id}');
		$this->update('point/{id}');

		/**
		 * PointLib::delete() décide seul entre l'oubli et l'archivage : un point déjà retenu par un
		 * créneau ou par une vente passe en statut supprimé pour ne pas trouer l'historique, les autres
		 * disparaissent.
		 */
		$this->delete('point/{id}');

		$this->element(
			'shop\Point',
			fn() => [
				'id', 'name',
				'type', 'mode', 'zone', 'description', 'place', 'address',
				'paymentCard', 'paymentTransfer', 'paymentOffline', 'paymentWallet',
				'orderMin', 'shipping', 'shippingUntil',
				'status'
			]
		);

	}

	/**
	 * Le jeu de propriétés attendu à la création dépend du type et du mode, que ModuleApi::load() ne
	 * peut pas connaître : il appelle getNewElement() avant d'avoir lu le corps de la requête. Ils sont
	 * donc posés ici, après parent::load(), Seul le type est contrôlé ici, un type inconnu étant une requête malformée ; que le couple se
	 * tienne relève de Point::acceptCreate(), que le socle appelle avant de demander les propriétés.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if($routeInfo['requestMethod'] !== 'POST') {
			return;
		}

		$type = $data->body['type'] ?? NULL;

		if(in_array($type, [Point::PLACE, Point::HOME], TRUE) === FALSE) {
			throw new \ApiException('Missing or unknown type', 'invalid_type', 400);
		}

		$data->e['type'] = $type;
		$data->e['mode'] = $data->body['mode'] ?? NULL;

	}

	/**
	 * PointLib::getPropertiesUpdate() pèse le compte Stripe de la structure et son option de
	 * porte-monnaie avant d'ouvrir les moyens de paiement : les deux sont posés ici comme
	 * applyElement() le fait sur l'écran web, faute de quoi la mise à jour lèverait sur une propriété
	 * absente. La structure du jeton fait foi, getNewModel() garantissant que c'est bien la sienne.
	 */
	public function getById(\ApiData $data): Point {

		$ePoint = parent::getById($data);

		$ePoint['structure'] = $data->eStructure;
		$ePoint['hasCardPartner'] = \shop\ShopLib::hasCardPartner($data->eStructure);

		return $ePoint;

	}

	public function getList(\ApiData $data): PointModel {

		return $this->getNewModel($data)
			->whereType(fn() => $data->get('type'), if: $data->exists('type'));

	}

	/**
	 * Les points supprimés restent en base pour les créneaux et les ventes qui les citent, mais ils ne
	 * sont plus proposables : l'API ne les rend pas, comme PointLib::getByStructure().
	 */
	public function getNewModel(\ApiData $data): PointModel {

		return new PointModel()
			->whereStructure($data->eStructure)
			->whereStatus(Point::ACTIVE);

	}

	public function getNewElement(\ApiData $data): Point {

		return new Point([
			'structure' => $data->eStructure
		]);

	}

}
?>

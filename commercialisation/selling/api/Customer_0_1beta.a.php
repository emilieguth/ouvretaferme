<?php
namespace selling;

/**
 * La catégorie (particulier, professionnel, point de vente) commande tout le reste : elle fixe le
 * type et la destination du client (cf Customer::build(), callback 'category.set') et le jeu de
 * champs acceptés à la création comme à la modification (CustomerLib::getPropertiesDefault()).
 */
class Customer_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'customers';

	public function __construct() {

		$this->list(
			'customerList',
			[
				'?type' => Customer::getValidator('type'),
				'?status' => Customer::getValidator('status'),
			]
		);

		$this->create('customer');
		$this->read('customer/{id}');
		$this->update('customer/{id}');
		$this->delete('customer/{id}');

		$this->element(
			'selling\Customer',
			fn() => [
				'id', 'number', 'category', 'type', 'status',
				'name', 'firstName', 'lastName', 'commercialName', 'legalName', 'contactName',
				'email', 'phone',
				'invoiceStreet1', 'invoiceStreet2', 'invoicePostcode', 'invoiceCity', 'invoiceCountry',
				'deliveryStreet1', 'deliveryStreet2', 'deliveryPostcode', 'deliveryCity', 'deliveryCountry',
				'siret', 'vatNumber', 'vatApplication', 'electronicAddress',
				'groups', 'discount', 'color',
				'orderFormEmail', 'deliveryNoteEmail', 'invoiceEmail',
				'defaultPaymentMethod', 'wallet'
			]
		);

	}

	/**
	 * Le web poste 'category' avec le formulaire, ce que CustomerLib::getProperties*() relit pour
	 * choisir les propriétés à construire. L'API n'a pas de $_POST : la catégorie demandée est portée
	 * sur le client dès son chargement. Un corps qui n'en contient pas laisse celle du client (calculée
	 * par Customer::getSelection()), comme le formulaire d'un point de vente qui ne l'affiche pas.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		parent::load($data, $routeInfo);

		if(array_key_exists('category', $data->body)) {
			$data->e['category'] = $data->body['category'];
		}

	}

	/**
	 * L'adresse de facturation électronique d'un professionnel se construit dès que la structure facture
	 * (`CustomerLib::getPropertiesDefault()`), et `convertProperties()` refuserait alors tout corps qui ne la porte
	 * pas. Elle reste facultative : un corps complet, création ou PUT sans `properties`, qui ne la porte pas reprend
	 * la valeur de l'élément, aucune pour un client neuf (`getNewElement()`), celle qui est en base sinon. Postée,
	 * elle se construit et se refuse comme au formulaire. Un PUT qui la nomme dans `properties` doit la porter.
	 */
	public function convertProperties(\ApiData $data, array $properties, \PropertyList $l): array {

		if(
			(
				$l->for === 'create' or
				$data->body['properties'] === NULL
			) and
			array_key_exists('electronicAddress', $data->body) === FALSE
		) {
			$data->body['electronicAddress'] = $data->e['electronicAddress'];
		}

		return parent::convertProperties($data, $properties, $l);

	}

	public function getList(\ApiData $data): CustomerModel {

		return $this->getNewModel($data)
			->whereType(fn() => $data->get('type'), if: $data->exists('type'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): CustomerModel {

		return new CustomerModel()
			->whereStructure($data->eStructure);

	}

	/**
	 * 'user' est attendu vide comme dans le formulaire web (customer.p.php, getCreateElement()) :
	 * les callbacks de nom de Customer::build() font expects(['user']) pour distinguer un client
	 * rattaché à un compte, dont l'identité ne peut pas rester vide.
	 */
	public function getNewElement(\ApiData $data): Customer {

		return new Customer([
			'structure' => $data->eStructure,
			'user' => new \user\User(),
			'electronicAddress' => NULL
		]);

	}

}
?>

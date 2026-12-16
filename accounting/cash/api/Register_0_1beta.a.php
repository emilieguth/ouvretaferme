<?php
namespace cash;

/**
 * Pas de suppression : RegisterLib::delete() emporte avec le cahier toutes ses écritures de caisse,
 * toutes ses transactions et tous ses imports. Le produit ne l'ouvre que depuis l'écran du cahier,
 * derrière une confirmation, ce qu'un appel HTTP n'a pas.
 */
class Register_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'cash';

	public function __construct() {

		$this->list(
			'registerList',
			[
				'?status' => Register::getValidator('status'),
			]
		);

		// Le build par défaut de ModuleApi passe par convertProperties(), qui lève
		// « <propriete>.missing » pour toute propriété de getPropertiesCreate() absente du corps.
		// accountNumber et bankAccountNumber s'omettent légitimement à la création, d'où ce build direct.
		// Il saute du même coup la conversion des corrélations d'entrée, aujourd'hui vide : une
		// corrélation posée sur ce module ne s'appliquerait pas à la création.
		$this->create('register', function(\ApiData $data, array $properties) {

			self::checkClosingRemoved($data);

			$data->e->build($properties, $data->body, new \PropertyList('create', 'api'));

			// Le schéma tient des numéros de compte par défaut : un cahier qui ne peut pas en recevoir n'en tient pas
			if(in_array('hasAccounts', $properties) === FALSE) {
				$data->e['hasAccounts'] = FALSE;
			}

		});

		$this->read('register/{id}');
		$this->update('register/{id}');

		$this->element(
			'cash\Register',
			fn() => [
				'id',
				'accountNumber', 'bankAccountNumber', 'feeAccountNumber', 'paymentMethod', 'color', 'balance', 'operations', 'hasAccounts', 'status', 'closedAt'
			]
		);

	}

	/**
	 * Une modification complète doit nommer chaque propriété de la liste (convertProperties()). Le compte de
	 * frais d'un cahier carte tenu à la main y est entré après l'ouverture de l'API, et il est facultatif : une
	 * modification complète qui ne le poste pas laisse au cahier son compte de frais, à défaut celui de la
	 * tenue. Retiré ici, au point où la liste se décide, il sort à la fois de la construction, de l'écriture
	 * et du journal.
	 */
	public function getPropertiesUpdate(\ApiData $data): \Closure {

		return function(Register $eRegister) use($data) {

			// La liste se décide avant que le corps soit jugé : le refus passe donc ici, en modification complète comme
			// partielle
			self::checkClosingRemoved($data);

			$properties = RegisterLib::getPropertiesUpdate('api')->call($this, $eRegister);

			if(
				$data->body['properties'] === NULL and
				$eRegister->acceptCardFee() and
				array_key_exists('feeAccountNumber', $data->body) === FALSE
			) {
				$properties = array_values(array_diff($properties, ['feeAccountNumber']));
			}

			return $properties;

		};

	}

	/**
	 * Tous les cahiers valident par mois depuis le 2026-12-08, et `closing` n'est plus une propriété du cahier. Un
	 * client qui l'envoie encore attend une validation libre que le cahier n'a plus : il l'apprend par un refus,
	 * plutôt que par un 200 sur une valeur ignorée.
	 */
	private static function checkClosingRemoved(\ApiData $data): void {

		if(
			array_key_exists('closing', $data->body) or
			(is_array($data->body['properties'] ?? NULL) and in_array('closing', $data->body['properties'], TRUE))
		) {

			$fw = new \FailWatch();

			Register::fail('closing.removed');

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

		}

	}

	public function getList(\ApiData $data): RegisterModel {

		return $this->getNewModel($data)
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): RegisterModel {
		return new RegisterModel();
	}

	public function getNewElement(\ApiData $data): Register {
		return new Register();
	}

}
?>

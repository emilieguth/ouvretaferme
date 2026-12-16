<?php
namespace payment;

/**
 * Les moyens de paiement sont propres à chaque structure : ceux du catalogue commun (structure NULL)
 * lui sont recopiés à sa création (MethodLib::duplicateForStructure()), et ne sont donc jamais rendus
 * tels quels. Seul un moyen de paiement ajouté à la main (fqn NULL) se supprime, cf Method::acceptDelete().
 */
class Method_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'sales';

	public function __construct() {

		$this->list(
			'paymentMethodList',
			[
				'?status' => Method::getValidator('status'),
				'?online' => Method::getValidator('online'),
			]
		);

		$this->create('paymentMethod');
		$this->read('paymentMethod/{id}');
		$this->update('paymentMethod/{id}');

		$this->delete('paymentMethod/{id}');

		$this->element(
			'payment\Method',
			fn() => [
				'id', 'name', 'fqn', 'online', 'status'
			]
		);

	}

	public function getList(\ApiData $data): MethodModel {

		return $this->getNewModel($data)
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->whereOnline(fn() => $data->get('online'), if: $data->exists('online'));

	}

	public function getNewModel(\ApiData $data): MethodModel {

		return new MethodModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Method {

		return new Method([
			'structure' => $data->eStructure
		]);

	}

}
?>

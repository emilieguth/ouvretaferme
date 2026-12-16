<?php
namespace vat;

/**
 * Les déclarations de TVA, en lecture seule : une déclaration se construit à partir du journal et
 * de son formulaire, pas d'un corps de requête, et son enregistrement passe le résultat en
 * comptabilité.
 *
 * collectedData reste dehors : c'est la photo de la comptabilité au moment de l'enregistrement, qui
 * ne sert qu'à distinguer plus tard une correction volontaire d'une écriture passée depuis.
 */
class Declaration_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'vat';

	public function __construct() {

		$this->list(
			'vatDeclarationList',
			[
				'?financialYear' => Declaration::getValidator('financialYear'),
				'?status' => Declaration::getValidator('status'),
			]
		);

		$this->read('vatDeclaration/{id}');

		$this->element(
			'vat\Declaration',
			fn() => [
				'id', 'financialYear',
				'from', 'to', 'limit',
				'cerfa', 'cerfaYear', 'status', 'associates', 'expertMode',
				'data',
				'declaredAt', 'accountedAt', 'accountedWithOperations', 'paidAt'
			]
		);

	}

	public function getList(\ApiData $data): DeclarationModel {

		return $this->getNewModel($data)
			->whereFinancialYear(fn() => $data->get('financialYear'), if: $data->exists('financialYear'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): DeclarationModel {

		return new DeclarationModel();

	}

	public function getNewElement(\ApiData $data): Declaration {

		return new Declaration();

	}

}
?>

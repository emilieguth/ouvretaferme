<?php
namespace hr;

class Contract_0_1betaApi extends \ModuleApi {

	// Le contrat appartient à une période de présence et ne s'écrit qu'avec elle, depuis l'écran d'équipe :
	// l'API le lit, sans création, modification ni suppression.
	public string $scopeName = 'general';
	public string $scopeUsage = 'hr';

	public function __construct() {

		$this->list(
			'contractList',
			[
				'?presence' => Contract::getValidator('presence')
			]
		);

		$this->read('contract/{id}');

		$this->element(
			'hr\Contract',
			fn() => [
				'id', 'presence', 'type', 'weeklyHours', 'annualHours', 'hoursPeriod', 'days', 'hasVariableDays'
			]
		);

	}

	/**
	 * Les contrats ne s'ouvrent qu'à qui gère la structure (`Contract::canRead()`) : `ModuleApi` n'interroge que les
	 * `accept*`, et sans ce refus un membre qui n'a que le scope `general.hr` lirait ceux de toute l'équipe.
	 * RH éteinte, la ressource est fermée en lecture comme en écriture. Les deux refus viennent avant le chargement de
	 * l'élément, pour qu'un 404 ne dise pas quel identifiant existe.
	 */
	public function load(\ApiData $data, array $routeInfo): void {

		$data->validateManage();

		if($data->eStructure->acceptHr() === FALSE) {
			$fw = new \FailWatch();
			Contract::fail('hrClosed');
			throw new \ResourceApiException($fw);
		}

		parent::load($data, $routeInfo);

	}

	public function getList(\ApiData $data): ContractModel {

		return $this->getNewModel($data)
			->wherePresence(fn() => $data->get('presence'), if: $data->exists('presence'));

	}

	public function getNewModel(\ApiData $data): ContractModel {

		return new \hr\ContractModel()
			->whereStructure($data->eStructure);

	}

	// Exigé par `ModuleApi`, et lu par aucune route : l'API ne crée pas de contrat.
	public function getNewElement(\ApiData $data): Contract {

		return new \hr\Contract([
			'structure' => $data->eStructure
		]);

	}

}
?>

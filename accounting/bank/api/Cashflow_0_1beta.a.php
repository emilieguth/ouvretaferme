<?php
namespace bank;

/**
 * Lecture seule : les mouvements naissent d'un import (fichier OFX ou synchronisation bancaire),
 * jamais d'une saisie.
 *
 * Les annotations d'un mouvement lu par son identifiant sortent avec leur auteur et leurs dates,
 * contrairement à l'usage de l'API : ce ne sont pas des traces techniques mais ce qu'un fil signé
 * dit, qui a écrit et quand. De l'auteur, seul le nom sort.
 */
class Cashflow_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'bank';

	public function __construct() {

		$this->list(
			'cashflowList',
			[
				'?account' => Cashflow::getValidator('account'),
				'?status' => Cashflow::getValidator('status'),
				'?reconciliationStatus' => Cashflow::getValidator('reconciliationStatus'),
				'?type' => Cashflow::getValidator('type'),
				'?dateFrom' => new \FilterValidator('date'),
				'?dateTo' => new \FilterValidator('date'),
			]
		);

		$this->read('cashflow/{id}');

		$this->element(
			'bank\Cashflow',
			fn(\ApiData $data) => [
				'id',
				'account',
				'date', 'bookingDate', 'type', 'amount',
				'name', 'memo',
				'status', 'reconciliationStatus', 'suggestedMethod',
				...($data->routeInfo['id'] ? ['reconciliations', 'annotations'] : [])
			],
			[
				'reconciliations' => fn(\ApiData $data, Cashflow $e) => $data->exportCollection($e['cReconciliation']),
				'annotations' => fn(\ApiData $data, Cashflow $e) => $e['cAnnotation']->makeArray(fn(Annotation $eAnnotation) => [
					'id' => $eAnnotation['id'],
					'text' => $eAnnotation['text'],
					'author' => [
						'firstName' => $eAnnotation['createdBy']['firstName'],
						'lastName' => $eAnnotation['createdBy']['lastName'],
					],
					'createdAt' => $eAnnotation['createdAt'],
					'updatedAt' => $eAnnotation['updatedAt'],
				]),
			]
		);

	}

	public function getList(\ApiData $data): CashflowModel {

		return $this->getNewModel($data)
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->whereAccount(fn() => $data->get('account'), if: $data->exists('account'))
			->whereReconciliationStatus(fn() => $data->get('reconciliationStatus'), if: $data->exists('reconciliationStatus'))
			->whereType(fn() => $data->get('type'), if: $data->exists('type'))
			->whereDate('>=', fn() => $data->get('dateFrom'), if: $data->exists('dateFrom'))
			->whereDate('<=', fn() => $data->get('dateTo'), if: $data->exists('dateTo'));

	}

	/**
	 * Les mouvements supprimés restent en base pour ne pas être réimportés au prochain import : ils
	 * ne sortent jamais de l'API, ni en liste ni en lecture, quel que soit le statut demandé.
	 */
	public function getNewModel(\ApiData $data): CashflowModel {

		return new CashflowModel()
			->whereStatus('!=', Cashflow::DELETED);

	}

	/**
	 * Les annotations ne sont chargées que sur un mouvement désigné, comme les rapprochements.
	 */
	public function getSelection(\ModuleModel $m): array {

		$select = parent::getSelection($m);
		$select['cAnnotation'] = AnnotationLib::delegateByCashflow();

		return $select;

	}

	public function getNewElement(\ApiData $data): Cashflow {
		return new Cashflow();
	}

}
?>

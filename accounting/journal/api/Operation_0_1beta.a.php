<?php
namespace journal;

/**
 * Lecture seule : une écriture n'existe jamais seule, elle appartient à un lot équilibré qui partage
 * un même hash et dont OperationLib::prepareOperations() dérive la contrepartie et la TVA. Écrire une
 * ligne isolée déséquilibrerait le journal, l'écriture passera donc par une route dédiée au lot.
 */
class Operation_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'entries';

	public function __construct() {

		$this->list(
			'operationList',
			[
				'?financialYear' => Operation::getValidator('financialYear'),
				'?journalCode' => Operation::getValidator('journalCode'),
				'?thirdParty' => Operation::getValidator('thirdParty'),
				'?accountNumber' => Operation::getValidator('accountNumber'),
				'?type' => Operation::getValidator('type'),
				'?hash' => Operation::getValidator('hash'),
				'?dateFrom' => new \FilterValidator('date'),
				'?dateTo' => new \FilterValidator('date'),
			]
		);

		$this->read('operation/{id}');

		/**
		 * Les rattachements d'une écriture n'accompagnent qu'une écriture désignée, jamais la liste : ils
		 * coûtent deux sous-requêtes par ligne, et personne ne les lit sur un livre-journal entier.
		 *
		 * Un mouvement bancaire se rend par son seul identifiant, la table de liaison ne portant qu'un
		 * hash de rapprochement, interne. Une immobilisation non : le lien porte le montant rattaché et
		 * ce qu'il dit de l'écriture — une dépense qui augmente la valeur brute, une écriture qui
		 * justifie une valeur déjà déclarée, un mouvement d'amortissement, une sortie du bilan. Deux
		 * écritures sur la même fiche n'ont ni le même montant ni le même sens, et un tableau
		 * d'identifiants les rendrait indiscernables.
		 */
		$this->element(
			'journal\Operation',
			fn(\ApiData $data) => [
				'id', 'number',
				'financialYear', 'journalCode',
				'accountNumber', 'accountLabel', 'thirdParty',
				'date', 'description', 'document', 'documentDate',
				'amount', 'type', 'vatRate', 'vatAccountNumber', 'vatRule',
				'paymentDate', 'paymentMethod',
				'isOpening', 'operation', 'validatedAt',
				...($data->routeInfo['id'] ? ['cashflows', 'assets'] : [])
			],
			[
				'cashflows' => fn(\ApiData $data, Operation $e) => $e['cOperationCashflow']->getColumnCollection('cashflow')->getIds(),
				'assets' => fn(\ApiData $data, Operation $e) => $e['cOperationAsset']->makeArray(fn($eOperationAsset) => [
					'asset' => $eOperationAsset['asset']['id'],
					'amount' => $eOperationAsset['amount'],
					'mode' => $eOperationAsset['mode']
				])
			]
		);

	}

	public function getList(\ApiData $data): OperationModel {

		return $this->getNewModel($data)
			->whereFinancialYear(fn() => $data->get('financialYear'), if: $data->exists('financialYear'))
			->whereJournalCode(fn() => $data->get('journalCode'), if: $data->exists('journalCode'))
			->whereThirdParty(fn() => $data->get('thirdParty'), if: $data->exists('thirdParty'))
			->whereAccountNumber(fn() => $data->get('accountNumber'), if: $data->exists('accountNumber'))
			->whereType(fn() => $data->get('type'), if: $data->exists('type'))
			->whereHash(fn() => $data->get('hash'), if: $data->exists('hash'))
			->whereDate('>=', fn() => $data->get('dateFrom'), if: $data->exists('dateFrom'))
			->whereDate('<=', fn() => $data->get('dateTo'), if: $data->exists('dateTo'));

	}

	/**
	 * Les deux tables de liaison ne sont chargées que sur une écriture désignée : sur une liste, elles
	 * feraient deux sous-requêtes par ligne pour un détail que personne n'y lit.
	 */
	public function getSelection(\ModuleModel $m): array {

		$select = parent::getSelection($m);

		$select['cOperationCashflow'] = OperationCashflowLib::delegateByOperation();
		$select['cOperationAsset'] = OperationAssetLib::delegateByOperation();

		return $select;

	}

	public function getNewModel(\ApiData $data): OperationModel {
		return new OperationModel();
	}

	public function getNewElement(\ApiData $data): Operation {
		return new Operation();
	}

}
?>

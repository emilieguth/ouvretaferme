<?php
namespace cash;

/**
 * Les écritures d'un cahier de caisse. Elles ne se créent pas ici : une écriture prend sa place
 * dans la suite du cahier (position, solde, mois clos) et vient le plus souvent d'un objet qui
 * existe déjà ailleurs — une vente, un rapprochement bancaire, une transaction Stripe.
 *
 * Ce qu'une écriture déjà là accepte encore relève du module : Cash::acceptUpdate() écarte les
 * écritures importées et ne laisse des écritures validées que le compte qui leur manque et leur rapprochement,
 * Cash::acceptDelete() ne laisse partir que le brouillon d'un cahier qui n'est pas relié à Stripe.
 */
class Cash_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'cash';

	public function __construct() {

		$this->list(
			'cashList',
			[
				'?register' => Cash::getValidator('register'),
				'?status' => Cash::getValidator('status'),
				'?type' => Cash::getValidator('type'),
				'?source' => Cash::getValidator('source'),
				'?dateFrom' => new \FilterValidator('date'),
				'?dateTo' => new \FilterValidator('date'),
			]
		);

		$this->read('cash/{id}');
		$this->update('cash/{id}');

		$this->delete('cash/{id}');

		$this->element(
			'cash\Cash',
			// Les justificatifs ne sont ouverts qu'aux structures que leur porte admet : le statut n'entre
			// dans le contrat qu'avec elle, comme la colonne de l'écran (Structure::canProof()).
			fn(\ApiData $data) => [
				'id',
				'register', 'date', 'position',
				'type', 'source', 'description', 'accountNumber',
				'amountIncludingVat', 'amountExcludingVat', 'hasVat', 'vat', 'vatRate', 'vatAutoLiquidation',
				'balance', 'status',
				...($data->eStructure->acceptProof() ? ['proofStatus'] : []),
				'cashflow', 'transaction', 'sale', 'invoice', 'invoicing', 'payment', 'wallet',
				'customer', 'thirdParty'
			]
		);

	}

	public function getList(\ApiData $data): CashModel {

		return $this->getNewModel($data)
			->whereRegister(fn() => $data->get('register'), if: $data->exists('register'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->whereType(fn() => $data->get('type'), if: $data->exists('type'))
			->whereSource(fn() => $data->get('source'), if: $data->exists('source'))
			->whereDate('>=', fn() => $data->get('dateFrom'), if: $data->exists('dateFrom'))
			->whereDate('<=', fn() => $data->get('dateTo'), if: $data->exists('dateTo'));

	}

	public function getNewModel(\ApiData $data): CashModel {
		return new CashModel();
	}

	public function getNewElement(\ApiData $data): Cash {
		return new Cash();
	}

}
?>

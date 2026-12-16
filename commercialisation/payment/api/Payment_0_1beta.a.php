<?php
namespace payment;

/**
 * Les encaissements, tous ensemble : ce qu'une vente ou une facture rend déjà à plat, mais lisible
 * sur une période, par mode de règlement ou par état. « Combien ai-je encaissé en espèces ce
 * mois-ci » demandait jusqu'ici de parcourir toutes les ventes et toutes les factures.
 *
 * Lecture seule, et ce n'est pas un manque : un règlement appartient à la transaction qu'il solde, et
 * c'est elle qui décide de l'ensemble. Les poser passe donc par sale/{id}/payments et
 * invoice/{id}/payments, qui remplacent l'état complet des règlements comme l'écran le fait
 * (PaymentTransactionLib::replaceCollection()) : ce qui n'y figure plus est supprimé, et le montant
 * réglé de la transaction suit. Une route de création ici court-circuiterait ce remplacement et
 * laisserait la vente et ses règlements en désaccord. La caisse enregistreuse a ses propres gestes,
 * plus fins, sur marketSale/{id}/payment.
 *
 * La période n'est pas obligatoire, contrairement à harvestList : payment ne porte d'index que sur
 * `structure`, et la lecture est donc déjà bornée à ce qu'une structure a encaissé — 9 846 lignes
 * pour la plus fournie de la base de développement, sur 251 635 au total
 * (`SELECT structure, COUNT(*) FROM payment GROUP BY structure ORDER BY 2 DESC`). Un index sur la
 * date n'y gagnerait rien à ce volume, et l'EXPLAIN rend `ref` avec ou sans borne.
 */
class Payment_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'commercialisation';
	public string $scopeUsage = 'sales';

	public function __construct() {

		$this->list(
			'paymentList',
			[
				'?dateFrom' => new \FilterValidator('date'),
				'?dateTo' => new \FilterValidator('date'),
				'?method' => Payment::getValidator('method'),
				'?status' => Payment::getValidator('status'),
				'?source' => Payment::getValidator('source'),
				'?customer' => Payment::getValidator('customer'),
				'?sale' => Payment::getValidator('sale'),
				'?invoice' => Payment::getValidator('invoice')
			]
		);

		$this->read('payment/{id}');

		/**
		 * `methodName` accompagne `method` : le nom est recopié sur le règlement à sa création, si bien
		 * qu'un mode de paiement renommé ou supprimé depuis laisse quand même lire sous quelle forme
		 * l'encaissement a eu lieu.
		 *
		 * Les colonnes de rapprochement comptable (accountingHash, accountingDifference,
		 * accountingIgnoredAt) ne sortent pas : elles appartiennent au traitement de la précomptabilité,
		 * qui relève de Gestion, et ne disent rien à qui lit une vente.
		 */
		$this->element(
			'payment\Payment',
			fn() => [
				'id',
				'source', 'sale', 'invoice', 'invoicing', 'customer',
				'amountIncludingVat', 'method', 'methodName',
				'status', 'paidAt',
				'cash', 'register', 'cashStatus'
			]
		);

	}

	public function getList(\ApiData $data): PaymentModel {

		return $this->getNewModel($data)
			->wherePaidAt('>=', fn() => $data->get('dateFrom'), if: $data->exists('dateFrom'))
			->wherePaidAt('<=', fn() => $data->get('dateTo'), if: $data->exists('dateTo'))
			->whereMethod(fn() => $data->get('method'), if: $data->exists('method'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->whereSource(fn() => $data->get('source'), if: $data->exists('source'))
			->whereCustomer(fn() => $data->get('customer'), if: $data->exists('customer'))
			->whereSale(fn() => $data->get('sale'), if: $data->exists('sale'))
			->whereInvoice(fn() => $data->get('invoice'), if: $data->exists('invoice'));

	}

	public function getNewModel(\ApiData $data): PaymentModel {

		return new PaymentModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Payment {

		return new Payment([
			'structure' => $data->eStructure
		]);

	}

}
?>

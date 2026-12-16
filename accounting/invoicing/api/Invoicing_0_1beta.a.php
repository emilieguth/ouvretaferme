<?php
namespace invoicing;

/**
 * Les factures électroniques échangées via la plateforme agréée. Lecture seule : une
 * facture n'est pas saisie ici, elle est reçue de la plateforme ou émise depuis une facture de vente,
 * et son cycle de vie (statuts fr:/api:) appartient à la plateforme.
 */
class Invoicing_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'accounting';
	public string $scopeUsage = 'invoicing';

	public function __construct() {

		$this->list(
			'invoicingList',
			[
				'?direction' => Invoicing::getValidator('direction'),
				'?status' => Invoicing::getValidator('status'),
				'?paymentStatus' => Invoicing::getValidator('paymentStatus'),
				'?buyer' => Invoicing::getValidator('buyer'),
				'?seller' => Invoicing::getValidator('seller'),
				'?number' => Invoicing::getValidator('number'),
				'?dateFrom' => new \FilterValidator('date'),
				'?dateTo' => new \FilterValidator('date'),
			]
		);

		$this->read('invoicing/{id}');

		/**
		 * Le détail et l'historique ne sortent que sur les routes qui désignent une facture par son
		 * id : ni l'un ni l'autre ne se lit hors du contexte de sa facture, et la liste n'a pas à
		 * traîner toutes les lignes de chacune.
		 */
		$this->element(
			'invoicing\Invoicing',
			fn(\ApiData $data) => [
				'id', 'partnerId',
				'direction', 'profile', 'type', 'number', 'date',
				'buyer', 'buyerElectronicAddress', 'buyerReference', 'buyerCountry',
				'seller', 'sellerElectronicAddress', 'sellerCountry',
				'hasVat', 'priceExcludingVat', 'priceIncludingVat', 'netPriceIncludingVat', 'vat', 'vatByRate',
				'allowances', 'charges',
				'paymentDueDate', 'paymentStatus', 'paymentAmount', 'paymentDepositAmount', 'paidAt', 'amountDueForPayment',
				'pdpPaymentStatus', 'pdpPaymentAmount', 'pdpPaidAt',
				'periodStartDate', 'periodEndDate',
				'purchaseOrderReference', 'depositOf', 'depositOfReference', 'deposits', 'depositsReference',
				'notes', 'comment',
				'pdpStatus', 'pdpStatusAt', 'status',
				...($data->routeInfo['id'] ? ['lines', 'events'] : [])
			],
			[
				'lines' => fn(\ApiData $data, Invoicing $e) => $data->exportCollection($e['cLine']),
				'events' => fn(\ApiData $data, Invoicing $e) => $data->exportCollection($e['cEvent']),
			]
		);

	}

	/**
	 * Sans plateforme agréée, la liste se refuse comme l'écran la refuse (page/index.p.php, qui renvoie
	 * vers la mise en route). C'est un contrat d'état, pas une garde de confidentialité : invoicing/{id}
	 * reste lisible, comme la fiche d'une facture sur le web, où mènent les notifications.
	 */
	public function getList(\ApiData $data): InvoicingModel {

		if($data->eStructure->conf(\structure\Feature::class)['hasPdp'] === FALSE) {
			throw new \ApiException('Electronic invoicing is not enabled', 'accept_pdp', 412);
		}

		return $this->getNewModel($data)
			->whereDirection(fn() => $data->get('direction'), if: $data->exists('direction'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'))
			->wherePaymentStatus(fn() => $data->get('paymentStatus'), if: $data->exists('paymentStatus'))
			->whereBuyer(fn() => $data->get('buyer'), if: $data->exists('buyer'))
			->whereSeller(fn() => $data->get('seller'), if: $data->exists('seller'))
			->whereNumber(fn() => $data->get('number'), if: $data->exists('number'))
			->whereDate('>=', fn() => $data->get('dateFrom'), if: $data->exists('dateFrom'))
			->whereDate('<=', fn() => $data->get('dateTo'), if: $data->exists('dateTo'));

	}

	/**
	 * Une facture dont ni l'adresse vendeur ni l'adresse acheteur n'est synchronisée ne concerne pas
	 * cette structure : comme dans le produit (InvoicingLib::getAll()), elle ne sort jamais.
	 */
	public function getNewModel(\ApiData $data): InvoicingModel {

		return new InvoicingModel()
			->whereVisible(TRUE);

	}

	public function getNewElement(\ApiData $data): Invoicing {
		return new Invoicing();
	}

}
?>

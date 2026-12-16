<?php
namespace preaccounting;

Class PaymentLib {

	/**
	 * Les documents réglés dans la période, par source : ceux d'un règlement rapproché que l'export à
	 * l'engagement écrit à la date du règlement, quelle que soit celle du document. Même borne que
	 * l'import (ResumeLib::selectPayments()) : la date du règlement, pas celle du mouvement.
	 */
	public static function getDocumentIdsPaidBetween(\structure\Structure $eStructure, string $from, string $to): array {

		$cPayment = \payment\Payment::model()
			->select(['source', 'sale', 'invoice', 'invoicing'])
			->whereStructure($eStructure)
			->whereStatus(\payment\Payment::PAID)
			->whereSource('IN', [\payment\Payment::SALE, \payment\Payment::INVOICE, \payment\Payment::INVOICING])
			->whereCashflow('!=', NULL)
			->whereCash(NULL)
			->wherePaidAt('BETWEEN', new \Sql(\payment\Payment::model()->format($from).' AND '.\payment\Payment::model()->format($to)))
			->getCollection();

		$ids = [
			\payment\Payment::SALE => [],
			\payment\Payment::INVOICE => [],
			\payment\Payment::INVOICING => [],
		];

		foreach($cPayment as $ePayment) {
			$ids[$ePayment['source']][] = $ePayment[$ePayment['source']]['id'];
		}

		return array_map(array_unique(...), $ids);

	}

	/**
	 * Les règlements d'un document tels que l'export les ventile : le mouvement rapproché avec ce que
	 * Payment::getAccountingGap() lit pour juger l'écart de la pièce de règlement (D9), sans la charge
	 * de Cashflow::getSelection().
	 */
	public static function getSelectionForDocument(): array {

		return \payment\Payment::getSelection() + [
			'cashflow' => [
				'id', 'date', 'amount', 'type', 'memo',
				'account' => ['accountNumber'],
				'cReconciliation' => new \bank\ReconciliationModel()
					->select(['id', 'amount', 'accountingHash'])
					->delegateCollection('cashflow'),
				'cOperationCashflow' => \journal\OperationCashflowLib::delegateByCashflow(),
			],
			'methodWallet' => ['amount', 'source'],
		];

	}

	/**
	 * Le règlement que porte un groupe d'écritures. Un hash n'est unique que dans sa structure : dans la base commune,
	 * sans cette borne, le règlement d'une autre structure qui porte le même hash serait rendu.
	 */
	public static function getByHash(\structure\Structure $eStructure, string $hash): \payment\Payment {

		return \payment\Payment::model()
			->select(\payment\Payment::getSelection() + [
					'invoice' => \selling\InvoiceElement::getSelection() + [
						'customer' => ['legalName', 'name', 'type']
						],
					'sale' => ['document', 'deliveredAt', 'priceIncludingVat', 'customer' => ['legalName', 'name', 'type']]
				])
			->whereStructure($eStructure)
			->whereAccountingHash($hash)
			->get();

	}

}

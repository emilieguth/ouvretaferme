<?php
namespace preaccounting;

Class CashLib {

	public static function getForAccountingCheck(\structure\Structure $eStructure, \Search $search, bool $forImport): \Collection {

		return self::filterForAccounting($eStructure, $search)
			->select(\cash\CashElement::getSelection() + [
				'payment' => \payment\PaymentElement::getSelection(),
				'cashflow' => ['id', 'amount', 'account' => ['accountNumber']],
				'sale' => \selling\SaleElement::getSelection() + [
					// La nature comptable du client : l'encaissement d'une vente en autoconsommation crédite sa contrepartie
					'customer' => ['name', 'accountingNature', 'accountingIgnoredAt', 'accountingAccountNumber'],
					'cItem' => ResumeLib::selectSaleItems(),
					'cPayment' => new \payment\PaymentModel()
						->select(\payment\Payment::getSelection())
						->delegateCollection('sale', 'id'),
				],
				'invoice' => \selling\InvoiceElement::getSelection() + [
					'cSale' => new \selling\SaleModel()
						->select(['id', 'shipping', 'shippingVatRate', 'structure', 'cItem' => ResumeLib::selectSaleItems()])
						->delegateCollection('invoice'),
					'cPayment' => new \payment\PaymentModel()
						->select(\payment\Payment::getSelection())
						->delegateCollection('invoice', 'id'),
				],
				'invoicing' => InvoicingLib::getExportSelection(),
				'wallet' => ['id', 'source', 'amount', 'customer' => ['name', 'type', 'destination']],
			])
			->whereAccountingHash(NULL, if: $forImport)
			->sort(['date' => SORT_DESC])
			->getCollection(NULL, NULL, 'id')
		;

	}

	public static function countByMonth(\Search $search): \Collection {

		return self::filterForAccounting(new \structure\Structure(), $search)
			->select(['month' => new \Sql('SUBSTRING(date, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->group(new \Sql('SUBSTRING(date, 1, 7)'))
			->getCollection(index: ['month']);

	}

	private static function filterForAccounting(\structure\Structure $eStructure, \Search $search): \cash\CashModel {

		// Une opération d'un cahier désactivé n'entre plus en comptabilité, mais celle déjà importée y reste et sort au FEC
		return \cash\CashLib::whereForAccounting(\cash\Cash::model())
			->whereSource('NOT IN', \cash\CashSetting::SOURCES_OUTSIDE_ACCOUNTING)
			->whereStatus(\cash\Cash::VALID)
			->where('date BETWEEN '.\cash\Cash::model()->format($search->get('from')).' AND '.\cash\Cash::model()->format($search->get('to')))
			->where(fn() => 'register IN ('.join(', ', $search->get('cRegisterFilter')->getIds()).')', if: $search->has('cRegisterFilter') and $search->get('cRegisterFilter')->notEmpty())
			->whereCustomer($search->get('customer'), if: $search->has('customer') and $search->get('customer')->notEmpty())
			->whereRegister($search->get('register'), if: $search->has('register') and $search->get('register')->notEmpty())
		;
	}

}

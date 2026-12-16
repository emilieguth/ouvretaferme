<?php
namespace preaccounting;

Class InvoiceLib {

	private static function filterForAccountingCheck(\structure\Structure $eStructure, \Search $search): \selling\InvoiceModel {

		// Le client d'une facture peut être écarté de la précomptabilité : anti-join plutôt qu'un
		// NOT IN. Les colonnes se qualifient toutes en m1 dès lors qu'une seconde table entre, sans
		// quoi `status` et `structure`, que les deux portent, deviennent ambigus.
		return \selling\Invoice::model()
			->join(\selling\Customer::model(), 'm1.customer = m2.id AND m2.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.status NOT IN ("'.\selling\Invoice::DRAFT.'", "'.\selling\Invoice::CANCELED.'")')
			->where('m1.paymentStatus IS NULL')
			->where('m1.priceExcludingVat != 0.0')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.date BETWEEN '.\selling\Sale::model()->format($search->get('from')).' AND '.\selling\Sale::model()->format($search->get('to')));

	}

	public static function getForAccountingCheck(\structure\Structure $eStructure, \Search $search): \Collection {

		return self::filterForAccountingCheck($eStructure, $search)
			->select(\selling\Invoice::getSelection())
			->where('m1.closed = FALSE')
			->sort(['m1.date' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

	}
	public static function countForPaymentAccountingCheck(\structure\Structure $eStructure, \Search $search): int {

		return self::filterForAccountingCheck($eStructure, $search)
			->where('m1.closed = FALSE')
			->count();

	}

	public static function countForPaymentAccountingCheckByMonth(\structure\Structure $eStructure, \Search $search): \Collection {

		return self::filterForAccountingCheck($eStructure, $search)
			->select(['month' => new \Sql('SUBSTRING(m1.date, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->where('m1.closed = FALSE')
			->group(new \Sql('SUBSTRING(m1.date, 1, 7)'))
			->getCollection(index: ['month']);

	}

	public static function countByMonth(\structure\Structure $eStructure, string $from, string $to): \Collection {

		return \selling\Invoice::model()
			->select(['month' => new \Sql('SUBSTRING(date, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->whereStructure($eStructure)
			->whereStatus('NOT IN', [\selling\Invoice::DRAFT, \selling\Invoice::CANCELED])
			->where('date BETWEEN '.\selling\Invoice::model()->format($from).' AND '.\selling\Invoice::model()->format($to))
			->group(new \Sql('SUBSTRING(date, 1, 7)'))
			->getCollection(index: ['month']);

	}

	public static function getForExport(\structure\Structure $eStructure, \Search $search) {

		return self::filterForExport($eStructure, $search)
			->select(self::getExportSelect())
			->where('m2.type = '.\selling\Customer::model()->format($search->get('type')), if: $search->get('type'))
			->where('m2.id', $search->get('customer'), if: $search->has('customer') and $search->get('customer')->notEmpty())
			->getCollection();

	}

	/**
	 * Les factures qu'un import à l'engagement écrit comme pièces de tiers : celles de la période encore
	 * sans empreinte, qu'aucun règlement n'a fait passer en comptabilité avant elles et que le cahier de
	 * caisse n'a pas touchées (FecLib::acceptAccrualDocument(), en SQL).
	 * @param $properties La sélection d'export par défaut ; l'écran des comptes manquants demande la sienne
	 */
	public static function getForAccrualImport(\structure\Structure $eStructure, string $from, string $to, array $properties = []): \Collection {

		if($properties === []) {
			$properties = self::getExportSelect();
		}

		return self::filterForAccrualImport($eStructure, $from, $to, imported: FALSE)
			->select($properties)
			->sort(['m1.date' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les factures de l'exercice mois par mois, à écrire comme pièces de tiers ou déjà écrites, pour la
	 * synthèse de l'écran d'import à l'engagement.
	 */
	public static function countForAccrualImport(\structure\Structure $eStructure, array $dates, bool $imported): \Collection {

		return self::filterForAccrualImport($eStructure, first($dates).'-01', date('Y-m-t', strtotime(last($dates).'-01')), $imported)
			->select(['month' => new \Sql('SUBSTRING(m1.date, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->group(new \Sql('SUBSTRING(m1.date, 1, 7)'))
			->getCollection(index: ['month']);

	}

	/**
	 * Une facture est écrite comme pièce de tiers quand elle porte une empreinte qu'aucun de ses règlements ne
	 * porte. Sans empreinte, elle reste à écrire tant qu'aucun de ses règlements n'est passé en comptabilité
	 * ni rapproché au cahier de caisse, et que ses ventes n'ont pas toutes été constatées à une clôture
	 * (`getAccruedIds()`).
	 */
	private static function filterForAccrualImport(\structure\Structure $eStructure, string $from, string $to, bool $imported): \selling\InvoiceModel {

		$mPayment = new \payment\PaymentModel()
			->whereInvoice(new \Sql('m1.id'));

		if($imported) {
			$mPayment->whereAccountingHash(new \Sql('m1.accountingHash'));
		} else {

			// Un acompte au journal laisse sa facture à importer, dont la pièce le reprend (FecLib::acceptAccrualDocument())
			$invoiceIds = self::filterForExport($eStructure, new \Search(['from' => $from, 'to' => $to]))
				->select(['id'])
				->where('m1.profile = "'.\selling\Invoice::FINAL.'"')
				->where('m1.accountingHash IS NULL')
				->getColumn('id');

			$advanceHashes = ($invoiceIds === []) ? [] : FecLib::getAdvanceHashes(\payment\Payment::model()
				->select(['accountingHash'])
				->whereStructure($eStructure)
				->whereAccountingHash('!=', NULL)
				->whereInvoice('IN', $invoiceIds)
				->getColumn('accountingHash'));

			$mPayment->or(
				fn() => $this
					->whereAccountingHash('!=', NULL)
					->whereAccountingHash('NOT IN', $advanceHashes, if: $advanceHashes !== []),
				fn() => $this->whereCash('!=', NULL),
			);

		}

		$accruedIds = $imported ? [] : self::getAccruedIds($eStructure, $from, $to);

		return self::filterForExport($eStructure, new \Search(['from' => $from, 'to' => $to]))
			->whereAccountingHash('!=', NULL, if: $imported)
			->whereAccountingHash(NULL, if: $imported === FALSE)
			->where('NOT '.$mPayment->existsSql())
			->where('m1.id', 'NOT IN', $accruedIds, if: $accruedIds !== []);

	}

	/**
	 * Les factures de la période dont toutes les ventes ont été constatées à la clôture d'un exercice en
	 * trésorerie, sans pièce à écrire (FecLib::isAccruedInvoice()) : elles n'entrent pas à l'engagement.
	 * La trace vit dans la base de la structure et la facture dans la base commune, donc les ventes
	 * constatées se lisent d'abord, et la règle se juge ensuite facture par facture, comme le générateur
	 * la juge, sur les traces lues en une fois (FecLib::loadAccruedSales()).
	 */
	private static function getAccruedIds(\structure\Structure $eStructure, string $from, string $to): array {

		$saleIds = \financialYear\Accrual::model()
			->select('sale')
			->whereSale('!=', NULL)
			->getColumn('sale')
			->getIds();

		if($saleIds === []) {
			return [];
		}

		$mSale = \selling\Sale::model()
			->select('invoice')
			->whereStructure($eStructure)
			->whereId('IN', $saleIds)
			->whereInvoice('!=', NULL);

		$cInvoice = \selling\Invoice::model()
			->select(['id', 'date', 'sales'])
			->whereStructure($eStructure)
			->whereId('IN', $mSale->getSql())
			->whereDate('BETWEEN', new \Sql(\selling\Invoice::model()->format($from).' AND '.\selling\Invoice::model()->format($to)))
			->getCollection();

		FecLib::loadAccruedSales($cInvoice);

		return $cInvoice
			->find(fn(\selling\Invoice $eInvoice) => FecLib::isAccruedInvoice($eInvoice))
			->getIds();

	}

	private static function filterForExport(\structure\Structure $eStructure, \Search $search): \selling\InvoiceModel {

		return \selling\Invoice::model()
			->join(\selling\Customer::model(), 'm1.customer = m2.id')
			->where('m2.accountingIgnoredAt IS NULL')
			->where('m1.status NOT IN ("'.\selling\Invoice::DRAFT.'", "'.\selling\Invoice::CANCELED.'")')
			->where(
				'm1.date BETWEEN '.\selling\Invoice::model()->format($search->get('from')).' AND '.\selling\Invoice::model()->format($search->get('to')),
				if: $search->get('from') and $search->get('to')
			)
			->where('m1.paymentStatus IS NULL OR m1.paymentStatus != "'.\selling\Invoice::NEVER_PAID.'"')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.id', 'IN', $search->get('ids'), if: $search->has('ids'))
			->whereInvoicing(NULL);

	}

	public static function getDepositsByIds(array $ids): \Collection {

		return \selling\Invoice::model()
			->select(self::getExportSelect())
			->join(\selling\Customer::model(), 'm1.customer = m2.id')
			->where('m1.id IN ('.join(', ', $ids).')')
			->getCollection(NULL, NULL, 'id');

	}

	public static function getExportSelect(): array {

		return [
			'id', 'date', 'number', 'document', 'structure', 'paymentStatus', 'accountingHash',
			'profile', 'deposits', 'sales',
			'priceExcludingVat', 'priceIncludingVat', 'netPriceIncludingVat', 'vat', 'taxes', 'hasVat', 'vatByRate', 'paymentAmount', 'overpaidAllocation', 'overpaidAllocationAmount',
			'customer' => [
				'id', 'name', 'type', 'destination',
				'thirdParty' => \thirdParty\ThirdParty::model()
					->select('id')
					->delegateElement('customer')

			],
			'cPayment' => \payment\Payment::model()
				->select(PaymentLib::getSelectionForDocument())
				->whereStatus(\payment\Payment::PAID)
				->delegateCollection('invoice', 'id'),
			'cSale' => \selling\Sale::model()
				->select([
					'id', 'shipping', 'shippingVatRate', 'deliveredAt', 'vat', 'vatByRate', 'priceExcludingVat', 'priceIncludingVat',
					'cItem' => \selling\Item::model()
						->select(['id', 'structure', 'price', 'netPriceExcludingVat', 'vatRate', 'accountNumber', 'type', 'deliveredAt', 'product' => ['id', 'proAccountNumber', 'privateAccountNumber', 'profile', 'structure', 'variantOf' => ['proAccountNumber', 'privateAccountNumber']]])
						->whereIngredientOf(NULL)
						->delegateCollection('sale'),
				])
				->delegateCollection('invoice'),
		];

	}

}

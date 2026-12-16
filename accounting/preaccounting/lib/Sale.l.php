<?php
namespace preaccounting;

Class SaleLib {

	const MARKET_PAYMENT_METHOD_FAKE_ID = 0;

	public static function countForPaymentAccountingCheck(\structure\Structure $eStructure, \Search $search): int {

		return self::filterForAccountingCheck($eStructure, $search)
			->where('m3.id IS NULL')
			->count();

	}

	public static function countForPaymentAccountingCheckByMonth(\structure\Structure $eStructure, \Search $search): \Collection {

		return self::filterForAccountingCheck($eStructure, $search)
			->select(['month' => new \Sql('SUBSTRING(m1.deliveredAt, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->where('m3.id IS NULL')
			->group(['m1_month'])
			->getCollection(index: ['month']);

	}

	public static function countDeliveredByMonth(\structure\Structure $eStructure, string $from, string $to, ?bool $hasInvoice = NULL): \Collection {

		return \selling\Sale::model()
			->select(['month' => new \Sql('SUBSTRING(deliveredAt, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->whereStructure($eStructure)
			->whereInvoice(NULL, if: $hasInvoice === FALSE)
			->whereInvoice('!=', NULL, if: $hasInvoice === TRUE)
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->whereProfile('IN', [\selling\Sale::SALE, \selling\Sale::MARKET])
			->where('deliveredAt BETWEEN '.\selling\Sale::model()->format($from).' AND '.\selling\Sale::model()->format($to))
			->group(new \Sql('SUBSTRING(deliveredAt, 1, 7)'))
			->getCollection(index: ['month']);

	}

	public static function getForAccountingCheck(\structure\Structure $eStructure, \Search $search): \Collection {

		return self::filterForAccountingCheck($eStructure, $search)
			->select(\selling\Sale::getSelection())
			->where('m1.closed = 0')
			->where('m3.id IS NULL')
			->sort(['deliveredAt' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

	}

	// Renvoie toutes les ventes payées incluses dans un paiement ou dans une facture elle-même incluse dans un paiement
	// Les ventes réglées sur la période, source de tout ce que la précomptabilité contrôle. Un client
	// écarté n'en fait jamais partie : ni ses ventes ni ses articles n'ont à être vérifiés, puisque
	// rien de ce qui le concerne n'ira en comptabilité.
	public static function getPaidSaleIdsForPeriod(\structure\Structure $eStructure, string $from, string $to): array {

		// Ventes issues de ventes payées
		$saleIdsFromInvoice = \payment\Payment::model()
			->join(\selling\Sale::model(), 'm1.invoice = m2.invoice')
			->join(\selling\Customer::model(), 'm2.customer = m3.id AND m3.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->where('m3.id IS NULL')
			->where('m1.invoice IS NOT NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m2.profile IN ("'.join('", "', [\selling\Sale::SALE, \selling\Sale::MARKET]).'")')
			->where('m1.paidAt BETWEEN '.\selling\Item::model()->format($from).' AND '.\selling\Item::model()->format($to))
			->where('m1.status = "'.\payment\Payment::PAID.'"')
			->where('m2.id IS NOT NULL')
			->getColumn(new \Sql('m2.id', 'int'));

		// Ventes issues de factures payées
		$saleIdsFromSale = \payment\Payment::model()
			->join(\selling\Sale::model(), 'm1.sale = m2.id')
			->join(\selling\Customer::model(), 'm2.customer = m3.id AND m3.accountingIgnoredAt IS NOT NULL', 'LEFT')
			->where('m3.id IS NULL')
			->where('m1.sale IS NOT NULL')
			->where('m1.status = "'.\payment\Payment::PAID.'"')
			->where('m1.structure = '.$eStructure['id'])
			->where('m2.profile IN ("'.join('", "', [\selling\Sale::SALE, \selling\Sale::MARKET]).'")')
			->where('m1.paidAt BETWEEN '.\selling\Item::model()->format($from).' AND '.\selling\Item::model()->format($to))
			->where('m2.id IS NOT NULL')
			->getColumn(new \Sql('m2.id', 'int'));

		return array_merge($saleIdsFromInvoice, $saleIdsFromSale);

	}

	public static function filterForAccountingCheck(\structure\Structure $eStructure, \Search $search): \selling\SaleModel {

		\selling\Sale::model()
			->join(\selling\Customer::model(), 'm1.customer = m2.id')
			->join(\payment\Payment::model(), 'm1.id = m3.sale', 'LEFT')
			->where('m2.accountingIgnoredAt IS NULL')
			->where('m3.status = '.\payment\Payment::model()->format(\payment\Payment::PAID), if: $search->has('paymentStatus') and $search->get('paymentStatus') === \payment\Payment::PAID) // Mode de règlement OK
			->where('m3.cash IS NULL');

		if($search->get('method') and $search->get('method')->notEmpty()) {

			\selling\Sale::model()
				->where('m3.method', $search->get('method'), if: $search->get('method')->notEmpty() and $search->get('method')['id'] !== self::MARKET_PAYMENT_METHOD_FAKE_ID);

		}

		return \selling\Sale::model()
			->wherePreparationStatus(\selling\Sale::DELIVERED)
			->where('priceExcludingVat != 0.0')
			->where('m1.invoice IS NULL')
			// Une souscription d'abonnement réglée en plusieurs fois entre en comptabilité par ses factures d'acompte, dont
			// les règlements gardent la vente : livrée sans facture finale, elle serait comptée une seconde fois
			->where('(m1.pass IS NULL OR NOT '.new \selling\InvoiceModel()->whereDepositSale(new \Sql('m1.id'))->existsSql().')')
			// Une souscription réglée par la cagnotte n'a jamais de facture : chaque part entre en comptabilité par le
			// règlement de la cagnotte qui la débite (`\pass\PassLib::debitWallet()`), et sa vente, livrée dès la
			// souscription, serait comptée une seconde fois
			->where('(m1.pass IS NULL OR NOT '.self::getPassWalletSql('m1.pass').')')
			->whereProfile('IN', [\selling\Sale::SALE, \selling\Sale::MARKET], if: ($search->has('method') === FALSE or $search->get('method')->empty() or $search->get('method')['id'] !== self::MARKET_PAYMENT_METHOD_FAKE_ID))
			->whereProfile('=', \selling\Sale::MARKET, if: $search->has('method') and $search->get('method')->notEmpty() and $search->get('method')['id'] === self::MARKET_PAYMENT_METHOD_FAKE_ID)
			->where('m1.type = "'.\selling\Sale::PRIVATE.'"')
			->where('m1.customer', $search->get('customer'), if: $search->get('customer') and $search->get('customer')->notEmpty())
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.id', 'IN', $search->get('ids'), if: $search->has('ids'))
			->where('m1.deliveredAt BETWEEN '.\selling\Sale::model()->format($search->get('from')).' AND '.\selling\Sale::model()->format($search->get('to')), if: $search->get('from') and $search->get('to'))
		;

	}

	/** Fabriquée à chaque appel : les modèles délégués ne servent qu'à une requête */
	private static function getAccountingSelect(): array {

		return [
			// La nature comptable et le compte du client : le règlement d'une vente en autoconsommation crédite sa contrepartie
			'id', 'customer' => ['name', 'type', 'destination', 'user', 'document', 'thirdParty', 'accountingNature', 'accountingIgnoredAt', 'accountingAccountNumber'], 'preparationStatus',
			'deliveredAt', 'document', 'structure', 'profile', 'type', 'accountingIgnoredAt', 'createdAt', 'taxes',
			'hasVat', 'priceExcludingVat', 'priceIncludingVat', 'vat', 'vatByRate', 'paymentAmount', 'overpaidAllocation', 'overpaidAllocationAmount',
			'shipping', 'shippingVatRate',
			'paymentStatus', 'closed', 'invoice', 'accountingHash',
			'marketParent' => ['customer' => ['name', 'type', 'destination', 'document']],
			'shopDate' => ['id', 'deliveryDate', 'status', 'orderStartAt', 'orderEndAt'], 'createdBy',
			'cPayment' => \payment\Payment::model()
				->select(PaymentLib::getSelectionForDocument())
				->whereStatus(\payment\Payment::PAID)
				->delegateCollection('sale', 'id'),
			'cItem' => \selling\Item::model()
				->select([
					'id', 'price', 'netPriceExcludingVat', 'vatRate', 'structure',
					'accountNumber', 'type', 'deliveredAt',
					'product' => ['id', 'proAccountNumber', 'privateAccountNumber', 'profile', 'variantOf' => ['proAccountNumber', 'privateAccountNumber']]
				])
				->whereIngredientOf(NULL)
				->delegateCollection('sale')
		];

	}

	/**
	 * Une vente sans document n'entre en comptabilité à l'engagement qu'une fois son mois échu (D6) :
	 * jusque-là elle peut encore être facturée, et c'est la facture qui entrerait.
	 */
	public static function getAccrualImportLimit(): string {

		return \Clock::format('Y-m-01');

	}

	/**
	 * Les ventes sans document qu'un import à l'engagement écrit comme pièces de tiers : livrées, sans
	 * facture, d'un client tenu en comptabilité, encore sans empreinte et sans règlement passé en
	 * comptabilité ni porté par le cahier de caisse (FecLib::acceptAccrualDocument(), en SQL), d'un
	 * mois échu.
	 * @param $properties La sélection comptable par défaut ; l'écran des comptes manquants demande la sienne
	 */
	public static function getForAccrualImport(\structure\Structure $eStructure, string $from, string $to, array $properties = []): \Collection {

		if($properties === []) {
			$properties = self::getAccountingSelect();
		}

		return self::filterForAccrualImport($eStructure, $from, $to, imported: FALSE)
			->select($properties)
			->where('m1.deliveredAt < '.\selling\Sale::model()->format(self::getAccrualImportLimit()))
			->sort(['m1.deliveredAt' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Les ventes sans document de l'exercice mois par mois, à écrire comme pièces de tiers ou déjà
	 * écrites, pour la synthèse de l'écran d'import à l'engagement. Sans la borne du mois échu : la
	 * synthèse annonce les ventes du mois en cours pour le mois suivant.
	 */
	public static function countForAccrualImport(\structure\Structure $eStructure, array $dates, bool $imported): \Collection {

		return self::filterForAccrualImport($eStructure, first($dates).'-01', date('Y-m-t', strtotime(last($dates).'-01')), $imported)
			->select(['month' => new \Sql('SUBSTRING(m1.deliveredAt, 1, 7)', 'string'), 'count' => new \Sql('COUNT(*)', 'int')])
			->group(new \Sql('SUBSTRING(m1.deliveredAt, 1, 7)'))
			->getCollection(index: ['month']);

	}

	/**
	 * Une vente est écrite comme pièce de tiers quand elle porte une empreinte qu'aucun de ses règlements ne
	 * porte. Sans empreinte, elle reste à écrire tant qu'aucun de ses règlements n'est passé en comptabilité
	 * ni rapproché au cahier de caisse.
	 */
	private static function filterForAccrualImport(\structure\Structure $eStructure, string $from, string $to, bool $imported): \selling\SaleModel {

		$mPayment = new \payment\PaymentModel()
			->whereSale(new \Sql('m1.id'));

		if($imported) {
			$mPayment->whereAccountingHash(new \Sql('m1.accountingHash'));
		} else {

			// Un acompte au journal laisse sa vente à importer, dont la pièce le reprend (FecLib::acceptAccrualDocument())
			$advanceHashes = FecLib::getAdvanceHashes(\payment\Payment::model()
				->select(['accountingHash'])
				->whereStructure($eStructure)
				->whereSource(\payment\Payment::SALE)
				->whereAccountingHash('!=', NULL)
				->whereSale('IN', new \selling\SaleModel()
					->select(['id'])
					->whereStructure($eStructure)
					->whereAccountingHash(NULL)
					->whereDeliveredAt('>=', $from)
					->whereDeliveredAt('<=', $to)
					->getSql())
				->getColumn('accountingHash'));

			$mPayment->or(
				fn() => $this
					->whereAccountingHash('!=', NULL)
					->whereAccountingHash('NOT IN', $advanceHashes, if: $advanceHashes !== []),
				fn() => $this->whereCash('!=', NULL),
			);

		}

		return \selling\Sale::model()
			->join(\selling\Customer::model(), 'm1.customer = m2.id AND (m2.accountingIgnoredAt IS NOT NULL OR m2.accountingNature IS NOT NULL)', 'LEFT')
			->where('m2.id IS NULL')
			->where('m1.structure = '.$eStructure['id'])
			->where('m1.preparationStatus = "'.\selling\Sale::DELIVERED.'"')
			->where('m1.profile = "'.\selling\Sale::SALE.'"')
			->where('m1.type = "'.\selling\Sale::PRIVATE.'"')
			->where('m1.invoice IS NULL')
			->where('m1.paymentStatus IS NULL OR m1.paymentStatus != "'.\selling\Sale::NEVER_PAID.'"')
			->where('m1.accountingIgnoredAt IS NULL')
			->where('m1.accountingHash IS NOT NULL', if: $imported)
			->where('m1.accountingHash IS NULL', if: $imported === FALSE)
			->where('m1.priceExcludingVat != 0.0')
			// La souscription réglée par la cagnotte n'est pas une pièce : ses parts entrent par les débits de la cagnotte
			// (`\preaccounting\FecPaymentLib::isPassWalletShare()`), et sa vente s'écrirait en plus d'eux
			->where('(m1.pass IS NULL OR NOT '.self::getPassWalletSql('m1.pass').')')
			->where('m1.deliveredAt BETWEEN '.\selling\Sale::model()->format($from).' AND '.\selling\Sale::model()->format($to))
			->where('NOT '.$mPayment->existsSql());

	}

	/**
	 * La vente de la colonne `$passColumn` est la souscription d'un abonnement réglé par la cagnotte
	 * (`\selling\Sale::isPassWallet()`), en SQL.
	 */
	public static function getPassWalletSql(string $passColumn): string {

		return new \pass\PassModel()
			->join(new \pass\OfferModel(), 's1.offer = s2.id')
			->where('s1.id', new \Sql($passColumn))
			->where('s2.paymentMode = '.\pass\Offer::model()->format(\pass\Offer::WALLET))
			->existsSql();

	}

	/**
	 * @param $paymentsRemaining Règlements des ventes de caisse d'un marché éclaté encore hors cahier, qui
	 * s'exportent un à un (`PaymentMarketLib::getSplit()`)
	 */
	public static function getForAccounting(\structure\Structure $eStructure, \Search $search, array $paymentsRemaining = []): \Collection {

		$search->set('paymentStatus', \payment\Payment::PAID);

		$cSale = self::filterForAccountingCheck($eStructure, $search)
			->select(self::getAccountingSelect())
			->sort(['m1_deliveredAt' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		if($paymentsRemaining !== []) {

			// Mêmes filtres que les autres ventes ; le client écarté est celui que Sale::getAccountingCustomer() rend,
			// le propre de la vente de caisse si elle en porte un, celui de son marché sinon
			$cSale->mergeCollection(\selling\Sale::model()
				->select(self::getAccountingSelect())
				->join(new \selling\SaleModel(), 'm1.marketParent = m2.id')
				->join(new \selling\CustomerModel(), 'COALESCE(m1.customer, m2.customer) = m3.id AND m3.accountingIgnoredAt IS NOT NULL', 'LEFT')
				->where('m3.id IS NULL')
				->where('m1.structure', $eStructure)
				->where('m1.id', 'IN', \payment\Payment::model()->whereId('IN', $paymentsRemaining)->getColumn('sale'))
				->where('m1.profile', \selling\Sale::SALE_MARKET)
				->where('m1.preparationStatus', \selling\Sale::DELIVERED)
				->where('m1.invoice IS NULL')
				->where('m1.priceExcludingVat != 0.0')
				->where('m1.type', \selling\Sale::PRIVATE)
				->getCollection(NULL, NULL, 'id'));

		}

		return $cSale;

	}

}

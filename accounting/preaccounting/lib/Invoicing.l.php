<?php
namespace preaccounting;

Class InvoicingLib {

	/**
	 * Parmi des factures électroniques données, celles qu'un écran de règlements écarte : les masquées
	 * (\invoicing\InvoicingLib::whereAccountable()), celles de l'autre sens que celui demandé, et, si
	 * $approvedPartially, celles approuvées partiellement ou sans statut.
	 *
	 * En liste et non en jointure : le règlement vit dans la base commune, la facture dans celle de
	 * la structure, et les deux ne se joignent jamais. La liste reçue est celle des factures que
	 * portent les règlements du périmètre de l'écran, donc bornée par sa période et non par
	 * l'historique de la structure ; celle rendue se pose sur `payment.invoicing` en NOT IN, ce qui
	 * laisse passer les règlements sans facture électronique.
	 */
	public static function getExcludedIds(array $invoicingIds, ?string $direction, bool $approvedPartially): array {

		if($invoicingIds === []) {
			return [];
		}

		$conditions = [
			fn() => $this->whereVisible(FALSE),
		];

		if($direction !== NULL) {
			$conditions[] = fn() => $this->where('NOT '.\invoicing\InvoicingLib::getDirectionCondition($direction));
		}

		if($approvedPartially) {
			$conditions[] = fn() => $this->wherePdpStatus(NULL);
			$conditions[] = fn() => $this->wherePdpStatus(\invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY);
		}

		return \invoicing\Invoicing::model()
			->whereId('IN', $invoicingIds)
			->or(...$conditions)
			->getColumn('id');

	}

	public static function getExportSelection(): array {

		return [
			// Surcharge de cPayment (par rapport à Invoicing pour FecLib::getPaymentCounterpart())
			'cPayment' => \payment\Payment::model()
				->select(PaymentLib::getSelectionForDocument())
				->whereStructure(\structure\Structure::getConnected())
				->whereStatus(\payment\Payment::PAID)
				->delegateCollection('invoicing', 'id'),
			'paymentAmount' => new \Sql('IF(paymentAmount IS NULL, 0, paymentAmount)'),
		] + \invoicing\Invoicing::getSelection();

	}

	/**
	 * Les factures rejetées ou refusées de la période qu'un rapprochement a réglées : les suggestions
	 * ne les proposant jamais, ce règlement vient d'un choix fait à la main.
	 *
	 * Deux requêtes, la facture vivant dans la base de la structure et le règlement dans la base
	 * commune. La liste part des factures, quelques unités par structure, et non des règlements.
	 */
	public static function getReconciledDeadIds(\structure\Structure $eStructure, ?string $from, ?string $to): array {

		$mInvoicing = new \invoicing\InvoicingModel();

		$invoicingIds = $mInvoicing
			->wherePdpStatus('IN', \invoicing\InvoicingSetting::DEAD_STATUSES)
			->where('date BETWEEN '.$mInvoicing->format($from).' AND '.$mInvoicing->format($to), if: ($from and $to))
			->getColumn('id');

		if($invoicingIds === []) {
			return [];
		}

		return new \payment\PaymentModel()
			->whereStructure($eStructure)
			->whereInvoicing('IN', $invoicingIds)
			->whereStatus(\payment\Payment::PAID)
			->or(
				fn() => $this->whereCashflow('!=', NULL),
				fn() => $this->whereCash('!=', NULL),
			)
			->getColumn('invoicing')
			->getIds();

	}

	public static function getForExport(\Search $search = new \Search()): \Collection {

		$invoicingIdsReconciled = self::getReconciledDeadIds(\structure\Structure::getConnected(), $search->get('from'), $search->get('to'));

		// Un client se retrouve dans les factures électroniques par son tiers, et seulement comme acheteur :
		// un client sans tiers n'en a aucune
		if($search->has('customer') and $search->get('customer')->notEmpty()) {

			$eCustomer = $search->get('customer');

			if($eCustomer['thirdParty']->empty()) {
				return new \Collection();
			}

			\invoicing\Invoicing::model()
				->whereDirection(\invoicing\Invoicing::OUT)
				->whereBuyer($eCustomer['thirdParty']);

		}

		return \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model(), $invoicingIdsReconciled)
			->select(self::getExportSelection())
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->where(new \Sql('direction IS NOT NULL'))
			->where(
				'date BETWEEN '.\invoicing\Invoicing::model()->format($search->get('from')).' AND '.\invoicing\Invoicing::model()->format($search->get('to')),
				if: $search->get('from') and $search->get('to')
			)
			->whereId('IN', $search->get('ids'), if: $search->has('ids'))
			->getCollection();

	}

	/**
	 * Les factures électroniques qu'un import à l'engagement écrit comme pièces de tiers : celles de la
	 * période encore sans empreinte, qu'aucun règlement n'a fait passer en comptabilité avant elles
	 * (FecLib::acceptAccrualDocument(), en SQL). Les bornes de statut sont celles que l'import de leurs
	 * règlements applique par getExcludedIds() : une facture que l'un écarte, l'autre ne l'écrit pas.
	 * Une facture rejetée ou refusée en fait partie dès qu'un rapprochement l'a réglée
	 * (getReconciledDeadIds()), et son règlement l'attend comme celui d'une autre.
	 * @param $properties La sélection d'export par défaut ; l'écran des comptes manquants demande la sienne
	 */
	public static function getForAccrualImport(\structure\Structure $eStructure, string $from, string $to, string $direction, array $properties = []): \Collection {

		if($properties === []) {
			$properties = self::getExportSelection();
		}

		$cInvoicing = self::filterForAccrualImport($eStructure, $from, $to, $direction, imported: FALSE)
			->select($properties)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

		return self::removeCarriedByPayment($eStructure, $cInvoicing, imported: FALSE);

	}

	/**
	 * Les factures électroniques de l'exercice mois par mois, à écrire comme pièces de tiers ou déjà
	 * écrites, pour la synthèse de l'écran d'import à l'engagement. Comptées en PHP : la facture vit
	 * dans la base de la structure et ses règlements dans la base commune, le compte ne se groupe pas
	 * en une requête.
	 */
	public static function countForAccrualImport(\structure\Structure $eStructure, array $dates, string $direction, bool $imported): array {

		$cInvoicing = self::filterForAccrualImport($eStructure, first($dates).'-01', date('Y-m-t', strtotime(last($dates).'-01')), $direction, $imported)
			->select(['id', 'date', 'accountingHash'])
			->getCollection(index: 'id');

		$counts = array_fill_keys($dates, 0);

		foreach(self::removeCarriedByPayment($eStructure, $cInvoicing, $imported) as $eInvoicing) {
			$counts[substr($eInvoicing['date'], 0, 7)]++;
		}

		return $counts;

	}

	/**
	 * Parmi des factures électroniques données, celles qui attendent encore leur pièce de tiers,
	 * rangées par mois : un règlement d'un autre mois que le leur attend qu'elles soient importées.
	 * @param $start La date avant laquelle plus aucune pièce ne s'écrit (FecLib::getAccrualImportStart())
	 */
	public static function getNotImportedIdsByMonth(array $invoicingIds, string $start): array {

		if($invoicingIds === []) {
			return [];
		}

		$idsByMonth = [];

		$cInvoicing = \invoicing\Invoicing::model()
			->select(['id', 'date'])
			->whereId('IN', $invoicingIds)
			->whereDate('>=', $start)
			->whereAccountingHash(NULL)
			->getCollection();

		foreach($cInvoicing as $eInvoicing) {
			$idsByMonth[substr($eInvoicing['date'], 0, 7)][] = $eInvoicing['id'];
		}

		return $idsByMonth;

	}

	/**
	 * Parmi des factures électroniques données, celles dont un règlement de l'exercice qui finit à `$end` est un acompte
	 * (FecPaymentLib::isAdvancePayment()) : sans empreinte, finales et vivantes, datées après `$end` d'un exercice à
	 * l'engagement ou d'aucun, et sans période de service qui finisse avant.
	 */
	public static function getAdvanceIds(array $invoicingIds, string $end, \Collection $cFinancialYear): array {

		if($invoicingIds === []) {
			return [];
		}

		return \invoicing\Invoicing::model()
			->select(['id', 'pdpStatus', 'date'])
			->whereId('IN', $invoicingIds)
			->whereProfile('!=', \invoicing\Invoicing::DEPOSIT)
			->whereAccountingHash(NULL)
			->whereDate('>', $end)
			->where('periodEndDate IS NULL OR periodEndDate > '.\invoicing\Invoicing::model()->format($end))
			->getCollection()
			->find(function(\invoicing\Invoicing $eInvoicing) use($cFinancialYear) {

				// Datée d'un exercice qui ne tient pas l'engagement, sa pièce ne reprendrait pas l'acompte
				$eFinancialYear = \financialYear\FinancialYearLib::getFinancialYearForDate($eInvoicing['date'], $cFinancialYear);

				return ($eInvoicing->isDead() === FALSE and ($eFinancialYear->empty() or $eFinancialYear->isAccrualEnabled()));

			})
			->getIds();

	}

	/**
	 * Parmi des factures électroniques données, celles dont les règlements attendent la clôture de leur
	 * exercice (FecPaymentLib::isAwaitingClosing()) : sans empreinte, vivantes, datées d'une des périodes.
	 * @param $periods FecPaymentLib::getAwaitedClosingPeriods()
	 */
	public static function getAwaitingClosingIds(array $invoicingIds, array $periods): array {

		if($invoicingIds === [] or $periods === []) {
			return [];
		}

		$mInvoicing = \invoicing\Invoicing::model();

		return \invoicing\InvoicingLib::whereAlive($mInvoicing)
			->select(['id'])
			->whereId('IN', $invoicingIds)
			->whereAccountingHash(NULL)
			->where(implode(' OR ', array_map(fn(array $period) => 'm1.date BETWEEN '.$mInvoicing->format($period[0]).' AND '.$mInvoicing->format($period[1]), $periods)))
			->getColumn('id');

	}

	private static function filterForAccrualImport(\structure\Structure $eStructure, string $from, string $to, string $direction, bool $imported): \invoicing\InvoicingModel {

		$invoicingIdsReconciled = self::getReconciledDeadIds($eStructure, $from, $to);

		return \invoicing\InvoicingLib::whereAccountable(\invoicing\Invoicing::model(), $invoicingIdsReconciled)
			->whereStatus(\invoicing\Invoicing::SYNCHRONIZED)
			->where(\invoicing\InvoicingLib::getDirectionCondition($direction))
			->wherePdpStatus('!=', NULL)
			->wherePdpStatus('!=', \invoicing\InvoicingSetting::STATUS_APPROVED_PARTIALLY)
			->where('date BETWEEN '.\invoicing\Invoicing::model()->format($from).' AND '.\invoicing\Invoicing::model()->format($to))
			->whereAccountingHash('!=', NULL, if: $imported)
			->whereAccountingHash(NULL, if: $imported === FALSE);

	}

	/**
	 * Retire des candidates celles qu'un règlement a fait passer en comptabilité ou au cahier de caisse
	 * avant elles, ou, parmi les importées, celles dont l'empreinte est aussi celle de l'un de leurs
	 * règlements, qui n'est pas une pièce à elles.
	 *
	 * Le règlement vit dans la base commune et la facture dans celle de la structure : seconde requête,
	 * bornée par les candidates, jamais une jointure.
	 */
	private static function removeCarriedByPayment(\structure\Structure $eStructure, \Collection $cInvoicing, bool $imported): \Collection {

		if($cInvoicing->empty()) {
			return $cInvoicing;
		}

		$mPayment = new \payment\PaymentModel()
			->select(['invoicing', 'accountingHash'])
			->whereStructure($eStructure)
			->whereInvoicing('IN', $cInvoicing->getIds());

		if($imported) {
			$mPayment->whereAccountingHash('!=', NULL);
		} else {
			$mPayment->or(
				fn() => $this->whereAccountingHash('!=', NULL),
				fn() => $this->whereCash('!=', NULL),
			);
		}

		$cPayment = $mPayment->getCollection();

		// Un acompte au journal laisse sa facture à importer, dont la pièce le reprend (FecLib::acceptAccrualDocument())
		$advanceHashes = $imported ? [] : FecLib::getAdvanceHashes(array_values(array_filter($cPayment->getColumn('accountingHash'))));

		foreach($cPayment as $ePayment) {

			$invoicingId = $ePayment['invoicing']['id'];

			if(
				$cInvoicing->offsetExists($invoicingId) === FALSE or
				in_array($ePayment['accountingHash'], $advanceHashes, TRUE)
			) {
				continue;
			}

			if($imported === FALSE or $ePayment['accountingHash'] === $cInvoicing[$invoicingId]['accountingHash']) {
				$cInvoicing->offsetUnset($invoicingId);
			}

		}

		return $cInvoicing;

	}

	/** Charge des invoicings par id (ex. factures d'acompte d'une finale) avec la sélection d'export. */
	public static function getByIds(array $ids): \Collection {

		if($ids === []) {
			return new \Collection();
		}

		return \invoicing\Invoicing::model()
			->select(self::getExportSelection())
			->whereId('IN', $ids)
			->getCollection(index: 'id');

	}

	// Remplit l'item si pertinent + l'invoice dans chaque Line
	public static function attachItemsToLines(\Collection $cInvoicing): void {

		$identifiers = [];
		foreach($cInvoicing as $eInvoicing) {
			foreach($eInvoicing['cLine'] as $eLine) {
				$identifiers[] = $eLine->getItemIdentifier();
			}
		}

		$cItem = ($identifiers === []) ? new \Collection() :
			\selling\Item::model()
				->select(\preaccounting\ResumeLib::itemPropertiesSelect())
				->whereId('IN', $identifiers)
				->whereStructure(\structure\Structure::getConnected())
				->getCollection(index: 'id');

		foreach($cInvoicing as $eInvoicing) {

			foreach($eInvoicing['cLine'] as $eLine) {

				$eLine['invoicing'] = $eInvoicing;

				$identifier = $eLine->getItemIdentifier();

				if(
					$eInvoicing['invoice']->notEmpty() and
					$cItem->offsetExists($identifier) and
					in_array($cItem[$identifier]['sale']['id'], $eInvoicing['invoice']['sales'])
				) {

					$eLine['item'] = $cItem[$identifier];

				} else {

					$eLine['item'] = new \selling\Item();

				}

			}
		}

	}

}
?>

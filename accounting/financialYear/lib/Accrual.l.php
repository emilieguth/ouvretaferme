<?php
namespace financialYear;

/**
 * La trace des pièces que la clôture d'un exercice a constatées au point des FNP et FAE, posée avec le
 * groupe d'écritures (`ClosingAccrualLib::writeEntry()`) et lue par le règlement d'une pièce, qui
 * doit savoir s'il solde une créance ou une dette (`preaccounting\FecLib::isAccruedAtClosing()`).
 *
 * Les lectures se font par lot de pièces et rendent les traces indexées par pièce puis par trace : une
 * vente encaissée au cahier sur deux lignes, une par taux, est constatée deux fois.
 */
class AccrualLib extends AccrualCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['financialYear', 'type', 'invoicing', 'invoice', 'sale', 'amountExcludingVat', 'vat'];
	}

	public static function getByInvoicing(array $ids): \Collection {
		return self::getByDocuments('invoicing', $ids);
	}

	public static function getByInvoice(array $ids): \Collection {
		return self::getByDocuments('invoice', $ids);
	}

	public static function getBySale(array $ids): \Collection {
		return self::getByDocuments('sale', $ids);
	}

	private static function getByDocuments(string $property, array $ids): \Collection {

		if($ids === []) {
			return new \Collection();
		}

		return Accrual::model()
			->select(Accrual::getSelection())
			->where($property, 'IN', $ids)
			->getCollection(index: [$property, 'id']);

	}

	/**
	 * Ce que la dernière clôture qui a constaté une facture reçue en a constaté, que son règlement solde
	 * (`preaccounting\FecLib::getVatAccruedLines()`) : la TVA de sa constatation, et la part que son écriture de clôture
	 * en a soldée au 44585 (`ClosingAccrualLib::getEntryLines()`), positives. Une écriture de clôture passée avant que le
	 * 44585 n'y entre n'en porte aucune.
	 *
	 * @return array{vat: float, deducted: float}
	 */
	public static function getVatClosing(\invoicing\Invoicing $eInvoicing): array {

		$eInvoicing->expects(['id']);

		$cAccrual = self::getByInvoicing([$eInvoicing['id']])[$eInvoicing['id']] ?? new \Collection();

		if($cAccrual->empty()) {
			return ['vat' => 0.0, 'deducted' => 0.0];
		}

		// Une facture constatée par plusieurs clôtures en trésorerie ne garde que la dernière : l'ouverture de chaque
		// exercice a extourné la précédente (`ClosingAccrualLib::getCashYearsBefore()`)
		$cAccrual = self::keepLatest($cAccrual);

		$vat = 0.0;
		$financialYearIds = [];

		foreach($cAccrual as $eAccrual) {
			$vat += (float)$eAccrual['vat'];
			$financialYearIds[] = $eAccrual['financialYear']['id'];
		}

		$deducted = array_sum(self::getClosingDeducted([$eInvoicing['id']], $financialYearIds)[$eInvoicing['id']] ?? []);

		return ['vat' => round(abs($vat), 2), 'deducted' => round(abs($deducted), 2)];

	}

	/**
	 * Ce que la dernière clôture qui a constaté chacune de ces factures reçues en a constaté, quand elle est celle de l'un
	 * de ces exercices, en deux lectures quel que soit leur nombre : la TVA de la constatation, et la part que l'écriture
	 * de clôture de l'exercice en a soldée au 44585, positives. La constatation de la déduction solde le 44586 de la
	 * clôture de son exercice (`vat\DeclarationPurchaseLib::writeFinding()`).
	 *
	 * @param \Collection<\invoicing\Invoicing> $cInvoicing
	 * @param \Collection<FinancialYear> $cFinancialYear
	 * @return array<int, array<int, array{vat: float, deducted: float}>> Par facture puis par exercice, le seul exercice de la dernière clôture qui l'a constatée
	 */
	public static function getVatClosingByInvoicing(\Collection $cInvoicing, \Collection $cFinancialYear): array {

		if($cInvoicing->empty() or $cFinancialYear->empty()) {
			return [];
		}

		$financialYearIds = $cFinancialYear->getIds();

		$vat = [];
		$financialYearIdsAccrued = [];

		foreach(self::getByInvoicing($cInvoicing->getIds()) as $invoicingId => $cAccrual) {

			// Comme getVatClosing(), la dernière clôture seule
			foreach(self::keepLatest($cAccrual) as $eAccrual) {

				$financialYearId = $eAccrual['financialYear']['id'];

				if(in_array($financialYearId, $financialYearIds, TRUE)) {
					$vat[$invoicingId][$financialYearId] = ($vat[$invoicingId][$financialYearId] ?? 0.0) + (float)$eAccrual['vat'];
					$financialYearIdsAccrued[$financialYearId] = $financialYearId;
				}

			}

		}

		if($vat === []) {
			return [];
		}

		$deducted = self::getClosingDeducted(array_keys($vat), array_values($financialYearIdsAccrued));

		$closing = [];

		foreach($vat as $invoicingId => $vatByFinancialYear) {

			foreach($vatByFinancialYear as $financialYearId => $vatFinancialYear) {

				$closing[$invoicingId][$financialYearId] = [
					'vat' => round(abs($vatFinancialYear), 2),
					'deducted' => round(abs($deducted[$invoicingId][$financialYearId] ?? 0.0), 2),
				];

			}

		}

		return $closing;

	}

	/**
	 * Ce que les lignes du 44585 des écritures de clôture de ces exercices soldent pour chacune de ces factures, débit moins
	 * crédit, par facture puis par exercice. Une ligne revient à la facture dont elle porte le fournisseur et le numéro, et
	 * c'est MySQL qui les rapproche, sous la collation de `document` (`@collate(general)`, `journal.yml`), celle sous
	 * laquelle une ligne se cherche par son numéro : le numéro d'une facture est binaire, et sans `COLLATE` MySQL les
	 * comparerait sous cette collation binaire, sensible à la casse. `<=>` rend aussi à une facture sans numéro ou sans
	 * fournisseur la ligne qui n'en porte pas.
	 *
	 * @return array<int, array<int, float>>
	 */
	private static function getClosingDeducted(array $invoicingIds, array $financialYearIds): array {

		$deducted = [];

		foreach(\journal\Operation::model()
			->select([
				'financialYear', 'amount', 'type',
				'invoicingId' => new \Sql('m2.id', 'int'),
			])
			->join(\invoicing\Invoicing::model(), 'm1.thirdParty <=> m2.seller AND m1.document <=> m2.number COLLATE utf8mb4_general_ci')
			->where('m2.id', 'IN', $invoicingIds)
			->where('m1.financialYear', 'IN', $financialYearIds)
			->where('m1.hash', 'IN', Reconciliation::model()->select('hash')->whereCheckKey(ReconciliationLib::CHECK_ACCRUAL)->whereHash('!=', NULL)->getSql())
			->where('m1.accountLabel', 'LIKE', \account\AccountSetting::VAT_BUY_UNPAID_DEDUCTED_CLASS.'%')
			->getCollection() as $eOperation) {

			$invoicingId = $eOperation['invoicingId'];
			$financialYearId = $eOperation['financialYear']['id'];

			$deducted[$invoicingId][$financialYearId] = ($deducted[$invoicingId][$financialYearId] ?? 0.0) + match($eOperation['type']) {
				\journal\Operation::DEBIT => (float)$eOperation['amount'],
				\journal\Operation::CREDIT => -(float)$eOperation['amount'],
			};

		}

		return $deducted;

	}

	/** Les traces de l'exercice le plus récent parmi celles données, lu par sa date de fin. */
	private static function keepLatest(\Collection $cAccrual): \Collection {

		$endDates = FinancialYearLib::getAll()->getColumn('endDate', 'id');

		$latest = NULL;

		foreach($cAccrual as $eAccrual) {

			$endDate = $endDates[$eAccrual['financialYear']['id']];

			if($latest === NULL or $endDate > $latest) {
				$latest = $endDate;
			}

		}

		return $cAccrual->find(fn(Accrual $eAccrual) => $endDates[$eAccrual['financialYear']['id']] === $latest);

	}

	/**
	 * Les traces d'un exercice, quand sa clôture remplace ou retire son groupe, ou qu'il est supprimé :
	 * le groupe suivant les recrée. Pas de validation, la clôture est seule à les écrire et à les retirer.
	 */
	public static function deleteByFinancialYear(FinancialYear $eFinancialYear): void {

		$cAccrual = Accrual::model()
			->select('id')
			->whereFinancialYear($eFinancialYear)
			->getCollection();

		foreach($cAccrual as $eAccrual) {
			self::delete($eAccrual);
		}

	}

}
?>

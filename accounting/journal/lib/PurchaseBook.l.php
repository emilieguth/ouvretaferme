<?php
namespace journal;

/**
 * Le registre des achats de l'activité commerciale, pour une année civile.
 *
 * Le micro-BIC l'exige de qui vend des marchandises ou fournit le logement (article 50-0, 5 du CGI,
 * article L123-28 du code de commerce), pas d'un prestataire de services. La fourniture du logement est
 * l'hôtellerie, qui se déclare en « Commerciale, ventes » ; les chambres d'hôtes et les meublés, classés ou
 * non, sont de la location meublée (BOI-BIC-DECLA-10-10-20 § 180) et n'y entrent pas. Le registre ne lit
 * donc que la catégorie « Commerciale, ventes ». Son contenu est celui de
 * l'article D123-205-1 du code de commerce : les achats dans l'ordre chronologique, les règlements en espèces
 * distingués, la référence de la pièce.
 *
 * Il sert la même population et la même année civile que le livre-journal des recettes, dont il reprend
 * les aides d'année plutôt que de les recopier. Une micro-entreprise, dont les comptes ne se rangent pas, y
 * lit tous ses achats. Il ne lit que la comptabilité, et les achats du cahier de
 * caisse pas encore importés se comptent à part, pour le dire en tête.
 */
class PurchaseBookLib {

	/**
	 * Les achats que lit le registre : achats, services extérieurs et autres services extérieurs. Ni les
	 * impôts (63), ni le personnel (64), ni la gestion, le financier, l'exceptionnel et les dotations (65 à
	 * 69), qui ne s'achètent pas.
	 */
	const PURCHASE_CLASSES = ['60', '61', '62'];

	/**
	 * La variation des stocks (603) est une écriture d'inventaire, pas un achat. Les rabais obtenus (609)
	 * restent : ils réduisent un achat, et se lisent au crédit, en négatif.
	 */
	const EXCLUDED_CLASS = '603';

	/** Les sources du cahier de caisse qui portent un achat : la saisie à la main et la facture reçue réglée en espèces. */
	const CASH_SOURCES = [\cash\Cash::BUY_MANUAL, \cash\Cash::INVOICING];

	/**
	 * Les années du livre-journal où au moins un exercice range un compte d'achat en « Commerciale, ventes »,
	 * ou est en micro-entreprise : sans ce compte, l'activité annexe n'a rien à montrer, et une année sans achat
	 * sur un tel compte s'ouvre quand même pour dire qu'elle a été cherchée.
	 */
	public static function getYears(): array {

		return array_values(array_filter(
			IncomeBookLib::getYears(),
			fn(int $year) => IncomeBookLib::getFinancialYears($year)->contains(fn(\financialYear\FinancialYear $eFinancialYear) => (
				$eFinancialYear->acceptMicroEntreprise() or
				self::getClasses($eFinancialYear) !== []
			))
		));

	}

	public static function getYearsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): array {

		return array_values(array_intersect(self::getYears(), IncomeBookLib::getYearsByFinancialYear($eFinancialYear)));

	}

	/** Les documents de l'exercice, un par année, comme le livre-journal. */
	public static function getDocuments(\financialYear\FinancialYear $eFinancialYear): array {

		return array_map(fn(int $year) => \financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, $year), self::getYearsByFinancialYear($eFinancialYear));

	}

	/**
	 * Les éditions du micro de l'exercice, année par année : le livre-journal puis le registre de la même année.
	 * Les années du registre sont parmi celles du livre-journal.
	 */
	public static function getDocumentsWithIncomeBooks(\financialYear\FinancialYear $eFinancialYear, array $purchaseBooks): array {

		$documents = [];

		foreach(IncomeBookLib::getDocuments($eFinancialYear) as $incomeBook) {

			$documents[] = $incomeBook;

			$purchaseBook = \financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, \financialYear\Document::getYear($incomeBook));

			if(in_array($purchaseBook, $purchaseBooks, TRUE)) {
				$documents[] = $purchaseBook;
			}

		}

		return $documents;

	}

	/**
	 * Les comptes d'achat de l'exercice rangés en « Commerciale, ventes », au numéro exact : un sous-compte
	 * non rangé n'hérite pas de la catégorie de son parent, comme au livre-journal. `getClassesByIncomeCategory()`
	 * ne nomme que les catégories qu'un compte porte, d'où l'absence possible de la clé.
	 */
	public static function getClasses(\financialYear\FinancialYear $eFinancialYear): array {

		$classes = \account\AccountLib::getClassesByIncomeCategory($eFinancialYear)[\account\Account::COMMERCIAL_SALES] ?? [];

		return array_values(array_filter(
			$classes,
			fn(string $class) => (
				array_any(self::PURCHASE_CLASSES, fn(string $purchaseClass) => str_starts_with($class, $purchaseClass)) and
				str_starts_with($class, self::EXCLUDED_CLASS) === FALSE
			)
		));

	}

	/** @return array<int, string[]> les comptes d'achat admis, par id de chacun des exercices */
	public static function getClassesByFinancialYear(\Collection $cFinancialYear): array {

		$classes = [];

		foreach($cFinancialYear as $eFinancialYear) {
			$classes[$eFinancialYear['id']] = self::getClasses($eFinancialYear);
		}

		return $classes;

	}

	/**
	 * Un compte entre au registre de son exercice : en micro-entreprise, tout achat des classes du registre, par
	 * préfixe puisque le numéro d'une écriture n'a pas de clé vers le plan ; sinon un compte rangé en
	 * « Commerciale, ventes », au numéro exact.
	 *
	 * @param string[] $classes les comptes rangés de l'exercice (`getClasses()`)
	 */
	public static function isPurchaseAccount(\financialYear\FinancialYear $eFinancialYear, array $classes, ?string $accountNumber): bool {

		if($accountNumber === NULL) {
			return FALSE;
		}

		if($eFinancialYear->acceptMicroEntreprise()) {
			return (
				array_any(self::PURCHASE_CLASSES, fn(string $purchaseClass) => str_starts_with($accountNumber, $purchaseClass)) and
				str_starts_with($accountNumber, self::EXCLUDED_CLASS) === FALSE
			);
		}

		return in_array($accountNumber, $classes, TRUE);

	}

	/**
	 * Une année dont un exercice est en micro-entreprise : son registre lit tous les achats et se nomme sans
	 * « activité commerciale ». Une année qui mêle l'activité annexe d'un exercice et la micro-entreprise d'un
	 * autre prend ce nom, qui reste juste pour les deux.
	 */
	public static function isMicroEntreprise(int $year): bool {

		return IncomeBookLib::getFinancialYears($year)->contains(fn(\financialYear\FinancialYear $eFinancialYear) => $eFinancialYear->acceptMicroEntreprise());

	}

	/**
	 * Le registre d'une année : ses exercices, ses achats dans l'ordre chronologique, le total HT et TTC, et les
	 * achats sans moyen de paiement, qui empêchent de distinguer les règlements en espèces qu'exige
	 * l'article D123-205-1 du code de commerce. Le TTC suit le taux de TVA de l'écriture, comme le seuil du
	 * micro-BNC au livre-journal. `isMicroEntreprise` dit qu'un exercice de l'année lit ses achats sans catégorie (`isMicroEntreprise()`).
	 *
	 * @return array{startDate: string, endDate: string, cFinancialYear: \Collection, isProvisional: bool, isMicroEntreprise: bool, cOperation: \Collection, total: float, totalIncludingVat: float, missing: int}
	 */
	public static function getBook(int $year): array {

		$cFinancialYear = IncomeBookLib::getFinancialYears($year);
		$cOperation = self::getOperations($year, $cFinancialYear);

		$total = 0.0;
		$totalIncludingVat = 0.0;
		$missing = 0;

		foreach($cOperation as $eOperation) {

			$total += $eOperation['purchase'];
			$totalIncludingVat += $eOperation['purchase'] * (1 + $eOperation['vatRate'] / 100);

			if($eOperation['paymentMethod']->empty()) {
				$missing++;
			}

		}

		return [
			'startDate' => IncomeBookLib::getStartDate($year),
			'endDate' => IncomeBookLib::getEndDate($year),
			'cFinancialYear' => $cFinancialYear,
			'isProvisional' => IncomeBookLib::isProvisional($year),
			'isMicroEntreprise' => self::isMicroEntreprise($year),
			'cOperation' => $cOperation,
			'total' => round($total, 2),
			'totalIncludingVat' => round($totalIncludingVat, 2),
			'missing' => $missing,
		];

	}

	/**
	 * Une seule requête sur tous les exercices de l'année, bornée à ses dates et aux comptes d'achat, de même
	 * forme que celle du livre-journal et par le même index (financialYear, accountLabel). Le compte retenu
	 * est celui de l'exercice de l'écriture : un exercice décalé peut ranger le même compte autrement.
	 * Un achat est au débit, un avoir fournisseur au crédit, d'où le signe de `purchase`.
	 */
	public static function getOperations(int $year, \Collection $cFinancialYear): \Collection {

		if($cFinancialYear->empty()) {
			return new \Collection();
		}

		$classesByFinancialYear = self::getClassesByFinancialYear($cFinancialYear);

		$cOperation = Operation::model()
			->select([
				'id', 'financialYear', 'date', 'accountNumber', 'document', 'description', 'amount', 'type', 'vatRate',
				'thirdParty' => ['name'],
				'paymentMethod' => ['name', 'fqn'],
			])
			->whereFinancialYear('IN', $cFinancialYear)
			->whereDate('BETWEEN', new \Sql(Operation::model()->format(IncomeBookLib::getStartDate($year)).' AND '.Operation::model()->format(IncomeBookLib::getEndDate($year))))
			->whereIsOpening(FALSE)
			->or(
				...array_map(fn(string $class) => fn() => $this->whereAccountLabel('LIKE', $class.'%'), self::PURCHASE_CLASSES)
			)
			->sort(['date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		$cOperationPurchase = $cOperation->find(fn(Operation $eOperation) => self::isPurchaseAccount(
			$cFinancialYear[$eOperation['financialYear']['id']],
			$classesByFinancialYear[$eOperation['financialYear']['id']],
			$eOperation['accountNumber']
		));

		foreach($cOperationPurchase as $eOperation) {
			$eOperation['purchase'] = match($eOperation['type']) {
				Operation::DEBIT => $eOperation['amount'],
				Operation::CREDIT => -$eOperation['amount'],
			};
		}

		return $cOperationPurchase;

	}

	/** Les achats du cahier de caisse de l'année pas encore en comptabilité, sur les seuls comptes du registre. */
	public static function getCashPending(int $year): array {

		$classesByFinancialYear = self::getClassesByFinancialYear(IncomeBookLib::getFinancialYears($year));

		return IncomeBookLib::getCashPending(
			$year,
			self::CASH_SOURCES,
			\cash\Cash::DEBIT,
			fn(\financialYear\FinancialYear $eFinancialYear, ?string $accountNumber) => self::isPurchaseAccount($eFinancialYear, $classesByFinancialYear[$eFinancialYear['id']], $accountNumber)
		);

	}

}
?>

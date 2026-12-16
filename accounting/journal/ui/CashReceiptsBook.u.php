<?php
namespace journal;

/**
 * Le livre des recettes au livre journal : la synthèse de la période au-dessus des onglets, et une section
 * du livre par onglet (`CashReceiptsBookLib`). Les tableaux ne dépendent pas de l'écran, pour que le PDF et
 * le tableur les reprennent.
 */
class CashReceiptsBookUi {

	public static function getSectionName(string $section): string {

		return match($section) {
			CashReceiptsBookLib::RECEIPTS => s("Livre des recettes"),
			CashReceiptsBookLib::PURCHASES => s("Registre des achats"),
			CashReceiptsBookLib::ASSETS => s("Achats d'investissement"),
			CashReceiptsBookLib::OTHERS => s("Hors recettes et dépenses"),
		};

	}

	public static function getOtherNatureName(string $nature): string {

		return match($nature) {
			CashReceiptsBookLib::CONTRIBUTIONS => s("Apports et prélèvements"),
			CashReceiptsBookLib::DEPOSITS => s("Dépôt-vente et sommes pour un tiers"),
			CashReceiptsBookLib::LOANS => s("Emprunts, parts, prêts et cautions"),
		};

	}

	/**
	 * Le nom d'une nature d'écriture au rattachement bancaire (`CashReceiptsBookLib::fillAttachNature()`), au
	 * singulier pour les sections, sous le nom de son groupe pour Hors recettes et dépenses.
	 */
	public static function getAttachNatureName(string $nature): string {

		return match($nature) {
			CashReceiptsBookLib::RECEIPTS => s("Recette"),
			CashReceiptsBookLib::PURCHASES => s("Dépense"),
			CashReceiptsBookLib::ASSETS => s("Investissement"),
			CashReceiptsBookLib::CONTRIBUTIONS, CashReceiptsBookLib::DEPOSITS, CashReceiptsBookLib::LOANS => self::getOtherNatureName($nature),
		};

	}

	private static function getEmptyText(string $section, bool $searched): string {

		if($searched) {
			return match($section) {
				CashReceiptsBookLib::RECEIPTS => s("Aucune recette ne correspond à la recherche"),
				CashReceiptsBookLib::PURCHASES => s("Aucun achat ne correspond à la recherche"),
				CashReceiptsBookLib::ASSETS => s("Aucun achat d'investissement ne correspond à la recherche"),
				CashReceiptsBookLib::OTHERS => s("Aucun apport, prélèvement, dépôt-vente ni prêt ne correspond à la recherche"),
			};
		}

		return match($section) {
			CashReceiptsBookLib::RECEIPTS => s("Aucune recette sur la période"),
			CashReceiptsBookLib::PURCHASES => s("Aucun achat sur la période"),
			CashReceiptsBookLib::ASSETS => s("Aucun achat d'investissement sur la période"),
			CashReceiptsBookLib::OTHERS => s("Aucun apport, prélèvement, dépôt-vente ni prêt sur la période"),
		};

	}

	/** L'adresse d'une section du livre au livre journal, recherche comprise. */
	public static function url(\structure\Structure $eStructure, string $section, string $query = ''): string {
		return \structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode='.$section.($query === '' ? '' : '&'.$query);
	}

	/**
	 * Ce qui est entré, ce qui est sorti et la différence, sur la période et la recherche de l'écran, dans la
	 * forme de `CashReceiptsBookLib::summarizeBook()`. Les investissements restent hors des dépenses.
	 */
	public function getSummary(array $summary, bool $hasVat): string {

		$figures = [];

		foreach(self::getSummaryFigures($summary, $hasVat) as [$value, $label, $annotation]) {
			$figures[] = \main\DesignUi::getFigure($value, $label, annotation: $annotation ?? '');
		}

		return \main\DesignUi::getFigures($figures, layout: '3');

	}

	/**
	 * L'annotation de la tuile des dépenses, sur cet écran, son PDF et la Synthèse, quand la période porte des
	 * achats d'investissement, que les dépenses ne comptent pas. Elle prend la précision de la tuile qui la porte.
	 */
	public static function getAssetsAnnotation(array $summary, ?int $precision = NULL): ?string {

		if($summary['hasAssets'] === FALSE) {
			return NULL;
		}

		return s("hors {value} d'investissement", \util\TextUi::money($summary['assets'], precision: $precision));

	}

	/**
	 * Les trois tuiles de l'écran et du PDF : la valeur, son libellé, et l'annotation de la tuile des dépenses
	 * quand la période porte des achats d'investissement.
	 */
	private static function getSummaryFigures(array $summary, bool $hasVat): array {

		return [
			[\util\TextUi::money($summary['receipts']), $hasVat ? s("Recettes HT") : s("Recettes"), NULL],
			[
				\util\TextUi::money($summary['expenses']),
				$hasVat ? s("Dépenses HT") : s("Dépenses"),
				self::getAssetsAnnotation($summary),
			],
			[\util\TextUi::money($summary['result']), s("Recettes moins dépenses"), NULL],
		];

	}

	/**
	 * Le menu de la tête du livre journal, sur les onglets du livre : il télécharge le livre entier, ses quatre
	 * sections, sur l'exercice affiché et la recherche de l'écran. Sur l'onglet Général (`$general`), il télécharge
	 * les écritures de l'onglet, avec leurs comptes.
	 */
	public function getDownload(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $context, array $filters, bool $general = FALSE): string {

		$query = ['financialYear' => $eFinancialYear['id']] + $filters + array_intersect_key($context, ['margin' => TRUE]);

		// Le PDF des écritures part de la route du livre (`page/cashReceiptsBook.p.php`, `general`), le tableur de la sienne
		[$routeXlsx, $queryPdf] = $general ?
			['/journal/cashReceiptsBook:downloadGeneralXlsx', $query + ['general' => 1]] :
			['/journal/cashReceiptsBook:downloadXlsx', $query];

		$h = '<a class="btn btn-outline-secondary dropdown-toggle" data-dropdown="bottom-end">'.\main\DesignUi::getGestureLabel('download', s("Télécharger")).'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<a href="'.\structure\StructureUi::urlConnected('/journal/cashReceiptsBook:downloadPdf', $eStructure).'&'.http_build_query($queryPdf).'" class="dropdown-item" data-ajax-download data-waiter="'.s("Génération en cours...").'">'.\Asset::icon('file-pdf').' '.s("PDF").'</a>';
			$h .= '<a href="'.\structure\StructureUi::urlConnected($routeXlsx, $eStructure).'&'.http_build_query($query).'" class="dropdown-item" data-ajax-download>'.\Asset::icon('file-spreadsheet').' '.s("Tableur").'</a>';
		$h .= '</div>';

		return $h;

	}

	/** Le titre du PDF, qui imprime les quatre sections du livre (tranché le 2026-11-05). */
	public function getPdfTitle(): string {
		return s("Recettes et dépenses");
	}

	/** Le nom du PDF et du tableur, avec la période : celle de la recherche, à défaut les bornes de l'exercice. */
	public function getFilename(string $startDate, string $endDate, string $extension): string {
		return 'recettes-et-depenses-'.$startDate.'-'.$endDate.'.'.$extension;
	}

	/**
	 * Le livre entier en tableur, pour `\util\XlsxLib::build()` : une feuille par section, dans l'ordre des onglets,
	 * les noms des colonnes en première ligne, puis les écritures. Les mêmes données et les mêmes totaux que l'écran
	 * et le PDF, à ceci près qu'une TVA absente vaut zéro et non un tiret, pour que la colonne se somme.
	 */
	public function getXlsx(array $book, bool $hasVat, bool $searched): array {

		$sheets = [];

		foreach(CashReceiptsBookLib::SECTIONS as $section) {

			$sheets[self::getSectionName($section)] = ($section === CashReceiptsBookLib::OTHERS) ?
				$this->getXlsxOthers($book[$section], $searched) :
				$this->getXlsxSection($book[$section], $section, $hasVat, $searched);

		}

		return $sheets;

	}

	/** Les écritures, une ligne vide, le total par taux s'il y en a plusieurs, puis le total, en gras. */
	private function getXlsxSection(array $bookSection, string $section, bool $hasVat, bool $searched): array {

		$header = [
			s("Date"),
			s("N° de facture ou de ticket"),
			s("Libellé"),
			match($section) {
				CashReceiptsBookLib::RECEIPTS => s("Client"),
				CashReceiptsBookLib::PURCHASES, CashReceiptsBookLib::ASSETS => s("Fournisseur"),
			},
		];

		if($hasVat) {
			array_push($header, s("Taux TVA (%)"), s("HT (€)"), s("TVA (€)"), s("TTC (€)"));
		} else {
			$header[] = s("Montant (€)");
		}

		$rows = [$header];

		if($bookSection['cOperation']->empty()) {

			$rows[] = [self::getEmptyText($section, $searched)];

			return ['rows' => $rows, 'columns' => [0 => \util\XlsxLib::DATE], 'bold' => [0]];

		}

		foreach($bookSection['cOperation'] as $eOperation) {

			$row = [
				$eOperation['date'],
				$eOperation['document'],
				$eOperation['description'],
				$eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['name'] : NULL,
			];

			if($hasVat) {
				$rate = (float)$eOperation['vatRate'];
				array_push($row, ($rate === 0.0) ? NULL : $rate, self::getXlsxAmount($eOperation['amountExcludingVat']), self::getXlsxAmount($eOperation['vatAmount']), self::getXlsxAmount($eOperation['amountIncludingVat']));
			} else {
				$row[] = self::getXlsxAmount($eOperation['amountIncludingVat']);
			}

			$rows[] = $row;

		}

		$rows[] = [];

		if($hasVat and $bookSection['hasSeveralRates']) {

			foreach($bookSection['byRate'] as $rate => $total) {

				// En texte brut : le taux de l'écran porte une balise, qu'une cellule écrirait telle quelle
				$label = ((float)$rate === 0.0) ? s("Total sans TVA") : s("Total à {value} %", \util\TextUi::number((float)$rate, NULL));

				$rows[] = [$label, NULL, NULL, NULL, NULL, self::getXlsxAmount($total['amountExcludingVat']), self::getXlsxAmount($total['vatAmount']), self::getXlsxAmount($total['amountIncludingVat'])];

			}

		}

		$total = $bookSection['total'];

		$rows[] = $hasVat ?
			[s("Total"), NULL, NULL, NULL, NULL, self::getXlsxAmount($total['amountExcludingVat']), self::getXlsxAmount($total['vatAmount']), self::getXlsxAmount($total['amountIncludingVat'])] :
			[s("Total"), NULL, NULL, NULL, self::getXlsxAmount($total['amountIncludingVat'])];

		return ['rows' => $rows, 'columns' => [0 => \util\XlsxLib::DATE], 'bold' => [0, array_key_last($rows)]];

	}

	/**
	 * Ce qui n'est ni recette ni dépense, sans total comme à l'écran : la nature en première colonne et non en ligne
	 * de groupe, pour que la feuille se filtre, ce qui entre et ce qui sort chacun dans sa colonne, en positif.
	 */
	private function getXlsxOthers(array $bookSection, bool $searched): array {

		$rows = [[s("Nature"), s("Date"), s("N° de facture ou de ticket"), s("Libellé"), s("Entrée (€)"), s("Sortie (€)")]];

		if($bookSection['cOperation']->empty()) {
			$rows[] = [self::getEmptyText(CashReceiptsBookLib::OTHERS, $searched)];
		}

		foreach($bookSection['byNature'] as $nature => $cOperationNature) {

			foreach($cOperationNature as $eOperation) {

				$amount = $eOperation['amountIncludingVat'];

				$rows[] = [
					self::getOtherNatureName($nature),
					$eOperation['date'],
					$eOperation['document'],
					$eOperation['description'],
					($amount > 0) ? self::getXlsxAmount($amount) : NULL,
					($amount < 0) ? self::getXlsxAmount(-1 * $amount) : NULL,
				];

			}

		}

		return ['rows' => $rows, 'columns' => [1 => \util\XlsxLib::DATE], 'bold' => [0]];

	}

	/** Un avoir qui annule une recette laisse un -0.0, qu'un tableur afficherait « -0,00 » : il se ramène à zéro. */
	private static function getXlsxAmount(float $amount): float {
		return ($amount == 0) ? 0.0 : $amount;
	}

	/**
	 * Le titre du PDF et du tableur des écritures de l'onglet Général (avis du 2026-12-11) : ni grand
	 * livre ni balance, qui regroupent par compte, ni le livre des recettes, que les onglets du livre téléchargent.
	 */
	public function getGeneralTitle(): string {
		return s("Écritures du livre des recettes");
	}

	/** Le nom du PDF et du tableur des écritures, avec la période : celle de la recherche, à défaut les bornes de l'exercice. */
	public function getGeneralFilename(string $startDate, string $endDate, string $extension): string {
		return 'ecritures-du-livre-des-recettes-'.$startDate.'-'.$endDate.'.'.$extension;
	}

	/**
	 * Les écritures de l'onglet Général en tableur, une feuille : les noms des colonnes, puis une ligne par écriture,
	 * avec les colonnes de l'écran, le numéro de compte et son libellé dans deux colonnes pour que la feuille se filtre par compte. Ni regroupement
	 * ni total par compte, qui en feraient un grand livre ; ni total, que la trésorerie retirée déséquilibre. Une
	 * recherche qui filtre se dit en tête de feuille, critère par critère, comme au PDF.
	 *
	 * @param array<int, ?string> $accounts le libellé du compte de chaque écriture, par écriture (`CashReceiptsBookLib::getGeneralAccounts()`)
	 */
	public function getGeneralXlsx(\Collection $cOperation, array $accounts, array $filters, \thirdParty\ThirdParty $eThirdParty, \bank\Cashflow $eCashflow, \Collection $cPaymentMethod, array $amountRange): array {

		$filters = self::getGeneralFiltersApplied($filters, $eThirdParty, $eCashflow, $cPaymentMethod);
		$criteria = self::getCriteria($filters, $eThirdParty, $amountRange, $eCashflow, $cPaymentMethod);

		$rows = [];
		$bold = [];

		// Comme au PDF, une feuille filtrée le dit avant ses écritures : sans cela, elle se lirait comme le livre entier
		if($criteria !== []) {

			$bold[] = 0;
			$rows[] = [self::getCriteriaTitle()];

			foreach($criteria as $criterion) {
				$rows[] = $criterion;
			}

			$rows[] = [];

		}

		$bold[] = count($rows);
		$rows[] = [s("Date"), s("N° de facture ou de ticket"), s("Numéro de compte"), s("Compte"), s("Libellé"), s("Tiers"), s("Débit (€)"), s("Crédit (€)")];

		if($cOperation->empty()) {
			$rows[] = [self::getGeneralEmptyText($filters !== [])];
		}

		foreach($cOperation as $eOperation) {

			$rows[] = [
				$eOperation['date'],
				$eOperation['document'],
				self::getGeneralAccountNumber($eOperation),
				$accounts[$eOperation['id']] ?? NULL,
				$eOperation['description'],
				$eOperation['thirdParty']->notEmpty() ? $eOperation['thirdParty']['name'] : NULL,
				($eOperation['type'] === Operation::DEBIT) ? self::getXlsxAmount($eOperation['amount']) : NULL,
				($eOperation['type'] === Operation::CREDIT) ? self::getXlsxAmount($eOperation['amount']) : NULL,
			];

		}

		return [$this->getGeneralTitle() => ['rows' => $rows, 'columns' => [0 => \util\XlsxLib::DATE], 'bold' => $bold]];

	}

	/** Le numéro de compte tel que l'écran l'écrit : saisi, ou à défaut sur huit chiffres. */
	private static function getGeneralAccountNumber(Operation $eOperation): string {
		return $eOperation['accountLabel'] ?? str_pad((string)$eOperation['accountNumber'], 8, '0');
	}

	private static function getGeneralEmptyText(bool $searched): string {
		return $searched ? s("Aucune écriture ne correspond à la recherche") : s("Aucune écriture");
	}

	/**
	 * Les écritures de l'onglet Général en PDF : la tête des documents comptables, la recherche quand elle filtre, puis
	 * un tableau d'une ligne par écriture dans l'ordre des dates, le libellé du compte sous son numéro. Ni regroupement
	 * ni solde par compte.
	 *
	 * @param array<int, ?string> $accounts le libellé du compte de chaque écriture, par écriture
	 */
	public function getGeneralPdf(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $filters, \thirdParty\ThirdParty $eThirdParty, \bank\Cashflow $eCashflow, \Collection $cPaymentMethod, array $amountRange, \Collection $cOperation, array $accounts): string {

		\Asset::css('financialYear', 'pdf.css');

		$meta = implode(' · ', [
			s("Année {value}", $eFinancialYear->getLabel()),
			s("du {from} au {to}", ['from' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE), 'to' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),
		]);

		$filters = self::getGeneralFiltersApplied($filters, $eThirdParty, $eCashflow, $cPaymentMethod);

		$h = \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure($eStructure, $this->getGeneralTitle(), $meta);

		$h .= self::getPdfCriteria($filters, $eThirdParty, $amountRange, $eCashflow, $cPaymentMethod);

		$h .= '<table class="pdf-table-bordered">';

			if($cOperation->notEmpty()) {

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content">'.s("Date").'</th>';
						$h .= '<th class="pdf-th-document">'.s("N° de facture ou de ticket").'</th>';
						$h .= '<th>'.s("Compte").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="pdf-th-name">'.s("Tiers").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("Débit (€)").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("Crédit (€)").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

			}

			$h .= '<tbody>';

				if($cOperation->empty()) {

					$h .= '<tr>';
						$h .= '<td colspan="7" class="color-muted">'.self::getGeneralEmptyText($filters !== []).'</td>';
					$h .= '</tr>';

				}

				foreach($cOperation as $eOperation) {

					$account = $accounts[$eOperation['id']] ?? NULL;

					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
						$h .= '<td class="pdf-td-wrap">'.IncomeBookUi::getDocument($eOperation).'</td>';
						$h .= '<td>';
							$h .= encode(self::getGeneralAccountNumber($eOperation));
							if($account !== NULL) {
								$h .= '<br/><span class="color-muted">'.encode($account).'</span>';
							}
						$h .= '</td>';
						$h .= '<td class="pdf-td-wrap">'.encode($eOperation['description']).'</td>';
						$h .= '<td>'.($eOperation['thirdParty']->notEmpty() ? encode($eOperation['thirdParty']['name']) : \util\TextUi::none()).'</td>';
						$h .= '<td class="text-end">'.(($eOperation['type'] === Operation::DEBIT) ? self::getAmount($eOperation['amount']) : '').'</td>';
						$h .= '<td class="text-end">'.(($eOperation['type'] === Operation::CREDIT) ? self::getAmount($eOperation['amount']) : '').'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= IncomeBookUi::getPdfFooter($eStructure);

		return $h;

	}

	/**
	 * Le livre entier en PDF, un seul document sur le modèle de la balance (`BalanceUi::getPdfTBody()`) : la tête,
	 * les chiffres et la recherche une fois, puis les recettes, les achats et l'investissement dans un tableau où
	 * chaque section s'ouvre sur sa ligne de totaux, et ce qui n'est ni recette ni dépense dans un second. Les
	 * mêmes données et les mêmes totaux que les onglets de l'écran.
	 */
	public function getPdf(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $filters, \thirdParty\ThirdParty $eThirdParty, array $amountRange, array $book, array $summary, bool $hasVat): string {

		// Les marges de la page et la racine des documents comptables, comme la balance et le livre-journal annuel
		\Asset::css('financialYear', 'pdf.css');

		$meta = implode(' · ', [
			s("Année {value}", $eFinancialYear->getLabel()),
			s("du {from} au {to}", ['from' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE), 'to' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]),
		]);

		// Un tiers qui ne désigne aucun élément n'est pas appliqué par la recherche : l'imprimer annoncerait un
		// filtre sur un livre qui reste entier, comme le jeton que l'écran retire pour la même raison.
		if($eThirdParty->empty()) {
			unset($filters['thirdParty']);
		}

		$searched = ($filters !== []);

		$h = \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure($eStructure, $this->getPdfTitle(), $meta);

		$h .= \main\PdfUi::getFigures(self::getSummaryFigures($summary, $hasVat));

		$h .= self::getPdfCriteria($filters, $eThirdParty, $amountRange);

		$h .= $this->getPdfBook($book, $hasVat, $searched);
		$h .= $this->getPdfOthers($book[CashReceiptsBookLib::OTHERS], $searched);

		$h .= IncomeBookUi::getPdfFooter($eStructure);

		return $h;

	}

	/**
	 * La recherche en tableau, le critère en face de sa valeur : les noms sont ceux des groupes de l'omnibox,
	 * et une période d'un mois ou d'un trimestre garde le nom que son jeton lui donne. Le règlement et l'opération
	 * bancaire ne se cherchent que sur l'onglet Général.
	 */
	private static function getPdfCriteria(array $filters, \thirdParty\ThirdParty $eThirdParty, array $amountRange, \bank\Cashflow $eCashflow = new \bank\Cashflow(), \Collection $cPaymentMethod = new \Collection()): string {

		$criteria = self::getCriteria($filters, $eThirdParty, $amountRange, $eCashflow, $cPaymentMethod);

		if($criteria === []) {
			return '';
		}

		$h = '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th colspan="2">'.self::getCriteriaTitle().'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($criteria as [$group, $value]) {

					$h .= '<tr>';
						$h .= '<td>'.$group.'</td>';
						$h .= '<td>'.encode($value).'</td>';
					$h .= '</tr>';

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	private static function getCriteriaTitle(): string {
		return s("Écritures retenues par la recherche");
	}

	/**
	 * La recherche, critère par critère, en texte brut, pour le PDF et pour le tableur : le nom du groupe de l'omnibox,
	 * puis le texte cherché tel qu'il a été tapé, ou le nom du jeton pour les autres critères.
	 *
	 * @return array<array{string, string}>
	 */
	private static function getCriteria(array $filters, \thirdParty\ThirdParty $eThirdParty, array $amountRange, \bank\Cashflow $eCashflow, \Collection $cPaymentMethod): array {

		$groups = JournalUi::getOmniboxGroups();

		$criteria = [];

		foreach(JournalUi::getOmniboxLabels($filters, $eThirdParty, $eCashflow, $cPaymentMethod) as [$criterion, $label]) {

			$value = match($criterion) {
				'description', 'document' => $filters[$criterion],
				'amount' => self::getPdfAmountRange($amountRange),
				'periodStart', 'periodEnd' => \util\DateUi::numeric($filters[$criterion], \util\DateUi::DATE),
				'period', 'accountLabel', 'thirdParty', 'hasDocument', 'withoutProof', 'type', 'paymentMethod', 'cashflowFilter', 'needsAsset', 'unbalanced', 'vatRate', 'rate', 'hash', 'cashflow' => $label,
			};

			$criteria[] = [$groups[$criterion], $value];

		}

		return $criteria;

	}

	/**
	 * Un élément cherché que la recherche ne retrouve pas n'est pas appliqué : l'imprimer annoncerait un filtre sur une
	 * liste qui reste entière, comme le jeton que l'écran retire pour la même raison.
	 */
	private static function getGeneralFiltersApplied(array $filters, \thirdParty\ThirdParty $eThirdParty, \bank\Cashflow $eCashflow, \Collection $cPaymentMethod): array {

		if($eThirdParty->empty()) {
			unset($filters['thirdParty']);
		}

		if($eCashflow->empty()) {
			unset($filters['cashflow']);
		}

		if($cPaymentMethod->offsetExists($filters['paymentMethod'] ?? '') === FALSE) {
			unset($filters['paymentMethod']);
		}

		return $filters;

	}

	/**
	 * Les bornes que la recherche applique, la marge comprise : un montant cherché retient les écritures autour de
	 * lui, et le document dit ce qu'il contient. Une marge nulle laisse deux bornes égales, qui s'impriment en une.
	 */
	private static function getPdfAmountRange(array $amountRange): string {

		[$start, $end] = $amountRange;

		if($start === $end) {
			return \util\TextUi::money($start);
		}

		return s("de {start} à {end}", ['start' => \util\TextUi::money($start), 'end' => \util\TextUi::money($end)]);

	}

	/**
	 * Les recettes, les achats et l'investissement dans un seul tableau, sous les mêmes colonnes. Une section
	 * s'ouvre sur sa ligne de totaux, comme une classe de la balance, et finit par ses totaux par taux quand elle
	 * en a plusieurs ; une section vide garde sa ligne et dit qu'elle n'a rien.
	 */
	private function getPdfBook(array $book, bool $hasVat, bool $searched): string {

		$columns = $hasVat ? 8 : 5;

		$h = '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-min-content">'.s("Date").'</th>';
					$h .= '<th class="pdf-th-document">'.s("N° de facture ou de ticket").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="pdf-th-name">'.s("Tiers").'</th>';
					if($hasVat) {
						$h .= '<th class="td-min-content text-end">'.s("Taux TVA").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("HT (€)").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("TVA (€)").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("TTC (€)").'</th>';
					} else {
						$h .= '<th class="td-min-content text-end">'.s("Montant (€)").'</th>';
					}
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach(CashReceiptsBookLib::SECTIONS as $section) {

					if($section === CashReceiptsBookLib::OTHERS) {
						continue;
					}

					$bookSection = $book[$section];
					$isEmpty = $bookSection['cOperation']->empty();

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= self::getPdfTotalCells(self::getSectionName($section), $bookSection['total'], $hasVat);
					$h .= '</tr>';

					if($isEmpty) {
						$h .= '<tr>';
							$h .= '<td colspan="'.$columns.'" class="color-muted">'.self::getEmptyText($section, $searched).'</td>';
						$h .= '</tr>';
						continue;
					}

					foreach($bookSection['cOperation'] as $eOperation) {

						$h .= '<tr>';
							$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
							$h .= '<td>'.IncomeBookUi::getDocument($eOperation).'</td>';
							$h .= '<td class="pdf-td-wrap">'.encode($eOperation['description']).'</td>';
							$h .= '<td>'.($eOperation['thirdParty']->notEmpty() ? encode($eOperation['thirdParty']['name']) : \util\TextUi::none()).'</td>';
							if($hasVat) {
								$hasRate = ((float)$eOperation['vatRate'] !== 0.0);
								$h .= '<td class="text-end">'.($hasRate ? \util\TextUi::pc((float)$eOperation['vatRate'], 1) : \util\TextUi::none()).'</td>';
								$h .= '<td class="text-end">'.self::getAmount($eOperation['amountExcludingVat']).'</td>';
								$h .= '<td class="text-end">'.($hasRate ? self::getAmount($eOperation['vatAmount']) : \util\TextUi::none()).'</td>';
								$h .= '<td class="text-end">'.self::getAmount($eOperation['amountIncludingVat']).'</td>';
							} else {
								$h .= '<td class="text-end">'.self::getAmount($eOperation['amountIncludingVat']).'</td>';
							}
						$h .= '</tr>';

					}

					if($hasVat and $bookSection['hasSeveralRates']) {

						foreach($bookSection['byRate'] as $rate => $totalRate) {

							$label = ((float)$rate === 0.0) ? s("Total sans TVA") : s("Total à {value}", \util\TextUi::pc((float)$rate, 1));

							$h .= '<tr class="pdf-tr-ml-1">';
								$h .= '<td colspan="5">'.$label.'</td>';
								$h .= '<td class="text-end">'.self::getAmount($totalRate['amountExcludingVat']).'</td>';
								$h .= '<td class="text-end">'.((float)$rate === 0.0 ? \util\TextUi::none() : self::getAmount($totalRate['vatAmount'])).'</td>';
								$h .= '<td class="text-end">'.self::getAmount($totalRate['amountIncludingVat']).'</td>';
							$h .= '</tr>';

						}

					}

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/** Le nom d'une section et ses totaux, à zéro pour une section sans écriture : un total imprimé est un montant. */
	private static function getPdfTotalCells(string $label, array $total, bool $hasVat): string {

		if($hasVat) {
			$h = '<td colspan="5">'.$label.'</td>';
			$h .= '<td class="text-end">'.self::getAmount($total['amountExcludingVat']).'</td>';
			$h .= '<td class="text-end">'.self::getAmount($total['vatAmount']).'</td>';
			$h .= '<td class="text-end">'.self::getAmount($total['amountIncludingVat']).'</td>';
		} else {
			$h = '<td colspan="4">'.$label.'</td>';
			$h .= '<td class="text-end">'.self::getAmount($total['amountIncludingVat']).'</td>';
		}

		return $h;

	}

	/**
	 * Ce qui n'est ni recette ni dépense, à la suite du premier tableau : la ligne de la section, au rang des trois
	 * autres, puis un groupe par nature, en retrait, ce qui entre et ce qui sort chacun dans sa colonne, en positif,
	 * comme à l'écran. La ligne du groupe marque seule l'appartenance, la première cellule d'une écriture étant sa
	 * date.
	 */
	private function getPdfOthers(array $bookSection, bool $searched): string {

		$h = '<table class="pdf-table-bordered">';

			if($bookSection['cOperation']->notEmpty()) {

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="td-min-content">'.s("Date").'</th>';
						$h .= '<th class="pdf-th-document">'.s("N° de facture ou de ticket").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("Entrée (€)").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("Sortie (€)").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

			}

			$h .= '<tbody>';

				$h .= '<tr class="overview_group-total tr-bold">';
					$h .= '<td colspan="5">'.self::getSectionName(CashReceiptsBookLib::OTHERS).'</td>';
				$h .= '</tr>';

				if($bookSection['cOperation']->empty()) {

					$h .= '<tr>';
						$h .= '<td colspan="5" class="color-muted">'.self::getEmptyText(CashReceiptsBookLib::OTHERS, $searched).'</td>';
					$h .= '</tr>';

				} else {

					foreach($bookSection['byNature'] as $nature => $cOperationNature) {

						if($cOperationNature->empty()) {
							continue;
						}

						$h .= '<tr class="tr-bold pdf-tr-ml-1">';
							$h .= '<td colspan="5">'.self::getOtherNatureName($nature).'</td>';
						$h .= '</tr>';

						foreach($cOperationNature as $eOperation) {

							$amount = $eOperation['amountIncludingVat'];

							$h .= '<tr>';
								$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
								$h .= '<td>'.IncomeBookUi::getDocument($eOperation).'</td>';
								$h .= '<td class="pdf-td-wrap">'.encode($eOperation['description']).'</td>';
								$h .= '<td class="text-end">'.($amount > 0 ? self::getAmount($amount) : '').'</td>';
								$h .= '<td class="text-end">'.($amount < 0 ? self::getAmount(-1 * $amount) : '').'</td>';
							$h .= '</tr>';

						}

					}

				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/** Les onglets du livre, avant l'onglet Général. */
	public function getTabs(\structure\Structure $eStructure, ?string $selectedSection, string $query): string {

		$h = '';

		foreach(CashReceiptsBookLib::SECTIONS as $section) {
			$h .= '<a class="tab-item'.($selectedSection === $section ? ' selected' : '').'" data-tab="journal-'.$section.'" href="'.self::url($eStructure, $section, $query).'">';
				$h .= '<div class="text-center">'.self::getSectionName($section).'</div>';
			$h .= '</a>';
		}

		return $h;

	}

	/**
	 * Les colonnes sont celles du gabarit de .journal-receipts (journal.css), où chaque cellule se place par sa
	 * classe : une colonne qu'un écran n'affiche pas n'a pas de cellule, et sa piste tombe à zéro. Le taux et la
	 * TVA d'une écriture sans TVA, où la notion ne s'applique pas, se rendent en tiret.
	 */
	public function getSection(\structure\Structure $eStructure, array $book, string $section, bool $hasVat, bool $searched): string {

		$cOperation = $book[$section]['cOperation'];

		if($cOperation->empty()) {
			return \main\DesignUi::getBlockEmpty(self::getEmptyText($section, $searched));
		}

		if($section === CashReceiptsBookLib::OTHERS) {
			return $this->getOthers($eStructure, $book[$section]['byNature']);
		}

		$h = '<div class="util-table util-table-even util-table-hover util-table-sticky util-table-labels-sm-down journal-receipts">';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="journal-receipts-date">'.s("Date").'</div>';
				$h .= '<div class="journal-receipts-document">'.s("N° de facture ou de ticket").'</div>';
				$h .= '<div class="journal-receipts-label">'.s("Libellé").'</div>';
				$h .= '<div class="journal-receipts-third">'.match($section) {
					CashReceiptsBookLib::RECEIPTS => s("Client"),
					CashReceiptsBookLib::PURCHASES, CashReceiptsBookLib::ASSETS => s("Fournisseur"),
				}.'</div>';
				if($hasVat) {
					$h .= '<div class="journal-receipts-rate text-end hide-sm-down">'.s("Taux TVA").'</div>';
					$h .= '<div class="journal-receipts-excluding text-end">'.s("HT (€)").'</div>';
					$h .= '<div class="journal-receipts-vat text-end">'.s("TVA (€)").'</div>';
					$h .= '<div class="journal-receipts-including text-end hide-sm-down">'.s("TTC (€)").'</div>';
				} else {
					$h .= '<div class="journal-receipts-including text-end">'.s("Montant (€)").'</div>';
				}
				$h .= '<div class="journal-receipts-gear"></div>';
			$h .= '</div>';

			$h .= '<div class="util-table-title">'.match($section) {
				CashReceiptsBookLib::RECEIPTS => s("Recettes"),
				CashReceiptsBookLib::PURCHASES, CashReceiptsBookLib::ASSETS => s("Dépenses"),
			}.' '.\main\DesignUi::getCounter($cOperation->count()).'</div>';

			foreach($cOperation as $eOperation) {

				$h .= '<div class="util-table-row">';
					$h .= '<div class="journal-receipts-date">'.self::getDate($eOperation).'</div>';
					$h .= '<div class="journal-receipts-document">'.IncomeBookUi::getDocument($eOperation).'</div>';
					$h .= '<div class="journal-receipts-label">'.encode($eOperation['description']).'</div>';
					$h .= '<div class="journal-receipts-third">'.($eOperation['thirdParty']->notEmpty() ? encode($eOperation['thirdParty']['name']) : \util\TextUi::none()).'</div>';
					if($hasVat) {
						$hasRate = ((float)$eOperation['vatRate'] !== 0.0);
						$h .= '<div class="journal-receipts-rate text-end hide-sm-down">'.($hasRate ? \util\TextUi::pc((float)$eOperation['vatRate'], 1) : \util\TextUi::none()).'</div>';
						$h .= '<div class="journal-receipts-excluding text-end" data-label="'.s("HT").'">'.self::getAmount($eOperation['amountExcludingVat']).'</div>';
						$h .= '<div class="journal-receipts-vat text-end" data-label="'.s("TVA").'">'.($hasRate ? self::getAmount($eOperation['vatAmount']) : \util\TextUi::none()).'</div>';
						$h .= '<div class="journal-receipts-including text-end hide-sm-down">'.self::getAmount($eOperation['amountIncludingVat']).'</div>';
					} else {
						$h .= '<div class="journal-receipts-including text-end">'.self::getAmount($eOperation['amountIncludingVat']).'</div>';
					}
					$h .= '<div class="journal-receipts-gear">'.self::getGear($eStructure, $eOperation, $section).'</div>';
				$h .= '</div>';

			}

			$h .= $hasVat ? $this->getTotalsByRate($book[$section]) : $this->getTotal($book[$section]);

		$h .= '</div>';

		return $h;

	}

	/** Le total par taux en pied, dans les colonnes du détail ; un seul taux n'a que le total, sans intertitre. */
	private function getTotalsByRate(array $bookSection): string {

		$h = '';

		if($bookSection['hasSeveralRates']) {

			$h .= '<div class="util-table-title">'.s("Par taux de TVA").'</div>';

			foreach($bookSection['byRate'] as $rate => $total) {

				$label = ((float)$rate === 0.0) ? s("Total sans TVA") : s("Total à {value}", \util\TextUi::pc((float)$rate, 1));

				$h .= '<div class="util-table-row journal-receipts-subtotal">';
					$h .= '<div class="journal-receipts-label">'.$label.'</div>';
					$h .= '<div class="journal-receipts-excluding text-end">'.self::getAmount($total['amountExcludingVat']).'</div>';
					$h .= '<div class="journal-receipts-vat text-end">'.((float)$rate === 0.0 ? \util\TextUi::none() : self::getAmount($total['vatAmount'])).'</div>';
					$h .= '<div class="journal-receipts-including text-end hide-sm-down">'.self::getAmount($total['amountIncludingVat']).'</div>';
				$h .= '</div>';

			}

		}

		$total = $bookSection['total'];

		$h .= '<div class="util-table-row journal-receipts-total">';
			$h .= '<div class="journal-receipts-label">'.s("Total").'</div>';
			$h .= '<div class="journal-receipts-excluding text-end t-highlight">'.self::getAmount($total['amountExcludingVat']).'</div>';
			$h .= '<div class="journal-receipts-vat text-end">'.self::getAmount($total['vatAmount']).'</div>';
			$h .= '<div class="journal-receipts-including text-end hide-sm-down">'.self::getAmount($total['amountIncludingVat']).'</div>';
		$h .= '</div>';

		return $h;

	}

	private function getTotal(array $bookSection): string {

		$h = '<div class="util-table-row journal-receipts-total">';
			$h .= '<div class="journal-receipts-label">'.s("Total").'</div>';
			$h .= '<div class="journal-receipts-including text-end t-highlight">'.self::getAmount($bookSection['total']['amountIncludingVat']).'</div>';
		$h .= '</div>';

		return $h;

	}

	/** Un tableau, un groupe par nature, ce qui entre et ce qui sort chacun dans sa colonne, en positif. */
	private function getOthers(\structure\Structure $eStructure, array $byNature): string {

		$h = '<div class="util-table util-table-even util-table-hover util-table-sticky util-table-labels-sm-down journal-receipts journal-receipts-others">';

			$h .= '<div class="util-table-head">';
				$h .= '<div class="journal-receipts-date">'.s("Date").'</div>';
				$h .= '<div class="journal-receipts-document">'.s("N° de facture ou de ticket").'</div>';
				$h .= '<div class="journal-receipts-label">'.s("Libellé").'</div>';
				$h .= '<div class="journal-receipts-entered text-end">'.s("Entrée (€)").'</div>';
				$h .= '<div class="journal-receipts-exited text-end">'.s("Sortie (€)").'</div>';
				$h .= '<div class="journal-receipts-gear"></div>';
			$h .= '</div>';

			foreach($byNature as $nature => $cOperationNature) {

				if($cOperationNature->empty()) {
					continue;
				}

				$h .= '<div class="util-table-title">'.self::getOtherNatureName($nature).' '.\main\DesignUi::getCounter($cOperationNature->count()).'</div>';

				foreach($cOperationNature as $eOperation) {

					$amount = $eOperation['amountIncludingVat'];

					$h .= '<div class="util-table-row">';
						$h .= '<div class="journal-receipts-date">'.self::getDate($eOperation).'</div>';
						$h .= '<div class="journal-receipts-document">'.IncomeBookUi::getDocument($eOperation).'</div>';
						$h .= '<div class="journal-receipts-label">'.encode($eOperation['description']).'</div>';
						$h .= '<div class="journal-receipts-entered text-end" data-label="'.s("Entré").'">'.($amount > 0 ? self::getAmount($amount) : '').'</div>';
						$h .= '<div class="journal-receipts-exited text-end" data-label="'.s("Sorti").'">'.($amount < 0 ? self::getAmount(-1 * $amount) : '').'</div>';
						$h .= '<div class="journal-receipts-gear">'.self::getGear($eStructure, $eOperation, CashReceiptsBookLib::OTHERS).'</div>';
					$h .= '</div>';

				}

			}

		$h .= '</div>';

		return $h;

	}

	/** Le livre n'a pas de colonne de cadenas : celui d'une écriture figée se pose devant sa date. */
	private static function getDate(\journal\Operation $eOperation): string {

		$date = \util\DateUi::numeric($eOperation['date']);

		if($eOperation->isLocked() === FALSE) {
			return $date;
		}

		return '<span class="color-muted">'.\Asset::icon('lock-fill').'</span> '.$date;

	}

	/**
	 * La roue d'une ligne, celle de l'onglet Général, sous un titre qui dit la recette ou la dépense et son
	 * montant TTC, ce que le livre affiche ; hors recettes et dépenses, ce qui entre ou sort.
	 */
	private static function getGear(\structure\Structure $eStructure, \journal\Operation $eOperation, string $section): string {

		$amount = $eOperation['amountIncludingVat'];
		$values = ['date' => \util\DateUi::numeric($eOperation['date']), 'amount' => \util\TextUi::money(abs($amount))];

		$title = match($section) {
			CashReceiptsBookLib::RECEIPTS => s("Recette du {date} de {amount}", $values),
			CashReceiptsBookLib::PURCHASES, CashReceiptsBookLib::ASSETS => s("Dépense du {date} de {amount}", $values),
			CashReceiptsBookLib::OTHERS => ($amount < 0) ? s("Sortie du {date} de {amount}", $values) : s("Entrée du {date} de {amount}", $values),
		};

		return new JournalUi()->displayActions($eStructure, $eOperation, new \Search(), FALSE, $title);

	}

	/** L'unité est dans l'en-tête de la colonne, la cellule n'en porte pas. */
	private static function getAmount(float $amount): string {
		return \util\TextUi::number($amount, 2);
	}

}
?>

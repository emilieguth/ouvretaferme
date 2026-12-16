<?php
namespace journal;

class PdfUi {

	public function __construct() {
	}

	/**
	 * L'en-tête et le bloc de la structure, tels que la charte les pose.
	 *
	 * Hors du `<thead>` : ce qui se répète en haut de chaque page, c'est l'intitulé
	 * des colonnes, pas le nom du document.
	 */
	private static function getChrome(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $type, ?string $title = NULL): string {

		$libPdf = new \financialYear\PdfUi();

		$h = \main\PdfUi::getHeader();

		$h .= \main\PdfUi::getStructure(
			$eStructure,
			$title ?? $libPdf->getTitle($type, $eFinancialYear->isClosed() === FALSE),
			$libPdf->getPeriod($eStructure, $eFinancialYear)
		);

		return $h;

	}

	/**
	 * Sans pagination : le `footerTemplate` de Puppeteer la pose déjà sur chaque page.
	 */
	private static function getFooter(\structure\Structure $eStructure): string {

		return \main\PdfUi::getFooter(
			$eStructure,
			note: s("Document établi le {date}, non attesté par un expert-comptable.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)])
		);

	}

	public function balance(\structure\Structure $eStructure, array $trialBalanceData, string $type): string {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$h = self::getChrome($eStructure, $eFinancialYear, $type);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= new BalanceUi()->getPdfTHead($eFinancialYear);
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= new BalanceUi()->getPdfTBody($trialBalanceData);
			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<div class="pdf-note">'.s("Le solde est débiteur quand il est positif, créditeur quand il est négatif.").'</div>';

		$h .= self::getFooter($eStructure);

		return $h;

	}

	public function book(\structure\Structure $eStructure, \Collection $cOperation, \financialYear\FinancialYear $eFinancialYear, ?string $lettering, string $date, bool $withLettering, bool $hasLate): string {

		$title = BookUi::getPdfTitle(new \financialYear\PdfUi()->getTitle(\financialYear\DocumentLib::BOOK, $eFinancialYear->isClosed() === FALSE), $eFinancialYear, $lettering, $date);

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::BOOK, $title);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= new BookUi()->getPdfTHead($withLettering);
			$h .= '</thead>';

			$h .= '<tbody>';
				$h .= new BookUi()->getPdfTBody($cOperation, $withLettering);
			$h .= '</tbody>';

		$h .= '</table>';

		if($hasLate) {
			$h .= '<div class="pdf-note">'.s("* Lettrée après le {value}.", \util\DateUi::numeric($date)).'</div>';
		}

		$h .= self::getFooter($eStructure);

		return $h;

	}


	/**
	 * La balance des clients ou des fournisseurs (lot C de l'engagement) : les lignes de l'onglet
	 * « Soldes », colonne pour colonne. Un montant nul s'écrit 0, comme à l'écran ; au solde, un seul sens porte le montant et un tiers
	 * soldé écrit 0 au débit.
	 */
	public function thirdPartyBalance(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $title, array $rows, array $totals): string {

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::THIRD_PARTY, $title);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Tiers").'</th>';
					$h .= '<th>'.s("Compte").'</th>';
					$h .= '<th class="text-end">'.s("Total débit").'</th>';
					$h .= '<th class="text-end">'.s("Total crédit").'</th>';
					$h .= '<th class="text-end">'.s("Solde débiteur").'</th>';
					$h .= '<th class="text-end">'.s("Solde créditeur").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($rows as $row) {

					$h .= '<tr>';
						$h .= '<td>'.ThirdPartyBalanceUi::getRowName($row).'</td>';
						$h .= '<td>'.encode(implode(', ', $row['accounts'])).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($row['debit']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($row['credit']).'</td>';
						[$balanceDebit, $balanceCredit] = ThirdPartyBalanceUi::getBalanceAmounts($row);
						$h .= '<td class="text-end">'.$balanceDebit.'</td>';
						$h .= '<td class="text-end">'.$balanceCredit.'</td>';
					$h .= '</tr>';

				}

				$h .= self::getTotal(2, array_map(fn(float $amount) => \util\TextUi::money($amount), [$totals['debit'], $totals['credit'], $totals['balanceDebit'], $totals['balanceCredit']]));

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= self::getFooter($eStructure);

		return $h;

	}

	/** La balance âgée : ce qui reste dû par tranche de retard, les lignes de l'onglet « Ancienneté ». */
	public function thirdPartyAged(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $side, string $title, array $rows, array $totals): string {

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::THIRD_PARTY, $title);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Tiers").'</th>';
					$h .= '<th>'.s("Compte").'</th>';
					$h .= '<th class="text-end">'.s("Non échu").'</th>';
					$h .= '<th class="text-end">'.s("1 à 30 j").'</th>';
					$h .= '<th class="text-end">'.s("31 à 60 j").'</th>';
					$h .= '<th class="text-end">'.s("61 à 90 j").'</th>';
					$h .= '<th class="text-end">'.s("Plus de 90 j").'</th>';
					$h .= '<th class="text-end">'.s("Solde").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($rows as $row) {

					$h .= '<tr>';
						$h .= '<td>'.ThirdPartyBalanceUi::getRowName($row).'</td>';
						$h .= '<td>'.encode(implode(', ', $row['accounts'])).'</td>';
						foreach($row['ages'] as $value) {
							$h .= '<td class="text-end">'.\util\TextUi::money($value).'</td>';
						}
						$h .= '<td class="text-end">'.\util\TextUi::money($row['balance']).'</td>';
					$h .= '</tr>';

				}

				$h .= self::getTotal(2, [...array_map(fn(float $amount) => \util\TextUi::money($amount), $totals['ages']), \util\TextUi::money($totals['balance'])]);

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<div class="pdf-note">'.s("L'ancienneté se compte depuis l'échéance du document, à défaut depuis sa date. Pour un à-nouveau, c'est la date du document d'origine qui compte.").' '.self::getSideNote($side).'</div>';

		$h .= self::getFooter($eStructure);

		return $h;

	}

	/**
	 * Le grand livre des tiers, ou celui d'un seul : un bloc par tiers, ouvert par son nom et ses
	 * comptes, fermé par son total, puis les totaux du document. Le solde de chaque ligne est le solde
	 * progressif de son compte, dans le sens normal du côté, comme à l'écran. Un tiers qui porte
	 * plusieurs comptes les reprend un par un. La colonne « Lettre » suit celle de l'écran.
	 */
	public function thirdPartyBook(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $side, string $title, array $rowsAll, array $books, array $totals, bool $withLettered): string {

		$withLettering = ($withLettered or array_any($books, fn(array $book) => $book['hasPartial']));
		$columns = $withLettering ? 8 : 7;

		$h = self::getChrome($eStructure, $eFinancialYear, \financialYear\DocumentLib::THIRD_PARTY, $title);

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Pièce").'</th>';
					$h .= '<th>'.s("Description").'</th>';
					$h .= '<th>'.s("Échéance").'</th>';
					if($withLettering) {
						$h .= '<th>'.s("Lettre").'</th>';
					}
					$h .= '<th class="text-end">'.s("Débit").'</th>';
					$h .= '<th class="text-end">'.s("Crédit").'</th>';
					$h .= '<th class="text-end">'.s("Solde").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($books as $key => $book) {

					$row = $rowsAll[$key];

					$h .= '<tr class="overview_group-total tr-bold">';
						$h .= '<td colspan="'.$columns.'">';
							$h .= ThirdPartyBalanceUi::getRowName($row);
							if($row['name'] !== NULL) {
								$h .= ' · '.encode(implode(', ', $row['accounts']));
							}
						$h .= '</td>';
					$h .= '</tr>';

					foreach($book['accounts'] as $account) {

						if(count($book['accounts']) > 1) {
							$h .= '<tr class="pdf-tr-muted">';
								$h .= '<td colspan="'.$columns.'">'.encode($account['name'] === NULL ? $account['accountLabel'] : $account['accountLabel'].' · '.$account['name']).'</td>';
							$h .= '</tr>';
						}

						foreach($account['lines'] as $line) {

							$h .= '<tr class="pdf-tr-ml-1">';
								$h .= '<td>'.\util\DateUi::numeric($line['eOperation']['date']).'</td>';
								$h .= '<td>'.IncomeBookUi::getDocument($line['eOperation']).'</td>';
								$h .= '<td>'.encode($line['eOperation']['description']).'</td>';
								$h .= '<td>'.($line['dueDate'] === NULL ? '' : \util\DateUi::numeric($line['dueDate'])).'</td>';
								if($withLettering) {
									$h .= '<td>'.encode($line['lettering'] ?? '').'</td>';
								}
								$h .= '<td class="text-end">'.($line['debit'] === NULL ? '' : \util\TextUi::money($line['debit'])).'</td>';
								$h .= '<td class="text-end">'.($line['credit'] === NULL ? '' : \util\TextUi::money($line['credit'])).'</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($line['balance']).'</td>';
							$h .= '</tr>';

						}

					}

					if($row['name'] === NULL) {
						$label = s("Total du compte {value}", encode(implode(', ', $row['accounts'])));
					} else {
						$label = s("Total du tiers {value}", encode($row['name']));
					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td colspan="'.($columns - 3).'">'.$label.'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($book['debit']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($book['credit']).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($book['balance']).'</td>';
					$h .= '</tr>';

				}

				// Un seul bloc a déjà son total : les totaux du document le rediraient.
				if(count($books) > 1) {
					$h .= self::getTotal($columns - 3, array_map(fn(float $amount) => \util\TextUi::money($amount), [$totals['debit'], $totals['credit'], $totals['balance']]));
				}

			$h .= '</tbody>';

		$h .= '</table>';

		$h .= '<div class="pdf-note">'.self::getSideNote($side).'</div>';

		$h .= self::getFooter($eStructure);

		return $h;

	}

	/** Le sens du solde, qui suit le côté comme à l'écran, alors que le grand livre général le lit toujours au débit. */
	private static function getSideNote(string $side): string {

		return match($side) {
			ThirdPartyBalanceLib::CUSTOMER => s("Le solde est débiteur quand il est positif, créditeur quand il est négatif."),
			ThirdPartyBalanceLib::SUPPLIER => s("Le solde est créditeur quand il est positif, débiteur quand il est négatif."),
		};

	}

	/** Le pied d'un document, comme au grand livre (`BookUi::getPdfTBody()`), sur des montants déjà écrits. */
	private static function getTotal(int $columns, array $cells): string {

		$h = '<tr class="overview_line tr-bold pdf-tr-title text-upper">';
			$h .= '<td colspan="'.$columns.'">'.s("Totaux").'</td>';
			foreach($cells as $cell) {
				$h .= '<td class="text-end">'.$cell.'</td>';
			}
		$h .= '</tr>';

		return $h;

	}

}
?>

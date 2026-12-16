<?php
namespace journal;

/**
 * Le registre des achats à l'écran et en PDF, celui de l'activité commerciale ou celui d'une micro-entreprise.
 *
 * Une seule section, « Commerciale, ventes », ou « Achats » pour une micro-entreprise, sous le même habit que
 * le livre-journal des recettes : mêmes tuiles, même table et mêmes largeurs de colonnes (`incomeBook.css`),
 * même carte du cahier. Le PDF tient sur une feuille, sans récapitulatif puisqu'il n'y a qu'une section.
 */
class PurchaseBookUi {

	public function __construct() {
		\Asset::css('company', 'company.css');
		\Asset::css('journal', 'incomeBook.css');
	}

	public static function url(\structure\Structure $eStructure, int $year): string {
		return \structure\StructureUi::urlJournal($eStructure).'/registre-des-achats?year='.$year;
	}

	public function getHeader(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $year, array $years, bool $hasPurchase, bool $isAncillary): string {

		return IncomeBookUi::getEditionHeader(
			$eStructure,
			s("Le registre des achats {value}", $year).($isAncillary ? \account\AncillaryUi::getBetaStamp() : ''),
			$eFinancialYear,
			\financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, $year),
			$hasPurchase,
			$year,
			array_map(fn(int $yearAvailable) => [$yearAvailable, self::url($eStructure, $yearAvailable)], $years)
		);

	}

	public function getCashPending(int $year, array $cashPending): string {

		if($cashPending['count'] === 0) {
			return '';
		}

		$h = '<p>'.p(
			"Il totalise {amount} HT sur {year}. Le registre ne compte que les achats enregistrés en comptabilité.",
			"Ils totalisent {amount} HT sur {year}. Le registre ne compte que les achats enregistrés en comptabilité.",
			$cashPending['count'],
			['amount' => \util\TextUi::money($cashPending['amount']), 'year' => $year]
		).'</p>';
		$h .= '<a href="'.\structure\StructureUi::urlCash().'" class="btn btn-outline-primary">'.s("Ouvrir le cahier de caisse").'</a>';

		return \main\DesignUi::getAccentCard('todo', NULL, p("{value} achat du cahier de caisse n'est pas en comptabilité", "{value} achats du cahier de caisse ne sont pas en comptabilité", $cashPending['count']), $h);

	}

	public function getBook(int $year, array $book): string {

		if($book['cOperation']->empty()) {
			return \main\DesignUi::getBlockEmpty(s("Aucun achat en {value}", $year));
		}

		$category = self::getSectionName($book);

		$h = \main\DesignUi::getFigures([
			\main\DesignUi::getFigure(\util\TextUi::money($book['total']), $category, labelTop: TRUE, sublabel: s("Total HT")),
			\main\DesignUi::getFigure(\util\TextUi::money($book['totalIncludingVat']), $category, labelTop: TRUE, sublabel: s("Total TTC")),
		]);

		$h .= '<h3 class="mt-2">'.$category.' '.\main\DesignUi::getCounter($book['cOperation']->count()).'</h3>';

		// L'écran est le lieu où l'on corrige : le PDF, qu'on présente, s'en tient à la colonne
		if($book['missing'] > 0) {
			$h .= \main\DesignUi::getCallout('info', p(
				"{value} achat n'a pas de règlement renseigné. Le registre doit distinguer les achats réglés en espèces des autres.",
				"{value} achats n'ont pas de règlement renseigné. Le registre doit distinguer les achats réglés en espèces des autres.",
				$book['missing']
			));
		}

		$h .= '<div class="stick-sm">';
			$h .= '<table class="tr-hover income-book-table income-book-table-narrow">';

				$h .= '<colgroup>';
					$h .= '<col class="income-book-date"/>';
					$h .= '<col class="income-book-document hide-sm-down"/>';
					$h .= '<col/>';
					$h .= '<col class="income-book-third-party hide-sm-down"/>';
					$h .= '<col class="income-book-payment hide-sm-down"/>';
					$h .= '<col class="income-book-amount"/>';
				$h .= '</colgroup>';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr>';
						$h .= '<th class="td-min-content">'.s("Date").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Pièce").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Fournisseur").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Règlement").'</th>';
						$h .= '<th class="td-min-content text-end">'.s("Montant HT").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($book['cOperation'] as $eOperation) {

						$h .= '<tr class="tr-border-bottom">';
							$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
							$h .= '<td class="hide-sm-down">'.IncomeBookUi::getDocument($eOperation).'</td>';
							$h .= '<td>'.encode($eOperation['description']).'</td>';
							// Aucun texte n'exige le fournisseur (seul le client du micro-BNC est exigé, CGI, art. 102 ter, 4) : sans tiers, la cellule prend le tiret
							$h .= '<td class="hide-sm-down">'.IncomeBookUi::getThirdParty($eOperation, FALSE).'</td>';
							$h .= '<td class="hide-sm-down">'.IncomeBookUi::getPaymentMethod($eOperation).'</td>';
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($eOperation['purchase']).'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="text-end">'.s("Total").'</td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($book['total']).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		$content = '';

		foreach(self::getReminders($book) as $reminder) {
			$content .= '<p>'.$reminder.'</p>';
		}

		$h .= \main\DesignUi::getCallout('info', $content);

		return $h;

	}

	public function getPdf(\structure\Structure $eStructure, int $year, array $book): string {

		\Asset::css('financialYear', 'pdf.css');

		$title = new \financialYear\PdfUi()->getTitle(\financialYear\Document::getYearlyType(\financialYear\DocumentLib::PURCHASE_BOOK, $year), $book['isProvisional'], $book['isMicroEntreprise']);
		$period = s("Année civile {year}, du {start} au {end}", [
			'year' => $year,
			'start' => \util\DateUi::numeric($book['startDate']),
			'end' => \util\DateUi::numeric($book['endDate']),
		]);

		$h = \main\PdfUi::getHeader();

		// Un exercice ouvert propose le PDF de chacune de ses années, y compris une année encore sans achat
		if($book['cOperation']->empty()) {

			$h .= \main\PdfUi::getStructure($eStructure, $title, $period);
			$h .= '<div class="pdf-note">'.s("Aucun achat en {value}", $year).'</div>';

		} else {

			$h .= \main\PdfUi::getStructure($eStructure, $title, self::getSectionName($book).' · '.$period);

			$h .= \main\PdfUi::getFigures([
				[\util\TextUi::money($book['total']), s("Total HT")],
				[\util\TextUi::money($book['totalIncludingVat']), s("Total TTC")],
				[$book['cOperation']->count(), s("Achats")],
			]);

			$h .= '<table class="pdf-table-bordered">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Date").'</th>';
						$h .= '<th>'.s("Pièce").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th>'.s("Fournisseur").'</th>';
						$h .= '<th>'.s("Règlement").'</th>';
						$h .= '<th class="text-end">'.s("Montant HT").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($book['cOperation'] as $eOperation) {
						$h .= '<tr>';
							$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
							$h .= '<td>'.IncomeBookUi::getDocument($eOperation).'</td>';
							$h .= '<td>'.encode($eOperation['description']).'</td>';
							$h .= '<td>'.IncomeBookUi::getThirdParty($eOperation, FALSE).'</td>';
							$h .= '<td>'.IncomeBookUi::getPaymentMethod($eOperation).'</td>';
							$h .= '<td class="text-end">'.\util\TextUi::money($eOperation['purchase']).'</td>';
						$h .= '</tr>';
					}

					$h .= '<tr class="tr-bold pdf-tr-title">';
						$h .= '<td colspan="5">'.s("Total").'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($book['total']).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

			foreach(self::getReminders($book) as $reminder) {
				$h .= '<div class="pdf-note">'.$reminder.'</div>';
			}

		}

		$h .= IncomeBookUi::getPdfFooter($eStructure);

		return $h;

	}

	/** Une micro-entreprise ne range pas ses comptes : son registre n'a pas de catégorie. */
	private static function getSectionName(array $book): string {

		if($book['isMicroEntreprise']) {
			return s("Achats");
		}

		return IncomeBookUi::getCategoryName(\account\Account::COMMERCIAL_SALES);

	}

	/**
	 * Ce que l'écran ne peut pas montrer : la plage de comptes lue, et l'achat partagé qui n'y est pas. Une
	 * micro-entreprise n'a pas d'activité agricole avec qui partager un achat.
	 */
	private static function getReminders(array $book): array {

		if($book['isMicroEntreprise']) {
			return [
				s("Ce registre compte les achats, fournitures et services extérieurs (comptes 60, 61 et 62), sans la variation des stocks (603)."),
			];
		}

		return [
			s("Ce registre compte les achats, fournitures et services extérieurs (comptes 60, 61 et 62) de l'activité annexe en catégorie Commerciale, ventes."),
			s("Un achat partagé avec l'activité agricole, comme le carburant ou des emballages, reste sur un compte agricole et n'apparaît pas ici."),
		];

	}

}
?>

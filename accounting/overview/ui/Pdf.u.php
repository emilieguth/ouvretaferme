<?php
namespace overview;

class PdfUi {

	/**
	 * Les trois chiffres qui ouvrent le bilan.
	 *
	 * Le total et les capitaux propres se lisent dans les totaux déjà calculés ; la
	 * trésorerie se somme sur les comptes de classe 5, seul endroit où elle existe.
	 * Le même repli d'addition que `BalanceSheetUi::getPdfTBodyAssets()`, qui compose
	 * déjà ses totaux de la même façon.
	 */
	private static function getBalanceSheetFigures(array $balanceSheetData, array $totals): array {

		$total = $totals['fixedAssets']['currentNet'] + $totals['currentAssets']['currentNet'];

		$treasury = 0;

		// Seulement les lignes de classe, jamais leurs comptes : la version détaillée
		// porte les deux, et les additionner comptait la trésorerie deux fois (34 203 €
		// au lieu de 17 101 € sur l'exercice 2025 des Jardins de Tallende). Même repli
		// que le total de l'actif, qui ne cumule lui aussi que les classes à trois chiffres.
		foreach($balanceSheetData['currentAssets'] as $class => $line) {
			if(mb_strlen((string)$class) === 3 and str_starts_with((string)$class, '5')) {
				$treasury += $line['currentNet'];
			}
		}

		return [
			[\util\TextUi::money($total, precision: 0), s("Total du bilan")],
			[\util\TextUi::money($totals['equity']['currentNet'], precision: 0), s("Capitaux propres")],
			[\util\TextUi::money($treasury, precision: 0), s("Trésorerie")],
		];

	}

	/**
	 * Les trois soldes qui résument un exercice : ce qu'on a produit, ce qu'il en
	 * reste avant amortissements, ce qu'il en reste tout court.
	 */
	private static function getSigFigures(array $values): array {

		return [
			[\util\TextUi::money((float)($values[\overview\SigLib::PRODUCTION_EXERCICE] ?? 0), precision: 0), s("Production de l'exercice")],
			[\util\TextUi::money((float)($values[\overview\SigLib::EBE] ?? 0), precision: 0), s("Excédent brut d'exploitation")],
			[\util\TextUi::money((float)($values[\overview\SigLib::RESULTAT_NET] ?? 0), precision: 0), s("Résultat net")],
		];

	}

	/**
	 * Le pied des documents comptables.
	 *
	 * Sans pagination : elle est déjà posée sur chaque page par le `footerTemplate`
	 * de Puppeteer (`financialYear\PdfUi::getFooter()`, passé par `overview\PdfLib`).
	 * L'écrire ici donnerait deux numéros de page sur la dernière.
	 */
	public static function getFooter(\structure\Structure $eStructure, string $mention = ''): string {

		return \main\PdfUi::getFooter(
			$eStructure,
			note: s("Document établi le {date}, non attesté par un expert-comptable.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)]).($mention !== '' ? ' '.$mention : '')
		);

	}

	public function getBalanceSheet(
		\structure\Structure $eStructure,
		string $type,
		array $balanceSheetData,
		array $balanceSheetGroups,
		array $totals,
		\Collection $cAccount,
		\financialYear\FinancialYear $eFinancialYearPrevious,
		?string $model,
		?array $sheet,
		bool $isDetailed,
	): string {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$libPdf = new \financialYear\PdfUi();
		$title = $libPdf->getTitle($type, $eFinancialYear->isClosed() === FALSE);

		// L'en-tête ne vit plus dans le `<thead>` de chaque tableau. Il y était pour
		// se répéter en haut de chaque page, mais nommer le document quatre fois
		// n'aide personne : ce qui doit se répéter, c'est l'intitulé des colonnes,
		// et le `<thead>` s'en charge toujours.
		$h = \main\PdfUi::getHeader();

		$h .= \main\PdfUi::getStructure($eStructure, $title, $libPdf->getPeriod($eStructure, $eFinancialYear));

		if($model !== NULL) {

			$uiBalanceSheetModel = new BalanceSheetModelUi();

			$h .= \main\PdfUi::getFigures($uiBalanceSheetModel->getPdfFigures($sheet));
			$h .= $uiBalanceSheetModel->getPdf($eFinancialYear, $eFinancialYearPrevious, $model, $sheet, $cAccount, $isDetailed);
			$h .= '<div class="pdf-equality">'.s("Actif = passif · {total}", ['total' => \util\TextUi::money($sheet['figures']['total'], precision: 0)]).'</div>';
			$h .= self::getFooter($eStructure, BalanceSheetModelUi::getModelMention($model));

			return $h;

		}

		$h .= \main\PdfUi::getFigures(self::getBalanceSheetFigures($balanceSheetData, $totals));

		$uiBalanceSheet = new BalanceSheetUi();

		// Le bilan de clôture met ses deux côtés en regard : c'est le document qu'on
		// lit pour vérifier l'équilibre, et il ne se vérifie que d'un seul regard.
		// L'ouverture et les versions détaillées les empilent : leur objet est le
		// détail par compte, dont les libellés ne tiennent pas dans une demi-largeur.
		$isFacing = in_array($type, [
			\financialYear\DocumentLib::CLOSING,
			\financialYear\DocumentLib::CLOSING_PROVISIONAL,
		], TRUE);

		if($isFacing) {

			$h .= $uiBalanceSheet->getPdfFacingTable($balanceSheetData, $balanceSheetGroups, $totals, $cAccount, $eFinancialYear, $eFinancialYearPrevious);

		} else {

			$h .= $uiBalanceSheet->getPdfFacing('assets', $balanceSheetData, $balanceSheetGroups, $totals, $cAccount, $eFinancialYearPrevious, FALSE);
			$h .= $uiBalanceSheet->getPdfFacing('liabilities', $balanceSheetData, $balanceSheetGroups, $totals, $cAccount, $eFinancialYearPrevious, FALSE);

		}

		$total = $totals['fixedAssets']['currentNet'] + $totals['currentAssets']['currentNet'];

		$h .= '<div class="pdf-equality">'.s("Actif = passif · {total}", ['total' => \util\TextUi::money($total, precision: 0)]).'</div>';

		$h .= self::getFooter($eStructure);

		return $h;

	}

	public function getIncomeStatement(\structure\Structure $eStructure, string $type, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, array $resultData, \Collection $cAccount): string {

		$eFinancialYear = $eStructure['eFinancialYear'];

		$libPdf = new \financialYear\PdfUi();

		$chrome = \main\PdfUi::getHeader();
		$chrome .= \main\PdfUi::getStructure(
			$eStructure,
			$libPdf->getTitle($type, $eFinancialYear->isClosed() === FALSE),
			$libPdf->getPeriod($eStructure, $eFinancialYear)
		);

		// Aucune écriture sur l'exercice : getResultOperationsByFinancialYear() rend un tableau vide
		if($resultData === []) {

			$h = $chrome;

			$h .= '<p>'.s("Aucune écriture n'a été enregistrée sur cet exercice.").'</p>';

			$h .= self::getFooter($eStructure);

			return $h;

		}

		$hasComparison = $eFinancialYearComparison->notEmpty();
		$uiIncomeStatement = new IncomeStatementUi();

		$totals = $uiIncomeStatement->generateTotals($resultData);
		$result = $uiIncomeStatement->generateResult($totals, $hasComparison);

		$h = $chrome;

		$h .= $uiIncomeStatement->getPdfFacing(
			$cAccount,
			$resultData,
			$totals,
			$eFinancialYear,
			$eFinancialYearComparison,
			$result['result']['expenses'],
			$result['result']['incomes'],
			$result['total']['expenses'],
			$result['total']['incomes']
		);

		$h .= '<div class="pdf-equality">'.s("Charges = produits · {total}", ['total' => \util\TextUi::money($result['total']['expenses']['current'], precision: 0)]).'</div>';

		$h .= self::getFooter($eStructure);

		return $h;

	}
	public function getSig(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, array $values): string {

		$libPdf = new \financialYear\PdfUi();

		$chrome = \main\PdfUi::getHeader();
		$chrome .= \main\PdfUi::getStructure(
			$eStructure,
			$libPdf->getTitle(\financialYear\DocumentLib::SIG, $eFinancialYear->isClosed() === FALSE),
			$libPdf->getPeriod($eStructure, $eFinancialYear)
		);

		// Aucune écriture sur l'exercice : SigLib::compute() rend un tableau vide
		if(empty($values[$eFinancialYear['id']])) {

			$h = $chrome;

			$h .= '<p>'.s("Aucune écriture n'a été enregistrée sur cet exercice.").'</p>';

			$h .= self::getFooter($eStructure);

			return $h;

		}

		// Une seule instance : c'est getTBody() qui signale la présence de « n.s. » et getLegend()
		// qui la lit ensuite
		$uiSig = new \overview\SigUi();

		$h = $chrome;

		$h .= \main\PdfUi::getFigures(self::getSigFigures($values[$eFinancialYear['id']] ?? []));

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= $uiSig->getTHead($eFinancialYear, $eFinancialYearComparison, 'pdf');
			$h .= '</thead>';

		$h .= '<tbody>';
			$h .= $uiSig->getTBody($eFinancialYear, $eFinancialYearComparison, $values, 'pdf');
		$h .= '</tbody>';

			$h .= $uiSig->getLegend('pdf', $eFinancialYearComparison->notEmpty() ? 4 : 2);

		$h .= '</table>';

		$h .= self::getFooter($eStructure);

		return $h;

	}
}
?>

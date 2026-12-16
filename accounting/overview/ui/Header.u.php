<?php
namespace overview;

Class HeaderUi {

	public static function getOverviewName(\financialYear\FinancialYear $eFinancialYear): string {
		return $eFinancialYear->isCashReceipts() ?
			s("Synthèse de {value}", $eFinancialYear->getLabel()) :
			s("Synthèse de l'exercice {value}", $eFinancialYear->getLabel());
	}

	public function getTitle(\structure\Structure $eStructure, string $selectedView, \financialYear\Document $eDocument = new \financialYear\Document(), ?bool $hasData = NULL, \financialYear\FinancialYear $eFinancialYearComparison = new \financialYear\FinancialYear(), bool $hasTabs = FALSE, string $search = ''): string {

		\Asset::js('financialYear', 'financialYearDocument.js');

		$documentType = match($selectedView) {
			\overview\AnalyzeLib::TAB_INCOME_STATEMENT => GET('type') === 'detailed' ? \financialYear\DocumentLib::INCOME_STATEMENT_DETAILED : \financialYear\DocumentLib::INCOME_STATEMENT,
			\overview\AnalyzeLib::TAB_BALANCE_SHEET => \financialYear\DocumentLib::resolveBilanType($eStructure['eFinancialYear'], GET('balanceType', '?string'), GET('type') === 'detailed'),
			\overview\AnalyzeLib::TAB_SIG => \financialYear\DocumentLib::SIG,
			\overview\AnalyzeLib::TAB_ANCILLARY_RESULT => \financialYear\DocumentLib::ANCILLARY_RESULT,
			\overview\AnalyzeLib::TAB_MANAGEMENT_FILE => \financialYear\DocumentLib::MANAGEMENT_FILE,
			default => NULL,
		};

		$state = '';

		if($selectedView === \overview\AnalyzeLib::TAB_BALANCE_SHEET) {

			$document = new \financialYear\DocumentUi()->getAllDocuments()[$documentType];

			$title = s("Bilan");

			if(($document['temporary'] ?? FALSE) and $hasTabs === FALSE) {
				$state = '<span class="badge badge-primary">'.s("Provisoire").'</span>';
			}

		} else {
			$title = $this->getCategories($eStructure['eFinancialYear'])[$selectedView]['label'];
		}

		if($selectedView === \overview\AnalyzeLib::TAB_ANCILLARY_RESULT) {
			$title .= \account\AncillaryUi::getBetaStamp();
		}

		if($selectedView === \overview\AnalyzeLib::TAB_MANAGEMENT_FILE) {
			$title .= ManagementFileUi::getBetaStamp();
		}

		$tools = '';

		if($hasData) {

			$tools .= match($selectedView) {
				// La comparaison d'exercice était le seul champ de la recherche du SIG :
				// elle est posée directement, la loupe n'avait plus rien à déplier
				\overview\AnalyzeLib::TAB_SIG => new CommonUi()->getComparison(
					$eStructure['cFinancialYear'],
					$eStructure['eFinancialYear'],
					$eFinancialYearComparison,
					// 0 et non l'absence du paramètre : sans valeur explicite, la comparaison
					// par défaut se réappliquerait et la croix serait sans effet
					fn(\financialYear\FinancialYear $e) => \util\HttpUi::setArgument(LIME_REQUEST, 'financialYearComparison', $e['id'] ?? 0)
				),
				\overview\AnalyzeLib::TAB_INCOME_STATEMENT, \overview\AnalyzeLib::TAB_BALANCE_SHEET, \overview\AnalyzeLib::TAB_ANCILLARY_RESULT, \overview\AnalyzeLib::TAB_MANAGEMENT_FILE => '',
			};

		}

		// L'ouverture provisoire est calculée / consultée à la volée (clôture de N-1)
		if($documentType !== NULL and $documentType !== \financialYear\DocumentLib::OPENING_PROVISIONAL) {

			$eStructure['eFinancialYear']['hasOperation'] = $hasData;
			$tools .= new \financialYear\DocumentUi()->getPdfLink($eStructure, $eDocument, $documentType);

		}

		return \main\DesignUi::getPageHeader(
			$title,
			context: \structure\StructureUi::getSelectedFinancialYear($eStructure),
			state: $state,
			back: \structure\StructureUi::urlOverview($eStructure),
			tools: $tools,
			search: $search
		);

	}

	public function getBalanceSheetTabs(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$documents = \financialYear\DocumentLib::getAvailableBilans($eFinancialYear);

		if(count($documents) < 2) {
			return '';
		}

		$allDocuments = new \financialYear\DocumentUi()->getAllDocuments();
		$currentDocument = \financialYear\DocumentLib::resolveBilanType($eFinancialYear, GET('balanceType', '?string'), GET('type') === 'detailed');

		$h = '';

		foreach($documents as $document) {

			$h .= '<a href="'.new \financialYear\DocumentUi()->getDocumentUrl($eStructure, $document).'" class="tab-item '.($document === $currentDocument ? 'selected' : '').'">';
				$h .= encode($allDocuments[$document]['label']);
				if($allDocuments[$document]['temporary'] ?? FALSE) {
					$h .= ' <span class="badge badge-primary">'.s("Provisoire").'</span>';
				}
			$h .= '</a>';

		}

		return \main\DesignUi::getPageTabs($h, fold: TRUE);

	}

	public static function getCategories(\financialYear\FinancialYear $eFinancialYear): array {

		$ancillaryResult = $eFinancialYear['acceptAncillaryResult'] ? [
			\overview\AnalyzeLib::TAB_ANCILLARY_RESULT => ['fqn' => 'activite-annexe', 'label' => s("Activité annexe")],
		] : [];

		$managementFile = $eFinancialYear['acceptManagementFile'] ? [
			\overview\AnalyzeLib::TAB_MANAGEMENT_FILE => ['fqn' => 'dossier-de-gestion', 'label' => s("Dossier de gestion")],
		] : [];

		if($eFinancialYear->isCashReceipts()) {
			return [
				\overview\AnalyzeLib::TAB_FINANCIAL_YEAR => ['fqn' => '', 'label' => s("Année {value}", $eFinancialYear->getLabel())],
			] + $ancillaryResult + $managementFile;
		}

		return [
			\overview\AnalyzeLib::TAB_FINANCIAL_YEAR => ['fqn' => '', 'label' => s("Exercice {value}", $eFinancialYear->getLabel())],
			'0' => NULL,
			\overview\AnalyzeLib::TAB_SIG => ['fqn' => 'sig', 'label' => s("Soldes intermédiaires de gestion")],
			'1' => NULL,
			\overview\AnalyzeLib::TAB_INCOME_STATEMENT => ['fqn' => 'compte-de-resultat', 'label' => s("Compte de résultat")],
		] + $ancillaryResult + [
			\overview\AnalyzeLib::TAB_BALANCE_SHEET => ['fqn' => 'bilan', 'label' => s("Bilan")],
		] + $managementFile;
	}

}

<?php
namespace overview;

/**
 * Le dossier de gestion d'un exercice clos, une page par onglet, chaque tableau comparant l'exercice aux
 * exercices clos qui le précèdent, le plus récent en premier. Les chiffres viennent de
 * `ManagementFileLib::compute()`, et ceux des amortissements à venir de `getProjection()`.
 */
class ManagementFileUi {

	// Les annuités et l'exploitant ont leur propre teinte dans le partage de l'EBE, une couleur du domaine sans jeton de part
	const SHARE_ANNUITIES = ['color' => 'var(--accounting-dark)'];
	const SHARE_OWNER = ['color' => 'var(--accounting-neutral)'];

	public function __construct() {
		\Asset::css('overview', 'sig.css');
		\Asset::css('overview', 'managementFile.css');
		\Asset::css('financialYear', 'financialYear.css');
		\Asset::js('main', 'stickyColumn.js');
	}

	/**
	 * Le cachet du dossier, encore en bêta : sur le titre de son écran, sur le titre de son groupe et sur le lien qui
	 * y mène depuis les documents de l'exercice, jamais dans le PDF (R137). `$margin` est faux dans un titre en flex,
	 * dont l'écart sépare déjà le cachet.
	 */
	public static function getBetaStamp(bool $margin = TRUE): string {
		return '<span class="util-stamp'.($margin ? ' ml-1' : '').'">'.s("Bêta").'</span>';
	}

	/**
	 * `$managementFile` est l'entrée de la page affichée dans ce que rend `ManagementFileLib::computePages()`.
	 * `$loanCreate` dit si la personne connectée peut saisir un emprunt, ce qui ouvre le bouton de la phrase de R99.
	 */
	public function display(\structure\Structure $eStructure, array $managementFile, array $pages, string $page, bool $loansLink, bool $loanCreate = FALSE): string {

		$h = $this->getTabs($eStructure, $pages, $page);
		$h .= $this->getPage($eStructure, $eStructure['eFinancialYear'], $page, $managementFile, FALSE, $loansLink, $loanCreate);

		return $h;

	}

	/**
	 * Le dossier entier, une feuille par page : la couverture, chaque page sous son titre long, puis en comptabilité
	 * les états en annexe, tels que le site les produit, indexés par leur titre, que le sommaire liste (R95). `$annexes`
	 * est vide au livre des recettes, dont le dossier allégé n'en a pas (R50).
	 *
	 * Le pied tient au bas de chaque page, même sous une feuille courte (`\main\PdfUi::getPinned()`) : les feuilles
	 * n'en écrivent pas, et celui des annexes ne s'imprime pas.
	 */
	public function getPdf(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $pages, array $managementFile, array $annexes): string {

		$uiPdf = new \financialYear\PdfUi();

		$sections = [
			[s("Sommaire"), array_map(fn(string $page) => self::p('pageTitle')->values[$page], $pages)],
		];

		if($annexes !== []) {
			$sections[] = [s("Annexes"), array_keys($annexes)];
		}

		$h = '<div class="management-file-pdf-sheet">';
			$h .= \main\PdfUi::getHeader();
			$h .= \main\PdfUi::getStructure($eStructure, $uiPdf->getTitle(\financialYear\DocumentLib::MANAGEMENT_FILE, FALSE), $uiPdf->getPeriod($eStructure, $eFinancialYear));
			$h .= $this->getPresentation($managementFile[$pages[0]]['presentation'], TRUE);
			$h .= \main\PdfUi::getFigures($this->getPdfFigures($eFinancialYear, $managementFile));
			$h .= \main\PdfUi::getToc($sections);
		$h .= '</div>';

		foreach($pages as $page) {

			$h .= '<div class="management-file-pdf-sheet">';
				$h .= \main\PdfUi::getTitle(self::p('pageTitle')->values[$page]);
				// Un lien ne se suit pas sur papier : le PDF ne mène pas aux emprunts
				$h .= $this->getPage($eStructure, $eFinancialYear, $page, $managementFile[$page], TRUE, FALSE, FALSE);
			$h .= '</div>';

		}

		foreach($annexes as $annex) {
			$h .= '<div class="management-file-pdf-sheet">'.$annex.'</div>';
		}

		return \main\PdfUi::getPinned($h, PdfUi::getFooter($eStructure));

	}

	/**
	 * Les états joints au PDF du dossier complet, sous leur titre et dans l'ordre du sommaire : les trois états de
	 * l'exercice, puis chaque tableau d'immobilisations qui a une ligne (R95, R96, `ManagementFileLib::getAssetAnnexes()`).
	 *
	 * @return array<string, string> le document de `DocumentLib`, indexé par son titre
	 */
	public function getAnnexDocuments(array $assetAnnexes): array {

		$documents = [
			s("Bilan") => \financialYear\DocumentLib::CLOSING,
			s("Compte de résultat") => \financialYear\DocumentLib::INCOME_STATEMENT,
			s("Soldes intermédiaires de gestion") => \financialYear\DocumentLib::SIG,
		];

		if($assetAnnexes['hasAmortizations']) {
			$documents[\financialYear\PdfUi::getTitle(\financialYear\DocumentLib::ASSET_AMORTIZATION, FALSE)] = \financialYear\DocumentLib::ASSET_AMORTIZATION;
		}

		if($assetAnnexes['hasAcquisitions']) {
			$documents[\financialYear\PdfUi::getTitle(\financialYear\DocumentLib::ASSET_ACQUISITION, FALSE)] = \financialYear\DocumentLib::ASSET_ACQUISITION;
		}

		return $documents;

	}

	/**
	 * Les trois chiffres de la couverture, ceux de l'exercice du dossier sur la première page : « L'année » au
	 * dossier complet, « Les recettes » au dossier allégé.
	 */
	private function getPdfFigures(\financialYear\FinancialYear $eFinancialYear, array $managementFile): array {

		if($eFinancialYear->isCashReceipts()) {

			$values = $managementFile[ManagementFileLib::PAGE_RECEIPTS]['values'][$eFinancialYear['id']];

			return [
				[\util\TextUi::money($values['receipts'], precision: 0), s("Recettes")],
				[\util\TextUi::money($values['expenses'], precision: 0), s("Dépenses")],
				[\util\TextUi::money($values['balance'], precision: 0), s("Recettes moins dépenses")],
			];

		}

		$values = $managementFile[ManagementFileLib::PAGE_YEAR]['values'][$eFinancialYear['id']];

		return [
			[\util\TextUi::money($values['result'], precision: 0), s("Résultat net")],
			[\util\TextUi::money($values['caf'], precision: 0), s("Capacité d'autofinancement")],
			[\util\TextUi::money($values['closing']['treasury'], precision: 0), s("Trésorerie nette à la clôture")],
		];

	}

	protected function getPage(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $page, array $managementFile, bool $isPdf, bool $loansLink, bool $loanCreate): string {

		[
			'cFinancialYearHistory' => $cFinancialYearHistory,
			'values' => $values,
			'projection' => $projection,
			'historyStop' => $historyStop,
			'loanStatement' => $loanStatement,
		] = $managementFile;

		return match($page) {
			ManagementFileLib::PAGE_YEAR => $this->getPresentation($managementFile['presentation'], $isPdf).$this->getYear($cFinancialYearHistory, $values, $historyStop, $managementFile['hasAids'], $isPdf),
			ManagementFileLib::PAGE_MONEY => $eFinancialYear->isCashReceipts() ?
				$this->getCashReceiptsMoney($cFinancialYearHistory, $values, $historyStop, $isPdf) :
				$this->getMoney($cFinancialYearHistory, $values, $historyStop, $isPdf),
			ManagementFileLib::PAGE_INCOME => $this->getIncome($cFinancialYearHistory, $values, $historyStop, $isPdf),
			ManagementFileLib::PAGE_SIG => $this->getSig($cFinancialYearHistory, $values, $historyStop, $managementFile['vatChange'], $managementFile['exceptionalYears'], $isPdf),
			ManagementFileLib::PAGE_BALANCE => $this->getBalance($cFinancialYearHistory, $values, $historyStop, $isPdf),
			ManagementFileLib::PAGE_DEBT => $this->getDebt($eStructure, $eFinancialYear, $cFinancialYearHistory, $values, $historyStop, $isPdf, $loansLink, $loanCreate, $loanStatement),
			ManagementFileLib::PAGE_PROJECTION => $this->getProjection($eStructure, $eFinancialYear, $projection, $isPdf),
			ManagementFileLib::PAGE_RECEIPTS => $this->getPresentation($managementFile['presentation'], $isPdf).$this->getReceipts($cFinancialYearHistory, $values, $historyStop, $isPdf),
			ManagementFileLib::PAGE_THRESHOLD => $this->getThreshold($values, $eFinancialYear->isCashReceipts(), $isPdf),
		};

	}

	protected function getTabs(\structure\Structure $eStructure, array $pages, string $selectedPage): string {

		$url = \structure\StructureUi::urlOverview($eStructure, 'dossier-de-gestion');

		$h = '';

		foreach($pages as $page) {
			$h .= '<a href="'.\util\HttpUi::setArgument($url, 'page', $page).'" class="tab-item '.($page === $selectedPage ? 'selected' : '').'">'.self::p('page')->values[$page].'</a>';
		}

		return \main\DesignUi::getPageTabs($h, fold: TRUE);

	}

	/**
	 * La présentation de l'exercice du dossier (R61 à R64) : la grille de la synthèse de l'exercice, dans une carte à
	 * l'écran et sans carte au PDF, puis une phrase par valeur de l'historique qui diffère de celle du dossier.
	 */
	public function getPresentation(array $presentation, bool $isPdf): string {

		$uiFinancialYear = new \financialYear\FinancialYearUi();

		$h = '<div class="financial-year-details-more">';

			$h .= $uiFinancialYear->getMeta(\financialYear\FinancialYearUi::p('legalCategory')->label, \financialYear\FinancialYearUi::p('legalCategory')->values[$presentation['legalCategory']]);
			$h .= $uiFinancialYear->getMeta(\financialYear\FinancialYearUi::p('taxSystem')->label, \financialYear\FinancialYearUi::p('taxSystem')->values[$presentation['taxSystem']]);

			$vat = $this->getPresentationVat($presentation);

			if($vat !== NULL) {
				$h .= $uiFinancialYear->getMeta(\financialYear\FinancialYearUi::p('vatSystem')->label, $vat);
			}

			$h .= $uiFinancialYear->getMeta(s("Ouverture"), \util\DateUi::numeric($presentation['startDate'], \util\DateUi::DATE));
			$h .= $uiFinancialYear->getMeta(s("Clôture"), \util\DateUi::numeric($presentation['endDate'], \util\DateUi::DATE));
			$h .= $uiFinancialYear->getMeta(s("Durée"), p("{value} mois", "{value} mois", $presentation['months']));

		$h .= '</div>';

		$changes = array_map(fn(array $change) => match($change['field']) {
			'taxSystem' => s("Le régime fiscal était {taxSystem} jusqu'à l'exercice {financialYear} inclus.", ['taxSystem' => $this->getTaxSystemInSentence($change['value']), 'financialYear' => $change['label']]),
			// Le libellé de la grille est cité tel quel, sigles et majuscules compris
			'legalCategory' => s("La forme juridique était « {legalCategory} » jusqu'à l'exercice {financialYear} inclus.", ['legalCategory' => \financialYear\FinancialYearUi::p('legalCategory')->values[$change['value']], 'financialYear' => $change['label']]),
		}, $presentation['changes']);

		if($changes !== []) {
			$h .= '<p class="util-annotation mt-3 mb-0">'.implode(' ', $changes).'</p>';
		}

		if($isPdf) {
			return '<div class="management-file-presentation-pdf">'.$h.'</div>';
		}

		return '<div class="util-card management-file-presentation mt-1">'.$h.'</div>';

	}

	/**
	 * Le régime de TVA à la clôture, avec la fréquence des déclarations dessous, ou l'absence d'assujettissement.
	 * Un exercice assujetti en partie dit en plus depuis quand il l'est ou ne l'est plus (R61). NULL quand
	 * l'exercice assujetti n'a pas de régime, dont la case disparaît (R62).
	 */
	private function getPresentationVat(array $presentation): ?string {

		$hasVat = $presentation['hasVat'] ?? $presentation['vatChangeIn'];

		$secondary = match($presentation['vatChangeIn']) {
			TRUE => s("Assujettie depuis le {date}", ['date' => \util\DateUi::numeric($presentation['vatChangeDate'], \util\DateUi::DATE)]),
			FALSE => s("Non assujettie depuis le {date}", ['date' => \util\DateUi::numeric($presentation['vatChangeDate'], \util\DateUi::DATE)]),
			NULL => NULL,
		};

		if($hasVat === FALSE) {
			return s("Non assujettie à la TVA").(($secondary === NULL) ? '' : '<span class="financial-year-meta-secondary">'.$secondary.'</span>');
		}

		if($presentation['vatSystem'] === NULL) {
			return NULL;
		}

		$h = \financialYear\FinancialYearUi::p('vatSystem')->values[$presentation['vatSystem']];

		if($secondary !== NULL) {
			$h .= '<span class="financial-year-meta-secondary">'.$secondary.'</span>';
		}

		if($presentation['vatFrequency'] !== NULL) {
			$h .= '<span class="financial-year-meta-secondary">'.s("Déclaration {frequency}", ['frequency' => mb_strtolower(\financialYear\FinancialYearUi::p('vatFrequency')->values[$presentation['vatFrequency']])]).'</span>';
		}

		return $h;

	}

	// Le régime fiscal dans une phrase, sans majuscule et avec son article (R63)
	private function getTaxSystemInSentence(string $taxSystem): string {

		return match($taxSystem) {
			\financialYear\FinancialYear::MICRO_BA => s("le micro-BA"),
			\financialYear\FinancialYear::MICRO_ENTREPRISE => s("la micro-entreprise"),
			\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::REEL_SIMPLIFIE_GENERAL => s("le réel simplifié"),
			\financialYear\FinancialYear::BA_REEL_NORMAL, \financialYear\FinancialYear::REEL_NORMAL_GENERAL => s("le réel normal"),
		};

	}

	/**
	 * Les aides suivent l'EBE, avec l'EBE hors aides et leur part dans le produit brut (R77). Les trois lignes
	 * disparaissent ensemble quand l'historique n'a aucune aide (R78, CL-66) : l'EBE hors aides serait l'EBE.
	 *
	 * L'aide de la part des aides suit le plan de l'exercice du dossier : le 741 n'est le remboursement forfaitaire
	 * de TVA, hors des aides, qu'au plan agricole ; au plan général, c'est une subvention d'exploitation (R77).
	 */
	protected function getYear(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $hasAids, bool $isPdf): string {

		$rows = [
			[s("Chiffre d'affaires"), fn($v) => $v['revenue']],
			[s("Excédent brut d'exploitation"), fn($v) => $v['ebe']],
		];

		if($hasAids) {

			$aidsRatioHelp = $cFinancialYearHistory->first()->isAgriculturalPlan() ?
				s("Part des aides de l'exercice dans le produit brut. Le produit brut comprend le remboursement forfaitaire de TVA (compte 741), qui ne fait pas partie des aides.") :
				s("Part des aides de l'exercice dans le produit brut.");

			$rows[] = [s("Aides"), fn($v) => $v['aids']];
			$rows[] = [s("EBE hors aides"), fn($v) => $v['ebeWithoutAids']];
			$rows[] = [s("Aides en % du produit brut").'<div class="management-file-row-help"><div class="util-annotation">'.$aidsRatioHelp.'</div></div>', fn($v) => $v['aidsRatio'], FALSE, 'percent'];

		}

		$rows[] = [s("EBE avant rémunération de l'exploitant"), fn($v) => $v['ebeBeforeRemuneration']];
		$rows[] = [s("Résultat net"), fn($v) => $v['result']];
		$rows[] = [s("Capacité d'autofinancement"), fn($v) => $v['caf']];
		$rows[] = [s("Trésorerie nette à la clôture"), fn($v) => $v['closing']['treasury']];

		return $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, $rows);

	}

	protected function getMoney(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $isPdf): string {

		$eFinancialYear = $cFinancialYearHistory->first();

		$h = $this->getShare($eFinancialYear, $values[$eFinancialYear['id']]['share']);

		$rows = [
			[s("Ressources")],
			['+ '.s("Capacité d'autofinancement"), fn($v) => $v['caf']],
			['+ '.s("Cessions d'immobilisations"), fn($v) => $v['disposals']],
			['+ '.s("Emprunts nouveaux"), fn($v) => $v['financing']['loans']],
			['+ '.s("Subventions d'investissement"), fn($v) => $v['financing']['grants']],
			['+ '.s("Augmentation de capital"), fn($v) => $v['financing']['capitalIncreases']],
			['+ '.s("Apports des associés"), fn($v) => $v['financing']['ownerContributions']],
			['+ '.s("Remboursements d'immobilisations financières"), fn($v) => $v['financing']['financialAssetRepayments']],
			['= '.s("Total des ressources"), fn($v) => $v['resources'], TRUE],
			[s("Emplois")],
			['+ '.s("Investissements"), fn($v) => $v['financing']['investments']],
			['+ '.s("Remboursement des emprunts"), fn($v) => $v['financing']['loanRepayments']],
			['+ '.s("Réduction de capital"), fn($v) => $v['financing']['capitalReductions']],
			['+ '.s("Prélèvements des associés"), fn($v) => $v['financing']['ownerWithdrawals']],
			['+ '.s("Dividendes"), fn($v) => $v['financing']['dividends']],
			['= '.s("Total des emplois"), fn($v) => $v['uses'], TRUE],
			['= '.s("Variation du fonds de roulement"), fn($v) => $v['fundsVariation'], TRUE],
			['- '.s("Variation du besoin en fonds de roulement"), fn($v) => $v['workingCapitalVariation']],
			['= '.s("Variation de la trésorerie nette"), fn($v) => $v['treasuryVariation'], TRUE],
			[s("dont un écart qui vient de vos écritures"), fn($v) => $v['financingGap']],
		];

		$h .= $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, $rows);

		return $h;

	}

	protected function getShare(\financialYear\FinancialYear $eFinancialYear, array $share): string {

		$h = '<div class="util-card-title">'.s("En {value}", $eFinancialYear->getLabel()).'</div>';

		// Une perte de l'activité sort avant les annuités, dans la couleur de l'activité (planche du tour 5)
		$partLoss = ['color' => 'accounting', 'value' => $share['loss'], 'width' => $share['lossWidth'], 'label' => s("Perte de l'activité {value}", \util\TextUi::money($share['loss'], precision: 0))];
		$partAnnuities = ['color' => self::SHARE_ANNUITIES, 'value' => $share['annuities'], 'width' => $share['annuitiesWidth'], 'label' => s("Annuités d'emprunt {value}", \util\TextUi::money($share['annuities'], precision: 0))];
		$partOwner = ['color' => self::SHARE_OWNER, 'value' => $share['owner'], 'width' => $share['ownerWidth'], 'label' => s("Prélèvements nets de l'exploitant {value}", \util\TextUi::money($share['owner'], precision: 0))];

		if($share['contributions'] > 0.0) {

			if($share['loss'] > 0.0) {

				$h .= $this->getShareRow(
					s("Ce qui est entré"),
					s("ce que l'exploitant a apporté de plus qu'il n'a reçu"),
					$share['in'],
					[
						['color' => self::SHARE_OWNER, 'value' => $share['contributions'], 'width' => $share['contributionsWidth']],
					]
				);

				$h .= $this->getShareRow(
					s("Ce qui en est sorti"),
					s("la perte de l'activité, puis les annuités d'emprunt"),
					$share['out'],
					[$partLoss, $partAnnuities]
				);

			} else {

				$h .= $this->getShareRow(
					s("Ce qui est entré"),
					s("l'EBE avant rémunération de l'exploitant, puis ce qu'il a apporté de plus qu'il n'a reçu"),
					$share['in'],
					[
						['color' => 'accounting', 'value' => $share['available'], 'width' => $share['availableWidth'], 'label' => s("Activité {value}", \util\TextUi::money($share['available'], precision: 0))],
						['color' => self::SHARE_OWNER, 'value' => $share['contributions'], 'width' => $share['contributionsWidth'], 'label' => s("Apports de l'exploitant {value}", \util\TextUi::money($share['contributions'], precision: 0))],
					]
				);

				$h .= $this->getShareRow(
					s("Ce qui en est sorti"),
					s("les annuités d'emprunt"),
					$share['out'],
					[$partAnnuities]
				);

			}

		} else {

			if($share['loss'] > 0.0) {

				$h .= $this->getShareRow(
					s("Ce qui en est sorti"),
					s("la perte de l'activité, les annuités d'emprunt, puis ce que l'exploitant a reçu de la structure, moins ce qu'il y a apporté"),
					$share['out'],
					[$partLoss, $partAnnuities, $partOwner]
				);

			} else {

				$h .= $this->getShareRow(
					s("Ce que l'activité a dégagé"),
					s("l'EBE avant rémunération de l'exploitant"),
					$share['in'],
					[
						['color' => 'accounting', 'value' => $share['available'], 'width' => $share['availableWidth']],
					]
				);

				$h .= $this->getShareRow(
					s("Ce qui en est sorti"),
					s("les annuités d'emprunt, puis ce que l'exploitant a reçu de la structure, moins ce qu'il y a apporté"),
					$share['out'],
					[$partAnnuities, $partOwner]
				);

			}

		}

		if($share['rest'] >= 0) {
			$h .= \main\DesignUi::getShareRest(s("Il reste {value} pour investir ou faire face aux aléas.", \util\TextUi::money($share['rest'], precision: 0)));
		} else {
			$h .= \main\DesignUi::getShareRest(s("Il a manqué {value}.", \util\TextUi::money(abs($share['rest']), precision: 0)));
		}

		return \main\DesignUi::getShare($h, class: 'util-card');

	}

	/**
	 * Une part qui s'affiche à zéro, à l'euro près, ne se dessine pas, et la légende ne paraît que s'il reste
	 * deux parts : une part seule se lit déjà dans la valeur de sa ligne, et « Annuités d'emprunt 0 € »
	 * n'apprend rien à qui n'a pas d'emprunt
	 */
	protected function getShareRow(string $title, string $detail, float $value, array $parts): string {

		$parts = array_values(array_filter($parts, fn(array $part) => round($part['value']) !== 0.0));

		return \main\DesignUi::getShareRow(
			$title,
			\util\TextUi::money($value, precision: 0),
			detail: $detail,
			// Une rangée sans part garde sa piste vide : elle dit un montant nul face au plus grand
			parts: ($parts === []) ? [[0, 'accounting']] : array_map(fn(array $part) => [$part['width'], $part['color']], $parts),
			legend: (count($parts) > 1) ? array_column($parts, 'label') : []
		);

	}

	protected function getIncome(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $isPdf): string {

		return $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, [
			[s("EBE avant rémunération de l'exploitant"), fn($v) => $v['ebeBeforeRemuneration'], TRUE],
			[s("Rémunération de l'exploitant"), fn($v) => $v['remuneration']],
			[s("Cotisations de l'exploitant"), fn($v) => $v['contributions']],
			[s("Prélèvements"), fn($v) => $v['financing']['ownerWithdrawals']],
			[s("Apports"), fn($v) => $v['financing']['ownerContributions']],
		]);

	}

	/**
	 * Les soldes de gestion de chaque exercice, tels que l'écran des SIG les calcule (R70, R71), puis leurs ratios de
	 * rentabilité sous un intertitre qui nomme leur base (R73). Au-dessus du tableau, le changement d'assujettissement
	 * de l'historique (R110), puis les exercices dont le résultat exceptionnel porte ce que le règlement ANC 2022-06
	 * compte en exploitation (R72).
	 */
	protected function getSig(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, ?array $vatChange, array $exceptionalYears, bool $isPdf): string {

		$h = '';

		if($vatChange !== NULL) {

			// Au premier jour d'un exercice, la phrase nomme le dernier exercice d'avant ; en cours d'exercice, le jour
			if($vatChange['label'] !== NULL) {

				$sentence = $vatChange['in'] ?
					s("Les montants des exercices jusqu'à {financialYear} inclus sont toutes taxes comprises, car la structure n'était pas assujettie à la TVA. Ceux des exercices suivants sont hors taxe.", ['financialYear' => $vatChange['label']]) :
					s("Les montants des exercices jusqu'à {financialYear} inclus sont hors taxe. Ceux des exercices suivants sont toutes taxes comprises, car la structure n'est plus assujettie à la TVA.", ['financialYear' => $vatChange['label']]);

			} else {

				$dates = [
					'dateBefore' => \util\DateUi::numeric($vatChange['dateBefore'], \util\DateUi::DATE),
					'date' => \util\DateUi::numeric($vatChange['date'], \util\DateUi::DATE),
				];

				$sentence = $vatChange['in'] ?
					s("Les montants sont toutes taxes comprises jusqu'au {dateBefore}, car la structure n'était pas assujettie à la TVA. Ils sont hors taxe à partir du {date}.", $dates) :
					s("Les montants sont hors taxe jusqu'au {dateBefore}. Ils sont toutes taxes comprises à partir du {date}, car la structure n'est plus assujettie à la TVA.", $dates);

			}

			$h .= '<p class="util-annotation mt-2">'.$sentence.'</p>';

		}

		if($exceptionalYears !== []) {

			$financialYears = (count($exceptionalYears) === 1) ?
				$exceptionalYears[0] :
				s("{list} et {last}", ['list' => implode(', ', array_slice($exceptionalYears, 0, -1)), 'last' => last($exceptionalYears)]);

			$h .= '<p class="util-annotation mt-2">'.p(
				"Pour l'exercice {financialYears}, des cessions d'immobilisations, des quotes-parts de subventions d'investissement ou des pénalités sont enregistrées aux comptes 675, 775, 777 ou 6712, que ce tableau compte dans le résultat exceptionnel. Le plan de comptes applicable aux exercices ouverts à compter du 1er janvier 2025 (règlement ANC 2022-06) range ces opérations aux comptes 657, 757, 747 et 658, que ce tableau compte dans le résultat d'exploitation. Le résultat d'exploitation et le résultat exceptionnel de cet exercice ne sont donc pas comparables à ceux des autres exercices.",
				"Pour les exercices {financialYears}, des cessions d'immobilisations, des quotes-parts de subventions d'investissement ou des pénalités sont enregistrées aux comptes 675, 775, 777 ou 6712, que ce tableau compte dans le résultat exceptionnel. Le plan de comptes applicable aux exercices ouverts à compter du 1er janvier 2025 (règlement ANC 2022-06) range ces opérations aux comptes 657, 757, 747 et 658, que ce tableau compte dans le résultat d'exploitation. Le résultat d'exploitation et le résultat exceptionnel de ces exercices ne sont donc pas comparables à ceux des autres exercices.",
				count($exceptionalYears),
				['financialYears' => $financialYears]
			).'</p>';

		}

		$read = fn(string $balance) => fn(array $value) => $value['sig'][$balance];
		$readRatio = fn(string $balance) => fn(array $value) => $value['sigRatios'][$balance];

		$h .= $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, [
			[s("Chiffre d'affaires"), $read(SigLib::CHIFFRE_AFFAIRES)],
			[s("Production de l'exercice"), $read(SigLib::PRODUCTION_EXERCICE)],
			[s("Marge brute de production (MB)"), $read(SigLib::MARGE_BRUTE_PRODUCTION)],
			[s("Valeur ajoutée"), $read(SigLib::VALEUR_AJOUTEE)],
			[s("Excédent brut d'exploitation"), $read(SigLib::EBE)],
			[s("Résultat d'exploitation"), $read(SigLib::RESULTAT_EXPLOITATION)],
			[s("Résultat exceptionnel"), $read(SigLib::RESULTAT_EXCEPTIONNEL)],
			[s("Résultat net"), $read(SigLib::RESULTAT_NET), TRUE],
			[s("En % de la production de l'exercice nette d'achats d'animaux")],
			[s("Valeur ajoutée"), $readRatio(SigLib::VALEUR_AJOUTEE), FALSE, 'percent'],
			[s("EBE"), $readRatio(SigLib::EBE), FALSE, 'percent'],
			[s("Résultat d'exploitation"), $readRatio(SigLib::RESULTAT_EXPLOITATION), FALSE, 'percent'],
			[s("Résultat net"), $readRatio(SigLib::RESULTAT_NET), FALSE, 'percent'],
		]);

		return $h;

	}

	protected function getBalance(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $isPdf): string {

		return $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, [
			[s("Fonds de roulement"), fn($v) => $v['closing']['funds']],
			['- '.s("Besoin en fonds de roulement"), fn($v) => $v['closing']['workingCapital']],
			['= '.s("Trésorerie nette"), fn($v) => $v['closing']['treasury'], TRUE],
			[s("Délais de paiement, en jours")],
			[s("Délai clients"), fn($v) => $this->getPaymentDaysCell($v['customerDays'], $v['isAccrual'], s("Aucune créance enregistrée")), FALSE, 'days'],
			[s("Délai fournisseurs"), fn($v) => $this->getPaymentDaysCell($v['supplierDays'], $v['isAccrual'], s("Aucune dette enregistrée")), FALSE, 'days'],
			[s("Rotation des stocks, en jours")],
			[s("Approvisionnements"), fn($v) => $this->getRotationCell($v['rotations']['supplies']), FALSE, 'days'],
			[s("Produits en stock"), fn($v) => $this->getRotationCell($v['rotations']['products']), FALSE, 'days'],
			[s("Marchandises"), fn($v) => $this->getRotationCell($v['rotations']['goods']), FALSE, 'days'],
		]).$this->getBalanceCards($cFinancialYearHistory, $values);

	}

	/**
	 * La case d'un délai de paiement (R82, R85) : un tiret sans flux, avant toute autre lecture, puis sans solde la
	 * phrase en trésorerie et 0 jour en engagement, où un solde nul dit que rien n'était dû.
	 */
	private function getPaymentDaysCell(array $paymentDays, bool $isAccrual, string $empty): float|string|null {

		if($paymentDays['days'] === NULL) {
			return NULL;
		}

		if($paymentDays['hasBalance'] === FALSE and $isAccrual === FALSE) {
			return '<span class="management-file-days-empty">'.$empty.'</span>';
		}

		return $paymentDays['days'];

	}

	// La case d'une rotation (R84, R85) : un tiret sans flux, avant toute autre lecture, puis la phrase sans stock
	private function getRotationCell(array $rotation): float|string|null {

		if($rotation['days'] === NULL) {
			return NULL;
		}

		if($rotation['hasStock'] === FALSE) {
			return '<span class="management-file-days-empty">'.s("Aucun stock enregistré").'</span>';
		}

		return $rotation['days'];

	}

	/**
	 * Le bilan fonctionnel de clôture en blocs, une carte par exercice (R87 à R89), le même à l'écran et au PDF.
	 * L'échelle est commune à l'historique : la plus haute colonne positive vaut 14rem, et un bloc garde au moins
	 * 2,4rem pour porter son nom et son montant. Un bloc nul n'est pas dessiné. Quand un exercice porte un bloc
	 * négatif, chaque carte a sous l'axe une zone de la hauteur du plus grand, et au moins de quoi porter son nom et
	 * son montant sur trois lignes, pour que les axes restent alignés d'une carte à l'autre. Un bilan sans aucun montant n'a pas de graphique, et sa place porte un tiret.
	 */
	protected function getBalanceCards(\Collection $cFinancialYearHistory, array $values): string {

		$sides = [
			[
				'stableUses' => [s("Emplois stables"), 'stable'],
				'currentAssets' => [s("Actif circulant"), 'current'],
				'cash' => [s("Trésorerie active"), 'cash'],
			],
			[
				'stableResources' => [s("Ressources stables"), 'stable'],
				'currentLiabilities' => [s("Passif circulant"), 'current'],
				'cashLiabilities' => [s("Comptes de trésorerie créditeurs"), 'cash'],
			],
		];

		$scale = 0.0;
		$under = 0.0;

		foreach($cFinancialYearHistory as $eFinancialYear) {

			$closing = $values[$eFinancialYear['id']]['closing'];

			if($closing['isEmpty']) {
				continue;
			}

			foreach($sides as $blocks) {

				$column = 0.0;

				foreach(array_keys($blocks) as $amount) {
					if(round($closing[$amount]) > 0.0) {
						$column += $closing[$amount];
					} else if(round($closing[$amount]) < 0.0) {
						$under = max($under, -$closing[$amount]);
					}
				}

				$scale = max($scale, $column);

			}

		}

		// Un historique sans bloc positif se mesure à son plus grand bloc négatif
		$reference = ($scale > 0.0) ? $scale : $under;
		$height = fn(float $amount) => round(max(2.4, 14 * $amount / $reference), 1).'rem';

		// Autant de cartes par rangée que la largeur en loge, quatre puis trois, réparties pour qu'aucune ne reste seule sur la dernière
		$columns = fn(int $perRow) => (int)ceil($cFinancialYearHistory->count() / ceil($cFinancialYearHistory->count() / $perRow));

		$h = '<div class="management-file-blocks" style="--management-file-blocks-columns: '.$columns(4).'; --management-file-blocks-columns-medium: '.$columns(3).'">';

		foreach($cFinancialYearHistory as $eFinancialYear) {

			$closing = $values[$eFinancialYear['id']]['closing'];

			$h .= '<div class="util-card management-file-blocks-card">';
				$h .= '<div class="management-file-blocks-title">'.s("Exercice {value}", $eFinancialYear->getLabel()).'</div>';

				if($closing['isEmpty']) {
					$h .= '<div class="management-file-blocks-empty">-</div>';
					$h .= '</div>';
					continue;
				}

				$h .= '<div class="management-file-blocks-pair">';
					$h .= '<div class="management-file-blocks-side">'.s("Emplois").'</div>';
					$h .= '<div class="management-file-blocks-side">'.s("Ressources").'</div>';

					foreach($sides as $blocks) {
						$h .= '<div class="management-file-blocks-column">';
							foreach($blocks as $amount => [$name, $tint]) {
								if(round($closing[$amount]) > 0.0) {
									$h .= '<div class="management-file-block management-file-block-'.$tint.'" style="--management-file-block-height: '.$height($closing[$amount]).'">';
										$h .= $name.' <b>'.\util\TextUi::money($closing[$amount], precision: 0).'</b>';
									$h .= '</div>';
								}
							}
						$h .= '</div>';
					}

					if($under > 0.0) {

						$h .= '<div class="management-file-blocks-axis"></div>';

						foreach($sides as $blocks) {
							$h .= '<div class="management-file-blocks-under" style="--management-file-block-height: '.$height($under).'">';
								foreach($blocks as $amount => [$name]) {
									if(round($closing[$amount]) < 0.0) {
										$h .= '<div class="management-file-block management-file-block-negative" style="--management-file-block-height: '.$height(-$closing[$amount]).'">';
											$h .= '<span>'.$name.' <b>'.\util\TextUi::money($closing[$amount], precision: 0).'</b></span>';
										$h .= '</div>';
									}
								}
							$h .= '</div>';
						}

					}

				$h .= '</div>';
			$h .= '</div>';

		}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Sous les ratios de l'étage 1, l'état des emprunts quand le module Emprunts est ouvert (`$loanStatement` non
	 * NULL, R98).
	 */
	protected function getDebt(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $isPdf, bool $loansLink, bool $loanCreate, ?array $loanStatement): string {

		$rows = [
			[s("Autonomie financière"), fn($v) => $v['autonomy'], FALSE, 'percent'],
		];

		// Les capitaux propres d'une entreprise individuelle suivent les prélèvements de l'exploitant, et son résultat
		// n'a pas supporté la rémunération de son travail : le ratio n'y dit rien (R91)
		if($cFinancialYearHistory->first()->isIndividual() === FALSE) {
			$rows[] = [s("Résultat net en % des capitaux propres"), fn($v) => $v['returnOnEquity'], FALSE, 'percent'];
		}

		$rows[] = [s("Taux d'endettement"), fn($v) => $v['debtRatio'], FALSE, 'percent'];
		$rows[] = [s("Annuités payées"), fn($v) => $v['annuities']];

		// Le ratio suit la ligne des annuités, que getTable() retire quand elle est nulle sur tout l'historique
		if(array_any($values, fn(array $value) => round($value['annuities']) !== 0.0)) {
			$rows[] = [s("Annuités payées sur l'EBE"), fn($v) => $v['annuitiesRatio'], FALSE, 'percent'];
		}

		$h = $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, $rows);

		if($loanStatement !== NULL) {
			$h .= $this->getLoanStatement($eStructure, $eFinancialYear, $loanStatement, $isPdf, $loanCreate);
		}

		if($loansLink) {
			$h .= '<div class="util-mores">';
				$h .= '<a href="'.\loan\LoanUi::urlList($eStructure).'" class="util-more">'.s("Voir vos emprunts").'</a>';
			$h .= '</div>';
		}

		return $h;

	}

	/**
	 * L'état des emprunts en cours à la clôture (R92), l'emprunt et son détail dans une colonne, ses deux montants
	 * dans les deux autres, puis le total. Sans emprunt en cours, la phrase de R99 quand les comptes d'emprunt ne sont
	 * pas soldés, avec le bouton de saisie à l'écran pour qui peut saisir un emprunt, et rien sinon (CL-67). Le PDF,
	 * que la structure peut remettre à sa banque, n'en garde que le constat, sans l'invitation à saisir.
	 */
	protected function getLoanStatement(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $loanStatement, bool $isPdf, bool $loanCreate): string {

		if($loanStatement['loans'] === [] and $loanStatement['accountsBalance'] === NULL) {
			return '';
		}

		$title = s("Emprunts en cours au {date}", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]);

		$h = $isPdf ? '<h3 class="mt-2">'.$title.'</h3>' : \main\DesignUi::getTitle('h3', $title, class: 'mt-2');

		if($loanStatement['loans'] === []) {

			$amount = ['amount' => $this->format($loanStatement['accountsBalance'], 'money')];

			$h .= '<div class="util-empty">'.($isPdf ?
				s("Vos comptes d'emprunt indiquent {amount} à la clôture.", $amount) :
				s("Vos comptes d'emprunt indiquent {amount} à la clôture. Saisissez vos emprunts pour voir le capital restant dû et les annuités à venir.", $amount)
			).'</div>';

			if($isPdf === FALSE and $loanCreate) {
				$h .= '<div class="mt-1"><a href="'.\structure\StructureUi::urlConnected('/loan/:create', $eStructure).'" class="btn btn-outline-primary">'.s("Saisir un emprunt").'</a></div>';
			}

			return $h;

		}

		$headerCells = '<th>'.s("Emprunt").'</th>';
		$headerCells .= '<th class="text-end">'.s("Capital emprunté").'</th>';
		$headerCells .= '<th class="text-end">'.s("Capital restant dû").'</th>';

		$bodyRows = '';

		foreach($loanStatement['loans'] as ['eLoan' => $eLoan, 'remaining' => $remaining, 'rate' => $rate, 'lastDueAt' => $lastDueAt]) {

			$details = [
				$eLoan['accountLabel'] === NULL ? '-' : encode($eLoan['accountLabel']),
				// La forme du taux de la fiche d'un emprunt (`LoanUi::getRate()`) : deux décimales, trois quand le taux en porte trois
				\util\TextUi::number($rate, (round($rate, 2) === $rate) ? 2 : 3).'&nbsp;%',
				s("jusqu'au {date}", ['date' => \util\DateUi::numeric($lastDueAt, \util\DateUi::DATE)]),
			];

			$bodyRows .= '<tr class="sig-content">';
				$bodyRows .= '<td class="sig-category-name'.($isPdf ? ' pdf-td-wrap' : '').'">'.encode($eLoan['name']).'<div class="util-annotation">'.implode(' · ', $details).'</div></td>';
				$bodyRows .= '<td class="text-end">'.$this->format($eLoan['capital'], 'money').'</td>';
				$bodyRows .= '<td class="text-end">'.$this->format($remaining, 'money').'</td>';
			$bodyRows .= '</tr>';

		}

		$bodyRows .= '<tr class="sig-title">';
			$bodyRows .= '<td class="sig-category-name" colspan="2">'.s("Total restant dû").'</td>';
			$bodyRows .= '<td class="text-end">'.$this->format($loanStatement['remaining'], 'money').'</td>';
		$bodyRows .= '</tr>';

		$h .= $this->getTableFrame($headerCells, $bodyRows, $isPdf);

		// À l'écran, la carte d'accent de l'écart sur la fiche d'un emprunt ; le PDF n'a pas de carte, la phrase y reste en annotation
		if($loanStatement['hasWithoutAccount']) {

			$withoutAccount = s("Les emprunts sans compte rattaché ne sont pas comparés à votre comptabilité.");

			$h .= $isPdf ?
				'<p class="util-annotation mt-2">'.$withoutAccount.'</p>' :
				\main\DesignUi::getAccentCard('todo', NULL, NULL, '<p>'.$withoutAccount.'</p>', margin: 'mt-2 mb-2');

		}

		return $h;

	}

	/**
	 * Les recettes du dossier allégé (R51), en montants natifs (R52) : un historique ne mêle jamais des exercices
	 * assujettis et d'autres qui ne le sont pas, donc une phrase suffit à le dire, et seul un exercice dont
	 * l'assujettissement change, toujours seul, le dit dans l'en-tête de sa colonne. La part des aides, nulle sur
	 * tout l'historique, ne s'affiche pas, comme une ligne de montants nulle. Quand l'historique s'arrête sur un
	 * changement d'assujettissement, la phrase de l'arrêt dit déjà le régime des montants, et elle seule paraît.
	 */
	protected function getReceipts(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $isPdf): string {

		$hasVat = $values[$cFinancialYearHistory->first()['id']]['hasVat'];

		$h = '';

		if(
			$hasVat !== NULL and
			in_array($historyStop, [ManagementFileLib::HISTORY_STOP_VAT_IN, ManagementFileLib::HISTORY_STOP_VAT_OUT], TRUE) === FALSE
		) {
			$h .= '<p class="util-annotation mt-2">'.($hasVat ?
				s("Montants hors taxe, la structure étant assujettie à la TVA.") :
				s("Montants toutes taxes comprises, la structure n'étant pas assujettie à la TVA.")
			).'</p>';
		}

		$rows = [
			[s("Recettes"), fn($v) => $v['receipts'], FALSE, 'money', TRUE],
			[s("Dépenses"), fn($v) => $v['expenses'], FALSE, 'money', TRUE],
			['= '.s("Recettes moins dépenses"), fn($v) => $v['balance'], TRUE],
		];

		if(array_any($values, fn(array $value) => round($value['aids']) !== 0.0)) {
			$rows[] = [s("Part des aides dans les recettes"), fn($v) => $v['aidsShare'], FALSE, 'percent'];
		}

		$h .= $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, $rows, fn(array $value) => $this->getVatChanges($value['vatChanges']));

		return $h;

	}

	/**
	 * « HT jusqu'au 31/05/2025, TTC ensuite » : chaque changement clôt le régime d'avant, le dernier ouvre celui qui
	 * court jusqu'à la clôture (R52).
	 */
	protected function getVatChanges(array $vatChanges): string {

		if($vatChanges === []) {
			return '';
		}

		$parts = [];

		foreach($vatChanges as ['date' => $date, 'hasVat' => $hasVat]) {
			$parts[] = s("{vat} jusqu'au {date}", ['vat' => $hasVat ? s("TTC") : s("HT"), 'date' => \util\DateUi::numeric($date, \util\DateUi::DATE)]);
		}

		$parts[] = s("{vat} ensuite", ['vat' => last($vatChanges)['hasVat'] ? s("HT") : s("TTC")]);

		return implode(', ', $parts);

	}

	/**
	 * L'argent du dossier allégé (R53) : chaque poste dans le sens où il a joué sur la trésorerie, une sortie
	 * s'écrivant après un moins, puis la somme des postes. Rien ne la confronte aux relevés, d'où son nom.
	 * Le solde y est la somme de huit postes et non la différence de deux termes : un poste nul n'en change
	 * pas la lecture, et suit la règle des lignes nulles, recettes comprises.
	 */
	protected function getCashReceiptsMoney(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $isPdf): string {

		return $this->getTable($cFinancialYearHistory, $values, $historyStop, $isPdf, [
			['+ '.s("Recettes"), fn($v) => $v['lines']['receipts']],
			['- '.s("Dépenses"), fn($v) => 0.0 - $v['lines']['expenses']],
			['- '.s("Prélèvements de l'exploitant"), fn($v) => 0.0 - $v['lines']['withdrawals']],
			['+ '.s("Apports de l'exploitant"), fn($v) => $v['lines']['contributions']],
			['+/- '.s("Solde de la TVA de l'exercice"), fn($v) => $v['lines']['vat']],
			['+/- '.s("Solde des emprunts"), fn($v) => $v['lines']['loans']],
			['+/- '.s("Solde des immobilisations"), fn($v) => $v['lines']['assets']],
			['+/- '.s("Autres comptes"), fn($v) => $v['lines']['other']],
			['= '.s("Solde des encaissements et des décaissements"), fn($v) => $v['balance'], TRUE],
		]);

	}

	protected function getThreshold(array $threshold, bool $isCashReceipts, bool $isPdf): string {
		return new ThresholdUi($isCashReceipts, $isPdf)->getManagementFile($threshold);
	}

	/**
	 * Une ligne est un libellé seul (un intertitre) ou un libellé, la valeur lue dans les chiffres d'un
	 * exercice, la marque d'un solde, le format et la marque d'un terme du solde. Une ligne de montants nulle
	 * sur tout l'historique ne s'affiche pas, sauf un solde et ses termes : le solde est ce que la page vient
	 * dire, un solde des encaissements à zéro en est une réponse, et un solde sans l'un de ses deux termes ne
	 * se lit plus comme une différence. `$header`, lu dans les chiffres d'un exercice, ajoute une ligne à l'en-tête de sa colonne quand
	 * il rend un texte. Quand l'historique s'arrête avant d'être plein sur un exercice qui ne se compare pas, une
	 * phrase au-dessus du tableau dit pourquoi les exercices d'avant n'y sont pas.
	 */
	protected function getTable(\Collection $cFinancialYearHistory, array $values, ?string $historyStop, bool $isPdf, array $rows, ?\Closure $header = NULL): string {

		$h = '';

		if($historyStop !== NULL) {
			$h .= '<p class="util-annotation mt-2">'.$this->getHistoryStopText($historyStop, $cFinancialYearHistory->last()->getLabel()).'</p>';
		}

		$headerCells = '<th></th>';

		foreach($cFinancialYearHistory as $eFinancialYear) {
			$headerCells .= '<th class="text-end">';
				$headerCells .= s("Exercice {value}", $eFinancialYear->getLabel());
				$headerCells .= '<br/><span class="color-muted">'.p("{value} mois", "{value} mois", $values[$eFinancialYear['id']]['months']).'</span>';
				$headerLine = ($header === NULL) ? '' : $header($values[$eFinancialYear['id']]);
				if($headerLine !== '') {
					$headerCells .= '<br/><span class="color-muted">'.$headerLine.'</span>';
				}
			$headerCells .= '</th>';
		}

		$bodyRows = '';

		foreach($rows as $row) {

			$label = $row[0];

			if(count($row) === 1) {
				$title = $isPdf ? $label : '<div class="management-file-table-title">'.$label.'</div>';
				$bodyRows .= '<tr class="sig-title"><td class="sig-category-name" colspan="'.($cFinancialYearHistory->count() + 1).'">'.$title.'</td></tr>';
				continue;
			}

			[, $read, $isTotal, $format, $isTerm] = $row + [2 => FALSE, 3 => 'money', 4 => FALSE];

			$cells = [];

			foreach($cFinancialYearHistory as $eFinancialYear) {
				$cells[] = $read($values[$eFinancialYear['id']]);
			}

			if($isTotal === FALSE and $isTerm === FALSE and $format === 'money' and array_filter($cells, fn($cell) => round($cell) !== 0.0) === []) {
				continue;
			}

			$bodyRows .= $this->getRow($label, $cells, $isTotal, $format);

		}

		$h .= $this->getTableFrame($headerCells, $bodyRows, $isPdf);

		return $h;

	}

	private function getHistoryStopText(string $historyStop, string $year): string {

		return match($historyStop) {
			ManagementFileLib::HISTORY_STOP_VAT_IN => s("Montants hors taxe, la structure étant assujettie à la TVA depuis l'exercice {year}. Les exercices d'avant, toutes taxes comprises, ne sont pas pris en compte.", ['year' => $year]),
			ManagementFileLib::HISTORY_STOP_VAT_OUT => s("Montants toutes taxes comprises, la structure n'étant plus assujettie à la TVA depuis l'exercice {year}. Les exercices d'avant, hors taxe, ne sont pas pris en compte.", ['year' => $year]),
			ManagementFileLib::HISTORY_STOP_ACCOUNTING => s("Les exercices d'avant {year}, tenus au livre des recettes, ne sont pas pris en compte.", ['year' => $year]),
			ManagementFileLib::HISTORY_STOP_CASH_RECEIPTS => s("Les exercices d'avant {year}, tenus en comptabilité complète, ne sont pas pris en compte.", ['year' => $year]),
		};

	}

	/**
	 * Le cadre d'un tableau du dossier : défilant, avec sa première colonne et son en-tête fixés à l'écran, bordé
	 * et sans défilement au PDF, où l'en-tête se répète en haut de chaque feuille qu'un long tableau occupe.
	 */
	private function getTableFrame(string $headerCells, string $bodyRows, bool $isPdf): string {

		if($isPdf) {

			$h = '<table class="pdf-table-bordered">';
				$h .= '<thead>';
					$h .= '<tr class="pdf-tr-title">'.$headerCells.'</tr>';
				$h .= '</thead>';
				$h .= '<tbody>'.$bodyRows.'</tbody>';
			$h .= '</table>';

			return $h;

		}

		$h = '<div class="management-file-table">';
		$h .= '<div class="util-overflow-frame stick-xs">';

			$h .= '<table class="overview tr-hover td-sticky-first">';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr class="tr-title">'.$headerCells.'</tr>';
				$h .= '</thead>';

				$h .= '<tbody>'.$bodyRows.'</tbody>';

			$h .= '</table>';

		$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function getRow(string $label, array $cells, bool $isTotal, string $format): string {

		$h = '<tr class="'.($isTotal ? 'sig-title' : 'sig-content').'">';
			$h .= '<td class="sig-category-name">'.$label.'</td>';
			foreach($cells as $cell) {
				$h .= '<td class="text-end">'.$this->format($cell, $format).'</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Une ligne par compte de la fiche, comme au registre, et le total des dotations (R35). Sans dotation
	 * à venir, la page dit pourquoi au lieu d'un tableau de zéros (R57).
	 */
	protected function getProjection(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $projection, bool $isPdf): string {

		if($projection['empty'] !== NULL) {

			return match($projection['empty']) {
				ManagementFileLib::PROJECTION_EMPTY_NO_FIXED_ASSET => '<div class="util-empty">'.s("Le bilan ne porte aucune immobilisation, il n'y a rien à amortir.").'</div>',
				ManagementFileLib::PROJECTION_EMPTY_NO_ASSET => '<div class="util-empty">'.s("Aucune immobilisation du bilan n'a de fiche, et la projection se calcule depuis les fiches.").($isPdf ? '' : ' <a href="'.\structure\StructureUi::urlFinancialYear($eFinancialYear, $eStructure).'/immobilisations?tab=asset">'.s("Voir les immobilisations").'</a>').'</div>',
				ManagementFileLib::PROJECTION_EMPTY_AMORTIZED => '<div class="util-empty">'.s("Aucune immobilisation au {value} n'a de dotation à venir.", \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)).'</div>',
				ManagementFileLib::PROJECTION_EMPTY_BEFORE_RESUME => new \asset\AmortizationUi()->getProjectionBeforeResume($eStructure, $projection['resumeDate'], $projection['eFinancialYearResume'], isPdf: $isPdf),
			};

		}

		$h = '<p class="util-annotation mt-2">'.s("Immobilisations au {date}.", ['date' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]).'</p>';

		$headerCells = '<th></th>';

		foreach($projection['periods'] as $eFinancialYearPeriod) {
			$headerCells .= '<th class="text-end">'.s("Exercice {value}", $eFinancialYearPeriod->getLabel()).'</th>';
		}

		$bodyRows = '';

		foreach($projection['accounts'] as $account) {
			$bodyRows .= $this->getRow(encode($account['accountLabel'].' '.$account['accountDescription']), $account['amounts'], FALSE, 'money');
		}

		$bodyRows .= $this->getRow('= '.s("Total des dotations"), $projection['totals'], TRUE, 'money');

		$h .= $this->getTableFrame($headerCells, $bodyRows, $isPdf);

		return $h;

	}

	/**
	 * Un ratio sans dénominateur positif n'a pas de sens (R12) : il s'affiche en tiret. Une phrase, qui tient lieu de
	 * nombre dans sa case (R82, R84), s'affiche telle quelle.
	 */
	protected function format(float|string|null $value, string $format): string {

		if($value === NULL) {
			return '-';
		}

		if(is_string($value)) {
			return $value;
		}

		return match($format) {
			'money' => \util\TextUi::money($value, precision: 0),
			'percent' => \util\TextUi::pc($value),
			'days' => p("{value} jour", "{value} jours", (int)round($value)),
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = new \PropertyDescriber($property);

		switch($property) {

			case 'page' :
				$d->values = [
					ManagementFileLib::PAGE_YEAR => s("L'année"),
					ManagementFileLib::PAGE_MONEY => s("L'argent"),
					ManagementFileLib::PAGE_INCOME => s("Le revenu"),
					ManagementFileLib::PAGE_SIG => s("Les soldes"),
					ManagementFileLib::PAGE_BALANCE => s("L'équilibre"),
					ManagementFileLib::PAGE_DEBT => s("L'endettement"),
					ManagementFileLib::PAGE_PROJECTION => s("Les amortissements"),
					ManagementFileLib::PAGE_RECEIPTS => s("Les recettes"),
					ManagementFileLib::PAGE_THRESHOLD => s("Le seuil"),
				];
				break;

			case 'pageTitle' :
				$d->values = [
					ManagementFileLib::PAGE_YEAR => s("L'année en chiffres"),
					ManagementFileLib::PAGE_MONEY => s("Où est passé l'argent"),
					ManagementFileLib::PAGE_INCOME => s("Ce que l'exploitant a gagné"),
					ManagementFileLib::PAGE_SIG => s("Les soldes de gestion"),
					ManagementFileLib::PAGE_BALANCE => s("L'équilibre du bilan"),
					ManagementFileLib::PAGE_DEBT => s("L'endettement"),
					ManagementFileLib::PAGE_PROJECTION => s("Les amortissements à venir"),
					ManagementFileLib::PAGE_RECEIPTS => s("Recettes et dépenses"),
					ManagementFileLib::PAGE_THRESHOLD => s("Le seuil du micro-BA"),
				];
				break;

		}

		return $d;

	}

}
?>

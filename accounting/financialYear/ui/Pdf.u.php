<?php
namespace financialYear;

class PdfUi {

	public function __construct() {
		\Asset::css('financialYear', 'pdf.css');
	}
	public function getFilename(\financialYear\FinancialYear $eFinancialYear, string $type): string {

		return $this->getName($eFinancialYear, $type).'.pdf';

	}

	public function getName(\financialYear\FinancialYear $eFinancialYear, string $type): string {

		return match(Document::getKind($type)) {
			'fec-attestation' => s("attestation-fec"),
			DocumentLib::CLOSING_PROVISIONAL => s("bilan-cloture-provisoire-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::OPENING => s("bilan-ouverture-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::OPENING_DETAILED => s("bilan-ouverture-detaille-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::CLOSING => s("bilan-cloture-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::CLOSING_DETAILED => s("bilan-cloture-detaille-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::INCOME_STATEMENT => s("compte-de-resultat-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::INCOME_STATEMENT_DETAILED => s("compte-de-resultat-detaille-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::ANCILLARY_RESULT => s("resultat-activite-annexe-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::MANAGEMENT_FILE => s("dossier-de-gestion-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::SIG => s("sig-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::ASSET_AMORTIZATION => s("immobilisations-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::ASSET_ACQUISITION => s("acquisitions-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::ASSET_PROJECTION => s("simulation-amortissements-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::BALANCE => s("balance-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::BALANCE_DETAILED => s("balance-detaillee-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::BOOK => s("grand-livre-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::THIRD_PARTY => s("comptes-de-tiers-{startDate}-{endDate}", ['startDate' => $eFinancialYear['startDate'], 'endDate' => $eFinancialYear['endDate']]),
			DocumentLib::INCOME_BOOK => s("livre-journal-des-recettes-{year}", ['year' => Document::getYear($type)]),
			DocumentLib::PURCHASE_BOOK => s("registre-des-achats-{year}", ['year' => Document::getYear($type)]),
		};

	}

	/**
	 * Statique : la pile des documents de l'écran nomme ses livres comme leur PDF, et instancier cette
	 * classe charge la feuille des PDF, qui réduit tout l'écran. Seul le registre des achats lit
	 * `$isMicroEntreprise` (`PurchaseBookLib::isMicroEntreprise()`).
	 */
	public static function getTitle(string $type, bool $isTemporary, bool $isMicroEntreprise = FALSE): string {

		return match(Document::getKind($type)) {
			DocumentLib::CLOSING_PROVISIONAL => s("Bilan de clôture provisoire"),
			DocumentLib::OPENING => s("Bilan d'ouverture"),
			DocumentLib::OPENING_DETAILED => s("Bilan d'ouverture détaillé"),
			DocumentLib::CLOSING => s("Bilan de clôture"),
			DocumentLib::CLOSING_DETAILED => s("Bilan de clôture détaillé"),
			DocumentLib::INCOME_STATEMENT => $isTemporary ? s("Compte de résultat provisoire") : s("Compte de résultat"),
			DocumentLib::INCOME_STATEMENT_DETAILED => $isTemporary ? s("Compte de résultat provisoire avec synthèse") : s("Compte de résultat avec synthèse"),
			DocumentLib::ANCILLARY_RESULT => $isTemporary ? s("Résultat provisoire de l'activité annexe") : s("Résultat de l'activité annexe"),
			DocumentLib::SIG => $isTemporary ? s("Soldes intermédiaires de gestion provisoires") : s("Soldes intermédiaires de gestion"),
			DocumentLib::MANAGEMENT_FILE => s("Dossier de gestion"),
			DocumentLib::ASSET_AMORTIZATION => $isTemporary ? s("Amortissements provisoires") : s("Amortissements"),
			DocumentLib::ASSET_ACQUISITION => $isTemporary ? s("Acquisitions en cours") : s("Acquisitions"),
			DocumentLib::ASSET_PROJECTION => s("Simulation des amortissements"),
			DocumentLib::BALANCE => $isTemporary ? s("Balance provisoire") : s("Balance"),
			DocumentLib::BALANCE_DETAILED => $isTemporary ? s("Balance détaillée provisoire") : s("Balance détaillée"),
			DocumentLib::BOOK => $isTemporary ? s("Grand-livre provisoire") : s("Grand-livre"),
			DocumentLib::THIRD_PARTY => $isTemporary ? s("Comptes de tiers provisoires") : s("Comptes de tiers"),
			DocumentLib::INCOME_BOOK => $isTemporary ? s("Livre-journal provisoire des recettes {year}", ['year' => Document::getYear($type)]) : s("Livre-journal des recettes {year}", ['year' => Document::getYear($type)]),
			DocumentLib::PURCHASE_BOOK => self::getPurchaseBookTitle(Document::getYear($type), $isTemporary, $isMicroEntreprise),
		};

	}

	/** Le registre d'une micro-entreprise est celui de toute son activité, celui du micro-BA celui de son activité annexe. */
	private static function getPurchaseBookTitle(int $year, bool $isTemporary, bool $isMicroEntreprise): string {

		if($isMicroEntreprise) {
			return $isTemporary ? s("Registre provisoire des achats {year}", ['year' => $year]) : s("Registre des achats {year}", ['year' => $year]);
		}

		return $isTemporary ? s("Registre provisoire des achats {year}, activité commerciale", ['year' => $year]) : s("Registre des achats {year}, activité commerciale", ['year' => $year]);

	}

	/**
	 * La période couverte, telle que le bloc de la charte l'attend.
	 *
	 * Séparée du titre : le document se nomme d'un côté, se date de l'autre, et
	 * seule la date change d'un exercice à l'autre.
	 */
	public function getPeriod(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {

		$period = s("Exercice {exercice} du {startDate} au {endDate}", [
			'exercice' => $eFinancialYear->getLabel(),
			'startDate' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE),
			'endDate' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
		]);

		if($eStructure['siret'] !== NULL) {
			$period .= ' · '.s("SIRET {value}", encode($eStructure['siret']));
		}

		return $period;

	}

	/**
	 * ⚠️ En cours de remplacement par `\main\PdfUi` : cet en-tête ne sert plus
	 * qu'aux documents comptables non encore convertis à la charte commune. Il vit
	 * dans un `<tr>` parce qu'il était répété par le `<thead>` de chaque tableau,
	 * ce que la charte ne fait plus — elle nomme le document une fois.
	 */
	public function getHeader(\structure\Structure $eStructure, string $title, \financialYear\FinancialYear $eFinancialYear): string {

		$date = \util\DateUi::numeric(\Clock::format('Y-m-d H:i'));

		$h = '<tr>';
			$h .= '<td colspan="99">';
				$h .= '<div class="pdf-document-wrapper">';

					$h .= '<div class="pdf-structure-title">';

						$h .= '<div>';
							if($eStructure['logo'] !== NULL) {
								if(LIME_ENV === ENV_DEV) {
									$h .= '<img src="https://media.ouvretaferme.org/'.new \media\StructureLogoUi()->getBasenameByHash($eStructure['logo'], 's').'" style="max-height: 1.25cm"/>';
								} else {
									$h .= \structure\StructureUi::getRealLogo($eStructure, '1.25cm');
								}
							}
							$h .= '<div class="pdf-structure-subtitle">';
								$h .= encode($eStructure['legalName'] ?? $eStructure['name']);
								if($eStructure['siret'] !== NULL) {
									$h .= '<div>'.s("SIRET {value}", $eStructure['siret']).'</div>';
								}
							$h .= '</div>';
						$h .= '</div>';

						$h .= '<div class="pdf-structure-site">';
							$h .= \Asset::image('main', 'logo.png');
							$h .= '<div class="color-muted font-xs">'.s("Généré le {value}", $date).'</div>';
						$h .= '</div>';
					$h .= '</div>';
					$h .= '<div class="pdf-structure-document-title">';
						$h .= '<h2>';
							$h .= $title;
						$h .= '</h2>';
						$h .= '<div>';
							$h .= s("Exercice {exercice} - {startDate} au {endDate}", ['exercice' => $eFinancialYear->getLabel(), 'startDate' => \util\DateUi::numeric($eFinancialYear['startDate'], \util\DateUi::DATE), 'endDate' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE)]);
						$h .= '</div>';
					$h .= '</div>';
				$h .= '</div>';
			$h .= '</td>';
		$h .= '</tr>';
		return $h;

	}

	public static function getFooter(): string {

		$h = '<div class="footer-container" style="text-align: center; font-size: 0.25cm; width: 100%;">';
			$h .= '<span class="pageNumber"></span> / <span class="totalPages"></span>';
		$h .= '</div>';

		return $h;
	}

}

?>

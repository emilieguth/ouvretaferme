<?php
namespace company;

class CompanyUi {

	public function __construct() {
		\Asset::css('company', 'company.css');
	}

	public function create(\structure\Structure $eStructure): string {

		\Asset::js('financialYear', 'financialYear.js');

		$h = '';

		$form = new \util\FormUi();

		$h .= $form->openAjax('/company/public:doCreate', ['id' => 'company-create', 'autocomplete' => 'off']);

		$h .= \main\DesignUi::getActionBar(
			'<h2>'.s("Informations légales").'</h2>',
			'<a href="/structure/structure:update?id='.$eStructure['id'].'" class="btn btn-outline-accounting">'.s("Modifier").'</a>',
			'mb-1'
		);

		$h .= '<div class="util-block stick-xs">';
			$h .= '<dl class="util-presentation util-presentation-2">';

				foreach(['siret', 'legalName'] as $field) {

					$h .= '<dt>'.\structure\StructureUi::p($field)->label.'</dt>';
					$h .= '<dd>'.encode($eStructure[$field]).'</dd>';

				}

					$h .= '<dt>'.s("Adresse e-mail de la structure").'</dt>';
					$h .= '<dd>'.encode($eStructure['legalEmail']).'</dd>';

				$h .= '<dt>'.s("Siège social de la structure").'</dt>';
				$h .= '<dd>'.$eStructure->getLegalAddress('html').'</dd>';

			$h .= '</dl>';
		$h .= '</div>';

		$h .= '<br/><br/>';

		$h .= '<h2>'.s("Paramétrage de votre premier exercice comptable").'</h2>';

		$h .= $form->hidden('structure', $eStructure['id']);

		$h .= $form->dynamicGroups(
			new \financialYear\FinancialYear(['legalCategory' => $eStructure['legalCategory']]),
			['startDate*', 'endDate*', 'taxSystem*', 'plan*', 'accountingMode', 'accountingType', 'legalCategory*', 'gaecFormat', 'associates'],
			['legalCategory*' => function($d) use($eStructure) {
				$d->default = $eStructure['legalCategory'];
				$d->after = \util\FormUi::info('<div class="color-warning">'.s("Attention, la forme juridique choisie est différente de <link>celle paramétrée pour votre structure</link>. Veuillez vous assurer que ces deux informations soient cohérentes.", ['link' => '<a href="/structure/structure:update?id='.$eStructure['id'].'">']).'</div>', 'hide');
				$d->attributes['onchange'] = 'FinancialYear.(this, '.$eStructure['legalCategory'].') && FinancialYear.changeLegalCategory(this)';
			},]
		);

		$h .= $form->group(
			content: $form->submit(s("Enregistrer"))
		);

		$h .= $form->close();

		return $h;

	}

	public function update(\structure\Structure $eStructure): string {

		$h = '<h3>'.s("Général").'</h3>';

		$h .= '<div>';
			$h .= s("Vous avez configuré certains paramètres pour votre structure. Pour les modifier, rendez-vous <link>dans les paramètres généraux de votre structure</link>.", ['link' => '<a href="/structure/structure:update?id='.$eStructure['id'].'">']);
		$h .= '</div>';

		$h .= '<div class="util-block stick-xs mt-1 mb-1">';

			$h .= '<dl class="util-presentation util-presentation-2">';

			foreach(['siret', 'legalName'] as $field) {

				$h .= '<dt>'.\structure\StructureUi::p($field)->label.'</dt>';
				$h .= '<dd>'.encode($eStructure[$field]).'</dd>';

			}

			$h .= '<dt>'.s("Adresse e-mail de la structure").'</dt>';
			$h .= '<dd>'.encode($eStructure['legalEmail']).'</dd>';

			$h .= '<dt>'.s("Siège social de la structure").'</dt>';
			$h .= '<dd>'.$eStructure->getLegalAddress('html').'</dd>';

			$h .= '</dl>';
		$h .= '</div>';

		return $h;

	}

	public static function getSettingsPages(\structure\Structure $eStructure): array {

		return [
			'thirdParty' => ['url' => \structure\StructureUi::urlConnected('/thirdParty/', $eStructure), 'title' => s("Les tiers")],
			'account' => ['url' => \structure\StructureUi::urlConnected('/account/', $eStructure), 'title' => s("Le plan comptable")],
			'journalCode' => ['url' => \structure\StructureUi::urlJournal($eStructure).'/journalCode', 'title' => s("Les journaux")],
			'pattern' => ['url' => \structure\StructureUi::urlJournal($eStructure).'/trames', 'title' => s("Les trames")],
		];

	}

	public function getSettings(\structure\Structure $eStructure, \account\Configuration $eConfiguration): string {

		$pages = self::getSettingsPages($eStructure);

		$h = '';

			$h .= '<div class="util-cards util-cards-2">';

				if($eConfiguration->notEmpty() and $eConfiguration['isAncillaryOpen']) {
					$h .= \main\DesignUi::getDeckEntry('/company/configuration:updateAncillaryActivity?id='.$eStructure['id'], 'briefcase', 'accounting', s("J'ai une activité annexe").\account\AncillaryUi::getBetaStamp(FALSE), $this->getAncillaryActivitySummary($eConfiguration), edit: TRUE);
				}

				$h .= \main\DesignUi::getDeckEntry($pages['thirdParty']['url'], 'person-rolodex', 'accounting', $pages['thirdParty']['title'], s("Les clients et les fournisseurs, et le compte affecté à chacun"));
				$h .= \main\DesignUi::getDeckEntry($pages['account']['url'], 'list-columns-reverse', 'accounting', $pages['account']['title'], s("Les numéros de compte utilisés dans les écritures, par exercice"));
				// Le livre des recettes range ses écritures par section, pas par journal
				if($eStructure['eFinancialYear']->isCashReceipts() === FALSE) {
					$h .= \main\DesignUi::getDeckEntry($pages['journalCode']['url'], 'journal-bookmark', 'accounting', $pages['journalCode']['title'], s("Les journaux qui classent les écritures comme achats, ventes, banque"));
				}
				$h .= \main\DesignUi::getDeckEntry($pages['pattern']['url'], 'file-earmark-ruled', 'accounting', $pages['pattern']['title'], s("Les écritures pré-remplies que vous réutilisez d'un mois sur l'autre"));

				if($eConfiguration->notEmpty() and $eStructure->canProof()) {
					$h .= $this->getProofThresholdsEntry($eStructure);
				}

				// La carte mène aussi au refus : la page dit ce qui ferme le geste
				if(
					CompanySetting::RESET_IS_ACTIVE and
					$eStructure->canManageAccounting() and
					$eStructure->conf(\structure\Feature::class)['hasFinancialYears']
				) {
					$h .= \main\DesignUi::getDeckEntry(ResetUi::url($eStructure), 'trash', 'accounting', s("Réinitialiser la comptabilité"), s("Tout effacer pour repartir du début"));
				}

			$h .= '</div>';


		return $h;

	}

	protected function getProofThresholdsEntry(\structure\Structure $eStructure): string {

		return \main\DesignUi::getDeckEntry('/company/configuration:updateProofThresholds?id='.$eStructure['id'], 'paperclip', 'accounting', s("Les justificatifs"), s("Quand signaler les dépenses passées en charge sans justificatif"), edit: TRUE);

	}

	protected function getAncillaryActivitySummary(\account\Configuration $eConfiguration): string {

		if($eConfiguration['hasAncillaryActivity'] === FALSE) {
			return s("Aucune activité annexe déclarée");
		}

		if($eConfiguration['nAccountAncillary'] === 0) {
			$summary = s("Activité annexe déclarée, sans numéro de compte pour l'instant");
		} else {
			$summary = p("Activité annexe déclarée, avec {value} numéro de compte", "Activité annexe déclarée, avec {value} numéros de compte", $eConfiguration['nAccountAncillary']);
		}

		if($eConfiguration['isTaxOfficeConcerned'] and $eConfiguration['ancillaryTaxOfficeInformedAt'] === NULL) {
			$summary = s("{summary}, service des impôts à prévenir", ['summary' => $summary]);
		}

		return $summary;

	}

}
?>

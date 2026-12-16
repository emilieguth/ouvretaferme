<?php
namespace vat;

/**
 * Rendu du formulaire 3310-CA3-SD et de son annexe 3310-A-SD, millésime 2025 — régime réel normal.
 *
 * Une classe de rendu par millésime, comme pour le calcul (cf. Ca3_2025Lib). Le châssis du
 * formulaire et les gabarits de ligne sont dans CerfaUi.
 *
 * L'annexe est un formulaire à part sur le papier, mais une seule table ici : elle se remplit dans
 * la foulée de la CA3, et son total est reporté ligne 29. Elle est découpée par groupes de taxes,
 * dans l'ordre des lignes du CERFA.
 *
 * Les numéros de case (0207, 4303…) sont les identifiants officiels du CERFA et servent de `name`
 * aux champs : c'est la même clé que celle produite par Ca3_2025Lib::compute().
 */
class Ca3_2025Ui extends CerfaUi {

	/**
	 * Nombre de lignes de ventilation imprimées sur le formulaire : une par parc éolien (ligne 81),
	 * une par collectivité (ligne 121) et une par commune (ligne 128).
	 */
	const WIND_FARM_ROWS = 4;
	const HYDROCARBON_ROWS = 3;
	const MINERAL_WATER_ROWS = 6;

	/** Lignes du tableau des sociétés membres du groupe TSN (ligne 131). */
	const DIGITAL_SERVICES_GROUP_ROWS = 4;

	/**
	 * Notice 3310-NOT-CA3-SD du millésime, vers laquelle renvoient les lignes de régularisation.
	 * Chaque millésime a la sienne : le lien suit le formulaire affiché, pas la campagne en cours.
	 */
	const NOTICE_URL = 'https://www.impots.gouv.fr/sites/default/files/formulaires/3310-ca3-sd/2025/3310-ca3-sd_5047.pdf';

	protected function getFormId(): string {
		return 'cerfa-3';
	}

	/**
	 * Deux cases de l'en-tête du 10963*30 ne sont pas rendues, volontairement : 0001, réservée au
	 * représentant d'un assujetti unique (CGI, art. 256 C), et 0005, réservée aux entreprises
	 * relevant de la DGE ayant opté pour la consolidation du recouvrement au niveau du groupe
	 * (art. 1693 ter). Ni l'une ni l'autre ne concerne une structure agricole, et les servir
	 * appellerait des annexes que {siteName} ne produit pas — la 3310-M-AU par membre pour la
	 * première, la 3310-CA3G pour la seconde. Ce sont les seules cases des imprimés qui manquent.
	 */
	protected function getFrames(): string {

		return $this->getEmptyDeclaration()
			.$this->getFrame($this->getOperations())
			.$this->getFrame($this->getGrossTax())
			.$this->getFrame($this->getDeductibleTax())
			.$this->getFrame($this->getNetTax())
			.$this->getFrame($this->getExcises())
			.$this->getFrame($this->getSummary())
			.$this->getFrame($this->getAnnex());

	}

	/**
	 * Annexe 3310-A : les taxes assimilées, dont le total est reporté ligne 29 de la CA3.
	 */
	protected function getAnnex(): string {

		$h = '<table class="vat-cerfa" data-chapter="annexe">';

			$h .= $this->getAnnexHeader();
			$h .= $this->getAnnexAudiovisual();
			$h .= $this->getAnnexServices();
			$h .= $this->getAnnexGames();
			$h .= $this->getAnnexVehicles();

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre A - montant des opérations réalisées, taxées à gauche et non taxées à droite.
	 */
	protected function getOperations(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<thead>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-chapter-title" colspan="8">'.s("A - Montant des opérations réalisées").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="4">'.s("Opérations taxées (HT)").'</th>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="4">'.s("Opérations non taxées").'</th>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("A1").'</td>';
					$h .= '<td>'.s("Ventes, prestations de services").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0979").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0979', $this->data['0979'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number">'.s("E1").'</td>';
					$h .= '<td>'.s("Exportations hors UE").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0032").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0032', $this->data['0032'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("A2").'</td>';
					$h .= '<td>'.s("Autres opérations imposables").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0981").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0981', $this->data['0981'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number">'.s("E2").'</td>';
					$h .= '<td>'.s("Autres opérations non imposables").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0033").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0033', $this->data['0033'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("A3").'</td>';
					$h .= '<td>'.s("Achats de prestations de services réalisés auprès d’un assujetti non établi en France (article 283-2 du code général des impôts)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0044").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0044', $this->data['0044'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("E3").'</span></td>';
					$h .= '<td>'.s("Ventes à distance taxables dans un autre État membre au profit des personnes non assujetties – Ventes B to C").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0047").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0047', $this->data['0047'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("A4").'</span></td>';
					$h .= '<td>'.s("Importations (autres que les produits pétroliers)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0056").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0056', $this->data['0056'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("E4").'</span></td>';
					$h .= '<td>'.s("Importations (autres que les produits pétroliers)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0052").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0052', $this->data['0052'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("A5").'</span></td>';
					$h .= '<td>'.s("Sorties de régime fiscal suspensif (autres que les produits pétroliers) et sorties de régime particulier douanier uniquement lorsque des livraisons ont eu lieu en cours de régime").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0051").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0051', $this->data['0051'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("E5").'</span></td>';
					$h .= '<td>'.s("Sorties de régime fiscal suspensif (autres que les produits pétroliers)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0053").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0053', $this->data['0053'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("B1").'</span></td>';
					$h .= '<td>'.s("Mises à la consommation de produits pétroliers").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0048").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0048', $this->data['0048'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("E6").'</span></td>';
					$h .= '<td>'.s("Importations placées sous régime fiscal suspensif (autres que les produits pétroliers)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0054").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0054', $this->data['0054'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("B2").'</span></td>';
					$h .= '<td>'.s("Acquisitions intracommunautaires").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0031").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0031', $this->data['0031'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("F1").'</span></td>';
					$h .= '<td>'.s("Acquisitions intracommunautaires").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0055").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0055', $this->data['0055'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("B3").'</span></td>';
					$h .= '<td>'.s("Achats d’électricité, de gaz naturel, de chaleur ou de froid imposables en France").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0030").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0030', $this->data['0030'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number">'.s("F2").'</td>';
					$h .= '<td>'.s("Livraisons intracommunautaires à destination d'une personne assujettie – Ventes B to B").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0034").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0034', $this->data['0034'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("B4").'</span></td>';
					$h .= '<td>'.s("Achats de biens ou de prestations de services réalisés auprès d’un assujetti non établi en France (article 283-1 du code général des impôts) ").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0040").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0040', $this->data['0040'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("F3").'</span></td>';
					$h .= '<td>'.s("Livraisons d’électricité, de gaz naturel, de chaleur ou de froid non imposables en France").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0029").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0029', $this->data['0029'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					// B5 et HH ne sont pré-remplies que des avoirs qui dépassent les ventes d'un taux (`Ca3_2025Lib::collect()`) :
					// hors de ce cas, elles restent à saisir pour toute autre régularisation
					$h .= $this->number('B5', array_key_exists('0036', $this->collectedData));
					$h .= '<td>'.s("Régularisations (important : cf. <link>notice {icon}</link>)", ['link' => '<a href="'.static::NOTICE_URL.'" target="_blank">', 'icon' => \Asset::icon('box-arrow-up-right')]).'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0036").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0036', $this->data['0036'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("F4").'</span></td>';
					$h .= '<td>'.s("Mises à la consommation de produits pétroliers").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0049").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0049', $this->data['0049'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("F5").'</span></td>';
					$h .= '<td>'.s("Importations de produits pétroliers placées sous régime fiscal suspensif").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0050").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0050', $this->data['0050'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

					$h .= '<td class="vat-cerfa-number">'.s("F6").'</td>';
					$h .= '<td>'.s("Achats en franchise").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0037").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0037', $this->data['0037'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("F7").'</span></td>';
					$h .= '<td>'.s("Ventes de biens ou prestations de services réalisées par un assujetti non établi en France (article 283-1 du code général des impôts)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0043").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0043', $this->data['0043'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

					$h .= '<td class="vat-cerfa-number">'.s("F8").'</td>';
					$h .= '<td>'.s("Régularisations (important : cf. <link>notice {icon}</link>)", ['link' => '<a href="'.static::NOTICE_URL.'" target="_blank">', 'icon' => \Asset::icon('box-arrow-up-right')]).'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0039").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0039', $this->data['0039'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("F9").'</span></td>';
					$h .= '<td>'.s("Opérations internes réalisées entre membres d’un assujetti unique").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0061").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0061', $this->data['0061'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre B - TVA brute : base et taxe pour chaque taux.
	 */
	protected function getGrossTax(): string {

		$h = '';

		$h .= '<table class="vat-cerfa" data-chapter="B">';

			$h .= '<thead>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-chapter-title" colspan="8">'.s("B - Décompte de la TVA à payer").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("TVA brute").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Base HT").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Taxe due").'</th>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th class="vat-cerfa-title vat-upper">'.s("Opérations réalisées en France métropolitaine").'</th>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("08").'</td>';
					$h .= '<td>'.s("Taux normal 20 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0207").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0207-base', $this->data['0207-base'] ?? 0, $this->attributes + ['data-rate' => '20']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0207', $this->data['0207'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("09").'</td>';
					$h .= '<td>'.s("Taux réduit 5,5 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0105").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0105-base', $this->data['0105-base'] ?? 0, $this->attributes + ['data-rate' => '5.5']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0105', $this->data['0105'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("9B").'</td>';
					$h .= '<td>'.s("Taux réduit 10 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0151").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0151-base', $this->data['0151-base'] ?? 0, $this->attributes + ['data-rate' => '10']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0151', $this->data['0151'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th class="vat-cerfa-title vat-upper">'.s("Opérations réalisées dans les DOM").'</th>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= $this->number(s("10"), $this->isVatDom());
					$h .= '<td>'.s("Taux normal 8,5 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0201").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0201-base', $this->data['0201-base'] ?? 0, $this->attributes + ['data-rate' => '8.5']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0201', $this->data['0201'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= $this->number(s("11"), $this->isVatDom());
					$h .= '<td>'.s("Taux réduit 2,1 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0100").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0100-base', $this->data['0100-base'] ?? 0, $this->attributes + ['data-rate' => '2.1']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0100', $this->data['0100'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th class="vat-cerfa-title vat-upper">'.s("Opérations imposables à un taux particulier").'</th>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= $this->number(s("T1"), $this->isVatDom());
					$h .= '<td>'.s("Opérations réalisées dans les DOM et imposables au taux de 1,75 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("1120").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1120-base', $this->data['1120-base'] ?? 0, $this->attributes + ['data-rate' => '1.75']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1120', $this->data['1120'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("T2").'</span></td>';
					$h .= '<td>'.s("Opérations réalisées dans les DOM et imposables au taux de 1,05 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("1110").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1110-base', $this->data['1110-base'] ?? 0, $this->attributes + ['data-rate' => '1.05']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1110', $this->data['1110'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("TC").'</span></td>';
					$h .= '<td>'.s("Opérations réalisées en Corse et imposables au taux de 13 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("1090").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1090-base', $this->data['1090-base'] ?? 0, $this->attributes + ['data-rate' => '13']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1090', $this->data['1090'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("T3").'</span></td>';
					$h .= '<td>'.s("Opérations réalisées en Corse et imposables au taux de 10 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("1081").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1081-base', $this->data['1081-base'] ?? 0, $this->attributes + ['data-rate' => '10']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1081', $this->data['1081'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("T4").'</span></td>';
					$h .= '<td>'.s("Opérations réalisées en Corse et imposables au taux de 2,1 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("1050").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1050-base', $this->data['1050-base'] ?? 0, $this->attributes + ['data-rate' => '2.1']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1050', $this->data['1050'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("T5").'</span></td>';
					$h .= '<td>'.s("Opérations réalisées en Corse et imposables au taux de 0,9 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("1040").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1040-base', $this->data['1040-base'] ?? 0, $this->attributes + ['data-rate' => '0.9']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1040', $this->data['1040'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("T6").'</span></td>';
					$h .= '<td>'.s("Opérations réalisées en France continentale et imposables au taux de 2,1 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("1010").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1010-base', $this->data['1010-base'] ?? 0, $this->attributes + ['data-rate' => '2.1']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('1010', $this->data['1010'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("T7").'</span></td>';
					$h .= '<td>'.s("Retenue de TVA sur droits d’auteur").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0990").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0990-base', $this->data['0990-base'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0990', $this->data['0990'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("13").'</span></td>';
					$h .= '<td>'.s("Anciens taux").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0900").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0900-base', $this->data['0900-base'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0900', $this->data['0900'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th class="vat-cerfa-title vat-upper">'.s("Produits pétroliers").'</th>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("P1").'</span></td>';
					$h .= '<td>'.s("Taux normal 20 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0208").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0208-base', $this->data['0208-base'] ?? 0, $this->attributes + ['data-rate' => '20']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0208', $this->data['0208'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("P2").'</span></td>';
					$h .= '<td>'.s("Taux réduit 13 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0152").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0152-base', $this->data['0152-base'] ?? 0, $this->attributes + ['data-rate' => '13']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0152', $this->data['0152'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th class="vat-cerfa-title vat-upper">'.s("Importations").'</th>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("I1").'</span></td>';
					$h .= '<td>'.s("Taux normal 20 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0210").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0210-base', $this->data['0210-base'] ?? 0, $this->attributes + ['data-rate' => '20']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0210', $this->data['0210'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("I2").'</span></td>';
					$h .= '<td>'.s("Taux réduit 10 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0211").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0211-base', $this->data['0211-base'] ?? 0, $this->attributes + ['data-rate' => '10']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0211', $this->data['0211'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("I3").'</span></td>';
					$h .= '<td>'.s("Taux réduit 8,5 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0212").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0212-base', $this->data['0212-base'] ?? 0, $this->attributes + ['data-rate' => '8.5']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0212', $this->data['0212'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("I4").'</span></td>';
					$h .= '<td>'.s("Taux réduit 5,5 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0213").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0213-base', $this->data['0213-base'] ?? 0, $this->attributes + ['data-rate' => '5.5']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0213', $this->data['0213'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("I5").'</span></td>';
					$h .= '<td>'.s("Taux réduit 2,1 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0214").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0214-base', $this->data['0214-base'] ?? 0, $this->attributes + ['data-rate' => '2.1']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0214', $this->data['0214'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("I6").'</span></td>';
					$h .= '<td>'.s("Taux réduit 1,05 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0215").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0215-base', $this->data['0215-base'] ?? 0, $this->attributes + ['data-rate' => '1.05']).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0215', $this->data['0215'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre B - TVA déductible, jusqu'au total de la ligne 23.
	 */
	protected function getDeductibleTax(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<tbody>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("15").'</td>';
					$h .= '<td colspan="3">';
						$h .= '<div style="display: flex; align-items: center">';
							$h .= s("TVA antérieurement déduite à reverser");
							$h .= '<div>';
								$h .= '<div style="display: flex;">';
									$h .= s("dont TVA sur les produits pétroliers");
									$h .= $this->form->number('0600-petrol', $this->data['0600-petrol'] ?? 0, $this->attributes);
								$h .= '</div>';
								$h .= '<div style="display: flex;">';
									$h .= s("dont TVA sur les produits importés hors produits pétroliers");
									$h .= $this->form->number('0600-not-petrol', $this->data['0600-not-petrol'] ?? 0, $this->attributes);
								$h .= '</div>';
							$h .= '</div>';
						$h .= '</div>';
					$h .= '</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0600").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0600', $this->data['0600'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("5B").'</span></td>';
					$h .= '<td colspan="3">';
							$h .= s("Sommes à ajouter, y compris acompte congés");
					$h .= '</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0602").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0602', $this->data['0602'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td style="min-width: 40%;"></td>';
					$h .= '<td class="vat-cerfa-number">'.s("16").'</td>';
					$h .= '<td>'.s("Total de la TVA brute due (lignes 08 à 5B)").'</td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('16-number', $this->data['16-number'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="vat-cerfa-number">'.s("17").'</td>';
					$h .= '<td>'.s("Dont TVA sur acquisitions intracommunautaires").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0035").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0035', $this->data['0035'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td></td>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("18").'</span></td>';
					$h .= '<td>'.s("Dont TVA sur opérations à destination de Monaco").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0038").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0038', $this->data['0038'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';


				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="5">'.s("TVA Déductible").'</th>';

				$h .= '</tr>';

				$h .= $this->line('19', s("Biens constituant des immobilisations"), '0703', labelColspan: 3);

				$h .= $this->line('20', s("Autres biens et services "), '0702', labelColspan: 3);

				$h .= '<tr>';

					// La ligne 21 porte toujours les omissions rattrapées : ce sont ses détails que {siteName} ne remplit pas
					// qui portent la marque, et HH seulement hors du report des avoirs en excès
					$h .= $this->number('21', TRUE);
					$h .= '<td colspan="3">';
						$h .= s("Autre TVA à déduire");
						$h .= '<ul>';
							$h .= '<li class="vat-cerfa-detail">'.s("(<span>dont régularisation de TVA sur les produits pétroliers :</span> {input})", ['span' => '<span class="vat-not-auto">', 'input' => $this->form->number('0059-petrol', $this->data['0059-petrol'] ?? 0, $this->attributes)]).'</li>';
							$h .= '<li class="vat-cerfa-detail">'.s("(<span>dont régularisation de TVA sur les produits importés hors produits pétroliers :</span> {input})", ['span' => '<span class="vat-not-auto">', 'input' => $this->form->number('0059-not-petrol', $this->data['0059-not-petrol'] ?? 0, $this->attributes)]).'</li>';
							$h .= '<li class="vat-cerfa-detail">'.s("(<span>dont régularisation de TVA collectée sur autres produits ou PS [cf. notice] ou de TVA déductible :</span> {input})", ['span' => array_key_exists('0059-other', $this->collectedData) ? '<span>' : '<span class="vat-not-auto">', 'input' => $this->form->number('0059-other', $this->data['0059-other'] ?? 0, $this->attributes)]).'</li>';
						$h .= '</ul>';
					$h .= '</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0059").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0059', $this->data['0059'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= $this->line('22', s("Report du crédit apparaissant ligne 27 de la précédente déclaration"), '8001', labelColspan: 3);

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("2C").'</span></td>';
					$h .= '<td colspan="3">';
						$h .= s("Sommes à imputer, y compris acompte congés");
					$h .= '</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0603").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0603', $this->data['0603'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number" rowspan="3"><span class="vat-not-auto">'.s("22A").'</span></td>';
					$h .= '<td rowspan="3">';
						$h .= s("Indiquer le coefficient de taxation unique applicable pour la période s'il est différent de 100 %");
						$h .= $this->form->number('22a', $this->data['22a'] ?? 0, $this->attributes);
					$h .= '</td>';
					$h .= '<td class="vat-cerfa-number">'.s("23").'</td>';
					$h .= '<td>'.s("Total TVA déductible (ligne 19 à 2C)").'</td>';
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('23-number', $this->data['23-number'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("24").'</span></td>';
					$h .= '<td>'.s("Dont TVA déductible sur importations hors produits pétroliers").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0710").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0710', $this->data['0710'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("2E").'</span></td>';
					$h .= '<td>'.s("Dont TVA déductible sur les produits pétroliers").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0711").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0711', $this->data['0711'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre B - TVA due ou crédit de TVA, exclusifs l'un de l'autre.
	 */
	protected function getNetTax(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<tbody>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-chapter-title"></th>';
					$h .= '<th class="vat-cerfa-chapter-title" colspan="7">'.s("TVA due ou crédit de TVA").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number">'.s("25").'</td>';
					$h .= '<td>'.s("Crédit de TVA (ligne 23 – ligne 16)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0705").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0705', $this->data['0705'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number">'.s("TD").'</td>';
					$h .= '<td>'.s("TVA due (ligne 16 – ligne 23)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("8900").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('8900', $this->data['8900'] ?? 0, $this->attributes).'</td>';

					$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Consommateurs d'énergie : régularisation d'accise sur les énergies.
	 */
	protected function getExcises(): string {

		$h = '';

		$h .= '<table class="vat-cerfa vat-cerfa-excises" data-chapter="5">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title"></th>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="11">';
					$h .= s(" CONSOMMATEURS D'ÉNERGIE : RÉGULARISATION D'ACCISE SUR LES ÉNERGIES");
					$h .= ' <span class="vat-not-auto">'.s("Cette section est à remplir manuellement");
				$h .= '</th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th></th>';
				$h .= '<th colspan="7">'.s("Crédit d'accise sur les énergies").'</th>';
				$h .= '<th colspan="3">'.s("Versement d'accise sur les énergies").'</th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Crédit constaté (a)").'</td>';
				$h .= '<td class="font-sm text-center" colspan="3">'.s("Crédit imputé sur la TVA (dans la limite de la ligne TD) (b)").'</td>';
				$h .= '<td class="font-sm text-center" colspan="3">'.s("Reliquat de crédit à rembourser<br />(a-b)").'</td>';
				$h .= '<td class="font-sm text-center" colspan="3">'.s("Taxe due").'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
			$h .= '</tr>';

			$h .= $this->getExciseRows();

			$h .= $this->getExciseTotals();


		$h .= '</table>';

		return $h;

	}

	/**
	 * Les lignes d'énergie du cadre des accises, dans l'ordre du formulaire : le 10963*30 intercale
	 * la majoration après chaque énergie.
	 */
	protected function getExciseRows(): string {

		$h = '';

		$h .= $this->exciseLine(s("Accise sur l'électricité"), 'electricite', ['X1', '8100'], ['Y1', '8110'], ['Z1', '8120']);
		$h .= $this->exciseLine(s("Majoration de l’accise sur l’électricité"), 'electricite-majoration', ['M1', '8200'], ['M4', '8210'], ['M7', '8220'], strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur les gaz naturels"), 'gaz', ['X2', '8101'], ['Y2', '8111'], ['Z2', '8121']);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les gaz naturels"), 'gaz-majoration', ['M2', '8201'], ['M5', '8211'], ['M8', '8221'], strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur les charbons"), 'charbon', ['X3', '8102'], ['Y3', '8112'], ['Z3', '8122']);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les charbons"), 'charbon-majoration', ['M3', '8202'], ['M6', '8212'], ['M9', '8222'], strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur les autres produits énergétiques"), 'others', ['XA', '8105'], ['YA', '8115'], NULL, strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur le gazole non routier agricole"), NULL, NULL, NULL, ['ZB', '8125'], strong: TRUE);

		return $h;

	}

	/**
	 * Ligne TOTAL du cadre des accises : les formules affichées suivent l'ordre des lignes.
	 */
	protected function getExciseTotals(): string {

		return $this->exciseTotalLine([
			['X4', ['X1', 'X2', 'X3', 'M1', 'M2', 'M3', 'XA'], 'X5'],
			['Y4', ['Y1', 'Y2', 'Y3', 'M4', 'M5', 'M6', 'YA'], 'Y5'],
			['Z4', ['Z1', 'Z2', 'Z3', 'M7', 'M8', 'M9', 'ZB'], 'Z5'],
		]);

	}

	/**
	 * Détermination du montant à payer, des crédits de TVA et des crédits d'accise.
	 */
	protected function getSummary(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title"></th>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="7">';
					$h .= s("Détermination du montant à payer et/ou des crédits de TVA et/ou des crédits d'accise sur les énergies");
					$h .= ' <span class="vat-not-auto">'.s("Cette section est à remplir manuellement");
				$h .= '</th>';
			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("26").'</td>';
				$h .= '<td>'.s("Remboursement de crédit de TVA demandé sur formulaire n°3519").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8002").'</td>';
				$h .= '<td class="vat-cerfa-input" data-wrapper="8002">'.$this->form->number('8002', $this->data['8002'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-number">'.s("X5").'</td>';
				$h .= '<td>'.s("Crédit d’accise sur les énergies des consommateurs imputé sur la TVA (report de la ligne X4)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8103").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8103', $this->data['8103'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("AA").'</td>';
				$h .= '<td>'.s("Crédit de TVA transféré à la société tête de groupe sur la déclaration récapitulative 3310 CA3G").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8005").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8005', $this->data['8005'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("28").'</td>';
				$h .= '<td>'.s("TVA nette due (ligne TD – ligne X5)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8901").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8901', $this->data['8901'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("27").'</td>';
				$h .= '<td>'.s("Crédit de TVA à reporter (ligne 25 – ligne 26) (Cette somme est à reporter ligne 22 de la prochaine déclaration)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8003").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8003', $this->data['8003'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("29").'</td>';
				$h .= '<td>'.s("Taxes assimilées calculées sur l’annexe n° 3310 A").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("9979").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('9979', $this->data['9979'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("Y5").'</td>';
				$h .= '<td>'.s("Remboursement de reliquat d’accise sur les énergies demandé par les consommateurs (report de la ligne Y4)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8113").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8113', $this->data['8113'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("Z5").'</td>';
				$h .= '<td>'.s("Total de l’accise sur les énergies dû par les consommateurs (report de la ligne Z4)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8123").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8123', $this->data['8123'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("Y6").'</td>';
				$h .= '<td>'.s("Remboursement de reliquat d’accise sur les énergies demandé par les consommateurs, transféré à la société tête de groupe sur la déclaration récapitulative 3310-CA3G (report de la ligne Y4)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8114").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8114', $this->data['8114'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("AB").'</td>';
				$h .= '<td>'.s("Total à payer acquitté par la société tête de groupe sur la déclaration récapitulative 3310- CA3G (lignes 28 + 29 + Z5)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("9991").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('9991', $this->data['9991'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td colspan="4"></td>';
				$h .= '<td class="vat-cerfa-number">'.s("32").'</td>';
				$h .= '<td>'.s("Total à payer (lignes 28 + 29 + Z5 – AB)").'<br /><small>'.s("(N’oubliez pas d’effectuer le règlement correspondant)").'</small></td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("9992").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('9992', $this->data['9992'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td colspan="8" class="text-center">'.s("Attention ! Une situation de TVA créditrice (ligne 25 servie) ne dispense pas du paiement des taxes assimilées déclarées ligne 29 et de l’accise sur les énergies déclarée ligne Z5.").'</td>';

			$h .= '</tr>';

		$h .= '</table>';

		$h .= $this->getRefundAction('8002');

		return $h;

	}

	/**
	 * Annexe 3310-A, lignes 47 à 56B : publicité, provisions, réductions de capital et infrastructures de transport.
	 */
	protected function getAnnexHeader(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<th class="vat-cerfa-chapter-title"></th>';
		$h .= '<th class="vat-cerfa-chapter-title" colspan="7">';
			$h .= s("TAXES ASSIMILÉES");
		$h .= '</th>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<th class="vat-cerfa-chapter-title"></th>';
		$h .= '<th class="vat-cerfa-chapter-title" colspan="7">';
			$h .= s("DÉCOMPTE DES TAXES ASSIMILÉES");
			$h .= ' <span class="vat-not-auto">'.s("Cette section est à remplir manuellement");
		$h .= '</th>';
			$h .= '</tr>';

			$h .= $this->getAnnexPrintedAdvertising();

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("48").'</td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe sur la cession de droits d’exploitation audiovisuelle des manifestations sportives au taux de 5 % (CIBS, art. L455-28)");
		$h .= '</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4215-base', $this->data['4215-base'] ?? 0, ['data-rate' => 5] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4215").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4215', $this->data['4215'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("49").'</td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe sur les excédents de provision des entreprises d’assurances de dommages (CGI, art. 235 ter X)");
		$h .= '</td>';
		$h .= '<td></td>';
		$h .= '<td></td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4238").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4238', $this->data['4238'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';


			$h .= $this->line('50', s("Taxe sur le chiffre d’affaires des exploitants agricoles (CGI, art. 302 bis MB) (cumul de la partie variable et de la partie forfaitaire) "), '4220', labelColspan: 4);

			$h .= $this->getAnnexCapitalReduction();

			$h .= $this->basedLine('55', s("Taxe sur la distance parcourue sur le réseau autoroutier concédé (CIBS, art. L421-175)"), '4207', s("Nombre de kilomètres"), labelColspan: 2, baseField: '4207-number');

			$h .= $this->getAnnexInfrastructure();

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= s("Taxe sur les vidéogrammes (CIBS, art. L452-28)");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("58A").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- au taux de 1,8025 % ").'</span>';
		$h .= '</td>';
		$h .= '<td rowspan="2" class="pl-1">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4330-base', $this->data['4330-base'] ?? 0, ['data-rate' => 1.8025] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4330").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4330', $this->data['4330'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("58B").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- au taux de 15 % ").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4331-base', $this->data['4331-base'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4331").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4331', $this->data['4331'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= $this->getAnnexPhonogramsLabel();
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("58C").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- à titre onéreux").'</span>';
		$h .= '</td>';
		$h .= '<td rowspan="2" class="pl-1">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4332-base', $this->data['4332-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4332").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4332', $this->data['4332'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("58D").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- à titre gratuit").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4333-base', $this->data['4333-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4333").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4333', $this->data['4333'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->getAnnexOnDemand();

		return $h;

	}

	/**
	 * Intitulé du groupe des lignes 58C et 58D, que le millésime 2026 renomme.
	 */
	protected function getAnnexPhonogramsLabel(): string {

		return s("Taxe sur la mise à disposition de phonogrammes musicaux et de vidéomusiques (CGI, art. 1609 sexdecies C)");

	}

	/**
	 * Annexe 3310-A, lignes 58A à 62 : vidéogrammes, contenus audiovisuels et rente infra-marginale.
	 */
	protected function getAnnexAudiovisual(): string {

		$h = '';

			$h .= $this->getAnnexOnDemandAdvertising();
			$h .= $this->line('61', s("Taxe due par les employeurs de main-d’œuvre étrangère (CESEDA, art. L436-10) "), '4314', labelColspan: 4);

			$h .= '<tr>';
			$h .= $this->getAnnexInfraMarginal();


		return $h;

	}

	/**
	 * Annexe 3310-A, lignes 64 à 90A : actes d'huissier, redevances sanitaires et produits phytopharmaceutiques.
	 */
	protected function getAnnexServices(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("64").'</td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe sur les actes des huissiers de justice (CGI, art. 302 bis Y) (14,89 € par acte accompli à compter du 1er janvier 2017)");
		$h .= '</td>';
		$h .= '<td>'.s("Nombre d’actes").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4206-number', $this->data['4206-number'] ?? 0, ['data-fixed-price' => 14.89] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4206").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4206', $this->data['4206'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->getAnnexElectronicCommunications();

			$h .= $this->getAnnexCorsica();

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("68").'</td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe pour le développement de la formation professionnelle dans les métiers de la réparation de l’automobile, du cycle et du motocycle (CGI, art. 1609 sexvicies) au taux de 0,75 %");
		$h .= '</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4217-base', $this->data['4217-base'] ?? 0, ['data-rate' => 0.75] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4217").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4217', $this->data['4217'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->line('69', s("Taxe sur les ordres annulés dans le cadre d’opérations à haute fréquence (CGI, art. 235 ter ZD bis)"), '4239', labelColspan: 4);

			$h .= $this->line('70', s("Taxe spéciale due en cas de non-respect de l’engagement de conserver pendant 5 ans les parts de FCPR ou FCPI (article 209-0 A du CGI)"), '4326', labelColspan: 4);

			$h .= $this->getAnnexElectricityNetworks();

			$h .= $this->line('80', s("Imposition forfaitaire sur les pylônes (CGI, art. 1519 A)"), '4243', labelColspan: 4);

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe sur les éoliennes maritimes sur le domaine public maritime (DPM) (CGI, art. 1519 B)");
		$h .= '</td>';
		$h .= '<td class="font-sm text-center">'.s("Nom du Parc éolien en DPM").'</td>';
		$h .= '<td class="font-sm text-center">'.s("Montant dû").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			for($i = 0; $i < static::WIND_FARM_ROWS; $i++) {

		$h .= '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td colspan="2"></td>';
			$h .= $this->indexedText('4244-label', $i);
			$h .= $this->indexedInput('4244-amount', $i);
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

			}

			$h .= $this->line('81', s("Total de la taxe sur les éoliennes maritimes en DPM"), '4244', labelColspan: 4);

			$h .= $this->getAnnexStructuredProductsFund();

			$h .= $this->line('84A', s("Redevance sanitaire d’abattage (CGI, art. 302 bis N à 302 bis R)"), '4253', labelColspan: 4);

			$h .= $this->line('84B', s("Redevance sanitaire de découpage (CGI, art. 302 bis S à 302 bis W)"), '4254', labelColspan: 4);

			$h .= $this->line('85', s("Redevance sanitaire pour le contrôle de certaines substances et de leurs résidus (CGI, art. 302 bis WC)"), '4247', labelColspan: 4);

			$h .= $this->line('86', s("Redevance sanitaire de première mise sur le marché des produits de la pêche ou de l’aquaculture (CGI, art. 302 bis WA)"), '4248', labelColspan: 4);

			$h .= $this->basedLine('87', s("Redevance sanitaire de transformation des produits de la pêche ou de l’aquaculture (CGI, art. 302 bis WB)"), '4249', s("Nombre de tonnes"), labelColspan: 2, baseField: '4249-number');

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("88").'</td>';
		$h .= '<td colspan="2">';
			$h .= s("Redevance pour agrément des établissements du secteur de l’alimentation animale (CGI, art. 302 bis WD à WG) (125 € par établissement)");
		$h .= '</td>';
		$h .= '<td>'.s("Nombre d’établissements").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4250-number', $this->data['4250-number'] ?? 0, ['data-fixed-price' => 125] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4250").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4250', $this->data['4250'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= s("Redevance phytosanitaire à la circulation intracommunautaire et à l’exportation (Code rural et de la pêche maritime, art. L 251-17-1)");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("89").'</td>';
		$h .= '<td colspan="4">';
			$h .= '<span class="ml-2">'.s("– à la circulation intracommunautaire (PPE) (Code rural et de la pêche maritime, art. L 251-17-1)").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4273").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4273', $this->data['4273'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("90").'</td>';
		$h .= '<td colspan="4">';
			$h .= '<span class="ml-2">'.s("– à l’exportation (Code rural et de la pêche maritime, art. L 251-17-1)").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4274").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4274', $this->data['4274'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="5">';
			$h .= s("Taxe sur les produits phytopharmaceutiques (Code rural et de la pêche maritime, art. L 253-8-2)");
		$h .= '</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("– au taux de 0,9 %").'</span>';
		$h .= '</td>';
		$h .= '<td>'.s("Base imposable a").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321-a', $this->data['4321-a'] ?? 0, ['data-rate' => 0.9] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("– au taux de 0,1 %").'</span>';
		$h .= '</td>';
		$h .= '<td>'.s("Base imposable b").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321-b', $this->data['4321-b'] ?? 0, ['data-rate' => 0.1] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("90A").'</td>';
		$h .= '<td colspan="4" class="text-end">';
			$h .= s("Total de la taxe sur les produits phytopharmaceutiques due (a x 0,9 % + b x 0,1 %)");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4321").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321', $this->data['4321'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= s("Taxe forfaitaire sur les ventes de métaux précieux au taux de 11 % (CGI, art. 150 VI à VM)");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';


		return $h;

	}

	/**
	 * Annexe 3310-A, lignes 91 à 113 : métaux précieux, paris et jeux.
	 */
	protected function getAnnexGames(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("91").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("– sur les ventes de métaux précieux au taux de 11 %").'</span>';
		$h .= '</td>';
		$h .= '<td rowspan="2">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4268-base', $this->data['4268-base'] ?? 0, ['data-rate' => 11] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4268").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4268', $this->data['4268'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("92").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- sur les ventes de bijoux, objets d’art, de collection ou d’antiquité au taux de 6 %").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4270-base', $this->data['4270-base'] ?? 0, ['data-rate' => 6] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4270").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4270', $this->data['4270'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= s("Contribution pour le remboursement de la dette sociale (CRDS) (CGI, art. 1600-0 I) au taux de 0,5 %");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("93").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- sur les ventes de métaux précieux au taux de 0,5 %").'</span>';
		$h .= '</td>';
		$h .= '<td rowspan="2">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4269-base', $this->data['4269-base'] ?? 0, ['data-rate' => 0.5] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4269").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4269', $this->data['4269'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("94").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- sur les ventes de bijoux, objets d’art, de collection ou d’antiquité (CGI, art. 1600-0 I)").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4271-base', $this->data['4271-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4271").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4271', $this->data['4271'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->line('95', s("Contribution forfaitaire pour alimentation du fonds commun des accidents du travail agricole (CGI, art. 1622)"), '4272', labelColspan: 4);

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">'.s("Prélèvement sur les paris hippiques").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("96").'</td>';
		$h .= '<td colspan="2">'.s("- au profit de l’État au taux de 20,2 % (CGI, art. 302 bis ZG)").'</td>';
		$h .= '<td rowspan="3">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4256-base', $this->data['4256-base'] ?? 0, ['data-rate' => 20.2] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4256").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4256', $this->data['4256'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("97").'</td>';
		$h .= '<td colspan="2">'.s("- au profit des organismes de sécurité sociale (CSS, art. L137-20)").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4259-base', $this->data['4259-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4259").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4259', $this->data['4259'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("98").'</td>';
		$h .= '<td colspan="2">'.s("- engagés depuis l’étranger sur des courses françaises (CGI, art. 302 bis ZO)").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4255-base', $this->data['4255-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4255").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4255', $this->data['4255'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("98A").'</td>';
		$h .= '<td colspan="2"><b>'.s("Prélèvement sur les paris hippiques portant sur des épreuves passées au taux de 20,2 % (CGI, art. 302 bis ZG II)").'</b></td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4336-base', $this->data['4336-base'] ?? 0, ['data-rate' => 20.2] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4336").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4336', $this->data['4336'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">'.s("Redevance due par les opérateurs agréés de paris hippiques en ligne").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("99").'</td>';
		$h .= '<td colspan="4"><span class="ml-2">'.s("- Enjeux relatifs aux courses de trot (CGI, art. 1609 tertricies) (cf. notice pour les taux applicables").'</span></td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4266").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4266', $this->data['4266'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("100").'</td>';
		$h .= '<td colspan="4"><span class="ml-2">'.s("- Enjeux relatifs aux courses de galop (CGI, art. 1609 tertricies) (cf. notice pour les taux applicables)").'</span></td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4267").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4267', $this->data['4267'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">'.s("Prélèvements sur les paris sportifs en ligne").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("101A").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit de l’État (CGI, art. 302 bis ZH) au taux de 33,7 %").'</span></td>';
		$h .= '<td rowspan="3">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4309-base', $this->data['4309-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4309").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4309', $this->data['4309'] ?? 0, ['data-rate' => 33.7] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("102A").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit des organismes de sécurité sociale (CSS, art. L137-21) (cf. notice pour les taux applicables)").'</span></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4310-base', $this->data['4310-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4310").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4310', $this->data['4310'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("103A").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit de l’agence nationale du sport (ANS) (CGI, art. 1609 tricies) au taux de 10,6 % ").'</span></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4311-base', $this->data['4311-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4311").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4311', $this->data['4311'] ?? 0, ['data-rate' => 6] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">'.s("Prélèvements sur les paris sportifs commercialisés en réseau physique de distribution").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("101B").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit de l’État (CGI, art. 302 bis ZH) au taux de 27,9 %").'</span></td>';
		$h .= '<td rowspan="3">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4306-base', $this->data['4306-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4306").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4306', $this->data['4306'] ?? 0, ['data-rate' => 27.9] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("102B").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit des organismes de sécurité sociale (CSS, art. L137-21) (cf. notice pour les taux applicables) ").'</span></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4307-base', $this->data['4307-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4307").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4307', $this->data['4307'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("103B").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit de l’agence nationale du sport (ANS) (CGI, art. 1609 tricies) au taux de 6,6 %").'</span></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4308-base', $this->data['4308-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4308").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4308', $this->data['4308'] ?? 0, ['data-rate' => 6.6] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">'.s("Prélèvements sur les jeux de cercle en ligne").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("104").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit de l’État (CGI, art. 302 bis ZI) au taux de 1,8 %").'</span></td>';
		$h .= '<td rowspan="2">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4258-base', $this->data['4258-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4258").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4258', $this->data['4258'] ?? 0, ['data-rate' => 1.8] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("105").'</td>';
		$h .= '<td colspan="2"><span class="ml-2">'.s("- au profit des organismes de sécurité sociale (CSS, art. L137-22) (cf. notice pour les taux applicables) ").'</span></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4261-base', $this->data['4261-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4261").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4261', $this->data['4261'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("107A").'</td>';
		$h .= '<td colspan="2">'.s("Prélèvement au profit de l’agence nationale du sport (ANS) sur les jeux commercialisés par la Française des jeux (CGI, art. 1609 novovicies) au taux de 5,1 % ").'</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4312-base', $this->data['4312-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4312").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4312', $this->data['4312'] ?? 0, ['data-rate' => 5.1] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->basedLine('107B', s("Prélèvement progressif dû par les clubs de jeux (II de l'article 34 de la loi n°2017-1775 du 28 décembre 2017 de finances rectificative pour 2017)"), '4290', s("Base imposable"), labelColspan: 2);

			$h .= $this->line('107C', s("Sommes constatées par les clubs de jeux au titre des \"orphelins\" (arrêté du 23 février 2021 relatif aux modalités de déclaration et d’encaissement des sommes qualifiées d’orphelins versées par les clubs de jeux"), '4304', labelColspan: 4);

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("107D").'</td>';
		$h .= '<td colspan="2"><b>'.s("Contribution sur les publicités et actions promotionnelles due par les opérateurs de jeux et paris (CSS, art. L137-27), au taux de 15 %").'</b></td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4337-base', $this->data['4337-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4337").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4337', $this->data['4337'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->getAnnexGamblingSocialContributions();


		return $h;

	}

	/**
	 * Annexe 3310-A, lignes 115 à 133 : véhicules, boissons, eaux minérales et services numériques.
	 */
	protected function getAnnexVehicles(): string {

		$h = '';

			$h .= $this->getAnnexMotorwayRevenue();

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= s("Taxe annuelle sur les véhicules lourds de transport de marchandises (CIBS, art. L421-94)");
			$h .= '<table class="no-border-bottom">';
				$h .= '<tr>';
					$h .= '<td></td>';
					$h .= '<td></td>';
					$h .= '<td>'.s("Nombre de véhicules ").'</td>';
					$h .= '<td>'.s("dont nombre de véhicules rail-route").'</td>';
					$h .= '<td colspan="2">'.s("Montant de la taxe").'</td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td rowspan="2">'.s("1-Véhicules à moteur isolés").'</td>';
					$h .= '<td>'.s("PTAC inférieur à 27 t ").'</td>';

					$h .= '<td>'.$this->form->number('4303-1a-number', $this->data['4303-1a-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.$this->form->number('4303-1a-sub-number', $this->data['4303-1a-sub-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.s("1a").'</td>';
					$h .= '<td>'.$this->form->number('4303-1a-tax', $this->data['4303-1a-tax'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td>'.s("PTAC supérieur ou égal à 27 t").'</td>';
					$h .= '<td>'.$this->form->number('4303-1b-number', $this->data['4303-1b-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.$this->form->number('4303-1b-sub-number', $this->data['4303-1b-sub-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.s("1b").'</td>';
					$h .= '<td>'.$this->form->number('4303-1b-tax', $this->data['4303-1b-tax'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td rowspan="2">'.s("2-Ensembles articulés constitués d’un tracteur et d’une ou plusieurs semi-remorques").'</td>';
					$h .= '<td>'.s("PTAC inférieur à 39 t").'</td>';
					$h .= '<td>'.$this->form->number('4303-2a-number', $this->data['4303-2a-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.$this->form->number('4303-2a-sub-number', $this->data['4303-2a-sub-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.s("2a").'</td>';
					$h .= '<td>'.$this->form->number('4303-2a-tax', $this->data['4303-2a-tax'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td>'.s("PTAC supérieur ou égal à 39 t").'</td>';
					$h .= '<td>'.$this->form->number('4303-2b-number', $this->data['4303-2b-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.$this->form->number('4303-2b-sub-number', $this->data['4303-2b-sub-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.s("2b").'</td>';
					$h .= '<td>'.$this->form->number('4303-2b-tax', $this->data['4303-2b-tax'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td colspan="2">'.s("3-Remorques de la catégorie O4").'</td>';
					$h .= '<td>'.$this->form->number('4303-3-number', $this->data['4303-3-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.$this->form->number('4303-3-sub-number', $this->data['4303-3-sub-number'] ?? 0, $this->attributes).'</td>';
					$h .= '<td>'.s("3").'</td>';
					$h .= '<td>'.$this->form->number('4303-3-tax', $this->data['4303-3-tax'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
			$h .= '</table>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("116").'</td>';
		$h .= '<td colspan="4" class="text-end">'.s("Total de la taxe annuelle sur les véhicules lourds de transport de marchandises due (1a + 1b + 2a + 2b + 3)").'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4303").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303', $this->data['4303'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("117").'</td>';
		$h .= '<td colspan="4">'.s("Taxe annuelle sur les émissions de dioxyde de carbone des véhicules de tourisme (CIBS, a du 1° de l’art. L421-
94). Une fiche d’aide au calcul (formulaire n°2857-FC-SD) et sa notice sont disponibles sur impots.gouv.fr").'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4323").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4323', $this->data['4323'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3">'.s("Nombre de véhicules relevant du nouveau dispositif d’immatriculation (depuis le 1er mars 2020)").'</td>';
		$h .= '<td>'.$this->form->number('4323-1', $this->data['4323-1'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3">'.s("Nombre de véhicules ne relevant pas du nouveau dispositif d’immatriculation: (réception européenne, dont la première mise en circulation est intervenue à compter du 1er juin 2004 et non utilisés par le redevable avant le 1er janvier 2006)").'</td>';
		$h .= '<td>'.$this->form->number('4323-2', $this->data['4323-2'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3">'.s("Nombre d’autres véhicules soumis à la taxe").'</td>';
		$h .= '<td>'.$this->form->number('4323-3', $this->data['4323-3'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3">'.s("Nombre de véhicules exonérés dont la source d’énergie est l’électricité, l’hydrogène ou une combinaison des deux").'</td>';
		$h .= '<td>'.$this->form->number('4323-4', $this->data['4323-4'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3">'.s("Nombre des autres véhicules exonérés").'</td>';
		$h .= '<td>'.$this->form->number('4323-5', $this->data['4323-5'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= $this->line('118', s("Taxe annuelle sur les émissions de polluants atmosphériques des véhicules de tourisme (CIBS, b du 1° de l’art. L421-94). Une fiche d’aide au calcul (formulaire n°2858-FC-SD) et sa notice sont disponibles sur impots.gouv.fr"), '4313', labelColspan: 4);

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3">'.s("Nombre de véhicules exonérés").'</td>';
		$h .= '<td>'.$this->form->number('4313-number', $this->data['4313-number'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= $this->getAnnexIncentiveVehicles();

			$h .= $this->getAnnexHydrocarbons();

			$h .= $this->basedLine('124', s("Contribution sur les boissons non alcooliques contenant des sucres ajoutés (CGI, art.1613 ter)"), '4294', s("Nombre d’hectolitres"), labelColspan: 2, baseField: '4294-number');

			$h .= $this->getAnnexSoftDrinks();
			$h .= $this->basedLine('126', s("Contribution sur les boissons non alcooliques contenant des édulcorants de synthèse (CGI, art. 1613 quater II 2°),"), '4295', s("Nombre d’hectolitres"), labelColspan: 2, baseField: '4295-number');

			$h .= $this->getAnnexMineralWaters();

			$h .= $this->getAnnexTransportPlatforms();

			$h .= $this->getAnnexDigitalServices();

			$h .= '<tr class="vat-cerfa-total">';
		$h .= '<td colspan="5" class="text-end">'.s("<b>TOTAL DES LIGNES 47 À 133</b> (à reporter ligne 29 de la CA3)").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('total-3310A', $this->data['total-3310A'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Ligne 119 - taxe annuelle incitative sur les flottes. Le millésime 2025 ne demande que le
	 * montant ; les compteurs de flotte n'apparaissent qu'avec le 10960*36.
	 */
	protected function getAnnexIncentiveVehicles(): string {

		return $this->line('119', s("<b>Taxe annuelle incitative relative à l’acquisition de véhicules légers à faibles émissions pour les flottes comprenant au moins 100 véhicules (CIBS, 1°bis de l’art. L421-94).</b> Une fiche d’aide au calcul (formulaire n°2854-FC-SD) et sa notice n°2854-FC-NOT-SD sont disponibles sur impots.gouv.fr"), '4335', labelColspan: 4);

	}

	/**
	 * Annexe 3310-A. Ligne 47 - taxe sur certaines dépenses de publicité.
	 */
	protected function getAnnexPrintedAdvertising(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("47").'</td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe sur certaines dépenses de publicité au taux de 1 % (CGI, art 302 bis MA)");
		$h .= '</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4213-base', $this->data['4213-base'] ?? 0, ['data-rate' => 1] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4213").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4213', $this->data['4213'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 51 - taxe sur les réductions de capital.
	 */
	protected function getAnnexCapitalReduction(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("51").'</td>';
		$h .= '<td colspan="2"><b>';
			$h .= s("Taxe sur les réductions de capital consécutives au rachat par certaines sociétés de leurs propres actions (CGI, art. 235 ter XB), au taux de 8 %");
		$h .= '</b></td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4334-base', $this->data['4334-base'] ?? 0, ['data-rate' => 8] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4334").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4334', $this->data['4334'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Annexe 3310-A. Lignes 56 à 56B - taxe sur l'exploitation des infrastructures de transport de longue distance.
	 */
	protected function getAnnexInfrastructure(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4"><b>';
			$h .= s("Taxe sur l’exploitation des infrastructures de transport de longue distance (CIBS, art. L425-1 et suivants)");
		$h .= '</b></td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("56").'</td>';
		$h .= '<td colspan="4">';
			$h .= $this->boxes(s("Déclaration de la taxe due au titre de {value}", $this->lastYear), [
				[s("Base imposable"), '56-a', 'a'],
				[s("Montant de la taxe due (a x 4,6 %)"), '56-b', 'b'],
				[s("Acomptes payés en {value}", $this->year), '56-c', 'c'],
				[s("Excédent d'acompte (si b-c &lt; 0) (à reporter colonne b de la ligne 56A)"), '56-d', 'd'],
				[s("Solde restant dû (si b-c > 0) (à reporter colonne c de la ligne 56A)"), '56-e', 'e'],
			]);
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("56A").'</td>';
		$h .= '<td colspan="4">';
			$h .= $this->boxes(s("Acompte {value}", $this->year), [
				[s("Montant de l'acompte"), '56a-a', 'a'],
				[s("Excédent d’acompte {value} (colonne d de la ligne 56)", $this->lastYear), '56a-b', 'b'],
				[s("Solde restant dû au titre de la taxe {value} (colonne e de la ligne 56)", $this->lastYear), '56a-c', 'c'],
			]);
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4328").'</td>';
		$h .= '<td class="vat-cerfa-input">';
			$h .= s("Solde restant dû (a - b + c) si > 0");
			$h .= $this->form->number('4328', $this->data['4328'] ?? 0, $this->attributes);
		$h .= '</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("56B").'</td>';
		$h .= '<td colspan="4">';
			$h .= $this->boxes(s("Solde 2025 (uniquement pour les cessations d'activité ayant lieu en {value})", $this->year), [
				[s("Base imposable"), '56b-a', 'a'],
				[s("Montant de la taxe due (a x 4,6 %)"), '56b-b', 'b'],
				[s("Acomptes payés en {value}", $this->year), '56b-c', 'c'],
				[s("Excédent d'acompte (si b-c &lt; 0)"), '56b-d', 'd'],
			]);
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4329").'</td>';
		$h .= '<td class="vat-cerfa-input">';
			$h .= s("Solde restant dû (si b-c > 0)");
			$h .= $this->form->number('4329', $this->data['4329'] ?? 0, $this->attributes);
		$h .= '</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Annexe 3310-A. Lignes 59 et 60 - services de contenus audiovisuels à la demande.
	 */
	protected function getAnnexOnDemand(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= s("Taxe sur les services de contenus audiovisuels à la demande (CIBS, art. L453-25)");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("59").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- au taux de 5,15 %").'</span>';
		$h .= '</td>';
		$h .= '<td rowspan="2" class="pl-1">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4229-base', $this->data['4229-base'] ?? 0, ['data-rate' => 5.15] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4229").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4229', $this->data['4229'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("60").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- au taux de 15 %").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4228-base', $this->data['4228-base'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4228").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4228', $this->data['4228'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= s("Taxe sur la publicité diffusée au moyen de services de contenus audiovisuels à la demande (CIBS, art. L454-16)");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';


		return $h;

	}

	/**
	 * Annexe 3310-A. Lignes 60A et 60B - publicité diffusée sur ces mêmes services.
	 */
	protected function getAnnexOnDemandAdvertising(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("60A").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- au taux de 5,15 %").'</span>';
		$h .= '</td>';
		$h .= '<td rowspan="2" class="pl-1">'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4298-base', $this->data['4298-base'] ?? 0, ['data-rate' => 5.15] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4298").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4298', $this->data['4298'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("60B").'</td>';
		$h .= '<td colspan="2">';
			$h .= '<span class="ml-2">'.s("- au taux de 15 %").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4299-base', $this->data['4299-base'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4299").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4299', $this->data['4299'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';


		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 62 - contribution sur la rente infra-marginale de la production d'électricité.
	 */
	protected function getAnnexInfraMarginal(): string {

		$h = '';

		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4"><b>';
			$h .= s("Contribution sur la rente infra-marginale de la production d’électricité");
		$h .= '</b></td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("Solde de la <b>période 4 du 01/01/{value} au 31/12/{value} (P4)</b>", $this->lastYear);
		$h .= '</td>';
		$h .= '<td colspan="3" class="text-center">';
			$h .= s("Utilisation d’un forfait");
			// Pas util-action : la cellule prend la largeur minimale de son contenu, et
			// le passage à la ligne d'util-action la ramènerait à un seul bouton radio.
			$h .= '<div class="flex-justify-space-between">';
				$h .= $this->form->radio('p4-yes', 'yes', s("oui"));
				$h .= $this->form->radio('p4-no', 'no', s("non"));
			$h .= '</div>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("Technologie utilisée pour la production de l’électricité");
		$h .= '</td>';
		$h .= '<td class="text-center">';
			$h .= s("Quantité d'électricité produite sur la période 4 (en MWh)");
		$h .= '</td>';
		$h .= '<td class="text-center">';
			$h .= s("Report d'un montant négatif d'une période antérieure");
		$h .= '</td>';
		$h .= '<td class="text-center">';
			$h .= s("Marge forfaitaire sur la période 4 minorée du report le cas échéant");
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"><span style="visibility: hidden;">0000</span></td>'; // pour prendre l'espace tout de même
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("a.").' ';
			$h .= s("Nucléaire").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4a-quantity', $this->data['p4a-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4a-report', $this->data['p4a-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4a-margin', $this->data['p4a-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("b.").' ';
			$h .= s("Fioul et autres produits pétroliers").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4b-quantity', $this->data['p4b-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4b-report', $this->data['p4b-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4b-margin', $this->data['p4b-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("C.").' ';
			$h .= s("CCG gaz").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4c-quantity', $this->data['p4c-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4c-report', $this->data['p4c-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4c-margin', $this->data['p4c-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("d.").' ';
			$h .= s("Cogénération gaz").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4d-quantity', $this->data['p4d-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4d-report', $this->data['p4d-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4d-margin', $this->data['p4d-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("e.").' ';
			$h .= s("TAC gaz").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4e-quantity', $this->data['p4e-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4e-report', $this->data['p4e-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4e-margin', $this->data['p4e-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("f.").' ';
			$h .= s("Éolien terrestre").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4f-quantity', $this->data['p4f-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4f-report', $this->data['p4f-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4f-margin', $this->data['p4f-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("g.").' ';
			$h .= s("Éolien maritime").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4g-quantity', $this->data['p4g-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4g-report', $this->data['p4g-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4g-margin', $this->data['p4g-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("h.").' ';
			$h .= s("Solaire").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4h-quantity', $this->data['p4h-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4h-report', $this->data['p4h-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4h-margin', $this->data['p4h-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("i.").' ';
			$h .= s("Biogaz").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4i-quantity', $this->data['p4i-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4i-report', $this->data['p4i-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4i-margin', $this->data['p4i-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("j.").' ';
			$h .= s("Cogénération biogaz").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4j-quantity', $this->data['p4j-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4j-report', $this->data['p4j-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4j-margin', $this->data['p4j-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("k.").' ';
			$h .= s("Cogénération biomasse").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4k-quantity', $this->data['p4k-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4k-report', $this->data['p4k-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4k-margin', $this->data['p4k-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("l.").' ';
			$h .= s("Traitement thermique des déchets (y compris en cas de cogénération)").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4l-quantity', $this->data['p4l-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4l-report', $this->data['p4l-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4l-margin', $this->data['p4l-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("m.").' ';
			$h .= s("Hydraulique fil de l’eau").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4m-quantity', $this->data['p4m-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4m-report', $this->data['p4m-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4m-margin', $this->data['p4m-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("n.").' ';
			$h .= s("Gaz de mine").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4n-quantity', $this->data['p4n-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4n-report', $this->data['p4n-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4n-margin', $this->data['p4n-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("o.").' ';
			$h .= s("Géothermie").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4o-quantity', $this->data['p4o-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4o-report', $this->data['p4o-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4o-margin', $this->data['p4o-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("p.").' ';
			$h .= s("Centrales houlomotrices ou hydrocinétiques").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4p-quantity', $this->data['p4p-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4p-report', $this->data['p4p-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4p-margin', $this->data['p4p-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("q.").' ';
			$h .= s("Technologies diverses valorisées conjointement").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4q-quantity', $this->data['p4q-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4q-report', $this->data['p4q-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4q-margin', $this->data['p4q-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("r.").' ';
			$h .= s("Sommes déductibles au titre des redevances hydrauliques (dans la limite de 90 % du montant positif en ligne M)").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4r-quantity', $this->data['p4r-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4r-report', $this->data['p4r-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4r-margin', $this->data['p4r-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("s.").' ';
			$h .= s("Sommes déductibles au titre du service public de traitement des déchets (dans la limite de 90 % du montant des déchets en ligne L)").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4s-quantity', $this->data['p4s-quantity'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4s-report', $this->data['p4s-report'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4s-margin', $this->data['p4s-margin'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3" class="text-end"><b>';
			$h .= s("Total pour la période 4 (total des marges ≥ 0 uniquement)");
		$h .= '</b></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-total', $this->data['p4-total'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3" class="text-end"><b>';
			$h .= s("Acompte {value}", $this->lastYear);
		$h .= '</b></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-deposit', $this->data['p4-deposit'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3" class="text-end"><b>';
			$h .= s("Régularisation au titre d’une période antérieure");
		$h .= '</b></td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-regul', $this->data['p4-regul'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="2" class="text-end">'.s("<b>Montant de la contribution sur la rente infra-marginale de la production d’électricité due
		au titre de P4 </b>(Total période 4 – Acompte {value} +/- Régularisation au titre d’une période antérieure)", $this->lastYear).'</td>';
		$h .= '<td class="text-end">'.s("A").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-contribution', $this->data['p4-contribution'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= $this->line('62', s("Total de la contribution sur la rente infra-marginale de la production d’électricité due (report de A si > 0 ) "), '4315', labelColspan: 4);

		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 65 - taxe sur les services de communications électroniques.
	 */
	protected function getAnnexElectronicCommunications(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">';
			$h .= '<b>'.s("Taxe sur les services de communication électronique (CIBS, art. L453-1 et suivants), au taux de 1,3 %").'</b>';
			$h .= '<table class="no-border-bottom">';
				$h .= '<tr>';
					$h .= '<td>'.s("Somme des contreparties des services taxables, au sens de l’art. L453-9 du CIBS (a)").'</td>';
					$h .= '<td>'.s("Dotations aux amortissements déductibles (b)").'</td>';
					$h .= '<td>'.s("Base imposable (c) (fraction de (a-b) > 5 millions d’euros)").'</td>';
				$h .= '</tr>';
				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('65-a', $this->data['65-a'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('65-b', $this->data['65-b'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('65-c', $this->data['65-c'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
			$h .= '</table>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("65").'</td>';
		$h .= '<td colspan="4" class="text-end">';
			$h .= '<b>'.s("Montant de la taxe due (c x 1,3 %) ").'</b>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4226").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4226', $this->data['4226'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Annexe 3310-A. Lignes 66 et 67 - embarquements et débarquements de passagers en Corse.
	 */
	protected function getAnnexCorsica(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="3">';
			$h .= s("Taxes sur les embarquements ou débarquements (<b>aériens et maritimes</b>) de passagers en Corse");
		$h .= '</td>';
		$h .= '<td>'.s("Nombre de passagers").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("66").'</td>';
		$h .= '<td colspan="3">';
			$h .= '<span class="ml-2">'.s("- Taxe sur le transport aérien de passagers – Majoration en Corse (CIBS, art. L422-13 et L422-29)").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4324-number', $this->data['4324-number'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4324").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4324', $this->data['4324'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("67").'</td>';
		$h .= '<td colspan="3">';
			$h .= '<span class="ml-2">'.s("- Taxe sur le transport maritime de passagers dans certains territoires côtiers – Embarquement ou débarquement en Corse (CIBS, art. L423-57 et suivants)").'</span>';
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4325-number', $this->data['4325-number'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4325").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4325', $this->data['4325'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 83 - fonds de soutien aux collectivités ayant contracté des produits structurés.
	 */
	protected function getAnnexStructuredProductsFund(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("83").'</td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe pour le financement du fonds de soutien aux collectivités territoriales ayant contracté des produits structurés (CGI, art. 235 ter ZE bis) au taux de 0,0642 % jusqu’en 2025");
		$h .= '</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4252-base', $this->data['4252-base'] ?? 0, ['data-rate' => 0.0642] + $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4252").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4252', $this->data['4252'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Annexe 3310-A. Lignes 111 à 113 - CSG et CRDS sur les jeux.
	 */
	protected function getAnnexGamblingSocialContributions(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="4">'.s("Contribution sociale généralisée (CGCT, art. L2333-57, CSS, III de l’art. L136-7-1)").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("111").'</td>';
		$h .= '<td colspan="2">'.s("* sur une fraction égale à 68 % du produit brut des jeux des machines à sous au taux de 11,2 %").'</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4283-base', $this->data['4283-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4283").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4283', $this->data['4283'] ?? 0, ['data-rate' => 11.2] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("112").'</td>';
		$h .= '<td colspan="2">'.s("* sur le montant des gains des machines à sous d’un montant supérieur ou égal à 1 500 € réglés aux joueurs par le caissier sous forme de bons de paiement manuels au taux de 13,7 %").'</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4284-base', $this->data['4284-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4284").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4284', $this->data['4284'] ?? 0, ['data-rate' => 13.7] + $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("113").'</td>';
		$h .= '<td colspan="2">'.s("Contribution pour le remboursement de la dette sociale (CRDS) portant sur le montant du produit total des jeux au taux de 3 % (CGCT, art. L2333-57, articles 18-III et 19 de l’ordonnance n° 96-50 du 24 janvier 1996)").'</td>';
		$h .= '<td>'.s("Base imposable").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4285-base', $this->data['4285-base'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4285").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4285', $this->data['4285'] ?? 0, ['data-rate' => 3] + $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 115 - taxe sur les recettes du réseau autoroutier concédé.
	 */
	protected function getAnnexMotorwayRevenue(): string {

		$h = '';

			$h .= $this->basedLine('115', s("Taxe sur les recettes de l’exploitation du réseau autoroutier concédé (CIBS, art. L421-181)"), '4277', s("Base imposable"), labelColspan: 2);

		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 121 - taxe sur l'exploration d'hydrocarbures, ventilée par collectivité.
	 */
	protected function getAnnexHydrocarbons(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="2">';
			$h .= s("Taxe sur l’exploration d’hydrocarbures calculée selon le barème fixé à l’article 1590 du CGI et perçue au profit des collectivités territoriales");
		$h .= '</td>';
		$h .= '<td class="font-sm text-center">'.s("Base INSEE de la collectivité").'</td>';
		$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			for($i = 0; $i < static::HYDROCARBON_ROWS; $i++) {

		$h .= '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td colspan="2">';
				$h .= '<span class="ml-1">';
					$h .= s("– Droits pour le département ou la collectivité territoriale :");
				$h .= '</span>';
			$h .= '</td>';
			$h .= $this->indexedText('4291-code', $i);
			$h .= $this->indexedInput('4291-amount', $i);
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

			}

			$h .= $this->line('121', s("Montant total de la taxe sur l’exploration d’hydrocarbures "), '4291', labelColspan: 4);

		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 125 - contribution sur les boissons non alcooliques.
	 */
	protected function getAnnexSoftDrinks(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("125").'</td>';
		// Le formulaire n'imprime pas ce tarif : on l'annonce d'après le millésime rendu, sans quoi
		// l'écran afficherait un tarif et le total en appliquerait un autre
		$h .= '<td colspan="2">'.s("Contribution sur les boissons non alcooliques (CGI, art. 1613 quater II 1°), {value} € / hL", \util\TextUi::number($this->getLibClass()::NON_ALCOHOLIC_BEVERAGE_PRICE)).'</td>';
		$h .= '<td>'.s("Nombre d’hectolitres").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4296-number', $this->data['4296-number'] ?? 0, $this->attributes).'</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4296").'</td>';
		$h .= '<td class="vat-cerfa-input">'.$this->form->number('4296', $this->data['4296'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';


		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 128 - contribution sur les eaux minérales, ventilée par commune.
	 */
	protected function getAnnexMineralWaters(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td>';
			$h .= s("Contribution sur les eaux minérales naturelles (CGI, art. 1582) ");
		$h .= '</td>';
		$h .= '<td class="font-sm text-center">'.s("Code INSEE de la commune").'</td>';
		$h .= '<td class="font-sm text-center">'.s("Nombre d'hectolitres").'</td>';
		$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
		$h .= '<td class="vat-cerfa-identifier"></td>';
		$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			for($i = 0; $i < static::MINERAL_WATER_ROWS; $i++) {

		$h .= '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td>';
				$h .= '<span class="ml-1">';
					$h .= s("– Droits pour la commune :");
				$h .= '</span>';
			$h .= '</td>';
			$h .= $this->indexedText('4293-code', $i);
			$h .= $this->indexedInput('4293-quantity', $i);
			$h .= $this->indexedInput('4293-amount', $i);
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

			}

			$h .= $this->getAnnexSugarProducts();

			$h .= $this->line('128', s("Montant total de la contribution sur les eaux minérales"), '4293', labelColspan: 4);

		return $h;

	}

	/**
	 * Annexe 3310-A. Ligne 76 - contribution des gestionnaires de réseaux publics d'électricité.
	 */
	protected function getAnnexElectricityNetworks(): string {

		return $this->line('76', s("Contribution due par les gestionnaires des réseaux publics d’électricité (CGCT, art. L 2224-31 I bis)"), '4236', labelColspan: 4);

	}

	/**
	 * Annexe 3310-A. Lignes 127 et 127B, que le formulaire imprime entre les communes de la ligne 128 et son total.
	 */
	protected function getAnnexSugarProducts(): string {

		return '';

	}

	/**
	 * Annexe 3310-A. Ligne 129 - taxe sur la mise en relation par voie électronique.
	 */
	protected function getAnnexTransportPlatforms(): string {

		$h = '';

			$h .= $this->basedLine('129', s("Taxe sur les exploitants de plateformes de mise en relation par voie électronique en vue de fournir certaines prestations de transport (CGI, art. 300 bis)"), '4322', s("Base imposable"), labelColspan: 2);

		return $h;

	}

	/**
	 * Annexe 3310-A. Lignes 131 et 133 - taxe sur certains services numériques.
	 */
	protected function getAnnexDigitalServices(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number"></td>';
		$h .= '<td colspan="6">'.s("Taxe sur certains services numériques (TSN) (CIBS, art. L453-45 et L453-82)").'</td>';
			$h .= '</tr>';

			$h .= $this->getAnnexDigitalServicesBalance();
			$h .= $this->getAnnexDigitalServicesTurnover();
			$h .= $this->getAnnexDigitalServicesGroup();
			$h .= $this->getAnnexDigitalServicesDeposit();

		return $h;

	}

	/**
	 * Ligne 131 - chiffre d'affaires mondial déclaré, ventilé par service taxable.
	 *
	 * Purement déclaratif : ces cases n'entrent dans aucun total. Le millésime décide de leur
	 * ventilation, d'où sa propre méthode.
	 */
	protected function getAnnexDigitalServicesTurnover(): string {

		$columns = [
			s("Mise en relation") => '4301-relation',
			s("Publicité") => '4301-advertising',
			s("Total") => '4301-turnover',
		];

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number" rowspan="2"></td>';
			$h .= '<td rowspan="2">'.s("Chiffre d’affaires mondial relatif aux services numériques taxables réalisés en {value}", $this->lastYear).'</td>';
			foreach(array_keys($columns) as $label) {
				$h .= '<td class="text-center">'.$label.'</td>';
			}
			$h .= '<td rowspan="2" class="vat-cerfa-identifier"></td>';
			$h .= '<td rowspan="2" class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		$h .= '<tr>';
			foreach($columns as $field) {
				$h .= '<td>'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes + ['style' => 'margin: auto;']).'</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 131 - tableau réservé à la société tête de groupe TSN.
	 */
	protected function getAnnexDigitalServicesGroup(): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number" rowspan="3"></td>';
			$h .= '<td colspan="4" class="text-center">';
				$h .= '<b>'.s("Tableau à compléter uniquement par la société désignée comme « tête de groupe – TSN » (voir notice)").'</b>';
			$h .= '</td>';
			$h .= '<td rowspan="3" class="vat-cerfa-identifier"></td>';
			$h .= '<td rowspan="3" class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		$h .= '<tr>';
			$h .= '<td colspan="4" class="text-center">'.s("Montant total annuel de la taxe due par chaque société membre du groupe").'</td>';
		$h .= '</tr>';

		$h .= '<tr>';
			$h .= '<td colspan="4">';
				$h .= '<table class="no-border-bottom">';
					$h .= '<tr>';
						$h .= '<td class="text-center" style="width: 33%">'.s("N° Siren ou à défaut autre identifiant").'</td>';
						$h .= '<td class="text-center" style="width: 33%">'.s("Dénomination").'</td>';
						$h .= '<td class="text-center" style="width: 33%">'.s("Montant de la taxe due").'</td>';
					$h .= '</tr>';
					for($i = 0; $i < static::DIGITAL_SERVICES_GROUP_ROWS; $i++) {
						$h .= '<tr>';
							$h .= $this->indexedText('4301-siren', $i, ['style' => 'margin: auto;'], cellClass: 'text-center');
							$h .= $this->indexedText('4301-denomination', $i, ['style' => 'margin: auto;'], cellClass: 'text-center');
							$h .= $this->indexedInput('4301-amount', $i, ['style' => 'margin: auto;'], cellClass: 'text-center');
						$h .= '</tr>';
					}
				$h .= '</table>';
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 131 - solde de la taxe sur certains services numériques.
	 */
	protected function getAnnexDigitalServicesBalance(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number">'.s("131").'</td>';
		$h .= '<td colspan="4">';
			$h .= $this->boxes(s("– Paiement du solde de la taxe due au titre de {value}", $this->lastYear), [
				[s("Montant dû au titre de la mise en relation (a)"), '4301-a', NULL],
				[s("Montant dû au titre de la publicité (b)"), '4301-b', NULL],
				[s("Acomptes payés en {value} (c)", $this->lastYear), '4301-c', NULL],
				[s("Excédent d’acompte si <small>(a+b-c) &lt; 0 (d) (montant à reporter colonne b de la ligne 133)</small>"), '4301-excess', NULL],
			]);
		$h .= '</td>';
		$h .= '<td class="vat-cerfa-identifier">'.s("4301").'</td>';
		$h .= '<td class="vat-cerfa-input">';
			$h .= '<div class="font-xs text-center">'.s("Solde restant dû si (a+b-c) > 0").'</div>';
			$h .= $this->form->number('4301', $this->data['4301'] ?? 0, $this->attributes);
		$h .= '</td>';
			$h .= '</tr>';


		return $h;

	}

	/**
	 * Ligne 133 - acompte de la taxe sur certains services numériques.
	 */
	protected function getAnnexDigitalServicesDeposit(): string {

		$h = '';

			$h .= '<tr>';
		$h .= '<td class="vat-cerfa-number" rowspan="2">'.s("133").'</td>';
		$h .= '<td rowspan="2">'.s("– Paiement de l’acompte prévu à l’article 1693 quater du CGI dû au titre de la TSN {value}", $this->year).'</td>';
		$h .= '<td class="text-center">'.s("Montant de l’acompte dû (a)").'</td>';
		$h .= '<td class="text-center">'.s("Excédent d’acompte {value} (report (d) de la ligne 131 (b)", $this->lastYear).'</td>';
		$h .= '<td class="text-center">'.s("Excédent restant à imputer sur l’acompte suivant ou le solde (si a-b &lt; 0)").'</td>';
		$h .= '<td rowspan="2" class="vat-cerfa-identifier">'.s("4300").'</td>';
		$h .= '<td rowspan="2" class="vat-cerfa-input">';
			$h .= '<div class="font-xs text-center">'.s("Solde restant dû si (a-b) > 0").'</div>';
			$h .= $this->form->number('4300', $this->data['4300'] ?? 0, $this->attributes);
		$h .= '</td>';
			$h .= '</tr>';

			$h .= '<tr>';
		$h .= '<td>'.$this->form->number('4300-a', $this->data['4300-a'] ?? 0, $this->attributes + ['style' => 'margin: auto;']).'</td>';
		$h .= '<td>'.$this->form->number('4300-b', $this->data['4300-b'] ?? 0, $this->attributes + ['style' => 'margin: auto;']).'</td>';
		$h .= '<td>'.$this->form->number('4300-c', $this->data['4300-c'] ?? 0, $this->attributes + ['style' => 'margin: auto;']).'</td>';
			$h .= '</tr>';

		return $h;

	}
}
?>

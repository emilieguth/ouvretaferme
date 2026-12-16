<?php
namespace vat;

/**
 * Rendu du 3310-CA3-SD (n°10963*31) et de son annexe 3310-A-SD (n°10960*36), millésime 2026.
 *
 * Ne redéfinit que ce qui bouge par rapport au millésime précédent (cf. Ca3_2026Lib pour le calcul) :
 * le corps de la CA3 est inchangé, tout se joue sur l'annexe et sur l'ordre du cadre des accises.
 */
class Ca3_2026Ui extends Ca3_2025Ui {

	/** L'annexe 2026 imprime six collectivités ligne 121 et sept communes ligne 128. */
	const HYDROCARBON_ROWS = 6;
	const MINERAL_WATER_ROWS = 7;

	const NOTICE_URL = 'https://www.impots.gouv.fr/sites/default/files/formulaires/3310-ca3-sd/2026/3310-ca3-sd_5426.pdf';

	/**
	 * Ligne 47 - recodifiée au CIBS.
	 */
	protected function getAnnexPrintedAdvertising(): string {

		$h = '<tr>';
			$h .= $this->number('47', FALSE);
			$h .= '<td colspan="2">';
				$h .= s("Taxe sur la publicité diffusée au moyen de documents imprimés (CIBS, art. L454-29), au taux de 1 %");
			$h .= '</td>';
			$h .= '<td>'.s("Base imposable").'</td>';
			$h .= $this->input('4213-base', ['data-rate' => 1]);
			$h .= $this->identifier('4213');
			$h .= $this->input('4213');
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 51 - le formulaire n'imprime plus le taux et renvoie à l'article 235 ter XB, qui le fixe
	 * toujours à 8 %.
	 */
	protected function getAnnexCapitalReduction(): string {

		$h = '<tr>';
			$h .= $this->number('51', FALSE);
			$h .= '<td colspan="2"><b>';
				$h .= s("Taxe sur les réductions de capital consécutives au rachat par certaines sociétés de leurs propres actions (CGI, art. 235 ter XB)");
			$h .= '</b></td>';
			$h .= '<td>'.s("Base imposable").'</td>';
			$h .= $this->input('4334-base', ['data-rate' => 8]);
			$h .= $this->identifier('4334');
			$h .= $this->input('4334');
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 56 à 56B - la ligne 56A distingue désormais le premier acompte de l'année, qui impute
	 * l'excédent et le solde de l'exercice précédent, des deux suivants.
	 */
	protected function getAnnexInfrastructure(): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td colspan="4"><b>';
				$h .= s("Taxe sur l’exploitation des infrastructures de transport de longue distance (CIBS, art. L425-1 et suivants)");
			$h .= '</b></td>';
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		$h .= '<tr>';
			$h .= $this->number('56', FALSE);
			$h .= '<td colspan="4">';
				$h .= $this->boxes(s("Déclaration de la taxe due au titre de {value} (à effectuer sur la déclaration de mars {year})", ['value' => $this->lastYear, 'year' => $this->year]), [
					[s("Base imposable"), '56-a', 'a'],
					[s("Montant de la taxe due (a x 4,6 %)"), '56-b', 'b'],
					[s("Acomptes payés en {value}", $this->lastYear), '56-c', 'c'],
					[s("Excédent d'acompte (si b-c &lt; 0) (à reporter colonne b1 de la ligne 56A)"), '56-d', 'd'],
					[s("Solde restant dû (si b-c > 0) (à reporter colonne d1 de la ligne 56A)"), '56-e', 'e'],
				]);
			$h .= '</td>';
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		$h .= '<tr>';
			$h .= $this->number('56A', FALSE);
			$h .= '<td colspan="4">';
				$h .= $this->boxes(s("1er acompte {value}", $this->year), [
					[s("Montant de l'acompte"), '56a-a', 'a1'],
					[s("Excédent d’acompte {value} (colonne d de la ligne 56)", $this->lastYear), '56a-b', 'b1'],
					[s("Reliquat d’excédent à imputer sur le prochain acompte (si a1 - b1 &lt; 0)"), '56a-c1', 'c1'],
					[s("Solde restant dû au titre de la taxe {value} (colonne e de la ligne 56)", $this->lastYear), '56a-d', 'd1'],
				]);
				$h .= $this->boxes(s("2ème et 3ème acompte {value}", $this->year), [
					[s("Montant de l'acompte"), '56a-a2', 'a2'],
					[s("Excédent d’acompte {value} non encore imputé sur un précédent acompte", $this->lastYear), '56a-b2', 'b2'],
					[s("Reliquat d’excédent à imputer sur le prochain acompte (si a2 - b2 &lt; 0)"), '56a-c2', 'c2'],
				]);
			$h .= '</td>';
			$h .= $this->identifier('4328');
			$h .= '<td class="vat-cerfa-input">';
				$h .= '<div class="font-xs text-center">'.s("Montant de l’acompte restant dû (a1 - b1 + d1) si > 0, ou (a2 - b2) si > 0").'</div>';
				$h .= $this->form->number('4328', $this->data['4328'] ?? 0, $this->attributes);
			$h .= '</td>';
		$h .= '</tr>';

		$h .= $this->getAnnexInfrastructureBalance();

		return $h;

	}

	/**
	 * Ligne 56B - solde de l'année en cas de cessation d'activité.
	 */
	protected function getAnnexInfrastructureBalance(): string {

		$h = '<tr>';
			$h .= $this->number('56B', FALSE);
			$h .= '<td colspan="4">';
				$h .= $this->boxes(s("Solde {value} (pour les cessations d'activité en {value})", $this->year), [
					[s("Base imposable"), '56b-a', 'a'],
					[s("Montant de la taxe due (a x 4,6 %)"), '56b-b', 'b'],
					[s("Acomptes payés en {value}", $this->year), '56b-c', 'c'],
					[s("Excédent d'acompte (si b-c &lt; 0)"), '56b-d', 'd'],
				]);
			$h .= '</td>';
			$h .= $this->identifier('4329');
			$h .= '<td class="vat-cerfa-input">';
				$h .= '<div class="font-xs text-center">'.s("Solde restant dû (si b-c > 0)").'</div>';
				$h .= $this->form->number('4329', $this->data['4329'] ?? 0, $this->attributes);
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 58C et 58D - la taxe vise désormais les locations, et non plus la mise à disposition.
	 */
	protected function getAnnexPhonogramsLabel(): string {

		return s("Taxe sur les locations de phonogrammes musicaux et de vidéomusiques (CGI, art. 1609 sexdecies C)");

	}

	/**
	 * Lignes 59 et 60 - base ventilée entre abonnements et paiements à l'acte.
	 */
	protected function getAnnexOnDemand(): string {

		$h = $this->splitBaseHeader(s("Taxe sur les services d’accès à des contenus audiovisuels à la demande (CIBS, art. L453-25)"));
		$h .= $this->splitBaseLine('59', s("- au taux de 5,15 %"), '4229');
		$h .= $this->splitBaseLine('60', s("- au taux de 15 %"), '4228');

		$h .= $this->splitBaseHeader(s("Taxe sur la publicité diffusée au moyen de services d’accès à des contenus audiovisuels à la demande (CIBS, art. L454-16)"));

		return $h;

	}

	/**
	 * Lignes 60A et 60B - même ventilation que les lignes 59 et 60.
	 */
	protected function getAnnexOnDemandAdvertising(): string {

		$h = $this->splitBaseLine('60A', s("- au taux de 5,15 %"), '4298');
		$h .= $this->splitBaseLine('60B', s("- au taux de 15 %"), '4299');

		return $h;

	}

	/**
	 * Ligne 62 supprimée : la contribution sur la rente infra-marginale a été soldée sur la période 4,
	 * déclarée au millésime précédent.
	 */
	protected function getAnnexInfraMarginal(): string {

		return '';

	}

	/**
	 * Lignes 65 et 65A - la taxe sur les services de communications électroniques se déclare par
	 * solde puis par acomptes, avec une ligne dédiée à la cessation d'activité.
	 */
	protected function getAnnexElectronicCommunications(): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td colspan="4">';
				$h .= '<b>'.s("Taxe sur les services de communications électroniques (CIBS, art. L453-1 et suivants)").'</b>';
				$h .= '<div>'.s("Déclaration de la taxe due au titre de {value} (à effectuer sur la déclaration de mars {year})", ['value' => $this->lastYear, 'year' => $this->year]).'</div>';
				$h .= '<table class="no-border-bottom">';
					$h .= '<tr>';
						$h .= '<td>'.s("Somme des contreparties des services taxables, au sens de l’art. L453-9 du CIBS (a)").'</td>';
						$h .= '<td>'.s("Dotations aux amortissements déductibles (b)").'</td>';
						$h .= '<td>'.s("Base imposable (c) (fraction de (a-b) > 5 millions d’euros)").'</td>';
					$h .= '</tr>';
					$h .= '<tr>';
						foreach(['65-a', '65-b', '65-c'] as $field) {
							$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
						}
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.s("Montant de la taxe due (c x 1,3 %) (d)").'</td>';
						$h .= '<td>'.s("Acomptes payés en {value} (e)", $this->lastYear).'</td>';
						$h .= '<td>'.s("Excédent d’acompte (si d - e &lt; 0) (f) — Solde restant dû (si d - e > 0) (g)").'</td>';
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td class="vat-cerfa-input">'.$this->form->number('65-d', $this->data['65-d'] ?? 0, $this->attributes).'</td>';
						$h .= '<td class="vat-cerfa-input">'.$this->form->number('65-e', $this->data['65-e'] ?? 0, $this->attributes).'</td>';
						$h .= '<td class="vat-cerfa-input">';
							$h .= $this->form->number('65-f', $this->data['65-f'] ?? 0, $this->attributes);
							$h .= $this->form->number('65-g', $this->data['65-g'] ?? 0, $this->attributes);
						$h .= '</td>';
					$h .= '</tr>';
				$h .= '</table>';
			$h .= '</td>';
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		$h .= '<tr>';
			$h .= $this->number('65', FALSE);
			$h .= '<td colspan="4">';
				$h .= '<b>'.s("Acompte {value}", $this->year).'</b>';
				$h .= '<table class="no-border-bottom">';
					$h .= '<tr>';
						$h .= '<td>'.s("Montant de l’acompte (a)").'</td>';
						$h .= '<td>'.s("Excédent d’acompte {value} (report de la case f) (b)", $this->lastYear).'</td>';
						$h .= '<td>'.s("Reliquat d’excédent à imputer sur le prochain acompte (si a - b &lt; 0) (c)").'</td>';
						$h .= '<td>'.s("Solde restant dû au titre de la taxe {value} (report de la case g) (d)", $this->lastYear).'</td>';
					$h .= '</tr>';
					$h .= '<tr>';
						foreach(['65-deposit-a', '65-deposit-b', '65-deposit-c', '65-deposit-d'] as $field) {
							$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
						}
					$h .= '</tr>';
				$h .= '</table>';
			$h .= '</td>';
			$h .= $this->identifier('4226');
			$h .= '<td class="vat-cerfa-input">';
				$h .= '<div class="font-xs text-center">'.s("Montant de l’acompte restant dû (a - b + d) si > 0").'</div>';
				$h .= $this->form->number('4226', $this->data['4226'] ?? 0, $this->attributes);
			$h .= '</td>';
		$h .= '</tr>';

		$h .= '<tr>';
			$h .= $this->number('65A', FALSE);
			$h .= '<td colspan="4">';
				$h .= '<b>'.s("Déclaration de la taxe due au titre de {value} (en cas de cessation d’activité en {value})", $this->year).'</b>';
				$h .= '<table class="no-border-bottom">';
					$h .= '<tr>';
						$h .= '<td>'.s("Somme des contreparties des services taxables, au sens de l’art. L453-9 du CIBS (a)").'</td>';
						$h .= '<td>'.s("Dotations aux amortissements déductibles (b)").'</td>';
						$h .= '<td>'.s("Base imposable (c) (fraction de (a-b) > 5 millions d’euros)").'</td>';
					$h .= '</tr>';
					$h .= '<tr>';
						foreach(['65a-a', '65a-b', '65a-c'] as $field) {
							$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
						}
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<td>'.s("Montant de la taxe due (c x 1,3 %) (d)").'</td>';
						$h .= '<td>'.s("Acomptes payés en {value} (e)", $this->year).'</td>';
						$h .= '<td>'.s("Excédent d’acompte à rembourser (si d - e &lt; 0) (f)").'</td>';
					$h .= '</tr>';
					$h .= '<tr>';
						foreach(['65a-d', '65a-e', '65a-f'] as $field) {
							$h .= '<td class="vat-cerfa-input">'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes).'</td>';
						}
					$h .= '</tr>';
				$h .= '</table>';
			$h .= '</td>';
			$h .= $this->identifier('4026');
			$h .= '<td class="vat-cerfa-input">';
				$h .= '<div class="font-xs text-center">'.s("Solde restant dû (si d - e > 0)").'</div>';
				$h .= $this->form->number('4026', $this->data['4026'] ?? 0, $this->attributes);
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 67 - la majoration en Corse du transport aérien (ligne 66) a disparu, la ligne maritime
	 * porte donc son libellé en entier.
	 */
	protected function getAnnexCorsica(): string {

		$h = '<tr>';
			$h .= $this->number('67', FALSE);
			$h .= '<td colspan="3">';
				$h .= s("Taxe sur le transport maritime de passagers dans certains territoires côtiers – Embarquement ou débarquement en Corse (CIBS, art. L423-57 et suivants)");
			$h .= '</td>';
			$h .= $this->input('4325-number');
			$h .= $this->identifier('4325');
			$h .= $this->input('4325');
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 83 - le taux passe de 0,0642 % à 0,0505 %.
	 */
	protected function getAnnexStructuredProductsFund(): string {

		$h = '<tr>';
			$h .= $this->number('83', FALSE);
			$h .= '<td colspan="2">';
				$h .= s("Taxe pour le financement du fonds de soutien aux collectivités territoriales ayant contracté des produits structurés (CGI, art. 235 ter ZE bis), au taux de 0,0505 %");
			$h .= '</td>';
			$h .= '<td>'.s("Base imposable").'</td>';
			$h .= $this->input('4252-base', ['data-rate' => 0.0505]);
			$h .= $this->identifier('4252');
			$h .= $this->input('4252');
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 111 à 113 supprimées : la CSG et la CRDS sur les jeux ne se déclarent plus ici.
	 */
	protected function getAnnexGamblingSocialContributions(): string {

		return '';

	}

	/**
	 * Ligne 115 supprimée : la taxe sur les recettes du réseau autoroutier concédé ne se déclare
	 * plus ici.
	 */
	protected function getAnnexMotorwayRevenue(): string {

		return '';

	}

	/**
	 * Ligne 119 - le montant s'accompagne désormais des cinq compteurs de flotte, comme sur le
	 * 3517-S depuis son millésime 2025.
	 */
	protected function getAnnexIncentiveVehicles(): string {

		$h = parent::getAnnexIncentiveVehicles();

		$counters = [
			s("Nombre de véhicules taxables (b du 1° de l'article L. 421-132-4)"),
			s("Nombre de véhicules légers taxables à faibles émissions (2° de l'article L. 421-132-4)"),
			s("Nombre de véhicules taxables ayant intégré la flotte au cours de l'année civile"),
			s("Nombre de véhicules loués à l’entreprise ou autrement mis à sa disposition pour une durée d'au moins une année"),
			s("Durée cumulée d'affectation à des fins économiques, au cours de l'année civile, des véhicules taxables loués ou autrement mis à disposition pour une durée inférieure à une année"),
		];

		foreach($counters as $index => $counter) {

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="3">'.$counter.'</td>';
				$h .= $this->input('4335-'.($index + 1));
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Ligne 125 - le tarif ne figure plus sur le formulaire, qui renvoie à l'article 1613 quater du
	 * CGI et à son barème indexé.
	 */
	protected function getAnnexSoftDrinks(): string {

		return $this->basedLine('125', s("Contribution sur les boissons non alcooliques (CGI, art. 1613 quater II 1°)"), '4296', s("Nombre d’hectolitres"), labelColspan: 2, baseField: '4296-number');

	}

	/**
	 * Lignes 129 et 130 - la taxe sur la mise en relation est recodifiée au CIBS, et la taxe sur les
	 * frais de gestion des petits colis apparaît.
	 */
	protected function getAnnexTransportPlatforms(): string {

		$h = $this->basedLine('129', s("Taxe sur la mise en relation par voie électronique en vue de fournir certaines prestations de transport (CIBS, art. L453-35)"), '4322', s("Base imposable"), labelColspan: 2);

		// Ligne 130 : la Douane liquide la taxe lors de l'importation, le redevable la reporte
		$h .= $this->line('130', s("Taxe relative aux frais de gestion des petits colis en provenance de pays tiers"), '4340', auto: FALSE, labelColspan: 4);

		return $h;

	}

	/**
	 * Ligne 131 - la taxe sur certains services numériques se ventile en quatre composantes.
	 */
	protected function getAnnexDigitalServicesBalance(): string {

		$h = '<tr>';
			$h .= $this->number('131', FALSE);
			$h .= '<td colspan="4">';
				$h .= $this->boxes(s("– Paiement du solde de la taxe due au titre de {value}", $this->lastYear), [
					[s("Montant dû au titre des places de marché (a)"), '4301-a', NULL],
					[s("Montant dû au titre des services de mise en relation (b)"), '4301-b', NULL],
					[s("Montant dû au titre des services relatifs aux placements (c)"), '4301-c', NULL],
					[s("Montant dû au titre des services de transmission de données (d)"), '4301-d', NULL],
					[s("Acomptes payés en {value} (e)", $this->lastYear), '4301-e', NULL],
					[s("Excédent d’acompte si (a+b+c+d-e) &lt; 0, à reporter colonne b de la ligne 133"), '4301-excess', NULL],
				]);
			$h .= '</td>';
			$h .= $this->identifier('4301');
			$h .= '<td class="vat-cerfa-input">';
				$h .= '<div class="font-xs text-center">'.s("Solde restant dû si (a+b+c+d-e) > 0").'</div>';
				$h .= $this->form->number('4301', $this->data['4301'] ?? 0, $this->attributes);
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 131 - le chiffre d'affaires mondial se ventile désormais sur les quatre mêmes services
	 * que la taxe elle-même. Cinq colonnes ne tiennent pas dans la largeur du cadre : elles passent
	 * dans un tableau interne, comme les autres lignes refondues du millésime.
	 */
	protected function getAnnexDigitalServicesTurnover(): string {

		$columns = [
			s("Places de marché") => '4301-marketplace',
			s("Services de mise en relation") => '4301-relation',
			s("Services relatifs au placement") => '4301-placement',
			s("Services de transmission de données") => '4301-transmission',
			s("Total") => '4301-turnover',
		];

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number"></td>';
			$h .= '<td colspan="4">';
				$h .= '<div>'.s("Chiffre d’affaires mondial relatif aux services numériques taxables réalisés en {value}", $this->lastYear).'</div>';
				$h .= '<table class="no-border-bottom">';
					$h .= '<tr>';
						foreach(array_keys($columns) as $label) {
							$h .= '<td style="width: 20%" class="text-center font-sm">'.$label.'</td>';
						}
					$h .= '</tr>';
					$h .= '<tr>';
						foreach($columns as $field) {
							$h .= '<td>'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes + ['style' => 'margin: auto;']).'</td>';
						}
					$h .= '</tr>';
				$h .= '</table>';
			$h .= '</td>';
			$h .= '<td class="vat-cerfa-identifier"></td>';
			$h .= '<td class="vat-cerfa-input"></td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 133 - l'acompte est désormais prévu par l'article D453-38 du CIBS.
	 */
	protected function getAnnexDigitalServicesDeposit(): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number" rowspan="2">'.s("133").'</td>';
			$h .= '<td rowspan="2">'.s("– Paiement de l’acompte prévu à l’article D453-38 du CIBS dû au titre de la TSN {value}", $this->year).'</td>';
			$h .= '<td class="text-center">'.s("Montant de l’acompte dû (a)").'</td>';
			$h .= '<td class="text-center">'.s("Excédent d’acompte {value} (report de l’excédent calculé ligne 131) (b)", $this->lastYear).'</td>';
			$h .= '<td class="text-center">'.s("Excédent restant à imputer sur l’acompte suivant ou le solde (si a-b &lt; 0)").'</td>';
			$h .= '<td rowspan="2" class="vat-cerfa-identifier">'.s("4300").'</td>';
			$h .= '<td rowspan="2" class="vat-cerfa-input">';
				$h .= '<div class="font-xs text-center">'.s("Solde restant dû si (a-b) > 0").'</div>';
				$h .= $this->form->number('4300', $this->data['4300'] ?? 0, $this->attributes);
			$h .= '</td>';
		$h .= '</tr>';

		$h .= '<tr>';
			foreach(['4300-a', '4300-b', '4300-c'] as $field) {
				$h .= '<td>'.$this->form->number($field, $this->data[$field] ?? 0, $this->attributes + ['style' => 'margin: auto;']).'</td>';
			}
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Cadre des accises - les majorations sont regroupées après les autres produits énergétiques.
	 */
	protected function getExciseRows(): string {

		$h = $this->exciseLine(s("Accise sur l'électricité"), 'electricite', ['X1', '8100'], ['Y1', '8110'], ['Z1', '8120']);
		$h .= $this->exciseLine(s("Accise sur les gaz naturels"), 'gaz', ['X2', '8101'], ['Y2', '8111'], ['Z2', '8121']);
		$h .= $this->exciseLine(s("Accise sur les charbons"), 'charbon', ['X3', '8102'], ['Y3', '8112'], ['Z3', '8122']);
		$h .= $this->exciseLine(s("Accise sur les autres produits énergétiques"), 'others', ['XA', '8105'], ['YA', '8115'], NULL, strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur le gazole non routier agricole"), NULL, NULL, NULL, ['ZB', '8125'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur l’électricité"), 'electricite-majoration', ['M1', '8200'], ['M4', '8210'], ['M7', '8220'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les gaz naturels"), 'gaz-majoration', ['M2', '8201'], ['M5', '8211'], ['M8', '8221'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les charbons"), 'charbon-majoration', ['M3', '8202'], ['M6', '8212'], ['M9', '8222'], strong: TRUE);

		return $h;

	}

	protected function getExciseTotals(): string {

		return $this->exciseTotalLine([
			['X4', ['X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3'], 'X5'],
			['Y4', ['Y1', 'Y2', 'Y3', 'YA', 'M4', 'M5', 'M6'], 'Y5'],
			['Z4', ['Z1', 'Z2', 'Z3', 'ZB', 'M7', 'M8', 'M9'], 'Z5'],
		]);

	}

}
?>

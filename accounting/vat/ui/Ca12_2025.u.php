<?php
namespace vat;

/**
 * Rendu du 3517-S-SD (n°11417*27), millésime 2025.
 *
 * Ne redéfinit que les lignes qui bougent par rapport au 11417*26 (cf. Ca12_2025Lib pour le
 * calcul) : le reste du formulaire est celui du millésime précédent.
 */
class Ca12_2025Ui extends Ca12_2024Ui {

	/**
	 * Lignes 42 à 43B - la base imposable se saisit désormais en deux colonnes, dont le total porte
	 * le taux.
	 */
	protected function getAnnexOnDemand(): string {

		$h = '';

		$h .= $this->splitBaseHeader(s("Taxe sur les services d’accès à des contenus audiovisuels à la demande (CIBS, art. L453-25)"));
		$h .= $this->splitBaseLine('42', s("- au taux de 5,15 %"), '4229');
		$h .= $this->splitBaseLine('43', s("- au taux de 15 %"), '4228');

		$h .= $this->splitBaseHeader(s("Taxe sur la publicité diffusée au moyen de services d’accès à des contenus audiovisuels à la demande (CIBS, art. L454-16)"));
		$h .= $this->splitBaseLine('43A', s("- au taux de 5,15 %"), '4298');
		$h .= $this->splitBaseLine('43B', s("- au taux de 15 %"), '4299');

		return $h;

	}

	/**
	 * Ligne 44A supprimée : la contribution sur la rente infra-marginale a été soldée sur la
	 * période 4, déclarée au millésime précédent.
	 */
	protected function getAnnexInfraMarginal(): string {

		return '';

	}

	/**
	 * Ligne 45B - la majoration en Corse du transport aérien (ligne 45A) a disparu, la ligne
	 * maritime porte donc son libellé en entier.
	 */
	protected function getAnnexCorsica(): string {

		$h = '<tr>';
			$h .= $this->number('45B', FALSE);
			$h .= '<td colspan="2">';
				$h .= s("Taxe sur le transport maritime de passagers dans certains territoires côtiers – Embarquement ou débarquement en Corse (CIBS, art. L423-57 et suivants)");
			$h .= '</td>';
			$h .= '<td class="text-center font-sm">'.s("Nombre de passagers").'</td>';
			$h .= $this->input('4325-number');
			$h .= '<td class="vat-cerfa-identifier">'.s("4325").'</td>';
			$h .= $this->input('4325');
		$h .= '</tr>';

		return $h;

	}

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
			$h .= '<td class="vat-cerfa-identifier">'.s("4213").'</td>';
			$h .= $this->input('4213');
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 4N - le formulaire n'imprime plus le taux et renvoie à l'article 235 ter XB, qui le fixe
	 * toujours à 8 %.
	 */
	protected function getAnnexCapitalReduction(): string {

		$h = '<tr>';
			$h .= $this->number('4N', FALSE);
			$h .= '<td colspan="2"><b>';
				$h .= s("Taxe sur les réductions de capital consécutives au rachat par certaines sociétés de leurs propres actions (CGI, art. 235 ter XB)");
			$h .= '</b></td>';
			$h .= '<td>'.s("Base imposable").'</td>';
			$h .= $this->input('4334-base', ['data-rate' => 8]);
			$h .= '<td class="vat-cerfa-identifier">'.s("4334").'</td>';
			$h .= $this->input('4334');
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 70D - le montant s'accompagne désormais des cinq compteurs exigés par l'article
	 * A421-46-1 du CIBS.
	 */
	protected function getAnnexIncentiveVehicles(): string {

		$h = '<tr>';
			$h .= '<td class="vat-cerfa-number td-vertical-align-top" rowspan="6">'.s("70D").'</td>';
			$h .= '<td colspan="4"><b>';
				$h .= s("Taxe annuelle incitative relative à l’acquisition de véhicules légers à faibles émissions pour les flottes comprenant au moins 100 véhicules (CIBS, 1°bis de l’art. L421-94). Une fiche d’aide au calcul (formulaire n°2854-FC-SD) et sa notice n°2854-FC-NOT-SD sont disponibles sur impots.gouv.fr");
			$h .= '</b></td>';
			$h .= '<td class="vat-cerfa-identifier">'.s("4335").'</td>';
			$h .= $this->input('4335');
		$h .= '</tr>';

		$counters = [
			s("Nombre de véhicules taxables (b du 1° de l'article L. 421-132-4)"),
			s("Nombre de véhicules légers taxables à faibles émissions (2° de l'article L. 421-132-4)"),
			s("Nombre de véhicules taxables ayant intégré la flotte au cours de l'année civile"),
			s("Nombre de véhicules loués à l’entreprise ou autrement mis à sa disposition pour une durée d'au moins une année"),
			s("Durée cumulée d'affectation à des fins économiques, au cours de l'année civile, des véhicules taxables loués ou autrement mis à disposition pour une durée inférieure à une année"),
		];

		foreach($counters as $index => $counter) {

			$h .= '<tr>';
				$h .= '<td colspan="3">'.$counter.'</td>';
				$h .= $this->input('4335-'.($index + 1));
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Ligne 89 - le tarif ne figure plus sur le formulaire, qui renvoie à l'article 1613 quater du
	 * CGI et à son barème indexé.
	 */
	protected function getAnnexSoftDrinks(): string {

		$h = '<tr>';
			$h .= $this->number('89', FALSE);
			$h .= '<td colspan="2">';
				$h .= s("Contribution sur les boissons non alcooliques (CGI, art. 1613 quater II 1°)");
			$h .= '</td>';
			$h .= '<td>'.s("Nombre d'hectolitres").'</td>';
			$h .= $this->input('4296-number');
			$h .= '<td class="vat-cerfa-identifier">'.s("4296").'</td>';
			$h .= $this->input('4296');
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 94 - recodifiée au CIBS.
	 */
	protected function getAnnexTransportPlatforms(): string {

		return $this->basedLine('94', s("Taxe sur la mise en relation par voie électronique en vue de fournir certaines prestations de transport (CIBS, art. L453-35)"), '4322', s("Base imposable"), labelColspan: 2);

	}

	/**
	 * Cadre V - les majorations d'accise sont regroupées après les autres produits énergétiques.
	 */
	protected function getExciseRows(): string {

		$h = '';

		$h .= $this->exciseLine(s("Accise sur l'électricité"), 'electricite', ['X1', '8100'], ['Y1', '8110'], ['Z1', '8120']);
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

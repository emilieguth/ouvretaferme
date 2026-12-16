<?php
namespace vat;

/**
 * Rendu du 3310-CA3-SD et de son annexe 3310-A-SD, millésime 2027 (cf. Ca3_2027Lib pour le calcul et les sources). Ne
 * redéfinit que ce qui bouge : la ligne 76 sort de l'annexe, la ligne 56B prend un taux saisi, les lignes 127 et 127B
 * entrent, cachées à l'écran tant que leur loi n'est pas promulguée, et le cadre des accises ventile les produits
 * pétroliers.
 */
class Ca3_2027Ui extends Ca3_2026Ui {

	const bool IS_SUGAR_PRODUCTS_SHOWN = FALSE;

	protected function getAnnexElectricityNetworks(): string {

		return '';

	}

	/**
	 * Ligne 56B - le taux de la taxe est saisi (b), et le montant dû vaut a x b %.
	 */
	protected function getAnnexInfrastructureBalance(): string {

		$h = '<tr>';
			$h .= $this->number('56B', FALSE);
			$h .= '<td colspan="4">';
				$h .= $this->boxes(s("Solde {value} (pour les cessations d'activité en {value})", $this->year), [
					[s("Base imposable"), '56b-a', 'a'],
					[s("Taux d'imposition (en %)"), '56b-rate', 'b'],
					[s("Montant de la taxe due (a x b %)"), '56b-b', 'c'],
					[s("Acomptes payés en {value}", $this->year), '56b-c', 'd'],
					[s("Excédent d'acompte (si c-d &lt; 0)"), '56b-d', 'e'],
				]);
			$h .= '</td>';
			$h .= $this->identifier('4329');
			$h .= '<td class="vat-cerfa-input">';
				$h .= '<div class="font-xs text-center">'.s("Solde restant dû (si c-d > 0)").'</div>';
				$h .= $this->form->number('4329', $this->data['4329'] ?? 0, $this->attributes);
			$h .= '</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 127 et 127B - contribution sur les produits transformés préemballés contenant des sucres et des additifs.
	 * Son barème dépend de la teneur en sucres, que le formulaire ne porte pas : le montant est saisi. C'est la
	 * contribution que le projet de loi de financement de la sécurité sociale pour 2027, non voté au 2026-11-23, prévoit
	 * sur les produits transformés sucrés : l'écran ne cite pas de texte tant que la loi n'est pas promulguée.
	 *
	 * Les deux lignes restent cachées jusqu'à sa promulgation (décidé le 2026-11-23), et l'envoi les refuse
	 * (`Ca3_2027Lib::EDI_UNSUPPORTED`). Le jour où elle l'est, `IS_SUGAR_PRODUCTS_SHOWN` passe à TRUE.
	 */
	protected function getAnnexSugarProducts(): string {

		if(self::IS_SUGAR_PRODUCTS_SHOWN === FALSE) {
			return '';
		}

		$h = '<tr>';
			$h .= $this->number('127', FALSE);
			$h .= '<td colspan="6">'.s("Contribution sur les produits transformés préemballés destinés à la consommation humaine en l’état ou après simple réchauffage ou décongélation contenant des sucres et additifs alimentaires autorisés").'</td>';
		$h .= '</tr>';

		foreach([
			'127-1-number' => s("Produits de boulangerie, pâtisserie et biscuiterie ; produits à base de céréales ; produits glacés ; autres préparations alimentaires"),
			'127-2-number' => s("Sucreries dont chocolat blanc ; produits contenant du cacao"),
		] as $field => $label) {

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="2"><span class="ml-1">'.$label.'</span></td>';
				$h .= '<td>'.s("Nombre de quintaux").'</td>';
				$h .= $this->input($field);
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

		}

		$h .= $this->line('', s("Montant total de la contribution due"), '127', auto: FALSE, labelColspan: 4);

		$h .= $this->basedLine('127B', s("Produits de boulangerie, pâtisserie et biscuiterie ; produits à base de céréales ; produits glacés ; autres préparations alimentaires ; sucreries dont chocolat blanc ; produits contenant du cacao"), '127b', s("Nombre de quintaux"), labelColspan: 2, baseField: '127b-number');

		return $h;

	}

	protected function getExciseRows(): string {

		$h = $this->exciseLine(s("Accise sur l'électricité"), 'electricite', ['X1', '8100'], ['Y1', '8110'], ['Z1', '8120']);
		$h .= $this->exciseLine(s("Accise sur les gaz naturels"), 'gaz', ['X2', '8101'], ['Y2', '8111'], ['Z2', '8121']);
		$h .= $this->exciseLine(s("Accise sur les charbons"), 'charbon', ['X3', '8102'], ['Y3', '8112'], ['Z3', '8122']);
		$h .= $this->exciseOthersLines();
		$h .= $this->exciseLine(s("Accise sur le gazole non routier agricole"), NULL, NULL, NULL, ['ZB', '8125'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur l’électricité"), 'electricite-majoration', ['M1', '8200'], ['M4', '8210'], ['M7', '8220'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les gaz naturels"), 'gaz-majoration', ['M2', '8201'], ['M5', '8211'], ['M8', '8221'], strong: TRUE);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les charbons"), 'charbon-majoration', ['M3', '8202'], ['M6', '8212'], ['M9', '8222'], strong: TRUE);

		return $h;

	}

	protected function getExciseTotals(): string {

		return $this->exciseTotalLine([
			['X4', ['X1', 'X2', 'X3', 'XA', 'M1', 'M2', 'M3'], 'X5'],
			['Y4', ['Y1', 'Y2', 'Y3', 'YA', 'WA', 'M4', 'M5', 'M6'], 'Y5'],
			['Z4', ['Z1', 'Z2', 'Z3', 'ZA', 'WB', 'ZB', 'M7', 'M8', 'M9'], 'Z5'],
		]);

	}

}
?>

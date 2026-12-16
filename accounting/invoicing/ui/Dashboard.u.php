<?php
namespace invoicing;

/**
 * L'intérieur de la carte de la facturation électronique sur l'accueil d'une structure, les
 * factures reçues.
 *
 * Le cadre, le titre, l'icône de l'univers, le geste de pied et l'emplacement d'un bloc lourd sont au
 * socle (`base/dashboard/ui/Dashboard.u.php`). Tout ce qui suit se compose de `util-*` du système de
 * design, comme les blocs de la banque : aucune feuille n'est chargée.
 */
class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'invoicing-received' => s("Factures reçues")
		};

	}

	public function getUrlLabel(string $name): string {

		return match($name) {
			'invoicing-received' => s("Voir les achats")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'invoicing-received' => $this->getReceived($values)
		};

	}

	/**
	 * Une facture par ligne, sa date en pastille comme les opérations du compte : le fournisseur et le
	 * montant, ce qu'on vient lire, en gras comme les paiements à rapprocher, puis le numéro et l'état
	 * de la facture dans le badge que lui donne son écran (`InvoicingUi::getStatusUpdate()`). Une
	 * facture que la plateforme n'a pas encore qualifiée n'a pas de badge.
	 */
	private function getReceived(array $values): string {

		$rows = '';

		foreach($values['invoices'] as $invoice) {

			$label = '<b>'.self::getName($invoice['supplier'], $invoice['number']).'</b>';
			$label .= '<div class="util-annotation">'.self::getAnnotation($invoice['number'], $invoice['status']).'</div>';

			$cells = \main\DesignUi::getVignette('div', \util\DateUi::calendar($invoice['date']), '<div>'.$label.'</div>');
			$cells .= '<div><b>'.s("{value} TTC", \util\TextUi::money($invoice['amount'])).'</b></div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		return \main\DesignUi::getRows($rows);

	}

	private static function getName(?string $name, ?string $number): string {

		if($name !== NULL) {
			return encode($name);
		}

		return ($number === NULL) ? s("Sans numéro") : encode($number);

	}

	private static function getAnnotation(?string $number, ?string $status): string {

		$parts = [];

		if($number !== NULL) {
			$parts[] = encode($number);
		}

		if($status !== NULL) {
			$class = new EventUi()->getStatusBadge($status);
			$parts[] = '<span class="badge badge-'.($class ?: 'info').'">'.new EventUi()->getShortStatusText($status).'</span>';
		}

		return implode(' ', $parts);

	}

}
?>

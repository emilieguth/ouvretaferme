<?php
namespace bank;

/**
 * L'intérieur des cartes de la banque sur l'accueil d'une structure, le rapprochement et le compte.
 *
 * Le cadre, le titre, l'icône de l'univers, le geste de pied et l'emplacement d'un bloc lourd sont au
 * socle (`base/dashboard/ui/Dashboard.u.php`). Tout ce qui suit se compose de `util-*` du système de
 * design, rangs compris (`util-rows`), comme les blocs de la vente. La seule feuille chargée est celle
 * de l'écran des opérations, pour le libellé que le compte reprend de lui.
 */
class DashboardUi {

	public function getTitle(string $name): string {

		return match($name) {
			'bank-reconciliation' => s("Rapprochement bancaire"),
			'bank-account' => s("Banque")
		};

	}

	public function getUrlLabel(string $name): string {

		return match($name) {
			'bank-reconciliation' => s("Rapprocher"),
			'bank-account' => s("Voir les opérations")
		};

	}

	public function render(string $name, \structure\Structure $eStructure, array $values): string {

		return match($name) {
			'bank-reconciliation' => $this->getReconciliation($values),
			'bank-account' => $this->getAccount($values)
		};

	}

	/**
	 * Le nombre en tête, puis un paiement par ligne : en face de qui il attend et combien, ce que
	 * l'accueil sert à savoir, d'où les deux en gras (retours du 01/11/2026), sa date en pastille comme dans
	 * le bloc Banque, son tiers dans l'encre du titre d'une opération de ce bloc (L152), et la facture
	 * qu'il règle. Le libellé de la banque ne
	 * paraît qu'à défaut de tiers : il s'ouvre souvent sur la formule de la banque (« VIR SEPA RECU »),
	 * et l'écran de rapprochement le montre entier pour qui veut vérifier (L88, piste A arbitrée le
	 * 2026-10-23). Le reste ferme la liste quand le plafond en a laissé. Un justificatif
	 * proposé n'a pas de numéro à lui : sa ligne dit sa nature à la place.
	 */
	private function getReconciliation(array $values): string {

		$h = \dashboard\DashboardUi::getValue(\util\TextUi::number($values['count']), p("paiement à rapprocher", "paiements à rapprocher", $values['count']));

		$rows = '';

		foreach($values['payments'] as $payment) {

			$label = '<b class="color-text">'.self::getLabel($payment).'</b>';
			$label .= '<div class="util-annotation">'.self::getNumber($payment).'</div>';

			$cells = \main\DesignUi::getVignette('div', \util\DateUi::calendar($payment['date']), '<div>'.$label.'</div>');
			$cells .= '<div><b>'.\util\TextUi::money($payment['amount']).'</b></div>';

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		$others = $values['count'] - count($values['payments']);

		if($others > 0) {
			$rows .= \main\DesignUi::getRow('div', '<div>'.p("{value} autre paiement", "{value} autres paiements", $others, ['value' => $others]).'</div>');
		}

		$h .= \main\DesignUi::getRows($rows);

		return $h;

	}

	/**
	 * Le solde en grand, à l'euro comme tout montant en titre de l'accueil quand l'opération garde ses
	 * centimes (L152), à la date de la lecture de la banque, puis les dernières opérations : leur date
	 * en pastille de calendrier, leur libellé tel que l'écran des opérations le rend, par la même
	 * routine (`CashflowUi::getMemo()`), et leur montant signé en gras, un débit en rouge et un crédit à
	 * la couleur que lui donne l'écran des opérations (L147). Sans solde, la carte commence aux
	 * opérations. Une opération sans date garde sa place dans la colonne, la pastille vide.
	 */
	private function getAccount(array $values): string {

		$h = '';

		if($values['balance'] !== NULL) {
			$h .= \dashboard\DashboardUi::getValue(\util\TextUi::money($values['balance']['amount'], precision: 0), self::getBalanceLabel($values['balance']).self::getConnection($values['balance']['connection']));
		}

		if($values['operations'] !== []) {

			\Asset::css('bank', 'cashflow.css');

			$rows = '';

			foreach($values['operations'] as $operation) {

				$eCashflow = new Cashflow([
					'memoTitle' => $operation['memoTitle'],
					'memoNature' => $operation['memoNature'],
					'memoMotif' => $operation['memoMotif'],
					'memoReferences' => $operation['memoReferences']
				]);

				$cells = \main\DesignUi::getVignette('div', \util\DateUi::calendar($operation['date']), '<div>'.CashflowUi::getMemo($eCashflow).'</div>');
				$cells .= '<div><b class="'.(($operation['amount'] > 0) ? 'color-success' : 'color-danger').'">'.\util\TextUi::money($operation['amount']).'</b></div>';

				$rows .= \main\DesignUi::getRow('div', $cells);

			}

			$h .= \main\DesignUi::getRows($rows);

		}

		return $h;

	}

	/**
	 * Un solde que la banque ne met plus à jour le dit, dans le badge de l'état que l'écran des
	 * opérations explique et répare.
	 */
	private static function getConnection(?string $connection): string {

		if($connection === NULL) {
			return '';
		}

		return match($connection) {
			DashboardLib::CONNECTION_MUTE => ' <span class="badge badge-danger">'.s("connexion perdue").'</span>',
			DashboardLib::CONNECTION_RENEW => ' <span class="badge badge-warning">'.s("connexion à renouveler").'</span>'
		};

	}

	private static function getBalanceLabel(array $balance): string {

		if($balance['accounts'] === 1) {

			return ($balance['date'] === NULL) ?
				s("solde du compte") :
				s("solde au {date}", ['date' => \util\DateUi::numeric($balance['date'], \util\DateUi::DATE)]);

		}

		return ($balance['date'] === NULL) ?
			s("solde des {value} comptes", ['value' => $balance['accounts']]) :
			s("solde des {value} comptes au {date}", ['value' => $balance['accounts'], 'date' => \util\DateUi::numeric($balance['date'], \util\DateUi::DATE)]);

	}

	private static function getLabel(array $payment): string {

		if($payment['customer'] !== NULL) {
			return encode($payment['customer']);
		}

		if($payment['memo'] !== NULL) {
			return encode($payment['memo']);
		}

		return \cash\CashUi::getText($payment['cashSource'], $payment['cashType'], date: $payment['date']);

	}

	private static function getNumber(array $payment): string {

		if($payment['proof']) {
			return s("Justificatif");
		}

		return ($payment['number'] === NULL) ? s("Sans numéro") : encode($payment['number']);
	}

}
?>

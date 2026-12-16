<?php
namespace invoicing;

class LineShare extends LineShareElement {

	/** L'index de la part laissée dans le compte de la ligne de frais, à côté des ids des lignes de bien. */
	const CHARGE = 'charge';

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * La somme des parts d'une ligne de frais se juge sur une part qui les porte toutes, construite pour elle
	 * seule par `LineShareLib::distribute()` sous la liste `sum` : une part postée ne connaît pas les autres.
	 * Elle doit faire le HT de la ligne au centime (I4c), sinon une partie de la livraison sortirait de la
	 * facture, ou y entrerait deux fois.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('amount')
			->addAfterCheck('sum', function(float $amount, \PropertyList $l, string $wrapper): bool {

				if($l->for !== LineShareLib::SUM) {
					return TRUE;
				}

				$this['line']->expects(['netPriceExcludingVat']);

				$total = (float)$this['line']['netPriceExcludingVat'];

				if(round($amount, 2) !== round($total, 2)) {
					throw new \FailException('invoicing\LineShare::amount.sum', ['sum' => $amount, 'total' => $total], $wrapper);
				}

				return TRUE;

			});

	}

}
?>

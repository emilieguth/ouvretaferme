<?php
namespace projection;

class ProjectionLine extends ProjectionLineElement {

	public function canRead(): bool {

		$this->expects(['projection']);

		return $this['projection']->canRead();

	}

	/**
	 * Les étapes lisent ce que `ProjectionLib::prepareLine()` a posé sur la ligne avant la construction :
	 * ses sources, la possibilité d'une évolution sur la référence et celle des parts égales. `amount` se
	 * construit avant `variationPercent`, qui juge donc les deux ensemble. Une ligne qui ne se saisit qu'en
	 * montant l'exige seul, et son refus ne parle pas d'une évolution qu'elle ne propose pas. Un mois d'une
	 * ligne saisie mois par mois exige toujours son montant : il n'a ni évolution ni ligne préparée.
	 */
	public static function properties(\PropertyList $l): void {

		$l->property('amount')
			->required(function(\PropertyList $l): bool {

				$this->expects(['month']);

				if($this['month'] > 0) {
					return TRUE;
				}

				$this->expects(['acceptPercent']);

				return ($this['acceptPercent'] === FALSE);

			});

		$l->property('variationPercent')
			->addAfterCheck('amountOrPercent', function(?float $variationPercent, \PropertyList $l): bool {

				$this->expects(['acceptPercent']);

				if($l->isBuilt('amount') === FALSE or $this['acceptPercent'] === FALSE) {
					return TRUE;
				}

				return (($this['amount'] === NULL) !== ($variationPercent === NULL));

			})
			->addAfterCheck('percentReference', function(?float $variationPercent): bool {

				$this->expects(['acceptPercent']);

				return ($variationPercent === NULL or $this['acceptPercent']);

			});

		$l->property('source')
			->addAfterCheck('unknown', function(?string $source): bool {

				$this->expects(['sources']);

				return ($source === NULL or array_key_exists($source, $this['sources']));

			});

		// Revenir au découpage par défaut reste toujours possible, même quand il ne suit plus aucun profil
		$l->property('isSplitEqual')
			->addAfterCheck('splitReference', function(bool $isSplitEqual): bool {

				$this->expects(['acceptSplitEqual']);

				return ($isSplitEqual === FALSE or $this['acceptSplitEqual']);

			});

	}

}
?>

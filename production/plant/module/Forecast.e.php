<?php
namespace plant;

class Forecast extends ForecastElement {

	/**
	 * Les colonnes du tableau qui se trient, sous le nom que porte l'adresse : l'espèce, les deux prix moyens, le volume
	 * et les ventes de l'objectif, puis la surface, le volume et les ventes du plan de culture.
	 * Sur l'élément et non sur le Lib qui trie : l'adresse de l'écran, écrite par l'interface, lit le tri par défaut.
	 */
	const SORTS = ['plant', 'privatePrice', 'proPrice', 'quantity', 'salesForecast', 'area', 'harvestKept', 'salesSeries'];

	// Celles dont les valeurs s'additionnent entre les unités d'une espèce
	const SORTS_SUMMED = ['salesForecast', 'area', 'salesSeries'];

	const SORT_DEFAULT = 'plant';

	public static function getSelection(): array {

		return parent::getSelection() + [
			'plant' => ['fqn', 'name', 'vignette', 'storage', 'reference']
		];

	}

	/**
	 * Une prévision n'accepte d'être écrite que si sa ferme l'accepte.
	 *
	 * ⚠️ Sans cette délégation, la prévision d'une espèce d'une ferme école s'écrit depuis n'importe quel compte
	 * connecté : `Structure::canAnalyzeProduction()` ouvre la ferme école, et le droit de lire passe par la même porte
	 * que celui d'écrire. Mesuré le 2026-09-05.
	 *
	 * La règle est posée en `accept*` et non en `can*` parce qu'elle décrit l'état de la ferme et
	 * non le rôle du lecteur : `ModuleApi` n'appelle que les `accept*` (`framework/core/Api.php:446`,
	 * `572`, `640`). Même forme que `selling\Sale::acceptWrite()`.
	 */
	public function acceptWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->acceptWrite();

	}

	public function canRead(): bool {

		$this->expects(['structure']);

		return $this['structure']->canAnalyzeProduction();

	}

	public function canWrite(): bool {

		$this->expects(['structure']);

		return $this['structure']->canManage();

	}

	/**
	 * Un seul des deux canaux a un prix : tout le volume lui est vendu, et la répartition enregistrée ne compte
	 * pas, sans être effacée (décidé le 2026-11-30).
	 */
	public function hasSinglePrice(): bool {

		$this->expects(['privatePrice', 'proPrice']);

		return ($this['privatePrice'] === NULL) !== ($this['proPrice'] === NULL);

	}

	/**
	 * La part du volume d'un canal, en pour cent, qui compte dans les ventes : 100 ou 0 quand un seul canal a
	 * un prix, la part enregistrée sinon.
	 */
	public function getSalesPart(string $channel): int {

		$this->expects(['privatePrice', 'privatePart', 'proPrice', 'proPart']);

		if($this->hasSinglePrice()) {
			return ($this[$channel.'Price'] === NULL) ? 0 : 100;
		}

		return $this[$channel.'Part'];

	}

	/**
	 * Le chiffre d'affaires d'un volume, à la répartition et aux prix du prévisionnel (`getSalesPart()`). Le prix
	 * aux particuliers est celui qu'ils paient, TVA comprise : `$privateVatRate` l'en retire pour qui a besoin
	 * d'un montant hors taxes (le prévisionnel financier d'une structure redevable).
	 */
	public function getSales(float $harvest, float $privateVatRate = 0.0): float {

		return ($harvest * $this['proPrice'] * $this->getSalesPart('pro') / 100) +
			($harvest * $this['privatePrice'] * $this->getSalesPart('private') / 100 / (1 + $privateVatRate / 100));

	}


	/**
	 * L'année dont les ventes fondent les prix que la Saisie d'une saison propose de reprendre (`ForecastPriceLib`) :
	 * l'année civile d'avant, entière, quels que soient les mois que les séries de la saison couvrent.
	 */
	public static function getPriceYear(int $season): int {
		return $season - 1;
	}

	public static function properties(\PropertyList $l): void {

		$l->property('season')
			->replaceCheck(function(int $season): bool {

				$this->expects(['structure']);

				return $this['structure']->conf(\map\Configuration::class)->checkSeason($season);

			});

		$l->property('plant')
			->addAfterCheck('owned', function(\plant\Plant $ePlant): bool {

				$this->expects(['structure']);

				return \plant\Plant::model()
					->whereStructure($this['structure'])
					->exists($ePlant);

			});

		$l->property('proPart')
			->addAfterCheck('consistency', function(int $part, \PropertyList $l): bool {

				if(
					$l->hasProperty('privatePart') and
					$l->hasProperty('proPart')
				) {
					return ($this['privatePart'] + $part === 100);
				} else {
					return TRUE;
				}

			});

	}

}
?>

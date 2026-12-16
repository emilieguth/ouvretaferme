<?php
namespace map;

class Draw extends DrawElement {


	public function canRead(): bool {
		return TRUE;
	}

	public static function properties(\PropertyList $l): void {

		$l->property('season')
			->replaceCheck(function(int $season): bool {
				$this->expects(['structure']);
				return $this['structure']->conf(Configuration::class)->checkSeason($season);
			})
			// La console ne montre un jardin que dans ses saisons d'exploitation et celles de sa parcelle : un trait écrit hors d'elles n'aurait pas d'écran où se lire ni se reprendre
			->addAfterCheck('exploited', function(int $season): bool {

				$this->expects([
					'plot' => ['seasonFirst', 'seasonLast', 'zone' => ['seasonFirst', 'seasonLast']]
				]);

				$ePlot = $this['plot'];
				$eZone = $ePlot['zone'];

				return (
					($ePlot['seasonFirst'] === NULL or $ePlot['seasonFirst'] <= $season) and
					($ePlot['seasonLast'] === NULL or $ePlot['seasonLast'] >= $season) and
					($eZone['seasonFirst'] === NULL or $eZone['seasonFirst'] <= $season) and
					($eZone['seasonLast'] === NULL or $eZone['seasonLast'] >= $season)
				);

			});

		// Une planche se pose toujours à une place : seule la marque d'une saison effacée, sans planche, n'a ni coin ni angle
		$l->property('corner')
			->addAfterCheck('placed', fn(?array $corner): bool => ($corner !== NULL or $this['bed']->empty()))
			// Le type point accepte deux nombres quelconques : un coin hors de la Terre n'aurait aucune place sur la carte
			->addAfterCheck('bounded', fn(?array $corner): bool => ($corner === NULL or (abs($corner[0]) <= 180 and abs($corner[1]) <= 90)));

		$l->property('angle')
			->addAfterCheck('placed', fn(?float $angle): bool => ($angle !== NULL or $this['bed']->empty()));

	}

}
?>
<?php
namespace overview;

/**
 * Les barèmes de `ThresholdLib` indexés par année doivent couvrir l'année du jour. Une année absente ne se voit pas
 * à l'écran : la tuile de l'onboarding et les cartes prennent alors leur texte sans chiffre, sans rien signaler.
 * Ce test rougit le 1er janvier de la première année non publiée, pour que le barème se relise au BOFIP
 * (BOI-BAREME-000044) avant qu'une structure ne voie disparaître son seuil.
 *
 * Les tables se trouvent par réflexion, pour qu'une table ajoutée demain soit contrôlée sans rouvrir ce fichier.
 *
 * Lancement : dev/test package=overview file=ThresholdYear
 */
class ThresholdYearTest extends \Test {

	public function testEveryYearTableCoversTheCurrentYear(): void {

		$year = \Clock::year();
		$tables = $this->getYearTables();

		$this->assertTrue(count($tables) >= 5, 'les cinq barèmes datés sont trouvés : micro-BIC, micro-BNC, micro-BA, limite du GAEC, réel normal');

		foreach($tables as $name => $values) {
			$this->assertTrue(array_key_exists($year, $values), 'ThresholdLib::'.$name.' n\'a pas de barème pour '.$year.' : le relire au BOFIP et l\'ajouter');
		}

	}

	/** Les constantes dont toutes les clés sont des années. */
	private function getYearTables(): array {

		$tables = [];

		foreach(new \ReflectionClass(ThresholdLib::class)->getConstants() as $name => $value) {

			if(is_array($value) === FALSE or $value === []) {
				continue;
			}

			$years = array_filter(array_keys($value), fn($key) => is_int($key) and $key >= 2000 and $key <= 2100);

			if(count($years) === count($value)) {
				$tables[$name] = $value;
			}

		}

		return $tables;

	}

}
?>

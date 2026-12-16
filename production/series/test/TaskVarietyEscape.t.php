<?php
namespace series;

/**
 * Le nom d'une variété s'affiche en texte dans le champ Variété d'une intervention.
 *
 * Le nom d'une variété est saisi par la structure, et jusqu'à trois variétés le champ les rend en
 * boutons radio : `FormUi::radios()` prend pour libellé la deuxième propriété d'un élément, ici son
 * nom, et le pose tel quel, seul `select()` l'échappe. Une variété nommée `<svg onload=…>` exécutait
 * son script chez chaque personne qui ouvrait une intervention de la culture.
 *
 * Décor : une culture de `SeriesFixtureTest` et deux tranches, dont les variétés se lisent par
 * `SliceLib::getVarietiesByCultivations()`, la lecture du champ, avant d'être renommées en mémoire.
 *
 * Lancement : dev/test package=series file=TaskVarietyEscape
 */
class TaskVarietyEscapeTest extends SeriesFixtureTest {

	const NAMES = [
		'<b>zz</b>Butternut',
		'<svg onload=zzXss=1>',
	];

	public function testVarietyNameIsEscaped(): void {

		$eCultivation = $this->getCultivation();
		$this->createSlice($eCultivation, $this->createVariety(), 50.0);
		$this->createSlice($eCultivation, $this->createVariety(), 50.0);

		['cVariety' => $cVariety] = SliceLib::getVarietiesByCultivations(new \Collection([$eCultivation]));

		if($this->assertDecorPresent($cVariety->count() === count(self::NAMES), 'deux variétés sur la culture du décor') === FALSE) {
			return;
		}

		$names = self::NAMES;

		foreach($cVariety as $eVariety) {
			$eVariety['name'] = array_shift($names);
		}

		$html = new TaskUi()->getVarietyField(new \util\FormUi(), new Task(), $cVariety);

		foreach(self::NAMES as $name) {
			$this->assertTrue(str_contains($html, encode($name)), 'la variété « '.$name.' » s\'affiche en texte');
			$this->assertFalse(str_contains($html, $name), 'la variété « '.$name.' » ne passe jamais en balise');
		}

	}

}
?>

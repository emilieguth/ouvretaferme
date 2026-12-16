<?php
namespace util;

/**
 * `DateUi::textual()` écrit l'année d'une date dans toutes les langues, sauf sous `DAY_MONTH`. Sans elle, une date
 * d'une autre année se lit comme une date de l'année en cours.
 */
class DateTextualYearTest extends \Test {

	const LANGS = ['fr_FR', 'en_GB', 'en_US', 'pt_PT', 'es_ES', 'el_GR'];

	public function testYearWrittenUnlessDayMonth() {

		$langSaved = \L::getLang();

		try {

			foreach(self::LANGS as $lang) {

				\L::setLang($lang);

				$this->assertTrue(str_contains(DateUi::textual('2019-03-21', DateUi::DATE), '2019'), $lang.', DATE');
				$this->assertFalse(str_contains(DateUi::textual('2019-03-21', DateUi::DAY_MONTH), '2019'), $lang.', DAY_MONTH');

			}

		} finally {
			\L::setLang($langSaved);
		}

	}

}
?>

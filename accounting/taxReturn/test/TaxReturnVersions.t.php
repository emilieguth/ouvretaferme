<?php
namespace taxReturn;

/**
 * Veille sur le millésime de la liasse fiscale.
 *
 * La DGFiP republie chaque formulaire de la liasse chaque année, parfois avec des cases en plus, en moins,
 * ou des seuils changés, et la liasse ne connaît qu'un millésime par formulaire (TaxReturnLib::FORMS). Rien ne nous
 * prévient : c'est ce test qui le fait, en devenant rouge chaque mois de mars tant que le millésime
 * de l'année n'est pas transcrit.
 *
 * Il échoue donc volontairement au fil du temps, sans qu'aucun code n'ait changé. Ce n'est pas une
 * régression : c'est le rappel annuel, doublé d'une alerte sur le Discord de l'équipe (cf. le cron
 * de veille des formulaires), comme la veille des formulaires de TVA (vat/test/CerfaVersions.t.php). Les
 * deux s'appuient sur TaxReturnLib::getMissingYear().
 *
 * Lancement : dev/test package=taxReturn file=TaxReturnVersions
 */
class TaxReturnVersionsTest extends \Test {

	public function testYearFollowsTheCalendar(): void {

		foreach(array_keys(TaxReturnLib::FORMS) as $form) {

			// PHP range la clé '2139' en entier, et les formulaires se comparent en chaînes
			$form = (string)$form;

			$missing = TaxReturnLib::getMissingYear($form);

			$checks = match($form) {
				TaxReturnLib::FORM_2139 => "  - la 2139-SD et ses annexes 2139-A, 2139-B, 2139-Bis, 2139-C, 2139-D, 2139-E et 2139-Ter, case par case contre le millésime précédent ;\n"
					."  - les seuils du cadre G, à déclarer pour le nouveau millésime dans DeclarationLib::GENERAL_EXPENSES_THRESHOLDS ;\n"
					."  - la date de dépôt ;\n"
					."  - la notice des contrôles (volume IV) que cite ControlLib.\n",
				TaxReturnLib::FORM_2065_2033 => "  - les tableaux 2033-A, 2033-B, 2033-C, 2033-D et 2033-E, case par case contre Form2033_2026Lib ;\n"
					."  - le chiffre d'affaires au-delà duquel le 2033-E est dû, Form2033_2026Lib::VALUE_ADDED_THRESHOLD.\n",
				TaxReturnLib::FORM_2143 => "  - la 2143-SD et ses annexes 2144, 2145, 2146 et 2146-bis, case par case contre Form2143_2026Lib.\n",
			};

			$this->assertEquals(
				NULL,
				$missing,
				"Millésime manquant de la ".$form." : ".$missing.". La liasse sert encore celui de ".TaxReturnLib::getFormYear($form).".\n"
				."Vérifier sur impots.gouv.fr (rubrique Recherche de formulaires) si le nouveau millésime est paru, puis relire :\n"
				.$checks
				."Puis monter le millésime de la ".$form." dans TaxReturnLib::FORMS."
			);

		}

	}

	/**
	 * Rien ne se dit avant mars, quand la DGFiP n'a encore rien publié de l'année, puis l'alerte se répète
	 * chaque mois tant que le millésime connu n'a pas suivi, y compris en janvier et février de l'année d'après.
	 */
	public function testCalendar(): void {

		foreach(array_keys(TaxReturnLib::FORMS) as $form) {

			$form = (string)$form;
			$year = TaxReturnLib::getFormYear($form);

			$this->assertEquals(NULL, TaxReturnLib::getMissingYear($form, $year + 1, 2), $form.', février : on laisse à la DGFiP le temps de publier');
			$this->assertEquals($year + 1, TaxReturnLib::getMissingYear($form, $year + 1, 3), $form.', mars : le millésime de l\'année est attendu');
			$this->assertEquals($year + 1, TaxReturnLib::getMissingYear($form, $year + 1, 12), $form.', l\'alerte se répète jusqu\'à la fin de l\'année');
			$this->assertEquals($year + 1, TaxReturnLib::getMissingYear($form, $year + 2, 1), $form.', en janvier, le millésime de l\'an passé manque toujours');
			$this->assertEquals(NULL, TaxReturnLib::getMissingYear($form, $year, 3), $form.', le millésime connu est celui de l\'année : rien');
			$this->assertEquals(NULL, TaxReturnLib::getMissingYear($form, $year - 1, 10), $form.', un millésime en avance sur l\'année : rien');

		}

	}

}
?>

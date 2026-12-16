<?php
namespace amap;

/**
 * Les pastilles d'aide des écrans d'une AMAP (`HelpUi`, `StartLib::hasHelp()`).
 *
 * Ce qui s'y prouve, sur la donnée que la pastille lit et non sur son rendu :
 * 1. chaque écran mène à une leçon que l'aide connait (`\learning\HelpUi::LESSONS`) ou qu'elle attend
 *    (`HelpUi::AWAITED`), jamais aux deux, et chaque leçon attendue sert un écran ;
 * 2. une leçon attendue n'a pas de lien, et sa pastille ne laisse rien, ni bouton ni espace ;
 * 3. la même leçon ajoutée à la liste de l'aide allume la pastille de ses écrans, sans autre code ;
 * 4. le lien mène à la leçon, et à sa partie quand l'écran en nomme une ;
 * 5. sous le drapeau éteint, aucune AMAP n'a de pastille ;
 * 6. trois mois de date à date depuis la création de l'AMAP : la veille de l'échéance oui, le jour
 *    même non, et une AMAP née un 30 novembre s'arrête au 28 février.
 *
 * Tout se monte en mémoire : la règle ne lit que la date de création de l'AMAP et le drapeau. Rien
 * n'est écrit, d'où l'absence de décor et de transaction.
 * Lancement : dev/test package=amap file=Help
 */
class HelpTest extends \Test {

	private \Closure $enabledInitial;

	public function setUp(): void {
		$this->enabledInitial = AmapSetting::getEnabled();
		AmapSetting::setEnabled(fn(\user\User $eUser): bool => TRUE);
	}

	public function tearDown(): void {
		AmapSetting::setEnabled($this->enabledInitial);
	}

	public function testScreensPointKnownLessons(): void {

		foreach(HelpUi::SCREENS as $screen => [$lesson]) {

			$known = array_key_exists($lesson, \learning\HelpUi::LESSONS);
			$awaited = in_array($lesson, HelpUi::AWAITED, TRUE);

			$this->assertTrue($known xor $awaited, $screen.' mène à '.$lesson.', que l\'aide '.($known ? 'connait et attend à la fois' : 'ne connait pas et n\'attend pas'));

		}

		$lessons = array_column(HelpUi::SCREENS, 0);

		foreach(HelpUi::AWAITED as $lesson) {
			$this->assertTrue(in_array($lesson, $lessons, TRUE), 'la leçon attendue '.$lesson.' ne sert aucun écran');
		}

	}

	public function testAwaitedLessonStaysOff(): void {

		// Une leçon qui sort de l'aide éteint les écrans qui y mènent : sans leçon attendue, l'épreuve retire
		// amap-distributions des leçons passées à getUrl().
		$lessons = \learning\HelpUi::LESSONS;
		unset($lessons['amap-distributions']);

		foreach(['distributions', 'sheet'] as $screen) {
			$this->assertEquals(NULL, HelpUi::getUrl($screen, $lessons), $screen.' mène à une leçon que l\'aide ne connait plus');
		}

		foreach($this->getScreensAwaited() as $screen) {

			$this->assertEquals(NULL, HelpUi::getUrl($screen), $screen.' mène à une leçon que l\'aide ne connait pas');
			$this->assertEquals('', HelpUi::getButton($screen, TRUE), $screen.' pose une pastille sans leçon');
			$this->assertEquals('Titre', HelpUi::getTitle('Titre', $screen, TRUE), $screen.' laisse un espace après son titre');

		}

	}

	public function testLessonAddedLightsUp(): void {

		$lessons = \learning\HelpUi::LESSONS + array_fill_keys(HelpUi::AWAITED, 1);

		foreach($this->getScreensAwaited() as $screen) {

			$anchor = HelpUi::SCREENS[$screen][1];
			$url = HelpUi::getUrl($screen, $lessons);

			$this->assertTrue($url !== NULL, $screen.' reste éteint quand sa leçon entre dans l\'aide');

			if($anchor !== NULL) {
				$this->assertTrue(str_ends_with((string)$url, '#section-'.$anchor), $screen.' perd sa partie');
			}

		}

	}

	public function testUrlReachesSection(): void {

		foreach(HelpUi::SCREENS as $screen => [$lesson, $anchor]) {

			if(array_key_exists($lesson, \learning\HelpUi::LESSONS) === FALSE) {
				continue;
			}

			$expected = \learning\HelpUi::url($lesson).($anchor === NULL ? '' : '#section-'.$anchor);

			$this->assertEquals($expected, HelpUi::getUrl($screen), $screen.' ne mène pas à '.$lesson.($anchor === NULL ? '' : '#'.$anchor));

		}

		// La cible du lien est le contrat de la pastille : c'est elle que le clic suit.
		$this->assertTrue(str_contains(HelpUi::getButton('contract-publish', TRUE), 'href="'.HelpUi::getUrl('contract-publish').'"'), 'la pastille de « Publier » ne mène pas à sa partie');
		$this->assertEquals('', HelpUi::getButton('contract-publish', FALSE), 'une AMAP sans aide porte la pastille');

	}

	public function testFlagOff(): void {

		$this->setClock('2026-12-08 10:00:00');

		$eStructureAmap = new \structure\Structure(['createdAt' => '2026-12-01 09:00:00']);

		$this->assertTrue(StartLib::hasHelp($eStructureAmap), 'une AMAP d\'une semaine, sous le drapeau allumé');

		AmapSetting::setEnabled(fn(\user\User $eUser): bool => FALSE);

		$this->assertFalse(StartLib::hasHelp($eStructureAmap), 'sous le drapeau éteint, l\'AMAP garde ses pastilles');

	}

	public function testThreeMonths(): void {

		$this->assertEquals('2027-02-28', StartLib::getHelpEnd('2026-11-28 15:12:00'), 'de date à date');
		$this->assertEquals('2027-02-28', StartLib::getHelpEnd('2026-11-30 08:00:00'), 'née un 30 novembre, l\'échéance passe en mars');
		$this->assertEquals('2028-02-29', StartLib::getHelpEnd('2027-11-30 08:00:00'), 'une année bissextile garde le 29 février');
		$this->assertEquals('2027-03-31', StartLib::getHelpEnd('2026-12-31 23:59:00'), 'née un 31 décembre');
		$this->assertEquals('2026-04-30', StartLib::getHelpEnd('2026-01-31 08:00:00'), 'née un 31 janvier');

		$eStructureAmap = new \structure\Structure(['createdAt' => '2026-11-30 08:00:00']);

		$this->setClock('2027-02-27 23:59:00');
		$this->assertTrue(StartLib::hasHelp($eStructureAmap), 'la veille de l\'échéance, l\'AMAP perd ses pastilles');

		$this->setClock('2027-02-28 00:00:00');
		$this->assertFalse(StartLib::hasHelp($eStructureAmap), 'le jour de l\'échéance, l\'AMAP garde ses pastilles');

		$this->setClock('2026-11-30 08:00:00');
		$this->assertTrue(StartLib::hasHelp($eStructureAmap), 'le jour de sa création, l\'AMAP n\'a pas de pastille');

	}

	/** Les écrans dont la leçon est attendue. */
	private function getScreensAwaited(): array {
		return array_keys(array_filter(HelpUi::SCREENS, fn(array $lesson) => in_array($lesson[0], HelpUi::AWAITED, TRUE)));
	}

}
?>

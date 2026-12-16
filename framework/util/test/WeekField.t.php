<?php
namespace util;

/**
 * Ce que postent FormUi::week() et FormUi::weeks(), et ce que leur ligne de valeur annonce.
 *
 * Les champs postés sont le contrat : une page lit la semaine sous le nom du champ, au format 2026-W14, et
 * seriesWrite.js écrit le numéro et l'année par leurs champs cachés `data-fallback`.
 *
 * Lancement : dev/test package=util file=WeekField
 */
class WeekFieldTest extends \Test {

	public function testWeekPostsItsValue() {

		$document = $this->parse(new FormUi()->week('planned', '2026-W14'));

		$this->assertEquals('2026-W14', $this->value($document, 'planned'), 'la semaine postée sous le nom du champ');
		$this->assertEquals('14', $this->value($document, 'plannedWeek'), 'le numéro, que seriesWrite.js écrit');
		$this->assertEquals('2026', $this->value($document, 'plannedYear'), 'l\'année, que seriesWrite.js écrit');
		$this->assertEquals(0, $document->querySelectorAll('input:not([type="hidden"])')->length, 'la semaine ne se tape plus');
		$this->assertEquals(1, $document->querySelectorAll('[data-dropdown-id$="-week-list"] .field-week-selector')->length, 'le calendrier s\'ouvre depuis la ligne de valeur');

	}

	public function testWeekWithYearOnly() {

		$document = $this->parse(new FormUi()->week('planned', 2026));

		$this->assertEquals('', $this->value($document, 'plannedWeek'), 'une année seule ne donne aucun numéro');
		$this->assertEquals('2026', $this->value($document, 'plannedYear'), 'l\'année reste, pour ouvrir le calendrier sur elle');

	}

	public function testWeekDisabled() {

		$document = $this->parse(new FormUi()->week('planned', '2026-W14', ['disabled']));

		$this->assertEquals(3, $document->querySelectorAll('input[type="hidden"][disabled]')->length, 'un champ inactif ne poste rien, comme task.js le veut');

	}

	public function testCalendarDisplay() {

		$document = $this->parse(new FormUi()->week('planned', '2026-W14', ['display' => 'calendar']));

		$this->assertEquals(0, $document->querySelectorAll('.field-week-line, .dropdown-list')->length, 'posé à plat, le calendrier n\'a ni ligne ni liste');
		$this->assertEquals(1, $document->querySelectorAll('.field-week-wrapper > .field-week-selector')->length, 'le calendrier est dans le champ');
		$this->assertEquals('2026-W14', $this->value($document, 'planned'));

	}

	public function testUnknownDisplay() {

		try {
			new FormUi()->week('planned', '2026-W14', ['display' => 'ribbon']);
			$this->assertTrue(FALSE, 'un affichage inconnu est refusé');
		} catch(\UnhandledMatchError) {
			$this->assertTrue(TRUE);
		}

	}

	/**
	 * Un champ semaine ne rend pas ses mois cliquables, et le mois d'une navigation garde le lien que pose
	 * l'appelant (`linkMonths`).
	 */
	public function testMonths() {

		$week = $this->parse(new FormUi()->week('planned', '2026-W14'));
		$navigation = $this->parse(FormUi::weekSelector(2026, '/series?week=__CURRENT__', '/series?month=__CURRENT__', showYear: FALSE));

		$this->assertEquals(0, $week->querySelectorAll('a.field-week-selector-month')->length, 'aucun mois cliquable pour une semaine');
		$this->assertEquals(0, $navigation->querySelectorAll('a.field-week-selector-month[onclick]')->length, 'le mois d\'une navigation garde son lien');
		$this->assertEquals('/series?month=11', $navigation->querySelector('a.field-week-selector-month[data-month="11"]')->getAttribute('href'));
		$this->assertEquals(0, $week->querySelectorAll('a.field-week-selector-bubble:not([tabindex="0"])')->length, 'une semaine sans adresse est atteinte au clavier par son tabindex');
		$this->assertEquals(0, $navigation->querySelectorAll('a.field-week-selector-bubble[tabindex]')->length, 'une semaine à adresse n\'en a pas besoin');

	}

	/**
	 * Les dates suivent l'année de la semaine, et non l'année en cours.
	 */
	public function testLabelDates() {

		$this->setClock('2026-12-02 10:00:00');

		$this->assertEquals(['Semaine 10', '8 au 14 mars 2027'], FormUi::getWeekLabel('2027-W10'));
		$this->assertEquals(['Semaine 1', '29 décembre 2025 au 4 janvier 2026'], FormUi::getWeekLabel('2026-W01'));
		$this->assertEquals(['Semaine 15', '6 au 12 avril 2026'], FormUi::getWeekLabel('2026-W15'));
		$this->assertEquals(['Semaine 14', '30 mars au 5 avril'], FormUi::getWeekLabel('2026-W14', withYear: FALSE));
		$this->assertEquals(NULL, FormUi::getWeekLabel(NULL));

		$document = $this->parse(new FormUi()->week('planned', '2027-W10'));

		$this->assertEquals('8 au 14 mars 2027', $document->querySelector('.field-week-line-dates')->textContent, 'la ligne de valeur annonce les dates de 2027');

	}

	/**
	 * FormUi::weeks() poste une semaine par entrée sous `{$name}[]`, triées et sans doublon, et rien pour une liste vide :
	 * une entrée vide serait refusée par la règle des semaines de Cultivation::harvestWeeksExpected.
	 */
	public function testWeeksPosts() {

		$document = $this->parse(new FormUi()->weeks('harvest', ['2026-W27', '2026-W26', '2026-W27']));

		$this->assertEquals(['2026-W26', '2026-W27'], $this->values($document, 'harvest[]'), 'une entrée par semaine, triées, sans doublon');
		$this->assertEquals(1, $document->querySelectorAll('template.field-weeks-input')->length, 'le modèle des entrées que le script récrit');

		$document = $this->parse(new FormUi()->weeks('harvest'));

		$this->assertEquals([], $this->values($document, 'harvest[]'), 'une liste vide ne poste rien, pas même une entrée vide');

		$document = $this->parse(new FormUi()->weeks('harvest', ['2026-W26'], ['disabled']));

		$this->assertEquals(1, $document->querySelectorAll('input[name="harvest[]"][disabled]')->length, 'un champ inactif ne poste rien');

	}

	/**
	 * Le calendrier s'ouvre sur l'année de la première semaine, ses mois sont cliquables, et posé à plat il n'a ni ligne ni
	 * liste.
	 */
	public function testWeeksCalendar() {

		$this->setClock('2026-12-02 10:00:00');

		$document = $this->parse(new FormUi()->weeks('harvest', ['2025-W02', '2024-W50'], ['display' => 'calendar']));

		$this->assertEquals(0, $document->querySelectorAll('.field-week-line, .dropdown-list')->length, 'posé à plat, le calendrier n\'a ni ligne ni liste');
		$this->assertEquals('2024', $document->querySelector('.field-weeks-wrapper > .field-week-selector')->getAttribute('data-year'), 'l\'année de la première semaine');
		$this->assertEquals(12, $document->querySelectorAll('a.field-week-selector-month[onclick]')->length, 'un clic sur un mois ajoute ou retire ses semaines');

		$document = $this->parse(new FormUi()->weeks('harvest'));

		$this->assertEquals('2026', $document->querySelector('.field-week-selector')->getAttribute('data-year'), 'sans semaine, l\'année en cours');
		$this->assertEquals(1, $document->querySelectorAll('.field-weeks-list[data-dropdown-keep] .field-week-selector')->length, 'la liste reste ouverte d\'un clic à l\'autre');

	}

	/**
	 * Les plages se lisent au fil des lundis : deux plages qui se touchent se fondent, une semaine absente coupe, le passage
	 * d'une année à l'autre suit la semaine 53 quand l'année en a une, et une semaine 53 qui n'existe pas est écartée.
	 */
	public function testWeekRanges() {

		$this->assertEquals([['2026-W26', '2026-W31']], FormUi::getWeekRanges(['2026-W29', '2026-W30', '2026-W31', '2026-W26', '2026-W27', '2026-W28']), 'deux plages qui se touchent se fondent');
		$this->assertEquals([['2026-W26', '2026-W27'], ['2026-W29', '2026-W31']], FormUi::getWeekRanges(['2026-W26', '2026-W27', '2026-W29', '2026-W30', '2026-W31']), 'une semaine absente coupe la plage');
		$this->assertEquals([['2024-W52', '2025-W01']], FormUi::getWeekRanges(['2024-W52', '2025-W01']), '2024 n\'a pas de semaine 53');
		$this->assertEquals([['2026-W52', '2027-W01']], FormUi::getWeekRanges(['2026-W52', '2026-W53', '2027-W01']), '2026 a une semaine 53');
		$this->assertEquals([['2026-W52', '2026-W52'], ['2027-W01', '2027-W01']], FormUi::getWeekRanges(['2026-W52', '2027-W01']), 'sans sa semaine 53, 2026 coupe la plage');
		$this->assertEquals([['2024-W52', '2025-W01']], FormUi::getWeekRanges(['2024-W52', '2024-W53', '2025-W01', '2026-W00', '2026-W5', '']), 'une semaine qui n\'existe pas est écartée');
		$this->assertEquals([], FormUi::getWeekRanges([]));

		$document = $this->parse(new FormUi()->weeks('harvest', ['2024-W52', '2024-W53']));

		$this->assertEquals(['2024-W52'], $this->values($document, 'harvest[]'), 'le champ ne propose jamais une semaine qui n\'existe pas');

	}

	/**
	 * Les libellés des deux cas de la planche, le fenouil et le chou de Bruxelles, et d'une plage qui passe l'année.
	 */
	public function testWeeksLabel() {

		$fennel = ['2026-W26', '2026-W27', '2026-W28', '2026-W29', '2026-W30', '2026-W31', '2026-W39', '2026-W40', '2026-W41', '2026-W42', '2026-W43', '2026-W44'];
		$sprouts = ['2024-W49', '2024-W50', '2025-W01', '2025-W02', '2025-W03', '2025-W04', '2025-W05'];

		$this->assertEquals('26 à 31, 39 à 44 · 12 semaines en 2026', FormUi::getWeeksLabel($fennel));
		$this->assertEquals('49 à 50 · 2024, 1 à 5 · 2025 · 7 semaines, de 2024 à 2025', FormUi::getWeeksLabel($sprouts), 'l\'année dans chaque jeton dès deux années');
		$this->assertEquals('52 · 2026 à 1 · 2027 · 3 semaines, de 2026 à 2027', FormUi::getWeeksLabel(['2026-W52', '2026-W53', '2027-W01']), 'une plage qui passe l\'année');
		$this->assertEquals('14 · 1 semaine en 2026', FormUi::getWeeksLabel(['2026-W14']));
		$this->assertEquals('Choisir les semaines', FormUi::getWeeksLabel([]));

	}

	/**
	 * Le calendrier de plusieurs semaines vient seul, sans tête : ni jetons ni compte, les plages se lisent sur ses
	 * semaines. Ouvert au-dessus de la page, un calendrier porte la croix qui le ferme, et la garde d'une année à
	 * l'autre ; posé à plat, il n'en a pas.
	 */
	public function testWeeksCalendarAlone() {

		foreach([[], ['display' => 'calendar']] as $attributes) {
			$document = $this->parse(new FormUi()->weeks('harvest', ['2026-W27', '2026-W28', '2026-W40'], $attributes));
			$this->assertEquals(0, $document->querySelectorAll('.field-weeks-head, .field-week-range, .field-weeks-total')->length, 'ni jetons ni compte au-dessus du calendrier');
		}

		$line = $this->parse(new FormUi()->weeks('harvest', ['2026-W27']));
		$flat = $this->parse(new FormUi()->weeks('harvest', ['2026-W27'], ['display' => 'calendar']));
		$week = $this->parse(new FormUi()->week('planned', '2026-W14'));
		$weekFlat = $this->parse(new FormUi()->week('planned', '2026-W14', ['display' => 'calendar']));

		$this->assertEquals(1, $line->querySelectorAll('.field-weeks-list .field-week-selector-title > a.util-sheet-close[onclick]')->length, 'la croix du calendrier de plusieurs semaines ouvert au-dessus de la page');
		$this->assertEquals(1, $week->querySelectorAll('.dropdown-list .field-week-selector-title > a.util-sheet-close[onclick]')->length, 'la croix du calendrier d\'une semaine ouvert au-dessus de la page');
		$this->assertEquals(0, $flat->querySelectorAll('.util-sheet-close')->length, 'aucune croix sur le calendrier à plat');
		$this->assertEquals(0, $weekFlat->querySelectorAll('.util-sheet-close')->length, 'aucune croix sur le calendrier d\'une semaine à plat');
		$this->assertEquals(2, $line->querySelectorAll('a.field-week-selector-navigation[post-close="1"]')->length, 'le changement d\'année garde la croix');
		$this->assertEquals(0, $flat->querySelectorAll('[post-close]')->length, 'le calendrier à plat ne la demande pas au changement d\'année');

	}

	private function values(\Dom\HTMLDocument $document, string $name): array {
		return array_map(fn($node) => $node->getAttribute('value'), iterator_to_array($document->querySelectorAll('input[name="'.$name.'"]')));
	}

	private function parse(string $html): \Dom\HTMLDocument {
		return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
	}

	private function value(\Dom\HTMLDocument $document, string $name): ?string {
		return $document->querySelector('input[name="'.$name.'"]')?->getAttribute('value') ?? '';
	}

}
?>

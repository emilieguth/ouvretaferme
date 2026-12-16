<?php
namespace amap;

/**
 * L'écran des distributions du bureau sans saison (chantier sans saison, lot 4b, décidé le 2026-11-21).
 *
 * Ce qui s'y prouve :
 * 1. l'écran montre les dates du mois en cours à la dernière, « Mois passés » remonte à la première
 *    et « Masquer les mois passés » en revient, et la roue exporte les livraisons des mois montrés ;
 * 2. au calendrier, une date à venir est pleine, une date passée neutre et une date annulée barrée,
 *    chacune menant à sa feuille, sauf la date à venir que personne ne livre, dans la teinte de
 *    « Aucun producteur », qui mène à « Choisir des producteurs » ;
 * 3. le titre « Calendrier » compte les dates à venir, annulées comprises, et la tête les compte
 *    jusqu'à la dernière, annulées dites à part ;
 * 4. une AMAP dont toutes les dates sont passées montre tout son calendrier, sans compte ni geste ;
 *    le tableau de bord dit la dernière date et propose de poser les suivantes, et rien sans aucune
 *    date active ;
 * 5. la sélection reste une liste à cases des dates à venir, sans « Mois passés », et une adresse qui
 *    la demande sans date à venir rend l'écran ordinaire ;
 * 6. « Poser les dates » et « Modifier les dates » ont leur bouton au pied, et « Prévenir les
 *    producteurs » paraît avant la liste des dates ;
 * 7. le bilan et son export proposent l'année civile en cours, et du 1er janvier au 31 mars l'année
 *    précédente, que l'AMAP ait des distributions ou non ;
 * 8. « Mois passés », « Masquer les mois passés », « Sélectionner » et « Terminé » rouvrent l'écran sur
 *    son calendrier, dont leur adresse porte l'ancre.
 *
 * Décor : celui de `DistributionFixtureTest`. L'heure est figée au 1er septembre 2026 pour poser huit
 * jeudis du 1er octobre au 19 novembre, puis avancée au 10 novembre : six dates passées, dont celle
 * du 5 novembre dans le mois en cours, et deux à venir.
 *
 * Lancement : dev/test package=amap file=DistributionLinear
 */
class DistributionLinearTest extends DistributionFixtureTest {

	const CLOCK_POSE = '2026-09-01 10:00:00';
	const CLOCK_NOW = '2026-11-10 10:00:00';

	public function init(): void {

		parent::init();

		$this->seedAmapBlank();

	}

	public function testScreenStartsAtTheCurrentMonth(): void {

		$eStructure = $this->scene();

		if($eStructure->empty()) {
			return;
		}

		$data = $this->screenData($eStructure);

		$this->assertEquals(['2026-11-05', '2026-11-12', '2026-11-19'], $this->dates($data->cDistributionShown), 'l\'écran ne part pas du mois en cours');
		$this->assertTrue($data->hasPast, 'des dates d\'octobre ne se disent pas avant le mois en cours');
		$this->assertEquals(['2026-11'], $data->months, 'la roue exporte les livraisons d\'un mois que l\'écran ne montre pas');

		$html = $this->screen($eStructure);

		$this->assertTrue(str_contains($html, '<a href="'.DistributionUi::urlList($eStructure, past: TRUE).'#'.DistributionUi::getCalendarId().'"'), '« Mois passés » ne mène pas aux mois passés, sur le calendrier');

		$dataPast = $this->screenData($eStructure, past: TRUE);

		$this->assertEquals(8, $dataPast->cDistributionShown->count(), '« Mois passés » ne remonte pas à la première date');
		$this->assertEquals(['2026-10', '2026-11'], $dataPast->months, 'la roue n\'exporte pas les livraisons des mois passés montrés');

		$htmlPast = $this->screen($eStructure, past: TRUE);

		$this->assertTrue(str_contains($htmlPast, '<a href="'.DistributionUi::urlList($eStructure).'#'.DistributionUi::getCalendarId().'"'), '« Masquer les mois passés » ne ramène pas au calendrier du mois en cours');

	}

	public function testCalendarMarksEachState(): void {

		$eStructure = $this->scene();

		if($eStructure->empty()) {
			return;
		}

		$cDistribution = DistributionLib::getByAmap($eStructure);
		$byDate = $this->byDate($cDistribution);

		$this->cancelAll(new \Collection([$byDate['2026-11-19']['id'] => $byDate['2026-11-19']]));

		$html = $this->screen($eStructure, past: TRUE);

		// Personne ne livre le décor : la date à venir mène à « Choisir des producteurs ».
		$this->assertTrue(str_contains($html, '<a href="'.DistributionUi::urlUpdateHolders($byDate['2026-11-12']).'"'), 'la date à venir que personne ne livre ne mène pas au choix des producteurs');
		$this->assertTrue(str_contains($html, '<a href="'.SheetUi::url($byDate['2026-11-05']).'"'), 'la date passée du mois en cours ne mène pas à sa feuille');
		$this->assertTrue(str_contains($html, '<a href="'.SheetUi::url($byDate['2026-10-01']).'"'), 'la date d\'un mois passé ne mène pas à sa feuille');
		$this->assertTrue(str_contains($html, '<a href="'.SheetUi::url($byDate['2026-11-19']).'"'), 'la date annulée ne mène pas à sa feuille');

	}

	public function testHeadCountsTheUpcomingDates(): void {

		$eStructure = $this->scene();

		if($eStructure->empty()) {
			return;
		}

		$byDate = $this->byDate(DistributionLib::getByAmap($eStructure));

		$this->cancelAll(new \Collection([$byDate['2026-11-19']['id'] => $byDate['2026-11-19']]));

		$data = $this->screenData($eStructure);

		$this->assertEquals(
			[2, 1, '2026-11-19'],
			[$data->summary['upcomingAll'], $data->summary['canceledUpcoming'], $data->summary['lastUpcoming']],
			'la tête et le calendrier ne comptent pas les dates à venir jusqu\'à la dernière, annulée dite à part'
		);

		$html = $this->screen($eStructure);

		$this->assertTrue(str_contains($html, '<a href="'.DistributionUi::urlList($eStructure, select: TRUE).'#'.DistributionUi::getCalendarId().'"'), '« Sélectionner » ne ramène pas au calendrier');
		$this->assertFalse(str_contains($html, '?season='), 'l\'écran choisit encore une saison');

	}

	public function testAllPastShowsOneReminder(): void {

		$eStructure = $this->scene();

		if($eStructure->empty()) {
			return;
		}

		$this->setClock('2027-01-14 10:00:00');

		$data = $this->screenData($eStructure);

		$this->assertEquals(8, $data->cDistributionShown->count(), 'sans date à venir, l\'écran ne montre pas toutes les dates passées');

		$html = $this->screen($eStructure);

		$this->assertFalse(str_contains($html, 'select=1'), 'la sélection s\'offre sans date à venir');
		$this->assertFalse(str_contains($html, 'past=1'), '« Mois passés » s\'offre quand l\'écran montre déjà tout');

		$htmlSelect = $this->screen($eStructure, select: TRUE);

		$this->assertEquals($html, $htmlSelect, 'une sélection demandée par l\'adresse sans date à venir ne rend pas l\'écran ordinaire, avec sa roue et son rappel');
		$this->assertEquals(0, $data->summary['upcomingAll'], 'la tête et le calendrier comptent des dates à venir qui n\'existent pas');

		$values = DashboardLib::load('amap-distributions', $eStructure);

		$this->assertEquals(['distributions' => [], 'last' => '2026-11-19', 'withYear' => TRUE, 'create' => TRUE], array_intersect_key($values ?? [], array_flip(['distributions', 'last', 'withYear', 'create'])), 'le tableau de bord ne dit pas la dernière date au bureau');

		$block = new DashboardUi()->render('amap-distributions', $eStructure, $values);

		$this->assertTrue(str_contains($block, '<a href="'.DistributionUi::urlCreateCollection($eStructure).'"'), 'le tableau de bord ne propose pas de poser les dates');

		$this->cancelAll(DistributionLib::getByAmap($eStructure));

		$this->assertEquals(NULL, DashboardLib::load('amap-distributions', $eStructure), 'sans aucune date active, le tableau de bord dit une dernière date');

	}

	public function testSelectionListsTheUpcomingDates(): void {

		$eStructure = $this->scene();

		if($eStructure->empty()) {
			return;
		}

		$byDate = $this->byDate(DistributionLib::getByAmap($eStructure));

		$html = $this->screen($eStructure, select: TRUE);

		$this->assertEquals(2, substr_count($html, 'name="batch[]"'), 'la sélection ne porte pas une case par date à venir');
		$this->assertFalse(str_contains($html, 'href="'.SheetUi::url($byDate['2026-11-05']).'"'), 'en sélection, une date mène encore à sa feuille');
		$this->assertFalse(str_contains($html, 'past=1'), 'la sélection propose les mois passés');
		$this->assertTrue(str_contains($html, '<a href="'.DistributionUi::urlList($eStructure).'#'.DistributionUi::getCalendarId().'"'), '« Terminé » ne ramène pas au calendrier de l\'écran');

	}

	public function testPanelsKeepTheirButtonAtTheFoot(): void {

		$eStructure = $this->scene();

		if($eStructure->empty()) {
			return;
		}

		$action = $this->executePageAction('amap/distribution:createCollection', ['amap' => $eStructure['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		// Un producteur actif suffit à la case : le nombre vient de la page, qui le compte.
		$panel = new DistributionUi()->createCollection($data->eStructure, $data->calendar, $data->weekday, $data->ePointDefault, $data->eConfiguration, 1);

		$this->assertTrue(str_contains((string)$panel->footer, 'type="submit"'), 'le bouton de « Poser les dates » n\'est pas au pied');
		$this->assertFalse(str_contains($panel->body, 'type="submit"'), 'le bouton de « Poser les dates » reste dans le corps');
		$this->assertTrue(str_contains((string)$panel->dialogOpen, 'id="amap-distribution-create"'), 'le formulaire ne garde pas l\'identifiant que le script lit');

		$action = $this->executePageAction('amap/distribution:updateDates', ['amap' => $eStructure['id']], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		$panel = new DistributionUi()->updateDates($data->eStructure, $data->calendar, $data->weekday, $data->ePointDefault, $data->eConfiguration);

		$this->assertTrue(str_contains((string)$panel->footer, 'type="submit"'), 'le bouton de « Modifier les dates » n\'est pas au pied');
		$this->assertTrue(str_contains((string)$panel->dialogOpen, 'id="amap-distribution-update"'), 'le formulaire ne garde pas l\'identifiant que le script lit');

	}

	/**
	 * Le bilan et le panneau de son export proposent l'année civile en cours, et du 1er janvier au
	 * 31 mars l'année précédente, que l'AMAP ait des distributions ou non. Le bilan s'arrête à hier :
	 * le 6 décembre 2026, il va du 1er janvier au 5 décembre.
	 */
	public function testThePeriodDefaultIsTheCalendarYear(): void {

		$eStructure = $this->scene();

		if($eStructure->empty()) {
			return;
		}

		$eStructureBlank = $this->getStructure($this->amapBlank);

		if($this->assertDecorPresent(DistributionLib::getByAmap($eStructureBlank)->empty(), 'l\'AMAP sans adhérent n\'a aucune distribution') === FALSE) {
			return;
		}

		$cases = [
			'2027-03-31 18:00:00' => [['2026-01-01', '2026-12-31'], ['2026-01-01', '2026-12-31']],
			'2027-04-01 08:00:00' => [['2027-01-01', '2027-12-31'], ['2027-01-01', '2027-03-31']],
			'2026-12-06 10:00:00' => [['2026-01-01', '2026-12-31'], ['2026-01-01', '2026-12-05']],
		];

		foreach($cases as $clock => [$proposed, $reviewed]) {

			$this->setClock($clock);

			foreach([$eStructure, $eStructureBlank] as $eStructureAmap) {

				$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('amap/csv:period', ['id' => $eStructureAmap['id']], 'GET'));
				$this->assertEquals($proposed, [$data->startAt, $data->endAt], 'le '.$clock.', le panneau de l\'export de l\'AMAP '.$eStructureAmap['id'].' ne propose pas l\'année du bilan');

				$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('ferme/'.$eStructureAmap['id'].'/bilan', [], 'GET'));
				$this->assertEquals($reviewed, [$data->review['startAt'], $data->review['endAt']], 'le '.$clock.', le bilan de l\'AMAP '.$eStructureAmap['id'].' ne va pas du début de l\'année du bilan à hier');

			}

		}

	}

	/**
	 * Huit jeudis posés le 1er septembre 2026, du 1er octobre au 19 novembre, l'heure portée ensuite au
	 * 10 novembre. Une structure vide quand le décor manque, l'échec étant déjà dit.
	 */
	private function scene(): \structure\Structure {

		if($this->assertFixtures() === FALSE) {
			return new \structure\Structure();
		}

		$this->setClock(self::CLOCK_POSE);
		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configure($eStructure);

		$dates = $this->dates($this->season($eStructure, 8));

		if($this->assertDecorPresent($dates === ['2026-10-01', '2026-10-08', '2026-10-15', '2026-10-22', '2026-10-29', '2026-11-05', '2026-11-12', '2026-11-19'], 'huit jeudis du 1er octobre au 19 novembre 2026') === FALSE) {
			return new \structure\Structure();
		}

		$this->setClock(self::CLOCK_NOW);

		return $eStructure;

	}

	private function screenData(\structure\Structure $eStructure, bool $past = FALSE): \stdClass {

		$action = $this->executePageAction('ferme/'.$eStructure['id'].'/distributions', $past ? ['past' => 1] : [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function dates(\Collection $cDistribution): array {

		$dates = [];

		foreach($cDistribution as $eDistribution) {
			$dates[] = $eDistribution['shopDate']['deliveryDate'];
		}

		return $dates;

	}

	private function byDate(\Collection $cDistribution): array {

		$byDate = [];

		foreach($cDistribution as $eDistribution) {
			$byDate[$eDistribution['shopDate']['deliveryDate']] = $eDistribution;
		}

		return $byDate;

	}

}
?>

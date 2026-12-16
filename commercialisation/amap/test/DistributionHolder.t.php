<?php
namespace amap;

/**
 * Qui tient la distribution : le producteur porte son calendrier, la désignation se posant depuis
 * sa fiche et jamais depuis la date (arbitrage, 21/09 23:51), ce que ça ouvre chez lui,
 * et ce que ça devient quand la date ou le rattachement change d'état.
 *
 * Ce qui s'y prouve :
 * 1. `synchronizeByProducer()` aligne le calendrier du producteur sur la liste posée : ce qui entre
 *    naît, ce qui n'y est plus part, rejouer la même liste n'écrit rien, une liste vide ne laisse
 *    plus rien tenu ;
 * 2. l'étape `designable` refuse une distribution hors de la liste désignable (passée, annulée, ou
 *    d'une autre AMAP), le schéma refuse l'absence de choix, et un POST imbriqué est écarté avant
 *    le cast ;
 * 3. `DistributionLib::getUpcomingByAmap()`, la liste désignable elle-même, exclut une date passée
 *    et une date annulée (`test/Distribution.t.php`, pas ici : c'est la garde de la Lib citée, pas
 *    celle de ce module) ;
 * 4. les droits : `canRead()` au collectif de l'AMAP, bureau et référent, et à personne d'autre ;
 *    `canWrite()` au bureau seul ; `acceptWrite()` faux sur une date annulée, sur une date passée et
 *    sur un producteur retiré, alors que le créneau se règle encore sur une date annulée
 *    (`Distribution::acceptUpdate()`) ;
 * 5. les comptes « à venir » : une date passée et une date annulée n'y sont pas, et `fillProducers()`
 *    dit la même chose que `countUpcomingByProducer()` ;
 * 6. un producteur retiré du collectif emporte ses désignations sans qu'aucune ligne soit effacée,
 *    et sa réactivation les retrouve ;
 * 7. la distribution du moment, sur l'écran du bureau, porte les producteurs qui la tiennent ; la
 *    fiche du producteur, vue du bureau, prépare les trois chiffres de « Les distributions qu'il
 *    livre » et son état vide porte le geste ; l'écran du producteur prépare la pile de ses dates, et
 *    son état vide ne lui propose pas de se désigner ;
 * 8. la chaîne de bout en bout, par les adresses du produit : le panneau part de la fiche du
 *    producteur, l'écriture refuse toute distribution hors de la liste désignable et ne rend que le
 *    bloc de la fiche ;
 * 9. les porteurs d'une date sortent triés par nom, et le refus d'une distribution porte le wrapper
 *    du groupe.
 *
 * Décor : `DistributionFixtureTest` (la boutique de l'AMAP, son point de retrait, le calendrier et
 * des dates posées par le chemin du produit), plus les rattachements que chaque méthode pose dans sa
 * propre transaction, et une **seconde AMAP semée par ce fichier pour lui seul, jamais configurée** :
 * le panneau fermé faute de date se prouve sur une AMAP qui n'a jamais reçu de
 * date, pas sur `$this->amap` dont le calendrier est réglé par d'autres méthodes de ce même
 * fichier. C'est la même règle que la seconde AMAP de `ReferentTest`, pour la même raison : une
 * prémisse posée par le test, pas empruntée à la fixture partagée.
 *
 * Lancement : dev/test package=amap file=DistributionHolder
 */
class DistributionHolderTest extends DistributionFixtureTest {

	const NAME_AMAP_EMPTY = 'zzTest E3 AMAP sans saison';

	const EMAIL_REFERENT = 'zztest.e3.referente@example.org';

	protected int $amapEmpty;

	/** La raison du refus du semis propre à ce fichier, rendue par assertFixtures(). */
	private ?string $emptyFailure = NULL;

	public function init(): void {

		parent::init();

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {
			$this->amapEmpty = $this->seedAmapEmpty()['id'];
		} catch(\Throwable $e) {
			$this->emptyFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		if($this->emptyFailure !== NULL) {
			$this->assertFail('semis de l\'AMAP sans saison refusé : '.$this->emptyFailure);
			return FALSE;
		}

		return TRUE;

	}

	public function testSynchronizeAlignsHeldDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);

		$eDistributionFirst = $cDistribution->first();
		$eDistributionSecond = $cDistribution->slice(1, 1)->first();

		$eProducer = $this->link($this->structureFirst);

		$this->hold($eProducer, $cDistribution, $eDistributionFirst);

		$this->assertEquals([$eDistributionFirst['id']], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), 'la date posée est tenue');

		// Rejouer la même liste : `synchronizeByProducer()` ne trouve rien à poser ni à retirer.
		$this->hold($eProducer, $cDistribution, $eDistributionFirst);

		$this->assertEquals([$eDistributionFirst['id']], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), 'rejouer la même liste n\'ajoute aucune ligne');

		$this->hold($eProducer, $cDistribution, $eDistributionFirst, $eDistributionSecond);

		$this->assertEquals([$eDistributionFirst['id'], $eDistributionSecond['id']], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), 'une seconde date s\'ajoute à la première');

		$this->hold($eProducer, $cDistribution, $eDistributionSecond);

		$this->assertEquals([$eDistributionSecond['id']], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), 'celle qui n\'est plus dans la liste est retirée');

		$this->hold($eProducer, $cDistribution);

		$this->assertEquals([], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), 'une liste vide ne laisse plus rien tenu');

	}

	/**
	 * Les porteurs d'une date se rendent rangés par nom, quel que soit l'ordre où ils ont été posés.
	 *
	 * ⚠️ Le décor pose « GAEC des Trois Fours » **avant** « Fournil du Chemin creux » exprès : semé
	 * dans l'ordre alphabétique, il aurait rendu le tri indiscernable de l'ordre des lignes SQL, et
	 * le tri déclaré par un chemin à trois niveaux, que `Collection::sort()` ne sait pas exprimer,
	 * était précisément inerte sans que rien ne le signale.
	 */
	public function testHoldersComeSortedByName(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);
		$eDistribution = $cDistribution->first();

		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);
		$eProducerThird = $this->link($this->producer);

		// Posés dans l'ordre inverse de l'alphabet : c'est l'ordre des lignes, donc celui que
		// `getByDistributions()` rend avant de trier.
		$this->hold($eProducerSecond, $cDistribution, $eDistribution);
		$this->hold($eProducerFirst, $cDistribution, $eDistribution);
		$this->hold($eProducerThird, $cDistribution, $eDistribution);

		$names = [];

		foreach(DistributionHolderLib::getByDistributions($eStructure, new \Collection([$eDistribution]))[$eDistribution['id']] as $eDistributionHolder) {
			$names[] = $eDistributionHolder['producer']['producer']['name'];
		}

		$this->assertEquals([self::NAME_PRODUCER, self::NAME_STRUCTURE_FIRST, self::NAME_STRUCTURE_SECOND], $names, 'les porteurs sortent par nom, et non dans l\'ordre où ils ont été posés');

	}

	public function testDesignableRefusesNonDesignableDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);
		$eDistribution = $cDistribution->first();
		$eDistributionOutside = $cDistribution->last();

		$cDistributionDesignable = new \Collection([$eDistribution['id'] => $eDistribution]);

		$this->assertEquals('', $this->prepareFail($cDistributionDesignable, $eDistribution['id']), 'une date de la liste désignable passe');
		$this->assertEquals('amap\\DistributionHolder::distribution.designable', $this->prepareFail($cDistributionDesignable, $eDistributionOutside['id']), 'une date qui n\'est pas dans la liste désignable est refusée : passée, annulée, ou d\'une autre AMAP');
		$this->assertEquals('amap\\DistributionHolder::distribution.check', $this->prepareFail($cDistributionDesignable, ''), 'aucun choix est refusé par le schéma');
		$this->assertEquals('amap\\DistributionHolder::distribution.check', $this->prepareFail($cDistributionDesignable, [$eDistribution['id']]), 'un POST imbriqué est écarté avant le cast');

	}

	/**
	 * Le refus se pose sur le groupe et non sur un champ : les cases partagent un seul nom, et
	 * `FormUi::group()` retire les crochets du nom du groupe.
	 */
	public function testRefusalLandsOnTheGroup(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configuredSeason($eStructure);

		$eProducer = $this->link($this->structureFirst);

		$panel = new DistributionUi()->updateHolder($eProducer, DistributionHolderLib::getHolderCalendarByProducer($eProducer, DistributionLib::getUpcomingByAmap($eStructure)))->body;

		// Le refus des cases et celui de la période se posent au même endroit, sous le calendrier que le
		// script masque quand la période est refusée.
		$this->assertTrue(str_contains($panel, 'data-wrapper="datesStartAt datesEndAt distributions"'), 'les refus ne s\'affichent pas sous le calendrier');
		$this->assertTrue(str_contains($panel, 'name="distributions[]"'), 'et les cases partagent un nom de tableau');

	}

	/**
	 * Le panneau que la route rend : le calendrier y est celui que la page a préparé sur les dates du
	 * producteur, une livraison qu'il a annulée y reste cochée sans se décocher, et l'origine n'y
	 * voyage que si l'adresse la porte. Le rythme lui-même est éprouvé par `ProducerDatesTest`.
	 */
	public function testThePanelCarriesWhatTheRoutePrepares(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$this->configuredSeason($eStructure);

		$eProducer = $this->link($this->structureFirst);

		$cDistributionDesignable = DistributionLib::getUpcomingByAmap($eStructure);

		if($this->assertDecorPresent($cDistributionDesignable->count() > 1, 'plusieurs dates désignables') === FALSE) {
			return;
		}

		$this->hold($eProducer, $cDistributionDesignable, ...array_values(iterator_to_array($cDistributionDesignable)));

		$eDistributionOff = $cDistributionDesignable->first();

		// Une livraison que le producteur a annulée reste désignée, mais ne se décoche plus. Écrite sans
		// `cancelDelivery()` (dispense des tests, CLAUDE.md) : seul son état compte ici, et le geste est
		// éprouvé par `DistributionHolderCancelTest`.
		$eDistributionHolder = DistributionHolder::model()
			->select('id')
			->whereProducer($eProducer)
			->whereDistribution($eDistributionOff)
			->get();
		$eDistributionHolder['status'] = DistributionHolder::CANCELED;
		DistributionHolderLib::update($eDistributionHolder, ['status']);

		$calendar = $this->calendar($eProducer, []);
		$day = $calendar['months'][substr($eDistributionOff['shopDate']['deliveryDate'], 0, 7)][$eDistributionOff['id']];

		$this->assertEquals(
			[TRUE, TRUE, DistributionHolder::CANCELED, $cDistributionDesignable->count()],
			[$day['isChecked'], $day['isLocked'], $day['lock'], $calendar['checked']],
			'sans rythme, la période couvre les dates désignables, toutes tenues, et la livraison annulée reste cochée et verrouillée'
		);

		$this->assertEquals(
			[FALSE, FALSE, 1],
			[
				str_contains($this->panel($eProducer, []), 'name="origin"'),
				str_contains($this->panel($eProducer, ['origin' => '']), 'name="origin"'),
				preg_match('/<input[^>]+name="origin"[^>]+value="distributions"/', $this->panel($eProducer, ['origin' => 'distributions']))
			],
			'le formulaire ne porte pas d\'origine quand l\'adresse n\'en a pas ou l\'a vide, et porte celle de l\'écran des distributions'
		);

	}

	/** Ce que la route du panneau des dates d'un producteur prépare. `$input` porte ce que l'adresse ajoute à l'identifiant. */
	private function panelData(Producer $eProducer, array $input): \stdClass {

		$action = $this->executePageAction('amap/producer:updateHolder', ['id' => $eProducer['id']] + $input, 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function calendar(Producer $eProducer, array $input): array {

		return $this->panelData($eProducer, $input)->calendar;

	}

	/** Le panneau rendu sur ce que sa route prépare, comme le fait `view/producer.v.php`. */
	private function panel(Producer $eProducer, array $input): string {

		$data = $this->panelData($eProducer, $input);

		return new DistributionUi()->updateHolder($data->e, $data->calendar, $data->origin)->body;

	}

	/**
	 * Le refus **transmet** le wrapper, il ne le laisse pas déduire du nom.
	 *
	 * ⚠️ Deux relectures ont conclu l'inverse en une heure, chacune par un chemin différent, en lisant
	 * la branche `if($wrapper === NULL)` de `Fail::log()` puis celle de `lime.js` : c'est le repli,
	 * pas le cas courant. Le nom du refus est `distribution.*` et le groupe rend
	 * `data-wrapper="distributions"` ; `~=` exigeant le mot entier, sans transmission le message
	 * tomberait dans le bandeau global. L'assertion rend la réponse dans une sortie verte, pour que
	 * la troisième lecture n'ait plus à refaire la démonstration.
	 */
	public function testRefusalCarriesTheGroupWrapper(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);
		$eDistribution = $cDistribution->first();
		$eDistributionOutside = $cDistribution->last();

		$cDistributionDesignable = new \Collection([$eDistribution['id'] => $eDistribution]);

		$this->assertEquals('distributions', $this->prepareWrapper($cDistributionDesignable, [$eDistribution['id']]), 'un POST imbriqué : wrapper passé en argument nommé à Fail::log()');
		$this->assertEquals('distributions', $this->prepareWrapper($cDistributionDesignable, $eDistributionOutside['id']), 'une date hors de la liste désignable : wrapper posé par PropertyList::setWrapper() et porté par build()');

	}

	/**
	 * Qui lit une désignation, pris sur la même ligne : le collectif de l'AMAP, bureau et référent,
	 * et personne d'autre. La porte du producteur que la ligne nomme reste fermée, faute d'écran qui
	 * l'emprunte ; ce contrôle la tient jusqu'au jour où un écran la demandera.
	 */
	public function testReadRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);
		$eDistribution = $cDistribution->first();

		$eProducer = $this->link($this->structureFirst);

		$this->hold($eProducer, $cDistribution, $eDistribution);

		$eUserReferent = $this->designate($eProducer);

		$this->assertTrue($this->getHolder($eDistribution)->canRead(), 'le bureau lit la désignation, comme la date qu\'elle porte');

		$this->connect($eUserReferent['id']);

		$this->assertTrue($this->getHolder($eDistribution)->canRead(), 'le référent aussi, qui entre dans le collectif');

		$this->connect($this->userProducer);

		$this->assertFalse($this->getHolder($eDistribution)->canRead(), 'la structure productrice que la ligne nomme n\'entre pas dans le collectif');

		$this->connect($this->userEmployee);

		$this->assertFalse($this->getHolder($eDistribution)->canRead(), 'un compte étranger à l\'AMAP non plus');

	}

	public function testRights(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);
		$eDistribution = $cDistribution->first();

		$eProducer = $this->link($this->structureFirst);

		$this->hold($eProducer, $cDistribution, $eDistribution);

		$eDistributionHolder = $this->getHolder($eDistribution);

		$this->assertTrue($eDistributionHolder->canWrite(), 'le bureau désigne');
		$this->assertTrue($eDistributionHolder->acceptWrite(), 'sur une date vivante et à venir');

		$this->connect($this->userProducer);

		$this->assertFalse($this->getHolder($eDistribution)->canWrite(), 'le producteur désigné ne se désigne pas lui-même');

		$this->connect(self::USER);

		DistributionLib::updateStatusCollection(new \Collection([$eDistribution]), Distribution::CANCELED);

		$this->assertEquals(
			[FALSE, FALSE, TRUE],
			[
				$this->getHolder($eDistribution)->acceptWrite(),
				$this->getDistribution($eDistribution['id'])->acceptUpdateHolder(),
				$this->getDistribution($eDistribution['id'])->acceptUpdate()
			],
			'une date annulée n\'a plus personne à désigner, alors que son créneau se corrige encore'
		);

		DistributionLib::updateStatusCollection(new \Collection([$eDistribution]), Distribution::ACTIVE);

		$this->backdate($this->getDistribution($eDistribution['id']), 7);

		$this->assertFalse($this->getHolder($eDistribution)->acceptWrite(), 'une date passée ne se règle plus');

		$eDistributionSecond = $cDistribution->find(fn(Distribution $e) => $e->is($eDistribution) === FALSE, clone: FALSE)->first();

		$this->hold($eProducer, $cDistribution, $eDistributionSecond);

		ProducerLib::archive($eProducer);

		$this->assertFalse($this->getHolder($eDistributionSecond)->acceptWrite(), 'un producteur retiré du collectif ne tient plus rien');

	}

	public function testCountsOnlyUpcomingDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);

		$eProducer = $this->link($this->structureFirst);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		$this->assertEquals($cDistribution->count(), DistributionHolderLib::countUpcomingByProducer($eProducer), 'toutes les dates de la saison sont à venir');

		$this->backdate($cDistribution->first(), 7);
		DistributionLib::updateStatusCollection(new \Collection([$cDistribution->last()]), Distribution::CANCELED);

		$this->assertEquals($cDistribution->count() - 2, DistributionHolderLib::countUpcomingByProducer($eProducer), 'ni la date passée ni la date annulée ne comptent');

		$cProducer = ProducerLib::getByAmap($eStructure);

		DistributionHolderLib::fillProducers($eStructure, $cProducer);

		$this->assertEquals($cDistribution->count() - 2, $cProducer->find(fn(Producer $e) => $e->is($eProducer), clone: FALSE)->first()['holds'], 'la colonne « Tient » de la liste dit la même chose');
		$this->assertEquals($cDistribution->count() - 2, DistributionHolderLib::getUpcomingByProducer($eProducer)->count(), 'et la pile de la fiche du producteur aussi');

	}

	public function testArchivedProducerDropsHolders(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$eDistribution = $this->configuredSeason($eStructure)->first();

		$eProducer = $this->link($this->structureFirst);

		$this->hold($eProducer, new \Collection([$eDistribution['id'] => $eDistribution]), $eDistribution);

		ProducerLib::archive($eProducer);

		$this->assertEquals(0, DistributionHolderLib::getByDistributions($eStructure, new \Collection([$eDistribution]))[$eDistribution['id']]->count(), 'un producteur retiré ne tient plus la date');
		$this->assertEquals(1, DistributionHolder::model()->whereDistribution($eDistribution)->count(), 'et pourtant aucune ligne n\'a été effacée');

		ProducerLib::restore($eProducer);

		$this->assertEquals(1, DistributionHolderLib::getByDistributions($eStructure, new \Collection([$eDistribution]))[$eDistribution['id']]->count(), 'sa réactivation les retrouve telles quelles');

	}

	public function testBureauScreenShowsHolders(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);

		$path = 'ferme/'.$eStructure['id'].'/distributions';

		$this->assertEquals(0, $this->pageData($path)->eDistributionUnfolded['cDistributionHolder']->count(), 'sans désignation, quelqu\'un tient la distribution du moment');

		$eProducer = $this->link($this->structureFirst);

		$this->hold($eProducer, $cDistribution, $cDistribution->first());

		$cDistributionHolder = $this->pageData($path)->eDistributionUnfolded['cDistributionHolder'];

		$this->assertEquals(
			[1, $eProducer['id']],
			[$cDistributionHolder->count(), $cDistributionHolder->first()['producer']['id']],
			'la distribution du moment ne porte pas le producteur qui la tient'
		);

	}

	/**
	 * « Les distributions qu'il livre », sur la fiche du producteur vue du bureau : l'état vide porte le
	 * geste pour qui peut écrire, et la page prépare le calendrier, une fois des dates tenues.
	 */
	public function testHeldBlockShowsCalendarAndEmptyState(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);

		$eProducer = $this->link($this->structureFirst);

		$empty = $this->sheet($eProducer);

		$this->assertTrue(str_contains($empty, DistributionUi::urlUpdateHolder($eProducer)), 'la fiche sans date tenue ne porte pas le geste vers le panneau');

		$eDistributionFirst = $cDistribution->first();
		$eDistributionSecond = $cDistribution->slice(1, 1)->first();
		$eDistributionThird = $cDistribution->slice(2, 1)->first();

		$this->hold($eProducer, $cDistribution, $eDistributionFirst, $eDistributionSecond, $eDistributionThird);

		$data = $this->pageData('ferme/'.$eProducer['amap']['id'].'/producteurs/'.$eProducer['id']);

		$days = [];

		foreach($data->months as $sheet) {
			foreach($sheet['days'] as $eDistribution) {
				if($eDistribution->notEmpty()) {
					$days[] = $eDistribution['id'];
				}
			}
		}

		$this->assertEquals(
			[3, [$eDistributionFirst['id'], $eDistributionSecond['id'], $eDistributionThird['id']]],
			[$data->cDistributionHeld->count(), $days],
			'trois dates tenues : le compteur, et chacune à son jour du calendrier'
		);

	}

	/**
	 * Sans distribution à venir dans l'AMAP, le panneau ne s'ouvre pas : ses trois routes le refusent
	 * (`Producer::acceptUpdateDates()`), et l'écran qui le proposait n'y mène plus.
	 *
	 * Le décor pose sa prémisse plutôt que de l'exiger (skill `codeur`, « Un test monte sa donnée ») :
	 * la première assertion prouve que l'AMAP semée pour ce fichier n'a bien aucune date à venir,
	 * avant de juger le panneau sur cette base.
	 */
	public function testPanelClosesWithoutUpcomingDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amapEmpty);

		$this->assertTrue(DistributionLib::getUpcomingByAmap($eStructure)->empty(), 'l\'AMAP semée pour ce fichier a reçu des dates');

		$eProducer = $this->link($this->structureFirst, $this->amapEmpty);

		$today = \Clock::date();
		$period = ['datesFrequency' => '', 'datesStartAt' => $today, 'datesEndAt' => $today];

		$this->assertEquals(
			array_fill(0, 3, [\NotExpectedAction::class, 'acceptUpdateDates']),
			[
				$this->executePage('amap/producer:updateHolder', ['id' => $eProducer['id']], 'GET'),
				$this->executePage('amap/producer:getDatesCalendar', ['id' => $eProducer['id']] + $period, 'GET'),
				$this->executePage('amap/producer:doUpdateHolder', ['id' => $eProducer['id'], 'distributions' => []] + $period, 'POST')
			],
			'sans date à venir, une route du panneau s\'ouvre ou répond autre chose qu\'un refus'
		);

	}

	public function testProducerScreenShowsHeldDistributions(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);

		$eProducer = $this->link($this->structureFirst);

		$this->connect($this->userProducer);

		$empty = $this->held($eProducer);

		$this->assertTrue(str_contains($empty, 'producer:updateHolder'), 'sans date tenue, le producteur ne choisit pas ses dates lui-même');

		$this->connect(self::USER);

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistribution, $cDistribution);

		$this->connect($this->userProducer);

		$cDistributionHeld = $this->pageData('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'])->cDistributionHeld;

		$this->assertEquals(
			[$cDistribution->count(), $cDistribution->first()['id']],
			[$cDistributionHeld->count(), $cDistributionHeld->first()['id']],
			'la pile ne porte pas les dates tenues, la prochaine en avant'
		);

	}

	public function testPageRefusesNonDesignableDistribution(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);
		$cDistribution = $this->configuredSeason($eStructure);
		$eDistribution = $cDistribution->first();
		$eDistributionCanceled = $cDistribution->last();

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled]), Distribution::CANCELED);

		$eProducer = $this->link($this->structureFirst);

		// Sans rythme, la période ne s'enregistre pas mais borne encore les dates que le POST touche : elle couvre la saison
		$period = ['datesStartAt' => $eDistribution['shopDate']['deliveryDate'], 'datesEndAt' => $eDistributionCanceled['shopDate']['deliveryDate']];

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->executePage('amap/producer:updateHolder', ['id' => $eProducer['id']], 'GET'),
			'le panneau s\'ouvre sur la fiche du producteur'
		);

		$this->assertEquals(
			[\ViewAction::class, NULL],
			$this->executePage('amap/producer:doUpdateHolder', ['id' => $eProducer['id'], 'distributions' => [$eDistribution['id']]] + $period, 'POST'),
			'une date active et à venir est acceptée, la réponse ne touche que le bloc de la fiche'
		);

		$this->assertEquals([$eDistribution['id']], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), 'et la désignation est posée');

		$this->assertEquals(
			[\FailAction::class, 'DistributionHolder::distribution.designable'],
			$this->executePage('amap/producer:doUpdateHolder', ['id' => $eProducer['id'], 'distributions' => [$eDistributionCanceled['id']]] + $period, 'POST'),
			'une date annulée n\'est plus désignable : le POST entier est refusé'
		);

		$this->assertEquals([$eDistribution['id']], DistributionHolderLib::getDistributionIdsByProducer($eProducer, DistributionHolder::getStatusesDesignated()), 'et rien n\'a bougé');

	}

	/**
	 * La saison posée sur une AMAP dont le calendrier est réglé : `season()` déroule un rythme, et sans
	 * jour de distribution il n'y a rien à dérouler (`Distribution::seasonDay`).
	 */
	private function configuredSeason(\structure\Structure $eStructure): \Collection {

		$this->configure($eStructure);

		return $this->season($eStructure);

	}

	/** Un rattachement actif sous le compte producteur du décor, sur l'AMAP semée ou une autre passée en second argument. */
	private function link(int $structure, int $amap = 0): Producer {

		$eProducer = new Producer([
			'amap' => $this->getStructure($amap === 0 ? $this->amap : $amap),
			'producer' => $this->getStructure($structure),
			'user' => $this->getUser($this->userProducer)
		]);

		ProducerLib::create($eProducer);

		return Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducer['id'])
			->get();

	}

	/**
	 * Une référente de ce producteur, montée dans la transaction de la méthode : le compte, son
	 * adhésion à l'AMAP dont `ReferentLib::create()` dépend, puis la désignation. Rend le compte.
	 *
	 * Un `FailWatch` par étape, comme `Referent.t.php` : un seul les couvrirait toutes les trois, et
	 * le refus de la première se lirait alors sous le nom de la dernière.
	 */
	private function designate(Producer $eProducer): \user\User {

		$fw = new \FailWatch();

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Référente',
			'email' => self::EMAIL_REFERENT,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'compte de la référente : '.json_encode($fw->get()));

		$eStructureAmap = $this->getStructure($eProducer['amap']['id']);

		$fw = new \FailWatch();

		$eCustomer = new \selling\Customer(['structure' => $eStructureAmap, 'user' => $eUser]);

		$eCustomer->build(['category', 'firstName', 'lastName', 'email', 'deliveryCountry', 'invoiceCountry'], [
			'category' => \selling\Customer::PRIVATE,
			'firstName' => 'zzTest',
			'lastName' => 'Référente',
			'email' => self::EMAIL_REFERENT,
			'deliveryCountry' => $eStructureAmap['legalCountry']['id'],
			'invoiceCountry' => $eStructureAmap['legalCountry']['id']
		], new \PropertyList('create'));

		\selling\CustomerLib::create($eCustomer);

		$this->assertTrue($fw->ok(), 'adhésion de la référente : '.json_encode($fw->get()));

		$fw = new \FailWatch();

		ReferentLib::create(new Referent(['producer' => $eProducer, 'user' => $eUser]));

		$this->assertTrue($fw->ok(), 'désignation de la référente : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

	/**
	 * Le décor propre à ce fichier : une seconde AMAP, retrouvée par son nom comme celle du décor
	 * commun, et à laquelle aucune méthode ne pose jamais de calendrier ni de saison : c'est toute sa
	 * raison d'être.
	 */
	private function seedAmapEmpty(): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereName(self::NAME_AMAP_EMPTY)
			->get();

		if($eStructure->notEmpty()) {
			return $eStructure;
		}

		$eUserOwner = $this->getUser(self::USER);

		\user\ConnectionLib::setOnline($eUserOwner);

		$eStructure = new \structure\Structure(['type' => \structure\Structure::AMAP, 'owner' => $eUserOwner]);

		$fw = new \FailWatch();

		$eStructure->build(\structure\StructureLib::getPropertiesCreate()($eStructure), [
			'name' => self::NAME_AMAP_EMPTY,
			'isLegal' => 0,
			'legalEmail' => 'zztest+'.uniqid().'@example.org',
			'legalCountry' => 75,
			'startedAt' => date('Y'),
			'organic' => \structure\Structure::NO,
			'qualities' => [],
		], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('création de « '.self::NAME_AMAP_EMPTY.' » refusée : '.json_encode($fw->get())));

		\structure\StructureLib::create($eStructure);

		return $this->getStructure($eStructure['id']);

	}

	/** Le geste du panneau : le calendrier du producteur aligné sur les dates posées, parmi les désignables. */
	private function hold(Producer $eProducer, \Collection $cDistributionDesignable, Distribution ...$distributionsHeld): void {

		$cDistribution = new \Collection();

		foreach($distributionsHeld as $eDistribution) {
			$cDistribution[$eDistribution['id']] = $eDistribution;
		}

		DistributionHolderLib::synchronizeByProducer($eProducer, $cDistributionDesignable, $cDistribution);

	}

	/** Le refus que rend la construction d'une distribution postée, ou '' si elle passe. */
	private function prepareFail(\Collection $cDistributionDesignable, mixed $distribution): string {

		$fw = new \FailWatch();

		DistributionHolderLib::prepareDistributions($cDistributionDesignable, [$distribution]);

		if($fw->ok()) {
			return '';
		}

		return (string)$fw->getLast();

	}

	/**
	 * Le wrapper que porte le dernier refus, ou '' s'il n'y en a pas.
	 *
	 * `Fail::log()` range ses refus en `[namespace, nom, arguments, wrapper]`
	 * (`framework/core/Fail.php`) : le quatrième rang est celui que le client lit.
	 */
	private function prepareWrapper(\Collection $cDistributionDesignable, mixed $distribution): string {

		$fw = new \FailWatch();

		DistributionHolderLib::prepareDistributions($cDistributionDesignable, [$distribution]);

		$fails = $fw->get();

		if($fails === []) {
			return '';
		}

		return (string)last($fails)[3];

	}

	private function getDistribution(int $id): Distribution {

		return Distribution::model()
			->select(Distribution::getSelection())
			->whereId($id)
			->get();

	}

	private function getHolder(Distribution $eDistribution): DistributionHolder {

		return DistributionHolder::model()
			->select(DistributionHolder::getSelection())
			->whereDistribution($eDistribution)
			->get();

	}

	/**
	 * La fiche du producteur vue du bureau, rendue sur ce que sa page prépare : c'est elle qui prépare
	 * le calendrier du bloc « Les distributions qu'il livre », l'UI ne va rien chercher.
	 */
	private function sheet(Producer $eProducer): string {

		$action = $this->executePageAction('ferme/'.$eProducer['amap']['id'].'/producteurs/'.$eProducer['id'], [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new DistributionUi()->getHeldBlock($data->eProducer, $data->cDistributionHeld, $data->months);

	}

	/** Ce que la page de l'adresse passée prépare pour sa vue. */
	private function pageData(string $path): \stdClass {

		$action = $this->executePageAction($path, [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/**
	 * Le bloc « Les distributions que vous livrez », rendu sur ce que sa page prépare : c'est la page
	 * qui lit les dates tenues et pose le point de retrait, l'UI ne va rien chercher.
	 */
	private function held(Producer $eProducer): string {

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'], [], 'GET');
		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new DistributionUi()->getHeld($data->eProducer, $data->eDistributionNext, $data->cDistributionCanceled, $data->months, $data->cDistributionDesignable, $data->cDistributionAdded);

	}

}
?>
